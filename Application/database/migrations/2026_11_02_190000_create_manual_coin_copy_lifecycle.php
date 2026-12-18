<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bot_manual_coin_copy_grants', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('copier_id')->unique()->constrained('bot_copiers')->restrictOnDelete();
            $table->foreignId('operator_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('allocation_id')->unique()->constrained('bot_manual_coin_targets')->restrictOnDelete();
            $table->char('credential_digest', 64);
            $table->boolean('enabled')->default(false);
            $table->boolean('cross_exchange_authorized')->default(false);
            $table->timestamps();
        });
        Schema::create('bot_manual_coin_copy_cycles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('copier_id')->constrained('bot_copiers')->restrictOnDelete();
            $table->foreignId('parent_position_id')->constrained('bot_positions')->restrictOnDelete();
            $table->foreignId('child_position_id')->nullable()->unique()->constrained('bot_positions')->restrictOnDelete();
            $table->string('parent_quantity_seen', 32)->default('0.00000000');
            $table->timestamps();
            $table->unique(['copier_id', 'parent_position_id'], 'mc_copy_position_cycle');
        });
        Schema::create('bot_manual_coin_copy_deliveries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('parent_execution_id')->constrained('bot_manual_coin_demo_executions')->restrictOnDelete();
            $table->foreignId('copier_id')->constrained('bot_copiers')->restrictOnDelete();
            $table->foreignId('grant_id')->constrained('bot_manual_coin_copy_grants')->restrictOnDelete();
            $table->foreignId('intent_id')->nullable()->unique()->constrained('bot_manual_coin_trade_intents')->restrictOnDelete();
            $table->foreignId('cycle_id')->nullable()->constrained('bot_manual_coin_copy_cycles')->restrictOnDelete();
            $table->uuid('request_id')->unique();
            $table->string('action', 16);
            $table->string('reduction_numerator', 32)->nullable();
            $table->string('reduction_denominator', 32)->nullable();
            $table->string('status', 32)->default('pending');
            $table->string('failure_code', 40)->nullable();
            $table->timestamps();
            $table->unique(['parent_execution_id', 'copier_id'], 'mc_copy_parent_delivery');
        });
        Schema::create('bot_manual_coin_copy_exits', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('grant_id')->constrained('bot_manual_coin_copy_grants')->restrictOnDelete();
            $table->foreignId('cycle_id')->constrained('bot_manual_coin_copy_cycles')->restrictOnDelete();
            $table->foreignId('operator_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('intent_id')->nullable()->unique()->constrained('bot_manual_coin_trade_intents')->restrictOnDelete();
            $table->uuid('request_id')->unique();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['exits', 'deliveries', 'cycles', 'grants'] as $suffix) {
            if (DB::table('bot_manual_coin_copy_' . $suffix)->exists()) {
                throw new RuntimeException('Copy authorization/recovery records must be retained; reconcile and export before rollback.');
            }
        }
        foreach (['exits', 'deliveries', 'cycles', 'grants'] as $suffix) { Schema::drop('bot_manual_coin_copy_' . $suffix); }
    }
};
