<?php

namespace Tests\Feature;

use App\Models\TransactionImport;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AccountDeletionTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_delete_account_with_full_financial_history(): void
    {
        Storage::fake('private');
        $user = User::factory()->create(['email' => 'hapus@example.com', 'password' => 'rahasia123']);
        $other = User::factory()->create();
        $otherAccount = $other->accounts()->create(['name' => 'Milik orang lain', 'type' => 'bank', 'balance' => '10.00']);
        $this->actingAs($user);

        $account = $user->accounts()->create(['name' => 'BCA', 'type' => 'bank', 'balance' => '5000.00']);
        $cash = $user->accounts()->create(['name' => 'Tunai', 'type' => 'cash', 'balance' => '0.00']);
        $this->postJson('/api/transactions', ['type' => 'transfer', 'account_id' => $account->id, 'to_account_id' => $cash->id, 'amount' => '100.00', 'date' => '2026-11-02'])->assertCreated();
        $goalId = $this->postJson('/api/goals', ['name' => 'Rumah', 'target_amount' => '1000.00'])->assertCreated()->json('data.id');
        $this->postJson("/api/goals/$goalId/cash-allocations", ['account_id' => $account->id, 'amount' => '100.00', 'action' => 'allocate'])->assertCreated();
        $assetId = $this->postJson('/api/assets', ['type' => 'gold', 'name' => 'Emas', 'storage_type' => 'physical'])->assertCreated()->json('data.id');
        $this->postJson("/api/assets/$assetId/transactions", ['type' => 'purchase', 'cash_account_id' => $account->id, 'amount' => '1000.00', 'quantity' => '0.50000000', 'unit_price' => '2000.00000000', 'transaction_date' => '2026-11-02'])->assertCreated();
        $this->postJson("/api/goals/$goalId/assets/$assetId/allocations", ['quantity' => '0.25000000', 'action' => 'allocate'])->assertCreated();
        $this->postJson('/api/shared-workspaces', ['name' => 'Sendiri saja'])->assertCreated();
        Storage::disk('private')->put('transaction-imports/receipt.jpg', 'struk');
        TransactionImport::create(['user_id' => $user->id, 'file_path' => 'transaction-imports/receipt.jpg', 'processed_at' => now()]);

        $this->deleteJson('/api/user', ['confirm_email' => 'hapus@example.com', 'password' => 'salah'])->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->deleteJson('/api/user', ['confirm_email' => 'lain@example.com', 'password' => 'rahasia123'])->assertUnprocessable()->assertJsonValidationErrors('confirm_email');
        $this->assertNotNull($user->fresh());

        $this->deleteJson('/api/user', ['confirm_email' => 'HAPUS@example.com', 'password' => 'rahasia123'])->assertOk();

        $this->assertNull(User::find($user->id));
        foreach (['accounts', 'transactions', 'goals', 'assets', 'asset_transactions', 'goal_cash_allocations', 'goal_asset_allocations', 'transaction_imports', 'shared_financial_workspace_members'] as $table) {
            $this->assertSame(0, DB::table($table)->where('user_id', $user->id)->count(), $table);
        }
        $this->assertSame(0, DB::table('shared_financial_workspaces')->where('owner_user_id', $user->id)->count());
        Storage::disk('private')->assertMissing('transaction-imports/receipt.jpg');
        $this->assertSame('10.00', $otherAccount->fresh()->balance);
    }

    public function test_deletion_is_blocked_while_sharing_a_workspace_with_others(): void
    {
        $owner = User::factory()->create(['password' => 'rahasia123']);
        $partner = User::factory()->create();
        $this->actingAs($owner);
        $workspace = $this->postJson('/api/shared-workspaces', ['name' => 'Berdua'])->assertCreated()->json('data');
        $token = $this->postJson("/api/shared-workspaces/{$workspace['id']}/invitations", ['email' => $partner->email])->assertCreated()->json('data.invite_token');
        $this->actingAs($partner)->postJson('/api/shared-workspaces/invitations/accept', ['token' => $token])->assertOk();

        $this->actingAs($owner)->deleteJson('/api/user', ['confirm_email' => $owner->email, 'password' => 'rahasia123'])->assertStatus(409);
        $this->assertNotNull($owner->fresh());
    }
}
