<?php

namespace Tests\Unit;

use App\Services\Ocr\ReceiptItemParser;
use PHPUnit\Framework\TestCase;

class ReceiptItemParserTest extends TestCase
{
    public function test_it_reads_items_and_charges_from_a_receipt(): void
    {
        $text = <<<'TXT'
WARUNG BAKSO PAK KUMIS
Jl. Melati 12 Telp 0812345
2 Bakso Urat 50.000
Mie Ayam 20,000
Es Teh x3 15.000
Subtotal 85.000
Service 5% 4.250
PB1 10% 8.925
Diskon -5.000
TOTAL 93.175
TUNAI 100.000
KEMBALI 6.825
TXT;
        $result = (new ReceiptItemParser)->parse($text);

        $this->assertSame([
            ['name' => 'Bakso Urat', 'quantity' => 2, 'price' => '50000.00'],
            ['name' => 'Mie Ayam', 'quantity' => 1, 'price' => '20000.00'],
            ['name' => 'Es Teh', 'quantity' => 3, 'price' => '15000.00'],
        ], $result['items']);
        $this->assertSame('4250.00', $result['charges']['service']);
        $this->assertSame('8925.00', $result['charges']['tax']);
        $this->assertSame('5000.00', $result['charges']['discount']);
    }
}
