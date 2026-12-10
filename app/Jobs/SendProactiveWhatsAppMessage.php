<?php

namespace App\Jobs;

use App\Models\WhatsAppConnection;
use App\Services\WhatsApp\EvolutionProvider;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

class SendProactiveWhatsAppMessage implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 60;

    public function __construct(public int $logId, public int $userId, public string $text) {}

    public function handle(EvolutionProvider $whatsapp): void
    {
        $connection = WhatsAppConnection::where('user_id', $this->userId)->where('status', 'connected')->first();
        if (! $connection) {
            DB::table('whatsapp_proactive_messages')->where('id', $this->logId)->update(['status' => 'skipped', 'updated_at' => now()]);

            return;
        }
        if (! $whatsapp->sendText($connection->phone_number, $this->text)) {
            throw new \RuntimeException('Pesan WhatsApp proaktif gagal dikirim.');
        }
        DB::table('whatsapp_proactive_messages')->where('id', $this->logId)->update(['status' => 'sent', 'sent_at' => now(), 'updated_at' => now()]);
    }

    public function failed(): void
    {
        DB::table('whatsapp_proactive_messages')->where('id', $this->logId)->update(['status' => 'failed', 'updated_at' => now()]);
    }
}
