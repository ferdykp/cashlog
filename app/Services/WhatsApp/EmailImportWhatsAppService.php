<?php

namespace App\Services\WhatsApp;

use App\Models\EmailTransactionImport;
use App\Models\User;
use App\Models\WhatsAppConnection;
use App\Services\Email\GmailSyncService;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Konfirmasi transaksi dari email lewat WhatsApp. Antrean: hanya satu impor
 * yang menunggu jawaban pada satu waktu; yang berikutnya dikirim setelah dijawab.
 */
class EmailImportWhatsAppService
{
    public function __construct(private ProactiveWhatsAppService $proactive, private GmailSyncService $sync) {}

    /** Kirim impor berikutnya bila tidak ada yang sedang menunggu jawaban. */
    public function notifyNext(User $user): void
    {
        $enabled = WhatsAppConnection::where('user_id', $user->id)->where('status', 'connected')
            ->where('email_imports_enabled', true)->exists();
        if (! $enabled || $this->head($user)) {
            return;
        }

        // shortcut: backlog lama (> 3 hari) tidak dikirim, hanya di aplikasi; ubah bila perlu.
        $next = EmailTransactionImport::where('user_id', $user->id)->where('status', 'needs_review')
            ->whereNull('whatsapp_notified_at')->where('created_at', '>=', now()->subDays(3))
            ->whereNotNull('account_id')->whereNotNull('type')->whereNotNull('amount')
            ->with(['account:id,name', 'relatedAccount:id,name'])->orderBy('id')->first();
        // Klaim atomik supaya dua sync bersamaan tidak mengirim dobel.
        if (! $next || ! EmailTransactionImport::whereKey($next->id)->whereNull('whatsapp_notified_at')->update(['whatsapp_notified_at' => now()])) {
            return;
        }

        $this->proactive->queue($user, 'email_import', (string) $next->id, WhatsAppMessageFormat::message('Transaksi dari email',
            WhatsAppMessageFormat::details([
                'type' => $next->type, 'amount' => $next->amount,
                'account_name' => $next->account?->name, 'related_account_name' => $next->relatedAccount?->name,
                'date' => $next->transaction_date?->toDateString() ?? WhatsAppMessageFormat::today()->toDateString(),
                'note' => $next->note,
            ]),
            $next->review_reason ? '_'.WhatsAppMessageFormat::text($next->review_reason).'_' : '',
            'Balas *1* buat simpan atau *2* buat abaikan.'));
    }

    /** Impor yang sudah dikirim dan masih menunggu jawaban. */
    public function head(User $user): ?EmailTransactionImport
    {
        return EmailTransactionImport::where('user_id', $user->id)->where('status', 'needs_review')
            ->whereNotNull('whatsapp_notified_at')->orderBy('id')->first();
    }

    public function answer(User $user, EmailTransactionImport $import, bool $confirm): string
    {
        if (! $confirm) {
            $import->forceFill(['status' => 'ignored'])->save();
            $this->notifyNext($user);

            return WhatsAppMessageFormat::message('Oke, diabaikan', 'Email itu nggak dicatat.');
        }

        try {
            $this->sync->postImport(
                $import->connection, $import, $import->account_id, $import->related_account_id, $import->direction, $import->type,
                (string) $import->amount, $import->transaction_date?->toDateString() ?? WhatsAppMessageFormat::today()->toDateString(),
                $import->note ?? 'Transaksi dari Gmail',
            );
        } catch (HttpException) {
            $import->forceFill(['status' => 'ignored'])->save();
            $this->notifyNext($user);

            return WhatsAppMessageFormat::message('Nggak bisa disimpan', 'Transaksi dari email ini udah diproses atau dompetnya berubah.', 'Cek lewat menu *Email* di aplikasi Ledger.');
        }
        $this->notifyNext($user);

        return WhatsAppMessageFormat::message('Beres, udah kecatat ✅', 'Transaksi dari email tersimpan. Saldo dompetmu ikut ke-update.', 'Cek saldo dengan *dompet*.');
    }
}
