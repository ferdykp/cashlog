<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('split_bills', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title', 120);
            $table->decimal('total_amount', 15, 2);
            $table->decimal('my_share', 15, 2)->default(0);
            $table->date('date');
            $table->string('method', 20)->default('equal'); // equal, custom, items
            $table->foreignId('account_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('category_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('expense_transaction_id')->nullable()->constrained('transactions')->nullOnDelete();
            $table->json('items')->nullable();
            $table->text('note')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'date']);
        });

        Schema::create('debts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // receivable = orang lain utang ke aku (piutang); payable = aku utang ke orang lain.
            $table->string('direction', 12);
            $table->string('person_name', 100);
            $table->string('person_phone', 30)->nullable();
            $table->decimal('amount', 15, 2);
            $table->decimal('paid_amount', 15, 2)->default(0);
            $table->date('date');
            $table->date('due_date')->nullable();
            $table->text('note')->nullable();
            $table->string('status', 12)->default('open');
            $table->timestamp('settled_at')->nullable();
            $table->foreignId('split_bill_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('account_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('transaction_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->index(['user_id', 'status', 'direction']);
            $table->index(['user_id', 'person_name']);
        });

        Schema::create('debt_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('debt_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->decimal('amount', 15, 2);
            $table->date('date');
            $table->foreignId('account_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('transaction_id')->nullable()->constrained()->nullOnDelete();
            $table->string('note', 255)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('debt_payments');
        Schema::dropIfExists('debts');
        Schema::dropIfExists('split_bills');
    }
};
