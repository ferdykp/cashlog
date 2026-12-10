<?php

namespace App\Services\Ocr;

use App\Support\DecimalMath;

/**
 * Tebak baris item di struk ("2 Es Teh 10.000", "Nasi Goreng ... 25,000") untuk
 * fitur bagi tagihan per item. Hasilnya sekadar usulan: pengguna tetap bisa
 * mengubah, menghapus, atau menambah item sebelum membagi.
 */
class ReceiptItemParser
{
    private const SKIP = [
        'total', 'subtotal', 'sub total', 'grand', 'tunai', 'cash', 'kembali', 'change', 'bayar', 'payment',
        'debit', 'kredit', 'credit', 'qris', 'card', 'kartu', 'saldo', 'balance', 'diskon', 'discount', 'promo',
        'voucher', 'rounding', 'pembulatan', 'npwp', 'telp', 'phone', 'kasir', 'cashier', 'meja', 'table', 'item',
        'qty', 'jumlah', 'no.', 'struk', 'receipt', 'terima kasih', 'thank',
    ];

    private const CHARGES = [
        'tax' => ['pajak', 'tax', 'ppn', 'pb1', 'pbi', 'vat'],
        'service' => ['service', 'servis', 'layanan', 'sc '],
    ];

    public function parse(string $text): array
    {
        $items = [];
        $charges = ['tax' => null, 'service' => null, 'discount' => null];
        foreach (preg_split('/\R/u', $text) as $raw) {
            $line = trim(preg_replace('/[ \t]+/', ' ', $raw));
            if ($line === '' || ! preg_match('/^(.*?[\pL].*?)\s+(?:rp\.?\s*)?(-?\d{1,3}(?:[.,]\d{3})+|\d{4,7})(?:[.,]\d{2})?\s*$/iu', $line, $m)) {
                continue;
            }
            $label = trim($m[1], " \t:-.x*");
            $amount = $this->money($m[2]);
            if ($amount === null) {
                continue;
            }
            $lower = mb_strtolower($label);

            if ($this->contains($lower, ['diskon', 'discount', 'promo', 'voucher', 'potongan'])) {
                $charges['discount'] = ltrim($amount, '-');

                continue;
            }
            foreach (self::CHARGES as $type => $words) {
                if ($this->contains($lower.' ', $words)) {
                    $charges[$type] = $amount;

                    continue 2;
                }
            }
            if ($this->contains($lower, self::SKIP) || mb_strlen($label) < 2 || str_starts_with($amount, '-')) {
                continue;
            }

            $quantity = 1;
            if (preg_match('/^(\d{1,2})\s*(?:x|pcs|porsi)?\s+(.+)$/iu', $label, $q)) {
                $quantity = max(1, (int) $q[1]);
                $label = trim($q[2]);
            } elseif (preg_match('/^(.+?)\s+(?:x\s*(\d{1,2})|(\d{1,2})\s*x(?:\s*[\d.,]+)?)$/iu', $label, $q)) {
                $label = trim($q[1]);
                $quantity = max(1, (int) (($q[2] ?? '') !== '' ? $q[2] : $q[3]));
            }
            $items[] = ['name' => mb_substr($label, 0, 120), 'quantity' => $quantity, 'price' => $amount];
        }

        return ['items' => array_slice($items, 0, 60), 'charges' => $charges];
    }

    private function money(string $value): ?string
    {
        $digits = str_replace(['.', ','], '', ltrim($value, '-'));
        if (! ctype_digit($digits) || (int) $digits < 500 || (int) $digits > 50000000) {
            return null;
        }

        return (str_starts_with($value, '-') ? '-' : '').DecimalMath::round($digits);
    }

    private function contains(string $haystack, array $needles): bool
    {
        foreach ($needles as $needle) {
            if (str_contains($haystack, $needle)) {
                return true;
            }
        }

        return false;
    }
}
