<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bot_manual_coin_trade_intents', function (Blueprint $table): void {
            $table->string('native_client_order_id', 32)->nullable()->unique();
        });
        Schema::table('bot_manual_coin_reversal_legs', function (Blueprint $table): void {
            $table->foreignId('continuation_intent_id')->nullable()->unique()->constrained('bot_manual_coin_trade_intents')->restrictOnDelete();
        });
        Schema::create('bot_manual_coin_demo_executions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('attempt_id')->unique()->constrained('bot_manual_coin_execution_attempts')->restrictOnDelete();
            $table->foreignId('operator_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('position_id')->nullable()->constrained('bot_positions')->restrictOnDelete();
            $table->string('status', 32)->default('send_uncertain');
            $table->string('exchange_order_id', 96)->nullable();
            $this->money($table, 'requested_quantity', 28, 8);
            $this->money($table, 'contract_value', 28, 8)->default(1);
            $this->money($table, 'prior_quantity', 28, 8);
            $this->money($table, 'prior_entry', 28, 8);
            $this->money($table, 'accounted_quantity', 28, 8)->default(0);
            $this->money($table, 'post_quantity', 28, 8)->default(0);
            $table->char('credential_digest', 64);
            $table->char('fence_digest', 64);
            $table->char('signed_request_digest', 64);
            $table->unsignedBigInteger('certified_at_ms');
            $table->timestamp('wire_claimed_at')->nullable();
            $table->timestamp('submitted_at');
            $table->timestamp('reconciled_at')->nullable();
            $table->timestamps();
        });
        Schema::create('bot_manual_coin_fill_bookings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('execution_id')->constrained('bot_manual_coin_demo_executions')->restrictOnDelete();
            $table->foreignId('position_id')->constrained('bot_positions')->restrictOnDelete();
            $table->unsignedBigInteger('exchange_api_key_id');
            $table->string('symbol', 30);
            $table->string('trade_id', 96);
            $table->string('exchange_order_id', 96);
            $this->money($table, 'quantity', 28, 8);
            $this->money($table, 'price', 28, 8);
            $this->money($table, 'fee_usdt', 28, 8);
            $this->money($table, 'realized_pnl_usdt', 28, 8);
            $table->unsignedBigInteger('executed_at_ms');
            $table->char('evidence_digest', 64);
            $table->timestamps();
            $table->unique(['exchange_api_key_id', 'symbol', 'trade_id'], 'mc_fill_native_identity');
        });
        Schema::create('bot_manual_coin_position_accounts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('position_id')->unique()->constrained('bot_positions')->restrictOnDelete();
            $this->money($table, 'quantity', 28, 8)->default(0);
            $this->money($table, 'entry_notional', 38, 16)->default(0);
            $this->money($table, 'fees_usdt', 28, 8)->default(0);
            $this->money($table, 'gross_pnl_usdt', 28, 8)->default(0);
            $this->money($table, 'funding_usdt', 28, 8)->default(0);
            $table->unsignedBigInteger('opened_at_ms');
            $table->unsignedBigInteger('funding_through_ms')->nullable();
            $table->timestamps();
        });
        Schema::create('bot_manual_coin_funding_bookings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('position_id')->constrained('bot_positions')->restrictOnDelete();
            $table->unsignedBigInteger('exchange_api_key_id');
            $table->string('symbol', 30);
            $table->string('native_id', 96);
            $this->money($table, 'amount_usdt', 28, 8);
            $table->unsignedBigInteger('settled_at_ms');
            $table->timestamps();
            $table->unique(['exchange_api_key_id', 'symbol', 'native_id'], 'mc_funding_native_identity');
        });
        Schema::create('bot_manual_coin_protection_configs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('position_id')->unique()->constrained('bot_positions')->restrictOnDelete();
            $table->foreignId('operator_id')->constrained('users')->restrictOnDelete();
            $table->char('credential_digest', 64);
            $this->money($table, 'stop_loss_price', 28, 8)->nullable();
            $this->money($table, 'take_profit_price', 28, 8)->nullable();
            $table->boolean('authorized')->default(false);
            $table->string('status', 32)->default('pending');
            $table->timestamps();
        });
        Schema::create('bot_manual_coin_protection_orders', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('config_id')->constrained('bot_manual_coin_protection_configs')->restrictOnDelete();
            $table->foreignId('position_id')->constrained('bot_positions')->restrictOnDelete();
            $table->foreignId('attempt_id')->unique()->constrained('bot_manual_coin_execution_attempts')->restrictOnDelete();
            $table->string('kind', 2);
            $table->unsignedInteger('generation');
            $this->money($table, 'trigger_price', 28, 8);
            $table->string('native_order_id', 96)->nullable();
            $table->string('execution_order_id', 96)->nullable();
            $table->json('execution_order_ids')->nullable();
            $table->string('status', 32)->default('prepared');
            $table->timestamp('cancel_claimed_at')->nullable();
            $table->char('cancel_request_digest', 64)->nullable();
            $table->timestamps();
            $table->unique(['position_id', 'kind', 'generation'], 'mc_protection_generation');
        });
    }

    private function money(Blueprint $table, string $name, int $precision, int $scale): \Illuminate\Database\Schema\ColumnDefinition
    {
        // SQLite DECIMAL has floating-point affinity. Keep the same exact strings
        // there; production MySQL retains database-enforced DECIMAL precision.
        return DB::getDriverName() === 'sqlite'
            ? $table->string($name, $precision + 2) : $table->decimal($name, $precision, $scale);
    }

    public function down(): void
    {
        // Never discard financial recovery evidence on an ordinary rollback.
        foreach (['bot_manual_coin_demo_executions', 'bot_manual_coin_fill_bookings', 'bot_manual_coin_position_accounts', 'bot_manual_coin_funding_bookings', 'bot_manual_coin_protection_configs', 'bot_manual_coin_protection_orders'] as $name) {
            if (DB::table($name)->exists()) {
                throw new RuntimeException('Manual coin accounting contains financial evidence; export and reconcile before rollback.');
            }
        }
        Schema::drop('bot_manual_coin_protection_orders');
        Schema::drop('bot_manual_coin_protection_configs');
        Schema::drop('bot_manual_coin_funding_bookings');
        Schema::drop('bot_manual_coin_position_accounts');
        Schema::drop('bot_manual_coin_fill_bookings');
        Schema::drop('bot_manual_coin_demo_executions');
        Schema::table('bot_manual_coin_reversal_legs', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('continuation_intent_id');
        });
        Schema::table('bot_manual_coin_trade_intents', function (Blueprint $table): void {
            $table->dropUnique(['native_client_order_id']);
            $table->dropColumn('native_client_order_id');
        });
    }
};
