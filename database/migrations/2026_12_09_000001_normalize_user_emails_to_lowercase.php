<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

return new class extends Migration
{
    /**
     * Login selalu mencocokkan email dalam huruf kecil. Ubah email lama yang
     * masih memakai huruf besar, kecuali bila hasilnya bentrok dengan akun lain
     * (dicatat di log untuk ditangani manual).
     */
    public function up(): void
    {
        DB::table('users')->whereRaw('email <> LOWER(email)')->orderBy('id')->each(function ($user) {
            $normalized = mb_strtolower(trim($user->email));
            $collision = DB::table('users')->where('id', '!=', $user->id)->whereRaw('LOWER(email) = ?', [$normalized])->exists();
            if ($collision) {
                Log::warning('Email user tidak dinormalisasi karena bentrok dengan akun lain.', ['user_id' => $user->id]);

                return;
            }
            DB::table('users')->where('id', $user->id)->update(['email' => $normalized]);
        });
    }

    public function down(): void
    {
        // Normalisasi huruf tidak dapat dibalik.
    }
};
