<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Bill extends Model
{
    protected $fillable = ['user_id', 'name', 'kind', 'provider', 'installment_count', 'installments_paid', 'amount', 'due_date', 'frequency', 'status', 'category', 'note', 'reminder_enabled', 'auto_pay_enabled', 'auto_pay_account_id'];

    protected $casts = ['installment_count' => 'integer', 'installments_paid' => 'integer', 'amount' => 'decimal:2', 'due_date' => 'date', 'reminder_enabled' => 'boolean', 'auto_pay_enabled' => 'boolean'];

    protected $appends = ['installments_left', 'remaining_debt'];

    public function isInstallment(): bool
    {
        return in_array($this->kind, ['installment', 'paylater'], true) && $this->installment_count;
    }

    public function getInstallmentsLeftAttribute(): ?int
    {
        return $this->isInstallment() ? max(0, $this->installment_count - $this->installments_paid) : null;
    }

    /** Sisa utang cicilan = nominal per cicilan × sisa kali bayar. */
    public function getRemainingDebtAttribute(): ?string
    {
        return $this->isInstallment() ? bcmul((string) $this->amount, (string) $this->installments_left, 2) : null;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function autoPayAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'auto_pay_account_id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(BillPayment::class);
    }

    public function latestAutoPayment(): HasOne
    {
        return $this->hasMany(BillPayment::class)->one()->latestOfMany('scheduled_for');
    }
}
