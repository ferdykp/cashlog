<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BillPaymentTest extends TestCase
{
    use RefreshDatabase;

    public function test_marking_a_bill_paid_with_an_account_records_one_expense(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $account = $user->accounts()->create(['name' => 'BCA', 'type' => 'bank', 'balance' => '1000000.00']);
        $category = $user->categories()->create(['name' => 'Internet', 'type' => 'expense']);
        $bill = $user->bills()->create(['name' => 'Wifi', 'amount' => '350000', 'due_date' => '2026-12-01', 'frequency' => 'monthly', 'status' => 'active', 'category' => 'internet']);

        $this->postJson("/api/bills/{$bill->id}/paid", ['account_id' => $account->id, 'date' => '2026-12-02'])
            ->assertOk()->assertJsonPath('data.status', 'paid');
        // A double tap is harmless.
        $this->postJson("/api/bills/{$bill->id}/paid", ['account_id' => $account->id])->assertOk();

        $this->assertSame('650000.00', $account->fresh()->balance);
        $this->assertDatabaseCount('transactions', 1);
        $this->assertDatabaseHas('transactions', [
            'account_id' => $account->id, 'category_id' => $category->id, 'type' => 'expense', 'note' => 'Pembayaran tagihan: Wifi',
        ]);
        $this->assertSame(1, $user->bills()->where('status', 'active')->whereDate('due_date', '2027-01-01')->count());
    }

    public function test_marking_paid_without_an_account_records_no_transaction(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $bill = $user->bills()->create(['name' => 'Netflix', 'amount' => '65000', 'due_date' => '2026-12-01', 'frequency' => 'once', 'status' => 'active']);

        $this->postJson("/api/bills/{$bill->id}/paid")->assertOk()->assertJsonPath('data.status', 'paid');
        $this->assertDatabaseCount('transactions', 0);
    }

    public function test_cannot_pay_from_someone_elses_account(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create()->accounts()->create(['name' => 'Lain', 'type' => 'bank', 'balance' => '500000']);
        $this->actingAs($user);
        $bill = $user->bills()->create(['name' => 'Listrik', 'amount' => '100000', 'due_date' => '2026-12-01', 'frequency' => 'once', 'status' => 'active']);

        $this->postJson("/api/bills/{$bill->id}/paid", ['account_id' => $other->id])
            ->assertUnprocessable()->assertJsonValidationErrors('account_id');
        $this->assertSame('active', $bill->fresh()->status);
    }
}
