<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MarketPrice extends Model
{
    public const GOLD_BUYBACK = 'gold_buyback';

    public const GOLD_SPOT = 'gold_spot';

    protected $fillable = ['key', 'price', 'unit', 'source', 'captured_at'];

    protected function casts(): array
    {
        return ['captured_at' => 'datetime', 'price' => 'decimal:2'];
    }

    public static function latestFor(string $key): ?self
    {
        return static::where('key', $key)->latest('captured_at')->latest('id')->first();
    }
}
