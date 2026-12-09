<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TransactionParseTest extends TestCase
{
    use RefreshDatabase;

    public function test_chat_sentence_becomes_a_draft_without_saving(): void
    {
        config(['services.devflow_ai.enabled' => false]);
        $user = User::factory()->create();
        $this->actingAs($user);
        $gopay = $user->accounts()->create(['name' => 'GoPay', 'type' => 'ewallet', 'balance' => '100000.00']);
        $food = $user->categories()->create(['name' => 'Makan & minum', 'type' => 'expense']);

        $this->postJson('/api/transactions/parse', ['text' => 'kopi susu 28rb pakai gopay'])
            ->assertOk()
            ->assertJsonPath('data.type', 'expense')
            ->assertJsonPath('data.amount', '28000.00')
            ->assertJsonPath('data.account_id', $gopay->id)
            ->assertJsonPath('data.category_id', $food->id)
            ->assertJsonPath('data.note', 'Kopi susu');

        $this->assertDatabaseCount('transactions', 0);
        $this->assertSame('100000.00', $gopay->fresh()->balance);
    }

    public function test_transfer_needs_both_accounts_and_ignores_other_users(): void
    {
        config(['services.devflow_ai.enabled' => false]);
        $user = User::factory()->create();
        $other = User::factory()->create();
        $other->accounts()->create(['name' => 'Jago', 'type' => 'bank', 'balance' => '0']);
        $this->actingAs($user);
        $bca = $user->accounts()->create(['name' => 'BCA', 'type' => 'bank', 'balance' => '0']);
        $gopay = $user->accounts()->create(['name' => 'GoPay', 'type' => 'ewallet', 'balance' => '0']);

        $this->postJson('/api/transactions/parse', ['text' => 'transfer 50rb bca ke gopay'])
            ->assertOk()
            ->assertJsonPath('data.type', 'transfer')
            ->assertJsonPath('data.account_id', $bca->id)
            ->assertJsonPath('data.to_account_id', $gopay->id);

        $this->postJson('/api/transactions/parse', ['text' => 'makan 20rb jago'])
            ->assertOk()->assertJsonPath('data.account_id', null);

        $this->postJson('/api/transactions/parse', ['text' => ''])->assertUnprocessable();
    }
}
