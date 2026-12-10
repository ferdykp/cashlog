<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\AutomaticBillPaymentService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InstallmentBillTest extends TestCase
{
    use RefreshDatabase;

    public function test_paying_an_installment_counts_down_until_it_is_finished(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $account = $user->accounts()->create(['name' => 'BCA', 'type' => 'bank', 'balance' => '10000000.00']);

        $bill = $this->postJson('/api/bills', [
            'name' => 'Cicilan HP', 'kind' => 'installment', 'provider' => 'Kredivo', 'amount' => '500000',
            'due_date' => '2026-12-05', 'frequency' => 'monthly', 'installment_count' => 3, 'installments_paid' => 1,
        ])->assertCreated()
            ->assertJsonPath('data.installments_left', 2)
            ->assertJsonPath('data.remaining_debt', '1000000.00')
            ->json('data');

        $this->getJson('/api/bills')->assertJsonPath('summary.installment_debt', '1000000.00');
        $this->getJson('/api/reports/net-worth')->assertJsonPath('data.installment_debt', '1000000.00');

        $this->postJson("/api/bills/{$bill['id']}/paid", ['account_id' => $account->id, 'date' => '2026-12-05'])->assertOk();
        $next = $user->bills()->where('status', 'active')->first();
        $this->assertSame(2, $next->installments_paid);
        $this->assertSame('2027-01-05', $next->due_date->format('Y-m-d'));

        // Cicilan terakhir: tidak ada tagihan bulan berikutnya.
        $this->postJson("/api/bills/{$next->id}/paid", ['account_id' => $account->id, 'date' => '2026-12-06'])->assertOk();
        $this->assertSame(0, $user->bills()->where('status', 'active')->count());
        $this->assertSame(3, $user->bills()->max('installments_paid'));
        $this->getJson('/api/bills')->assertJsonPath('summary.installment_debt', '0.00');
        $this->assertSame('9000000.00', $account->fresh()->balance);
    }

    public function test_regular_bills_ignore_installment_fields(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $this->postJson('/api/bills', [
            'name' => 'Internet', 'kind' => 'regular', 'amount' => '350000', 'due_date' => '2026-12-05',
            'frequency' => 'monthly', 'installment_count' => 12,
        ])->assertCreated()->assertJsonPath('data.installment_count', null)->assertJsonPath('data.remaining_debt', null);
    }

    public function test_regular_auto_pay_bill_with_empty_installment_fields_saves(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $account = $user->accounts()->create(['name' => 'Seabank', 'type' => 'bank', 'balance' => '1489769.00']);

        // Persis seperti form lama: installments_paid 0, installment_count kosong.
        $this->postJson('/api/bills', [
            'name' => 'Spotify', 'kind' => 'regular', 'amount' => '17500', 'due_date' => '2026-12-10', 'frequency' => 'monthly',
            'category' => 'Spotify', 'note' => 'Spotify', 'reminder_enabled' => true, 'auto_pay_enabled' => true,
            'auto_pay_account_id' => $account->id, 'installment_count' => null, 'installments_paid' => 0,
        ])->assertCreated()->assertJsonPath('data.installment_count', null);

        // Tanpa kolom cicilan sama sekali (form baru).
        $this->postJson('/api/bills', [
            'name' => 'Netflix', 'kind' => 'regular', 'amount' => '54000', 'due_date' => '2026-12-12', 'frequency' => 'monthly',
        ])->assertCreated();
    }

    public function test_installment_errors_are_in_indonesian(): void
    {
        $this->actingAs(User::factory()->create());
        $base = ['name' => 'Cicilan HP', 'kind' => 'paylater', 'amount' => '500000', 'due_date' => '2026-12-05', 'frequency' => 'monthly'];

        $this->postJson('/api/bills', $base)->assertUnprocessable()
            ->assertJsonPath('errors.installment_count.0', 'Isi jumlah cicilannya dulu ya, misal 12 kali.');
        $this->postJson('/api/bills', $base + ['installment_count' => 3, 'installments_paid' => 5])->assertUnprocessable()
            ->assertJsonPath('errors.installments_paid.0', 'Cicilan yang udah dibayar gak bisa lebih banyak dari total cicilannya.');
    }

    public function test_auto_pay_stops_after_the_last_installment(): void
    {
        $user = User::factory()->create();
        $account = $user->accounts()->create(['name' => 'BCA', 'type' => 'bank', 'balance' => '1000000.00']);
        $bill = $user->bills()->create([
            'name' => 'Paylater', 'kind' => 'paylater', 'amount' => '100000', 'due_date' => '2026-11-01', 'frequency' => 'monthly',
            'status' => 'active', 'installment_count' => 2, 'installments_paid' => 0, 'auto_pay_enabled' => true, 'auto_pay_account_id' => $account->id,
        ]);
        $service = app(AutomaticBillPaymentService::class);

        $service->processDue(Carbon::parse('2026-12-15', 'Asia/Jakarta'));
        $service->processDue(Carbon::parse('2026-12-15', 'Asia/Jakarta'));
        $service->processDue(Carbon::parse('2026-12-15', 'Asia/Jakarta'));

        $bill->refresh();
        $this->assertSame('paid', $bill->status);
        $this->assertSame(2, $bill->installments_paid);
        $this->assertSame('800000.00', $account->fresh()->balance);
    }
}
