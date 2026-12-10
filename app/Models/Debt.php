<?php

namespace App\Models;

use App\Support\DecimalMath;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Debt extends Model
{
    public const RECEIVABLE = 'receivable';

    public const PAYABLE = 'payable';

    protected $fillable = [
        'user_id', 'direction', 'person_name', 'person_phone', 'amount', 'paid_amount', 'date', 'due_date',
        'note', 'status', 'settled_at', 'split_bill_id', 'account_id', 'transaction_id',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'paid_amount' => 'decimal:2',
        'date' => 'date:Y-m-d',
        'due_date' => 'date:Y-m-d',
        'settled_at' => 'datetime',
    ];

    protected $appends = ['remaining_amount'];

    public function getRemainingAmountAttribute(): string
    {
        $remaining = DecimalMath::subtract((string) $this->amount, (string) $this->paid_amount);

        return DecimalMath::compare($remaining, '0.00') > 0 ? $remaining : '0.00';
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(DebtPayment::class)->orderByDesc('date')->orderByDesc('id');
    }

    public function splitBill(): BelongsTo
    {
        return $this->belongsTo(SplitBill::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }
}
