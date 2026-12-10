<?php

namespace App\Http\Controllers;

use App\Models\Transaction;
use App\Services\Import\BankCsvParser;
use App\Services\TransactionService;
use App\Support\DecimalMath;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class CsvImportController extends Controller
{
    public function preview(Request $request, BankCsvParser $parser): JsonResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:2048'],
            'account_id' => ['required', 'integer', Rule::exists('accounts', 'id')->where(fn ($q) => $q->where('user_id', $user->id))],
        ]);
        $result = $parser->parse((string) file_get_contents($data['file']->getRealPath()));

        $categories = $user->categories()->get(['id', 'name', 'type']);
        $rows = collect($result['rows'])->map(function ($row, $index) use ($user, $data, $categories) {
            $duplicate = Transaction::where('user_id', $user->id)->where('account_id', $data['account_id'])
                ->whereDate('date', $row['date'])->where('amount', $row['amount'])->where('type', $row['type'])->exists();
            $note = mb_strtolower($row['note']);
            $category = $categories->first(fn ($c) => $c->type === $row['type'] && mb_strlen($c->name) >= 3 && str_contains($note, mb_strtolower($c->name)));

            return $row + ['index' => $index, 'duplicate' => $duplicate, 'category_id' => $category?->id];
        });

        return response()->json(['data' => [
            'rows' => $rows->values(),
            'skipped' => $result['skipped'],
            'columns' => array_values($result['columns']),
            'duplicates' => $rows->where('duplicate', true)->count(),
        ]]);
    }

    public function commit(Request $request, TransactionService $transactions): JsonResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'account_id' => ['required', 'integer', Rule::exists('accounts', 'id')->where(fn ($q) => $q->where('user_id', $user->id)->where('is_archived', false))],
            'rows' => ['required', 'array', 'min:1', 'max:1000'],
            'rows.*.date' => ['required', 'date_format:Y-m-d'],
            'rows.*.note' => ['nullable', 'string', 'max:255'],
            'rows.*.amount' => ['required', 'numeric', 'gt:0', 'decimal:0,2', 'max:9999999999999.99'],
            'rows.*.type' => ['required', 'in:income,expense'],
            'rows.*.category_id' => ['nullable', 'integer', Rule::exists('categories', 'id')->where(fn ($q) => $q->where('user_id', $user->id))],
        ]);

        $created = 0;
        DB::transaction(function () use ($user, $data, $transactions, &$created) {
            $seen = [];
            foreach ($data['rows'] as $row) {
                $amount = DecimalMath::round((string) $row['amount']);
                $note = trim((string) ($row['note'] ?? '')) ?: null;
                // Kunci dari isi baris (+ urutan kembarannya di file): impor file yang
                // sama dua kali tidak menggandakan transaksi, dua kopi sama harga tetap dua.
                $base = implode('|', [$data['account_id'], $row['date'], $row['type'], $amount, $note]);
                $seen[$base] = ($seen[$base] ?? 0) + 1;
                $key = 'csv-'.substr(hash('sha256', $base.'|'.$seen[$base]), 0, 40);
                $existing = Transaction::where('user_id', $user->id)->where('idempotency_key', $key)->exists();
                $transactions->createTransaction($user, [
                    'account_id' => $data['account_id'], 'type' => $row['type'], 'amount' => $amount,
                    'category_id' => $row['category_id'] ?? null, 'note' => $note, 'date' => $row['date'], 'idempotency_key' => $key,
                ]);
                $created += $existing ? 0 : 1;
            }
        }, 3);

        return response()->json(['message' => $created.' transaksi berhasil diimpor.', 'created' => $created], 201);
    }
}
