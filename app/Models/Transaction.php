<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Transaction extends Model
{
    use HasFactory;

    /** Selisih saldo yang dicatat saat pengguna menyesuaikan saldo akun secara manual. */
    public const PURPOSE_BALANCE_ADJUSTMENT = 'balance_adjustment';

    public const PURPOSE_LABELS = [
        self::PURPOSE_BALANCE_ADJUSTMENT => 'Penyesuaian saldo',
        'asset_purchase' => 'Beli investasi',
        'asset_sale' => 'Jual investasi',
        'asset_refund' => 'Pengembalian dana investasi',
        'shared_contribution' => 'Setoran ruang bersama',
        'shared_withdrawal' => 'Penarikan ruang bersama',
        self::PURPOSE_DEBT_LEND => 'Minjemin uang',
        self::PURPOSE_DEBT_BORROW => 'Pinjam uang',
        self::PURPOSE_DEBT_COLLECT => 'Terima bayaran utang',
        self::PURPOSE_DEBT_REPAY => 'Bayar utang',
    ];

    public const PURPOSE_DEBT_LEND = 'debt_lend';

    public const PURPOSE_DEBT_BORROW = 'debt_borrow';

    public const PURPOSE_DEBT_COLLECT = 'debt_collect';

    public const PURPOSE_DEBT_REPAY = 'debt_repay';

    public static function purposeLabel(?string $purpose): ?string
    {
        return $purpose === null ? null : (self::PURPOSE_LABELS[$purpose] ?? 'Transaksi sistem');
    }

    protected $fillable = [
        'user_id',
        'account_id',
        'category_id',
        'related_account_id',
        'type',
        'amount',
        'note',
        'date',
        'attachment_url',
        'financial_purpose',
        'goal_obligation_id',
        'goal_allocation_amount',
        'idempotency_key',
    ];

    protected $casts = [
        'date' => 'date:Y-m-d',
        'amount' => 'decimal:2',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function relatedAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'related_account_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function goalObligation(): BelongsTo
    {
        return $this->belongsTo(GoalObligation::class);
    }
}
