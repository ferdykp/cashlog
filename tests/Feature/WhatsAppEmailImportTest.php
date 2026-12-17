<?php

namespace Tests\Feature;

use App\Jobs\SendProactiveWhatsAppMessage;
use App\Models\EmailConnection;
use App\Models\EmailTransactionImport;
use App\Models\User;
use App\Models\WhatsAppConnection;
use App\Services\WhatsApp\EmailImportWhatsAppService;
use App\Services\WhatsApp\WhatsAppMessageProcessor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class WhatsAppEmailImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_imports_are_queued_one_at_a_time_and_confirmed_by_reply(): void
    {
        Queue::fake();
        $user = User::factory()->create();
        $phone = '62812'.random_int(1000000, 9999999);
        WhatsAppConnection::create(['user_id' => $user->id, 'phone_number' => $phone, 'status' => 'connected', 'verified_at' => now()]);
        $account = $user->accounts()->create(['name' => 'BCA', 'type' => 'bank', 'balance' => 100000]);
        $mail = EmailConnection::create(['user_id' => $user->id, 'provider' => 'gmail', 'email' => 'a@gmail.com', 'refresh_token' => 't']);
        $make = fn (string $id, string $amount) => EmailTransactionImport::create([
            'user_id' => $user->id, 'email_connection_id' => $mail->id, 'gmail_message_id' => $id, 'bank_code' => 'bca', 'bank_name' => 'BCA',
            'account_id' => $account->id, 'amount' => $amount, 'type' => 'expense', 'direction' => 'outgoing', 'method' => 'qris',
            'transaction_date' => '2026-12-08', 'note' => 'Kopi '.$id, 'status' => 'needs_review',
        ]);
        $first = $make('m1', '10000.00');
        $second = $make('m2', '20000.00');
        $service = app(EmailImportWhatsAppService::class);

        $service->notifyNext($user);
        $service->notifyNext($user); // belum dijawab: tidak boleh kirim yang kedua
        Queue::assertPushed(SendProactiveWhatsAppMessage::class, 1);

        $processor = app(WhatsAppMessageProcessor::class);
        $this->assertStringContainsString('kecatat', $processor->handle($phone, '1'));
        $this->assertSame('posted', $first->fresh()->status);
        $this->assertSame('90000.00', $account->fresh()->balance);
        Queue::assertPushed(SendProactiveWhatsAppMessage::class, 2); // yang kedua baru dikirim setelah dijawab

        $this->assertStringContainsString('diabaikan', $processor->handle($phone, '2'));
        $this->assertSame('ignored', $second->fresh()->status);
        $this->assertSame('90000.00', $account->fresh()->balance);
    }
}
