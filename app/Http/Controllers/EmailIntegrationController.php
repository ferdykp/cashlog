<?php

namespace App\Http\Controllers;

use App\Jobs\SyncGmailConnectionJob;
use App\Models\Account;
use App\Models\EmailAccountMapping;
use App\Models\EmailConnection;
use App\Models\EmailTransactionImport;
use App\Services\Email\GmailSyncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class EmailIntegrationController extends Controller
{
    public function syncNow(Request $request, EmailConnection $connection): JsonResponse
    {
        abort_unless($connection->user_id === $request->user()->id, 404);

        if (! config('services.gmail.enabled')) {
            return response()->json(['message' => 'Integrasi Gmail belum tersedia.'], 503);
        }

        if ($connection->status === 'reauthorize') {
            return response()->json(['message' => 'Hubungkan ulang Gmail sebelum menyinkronkan.'], 409);
        }

        SyncGmailConnectionJob::dispatch($connection->id);

        return response()->json([
            'message' => 'Permintaan sinkronisasi dikirim. Email baru akan muncul setelah diproses.',
        ], 202);
    }

    public function status(Request $request): JsonResponse
    {
        $connections = EmailConnection::where('user_id', $request->user()->id)->with('mappings.account')->orderBy('id')->get();
        $connected = $connections->where('status', 'connected');
        $pushEnabled = (bool) config('services.gmail.enabled')
            && (bool) config('services.gmail.pubsub_topic')
            && $connected->isNotEmpty()
            && $connected->every(fn (EmailConnection $connection) => $connection->watch_expires_at?->isFuture() ?? false);
        $pendingQuery = EmailTransactionImport::where('user_id', $request->user()->id)->where('status', 'needs_review');
        $pending = (clone $pendingQuery)->count();
        $pendingPreview = (clone $pendingQuery)
            ->with('connection:id,email')
            ->orderByDesc('created_at')
            ->limit(3)
            ->get(['id', 'email_connection_id', 'bank_code', 'amount', 'type', 'method', 'transaction_date', 'counterparty_name'])
            ->map(fn (EmailTransactionImport $import) => [
                'id' => $import->id,
                'email' => $import->connection?->email,
                'bank_code' => $import->bank_code,
                'amount' => $import->amount,
                'type' => $import->type,
                'method' => $import->method,
                'date' => $import->transaction_date?->format('Y-m-d'),
                'counterparty_name' => $import->counterparty_name,
            ])->values();

        return response()->json(['data' => [
            'provider' => 'gmail',
            'configured' => (bool) (config('services.gmail.enabled') && config('services.gmail.client_id') && config('services.gmail.client_secret')),
            'push_enabled' => $pushEnabled,
            'ai_available' => (bool) (config('services.devflow_ai.enabled') && config('services.devflow_ai.key')),
            'pending_count' => $pending,
            'pending_preview' => $pendingPreview,
            'connections' => $connections->map(fn (EmailConnection $connection) => [
                'id' => $connection->id,
                'email' => $connection->email,
                'status' => $connection->status,
                'last_sync_at' => $connection->last_sync_at,
                'watch_expires_at' => $connection->watch_expires_at,
                'last_error' => $connection->last_error,
                'ai_enabled' => $connection->ai_enabled,
                'mappings' => $connection->mappings->map(fn (EmailAccountMapping $mapping) => [
                    'id' => $mapping->id,
                    'bank_code' => $mapping->bank_code,
                    'account_id' => $mapping->account_id,
                    'account_name' => $mapping->account?->name,
                    'account_provider' => $mapping->account?->provider,
                    'last_four' => $mapping->last_four,
                ])->values(),
            ])->values(),
        ]]);
    }

    public function imports(Request $request): JsonResponse
    {
        $imports = EmailTransactionImport::where('user_id', $request->user()->id)
            ->where('status', 'needs_review')->with('connection:id,email')->orderByDesc('created_at')->limit(100)->get();
        $recent = EmailTransactionImport::where('user_id', $request->user()->id)
            ->whereIn('status', ['needs_review', 'posted'])
            ->where('created_at', '>=', now()->subDays(7))
            ->limit(500)
            ->get(['id', 'bank_code', 'amount', 'direction', 'method', 'counterparty_bank_code', 'transaction_date', 'status']);

        return response()->json(['data' => $imports->map(function (EmailTransactionImport $import) use ($recent) {
            $oppositeDirection = $import->direction === 'incoming' ? 'outgoing' : 'incoming';
            $possibleDuplicate = $import->method === 'transfer' && $import->counterparty_bank_code
                ? $recent->first(function (EmailTransactionImport $candidate) use ($import, $oppositeDirection) {
                    if ($candidate->id === $import->id || $candidate->method !== 'transfer'
                        || ! $candidate->amount || ! $import->amount
                        || $candidate->direction !== $oppositeDirection
                        || $candidate->bank_code !== $import->counterparty_bank_code
                        || ! $candidate->transaction_date || ! $import->transaction_date
                        || abs($candidate->transaction_date->diffInDays($import->transaction_date)) > 1
                        || bccomp((string) $candidate->amount, (string) $import->amount, 2) !== 0) {
                        return false;
                    }

                    return ! $candidate->counterparty_bank_code || $candidate->counterparty_bank_code === $import->bank_code;
                })
                : null;

            return [
                'id' => $import->id,
                'connection_id' => $import->email_connection_id,
                'email' => $import->connection?->email,
                'bank_code' => $import->bank_code,
                'bank_name' => $import->bank_name,
                'amount' => $import->amount,
                'type' => $import->type,
                'direction' => $import->direction,
                'method' => $import->method,
                'account_id' => $import->account_id,
                'related_account_id' => $import->related_account_id,
                'counterparty_bank_code' => $import->counterparty_bank_code,
                'counterparty_name' => $import->counterparty_name,
                'counterparty_last_four' => $import->counterparty_last_four,
                'ai_confidence' => $import->ai_confidence,
                'ai_reason' => $import->ai_reason,
                'date' => $import->transaction_date?->format('Y-m-d'),
                'note' => $import->note,
                'reason' => $import->review_reason,
                'possible_duplicate_status' => $possibleDuplicate?->status,
                'possible_duplicate_bank' => $possibleDuplicate?->bank_code,
            ];
        })->values()]);
    }

    public function saveMapping(Request $request, EmailConnection $connection): JsonResponse
    {
        abort_unless($connection->user_id === $request->user()->id, 404);
        $data = $request->validate([
            'bank_code' => ['required', Rule::in(['bca', 'blu', 'mandiri', 'seabank'])],
            'account_id' => ['required', 'integer'],
            'last_four' => ['nullable', 'regex:/^\d{4}$/'],
        ]);
        $account = Account::where('user_id', $request->user()->id)->where('is_archived', false)->whereKey($data['account_id'])->firstOrFail();
        if ($account->provider && $account->provider !== 'other' && $account->provider !== $data['bank_code']) {
            abort(422, 'Penyedia wallet tidak sesuai dengan bank yang dipetakan.');
        }

        $mapping = EmailAccountMapping::updateOrCreate([
            'email_connection_id' => $connection->id,
            'bank_code' => $data['bank_code'],
            'last_four' => $data['last_four'] ?? null,
        ], [
            'account_id' => $account->id,
        ]);

        return response()->json(['message' => 'Pemetaan akun email tersimpan.', 'data' => ['id' => $mapping->id]]);
    }

    public function updateMapping(Request $request, EmailAccountMapping $mapping): JsonResponse
    {
        $connection = $mapping->connection;
        abort_unless($connection && $connection->user_id === $request->user()->id, 404);

        $data = $request->validate([
            'bank_code' => ['required', Rule::in(['bca', 'blu', 'mandiri', 'seabank'])],
            'account_id' => ['required', 'integer'],
            'last_four' => ['nullable', 'regex:/^\d{4}$/'],
        ]);
        $account = Account::where('user_id', $request->user()->id)
            ->where('is_archived', false)
            ->whereKey($data['account_id'])
            ->firstOrFail();

        if ($account->provider && $account->provider !== 'other' && $account->provider !== $data['bank_code']) {
            abort(422, 'Penyedia wallet tidak sesuai dengan bank yang dipetakan.');
        }

        $lastFour = $data['last_four'] ?? null;
        $duplicate = EmailAccountMapping::where('email_connection_id', $connection->id)
            ->where('bank_code', $data['bank_code'])
            ->where('last_four', $lastFour)
            ->where('id', '<>', $mapping->id)
            ->exists();
        if ($duplicate) {
            abort(422, 'Pemetaan untuk bank dan 4 digit rekening tersebut sudah ada.');
        }

        $mapping->update([
            'bank_code' => $data['bank_code'],
            'account_id' => $account->id,
            'last_four' => $lastFour,
        ]);

        return response()->json(['message' => 'Pemetaan akun diperbarui.']);
    }

    public function deleteMapping(Request $request, EmailAccountMapping $mapping): JsonResponse
    {
        $connection = $mapping->connection;
        abort_unless($connection && $connection->user_id === $request->user()->id, 404);

        $mapping->delete();

        return response()->json(['message' => 'Pemetaan akun dihapus.']);
    }

    public function updateAiPreference(Request $request, EmailConnection $connection): JsonResponse
    {
        abort_unless($connection->user_id === $request->user()->id, 404);
        abort_unless(config('services.devflow_ai.enabled') && config('services.devflow_ai.key'), 503, 'Gemini belum diaktifkan oleh pengelola Ledger.');
        $data = $request->validate(['enabled' => ['required', 'boolean']]);
        $connection->forceFill(['ai_enabled' => (bool) $data['enabled']])->save();

        return response()->json(['message' => $connection->ai_enabled ? 'Bantuan Gemini diaktifkan untuk Gmail ini.' : 'Bantuan Gemini dinonaktifkan untuk Gmail ini.']);
    }

    public function confirm(Request $request, EmailTransactionImport $import, GmailSyncService $sync): JsonResponse
    {
        abort_unless($import->user_id === $request->user()->id, 404);
        $data = $request->validate([
            'account_id' => ['required', 'integer'],
            'type' => ['required', 'in:income,expense,transfer'],
            'related_account_id' => ['nullable', 'required_if:type,transfer', 'integer', 'different:account_id'],
            'direction' => ['nullable', 'required_if:type,transfer', 'in:incoming,outgoing'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:9999999999999.99'],
            'date' => ['required', 'date_format:Y-m-d'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        Account::where('user_id', $request->user()->id)->whereKey($data['account_id'])->firstOrFail();
        if ($data['type'] === 'transfer') {
            Account::where('user_id', $request->user()->id)->whereKey($data['related_account_id'])->firstOrFail();
        }

        $transaction = $sync->postImport(
            $import->connection,
            $import,
            (int) $data['account_id'],
            isset($data['related_account_id']) ? (int) $data['related_account_id'] : null,
            $data['direction'] ?? null,
            $data['type'],
            (string) $data['amount'],
            $data['date'],
            $data['note'] ?? $import->note ?? 'Transaksi dari Gmail',
        );

        return response()->json(['message' => 'Transaksi berhasil dicatat.', 'data' => ['transaction_id' => $transaction->id]]);
    }

    public function ignore(Request $request, EmailTransactionImport $import): JsonResponse
    {
        abort_unless($import->user_id === $request->user()->id, 404);
        abort_unless($import->status === 'needs_review', 409);
        $import->forceFill(['status' => 'ignored'])->save();

        return response()->json(['message' => 'Email diabaikan.']);
    }

    public function reanalyze(Request $request, EmailTransactionImport $import, GmailSyncService $sync): JsonResponse
    {
        abort_unless($import->user_id === $request->user()->id, 404);
        abort_unless($import->status === 'needs_review', 409);

        $import = $sync->reanalyzeImport($import);

        return response()->json([
            'message' => 'Analisis Gemini selesai. Periksa kembali usulan sebelum mencatat.',
            'data' => [
                'id' => $import->id,
                'account_id' => $import->account_id,
                'related_account_id' => $import->related_account_id,
                'amount' => $import->amount,
                'type' => $import->type,
                'direction' => $import->direction,
                'method' => $import->method,
                'counterparty_bank_code' => $import->counterparty_bank_code,
                'counterparty_name' => $import->counterparty_name,
                'counterparty_last_four' => $import->counterparty_last_four,
                'ai_confidence' => $import->ai_confidence,
                'ai_reason' => $import->ai_reason,
                'date' => $import->transaction_date?->format('Y-m-d'),
                'note' => $import->note,
                'reason' => $import->review_reason,
            ],
        ]);
    }

    public function disconnect(Request $request, EmailConnection $connection, GmailSyncService $sync): JsonResponse
    {
        abort_unless($connection->user_id === $request->user()->id, 404);
        $sync->stopWatch($connection);
        $revoked = $sync->revoke($connection);
        $connection->delete();

        return response()->json(['message' => $revoked
            ? 'Koneksi email diputus dan izin Google dicabut. Transaksi yang sudah dicatat tetap tersimpan.'
            : 'Koneksi email dan token lokal dihapus. Jika perlu, cabut akses Ledger juga dari pengaturan keamanan Google. Transaksi yang sudah dicatat tetap tersimpan.']);
    }
}
