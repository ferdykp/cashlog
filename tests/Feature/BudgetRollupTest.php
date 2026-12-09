<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BudgetRollupTest extends TestCase
{
    use RefreshDatabase;

    public function test_parent_budget_counts_subcategory_spending(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $account = $user->accounts()->create(['name' => 'Cash', 'type' => 'cash', 'balance' => '0']);
        $food = $user->categories()->create(['name' => 'Makan', 'type' => 'expense']);
        $coffee = $user->categories()->create(['name' => 'Kopi', 'type' => 'expense', 'parent_id' => $food->id]);
        foreach ([[$food, '50000'], [$coffee, '25000']] as [$category, $amount]) {
            $user->transactions()->create(['account_id' => $account->id, 'category_id' => $category->id, 'type' => 'expense', 'amount' => $amount, 'date' => '2026-11-10']);
        }

        $this->postJson('/api/budgets', ['category_id' => $food->id, 'amount_limit' => '100000', 'start_date' => '2026-11-01'])
            ->assertCreated()->assertJsonPath('data.spent_amount', '75000.00');
        $this->getJson('/api/budgets?month=2026-11')->assertOk()->assertJsonPath('data.0.spent_amount', '75000.00');
    }

    public function test_budgets_can_be_copied_from_the_previous_month(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $food = $user->categories()->create(['name' => 'Makan', 'type' => 'expense']);
        $fun = $user->categories()->create(['name' => 'Hiburan', 'type' => 'expense']);
        $this->postJson('/api/budgets', ['category_id' => $food->id, 'amount_limit' => '100000', 'start_date' => '2026-11-01'])->assertCreated();
        $this->postJson('/api/budgets', ['category_id' => $fun->id, 'amount_limit' => '50000', 'start_date' => '2026-11-01'])->assertCreated();
        $this->postJson('/api/budgets', ['category_id' => $food->id, 'amount_limit' => '120000', 'start_date' => '2026-12-01'])->assertCreated();

        $this->postJson('/api/budgets/copy', ['from' => '2026-11', 'to' => '2026-12'])->assertOk()->assertJsonPath('copied', 1);
        $this->postJson('/api/budgets/copy', ['from' => '2026-11', 'to' => '2026-12'])->assertOk()->assertJsonPath('copied', 0);

        $december = $this->getJson('/api/budgets?month=2026-12')->assertOk()->assertJsonCount(2, 'data')->json('data');
        $limits = collect($december)->pluck('amount_limit', 'category.id');
        $this->assertSame('120000.00', (string) $limits[$food->id]);
        $this->assertSame('50000.00', (string) $limits[$fun->id]);
    }
}
