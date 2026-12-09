<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

class Category extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'parent_id',
        'name',
        'type',
        'icon',
        'color',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(Category::class, 'parent_id');
    }

    public function budgets(): HasMany
    {
        return $this->hasMany(Budget::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    /** The category itself plus every subcategory below it. */
    public static function descendantIds(int $userId, int $categoryId): array
    {
        return self::descendantIdsFrom(
            self::where('user_id', $userId)->whereNotNull('parent_id')->pluck('parent_id', 'id'),
            $categoryId,
        );
    }

    /** @param  Collection<int,int>  $parents  child id => parent id */
    public static function descendantIdsFrom(Collection $parents, int $categoryId): array
    {
        $ids = [$categoryId];
        for ($i = 0; $i < count($ids); $i++) {
            foreach ($parents as $child => $parent) {
                if ((int) $parent === $ids[$i] && ! in_array((int) $child, $ids, true)) {
                    $ids[] = (int) $child;
                }
            }
        }

        return $ids;
    }
}
