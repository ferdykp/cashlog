<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CategoryTypeLockTest extends TestCase
{
    use RefreshDatabase;

    public function test_type_of_a_used_category_cannot_change(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $account = $user->accounts()->create(['name' => 'Cash', 'type' => 'cash', 'balance' => '0']);
        $used = $user->categories()->create(['name' => 'Makan', 'type' => 'expense']);
        $fresh = $user->categories()->create(['name' => 'Baru', 'type' => 'expense']);
        $user->transactions()->create(['account_id' => $account->id, 'category_id' => $used->id, 'type' => 'expense', 'amount' => '1000', 'date' => '2026-11-10']);

        $this->putJson("/api/categories/{$used->id}", ['type' => 'income'])
            ->assertUnprocessable()->assertJsonValidationErrors('type');
        $this->putJson("/api/categories/{$used->id}", ['name' => 'Makan & minum', 'type' => 'expense'])->assertOk();
        $this->putJson("/api/categories/{$fresh->id}", ['type' => 'income'])->assertOk()->assertJsonPath('data.type', 'income');

        $this->getJson('/api/categories')->assertOk()
            ->assertJsonFragment(['name' => 'Makan & minum', 'transactions_count' => 1, 'budgets_count' => 0]);
    }
}
