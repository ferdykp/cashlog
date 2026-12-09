<?php

namespace App\Services;

use App\Models\User;

/** Kategori awal agar pengguna baru bisa langsung mencatat tanpa menyiapkan apa pun. */
class DefaultCategories
{
    public const EXPENSE = [
        ['Makan & minum', '#B75A4E'],
        ['Transportasi', '#536F83'],
        ['Belanja', '#A97842'],
        ['Tagihan & utilitas', '#6D7284'],
        ['Kesehatan', '#6D9B7A'],
        ['Hiburan', '#8B5CF6'],
        ['Pendidikan', '#08796D'],
        ['Lainnya', '#6D7284'],
    ];

    public const INCOME = [
        ['Gaji', '#08796D'],
        ['Bonus', '#6D9B7A'],
        ['Pemasukan lain', '#536F83'],
    ];

    public function seed(User $user): void
    {
        if ($user->categories()->exists()) {
            return;
        }

        $rows = [];
        foreach (['expense' => self::EXPENSE, 'income' => self::INCOME] as $type => $categories) {
            foreach ($categories as [$name, $color]) {
                $rows[] = ['name' => $name, 'type' => $type, 'color' => $color];
            }
        }
        $user->categories()->createMany($rows);
    }
}
