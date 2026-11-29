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
            if (! Schema::hasColumn('email_account_mappings', 'last_four')) {
                Schema::table('email_account_mappings', function (Blueprint $table) {
                    $table->string('last_four', 4)->nullable()->after('account_id');
                });
            }

            if (! $this->hasIndex('email_account_mappings', 'email_mapping_bank_last_four_unique')) {
                Schema::table('email_account_mappings', function (Blueprint $table) {
                    $table->unique(['email_connection_id', 'bank_code', 'last_four'], 'email_mapping_bank_last_four_unique');
                });
            }

            // Add the replacement first because the original unique index also
            // backs the email_connection_id foreign key in MySQL.
            if ($this->hasIndex('email_account_mappings', 'email_mapping_unique')) {
                Schema::table('email_account_mappings', function (Blueprint $table) {
                    $table->dropUnique('email_mapping_unique');
                });
            }
        }

        if (Schema::hasTable('email_transaction_imports')) {
            if (! Schema::hasColumn('email_transaction_imports', 'account_id')) {
                Schema::table('email_transaction_imports', function (Blueprint $table) {
                    $table->foreignId('account_id')->nullable()->after('bank_name')->constrained()->nullOnDelete();
                });
            }
            if (! Schema::hasColumn('email_transaction_imports', 'related_account_id')) {
                Schema::table('email_transaction_imports', function (Blueprint $table) {
                    $table->foreignId('related_account_id')->nullable()->after('account_id')->constrained('accounts')->nullOnDelete();
                });
            }

            $columns = [
                'direction' => fn (Blueprint $table) => $table->string('direction', 16)->nullable()->after('type'),
                'method' => fn (Blueprint $table) => $table->string('method', 24)->nullable()->after('direction'),
                'counterparty_bank_code' => fn (Blueprint $table) => $table->string('counterparty_bank_code', 40)->nullable()->after('method'),
                'counterparty_name' => fn (Blueprint $table) => $table->string('counterparty_name', 180)->nullable()->after('counterparty_bank_code'),
                'counterparty_last_four' => fn (Blueprint $table) => $table->string('counterparty_last_four', 4)->nullable()->after('counterparty_name'),
                'ai_confidence' => fn (Blueprint $table) => $table->decimal('ai_confidence', 4, 3)->nullable()->after('counterparty_last_four'),
                'ai_reason' => fn (Blueprint $table) => $table->string('ai_reason', 240)->nullable()->after('ai_confidence'),
            ];

            foreach ($columns as $column => $definition) {
                if (! Schema::hasColumn('email_transaction_imports', $column)) {
                    Schema::table('email_transaction_imports', $definition);
                }
            }

            // MySQL enforces enum values; SQLite stores Laravel enums as varchar.
            if (DB::getDriverName() === 'mysql') {
                DB::statement("ALTER TABLE email_transaction_imports MODIFY type ENUM('income','expense','transfer') NULL");
            }
        }
    }

    private function hasIndex(string $table, string $name): bool
    {
        return collect(Schema::getIndexes($table))->contains(fn (array $index) => ($index['name'] ?? null) === $name);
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
