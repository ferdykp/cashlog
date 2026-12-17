<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('whatsapp_connections', function (Blueprint $table) {
            $table->boolean('email_imports_enabled')->default(true);
        });
        Schema::table('email_transaction_imports', function (Blueprint $table) {
            $table->timestamp('whatsapp_notified_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('email_transaction_imports', fn (Blueprint $table) => $table->dropColumn('whatsapp_notified_at'));
        Schema::table('whatsapp_connections', fn (Blueprint $table) => $table->dropColumn('email_imports_enabled'));
    }
};
