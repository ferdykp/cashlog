<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CreditCardNetWorthTest extends TestCase
{
    use RefreshDatabase;

    public function test_credit_card_debt_is_subtracted_from_net_worth(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $this->postJson('/api/accounts', ['name' => 'BCA', 'type' => 'bank', 'balance' => '5000000'])->assertCreated();
        $card = $this->postJson('/api/accounts', ['name' => 'Kartu', 'type' => 'credit_card', 'balance' => '7000000', 'credit_limit' => '10000000'])
            ->assertCreated()->assertJsonPath('data.credit_used', '3000000.00')->json('data');

        $summary = $this->getJson('/api/reports/net-worth')->assertOk()->json('data');
        $this->assertSame('5000000.00', $summary['total_assets']);
        $this->assertSame('3000000.00', $summary['liabilities_total']);
        $this->assertSame('2000000.00', $summary['net_worth']);

        // Spending on the card lowers the remaining limit and raises the debt.
        $this->postJson('/api/transactions', ['account_id' => $card['id'], 'type' => 'expense', 'amount' => '500000', 'date' => '2026-12-01'])->assertCreated();
        $this->assertSame('3500000.00', $this->getJson('/api/reports/net-worth')->json('data.liabilities_total'));
    }
}
