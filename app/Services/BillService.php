<?php

namespace App\Services;

use App\Models\Bill;
use App\Models\Category;
use App\Models\User;
use App\Support\LocalClock;
use Illuminate\Support\Facades\DB;

class BillService
{
    public function __construct(private TransactionService $transactions) {}

    /**
     * Mark a bill as paid. When an account is given, an expense transaction is
     * recorded on that account.
     */
    public function markPaid(User $user, Bill $bill, ?int $accountId = null, ?string $date = null): Bill
    {
        return DB::transaction(function () use ($user, $bill, $accountId, $date) {
            $bill = $user->bills()->lockForUpdate()->findOrFail($bill->id);
            if ($bill->status === 'paid') {
                return $bill; // idempotent: a double tap must not record a second payment
            }

            if ($accountId) {
                // A normal expense (not a bill_payments row), so the user can still
                // edit or delete it from Aktivitas if they picked the wrong account.
                $this->transactions->createTransaction($user, [
                    'account_id' => $accountId,
                    'category_id' => $this->categoryIdFor($bill),
                    'type' => 'expense',
                    'amount' => (string) $bill->amount,
                    'note' => 'Pembayaran tagihan: '.$bill->name,
                    'date' => $date ?? LocalClock::today(),
                    'idempotency_key' => 'bill-manual-'.$bill->id.'-'.$bill->due_date->format('Y-m-d'),
                ]);
            }

            return $this->save($user, ['status' => 'paid'], $bill);
        }, 3);
    }

    public function categoryIdFor(Bill $bill): ?int
    {
        if (! $bill->category) {
            return null;
        }

        $id = Category::query()->where('user_id', $bill->user_id)->where('type', 'expense')
            ->whereRaw('LOWER(name) = ?', [mb_strtolower(trim($bill->category))])->value('id');

        return $id ? (int) $id : null;
    }

    public function save(User $user, array $data, ?Bill $bill = null): Bill
    {
        return DB::transaction(function () use ($user, $data, $bill) {
            if ($bill) {
                $bill = $user->bills()->lockForUpdate()->findOrFail($bill->id);
                $bill->update($data);
            } else {
                $bill = $user->bills()->create($data);
            }

            if ($bill->status === 'paid' && ! $bill->recurrence_generated_at) {
                $nextDate = match ($bill->frequency) {
                    'weekly' => $bill->due_date->copy()->addWeek(),
                    'monthly' => $bill->due_date->copy()->addMonthNoOverflow(),
                    'yearly' => $bill->due_date->copy()->addYearNoOverflow(),
                    default => null,
                };
                if ($nextDate) {
                    $next = $bill->replicate(['recurrence_generated_at']);
                    $next->fill(['status' => 'active', 'due_date' => $nextDate]);
                    $next->save();
                    $bill->forceFill(['recurrence_generated_at' => now()])->save();
                }
            }

            return $bill->fresh();
        }, 3);
    }
}
