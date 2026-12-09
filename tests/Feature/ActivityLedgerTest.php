<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ActivityLedgerTest extends TestCase
{
    use RefreshDatabase;

    public function test_investment_rows_are_listed_read_only_in_activity(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $account = $user->accounts()->create(['name' => 'BCA', 'type' => 'bank', 'balance' => '900000.00']);
        $row = $user->transactions()->create([
            'account_id' => $account->id, 'type' => 'expense', 'amount' => '100000', 'date' => '2026-12-01',
            'note' => 'Beli reksa dana', 'financial_purpose' => 'asset_purchase',
        ]);

        $this->getJson('/api/transactions')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.is_locked', true)
            ->assertJsonPath('data.0.purpose_label', 'Beli investasi');
        $this->getJson("/api/transactions/{$row->id}")->assertOk();
        $this->deleteJson("/api/transactions/{$row->id}")->assertStatus(409);
        $this->assertSame('900000.00', $account->fresh()->balance);
        $this->assertStringContainsString('Beli investasi', $this->get('/api/transactions/export')->streamedContent());
        // Reports still ignore investment cash movements.
        $this->getJson('/api/reports/monthly?month=2026-12')->assertOk()->assertJsonPath('data.expense', '0.00');
    }
}
