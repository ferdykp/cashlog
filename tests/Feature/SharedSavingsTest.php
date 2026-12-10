<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SharedSavingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_members_deposit_straight_into_a_goal_and_see_who_saved_what(): void
    {
        $owner = User::factory()->create();
        $partner = User::factory()->create();
        $ownerWallet = $owner->accounts()->create(['name' => 'BCA', 'type' => 'bank', 'balance' => '5000000']);
        $partnerWallet = $partner->accounts()->create(['name' => 'Jago', 'type' => 'bank', 'balance' => '3000000']);

        $this->actingAs($owner);
        $ws = $this->postJson('/api/shared-workspaces', ['name' => 'Kita'])->assertCreated()->json('data');
        $invite = $this->postJson("/api/shared-workspaces/{$ws['id']}/invitations", ['email' => $partner->email])->json('data');
        $goal = $this->postJson("/api/shared-workspaces/{$ws['id']}/goals", ['name' => 'Liburan Bali', 'target_amount' => '10000000'])->json('data.goals.0');

        $this->postJson("/api/shared-workspaces/{$ws['id']}/goals/{$goal['id']}/deposits", [
            'source_account_id' => $ownerWallet->id, 'amount' => '1500000', 'entry_date' => '2026-12-01', 'idempotency_key' => 'dep-1',
        ])->assertCreated();
        // Ketuk dua kali tidak menyetor dua kali.
        $this->postJson("/api/shared-workspaces/{$ws['id']}/goals/{$goal['id']}/deposits", [
            'source_account_id' => $ownerWallet->id, 'amount' => '1500000', 'entry_date' => '2026-12-01', 'idempotency_key' => 'dep-1',
        ])->assertCreated();

        $this->actingAs($partner)->postJson('/api/shared-workspaces/invitations/accept', ['token' => $invite['invite_token']])->assertOk();
        $snapshot = $this->postJson("/api/shared-workspaces/{$ws['id']}/goals/{$goal['id']}/deposits", [
            'source_account_id' => $partnerWallet->id, 'amount' => '500000', 'entry_date' => '2026-12-05',
        ])->assertCreated()->json('data');

        $this->assertSame('3500000.00', $ownerWallet->fresh()->balance);
        $this->assertSame('2500000.00', $partnerWallet->fresh()->balance);
        $this->assertSame('2000000.00', $snapshot['goals'][0]['funded_amount']);
        $this->assertSame(20, $snapshot['goals'][0]['progress_percent']);
        $this->assertCount(2, $snapshot['goals'][0]['history']);
        $byMember = collect($snapshot['members'])->pluck('total_contributed', 'id');
        $this->assertSame('1500000.00', $byMember[$owner->id]);
        $this->assertSame('500000.00', $byMember[$partner->id]);

        // Pengguna lain tidak bisa menyetor ke ruang yang bukan miliknya.
        $stranger = User::factory()->create();
        $strangerWallet = $stranger->accounts()->create(['name' => 'X', 'type' => 'bank', 'balance' => '100000']);
        $this->actingAs($stranger)->postJson("/api/shared-workspaces/{$ws['id']}/goals/{$goal['id']}/deposits", [
            'source_account_id' => $strangerWallet->id, 'amount' => '1000', 'entry_date' => '2026-12-05',
        ])->assertNotFound();
    }
}
