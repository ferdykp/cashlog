<?php

namespace App\Services\Email;

use App\Models\Account;
use App\Models\EmailAccountMapping;
use App\Models\EmailConnection;
use App\Models\EmailTransactionImport;
use App\Models\Transaction;
use App\Services\TransactionService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class GmailSyncService
{
    public function __construct(
        private readonly GmailApiClient $gmail,
        private readonly BankNotificationParser $parser,
        private readonly GmailTransactionAiParser $aiParser,
        private readonly TransactionService $transactions,
    ) {}

    public function initialize(EmailConnection $connection): void
    {
        $profile = $this->gmail->request($connection, 'GET', 'profile');
        $connection->forceFill(['history_id' => $profile['historyId'] ?? null])->save();
        try {
            $this->renewWatch($connection->fresh());
        } catch (Throwable $exception) {
            $connection->forceFill(['status' => 'error', 'last_error' => 'Push Gmail belum aktif; sinkronisasi berkala tetap berjalan.'])->save();
            Log::warning('Gmail watch setup failed.', ['connection_id' => $connection->id, 'exception' => class_basename($exception)]);
        }
    }

    public function sync(EmailConnection $connection): void
    {
        if (! config('services.gmail.enabled')) {
            return;
        }

        $lock = Cache::lock('gmail-sync:'.$connection->id, 120);
        if (! $lock->get()) {
            return;
        }

        try {
            $this->syncLocked($connection->fresh() ?? $connection);
            app(\App\Services\WhatsApp\EmailImportWhatsAppService::class)->notifyNext($connection->user);
        } finally {
            $lock->release();
        }
    }

    private function syncLocked(EmailConnection $connection): void
    {
        try {
            if (config('services.gmail.pubsub_topic') && (! $connection->watch_expires_at || $connection->watch_expires_at->lt(now()->addDay()))) {
                try {
                    $this->renewWatch($connection);
                } catch (Throwable $exception) {
                    $connection->forceFill(['last_error' => 'Push Gmail belum aktif; sinkronisasi berkala tetap berjalan.'])->save();
                    Log::warning('Gmail watch renewal failed.', ['connection_id' => $connection->id, 'exception' => class_basename($exception)]);
                }
            }

            $historyId = $connection->history_id;
            if (! $historyId) {
                $profile = $this->gmail->request($connection, 'GET', 'profile');
                $connection->forceFill(['history_id' => $profile['historyId'] ?? null])->save();
                $historyId = $profile['historyId'] ?? null;
            }

            if (! $historyId) {
                $connection->forceFill(['last_sync_at' => now()])->save();

                return;
            }

            $ids = [];
            $pageToken = null;
            try {
                do {
                    $query = ['startHistoryId' => $historyId, 'historyTypes' => 'messageAdded'];
                    if ($pageToken) {
                        $query['pageToken'] = $pageToken;
                    }
                    $history = $this->gmail->request($connection, 'GET', 'history', $query);
                    foreach ($history['history'] ?? [] as $item) {
                        foreach ($item['messagesAdded'] ?? [] as $addition) {
                            $messageId = $addition['message']['id'] ?? null;
                            if ($messageId) {
                                $ids[$messageId] = true;
                            }
                        }
                    }
                    $pageToken = $history['nextPageToken'] ?? null;
                    $newHistoryId = $history['historyId'] ?? null;
                } while ($pageToken);
            } catch (RuntimeException $exception) {
                if (! str_contains($exception->getMessage(), 'HTTP 404')) {
                    throw $exception;
                }
                $ids = $this->recentMessageIds($connection);
                $profile = $this->gmail->request($connection, 'GET', 'profile');
                $newHistoryId = $profile['historyId'] ?? $historyId;
            }

            foreach (array_keys($ids) as $messageId) {
                try {
                    $this->processMessage($connection, $messageId);
                } catch (RuntimeException $exception) {
                    // Gmail can remove a message after it appears in history but before
                    // we fetch it. Skip that stale ID so one deleted email cannot block
                    // the connection from advancing its history cursor forever.
                    if (! str_contains($exception->getMessage(), 'HTTP 404')) {
                        throw $exception;
                    }

                    Log::info('Gmail message disappeared before import; skipped.', [
                        'connection_id' => $connection->id,
                    ]);
                }
            }

            $connection->forceFill([
                'history_id' => $newHistoryId ?: $historyId,
                'last_sync_at' => now(),
                'last_error' => null,
                'status' => 'connected',
            ])->save();
        } catch (Throwable $exception) {
            $message = strtolower($exception->getMessage());
            preg_match('/Gmail API returned HTTP (\d{3})\./', $exception->getMessage(), $statusMatch);
            $httpStatus = isset($statusMatch[1]) ? (int) $statusMatch[1] : null;
            $reauthorize = str_contains($message, 'revoked')
                || str_contains($message, 'expired')
                || str_contains($message, 'refresh token is missing')
                || $httpStatus === 401;
            $lastError = match (true) {
                $reauthorize => 'Akses Gmail berakhir atau dicabut. Hubungkan ulang Gmail untuk melanjutkan.',
                $httpStatus === 403 => 'Gmail menolak akses (HTTP 403). Periksa Gmail API dan izin OAuth di Google Cloud, lalu hubungkan ulang Gmail.',
                $httpStatus === 429 => 'Gmail membatasi permintaan sementara (HTTP 429). Coba sinkronkan lagi beberapa menit lagi.',
                $httpStatus !== null && $httpStatus >= 500 => 'Layanan Gmail sedang bermasalah (HTTP '.$httpStatus.'). Coba sinkronkan lagi beberapa menit lagi.',
                $httpStatus !== null => 'Gmail menolak permintaan sinkronisasi (HTTP '.$httpStatus.'). Periksa izin Gmail dan konfigurasi integrasi.',
                default => 'Sinkronisasi Gmail gagal karena gangguan koneksi atau server. Periksa koneksi server dan coba lagi.',
            };
            $connection->forceFill([
                'last_sync_at' => now(),
                'last_error' => $lastError,
                'status' => $reauthorize ? 'reauthorize' : 'error',
            ])->save();
            Log::warning('Gmail sync failed.', [
                'connection_id' => $connection->id,
                'exception' => class_basename($exception),
                'gmail_http_status' => $httpStatus,
            ]);
        }
    }

    public function renewWatch(EmailConnection $connection): void
    {
        $topic = config('services.gmail.pubsub_topic');
        if (! $topic) {
            return;
        }

        $watch = $this->gmail->request($connection, 'POST', 'watch', [], [
            'topicName' => $topic,
            'labelIds' => ['INBOX'],
            'labelFilterBehavior' => 'INCLUDE',
        ]);
        $connection->forceFill([
            'history_id' => $connection->history_id ?: ($watch['historyId'] ?? null),
            'watch_expires_at' => isset($watch['expiration']) ? now()->setTimestamp((int) floor(((int) $watch['expiration']) / 1000)) : null,
            'status' => 'connected',
            'last_error' => null,
        ])->save();
    }

    private function processMessage(EmailConnection $connection, string $messageId): void
    {
        if (EmailTransactionImport::where('email_connection_id', $connection->id)->where('gmail_message_id', $messageId)->exists()) {
            return;
        }

        $metadata = $this->gmail->request($connection, 'GET', 'messages/'.rawurlencode($messageId), [
            'format' => 'metadata',
        ]);
        $headers = collect($metadata['payload']['headers'] ?? [])->mapWithKeys(fn ($header) => [strtolower($header['name'] ?? '') => (string) ($header['value'] ?? '')]);
        $bankCode = $this->parser->identifyBank((string) $headers->get('from', ''));
        if (! $bankCode) {
            return;
        }

        $message = $this->gmail->request($connection, 'GET', 'messages/'.rawurlencode($messageId), ['format' => 'full']);
        $parsed = $this->parser->parse($message);
        if (! $parsed) {
            return;
        }

        // Gemini sees only sanitized transaction text. Its result is an untrusted
        // suggestion and can never post a transaction or establish account ownership.
        $needsAi = $connection->ai_enabled && (! $parsed['amount']
            || ! $parsed['type']
            || $parsed['method'] === 'transfer'
            || $parsed['method'] === 'unknown');
        $ai = $needsAi ? $this->aiParser->parse($this->parser->extractText($message), $connection->user_id) : null;
        $aiConfidence = (float) ($ai['confidence'] ?? 0);
        $direction = $parsed['direction'];
        $method = $parsed['method'];
        if ($ai && $aiConfidence >= 0.75) {
            if ($direction === 'unknown' || $direction === ($ai['direction'] ?? 'unknown')) {
                $direction = $ai['direction'] ?? $direction;
            } elseif (($ai['direction'] ?? 'unknown') !== 'unknown') {
                $direction = 'unknown';
            }
            if ($method === 'unknown' && ! empty($ai['method'])) {
                $method = $ai['method'];
            }
        }

        $amount = $parsed['amount'];
        if ($ai && $aiConfidence >= 0.85 && ! empty($ai['amount'])) {
            $amount = number_format((float) $ai['amount'], 2, '.', '');
        }
        $transactionDate = $parsed['transaction_date'];
        if ($ai && $aiConfidence >= 0.9 && ! empty($ai['date'])) {
            $transactionDate = $ai['date'];
        }

        $sourceLastFour = $ai && $aiConfidence >= 0.75 ? ($ai['primary_account_last_four'] ?? null) : null;
        $sourceMappings = EmailAccountMapping::where('email_connection_id', $connection->id)
            ->where('bank_code', $bankCode)->with('account')->get();
        $mapping = $sourceLastFour
            ? $sourceMappings->first(fn (EmailAccountMapping $item) => $item->last_four === $sourceLastFour)
            : null;
        if (! $mapping && $sourceMappings->count() === 1) {
            $mapping = $sourceMappings->first();
        }

        $counterpartyBank = $ai && $aiConfidence >= 0.75 ? ($ai['counterparty_bank_code'] ?? null) : null;
        $counterpartyLastFour = $ai && $aiConfidence >= 0.75
            ? ($parsed['counterparty_last_four'] ?? $ai['counterparty_last_four'] ?? null)
            : $parsed['counterparty_last_four'];
        $relatedAccount = null;
        if ($counterpartyBank && $counterpartyBank !== 'unknown' && $counterpartyLastFour) {
            $relatedAccount = $this->mappedCounterpartyAccount($connection, $counterpartyBank, $counterpartyLastFour);
        }
        if ($relatedAccount && $relatedAccount->id === $mapping?->account_id) {
            $relatedAccount = null;
        }

        $type = match (true) {
            $method === 'transfer' && $relatedAccount => 'transfer',
            $method === 'transfer' && $direction === 'outgoing' => 'expense',
            $method === 'transfer' && $direction === 'incoming' => 'income',
            $direction === 'incoming' => 'income',
            $direction === 'outgoing' => 'expense',
            default => null,
        };
        $note = $parsed['note'];
        if ($ai && $aiConfidence >= 0.75 && ! empty($ai['counterparty_name'])) {
            $note .= ' · '.$ai['counterparty_name'];
        }

        $reason = match (true) {
            ! $amount => 'Nominal belum terbaca.',
            ! $mapping => 'Hubungkan bank ini ke akun Cashlog.',
            $direction === 'unknown' => 'Arah uang belum jelas; periksa email sebelum mencatat.',
            $method === 'transfer' && ! $relatedAccount && $direction === 'outgoing' => 'Transfer keluar ke rekening pihak lain; transaksi ini diklasifikasikan sebagai pengeluaran.',
            $method === 'transfer' && ! $relatedAccount && $direction === 'incoming' => 'Transfer masuk dari rekening pihak lain; transaksi ini diklasifikasikan sebagai pemasukan.',
            $method === 'transfer' && ! $relatedAccount => 'Transfer terdeteksi, tetapi arah atau rekening pasangan belum dipastikan. Periksa email sebelum mencatat.',
            default => $ai['reason'] ?? null,
        };

        $import = EmailTransactionImport::create([
            'user_id' => $connection->user_id,
            'email_connection_id' => $connection->id,
            'gmail_message_id' => $messageId,
            'bank_code' => $bankCode,
            'bank_name' => $parsed['bank_name'],
            'account_id' => $mapping?->account_id,
            'related_account_id' => $relatedAccount?->id,
            'amount' => $amount,
            'type' => $type,
            'direction' => $direction,
            'method' => $method,
            'counterparty_bank_code' => $counterpartyBank === 'unknown' ? null : $counterpartyBank,
            'counterparty_name' => $ai['counterparty_name'] ?? null,
            'counterparty_last_four' => $counterpartyLastFour,
            'ai_confidence' => $ai ? $aiConfidence : null,
            'ai_reason' => $ai['reason'] ?? null,
            'transaction_date' => $transactionDate,
            'note' => $note,
            'status' => 'needs_review',
            'review_reason' => $reason,
        ]);
    }

    public function postImport(EmailConnection $connection, EmailTransactionImport $import, int $accountId, ?int $relatedAccountId, ?string $direction, string $type, string $amount, string $date, string $note): Transaction
    {
        abort_unless($import->email_connection_id === $connection->id && $import->user_id === $connection->user_id, 404);

        return DB::transaction(function () use ($connection, $import, $accountId, $relatedAccountId, $direction, $type, $amount, $date, $note) {
            $locked = EmailTransactionImport::where('user_id', $connection->user_id)
                ->where('email_connection_id', $connection->id)
                ->lockForUpdate()->findOrFail($import->id);
            if ($locked->transaction_id) {
                return Transaction::findOrFail($locked->transaction_id);
            }
            abort_unless($locked->status === 'needs_review', 409, 'Impor ini sudah diproses.');
            abort_unless(Account::where('user_id', $connection->user_id)->whereKey($accountId)->exists(), 404);
            if ($type === 'transfer') {
                $direction = $direction ?: $locked->direction;
                abort_unless(in_array($direction, ['incoming', 'outgoing'], true), 422, 'Pilih arah transfer terlebih dahulu.');
                abort_unless($relatedAccountId && $relatedAccountId !== $accountId
                    && Account::where('user_id', $connection->user_id)->whereKey($relatedAccountId)->exists(), 422, 'Pilih akun pasangan transfer milik Anda.');
            }

            $sourceAccountId = $type === 'transfer' && $direction === 'incoming' ? $relatedAccountId : $accountId;
            $destinationAccountId = $type === 'transfer' && $direction === 'incoming' ? $accountId : $relatedAccountId;
            $transaction = $this->transactions->createTransaction($connection->user, [
                'account_id' => $sourceAccountId,
                'related_account_id' => $destinationAccountId,
                'type' => $type,
                'amount' => $amount,
                'date' => $date,
                'note' => $note,
                'idempotency_key' => 'gmail-'.$connection->id.'-'.$locked->gmail_message_id,
            ]);

            $locked->forceFill(['status' => 'posted', 'transaction_id' => $transaction->id, 'review_reason' => null])->save();

            return $transaction;
        }, 3);
    }

    public function reanalyzeImport(EmailTransactionImport $import): EmailTransactionImport
    {
        $connection = $import->connection;
        abort_unless($connection->ai_enabled && config('services.devflow_ai.enabled') && config('services.devflow_ai.key'), 403, 'Aktifkan bantuan Gemini untuk Gmail ini terlebih dahulu.');
        $message = $this->gmail->request($connection, 'GET', 'messages/'.rawurlencode($import->gmail_message_id), ['format' => 'full']);
        $parsed = $this->parser->parse($message);
        abort_unless($parsed, 422, 'Email ini tidak lagi dikenali sebagai notifikasi transaksi.');
        $ai = $this->aiParser->parse($this->parser->extractText($message), $connection->user_id);
        abort_unless($ai, 503, 'Gemini belum aktif, jatah analisis harian kamu habis, atau email ini tidak bisa dianalisis.');

        $confidence = (float) ($ai['confidence'] ?? 0);
        $aiDirection = $confidence >= 0.75 ? ($ai['direction'] ?? 'unknown') : 'unknown';
        $direction = $aiDirection === 'unknown' || $parsed['direction'] === $aiDirection
            ? ($parsed['direction'] === 'unknown' ? $aiDirection : $parsed['direction'])
            : 'unknown';
        $method = $confidence >= 0.75 && ($parsed['method'] === 'unknown' || $parsed['method'] === 'transfer')
            ? ($ai['method'] ?? $parsed['method'])
            : $parsed['method'];
        $amount = $parsed['amount'];
        if ($confidence >= 0.85 && ! empty($ai['amount'])) {
            $amount = number_format((float) $ai['amount'], 2, '.', '');
        }
        $date = $confidence >= 0.9 && ! empty($ai['date']) ? $ai['date'] : $parsed['transaction_date'];
        $bankCode = $parsed['bank_code'];
        $mappings = EmailAccountMapping::where('email_connection_id', $connection->id)->where('bank_code', $bankCode)->get();
        $lastFour = $confidence >= 0.75 ? ($ai['primary_account_last_four'] ?? null) : null;
        $mapping = $lastFour ? $mappings->first(fn ($item) => $item->last_four === $lastFour) : null;
        $mapping ??= $mappings->count() === 1 ? $mappings->first() : null;
        $counterpartyBank = $confidence >= 0.75 ? ($ai['counterparty_bank_code'] ?? null) : null;
        $counterpartyLastFour = $confidence >= 0.75
            ? ($parsed['counterparty_last_four'] ?? $ai['counterparty_last_four'] ?? null)
            : $parsed['counterparty_last_four'];
        $related = $counterpartyBank && $counterpartyBank !== 'unknown' && $counterpartyLastFour
            ? $this->mappedCounterpartyAccount($connection, $counterpartyBank, $counterpartyLastFour)
            : null;
        if ($related && $related->id === $mapping?->account_id) {
            $related = null;
        }
        $type = match (true) {
            $method === 'transfer' && $related => 'transfer',
            $method === 'transfer' && $direction === 'outgoing' => 'expense',
            $method === 'transfer' && $direction === 'incoming' => 'income',
            $direction === 'incoming' => 'income',
            $direction === 'outgoing' => 'expense',
            default => null,
        };
        $reason = $method === 'transfer' && ! $related && $direction === 'outgoing'
            ? 'Transfer keluar ke rekening yang tidak cocok dengan rekening milik Anda; klasifikasikan sebagai pengeluaran.'
            : ($method === 'transfer' && ! $related && $direction === 'incoming'
                ? 'Transfer masuk dari rekening lain; klasifikasikan sebagai pemasukan.'
                : ($method === 'transfer' && ! $related
                    ? 'Transfer terdeteksi, tetapi arah atau rekening pasangan belum dipastikan. Periksa email sebelum mencatat.'
                    : ($ai['reason'] ?? 'Saran Gemini siap ditinjau.')));
        $note = $parsed['note'].(! empty($ai['counterparty_name']) ? ' · '.$ai['counterparty_name'] : '');

        $import->forceFill([
            'account_id' => $mapping?->account_id,
            'related_account_id' => $related?->id,
            'amount' => $amount,
            'type' => $type,
            'direction' => $direction,
            'method' => $method,
            'counterparty_bank_code' => $counterpartyBank === 'unknown' ? null : $counterpartyBank,
            'counterparty_name' => $ai['counterparty_name'] ?? null,
            'counterparty_last_four' => $counterpartyLastFour,
            'ai_confidence' => $confidence,
            'ai_reason' => $reason,
            'transaction_date' => $date,
            'note' => $note,
            'review_reason' => $reason,
        ])->save();

        return $import->fresh();
    }

    public function stopWatch(EmailConnection $connection): void
    {
        try {
            $this->gmail->request($connection, 'POST', 'stop');
        } catch (Throwable $exception) {
            Log::info('Gmail watch stop skipped.', ['connection_id' => $connection->id, 'exception' => class_basename($exception)]);
        }
    }

    private function mappedCounterpartyAccount(EmailConnection $connection, string $bankCode, string $lastFour): ?Account
    {
        if (! preg_match('/^\d{4}$/', $lastFour)) {
            return null;
        }

        return EmailAccountMapping::where('email_connection_id', $connection->id)
            ->where('bank_code', $bankCode)
            ->where('last_four', $lastFour)
            ->whereHas('account', fn ($query) => $query->where('is_archived', false))
            ->with('account')
            ->first()?->account;
    }

    public function revoke(EmailConnection $connection): bool
    {
        $token = $connection->refresh_token;
        if (! $token) {
            return true;
        }

        try {
            $response = Http::asForm()->timeout(10)->post('https://oauth2.googleapis.com/revoke', [
                'token' => $token,
            ]);

            return $response->successful();
        } catch (Throwable $exception) {
            Log::info('Gmail authorization revocation request failed.', ['connection_id' => $connection->id, 'exception' => class_basename($exception)]);

            return false;
        }
    }

    private function recentMessageIds(EmailConnection $connection): array
    {
        $ids = [];
        $pageToken = null;
        do {
            $query = ['q' => 'newer_than:14d', 'maxResults' => 100];
            if ($pageToken) {
                $query['pageToken'] = $pageToken;
            }
            $page = $this->gmail->request($connection, 'GET', 'messages', $query);
            foreach ($page['messages'] ?? [] as $message) {
                if (! empty($message['id'])) {
                    $ids[$message['id']] = true;
                }
                if (count($ids) >= 500) {
                    break;
                }
            }
            $pageToken = count($ids) < 500 ? ($page['nextPageToken'] ?? null) : null;
        } while ($pageToken);

        return array_keys($ids);
    }
}
