<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bills', function (Blueprint $table) {
            // regular = tagihan rutin; installment = cicilan (KPR, motor, HP); paylater = Shopee/GoPay/Kredivo dsb.
            $table->string('kind', 20)->default('regular')->after('name');
            $table->string('provider', 80)->nullable()->after('kind');
            $table->unsignedSmallInteger('installment_count')->nullable()->after('frequency');
            $table->unsignedSmallInteger('installments_paid')->default(0)->after('installment_count');
        });
    }

    public function down(): void
    {
        Schema::table('bills', function (Blueprint $table) {
            $table->dropColumn(['kind', 'provider', 'installment_count', 'installments_paid']);
        });
    }
};
