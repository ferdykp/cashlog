<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DebtTest extends TestCase
{
    use RefreshDatabase;

    private function setUpUser(): array
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $account = $user->accounts()->create(['name' => 'BCA', 'type' => 'bank', 'balance' => '1000000.00']);

        return [$user, $account];
    }

    public function test_lending_money_moves_balance_without_counting_as_expense(): void
    {
        [$user, $account] = $this->setUpUser();

        $debt = $this->postJson('/api/debts', [
            'direction' => 'receivable', 'person_name' => 'Budi', 'amount' => '200000',
            'due_date' => '2026-12-20', 'note' => 'Ongkos tiket', 'account_id' => $account->id,
        ])->assertCreated()->json('data');

        $this->assertSame('800000.00', $account->fresh()->balance);
        $this->assertDatabaseHas('transactions', ['account_id' => $account->id, 'type' => 'expense', 'financial_purpose' => 'debt_lend', 'amount' => '200000.00']);

        // Pelunasan sebagian masuk ke dompet.
        $this->postJson("/api/debts/{$debt['id']}/payments", ['amount' => '50000', 'account_id' => $account->id])
            ->assertOk()->assertJsonPath('data.remaining_amount', '150000.00')->assertJsonPath('data.status', 'open');
        $this->assertSame('850000.00', $account->fresh()->balance);

        // Tidak boleh bayar lebih dari sisa.
        $this->postJson("/api/debts/{$debt['id']}/payments", ['amount' => '150001', 'account_id' => $account->id])->assertUnprocessable();

        // Sisa dibayar penuh → lunas.
        $this->postJson("/api/debts/{$debt['id']}/payments", ['account_id' => $account->id])
            ->assertOk()->assertJsonPath('data.status', 'settled');
        $this->assertSame('1000000.00', $account->fresh()->balance);

        // Laporan bulanan tidak menghitung pinjaman sebagai pengeluaran.
        $month = now('Asia/Jakarta')->format('Y-m');
        $this->getJson('/api/reports/dashboard-summary?month='.$month)->assertOk();
        $this->assertSame(0, $user->transactions()->whereNull('financial_purpose')->count());
    }

    public function test_summary_and_net_worth_include_open_debts(): void
    {
        [$user, $account] = $this->setUpUser();
        $this->postJson('/api/debts', ['direction' => 'receivable', 'person_name' => 'Ani', 'amount' => '100000'])->assertCreated();
        $this->postJson('/api/debts', ['direction' => 'payable', 'person_name' => 'Cici', 'amount' => '30000', 'account_id' => $account->id])->assertCreated();

        $this->getJson('/api/debts')->assertOk()
            ->assertJsonPath('summary.receivable_total', '100000.00')
            ->assertJsonPath('summary.payable_total', '30000.00')
            ->assertJsonPath('summary.net', '70000.00')
            ->assertJsonCount(2, 'people');

        $this->assertSame('1030000.00', $account->fresh()->balance);
        $this->getJson('/api/reports/net-worth')->assertOk()
            ->assertJsonPath('data.receivable_total', '100000.00')
            ->assertJsonPath('data.payable_total', '30000.00')
            ->assertJsonPath('data.net_worth', '1100000.00');
    }

    public function test_deleting_a_debt_restores_every_balance_change(): void
    {
        [$user, $account] = $this->setUpUser();
        $debt = $this->postJson('/api/debts', ['direction' => 'receivable', 'person_name' => 'Dodi', 'amount' => '300000', 'account_id' => $account->id])->json('data');
        $this->postJson("/api/debts/{$debt['id']}/payments", ['amount' => '100000', 'account_id' => $account->id])->assertOk();
        $this->assertSame('800000.00', $account->fresh()->balance);

        $this->deleteJson("/api/debts/{$debt['id']}")->assertOk();

        $this->assertSame('1000000.00', $account->fresh()->balance);
        $this->assertDatabaseCount('transactions', 0);
        $this->assertDatabaseCount('debt_payments', 0);
    }

    public function test_system_transactions_are_locked_in_activity_and_payments_can_be_undone(): void
    {
        [$user, $account] = $this->setUpUser();
        $debt = $this->postJson('/api/debts', ['direction' => 'payable', 'person_name' => 'Eka', 'amount' => '50000'])->json('data');
        $paid = $this->postJson("/api/debts/{$debt['id']}/payments", ['account_id' => $account->id])->assertOk()->json('data');
        $this->assertSame('950000.00', $account->fresh()->balance);

        $txId = $user->transactions()->value('id');
        $this->deleteJson("/api/transactions/{$txId}")->assertStatus(409);

        $this->deleteJson("/api/debts/{$debt['id']}/payments/{$paid['payments'][0]['id']}")
            ->assertOk()->assertJsonPath('data.status', 'open');
        $this->assertSame('1000000.00', $account->fresh()->balance);
    }

    public function test_cannot_touch_someone_elses_debt_and_amount_is_locked_after_wallet_move(): void
    {
        [$user, $account] = $this->setUpUser();
        $debt = $this->postJson('/api/debts', ['direction' => 'receivable', 'person_name' => 'Fajar', 'amount' => '75000', 'account_id' => $account->id])->json('data');
        $this->putJson("/api/debts/{$debt['id']}", ['amount' => '80000'])->assertUnprocessable();
        $this->putJson("/api/debts/{$debt['id']}", ['due_date' => '2026-12-31', 'person_phone' => '0812-3456-7890'])->assertOk()
            ->assertJsonPath('data.due_date', '2026-12-31');

        $text = $this->postJson("/api/debts/{$debt['id']}/reminder", ['payment_info' => 'BCA 123 a.n. Aku'])->assertOk()->json('text');
        $this->assertStringContainsString('Hai Fajar', $text);
        $this->assertStringContainsString('Rp75.000', $text);
        $this->assertStringContainsString('BCA 123', $text);

        $other = User::factory()->create();
        $this->actingAs($other);
        $this->putJson("/api/debts/{$debt['id']}", ['note' => 'x'])->assertNotFound();
        $this->deleteJson("/api/debts/{$debt['id']}")->assertNotFound();
    }
}
