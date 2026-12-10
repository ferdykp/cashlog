<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Asset;
use App\Models\AssetTransaction;
use App\Models\User;
use App\Support\DecimalMath;

/** A point-in-time view of tracked cash and investment assets, minus credit-card debt. */
class NetWorthService
{
    public function __construct(private AssetService $assets) {}

    public function summary(User $user): array
    {
        $cash = '0.00';
        foreach (Account::where('user_id', $user->id)->whereIn('type', ['cash', 'bank', 'ewallet'])->get(['balance']) as $account) {
            $cash = DecimalMath::add($cash, (string) $account->balance);
        }

        $liabilities = '0.00';
        foreach (Account::where('user_id', $user->id)->where('type', 'credit_card')->where('is_archived', false)->whereNotNull('credit_limit')->get() as $card) {
            $liabilities = DecimalMath::add($liabilities, (string) $card->creditUsed());
        }

        $marketValue = '0.00';
        $bookValueFallback = '0.00';
        $unpricedAssets = 0;
        $assets = Asset::where('user_id', $user->id)->with([
            'prices' => fn ($q) => $q->latest('captured_at')->limit(1),
            'transactions' => fn ($q) => $q->whereNull('superseded_at'),
            'allocations',
        ])->get();
        foreach ($assets as $asset) {
            $snapshot = $this->assets->snapshot($asset, false);
            if ($snapshot['estimated_value'] !== null) {
                $marketValue = DecimalMath::add($marketValue, (string) $snapshot['estimated_value']);
            } else {
                // Before the first manual NAV/buyback price, retain invested principal net of disposals.
                $bookValueFallback = DecimalMath::add($bookValueFallback, (string) $snapshot['book_value']);
                if (DecimalMath::compare($snapshot['quantity'], '0.00000000', 8) > 0) {
                    $unpricedAssets++;
                }
            }
        }

        $inTransit = '0.00';
        foreach (AssetTransaction::where('user_id', $user->id)
            ->whereNull('superseded_at')->where('type', 'subscription')->where('status', 'pending')->where('cash_debited', true)->get(['amount']) as $pending) {
            // The account has already been debited, but RDPU units are not holdings until confirmation.
            $inTransit = DecimalMath::add($inTransit, (string) $pending->amount);
        }

        $investments = DecimalMath::add(DecimalMath::add($marketValue, $bookValueFallback), $inTransit);

        // Piutang dihitung sebagai aset, utang ke orang lain sebagai kewajiban.
        $receivable = '0.00';
        $payable = '0.00';
        foreach ($user->debts()->where('status', 'open')->get(['direction', 'amount', 'paid_amount']) as $debt) {
            if ($debt->direction === 'receivable') {
                $receivable = DecimalMath::add($receivable, $debt->remaining_amount);
            } else {
                $payable = DecimalMath::add($payable, $debt->remaining_amount);
            }
        }
        $installmentDebt = '0.00';
        foreach ($user->bills()->where('status', 'active')->whereIn('kind', ['installment', 'paylater'])->whereNotNull('installment_count')->get() as $bill) {
            $installmentDebt = DecimalMath::add($installmentDebt, (string) $bill->remaining_debt);
        }
        $cardDebt = $liabilities;
        $liabilities = DecimalMath::add(DecimalMath::add($liabilities, $payable), $installmentDebt);
        $totalAssets = DecimalMath::add(DecimalMath::add($cash, $investments), $receivable);

        return [
            'cash_total' => $cash,
            'investment_market_value' => $marketValue,
            'investment_book_value_fallback' => $bookValueFallback,
            'investment_in_transit' => $inTransit,
            'investment_total' => $investments,
            'receivable_total' => $receivable,
            'total_assets' => $totalAssets,
            'credit_card_debt' => $cardDebt,
            'payable_total' => $payable,
            'installment_debt' => $installmentDebt,
            'liabilities_total' => $liabilities,
            'net_worth' => DecimalMath::subtract($totalAssets, $liabilities),
            'unpriced_assets_count' => $unpricedAssets,
            'valuation_note' => 'Kekayaan bersih = total aset (termasuk piutang yang belum dibayar) dikurangi utang kartu kredit (limit dikurangi sisa limit; kartu tanpa limit tidak dihitung) utang ke orang lain, dan sisa cicilan/paylater. Aset tanpa harga terbaru memakai nilai buku pembelian; setoran RDPU yang sudah dibayar tetapi belum dikonfirmasi dihitung sebagai investasi dalam proses.',
        ];
    }
}
