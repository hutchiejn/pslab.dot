<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Phase 2B-2A: durable intent ledger ONLY. No job/adapter is wired to this
        // table; prepared intents are not exchange orders and must never be
        // automatically replayed after a process restart.
        Schema::create('bot_manual_coin_trade_intents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('bot_id')->constrained('bots')->cascadeOnDelete();
            $table->foreignId('manual_coin_target_id')
                ->constrained('bot_manual_coin_targets')->restrictOnDelete();
            // Intentionally retain the historical account ID/symbol snapshots
            // even if an exchange account is subsequently disconnected.
            $table->unsignedBigInteger('exchange_api_key_id');
            $table->string('symbol', 30);
            $table->foreignId('bot_position_id')->nullable()->constrained('bot_positions')->restrictOnDelete();
            $table->string('action', 20);
            $table->string('position_type', 10);
            $table->decimal('margin_amount', 20, 8);
            $table->unsignedSmallInteger('leverage');
            $table->uuid('idempotency_key');
            $table->string('status', 20)->default('prepared');
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
            $table->unique(['bot_id', 'idempotency_key'], 'manual_coin_intent_idempotency');
            $table->index(['bot_id', 'status'], 'manual_coin_intent_bot_status');
            $table->index(['manual_coin_target_id', 'status'], 'manual_coin_intent_allocation_status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bot_manual_coin_trade_intents');
    }
};
