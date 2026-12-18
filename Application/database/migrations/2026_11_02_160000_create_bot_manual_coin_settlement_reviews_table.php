<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('bot_manual_coin_dispatch_fences')
            || !Schema::hasTable('bot_manual_coin_execution_attempts')
            || Schema::hasTable('bot_manual_coin_settlement_reviews')) {
            throw new RuntimeException('Manual coin settlement review schema is not at the expected migration boundary. Inspect before proceeding.');
        }
        Schema::create('bot_manual_coin_settlement_reviews', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('manual_coin_dispatch_fence_id');
            $table->unsignedBigInteger('manual_coin_execution_attempt_id');
            $table->unsignedBigInteger('bot_id');
            $table->unsignedBigInteger('exchange_api_key_id');
            $table->string('exchange_driver', 32);
            $table->string('symbol', 30);
            $table->string('client_order_id', 32);
            $table->char('fence_identity_digest', 64);
            $table->char('fill_set_digest', 64);
            $table->unsignedSmallInteger('trade_count');
            $table->decimal('filled_quantity_base', 24, 8);
            $table->decimal('average_price_usdt', 24, 8);
            $table->decimal('trade_fees_usdt', 24, 8);
            $table->decimal('allocated_entry_fee_usdt', 24, 8);
            $table->decimal('funding_usdt', 24, 8);
            $table->decimal('projected_position_quantity_base', 24, 8);
            $table->decimal('projected_entry_usdt', 24, 8)->nullable();
            $table->decimal('projected_gross_pnl_usdt', 24, 8)->nullable();
            $table->decimal('projected_net_pnl_usdt', 24, 8)->nullable();
            $table->string('status', 52)->default('unverified_review_only');
            $table->string('source', 36)->default('operator_supplied_unverified');
            $table->timestamps();
            $table->foreign('manual_coin_dispatch_fence_id', 'mc_settle_fence_fk')
                ->references('id')->on('bot_manual_coin_dispatch_fences')->restrictOnDelete();
            $table->foreign('manual_coin_execution_attempt_id', 'mc_settle_attempt_fk')
                ->references('id')->on('bot_manual_coin_execution_attempts')->restrictOnDelete();
            $table->unique('manual_coin_dispatch_fence_id', 'mc_settle_fence_single_uq');
            $table->index(['bot_id', 'exchange_api_key_id', 'symbol'], 'mc_settle_scope_ix');
        });
    }

    public function down(): void
    {
        // Explicit operator rollback only; never automatically remove disputed settlement evidence.
        Schema::dropIfExists('bot_manual_coin_settlement_reviews');
    }
};
