<?php

use App\Http\Controllers\HealthController;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('bills:process-automatic-payments')
    ->dailyAt('00:05')
    ->timezone('Asia/Jakarta');

Schedule::command('ocr:cleanup-expired')
    ->dailyAt('02:15')
    ->timezone('Asia/Jakarta')
    ->withoutOverlapping();

Schedule::command('share-target:cleanup')
    ->dailyAt('02:20')
    ->timezone('Asia/Jakarta')
    ->withoutOverlapping();

// With Pub/Sub push, polling is only a safety net; without it, poll more often.
Schedule::command('gmail:sync')
    ->cron(config('services.gmail.pubsub_topic') ? '*/15 * * * *' : '*/5 * * * *')
    ->timezone('Asia/Jakarta')
    ->withoutOverlapping();

// Detak scheduler untuk /health: kalau cron mati, uptime monitor ikut tahu.
Schedule::call(fn () => Cache::forever(HealthController::SCHEDULER_HEARTBEAT_KEY, now()->toIso8601String()))
    ->name('scheduler-heartbeat')
    ->everyMinute();

Schedule::command('db:backup')
    ->dailyAt('03:00')
    ->timezone('Asia/Jakarta')
    ->withoutOverlapping();

// Pesan WhatsApp proaktif (opt-in per pengguna; jeda acak antar penerima lewat antrean).
// Harga emas: pagi setelah Logam Mulia memperbarui harga, dan sore untuk koreksi.
Schedule::command('prices:gold')->twiceDaily(9, 15)->timezone('Asia/Jakarta')->withoutOverlapping();
Schedule::command('whatsapp:notify weekly-recap')->weeklyOn(1, '08:00')->timezone('Asia/Jakarta')->withoutOverlapping();
Schedule::command('whatsapp:notify due-reminders')->dailyAt('08:30')->timezone('Asia/Jakarta')->withoutOverlapping();
Schedule::command('whatsapp:notify budget-alerts')->dailyAt('19:00')->timezone('Asia/Jakarta')->withoutOverlapping();
