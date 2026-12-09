<?php

namespace Tests\Feature;

use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccountBalanceAdjustmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_account_balance_cannot_be_edited_directly(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $account = $user->accounts()->create(['name' => 'BCA', 'type' => 'bank', 'balance' => '1000000.00']);

        $this->putJson("/api/accounts/{$account->id}", ['name' => 'BCA Utama', 'balance' => '5000000.00'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('balance');
        $this->assertSame('1000000.00', $account->fresh()->balance);
        $this->assertSame('BCA', $account->fresh()->name);

        // Older clients send the whole account object back; an unchanged balance is accepted and ignored.
        $this->putJson("/api/accounts/{$account->id}", ['name' => 'BCA Utama', 'balance' => '1000000'])
            ->assertOk()
            ->assertJsonPath('data.name', 'BCA Utama')
            ->assertJsonPath('data.balance', '1000000.00');
        $this->assertDatabaseCount('transactions', 0);
    }

    public function test_adjusting_balance_records_the_difference_as_a_visible_transaction(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $account = $user->accounts()->create(['name' => 'BCA', 'type' => 'bank', 'balance' => '1000000.00']);

        $this->postJson("/api/accounts/{$account->id}/adjust-balance", [
            'target_balance' => '1250000.50', 'date' => '2026-11-01', 'idempotency_key' => 'adjust-up',
        ])->assertCreated()
            ->assertJsonPath('data.account.balance', '1250000.50')
            ->assertJsonPath('data.transaction.type', 'income')
            ->assertJsonPath('data.transaction.amount', '250000.50')
            ->assertJsonPath('data.transaction.is_balance_adjustment', true);

        // Replaying the same request does not move money twice.
        $this->postJson("/api/accounts/{$account->id}/adjust-balance", [
            'target_balance' => '1250000.50', 'date' => '2026-11-01', 'idempotency_key' => 'adjust-up',
        ])->assertCreated();
        $this->assertSame('1250000.50', $account->fresh()->balance);

        $this->postJson("/api/accounts/{$account->id}/adjust-balance", ['target_balance' => '900000.00', 'note' => 'Selisih kas'])
            ->assertCreated()
            ->assertJsonPath('data.transaction.type', 'expense')
            ->assertJsonPath('data.transaction.amount', '350000.50')
            ->assertJsonPath('data.transaction.note', 'Selisih kas');
        $this->assertSame('900000.00', $account->fresh()->balance);

        $this->postJson("/api/accounts/{$account->id}/adjust-balance", ['target_balance' => '900000'])
            ->assertOk()
            ->assertJsonPath('data.transaction', null);
        $this->assertSame(2, Transaction::where('financial_purpose', Transaction::PURPOSE_BALANCE_ADJUSTMENT)->count());

        // Visible in Activity, but not counted as income/expense in reports.
        $this->getJson('/api/transactions')->assertOk()->assertJsonCount(2, 'data');
        $this->getJson('/api/reports/monthly?month=2026-11')->assertOk()
            ->assertJsonPath('data.income', '0.00')
            ->assertJsonPath('data.expense', '0.00');
    }

    public function test_adjustment_cannot_be_edited_but_deleting_it_reverts_the_balance(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $account = $user->accounts()->create(['name' => 'Dompet', 'type' => 'cash', 'balance' => '50000.00']);
        $id = $this->postJson("/api/accounts/{$account->id}/adjust-balance", ['target_balance' => '20000.00'])
            ->assertCreated()->json('data.transaction.id');

        $this->putJson("/api/transactions/{$id}", [
            'type' => 'expense', 'account_id' => $account->id, 'amount' => '1.00', 'date' => now()->toDateString(),
        ])->assertStatus(409);
        $this->assertSame('20000.00', $account->fresh()->balance);

        $this->deleteJson("/api/transactions/{$id}")->assertOk();
        $this->assertSame('50000.00', $account->fresh()->balance);
    }

    public function test_foreign_or_future_adjustments_are_rejected(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $account = $owner->accounts()->create(['name' => 'BCA', 'type' => 'bank', 'balance' => '100.00']);

        $this->actingAs($other)->postJson("/api/accounts/{$account->id}/adjust-balance", ['target_balance' => '0'])->assertForbidden();
        $this->actingAs($owner)->postJson("/api/accounts/{$account->id}/adjust-balance", [
            'target_balance' => '0', 'date' => now()->addDay()->toDateString(),
        ])->assertUnprocessable()->assertJsonValidationErrors('date');
        $this->assertSame('100.00', $account->fresh()->balance);
    }
}
