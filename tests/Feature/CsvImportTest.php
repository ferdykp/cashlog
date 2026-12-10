<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Import\BankCsvParser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class CsvImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_parser_reads_amount_with_db_cr_markers(): void
    {
        $csv = "Informasi Rekening - Mutasi Rekening\nNo. rekening : 1234\n\nTanggal Transaksi,Keterangan,Cabang,Jumlah,Saldo\n'02/12/2026,TRSF E-BANKING DB 0212/FTSCY KOPI,0000,\"25,000.00 DB\",\"975,000.00\"\n'03/12/2026,TRSF E-BANKING CR GAJI,0000,\"5,000,000.00 CR\",\"5,975,000.00\"\nSaldo Awal,,,\"1,000,000.00\",\n";
        $rows = (new BankCsvParser)->parse($csv)['rows'];

        $this->assertSame([
            ['date' => '2026-12-02', 'note' => 'TRSF E-BANKING DB 0212/FTSCY KOPI', 'amount' => '25000.00', 'type' => 'expense'],
            ['date' => '2026-12-03', 'note' => 'TRSF E-BANKING CR GAJI', 'amount' => '5000000.00', 'type' => 'income'],
        ], $rows);
    }

    public function test_parser_reads_separate_debit_credit_columns_with_semicolons(): void
    {
        $csv = "Tanggal;Deskripsi;Debit;Kredit\n2026-12-05;Indomaret;45.500,00;\n2026-12-06;Refund;;12.000\n";
        $rows = (new BankCsvParser)->parse($csv)['rows'];

        $this->assertSame('45500.00', $rows[0]['amount']);
        $this->assertSame('expense', $rows[0]['type']);
        $this->assertSame('12000.00', $rows[1]['amount']);
        $this->assertSame('income', $rows[1]['type']);
    }

    public function test_preview_flags_duplicates_and_commit_is_safe_to_repeat(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $account = $user->accounts()->create(['name' => 'BCA', 'type' => 'bank', 'balance' => '1000000']);
        $coffee = $user->categories()->create(['name' => 'Kopi', 'type' => 'expense']);
        $user->transactions()->create(['account_id' => $account->id, 'type' => 'expense', 'amount' => '45500', 'date' => '2026-12-05']);

        $file = UploadedFile::fake()->createWithContent('mutasi.csv', "Tanggal,Keterangan,Jumlah\n05/12/2026,Indomaret,-45500\n06/12/2026,Kopi Kenangan,-30000\n06/12/2026,Kopi Kenangan,-30000\n");
        $preview = $this->post('/api/imports/csv/preview', ['file' => $file, 'account_id' => $account->id], ['Accept' => 'application/json'])
            ->assertOk()->json('data');

        $this->assertSame(1, $preview['duplicates']);
        $this->assertTrue($preview['rows'][0]['duplicate']);
        $this->assertSame($coffee->id, $preview['rows'][1]['category_id']);

        $rows = array_slice($preview['rows'], 1);
        $this->postJson('/api/imports/csv/commit', ['account_id' => $account->id, 'rows' => $rows])->assertCreated()->assertJsonPath('created', 2);
        $this->postJson('/api/imports/csv/commit', ['account_id' => $account->id, 'rows' => $rows])->assertCreated()->assertJsonPath('created', 0);

        $this->assertSame('940000.00', $account->fresh()->balance);
    }
}
