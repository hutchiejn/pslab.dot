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
            || Schema::hasTable('bot_manual_coin_order_observations')) {
            throw new \RuntimeException('Manual coin dispatch schema missing or observation table already exists. Review database before migrating.');
        }
        Schema::create('bot_manual_coin_order_observations', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('manual_coin_dispatch_fence_id');
            $table->unsignedBigInteger('manual_coin_execution_attempt_id');
            $table->unsignedBigInteger('bot_id');
            $table->unsignedBigInteger('exchange_api_key_id');
            $table->string('exchange_driver', 32);
            $table->string('symbol', 30);
            $table->string('client_order_id', 32);
            $table->char('identity_digest', 64);
            $table->char('observation_digest', 64);
            $table->string('classification', 40);
            $table->string('source', 32)->default('signed_demo_order_lookup');
            $table->timestamps();
            $table->foreign('manual_coin_dispatch_fence_id', 'mc_obs_fence_fk')
                ->references('id')->on('bot_manual_coin_dispatch_fences')->restrictOnDelete();
            $table->foreign('manual_coin_execution_attempt_id', 'mc_obs_attempt_fk')
                ->references('id')->on('bot_manual_coin_execution_attempts')->restrictOnDelete();
            $table->unique(['manual_coin_dispatch_fence_id', 'observation_digest'], 'mc_obs_fence_digest_uq');
            $table->index(['bot_id', 'exchange_api_key_id', 'symbol'], 'mc_obs_scope_ix');
        });
    }

    public function down(): void
    {
        // Explicit rollback only; never delete uncertain order evidence automatically.
        Schema::dropIfExists('bot_manual_coin_order_observations');
    }
};
