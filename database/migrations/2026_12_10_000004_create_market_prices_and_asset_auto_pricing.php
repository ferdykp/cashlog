<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('market_prices', function (Blueprint $table) {
            $table->id();
            // gold_buyback = harga buyback emas batangan (Logam Mulia); gold_spot = estimasi emas dunia × kurs.
            $table->string('key', 40);
            $table->decimal('price', 20, 2);
            $table->string('unit', 20)->default('IDR/gram');
            $table->string('source', 120);
            $table->timestamp('captured_at');
            $table->timestamps();
            $table->index(['key', 'captured_at']);
        });

        Schema::table('assets', function (Blueprint $table) {
            // Harga emas otomatis diikuti sampai pengguna mengisi harga sendiri.
            $table->boolean('auto_price')->default(true)->after('manual_current_value');
            // Perkiraan imbal hasil tahunan RDPU (%), untuk estimasi nilai di antara koreksi manual.
            $table->decimal('annual_yield', 6, 3)->nullable()->after('auto_price');
        });
    }

    public function down(): void
    {
        Schema::table('assets', function (Blueprint $table) {
            $table->dropColumn(['auto_price', 'annual_yield']);
        });
        Schema::dropIfExists('market_prices');
    }
};
