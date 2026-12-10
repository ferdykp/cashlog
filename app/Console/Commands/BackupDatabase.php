<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;

/**
 * Backup harian database ke disk lokal (storage/app/private/backups), lalu
 * opsional disalin ke tempat lain lewat rclone (misalnya Google Drive atau
 * Cloudflare R2). Backup lama dihapus otomatis sesuai BACKUP_KEEP_DAYS.
 */
class BackupDatabase extends Command
{
    protected $signature = 'db:backup {--keep= : Jumlah hari backup lokal disimpan} {--connection= : Koneksi database (default: koneksi utama)}';

    protected $description = 'Backup database (gzip) dan salin ke lokasi offsite bila dikonfigurasi';

    public const LAST_SUCCESS_KEY = 'ops:last-backup-at';

    public function handle(): int
    {
        $connection = $this->option('connection') ?: config('database.default');
        $config = config("database.connections.$connection");
        $disk = Storage::disk(config('backup.disk', 'local'));
        $directory = trim((string) config('backup.directory', 'backups'), '/');
        $name = sprintf('ledger-%s-%s.sql.gz', $connection, now()->format('Ymd-His'));
        $tmp = storage_path('app/'.$name);

        try {
            match ($config['driver'] ?? null) {
                'mysql', 'mariadb' => $this->dumpMysql($config, $tmp),
                'sqlite' => $this->dumpSqlite($config, $tmp),
                default => throw new \RuntimeException('Driver database belum didukung untuk backup: '.($config['driver'] ?? '-')),
            };

            $stream = fopen($tmp, 'r');
            $disk->writeStream($directory.'/'.$name, $stream);
            if (is_resource($stream)) {
                fclose($stream);
            }

            if ($remote = config('backup.rclone_remote')) {
                $result = Process::timeout(600)->run([config('backup.rclone_binary', 'rclone'), 'copy', $tmp, $remote]);
                if (! $result->successful()) {
                    throw new \RuntimeException('rclone gagal menyalin backup: '.trim($result->errorOutput()));
                }
            }
        } catch (\Throwable $e) {
            report($e);
            $this->error($e->getMessage());

            return self::FAILURE;
        } finally {
            if (is_file($tmp)) {
                @unlink($tmp);
            }
        }

        $this->prune($disk, $directory, (int) ($this->option('keep') ?? config('backup.keep_days', 14)));
        Cache::forever(self::LAST_SUCCESS_KEY, now()->toIso8601String());
        $this->info('Backup tersimpan: '.$directory.'/'.$name);

        return self::SUCCESS;
    }

    private function dumpMysql(array $config, string $target): void
    {
        // Kredensial lewat file sementara supaya password tidak terlihat di daftar proses.
        $credentials = tempnam(sys_get_temp_dir(), 'ledger-my');
        file_put_contents($credentials, sprintf(
            "[client]\nuser=%s\npassword=%s\nhost=%s\nport=%s\n",
            $config['username'] ?? 'root',
            str_replace(['\\', '"'], ['\\\\', '\\"'], (string) ($config['password'] ?? '')),
            $config['host'] ?? '127.0.0.1',
            $config['port'] ?? '3306',
        ));
        chmod($credentials, 0600);

        try {
            $command = sprintf(
                '%s --defaults-extra-file=%s --single-transaction --quick --routines --no-tablespaces %s | gzip -c > %s',
                escapeshellcmd((string) config('backup.mysqldump_binary', 'mysqldump')),
                escapeshellarg($credentials),
                escapeshellarg((string) $config['database']),
                escapeshellarg($target),
            );
            $result = Process::timeout(900)->run(['bash', '-o', 'pipefail', '-c', $command]);
            if (! $result->successful()) {
                throw new \RuntimeException('mysqldump gagal: '.trim($result->errorOutput()));
            }
        } finally {
            @unlink($credentials);
        }
    }

    private function dumpSqlite(array $config, string $target): void
    {
        $source = (string) $config['database'];
        if ($source === ':memory:' || ! is_file($source)) {
            throw new \RuntimeException('File database SQLite tidak ditemukan.');
        }
        $out = gzopen($target, 'wb9');
        $in = fopen($source, 'rb');
        while (! feof($in)) {
            gzwrite($out, fread($in, 1024 * 512));
        }
        fclose($in);
        gzclose($out);
    }

    private function prune($disk, string $directory, int $keepDays): void
    {
        if ($keepDays < 1) {
            return;
        }
        $cutoff = now()->subDays($keepDays)->getTimestamp();
        foreach ($disk->files($directory) as $file) {
            if (str_starts_with(basename($file), 'ledger-') && $disk->lastModified($file) < $cutoff) {
                $disk->delete($file);
            }
        }
    }
}
