<?php

namespace App\Services\Import;

use App\Support\DecimalMath;
use Carbon\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Baca CSV mutasi rekening dari berbagai bank (BCA, Mandiri, BRI, Jago, dll.)
 * tanpa format khusus: cari baris judul, kenali kolom tanggal, keterangan,
 * nominal (atau debit/kredit), lalu ubah tiap baris jadi transaksi.
 */
class BankCsvParser
{
    private const DATE = ['tanggal', 'tgl', 'date', 'posting date', 'transaction date', 'tanggal transaksi', 'waktu'];

    private const DESC = ['keterangan', 'deskripsi', 'description', 'uraian', 'remark', 'remarks', 'detail', 'catatan', 'transaksi', 'narasi'];

    private const AMOUNT = ['jumlah', 'amount', 'nominal', 'mutasi', 'nilai'];

    private const DEBIT = ['debit', 'debet', 'keluar', 'pengeluaran', 'withdrawal', 'dr'];

    private const CREDIT = ['kredit', 'credit', 'masuk', 'pemasukan', 'deposit', 'cr'];

    private const TYPE = ['db/cr', 'd/k', 'tipe', 'type', 'jenis', 'dk', 'cr/db'];

    public function parse(string $content, int $limit = 1000): array
    {
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content);
        $lines = preg_split('/\R/u', trim($content));
        $delimiter = $this->delimiter($lines);
        $rows = array_map(fn ($line) => array_map('trim', str_getcsv($line, $delimiter, '"', '')), $lines);

        [$headerIndex, $columns] = $this->header($rows);
        if ($headerIndex === null) {
            throw ValidationException::withMessages(['file' => 'Kolom tanggal dan nominal belum ketemu. Pastikan file CSV punya baris judul seperti "Tanggal, Keterangan, Jumlah".']);
        }

        $result = [];
        $skipped = 0;
        foreach (array_slice($rows, $headerIndex + 1) as $row) {
            if (count(array_filter($row, fn ($cell) => $cell !== '')) < 2) {
                continue;
            }
            $parsed = $this->row($row, $columns);
            if ($parsed === null) {
                $skipped++;

                continue;
            }
            $result[] = $parsed;
            if (count($result) >= $limit) {
                break;
            }
        }

        return ['rows' => $result, 'skipped' => $skipped, 'columns' => array_map(fn ($i) => $rows[$headerIndex][$i] ?? null, array_filter($columns, fn ($i) => $i !== null))];
    }

    private function delimiter(array $lines): string
    {
        $sample = implode("\n", array_slice($lines, 0, 15));
        $counts = [',' => substr_count($sample, ','), ';' => substr_count($sample, ';'), "\t" => substr_count($sample, "\t"), '|' => substr_count($sample, '|')];
        arsort($counts);

        return (string) array_key_first($counts);
    }

    private function header(array $rows): array
    {
        foreach (array_slice($rows, 0, 25, true) as $index => $row) {
            $cells = array_map(fn ($cell) => mb_strtolower(trim($cell, " \t\"'.:")), $row);
            $find = function (array $names) use ($cells) {
                foreach ($cells as $i => $cell) {
                    if (in_array($cell, $names, true)) {
                        return $i;
                    }
                }
                foreach ($cells as $i => $cell) {
                    foreach ($names as $name) {
                        if (mb_strlen($name) > 3 && str_contains($cell, $name)) {
                            return $i;
                        }
                    }
                }

                return null;
            };
            $columns = [
                'date' => $find(self::DATE), 'desc' => $find(self::DESC), 'amount' => $find(self::AMOUNT),
                'debit' => $find(self::DEBIT), 'credit' => $find(self::CREDIT), 'type' => $find(self::TYPE),
            ];
            if ($columns['date'] !== null && ($columns['amount'] !== null || ($columns['debit'] !== null && $columns['credit'] !== null))) {
                return [$index, $columns];
            }
        }

        return [null, []];
    }

    private function row(array $row, array $columns): ?array
    {
        $date = $this->date($row[$columns['date']] ?? '');
        if (! $date) {
            return null;
        }
        $type = null;
        $amount = null;
        if ($columns['debit'] !== null && $columns['credit'] !== null && $columns['amount'] === null) {
            $debit = $this->money($row[$columns['debit']] ?? '');
            $credit = $this->money($row[$columns['credit']] ?? '');
            if ($debit && DecimalMath::compare($debit['value'], '0.00') > 0) {
                [$type, $amount] = ['expense', $debit['value']];
            } elseif ($credit && DecimalMath::compare($credit['value'], '0.00') > 0) {
                [$type, $amount] = ['income', $credit['value']];
            }
        } else {
            $raw = $row[$columns['amount']] ?? '';
            $money = $this->money($raw);
            if ($money) {
                $amount = $money['value'];
                $marker = mb_strtolower(($columns['type'] !== null ? ($row[$columns['type']] ?? '') : '').' '.$raw);
                $type = match (true) {
                    $money['negative'], (bool) preg_match('/\b(db|d|debit|debet|keluar)\b/u', $marker) => 'expense',
                    (bool) preg_match('/\b(cr|k|kredit|credit|masuk)\b/u', $marker) => 'income',
                    default => 'expense',
                };
            }
        }
        if (! $amount || DecimalMath::compare($amount, '0.00') <= 0) {
            return null;
        }
        $desc = $columns['desc'] !== null ? ($row[$columns['desc']] ?? '') : '';
        $desc = trim(preg_replace('/\s+/u', ' ', $desc));

        return ['date' => $date, 'note' => mb_substr($desc, 0, 255), 'amount' => $amount, 'type' => $type];
    }

    private function money(string $value): ?array
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        $negative = str_starts_with($value, '-') || (str_starts_with($value, '(') && str_ends_with($value, ')'));
        $number = preg_replace('/[^\d.,]/', '', $value);
        if ($number === '') {
            return null;
        }
        if (preg_match('/^\d{1,3}(?:\.\d{3})+(?:,\d{1,2})?$/', $number) || preg_match('/^\d+,\d{1,2}$/', $number)) {
            $number = str_replace(',', '.', str_replace('.', '', $number));
        } else {
            $number = str_replace(',', '', $number);
        }
        if (! is_numeric($number)) {
            return null;
        }

        return ['value' => DecimalMath::round($number), 'negative' => $negative];
    }

    private function date(string $value): ?string
    {
        $value = trim(preg_replace('/\s+\d{1,2}[:.]\d{2}(?::\d{2})?.*$/', '', trim($value, " \t'\"")));
        if ($value === '') {
            return null;
        }
        $months = ['jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'mei' => 5, 'may' => 5, 'jun' => 6, 'jul' => 7, 'agu' => 8, 'agt' => 8, 'aug' => 8, 'sep' => 9, 'okt' => 10, 'oct' => 10, 'nov' => 11, 'des' => 12, 'dec' => 12];
        try {
            if (preg_match('/^(\d{4})[-\/.](\d{1,2})[-\/.](\d{1,2})$/', $value, $m)) {
                return Carbon::create((int) $m[1], (int) $m[2], (int) $m[3])->toDateString();
            }
            if (preg_match('/^(\d{1,2})[-\/.](\d{1,2})[-\/.](\d{2,4})$/', $value, $m)) {
                $year = (int) $m[3] < 100 ? 2000 + (int) $m[3] : (int) $m[3];

                return Carbon::create($year, (int) $m[2], (int) $m[1])->toDateString();
            }
            if (preg_match('/^(\d{1,2})[-\/.](\d{1,2})$/', $value, $m)) {
                // Mutasi BCA tanpa tahun: anggap tahun ini, mundur setahun kalau jatuh di masa depan.
                $date = Carbon::create((int) now()->year, (int) $m[2], (int) $m[1]);

                return ($date->isFuture() ? $date->subYear() : $date)->toDateString();
            }
            if (preg_match('/^(\d{1,2})[\s-]+([a-z]{3})[a-z]*[\s-]+(\d{2,4})$/i', $value, $m) && isset($months[mb_strtolower($m[2])])) {
                $year = (int) $m[3] < 100 ? 2000 + (int) $m[3] : (int) $m[3];

                return Carbon::create($year, $months[mb_strtolower($m[2])], (int) $m[1])->toDateString();
            }
        } catch (\Throwable) {
            return null;
        }

        return null;
    }
}
