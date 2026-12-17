<?php

namespace Tests\Feature;

use App\Jobs\SendProactiveWhatsAppMessage;
use App\Models\User;
use App\Models\WhatsAppConnection;
use App\Services\WhatsApp\EvolutionProvider;
use App\Services\WhatsApp\ProactiveWhatsAppService;
use App\Services\WhatsApp\WhatsAppMessageProcessor;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class WhatsAppProactiveTest extends TestCase
{
    use RefreshDatabase;

    private function connectedUser(array $prefs = []): User
    {
        $user = User::factory()->create();
        WhatsAppConnection::create(['user_id' => $user->id, 'phone_number' => '62812'.random_int(1000000, 9999999), 'status' => 'connected', 'verified_at' => now()] + $prefs);

        return $user;
    }

    public function test_only_opted_in_users_get_the_weekly_recap_once(): void
    {
        Queue::fake();
        $in = $this->connectedUser(['weekly_recap_enabled' => true]);
        $this->connectedUser();

        $this->artisan('whatsapp:notify', ['type' => 'weekly-recap'])->assertSuccessful();
        $this->artisan('whatsapp:notify', ['type' => 'weekly-recap'])->assertSuccessful();

        Queue::assertPushed(SendProactiveWhatsAppMessage::class, 1);
        Queue::assertPushed(SendProactiveWhatsAppMessage::class, fn ($job) => $job->userId === $in->id && str_contains($job->text, 'Rekap minggu lalu'));
    }

    public function test_weekly_recap_summarises_last_week(): void
    {
        $user = $this->connectedUser();
        $account = $user->accounts()->create(['name' => 'BCA', 'type' => 'bank', 'balance' => '1000000']);
        $food = $user->categories()->create(['name' => 'Makan', 'type' => 'expense']);
        $user->transactions()->create(['account_id' => $account->id, 'category_id' => $food->id, 'type' => 'expense', 'amount' => '75000', 'date' => '2026-12-02']);
        $user->transactions()->create(['account_id' => $account->id, 'type' => 'expense', 'amount' => '50000', 'date' => '2026-11-25']);
        $user->debts()->create(['direction' => 'receivable', 'person_name' => 'Budi', 'amount' => '40000', 'date' => '2026-12-01']);

        $text = app(ProactiveWhatsAppService::class)->weeklyRecap($user, CarbonImmutable::parse('2026-12-07', 'Asia/Jakarta'));

        $this->assertStringContainsString('Keluar: *Rp75.000*', $text);
        $this->assertStringContainsString('50% lebih boros', $text);
        $this->assertStringContainsString('Makan · Rp75.000', $text);
        $this->assertStringContainsString('piutang *Rp40.000*', $text);
    }

    public function test_budget_alerts_fire_at_80_and_100_percent_only_once_each(): void
    {
        Queue::fake();
        $user = $this->connectedUser(['budget_alerts_enabled' => true]);
        $account = $user->accounts()->create(['name' => 'BCA', 'type' => 'bank', 'balance' => '1000000']);
        $food = $user->categories()->create(['name' => 'Makan', 'type' => 'expense']);
        $month = CarbonImmutable::now('Asia/Jakarta')->startOfMonth();
        $user->budgets()->create(['category_id' => $food->id, 'amount_limit' => '100000', 'period' => 'monthly', 'start_date' => $month->toDateString()]);
        $user->transactions()->create(['account_id' => $account->id, 'category_id' => $food->id, 'type' => 'expense', 'amount' => '85000', 'date' => $month->toDateString()]);

        $this->artisan('whatsapp:notify', ['type' => 'budget-alerts']);
        $this->artisan('whatsapp:notify', ['type' => 'budget-alerts']);
        Queue::assertPushed(SendProactiveWhatsAppMessage::class, 1);

        $user->transactions()->create(['account_id' => $account->id, 'category_id' => $food->id, 'type' => 'expense', 'amount' => '20000', 'date' => $month->toDateString()]);
        $this->artisan('whatsapp:notify', ['type' => 'budget-alerts']);
        Queue::assertPushed(SendProactiveWhatsAppMessage::class, 2);
        Queue::assertPushed(SendProactiveWhatsAppMessage::class, fn ($job) => str_contains($job->text, 'jebol'));
    }

    public function test_job_sends_through_evolution_and_marks_the_log(): void
    {
        $user = $this->connectedUser(['due_reminders_enabled' => true]);
        $user->bills()->create(['name' => 'Wifi', 'amount' => '350000', 'due_date' => CarbonImmutable::now('Asia/Jakarta')->addDay()->toDateString(), 'frequency' => 'monthly', 'status' => 'active']);
        $this->mock(EvolutionProvider::class, fn ($mock) => $mock->shouldReceive('sendText')->once()->withArgs(fn ($phone, $text) => str_contains($text, 'Wifi'))->andReturnTrue());

        $this->artisan('whatsapp:notify', ['type' => 'due-reminders'])->assertSuccessful();

        $this->assertDatabaseHas('whatsapp_proactive_messages', ['user_id' => $user->id, 'kind' => 'due_reminder', 'status' => 'sent']);
    }

    public function test_auto_pay_bills_are_announced_the_day_before_and_confirmed_after_payment(): void
    {
        $user = $this->connectedUser();
        $account = $user->accounts()->create(['name' => 'BCA', 'type' => 'bank', 'balance' => '100000']);
        $today = CarbonImmutable::now('Asia/Jakarta');
        $common = ['frequency' => 'monthly', 'status' => 'active', 'auto_pay_enabled' => true, 'auto_pay_account_id' => $account->id];
        $user->bills()->create($common + ['name' => 'Wifi', 'amount' => '350000', 'due_date' => $today->addDay()->toDateString()]);
        $paid = $user->bills()->create($common + ['name' => 'Netflix', 'amount' => '50000', 'due_date' => $today->addMonth()->toDateString()]);
        $paid->payments()->create(['user_id' => $user->id, 'account_id' => $account->id, 'scheduled_for' => $today->toDateString(), 'amount' => '50000', 'status' => 'paid', 'attempted_at' => now('Asia/Jakarta')]);
        $failed = $user->bills()->create($common + ['name' => 'Listrik', 'amount' => '500000', 'due_date' => $today->addMonth()->toDateString()]);
        $failed->payments()->create(['user_id' => $user->id, 'account_id' => $account->id, 'scheduled_for' => $today->toDateString(), 'amount' => '500000', 'status' => 'insufficient_balance', 'attempted_at' => now('Asia/Jakarta')]);

        $text = app(ProactiveWhatsAppService::class)->dueReminder($user);

        $this->assertStringContainsString('Wifi · Rp350.000 dari BCA ⚠️ saldo belum cukup', $text);
        $this->assertStringContainsString('✅ Netflix · Rp50.000 sudah terpotong dari BCA', $text);
        $this->assertStringContainsString('⚠️ Listrik · Rp500.000 belum terpotong', $text);
    }

    public function test_preferences_api_and_stop_command(): void
    {
        $user = $this->connectedUser();
        $this->actingAs($user)->putJson('/api/integrations/whatsapp/preferences', ['weekly_recap_enabled' => true, 'budget_alerts_enabled' => true])
            ->assertOk()->assertJsonPath('data.weekly_recap_enabled', true);

        $phone = WhatsAppConnection::where('user_id', $user->id)->value('phone_number');
        $reply = app(WhatsAppMessageProcessor::class)->handle($phone, 'stop notif');
        $this->assertStringContainsString('Semua pesan otomatis', $reply);
        $this->assertFalse(WhatsAppConnection::where('user_id', $user->id)->value('weekly_recap_enabled'));
    }
}
