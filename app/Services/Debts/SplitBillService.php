<?php

namespace App\Services\Debts;

use App\Models\Debt;
use App\Models\SplitBill;
use App\Models\User;
use App\Services\TransactionService;
use App\Support\DecimalMath;
use App\Support\LocalClock;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Patungan: kamu bayar dulu, bagian teman-teman jadi piutang per orang.
 * Bagianmu sendiri dicatat sebagai pengeluaran biasa (masuk laporan),
 * bagian teman dicatat sebagai "minjemin" (tidak masuk laporan).
 */
class SplitBillService
{
    public function __construct(private DebtService $debts, private TransactionService $transactions) {}

    /** Bagi rata dalam rupiah bulat; sisa pembulatan ditanggung orang pertama (kamu). */
    public static function equalShares(string $total, int $people): array
    {
        $people = max(1, $people);
        $totalInt = (int) DecimalMath::round($total, 0);
        $base = intdiv($totalInt, $people);
        $shares = array_fill(0, $people, (string) $base);
        $shares[0] = (string) ($base + ($totalInt - $base * $people));

        return array_map(fn ($share) => DecimalMath::round($share), $shares);
    }

    public function create(User $user, array $data): SplitBill
    {
        $participants = array_values(array_filter($data['participants'] ?? [], fn ($p) => DecimalMath::compare((string) $p['amount'], '0.00') > 0));
        if (! $participants) {
            throw ValidationException::withMessages(['participants' => 'Tambahin minimal satu teman yang ikut patungan.']);
        }
        $sum = (string) ($data['my_share'] ?? '0');
        foreach ($participants as $participant) {
            $sum = DecimalMath::add($sum, (string) $participant['amount']);
        }
        if (DecimalMath::compare($sum, (string) $data['total_amount']) !== 0) {
            throw ValidationException::withMessages(['total_amount' => 'Jumlah semua bagian ('.$sum.') belum sama dengan total ('.DecimalMath::round((string) $data['total_amount']).').']);
        }

        return DB::transaction(function () use ($user, $data, $participants) {
            $date = $data['date'] ?? LocalClock::today();
            $bill = $user->splitBills()->create([
                'title' => trim($data['title']),
                'total_amount' => DecimalMath::round((string) $data['total_amount']),
                'my_share' => DecimalMath::round((string) ($data['my_share'] ?? '0')),
                'date' => $date,
                'method' => $data['method'] ?? 'custom',
                'account_id' => $data['account_id'] ?? null,
                'category_id' => $data['category_id'] ?? null,
                'items' => $data['items'] ?? null,
                'note' => $data['note'] ?? null,
            ]);

            if (! empty($data['account_id']) && DecimalMath::compare((string) $bill->my_share, '0.00') > 0) {
                $expense = $this->transactions->createTransaction($user, [
                    'account_id' => (int) $data['account_id'],
                    'category_id' => $data['category_id'] ?? null,
                    'type' => 'expense',
                    'amount' => (string) $bill->my_share,
                    'note' => mb_substr('Patungan: '.$bill->title.' (bagianku)', 0, 500),
                    'date' => $date,
                ]);
                $bill->forceFill(['expense_transaction_id' => $expense->id])->save();
            }

            foreach ($participants as $participant) {
                $this->debts->create($user, [
                    'direction' => Debt::RECEIVABLE,
                    'person_name' => $participant['name'],
                    'person_phone' => $participant['phone'] ?? null,
                    'amount' => (string) $participant['amount'],
                    'date' => $date,
                    'due_date' => $data['due_date'] ?? null,
                    'note' => $bill->title,
                    'split_bill_id' => $bill->id,
                    'account_id' => $data['account_id'] ?? null,
                    'transaction_note' => 'Talangin '.trim($participant['name']).' · '.$bill->title,
                ]);
            }

            return $bill->fresh(['debts']);
        }, 3);
    }

    public function delete(User $user, SplitBill $bill): void
    {
        DB::transaction(function () use ($user, $bill) {
            $bill = $user->splitBills()->lockForUpdate()->findOrFail($bill->id);
            foreach ($bill->debts()->get() as $debt) {
                $this->debts->delete($user, $debt);
            }
            if ($bill->expense_transaction_id && ($expense = $user->transactions()->find($bill->expense_transaction_id))) {
                $this->transactions->deleteTransaction($user, $expense);
            }
            $bill->delete();
        }, 3);
    }

    /** Satu pesan untuk grup WA: total, bagian tiap orang, dan info transfer. */
    public function groupText(SplitBill $bill, ?string $paymentInfo = null): string
    {
        $money = fn ($value) => 'Rp'.number_format((float) $value, 0, ',', '.');
        $lines = ['*Patungan '.$bill->title.'* ('.$bill->date->locale('id')->translatedFormat('j M').')', 'Total '.$money($bill->total_amount).', aku talangin dulu ya. Bagiannya:'];
        foreach ($bill->debts as $debt) {
            $lines[] = '• '.$debt->person_name.': '.$money($debt->amount).($debt->status === 'settled' ? ' ✅' : '');
        }
        if ($paymentInfo) {
            $lines[] = 'Transfer ke '.trim($paymentInfo).'.';
        }
        $lines[] = 'Makasih! 🙌';

        return implode("\n", $lines);
    }
}
