<?php

namespace App\Http\Controllers;

use App\Console\Commands\BackupDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Endpoint untuk uptime monitor (UptimeRobot, Better Stack, dsb). Membalas 503
 * bila database mati atau scheduler berhenti, supaya monitor ikut berbunyi.
 * Hanya mengembalikan status ok/gagal per cek, tanpa detail internal.
 */
class HealthController extends Controller
{
    public const SCHEDULER_HEARTBEAT_KEY = 'ops:scheduler-heartbeat';

    public function __invoke(): JsonResponse
    {
        $checks = ['database' => $this->database(), 'scheduler' => $this->scheduler(), 'backup' => $this->backup()];
        // Backup basi tidak mematikan aplikasi: dilaporkan, tapi tidak membuat 503.
        $healthy = $checks['database'] !== 'fail' && $checks['scheduler'] !== 'fail';

        return response()->json([
            'status' => $healthy ? ($checks['backup'] === 'fail' ? 'degraded' : 'ok') : 'fail',
            'checks' => $checks,
        ], $healthy ? 200 : 503)->header('Cache-Control', 'no-store');
    }

    private function database(): string
    {
        try {
            DB::select('select 1');

            return 'ok';
        } catch (\Throwable) {
            return 'fail';
        }
    }

    private function scheduler(): string
    {
        $beat = Cache::get(self::SCHEDULER_HEARTBEAT_KEY);
        if (! $beat) {
            return 'unknown'; // baru deploy / cron belum pernah jalan
        }

        return Carbon::parse($beat)->gt(now()->subMinutes(10)) ? 'ok' : 'fail';
    }

    private function backup(): string
    {
        $last = Cache::get(BackupDatabase::LAST_SUCCESS_KEY);
        if (! $last) {
            return 'unknown';
        }

        return Carbon::parse($last)->gt(now()->subHours((int) config('backup.max_age_hours', 30))) ? 'ok' : 'fail';
    }
}
