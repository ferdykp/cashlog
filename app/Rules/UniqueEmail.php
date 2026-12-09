<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\DB;

/** Email unik tanpa membedakan huruf besar/kecil, di semua jenis database. */
class UniqueEmail implements ValidationRule
{
    public function __construct(private ?int $ignoreUserId = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $taken = DB::table('users')
            ->whereRaw('LOWER(email) = ?', [mb_strtolower(trim((string) $value))])
            ->when($this->ignoreUserId, fn ($query) => $query->where('id', '!=', $this->ignoreUserId))
            ->exists();

        if ($taken) {
            $fail('Email sudah digunakan.');
        }
    }
}
