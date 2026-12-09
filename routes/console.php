<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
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
