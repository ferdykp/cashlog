<?php

namespace App\Services;

use App\Models\Account;
use App\Models\BillPayment;
use App\Models\GoalCashAllocation;
use App\Models\GoalObligation;
use App\Models\Transaction;
use App\Models\User;
use App\Support\DecimalMath;
use App\Support\LocalClock;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TransactionService
{
    public function query(User $user, array $filters = []): Builder
    {
        // Every row that moved an account balance is listed, including investment
        // and shared-workspace rows, so Aktivitas reconciles with account balances.
        $query = Transaction::with(['account', 'relatedAccount', 'category'])
            ->where('user_id', $user->id);

        if (! empty($filters['month'])) {
            $start = Carbon::createFromFormat('!Y-m', $filters['month'])->startOfMonth();
            $query->whereBetween('date', [$start->toDateString(), $start->copy()->endOfMonth()->toDateString()]);
        }
        if (! empty($filters['from'])) {
            $query->where('date', '>=', $filters['from']);
        }
        if (! empty($filters['to'])) {
            $query->where('date', '<=', $filters['to']);
        }
        if (! empty($filters['type']) && $filters['type'] !== 'all') {
            $query->where('type', $filters['type']);
        }
        if (! empty($filters['account_id']) && $filters['account_id'] !== 'all') {
            $accountId = $filters['account_id'];
            $query->where(fn ($q) => $q->where('account_id', $accountId)->orWhere('related_account_id', $accountId));
        }
        if (! empty($filters['category_id']) && $filters['category_id'] !== 'all') {
            $query->where('category_id', $filters['category_id']);
        }
        if (! empty($filters['search'])) {
            // Escape wildcard LIKE agar "%" atau "_" dari pengguna dicari apa adanya.
            // Karakter escape "!" dipakai karena backslash diperlakukan berbeda oleh MySQL dan SQLite.
            $search = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], trim($filters['search'])).'%';
            $query->where(function ($q) use ($search) {
                $q->whereRaw("note LIKE ? ESCAPE '!'", [$search])
                    ->orWhereHas('category', fn ($c) => $c->whereRaw("name LIKE ? ESCAPE '!'", [$search]))
                    ->orWhereHas('account', fn ($a) => $a->whereRaw("name LIKE ? ESCAPE '!'", [$search]))
                    ->orWhereHas('relatedAccount', fn ($a) => $a->whereRaw("name LIKE ? ESCAPE '!'", [$search]));
            });
        }

        return $query->orderByDesc('date')->orderByDesc('id');
    }

    public function createTransaction(User $user, array $data): Transaction
    {
        return DB::transaction(function () use ($user, $data) {
            if (! empty($data['idempotency_key'])) {
                $existing = Transaction::where('user_id', $user->id)->where('idempotency_key', $data['idempotency_key'])->first();
                if ($existing) {
                    $normalizeNote = static function ($note): ?string {
                        $note = trim((string) ($note ?? ''));

                        return $note === '' ? null : $note;
                    };
                    $same = $existing->type === $data['type']
                        && (int) $existing->account_id === (int) $data['account_id']
                        && (int) ($existing->related_account_id ?? 0) === (int) ($data['related_account_id'] ?? $data['to_account_id'] ?? 0)
                        && (int) ($existing->category_id ?? 0) === (int) ($data['category_id'] ?? 0)
                        && DecimalMath::compare((string) $existing->amount, (string) $data['amount']) === 0
                        && $existing->date->format('Y-m-d') === $data['date']
                        && (int) ($existing->goal_obligation_id ?? 0) === (int) ($data['goal_obligation_id'] ?? 0)
                        && $normalizeNote($existing->note) === $normalizeNote($data['note'] ?? null);
                    abort_unless($same, 409, 'Kunci permintaan sudah digunakan untuk transaksi berbeda.');

                    return $existing->load(['account', 'relatedAccount', 'category']);
                }
            }
            $this->lockAccounts($user, [$data['account_id'], $data['to_account_id'] ?? null]);
            $account = $this->lockAccount($user, (int) $data['account_id']);
            $related = $data['type'] === 'transfer'
                ? $this->lockAccount($user, (int) ($data['related_account_id'] ?? $data['to_account_id']))
                : null;

            $this->applyBalanceEffect($account, $related, $data['type'], $data['amount'], 1);

            $allocationAmount = '0.00';
            if (! empty($data['goal_obligation_id'])) {
                $obligation = GoalObligation::whereHas('item.goal', fn ($q) => $q->where('user_id', $user->id))
                    ->lockForUpdate()->findOrFail($data['goal_obligation_id']);
                $remaining = (string) $obligation->remaining_amount;
                if (DecimalMath::compare((string) $data['amount'], $remaining) > 0) {
                    throw ValidationException::withMessages(['amount' => 'Nominal pembayaran melebihi sisa kewajiban.']);
                }
                $allocationAmount = $this->consumeGoalAllocation($user, $obligation, $account, (string) $data['amount']);
            }

            return $user->transactions()->create([
                'account_id' => $account->id,
                'category_id' => $data['category_id'] ?? null,
                'related_account_id' => $related?->id,
                'type' => $data['type'],
                'amount' => $data['amount'],
                'note' => $data['note'] ?? null,
                'date' => $data['date'],
                'goal_obligation_id' => $data['goal_obligation_id'] ?? null,
                'goal_allocation_amount' => $allocationAmount,
                'idempotency_key' => $data['idempotency_key'] ?? null,
            ])->load(['account', 'relatedAccount', 'category']);
        }, 3);
    }

    public function updateTransaction(User $user, Transaction $transaction, array $data): Transaction
    {
        abort_unless($transaction->user_id === $user->id, 403);

        return DB::transaction(function () use ($user, $transaction, $data) {
            $transaction = $user->transactions()->lockForUpdate()->findOrFail($transaction->id);
            abort_if(BillPayment::where('transaction_id', $transaction->id)->exists(), 409, 'Transaksi pembayaran otomatis dikelola dari menu Tagihan agar riwayat saldo tetap konsisten.');
            abort_if($transaction->financial_purpose === Transaction::PURPOSE_BALANCE_ADJUSTMENT, 409, 'Penyesuaian saldo tidak dapat diubah. Hapus lalu buat penyesuaian baru dari halaman Dompet.');
            abort_if($transaction->financial_purpose, 409, 'Transaksi ini dibuat dari halaman lain (Investasi, Bersama, atau Patungan & Utang) dan hanya bisa diubah dari sana.');
            $this->lockAccounts($user, [$transaction->account_id, $transaction->related_account_id, $data['account_id'], $data['to_account_id'] ?? null]);
            $oldAccount = $this->lockAccount($user, (int) $transaction->account_id);
            $oldRelated = $transaction->type === 'transfer' && $transaction->related_account_id
                ? $this->lockAccount($user, (int) $transaction->related_account_id) : null;
            $this->applyBalanceEffect($oldAccount, $oldRelated, $transaction->type, $transaction->amount, -1);
            $this->restoreGoalAllocation($user, $transaction);

            $newAccount = $this->lockAccount($user, (int) $data['account_id']);
            $newRelated = $data['type'] === 'transfer'
                ? $this->lockAccount($user, (int) ($data['related_account_id'] ?? $data['to_account_id'])) : null;
            $this->applyBalanceEffect($newAccount, $newRelated, $data['type'], $data['amount'], 1);

            $allocationAmount = '0.00';
            if (! empty($data['goal_obligation_id'])) {
                $obligation = GoalObligation::whereHas('item.goal', fn ($q) => $q->where('user_id', $user->id))
                    ->lockForUpdate()->findOrFail($data['goal_obligation_id']);
                $availableObligation = (string) $obligation->remaining_amount;
                if ((int) ($data['goal_obligation_id'] ?? 0) === (int) $transaction->goal_obligation_id) {
                    $availableObligation = DecimalMath::add($availableObligation, (string) $transaction->amount);
                }
                if (DecimalMath::compare((string) $data['amount'], $availableObligation) > 0) {
                    throw ValidationException::withMessages(['amount' => 'Nominal pembayaran melebihi sisa kewajiban.']);
                }
                $allocationAmount = $this->consumeGoalAllocation($user, $obligation, $newAccount, (string) $data['amount']);
            }

            $transaction->update([
                'account_id' => $newAccount->id,
                'category_id' => $data['category_id'] ?? null,
                'related_account_id' => $newRelated?->id,
                'type' => $data['type'], 'amount' => $data['amount'],
                'note' => $data['note'] ?? null, 'date' => $data['date'],
                'goal_obligation_id' => $data['goal_obligation_id'] ?? null,
                'goal_allocation_amount' => $allocationAmount,
            ]);

            return $transaction->fresh(['account', 'relatedAccount', 'category']);
        }, 3);
    }

    public function deleteTransaction(User $user, Transaction $transaction): void
    {
        abort_unless($transaction->user_id === $user->id, 403);
        DB::transaction(function () use ($user, $transaction) {
            $transaction = $user->transactions()->lockForUpdate()->findOrFail($transaction->id);
            abort_if(BillPayment::where('transaction_id', $transaction->id)->exists(), 409, 'Transaksi pembayaran otomatis dikelola dari menu Tagihan agar riwayat saldo tetap konsisten.');
            abort_if($transaction->financial_purpose && $transaction->financial_purpose !== Transaction::PURPOSE_BALANCE_ADJUSTMENT, 409, 'Transaksi ini dibuat dari halaman lain (Investasi, Bersama, atau Patungan & Utang) dan hanya bisa dibatalkan dari sana.');
            $this->lockAccounts($user, [$transaction->account_id, $transaction->related_account_id]);
            $account = $this->lockAccount($user, (int) $transaction->account_id);
            $related = $transaction->type === 'transfer' && $transaction->related_account_id
                ? $this->lockAccount($user, (int) $transaction->related_account_id) : null;
            $this->applyBalanceEffect($account, $related, $transaction->type, $transaction->amount, -1);
            $this->restoreGoalAllocation($user, $transaction);
            $transaction->delete();
        }, 3);
    }

    /**
     * Ubah saldo akun ke nilai tertentu dengan mencatat selisihnya sebagai
     * transaksi penyesuaian, sehingga saldo selalu dapat ditelusuri dari riwayat.
     * Mengembalikan null bila saldo sudah sama dengan target.
     */
    public function adjustBalance(User $user, Account $account, array $data): ?Transaction
    {
        abort_unless($account->user_id === $user->id, 403);

        return DB::transaction(function () use ($user, $account, $data) {
            if (! empty($data['idempotency_key'])) {
                $existing = Transaction::where('user_id', $user->id)->where('idempotency_key', $data['idempotency_key'])->first();
                if ($existing) {
                    abort_unless(
                        $existing->financial_purpose === Transaction::PURPOSE_BALANCE_ADJUSTMENT
                            && (int) $existing->account_id === (int) $account->id,
                        409,
                        'Kunci permintaan sudah digunakan untuk transaksi berbeda.'
                    );

                    return $existing->load(['account', 'relatedAccount', 'category']);
                }
            }

            $account = $this->lockAccount($user, (int) $account->id);
            $target = DecimalMath::round((string) $data['target_balance']);
            $difference = DecimalMath::subtract($target, (string) $account->balance);
            $comparison = DecimalMath::compare($difference, '0.00');
            if ($comparison === 0) {
                return null;
            }

            $type = $comparison > 0 ? 'income' : 'expense';
            $amount = $comparison > 0 ? $difference : DecimalMath::multiply($difference, '-1');
            $this->applyBalanceEffect($account, null, $type, $amount, 1);
            $note = trim((string) ($data['note'] ?? ''));

            return $user->transactions()->create([
                'account_id' => $account->id,
                'type' => $type,
                'amount' => $amount,
                'note' => $note === '' ? 'Penyesuaian saldo' : $note,
                'date' => $data['date'] ?? LocalClock::today(),
                'financial_purpose' => Transaction::PURPOSE_BALANCE_ADJUSTMENT,
                'idempotency_key' => $data['idempotency_key'] ?? null,
            ])->load(['account', 'relatedAccount', 'category']);
        }, 3);
    }

    /**
     * Catat transaksi sistem (misalnya minjemin uang atau bayar utang) yang
     * mengubah saldo tapi tidak masuk laporan pemasukan/pengeluaran.
     * Harus dipanggil di dalam DB::transaction milik pemanggil.
     */
    public function recordSystemTransaction(User $user, int $accountId, string $type, string $amount, string $date, string $note, string $purpose): Transaction
    {
        abort_unless(in_array($type, ['income', 'expense'], true), 422);
        $account = $this->lockAccount($user, $accountId);
        abort_if($account->is_archived, 422, 'Dompet ini sudah diarsipkan.');
        $this->applyBalanceEffect($account, null, $type, $amount, 1);

        return $user->transactions()->create([
            'account_id' => $account->id,
            'type' => $type,
            'amount' => $amount,
            'note' => $note,
            'date' => $date,
            'financial_purpose' => $purpose,
        ]);
    }

    /** Batalkan transaksi sistem: kembalikan saldo lalu hapus barisnya. */
    public function reverseSystemTransaction(User $user, ?int $transactionId): void
    {
        if (! $transactionId) {
            return;
        }
        $transaction = $user->transactions()->lockForUpdate()->find($transactionId);
        if (! $transaction) {
            return;
        }
        $account = $this->lockAccount($user, (int) $transaction->account_id);
        $this->applyBalanceEffect($account, null, $transaction->type, $transaction->amount, -1);
        $transaction->delete();
    }

    public function report(User $user, string $month): array
    {
        $start = Carbon::createFromFormat('!Y-m', $month)->startOfMonth();
        $end = $start->copy()->endOfMonth();
        $prevStart = $start->copy()->subMonth()->startOfMonth();
        $prevEnd = $prevStart->copy()->endOfMonth();

        $daily = Transaction::where('user_id', $user->id)->whereNull('financial_purpose')
            ->whereBetween('date', [$start->toDateString(), $end->toDateString()])
            ->selectRaw("date, COALESCE(SUM(CASE WHEN type='income' THEN amount ELSE 0 END),0) income, COALESCE(SUM(CASE WHEN type='expense' THEN amount ELSE 0 END),0) expense")
            ->groupBy('date')->get();
        $prev = Transaction::where('user_id', $user->id)->whereNull('financial_purpose')
            ->whereBetween('date', [$prevStart->toDateString(), $prevEnd->toDateString()])
            ->selectRaw("COALESCE(SUM(CASE WHEN type='income' THEN amount ELSE 0 END),0) income, COALESCE(SUM(CASE WHEN type='expense' THEN amount ELSE 0 END),0) expense")->first();

        $categories = Transaction::leftJoin('categories', 'transactions.category_id', '=', 'categories.id')
            ->where('transactions.user_id', $user->id)->whereNull('transactions.financial_purpose')->where('transactions.type', 'expense')->whereBetween('transactions.date', [$start->toDateString(), $end->toDateString()])
            ->groupBy('transactions.category_id', 'categories.name')
            ->selectRaw("COALESCE(categories.name,'Lainnya') name, SUM(transactions.amount) amount")
            ->orderByDesc('amount')->get();

        $income = '0.00';
        $expense = '0.00';
        $weekly = collect(range(1, 5))->map(fn ($week) => ['label' => "Week {$week}", 'income' => '0.00', 'expense' => '0.00'])->all();
        foreach ($daily as $day) {
            $week = intdiv($day->date->day - 1, 7);
            $dayIncome = DecimalMath::add((string) $day->income, '0.00');
            $dayExpense = DecimalMath::add((string) $day->expense, '0.00');
            $income = DecimalMath::add($income, $dayIncome);
            $expense = DecimalMath::add($expense, $dayExpense);
            $weekly[$week]['income'] = DecimalMath::add($weekly[$week]['income'], $dayIncome);
            $weekly[$week]['expense'] = DecimalMath::add($weekly[$week]['expense'], $dayExpense);
        }

        return ['month' => $month, 'income' => $income, 'expense' => $expense, 'net' => DecimalMath::subtract($income, $expense),
            'previous' => ['income' => DecimalMath::add((string) $prev->income, '0.00'), 'expense' => DecimalMath::add((string) $prev->expense, '0.00'), 'net' => DecimalMath::subtract((string) $prev->income, (string) $prev->expense)],
            'categories' => $categories->map(fn ($x) => ['name' => $x->name, 'amount' => DecimalMath::add((string) $x->amount, '0.00')])->values(), 'weekly' => $weekly];
    }

    public function dashboardSummary(User $user, string $month): array
    {
        $start = Carbon::createFromFormat('!Y-m', $month)->startOfMonth();
        $end = $start->copy()->endOfMonth();

        $summary = Transaction::where('user_id', $user->id)
            ->whereNull('financial_purpose')
            ->whereBetween('date', [$start->toDateString(), $end->toDateString()])
            ->selectRaw("COALESCE(SUM(CASE WHEN type='income' THEN amount ELSE 0 END),0) income, COALESCE(SUM(CASE WHEN type='expense' THEN amount ELSE 0 END),0) expense")
            ->first();

        $topCategory = Transaction::leftJoin('categories', 'transactions.category_id', '=', 'categories.id')
            ->where('transactions.user_id', $user->id)
            ->whereNull('transactions.financial_purpose')
            ->where('transactions.type', 'expense')
            ->whereBetween('transactions.date', [$start->toDateString(), $end->toDateString()])
            ->groupBy('transactions.category_id', 'categories.name')
            ->selectRaw("COALESCE(categories.name,'Lainnya') name, SUM(transactions.amount) amount")
            ->orderByDesc('amount')
            ->first();

        return [
            'month' => $month,
            'income' => DecimalMath::add((string) $summary->income, '0.00'),
            'expense' => DecimalMath::add((string) $summary->expense, '0.00'),
            'categories' => $topCategory ? [[
                'name' => $topCategory->name,
                'amount' => DecimalMath::add((string) $topCategory->amount, '0.00'),
            ]] : [],
        ];
    }

    public function cashFlow(User $user, int $months = 6): array
    {
        $months = max(1, min($months, 24));
        $now = LocalClock::now()->startOfMonth();

        $start = $now->copy()->subMonths($months - 1);
        $totals = Transaction::where('user_id', $user->id)
            ->whereNull('financial_purpose')
            ->whereBetween('date', [$start->toDateString(), $now->copy()->endOfMonth()->toDateString()])
            ->selectRaw("SUBSTR(date, 1, 7) AS month, SUM(CASE WHEN type='income' THEN amount ELSE 0 END) AS income, SUM(CASE WHEN type='expense' THEN amount ELSE 0 END) AS expense")
            ->groupByRaw('SUBSTR(date, 1, 7)')->get()->keyBy('month');

        return collect(range($months - 1, 0))->map(function ($offset) use ($totals, $now) {
            $date = $now->copy()->subMonths($offset);
            $total = $totals->get($date->format('Y-m'));

            return ['month' => $date->format('Y-m'), 'label' => $date->locale('id')->translatedFormat('M'),
                'income' => DecimalMath::add((string) ($total?->income ?? '0.00'), '0.00'), 'expense' => DecimalMath::add((string) ($total?->expense ?? '0.00'), '0.00')];
        })->all();
    }

    private function lockAccounts(User $user, array $ids): void
    {
        // Acquire every affected account in the same order, including both transfer sides.
        Account::where('user_id', $user->id)->whereIn('id', array_filter($ids))
            ->orderBy('id')->lockForUpdate()->get();
    }

    private function lockAccount(User $user, int $id): Account
    {
        return Account::where('user_id', $user->id)->lockForUpdate()->findOrFail($id);
    }

    private function applyBalanceEffect(Account $account, ?Account $related, string $type, $amount, int $direction): void
    {
        if ($type === 'income') {
            $direction === 1 ? $account->increment('balance', $amount) : $account->decrement('balance', $amount);
        } elseif ($type === 'expense') {
            $direction === 1 ? $account->decrement('balance', $amount) : $account->increment('balance', $amount);
        } elseif ($type === 'transfer') {
            $direction === 1 ? $account->decrement('balance', $amount) : $account->increment('balance', $amount);
            if ($related) {
                $direction === 1 ? $related->increment('balance', $amount) : $related->decrement('balance', $amount);
            }
        }
    }

    private function consumeGoalAllocation(User $user, GoalObligation $obligation, Account $account, string $paymentAmount): string
    {
        $item = $obligation->item()->firstOrFail();
        $goalId = $item->goal_id;
        $rows = GoalCashAllocation::where('user_id', $user->id)->where('goal_id', $goalId)->where('account_id', $account->id)->lockForUpdate()->get();
        $allocated = '0.00';
        foreach ($rows as $row) {
            $delta = $row->action === 'allocate' ? (string) $row->amount : bcmul((string) $row->amount, '-1', 2);
            $allocated = DecimalMath::add($allocated, $delta);
        }
        $consume = DecimalMath::compare($allocated, '0.00') < 0
            ? '0.00'
            : (DecimalMath::compare($allocated, $paymentAmount) < 0 ? $allocated : $paymentAmount);
        if (DecimalMath::compare($consume, '0.00') > 0) {
            GoalCashAllocation::create(['user_id' => $user->id, 'goal_id' => $goalId, 'account_id' => $account->id, 'amount' => $consume, 'action' => 'payment', 'note' => 'Digunakan untuk pembayaran target']);
        }

        return $consume;
    }

    private function restoreGoalAllocation(User $user, Transaction $transaction): void
    {
        if (! $transaction->goal_obligation_id || DecimalMath::compare((string) $transaction->goal_allocation_amount, '0.00') <= 0) {
            return;
        }
        $obligation = GoalObligation::with('item')->find($transaction->goal_obligation_id);
        if (! $obligation) {
            return;
        }
        GoalCashAllocation::create([
            'user_id' => $user->id,
            'goal_id' => $obligation->item->goal_id,
            'account_id' => $transaction->account_id,
            'amount' => $transaction->goal_allocation_amount,
            'action' => 'allocate',
            'note' => 'Pemulihan alokasi akibat perubahan atau pembatalan pembayaran',
        ]);
    }
}
