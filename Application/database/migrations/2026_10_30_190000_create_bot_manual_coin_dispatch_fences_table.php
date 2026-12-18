<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('bot_manual_coin_execution_attempts')
            || !Schema::hasColumn('bot_manual_coin_execution_attempts', 'exchange_driver')
            || Schema::hasTable('bot_manual_coin_dispatch_fences')) {
            throw new \RuntimeException('Missing required attempt schema or existing dispatch fence. Inspect manually; no destructive recovery.');
        }
        Schema::create('bot_manual_coin_dispatch_fences', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('manual_coin_execution_attempt_id');
            $table->unsignedBigInteger('bot_id');
            $table->unsignedBigInteger('exchange_api_key_id');
            $table->string('exchange_driver', 32);
            $table->string('symbol', 30);
            $table->string('client_order_id', 32);
            $table->char('identity_digest', 64);
            $table->string('status', 32)->default('prepared_no_send');
            $table->timestamps();
            $table->foreign('manual_coin_execution_attempt_id', 'mc_dispatch_attempt_fk')
                ->references('id')->on('bot_manual_coin_execution_attempts')->restrictOnDelete();
            $table->unique('manual_coin_execution_attempt_id', 'mc_dispatch_attempt_uq');
            $table->unique('client_order_id', 'mc_dispatch_client_uq');
            $table->index(['bot_id', 'status'], 'mc_dispatch_bot_status_ix');
        });
    }

    public function down(): void
    {
        // Rollback only on explicit operator invocation. Never auto-clear uncertain orders.
        Schema::dropIfExists('bot_manual_coin_dispatch_fences');
    }
};
