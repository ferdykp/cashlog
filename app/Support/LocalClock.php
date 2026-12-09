<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/**
 * Server menyimpan waktu dalam UTC, tetapi "hari ini" dan "bulan ini" bagi
 * pengguna mengikuti zona waktu lokal (default WIB). Pakai helper ini untuk
 * setiap default tanggal yang terlihat pengguna, bukan now() mentah.
 */
class LocalClock
{
    public static function timezone(): string
    {
        return (string) config('app.user_timezone', 'Asia/Jakarta');
    }

    public static function now(): CarbonImmutable
    {
        return CarbonImmutable::now(self::timezone());
    }

    public static function today(): string
    {
        return self::now()->toDateString();
    }

    public static function month(): string
    {
        return self::now()->format('Y-m');
    }
}
