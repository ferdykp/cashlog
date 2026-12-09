<?php

namespace App\Services;

use App\Models\TransactionImport;
use App\Models\User;
use App\Services\Email\GmailSyncService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

class AccountDeletionService
{
    /**
     * Tabel yang merujuk akun/transaksi/aset dengan restrictOnDelete. Baris
     * milik user dihapus eksplisit dengan urutan ini sebelum user dihapus,
     * supaya cascade dari tabel users tidak tertahan foreign key.
     */
    private const RESTRICTED_TABLES = [
        'asset_refunds',
        'goal_asset_allocations',
        'goal_cash_allocations',
        'asset_transactions',
        'transactions',
    ];

    public function __construct(private GmailSyncService $gmail) {}

    public function blockingReason(User $user): ?string
    {
        $sharedWithOthers = DB::table('shared_financial_workspace_members as mine')
            ->join('shared_financial_workspace_members as other', 'other.workspace_id', '=', 'mine.workspace_id')
            ->where('mine.user_id', $user->id)
            ->where('other.user_id', '!=', $user->id)
            ->exists();

        return $sharedWithOthers
            ? 'Anda masih tergabung di ruang Keuangan Bersama dengan anggota lain. Selesaikan porsi Anda dan keluarkan/hapus ruang tersebut terlebih dahulu.'
            : null;
    }

    public function delete(User $user): void
    {
        $reason = $this->blockingReason($user);
        abort_if($reason !== null, 409, $reason);

        // Panggilan jaringan ke Google dilakukan sebelum transaksi database.
        foreach ($user->emailConnections()->get() as $connection) {
            try {
                $this->gmail->stopWatch($connection);
                $this->gmail->revoke($connection);
            } catch (Throwable $error) {
                Log::info('Gmail cleanup failed during account deletion.', ['connection_id' => $connection->id, 'exception' => class_basename($error)]);
            }
        }

        $privateFiles = TransactionImport::where('user_id', $user->id)->whereNotNull('file_path')->whereNull('file_deleted_at')->pluck('file_path')->all();
        $avatar = $user->avatar && ! filter_var($user->avatar, FILTER_VALIDATE_URL) ? $user->avatar : null;

        DB::transaction(function () use ($user) {
            $user = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            abort_if($this->blockingReason($user) !== null, 409, $this->blockingReason($user));

            foreach (self::RESTRICTED_TABLES as $table) {
                DB::table($table)->where('user_id', $user->id)->delete();
            }
            $user->tokens()->delete();
            if (config('session.driver') === 'database') {
                DB::connection(config('session.connection'))->table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
            }
            // Sisa data (akun, kategori, anggaran, target, tagihan, WhatsApp, Gmail, ruang bersama milik sendiri) ikut terhapus lewat cascade.
            $user->delete();
        }, 3);

        // File baru dihapus setelah data terhapus, sehingga kegagalan DB tidak meninggalkan data tanpa file.
        foreach ($privateFiles as $path) {
            Storage::disk('private')->delete($path);
        }
        if ($avatar) {
            Storage::disk('public')->delete($avatar);
        }
    }
}
