<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SplitBill extends Model
{
    protected $fillable = [
        'user_id', 'title', 'total_amount', 'my_share', 'date', 'method', 'account_id', 'category_id',
        'expense_transaction_id', 'items', 'note',
    ];

    protected $casts = [
        'total_amount' => 'decimal:2',
        'my_share' => 'decimal:2',
        'date' => 'date:Y-m-d',
        'items' => 'array',
    ];

    public function debts(): HasMany
    {
        return $this->hasMany(Debt::class)->orderBy('id');
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }
}
