<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Durable, deliberately UN-SUBMITTED order-attempt reservations.
        // Never schedule/replay these rows as exchange orders.
        if (Schema::hasTable('bot_manual_coin_execution_attempts')) {
            throw new \RuntimeException('The manual coin attempts table already exists. Inspect it; no automatic repair is permitted.');
        }
        Schema::create('bot_manual_coin_execution_attempts', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('manual_coin_trade_intent_id');
            $table->unsignedBigInteger('bot_id');
            $table->unsignedBigInteger('manual_coin_target_id');
            $table->unsignedBigInteger('exchange_api_key_id');
            $table->unsignedBigInteger('bot_position_id')->nullable();
            $table->string('symbol', 30);
            $table->string('action', 20);
            $table->string('leg', 10); // single or reversal close. Opposite open is locked out.
            $table->string('position_type', 10);
            $table->string('order_side', 4);
            $table->boolean('reduce_only');
            $table->string('client_order_id', 32);
            $table->string('status', 30)->default('reserved_unsubmitted');
            $table->timestamps();
            $table->foreign('manual_coin_trade_intent_id', 'mc_attempt_intent_fk')
                ->references('id')->on('bot_manual_coin_trade_intents')->restrictOnDelete();
            $table->unique(['manual_coin_trade_intent_id', 'leg'], 'mc_attempt_intent_leg_uq');
            $table->unique('client_order_id', 'mc_attempt_client_order_uq');
            $table->index(['bot_id', 'status'], 'mc_attempt_bot_status_ix');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bot_manual_coin_execution_attempts');
    }
};
