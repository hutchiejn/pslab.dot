<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Reversal is still staging only. Each leg has its own immutable order
        // reference; no worker or adapter consumes these rows in this release.
        // MySQL DDL may leave this table behind if an earlier migration failed.
        // Never drop or silently reuse it; an operator must inspect it first.
        if (Schema::hasTable('bot_manual_coin_reversal_legs')) {
            throw new RuntimeException(
                'bot_manual_coin_reversal_legs already exists while its migration is pending. ' .
                'Inspect its rows and schema, preserve or rename the partial table, then retry.'
            );
        }

        Schema::create('bot_manual_coin_reversal_legs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('manual_coin_trade_intent_id');
            // Explicit short constraint name: Laravel's generated name is 65 chars
            // and exceeds MySQL's 64-character identifier limit.
            $table->foreign('manual_coin_trade_intent_id', 'mc_rev_intent_fk')
                ->references('id')->on('bot_manual_coin_trade_intents')
                ->restrictOnDelete();
            $table->string('leg', 10); // close, open
            $table->string('client_order_id', 32)->unique();
            $table->string('position_type', 10); // original for close, opposite for open
            $table->string('order_side', 4); // buy or sell
            $table->boolean('reduce_only');
            $table->string('status', 30); // prepared, awaiting_verified_flat, cancelled
            $table->timestamps();
            $table->unique(['manual_coin_trade_intent_id', 'leg'], 'manual_coin_reverse_one_leg_each');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bot_manual_coin_reversal_legs');
    }
};
