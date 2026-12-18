<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('bot_manual_coin_demo_order_plans')) {
            throw new \RuntimeException('Manual coin offline order plans already exist; inspect the table before retrying.');
        }
        Schema::create('bot_manual_coin_demo_order_plans', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('manual_coin_execution_attempt_id');
            $table->unsignedBigInteger('bot_id');
            $table->unsignedBigInteger('exchange_api_key_id');
            $table->string('symbol', 30);
            $table->string('client_order_id', 32);
            $table->string('order_side', 4);
            $table->boolean('reduce_only');
            $table->decimal('base_quantity', 20, 8);
            $table->decimal('reference_price', 20, 8);
            $table->char('evidence_digest', 64);
            $table->string('source', 36)->default('operator_supplied_unverified');
            $table->string('status', 32)->default('offline_plan_unsubmitted');
            $table->timestamps();
            $table->foreign('manual_coin_execution_attempt_id', 'mc_plan_attempt_fk')
                ->references('id')->on('bot_manual_coin_execution_attempts')->restrictOnDelete();
            $table->unique('manual_coin_execution_attempt_id', 'mc_plan_attempt_uq');
            $table->unique('client_order_id', 'mc_plan_order_id_uq');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bot_manual_coin_demo_order_plans');
    }
};
