<?php

namespace App\Console\Commands;

use App\Services\WhatsApp\ProactiveWhatsAppService;
use App\Services\WhatsApp\WhatsAppMessageFormat;
use Illuminate\Console\Command;

class SendWhatsAppNotifications extends Command
{
    protected $signature = 'whatsapp:notify {type : weekly-recap|budget-alerts|due-reminders}';

    protected $description = 'Antrekan pesan WhatsApp proaktif (opt-in) dengan jeda antar penerima';

    public function handle(ProactiveWhatsAppService $service): int
    {
        $today = WhatsAppMessageFormat::today();
        $queued = 0;
        $type = $this->argument('type');
        $preference = match ($type) {
            'weekly-recap' => 'weekly_recap_enabled',
            'budget-alerts' => 'budget_alerts_enabled',
            'due-reminders' => 'due_reminders_enabled',
            default => null,
        };
        if (! $preference) {
            $this->error('Jenis tidak dikenal: '.$type);

            return self::INVALID;
        }

        foreach ($service->recipients($preference) as $connection) {
            $user = $connection->user;
            if (! $user) {
                continue;
            }
            try {
                if ($type === 'weekly-recap') {
                    $queued += (int) $service->queue($user, 'weekly_recap', $today->format('o-\\WW'), $service->weeklyRecap($user, $today));
                } elseif ($type === 'budget-alerts') {
                    foreach ($service->budgetAlerts($user, $today) as $alert) {
                        $queued += (int) $service->queue($user, 'budget_alert', $alert['key'], $alert['text']);
                    }
                } else {
                    if ($text = $service->dueReminder($user, $today)) {
                        $queued += (int) $service->queue($user, 'due_reminder', $today->toDateString(), $text);
                    }
                    if ($text = $service->assetUpdateReminder($user, $today)) {
                        $queued += (int) $service->queue($user, 'asset_update', $today->format('Y-m'), $text);
                    }
                }
            } catch (\Throwable $e) {
                report($e);
            }
        }
        $this->info("Diantrekan: {$queued}");

        return self::SUCCESS;
    }
}
