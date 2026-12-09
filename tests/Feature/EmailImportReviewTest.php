<?php

namespace Tests\Feature;

use App\Models\EmailConnection;
use App\Models\EmailTransactionImport;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EmailImportReviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_ambiguous_email_can_be_classified_manually_without_a_direction(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $account = $user->accounts()->create(['name' => 'Blu BCA', 'type' => 'bank', 'balance' => 100000]);
        $connection = EmailConnection::create([
            'user_id' => $user->id,
            'provider' => 'gmail',
            'email' => 'example@gmail.com',
            'refresh_token' => 'test-token',
        ]);
        $import = EmailTransactionImport::create([
            'user_id' => $user->id,
            'email_connection_id' => $connection->id,
            'gmail_message_id' => 'blu-ambiguous-1',
            'bank_code' => 'blu',
            'bank_name' => 'blu',
            'account_id' => $account->id,
            'amount' => '50000.00',
            'direction' => 'unknown',
            'method' => 'unknown',
            'transaction_date' => '2026-12-08',
            'note' => 'Notifikasi transaksi blu',
            'status' => 'needs_review',
        ]);

        $this->getJson('/api/integrations/email')->assertOk()
            ->assertJsonPath('data.pending_preview.0.quick_confirmable', false)
            ->assertJsonPath('data.pending_preview.0.type', null);

        $this->postJson("/api/integrations/email/imports/{$import->id}/confirm", [
            'account_id' => $account->id,
            'type' => 'expense',
            'direction' => 'unknown',
            'amount' => '50000.00',
            'date' => '2026-12-08',
            'note' => 'Notifikasi transaksi blu',
        ])->assertOk();

        $this->assertSame('posted', $import->fresh()->status);
        $this->assertSame('expense', $import->fresh()->transaction->type);
        $this->assertSame('50000.00', $account->fresh()->balance);
    }

    public function test_a_manually_selected_transfer_requires_an_explicit_direction(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $account = $user->accounts()->create(['name' => 'Blu BCA', 'type' => 'bank', 'balance' => 100000]);
        $other = $user->accounts()->create(['name' => 'Cash', 'type' => 'cash', 'balance' => 0]);
        $connection = EmailConnection::create([
            'user_id' => $user->id,
            'provider' => 'gmail',
            'email' => 'example@gmail.com',
            'refresh_token' => 'test-token',
        ]);
        $import = EmailTransactionImport::create([
            'user_id' => $user->id,
            'email_connection_id' => $connection->id,
            'gmail_message_id' => 'blu-ambiguous-2',
            'bank_code' => 'blu',
            'bank_name' => 'blu',
            'account_id' => $account->id,
            'amount' => '50000.00',
            'direction' => 'unknown',
            'method' => 'transfer',
            'transaction_date' => '2026-12-08',
            'note' => 'Notifikasi transaksi blu',
            'status' => 'needs_review',
        ]);
        $payload = [
            'account_id' => $account->id,
            'related_account_id' => $other->id,
            'type' => 'transfer',
            'direction' => 'unknown',
            'amount' => '50000.00',
            'date' => '2026-12-08',
        ];

        $this->postJson("/api/integrations/email/imports/{$import->id}/confirm", $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('direction');
        $this->assertSame('needs_review', $import->fresh()->status);
        $this->assertSame('100000.00', $account->fresh()->balance);

        $this->postJson("/api/integrations/email/imports/{$import->id}/confirm", [
            ...$payload,
            'direction' => 'outgoing',
        ])->assertOk();
        $this->assertSame('50000.00', $account->fresh()->balance);
        $this->assertSame('50000.00', $other->fresh()->balance);
    }
}
