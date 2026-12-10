<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class E2ESeeder extends Seeder
{
    public function run(): void
    {
        $user = User::updateOrCreate(
            ['email' => 'test@example.com'],
            [
                'name' => 'Test User',
                'password' => Hash::make('password'),
            ],
        );
        // Pengguna tanpa dompet diarahkan ke onboarding (/mulai); e2e menguji beranda.
        $user->accounts()->firstOrCreate(['name' => 'Tunai'], ['type' => 'cash', 'balance' => 0]);
    }
}
