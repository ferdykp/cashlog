<?php

namespace App\Services\WhatsApp;

use App\Models\ConversationSession;
use App\Models\User;
use App\Models\WhatsAppConnection;
use App\Models\WhatsAppMessage;
use App\Services\AI\GeminiParser;
use App\Services\QuickAdd\QuickAddParser;
use App\Services\TransactionService;
use App\Support\TransactionRules;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class WhatsAppMessageProcessor
{
    private const CONFIRM = [
        '1',
        'confirm',
        'konfirmasi',
        'ya',
        'yes',
    ];

    private const CANCEL = [
        '2',
        '3',
        'cancel',
        'batal',
    ];

    /** Hasil AI yang sudah diambil di luar transaksi database (['value' => ?array]). */
    private ?array $prefetchedAi = null;

    private bool $deferAi = false;

    public function __construct(
        private QuickAddParser $parser,
        private GeminiParser $aiParser,
        private TransactionService $transactions,
        private WhatsAppCommandService $commands,
        private EmailImportWhatsAppService $emailImports,
    ) {}

    /**
     * Proses satu pesan masuk. Bila $messageId diberikan, pesan ditandai selesai
     * di transaksi yang sama dengan perubahan datanya, sehingga pengiriman ulang
     * webhook tidak pernah memproses pesan dua kali.
     *
     * Panggilan AI (bisa sampai belasan detik) tidak pernah dilakukan di dalam
     * transaksi: bila draf butuh AI, transaksi pertama dibatalkan, AI dipanggil
     * tanpa lock, lalu pesan diproses ulang memakai hasil itu.
     */
    public function handle(string $phone, string $text, ?int $messageId = null): ?string
    {
        $this->prefetchedAi = null;
        $this->deferAi = true;

        try {
            try {
                return $this->process($phone, $text, $messageId);
            } catch (AiLookupRequired $required) {
                $user = User::findOrFail($required->userId);
                $this->prefetchedAi = ['value' => $this->aiParser->parse($user, $text)];

                return $this->process($phone, $text, $messageId);
            }
        } finally {
            $this->prefetchedAi = null;
            $this->deferAi = false;
        }
    }

    private function process(string $phone, string $text, ?int $messageId): ?string
    {
        return DB::transaction(function () use ($phone, $text, $messageId) {
            $message = $messageId !== null
                ? WhatsAppMessage::whereKey($messageId)->lockForUpdate()->firstOrFail()
                : null;
            if ($message?->processed_at) {
                return $message->reply_text;
            }

            $reply = $this->reply($phone, $text);
            $message?->update(['processed_at' => now(), 'reply_text' => $reply]);

            return $reply;
        }, 3);
    }

    private function reply(string $phone, string $text): ?string
    {
        $connection = WhatsAppConnection::where(
            'phone_number',
            $phone
        )->where('status', 'connected')->first();

        if (preg_match('/^LINK(?:\s|$)/i', trim($text))) {
            return WhatsAppMessageFormat::message('Hubungkan WhatsApp', 'Nomor ini belum terhubung ke Ledger nih.', 'Buka *Pengaturan → WhatsApp* di aplikasi, terus verifikasi pakai kode OTP. Habis itu kamu bisa langsung nyatat dari sini.');
        }

        // A shared WhatsApp inbox can receive ordinary personal chats too.
        // Keep unknown senders silent unless they explicitly ask to link.
        if (! $connection) {
            return null;
        }

        $user = User::whereKey($connection->user_id)
            ->lockForUpdate()
            ->firstOrFail();

        $connection = WhatsAppConnection::whereKey($connection->id)
            ->where('phone_number', $phone)
            ->where('status', 'connected')
            ->lockForUpdate()
            ->first();

        if (! $connection) {
            return WhatsAppMessageFormat::message('Koneksi putus', 'WhatsApp kamu lagi nggak terhubung ke Ledger.', 'Verifikasi ulang lewat *Pengaturan → WhatsApp*, terus coba lagi ya.');
        }

        $connection->update([
            'last_message_at' => now(),
        ]);

        $session = ConversationSession::firstOrCreate(
            ['user_id' => $user->id],
            ['channel' => 'whatsapp', 'state' => 'idle']
        );

        $session = ConversationSession::whereKey($session->id)
            ->lockForUpdate()
            ->firstOrFail();

        if ($session->expires_at?->isPast()) {
            $this->clear($session);
        }

        $command = Str::lower(trim($text));

        $informationalReply = $this->commands->respond(
            $user,
            $command
        );

        if ($informationalReply !== null) {
            return $informationalReply;
        }

        if ($session->state === 'waiting_confirmation') {
            return $this->confirmation(
                $user,
                $session,
                $command
            );
        }

        $isAnswer = in_array($command, [...self::CONFIRM, ...self::CANCEL], true);
        if ($isAnswer && $import = $this->emailImports->head($user)) {
            return $this->emailImports->answer($user, $import, in_array($command, self::CONFIRM, true));
        }

        if ($isAnswer) {
            return WhatsAppMessageFormat::message('Nggak ada yang perlu dikonfirmasi', 'Lagi nggak ada transaksi yang nunggu jawabanmu. Kalau tadi udah lewat 30 menit, kirim ulang aja transaksinya.', 'Misalnya *makan 35rb gopay*. Contoh lain ada di *bantuan*.');
        }

        return $this->draft(
            $user,
            $session,
            trim($text)
        );
    }

    private function draft(
        User $user,
        ConversationSession $session,
        string $text
    ): string {
        $accounts = $user->accounts()
            ->where('is_archived', false)
            ->get();

        $draft = $this->parser->parse($user, $text);
        if ($draft['ambiguous_account'] ?? false) {
            return WhatsAppMessageFormat::message('Dompetnya yang mana?', 'Ada lebih dari satu dompet di pesanmu, jadi belum aku catat.', 'Pemasukan atau pengeluaran cukup pakai satu dompet. Kalau mau mindahin saldo, tulis *transfer 50rb bca ke gopay*.');
        }
        if (! empty($draft['date_error'])) {
            return WhatsAppMessageFormat::message('Tanggalnya belum kebaca', 'Tanggal “'.WhatsAppMessageFormat::text($draft['date_error']).'” belum bisa aku baca.', 'Pakai *tanggal: hari ini*, *tanggal: kemarin*, *tanggal: 24-11-2026*, atau *tanggal: 2026-11-24* ya.');
        }
        if (empty($draft['amount']) && preg_match('/\d/u', $text)) {
            return WhatsAppMessageFormat::message('Nominalnya belum kebaca', 'Tulis satu nominal ya, misalnya *35rb*, *35000*, atau *50.000,50*.', 'Kirim ulang aja. Tenang, belum ada yang kecatat.');
        }

        /*
         * Deteksi pemasukan eksplisit.
         *
         * Contoh:
         * - uang sate 141rb masuk ke bca
         * - gaji 5jt masuk bca
         * - terima transfer 200rb dari teman ke bca
         *
         * Hanya ubah jenis transaksi apabila kalimat
         * jelas menunjukkan penerimaan uang.
         */
        if ($this->isIncomingMoney($text) && ($draft['type'] !== 'transfer'
            || (empty($draft['related_account_id']) && preg_match('/\b(?:terima\s+transfer|ditransfer)\b/iu', $text)))) {
            $draft['type'] = 'income';

            // Kategori pengeluaran tidak boleh dipakai
            // untuk transaksi pemasukan.
            if (! empty($draft['category_id'])) {
                $category = $user->categories()
                    ->whereKey($draft['category_id'])
                    ->where('type', 'income')
                    ->first();

                if (! $category) {
                    $draft['category_id'] = null;
                    $draft['category_name'] = null;
                }
            }

            $account = $this->findIncomingAccount(
                $accounts,
                $text
            );

            if ($account) {
                $draft['account_id'] = $account->id;
            }

            // Jika field inti sudah lengkap, tidak perlu
            // memanggil Gemini hanya karena confidence rendah.
            if (
                ! empty($draft['amount'])
                && ! empty($draft['account_id'])
            ) {
                $draft['confidence'] = 1;
            }

            $draft['source'] = 'incoming-rule';
        }

        if (($draft['category_requested'] ?? null) !== null && $draft['type'] === 'transfer') {
            return WhatsAppMessageFormat::message('Transfer nggak perlu kategori', 'Transfer antar-dompet nggak pakai kategori, jadi hapus aja bagian *kategori:*-nya.', 'Contoh: *transfer 50rb bca ke gopay*.');
        }

        /*
         * Gemini handles missing fields, unclassified descriptions, and
         * explicit names that did not match. It selects only canonical
         * values from the user's lists.
         *
         * Jangan mengubah arah transfer menggunakan AI.
         */
        $needsAi = $draft['type'] !== 'transfer'
            && (
                empty($draft['amount'])
                || empty($draft['account_id'])
                || (empty($draft['category_id']) && $user->categories()->where('type', $draft['type'])->exists())
                || (
                    ($draft['confidence'] ?? 0) < 0.75
                    && ! $this->isIncomingMoney($text)
                )
            );

        if ($needsAi) {
            $draft = $this->mergeAi(
                $user,
                $draft,
                $text
            );
        }

        if (($draft['category_requested'] ?? null) !== null && empty($draft['category_id'])) {
            $typeLabel = $draft['type'] === 'income' ? 'pemasukan' : 'pengeluaran';
            $categoryNames = $user->categories()
                ->where('type', $draft['type'])
                ->orderBy('name')
                ->pluck('name')
                ->map(fn ($name) => WhatsAppMessageFormat::text($name))
                ->implode(', ');

            return WhatsAppMessageFormat::message('Kategori belum cocok', '“'.WhatsAppMessageFormat::text($draft['category_requested']).'” nggak ada di kategori '.$typeLabel.' kamu.',
                $categoryNames !== '' ? 'Pilih salah satu: '.$categoryNames.'.' : 'Kamu belum punya kategori '.$typeLabel.'. Bikin dulu di aplikasi Ledger ya.',
                'Kirim ulang pakai *kategori: [nama persis]*. Daftar lengkapnya ada di perintah *kategori*.');
        }

        if (empty($draft['amount']) && empty($draft['account_id'])) {
            return WhatsAppMessageFormat::message('Hmm, belum nangkep', 'Aku belum nangkep maksudnya 🤔', 'Coba tulis kayak *makan 35rb gopay*, atau ketik *bantuan* buat lihat contohnya.');
        }

        if (
            $draft['type'] !== 'transfer'
            && empty($draft['account_id'])
            && preg_match(
                '/\b\d[\d.,]*\s*(?:rb|ribu|k|jt|juta)?\s+'
                    .'(?:(?:masuk|dari|pakai|via|ke|di)\s+)?'
                    .'([\pL][\pL\pN ._-]{0,39})$/iu',
                $text,
                $match
            )
        ) {
            return WhatsAppMessageFormat::message('Dompetnya nggak ketemu', 'Aku nggak nemu dompet bernama “'.WhatsAppMessageFormat::text(trim($match[1])).'”.', 'Ketik *dompet* buat lihat namanya, terus kirim ulang ya.');
        }

        $payload = $this->payload($draft);

        $validator = Validator::make(
            $payload,
            TransactionRules::forUser(
                $user,
                $payload['type']
            )
        );

        if ($validator->fails()) {
            return WhatsAppMessageFormat::message('Ada detail yang belum pas', 'Nominal, tanggal, kategori, atau dompetnya belum valid, jadi belum aku catat.', "*Coba tulis kayak gini*\n• makan 35rb gopay\n• gaji 5jt masuk bca\n• transfer 50rb bca ke gopay", 'Nama dompetmu bisa dicek lewat *dompet*.');
        }

        $account = $accounts->firstWhere(
            'id',
            $payload['account_id']
        );

        $target = $accounts->firstWhere(
            'id',
            $payload['to_account_id']
        );

        if (
            ! $account
            || (
                $payload['type'] === 'transfer'
                && ! $target
            )
        ) {
            return WhatsAppMessageFormat::message('Dompetnya udah nggak aktif', 'Dompet di pesan ini udah nggak aktif di Ledger.', 'Ketik *dompet* buat lihat yang masih aktif, terus kirim ulang ya.');
        }

        $draft['category_name'] = $payload['category_id'] ? $user->categories()->find($payload['category_id'])?->name : null;
        $draft['account_name'] = $account->name;
        $draft['related_account_name'] = $target?->name;

        $session->update([
            'state' => 'waiting_confirmation',
            'context' => $draft,
            'expires_at' => now()->addMinutes(30),
        ]);

        return WhatsAppMessageFormat::message('Udah bener?', 'Cek dulu sebelum aku simpan ya.', WhatsAppMessageFormat::details($draft), WhatsAppMessageFormat::actions());
    }

    /*
     * Membedakan penerimaan uang dari transfer
     * antar-dompet.
     */
    private function isIncomingMoney(string $text): bool
    {
        $text = Str::lower(trim($text));

        // Transfer eksplisit dari dompet sendiri
        // tidak boleh diubah menjadi pemasukan.
        if (preg_match(
            '/\b(?:transfer|pindah(?:kan)?\s+saldo)\s+'
                .'\d[\d.,]*\s*(?:rb|ribu|k|jt|juta)?\s+'
                .'[\pL\pN_-]+\s+ke\s+[\pL\pN_-]+/iu',
            $text
        )) {
            return false;
        }

        return (bool) preg_match(
            '/\b(?:'
                .'masuk(?:\s+ke)?'
                .'|pemasukan'
                .'|pendapatan'
                .'|terima\s+transfer'
                .'|ditransfer'
                .'|uang\s+masuk'
                .'|gaji'
                .')\b/iu',
            $text
        );
    }

    /*
     * Cari dompet tujuan berdasarkan nama dompet
     * aktif yang benar-benar dimiliki user.
     */
    private function findIncomingAccount(
        $accounts,
        string $text
    ) {
        $normalized = Str::lower(trim($text));

        // Utamakan nama terpanjang agar nama dompet
        // yang mirip tidak salah terpilih.
        $sorted = $accounts->sortByDesc(
            fn ($account) => mb_strlen($account->name)
        );

        foreach ($sorted as $account) {
            $name = Str::lower(trim($account->name));

            if ($name === '') {
                continue;
            }

            $escaped = preg_quote($name, '/');

            if (preg_match(
                '/(?:^|[^\pL\pN])'
                    .$escaped
                    .'(?=$|[^\pL\pN])/iu',
                $normalized
            )) {
                return $account;
            }
        }

        return null;
    }

    private function confirmation(
        User $user,
        ConversationSession $session,
        string $command
    ): string {
        if (in_array($command, self::CANCEL, true)) {
            $this->clear($session);

            return WhatsAppMessageFormat::message('Oke, dibatalin', 'Transaksinya nggak dicatat, saldo kamu tetap aman.', 'Kirim transaksi baru kapan aja.');
        }

        if (! in_array($command, self::CONFIRM, true)) {
            return WhatsAppMessageFormat::message('Masih ada yang nunggu', 'Transaksi terakhirmu belum dijawab nih 👆', 'Balas *1* buat simpan atau *2* buat batal dulu ya. Mau ubah detail? Batalin, terus kirim ulang.');
        }

        $payload = $this->payload(
            $session->context ?? []
        );

        $validator = Validator::make(
            $payload,
            TransactionRules::forUser(
                $user,
                $payload['type']
            )
        );

        $ids = array_filter([
            $payload['account_id'],
            $payload['to_account_id'],
        ]);

        $active = $user->accounts()
            ->whereIn('id', $ids)
            ->where('is_archived', false)
            ->count();

        if (
            $validator->fails()
            || $active !== count(array_unique($ids))
        ) {
            $this->clear($session);

            return WhatsAppMessageFormat::message('Perlu dikirim ulang', 'Detailnya udah nggak valid, mungkin dompetnya berubah. Saldo kamu belum berubah.', 'Kirim ulang transaksinya ya. Cek nama dompet lewat *dompet*.');
        }

        $transaction = $this->transactions
            ->createTransaction(
                $user,
                $validator->validated()
            );

        $this->clear($session);

        return WhatsAppMessageFormat::message('Beres, udah kecatat ✅',
            WhatsAppMessageFormat::details([
                'type' => $transaction->type, 'amount' => $transaction->amount,
                'account_name' => $transaction->account?->name,
                'related_account_name' => $transaction->relatedAccount?->name,
                'category_name' => $transaction->category?->name,
                'date' => $transaction->date->toDateString(), 'note' => $transaction->note,
            ]),
            'Saldo dompetmu ikut ke-update. Mau cek? Ketik *dompet*.');
    }

    private function payload(array $draft): array
    {
        return [
            'type' => $draft['type'] ?? null,
            'account_id' => $draft['account_id'] ?? null,
            'to_account_id' => ($draft['type'] ?? null) === 'transfer'
                ? ($draft['related_account_id'] ?? null)
                : null,
            'category_id' => $draft['category_id'] ?? null,
            'amount' => $draft['amount'] ?? null,
            'date' => $draft['date'] ?? WhatsAppMessageFormat::today()->toDateString(),
            'note' => $draft['note'] ?? null,
        ];
    }

    private function clear(ConversationSession $session): void
    {
        $session->update([
            'state' => 'idle',
            'context' => null,
            'expires_at' => null,
        ]);
    }

    private function mergeAi(
        User $user,
        array $draft,
        string $text
    ): array {
        if ($this->prefetchedAi !== null) {
            $ai = $this->prefetchedAi['value'];
        } elseif ($this->deferAi) {
            throw new AiLookupRequired($user->id);
        } else {
            $ai = $this->aiParser->parse($user, $text);
        }

        if (! $ai) {
            return $draft;
        }

        if (empty($draft['amount'])) {
            $draft['amount'] = $ai['amount'] ?? null;
        }

        if (
            empty($draft['account_id'])
            && ! empty($ai['account_name'])
        ) {
            $account = $user->accounts()
                ->where('is_archived', false)
                ->whereRaw(
                    'LOWER(name) = ?',
                    [Str::lower($ai['account_name'])]
                )
                ->first();

            $draft['account_id'] = $account?->id;
        }

        // Jangan izinkan AI mengubah jenis transaksi
        // yang sudah ditentukan oleh parser lokal.
        if (
            empty($draft['category_id'])
            && ! empty($ai['category_name'])
        ) {
            $category = $user->categories()
                ->where('type', $draft['type'])
                ->whereRaw(
                    'LOWER(name) = ?',
                    [Str::lower($ai['category_name'])]
                )
                ->first();

            $draft['category_id'] = $category?->id;
            $draft['category_name'] = $category?->name;
        }

        $draft['source'] = 'rule+gemini';

        return $draft;
    }
}
