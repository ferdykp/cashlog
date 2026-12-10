<?php

namespace App\Services\Debts;

use App\Models\Debt;
use App\Models\DebtPayment;
use App\Models\Transaction;
use App\Models\User;
use App\Services\TransactionService;
use App\Support\DecimalMath;
use App\Support\LocalClock;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Utang-piutang per orang. Uang yang benar-benar keluar/masuk dompet dicatat
 * sebagai transaksi sistem (bukan pemasukan/pengeluaran), jadi laporan bulanan
 * tidak ikut bengkak waktu kamu minjemin atau dibayar balik.
 */
class DebtService
{
    public function __construct(private TransactionService $transactions) {}

    public function summary(User $user): array
    {
        $open = $user->debts()->where('status', 'open')->get(['direction', 'amount', 'paid_amount', 'due_date', 'person_name']);
        $receivable = '0.00';
        $payable = '0.00';
        $overdue = 0;
        $today = LocalClock::today();
        foreach ($open as $debt) {
            if ($debt->direction === Debt::RECEIVABLE) {
                $receivable = DecimalMath::add($receivable, $debt->remaining_amount);
            } else {
                $payable = DecimalMath::add($payable, $debt->remaining_amount);
            }
            if ($debt->due_date && $debt->due_date->format('Y-m-d') < $today) {
                $overdue++;
            }
        }

        return [
            'receivable_total' => $receivable,
            'payable_total' => $payable,
            'net' => DecimalMath::subtract($receivable, $payable),
            'open_count' => $open->count(),
            'overdue_count' => $overdue,
            'people_count' => $open->pluck('person_name')->map(fn ($name) => mb_strtolower($name))->unique()->count(),
        ];
    }

    public function create(User $user, array $data): Debt
    {
        return DB::transaction(function () use ($user, $data) {
            $date = $data['date'] ?? LocalClock::today();
            $debt = $user->debts()->create([
                'direction' => $data['direction'],
                'person_name' => trim($data['person_name']),
                'person_phone' => $data['person_phone'] ?? null,
                'amount' => DecimalMath::round((string) $data['amount']),
                'date' => $date,
                'due_date' => $data['due_date'] ?? null,
                'note' => $data['note'] ?? null,
                'split_bill_id' => $data['split_bill_id'] ?? null,
                'account_id' => $data['account_id'] ?? null,
            ]);

            if (! empty($data['account_id'])) {
                $lend = $debt->direction === Debt::RECEIVABLE;
                $label = $data['transaction_note'] ?? (($lend ? 'Minjemin ' : 'Pinjam dari ').$debt->person_name.($debt->note ? ' · '.$debt->note : ''));
                $transaction = $this->transactions->recordSystemTransaction(
                    $user,
                    (int) $data['account_id'],
                    $lend ? 'expense' : 'income',
                    (string) $debt->amount,
                    $date,
                    mb_substr($label, 0, 500),
                    $lend ? Transaction::PURPOSE_DEBT_LEND : Transaction::PURPOSE_DEBT_BORROW,
                );
                $debt->forceFill(['transaction_id' => $transaction->id])->save();
            }

            return $debt->fresh(['payments']);
        }, 3);
    }

    public function update(User $user, Debt $debt, array $data): Debt
    {
        return DB::transaction(function () use ($user, $debt, $data) {
            $debt = $user->debts()->lockForUpdate()->findOrFail($debt->id);
            if (array_key_exists('amount', $data) && DecimalMath::compare((string) $data['amount'], (string) $debt->amount) !== 0) {
                if ($debt->transaction_id) {
                    throw ValidationException::withMessages(['amount' => 'Nominalnya sudah memotong saldo dompet. Hapus catatan ini lalu buat ulang kalau mau ganti nominal.']);
                }
                if (DecimalMath::compare((string) $data['amount'], (string) $debt->paid_amount) < 0) {
                    throw ValidationException::withMessages(['amount' => 'Nominal tidak boleh lebih kecil dari yang sudah dibayar.']);
                }
            }
            $debt->fill(collect($data)->only(['person_name', 'person_phone', 'amount', 'due_date', 'note'])->all());
            $this->refreshStatus($debt);
            $debt->save();

            return $debt->fresh(['payments']);
        }, 3);
    }

    public function delete(User $user, Debt $debt): void
    {
        DB::transaction(function () use ($user, $debt) {
            $debt = $user->debts()->lockForUpdate()->findOrFail($debt->id);
            foreach ($debt->payments()->get() as $payment) {
                $this->transactions->reverseSystemTransaction($user, $payment->transaction_id);
                $payment->delete();
            }
            $this->transactions->reverseSystemTransaction($user, $debt->transaction_id);
            $debt->delete();
        }, 3);
    }

    public function pay(User $user, Debt $debt, array $data): Debt
    {
        return DB::transaction(function () use ($user, $debt, $data) {
            $debt = $user->debts()->lockForUpdate()->findOrFail($debt->id);
            $amount = DecimalMath::round((string) ($data['amount'] ?? $debt->remaining_amount));
            if (DecimalMath::compare($amount, '0.00') <= 0) {
                throw ValidationException::withMessages(['amount' => 'Nominal harus lebih dari 0.']);
            }
            if (DecimalMath::compare($amount, $debt->remaining_amount) > 0) {
                throw ValidationException::withMessages(['amount' => 'Nominalnya lebih besar dari sisa utang ('.$debt->remaining_amount.').']);
            }
            $date = $data['date'] ?? LocalClock::today();
            $transactionId = null;
            if (! empty($data['account_id'])) {
                $incoming = $debt->direction === Debt::RECEIVABLE;
                $transactionId = $this->transactions->recordSystemTransaction(
                    $user,
                    (int) $data['account_id'],
                    $incoming ? 'income' : 'expense',
                    $amount,
                    $date,
                    mb_substr(($incoming ? 'Dibayar '.$debt->person_name : 'Bayar utang ke '.$debt->person_name).($debt->note ? ' · '.$debt->note : ''), 0, 500),
                    $incoming ? Transaction::PURPOSE_DEBT_COLLECT : Transaction::PURPOSE_DEBT_REPAY,
                )->id;
            }
            $debt->payments()->create([
                'user_id' => $user->id,
                'amount' => $amount,
                'date' => $date,
                'account_id' => $data['account_id'] ?? null,
                'transaction_id' => $transactionId,
                'note' => $data['note'] ?? null,
            ]);
            $debt->paid_amount = DecimalMath::add((string) $debt->paid_amount, $amount);
            $this->refreshStatus($debt);
            $debt->save();

            return $debt->fresh(['payments']);
        }, 3);
    }

    public function deletePayment(User $user, Debt $debt, DebtPayment $payment): Debt
    {
        return DB::transaction(function () use ($user, $debt, $payment) {
            $debt = $user->debts()->lockForUpdate()->findOrFail($debt->id);
            $payment = $debt->payments()->whereKey($payment->id)->firstOrFail();
            $this->transactions->reverseSystemTransaction($user, $payment->transaction_id);
            $debt->paid_amount = DecimalMath::subtract((string) $debt->paid_amount, (string) $payment->amount);
            $payment->delete();
            $this->refreshStatus($debt);
            $debt->save();

            return $debt->fresh(['payments']);
        }, 3);
    }

    /** Teks pengingat santai yang siap ditempel ke WhatsApp. */
    public function reminderText(Debt $debt, ?string $paymentInfo = null): string
    {
        $first = trim(explode(' ', trim($debt->person_name))[0]);
        $amount = 'Rp'.number_format((float) $debt->remaining_amount, 0, ',', '.');
        if ($debt->direction === Debt::PAYABLE) {
            return "Hai {$first}! Aku belum lupa kok, sisa utangku ke kamu {$amount}. Nanti aku kabarin pas udah transfer ya 🙏";
        }
        $what = $debt->splitBill ? 'patungan *'.$debt->splitBill->title.'*' : ($debt->note ? '*'.$debt->note.'*' : 'yang kemarin');
        $text = "Hai {$first}! Mau ingetin soal {$what}, bagianmu {$amount}";
        if ($debt->due_date) {
            $text .= ' (jatuh tempo '.$debt->due_date->locale('id')->translatedFormat('j M').')';
        }
        $text .= '.';
        if ($paymentInfo) {
            $text .= "\nBisa transfer ke ".trim($paymentInfo).'.';
        }

        return $text."\nMakasih ya! 🙌";
    }

    private function refreshStatus(Debt $debt): void
    {
        $settled = DecimalMath::compare((string) $debt->paid_amount, (string) $debt->amount) >= 0;
        $debt->status = $settled ? 'settled' : 'open';
        $debt->settled_at = $settled ? ($debt->settled_at ?? now()) : null;
    }
}
