<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('whatsapp_connections', function (Blueprint $table) {
            // Semua pesan proaktif opt-in: default mati.
            $table->boolean('weekly_recap_enabled')->default(false);
            $table->boolean('budget_alerts_enabled')->default(false);
            $table->boolean('due_reminders_enabled')->default(false);
        });

        // Satu baris per pesan proaktif supaya tidak pernah terkirim dobel.
        Schema::create('whatsapp_proactive_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 30);
            $table->string('period_key', 80);
            $table->timestamp('sent_at')->nullable();
            $table->string('status', 20)->default('queued');
            $table->timestamps();
            $table->unique(['user_id', 'kind', 'period_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_proactive_messages');
        Schema::table('whatsapp_connections', function (Blueprint $table) {
            $table->dropColumn(['weekly_recap_enabled', 'budget_alerts_enabled', 'due_reminders_enabled']);
        });
    }
};
