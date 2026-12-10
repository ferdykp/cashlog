<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\WhatsAppConnection;
use App\Services\Debts\SplitBillService;
use App\Services\WhatsApp\WhatsAppMessageProcessor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SplitBillTest extends TestCase
{
    use RefreshDatabase;

    public function test_equal_shares_keep_the_rounding_remainder_on_me(): void
    {
        $this->assertSame(['33334.00', '33333.00', '33333.00'], SplitBillService::equalShares('100000', 3));
        $this->assertSame(['45000.00', '45000.00', '45000.00', '45000.00'], SplitBillService::equalShares('180000', 4));
    }

    public function test_split_bill_records_my_expense_and_receivables_per_friend(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $account = $user->accounts()->create(['name' => 'GoPay', 'type' => 'ewallet', 'balance' => '500000.00']);
        $food = $user->categories()->create(['name' => 'Makan', 'type' => 'expense']);

        $bill = $this->postJson('/api/split-bills', [
            'title' => 'Bakso Pak Kumis', 'total_amount' => '180000', 'my_share' => '60000', 'method' => 'items',
            'account_id' => $account->id, 'category_id' => $food->id, 'date' => '2026-12-10',
            'participants' => [
                ['name' => 'Budi', 'phone' => '0812 1111 2222', 'amount' => '70000'],
                ['name' => 'Ani', 'amount' => '50000'],
            ],
            'items' => [['name' => 'Bakso urat', 'price' => '70000', 'people' => ['Budi']]],
        ])->assertCreated()->json('data');

        // Seluruh total keluar dari dompet, tapi cuma bagianku yang jadi pengeluaran.
        $this->assertSame('320000.00', $account->fresh()->balance);
        $this->assertSame(1, $user->transactions()->whereNull('financial_purpose')->where('amount', '60000.00')->where('category_id', $food->id)->count());
        $this->assertSame(2, $user->transactions()->where('financial_purpose', 'debt_lend')->count());
        $this->assertCount(2, $bill['debts']);

        $this->getJson('/api/debts')->assertJsonPath('summary.receivable_total', '120000.00');

        $text = $this->postJson("/api/split-bills/{$bill['id']}/share-text", ['payment_info' => 'GoPay 0812'])->json('text');
        $this->assertStringContainsString('Budi: Rp70.000', $text);
        $this->assertStringContainsString('GoPay 0812', $text);

        // Hapus patungan → semua saldo kembali.
        $this->deleteJson("/api/split-bills/{$bill['id']}")->assertOk();
        $this->assertSame('500000.00', $account->fresh()->balance);
        $this->assertDatabaseCount('debts', 0);
        $this->assertDatabaseCount('transactions', 0);
    }

    public function test_shares_must_add_up_to_the_total(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $this->postJson('/api/split-bills', [
            'title' => 'Kopi', 'total_amount' => '100000', 'my_share' => '30000',
            'participants' => [['name' => 'Budi', 'amount' => '30000']],
        ])->assertUnprocessable()->assertJsonValidationErrors('total_amount');
    }

    public function test_whatsapp_split_command_creates_receivables_and_lists_them(): void
    {
        config(['services.devflow_ai.key' => null]);
        $user = User::factory()->create();
        WhatsAppConnection::create(['user_id' => $user->id, 'phone_number' => '6281299990000', 'status' => 'connected', 'verified_at' => now()]);
        $processor = app(WhatsAppMessageProcessor::class);

        $reply = $processor->handle('6281299990000', 'split 180rb sama budi, ani, cici buat bakso');
        $this->assertStringContainsString('Patungan dicatat', $reply);
        $this->assertStringContainsString('Budi: *Rp45.000*', $reply);
        $this->assertSame(3, $user->debts()->where('direction', 'receivable')->count());

        $calc = $processor->handle('6281299990000', 'split 100rb ber-4');
        $this->assertStringContainsString('Rp25.000', $calc);
        $this->assertSame(3, $user->debts()->count());

        $list = $processor->handle('6281299990000', 'piutang');
        $this->assertStringContainsString('Total: Rp135.000', $list);
    }
}
