<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('email_connections') && ! Schema::hasColumn('email_connections', 'ai_enabled')) {
            Schema::table('email_connections', function (Blueprint $table) {
                $table->boolean('ai_enabled')->default(false)->after('status');
            });
        }

        if (Schema::hasTable('email_account_mappings')) {
            Schema::table('email_account_mappings', function (Blueprint $table) {
                $table->string('last_four', 4)->nullable()->after('account_id');
                $table->dropUnique('email_mapping_unique');
            });
            Schema::table('email_account_mappings', function (Blueprint $table) {
                $table->unique(['email_connection_id', 'bank_code', 'last_four'], 'email_mapping_bank_last_four_unique');
            });
        }

        if (Schema::hasTable('email_transaction_imports')) {
            Schema::table('email_transaction_imports', function (Blueprint $table) {
                $table->foreignId('account_id')->nullable()->after('bank_name')->constrained()->nullOnDelete();
                $table->foreignId('related_account_id')->nullable()->after('account_id')->constrained('accounts')->nullOnDelete();
                $table->string('direction', 16)->nullable()->after('type');
                $table->string('method', 24)->nullable()->after('direction');
                $table->string('counterparty_bank_code', 40)->nullable()->after('method');
                $table->string('counterparty_name', 180)->nullable()->after('counterparty_bank_code');
                $table->string('counterparty_last_four', 4)->nullable()->after('counterparty_name');
                $table->decimal('ai_confidence', 4, 3)->nullable()->after('counterparty_last_four');
                $table->string('ai_reason', 240)->nullable()->after('ai_confidence');
            });

            // MySQL enforces enum values; SQLite stores Laravel enums as varchar.
            if (DB::getDriverName() === 'mysql') {
                DB::statement("ALTER TABLE email_transaction_imports MODIFY type ENUM('income','expense','transfer') NULL");
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('email_connections') && Schema::hasColumn('email_connections', 'ai_enabled')) {
            Schema::table('email_connections', function (Blueprint $table) {
                $table->dropColumn('ai_enabled');
            });
        }

        if (Schema::hasTable('email_transaction_imports')) {
            if (DB::getDriverName() === 'mysql') {
                DB::statement("UPDATE email_transaction_imports SET type = NULL WHERE type = 'transfer'");
                DB::statement("ALTER TABLE email_transaction_imports MODIFY type ENUM('income','expense') NULL");
            }
            Schema::table('email_transaction_imports', function (Blueprint $table) {
                $table->dropConstrainedForeignId('account_id');
                $table->dropConstrainedForeignId('related_account_id');
                $table->dropColumn(['direction', 'method', 'counterparty_bank_code', 'counterparty_name', 'counterparty_last_four', 'ai_confidence', 'ai_reason']);
            });
        }

        if (Schema::hasTable('email_account_mappings')) {
            Schema::table('email_account_mappings', function (Blueprint $table) {
                $table->dropUnique('email_mapping_bank_last_four_unique');
                $table->dropColumn('last_four');
            });
            Schema::table('email_account_mappings', function (Blueprint $table) {
                $table->unique(['email_connection_id', 'bank_code'], 'email_mapping_unique');
            });
        }
    }
};
