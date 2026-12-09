<?php

namespace App\Models;

use App\Support\DecimalMath;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Account extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'name',
        'type',
        'provider',
        'purpose',
        'balance',
        'credit_limit',
        'color',
        'icon',
        'is_archived',
    ];

    protected $casts = [
        'balance' => 'decimal:2',
        'credit_limit' => 'decimal:2',
        'is_archived' => 'boolean',
    ];

    /** Outstanding credit-card debt: limit minus remaining limit, never below zero. */
    public function creditUsed(): ?string
    {
        if ($this->type !== 'credit_card' || $this->credit_limit === null) {
            return null;
        }
        $used = DecimalMath::subtract((string) $this->credit_limit, (string) $this->balance);

        return DecimalMath::compare($used, '0.00') > 0 ? $used : '0.00';
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    public function cashAllocations(): HasMany
    {
        return $this->hasMany(GoalCashAllocation::class);
    }
}
