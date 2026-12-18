<?php

use App\Models\Settings;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::create('exchange_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('exchange', 50)->default('binance');
            $table->string('market_type', 50)->default('usd_m_futures');
            $table->string('mode', 20)->default('testnet');
            $table->string('name');
            $table->text('api_key');
            $table->text('api_secret');
            $table->text('passphrase')->nullable();
            $table->string('status', 30)->default('active');
            $table->text('last_error')->nullable();
            $table->json('balance_snapshot')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamp('last_checked_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'exchange', 'mode']);
            $table->index('status');
        });

        Schema::create('user_bots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('exchange_account_id')->constrained('exchange_accounts')->cascadeOnDelete();
            $table->string('exchange', 50)->default('binance');
            $table->string('mode', 20)->default('testnet');
            $table->string('symbol', 30);
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('position_type', 30)->default('one_way');
            $table->string('investment_type', 30)->default('fixed');
            $table->decimal('investment_value', 20, 8);
            $table->unsignedSmallInteger('leverage')->default(1);
            $table->decimal('take_profit_percent', 8, 4)->nullable();
            $table->decimal('stop_loss_percent', 8, 4)->nullable();
            $table->unsignedInteger('max_daily_orders')->nullable();
            $table->string('webhook_token', 96)->unique();
            $table->string('status', 30)->default('draft');
            $table->string('last_order_status', 30)->nullable();
            $table->text('last_error')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamp('last_signal_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status']);
            $table->index(['exchange', 'mode', 'symbol']);
        });

        Schema::create('bot_webhook_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_bot_id')->constrained('user_bots')->cascadeOnDelete();
            $table->string('alert_id')->nullable();
            $table->string('webhook_token', 96);
            $table->string('exchange', 50)->default('binance');
            $table->string('symbol', 30)->nullable();
            $table->string('action', 30)->nullable();
            $table->string('side', 20)->nullable();
            $table->json('payload')->nullable();
            $table->string('status', 30)->default('received');
            $table->text('status_message')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamp('received_at')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->index(['user_bot_id', 'alert_id']);
            $table->index(['status', 'created_at']);
        });

        Schema::create('bot_order_executions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_bot_id')->constrained('user_bots')->cascadeOnDelete();
            $table->foreignId('bot_webhook_event_id')->nullable()->constrained('bot_webhook_events')->nullOnDelete();
            $table->foreignId('exchange_account_id')->nullable()->constrained('exchange_accounts')->nullOnDelete();
            $table->string('exchange', 50)->default('binance');
            $table->string('mode', 20)->default('testnet');
            $table->string('symbol', 30);
            $table->string('action', 30);
            $table->string('side', 20);
            $table->string('order_type', 30)->default('MARKET');
            $table->decimal('quantity', 24, 12)->nullable();
            $table->decimal('investment_value', 20, 8)->nullable();
            $table->unsignedSmallInteger('leverage')->nullable();
            $table->boolean('reduce_only')->default(false);
            $table->string('client_order_id', 64)->nullable();
            $table->string('exchange_order_id', 128)->nullable();
            $table->json('request_payload')->nullable();
            $table->json('response_payload')->nullable();
            $table->string('status', 30)->default('pending');
            $table->text('error_message')->nullable();
            $table->timestamp('executed_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
            $table->index(['user_bot_id', 'created_at']);
        });

        if (Schema::hasTable('settings')) {
            if (!DB::table('settings')->where('key', 'trading_bots')->exists()) {
                DB::table('settings')->insert([
                    'key' => 'trading_bots',
                    'value' => json_encode([
                    'enabled' => true,
                    'global_kill_switch' => false,
                    'binance_enabled' => true,
                    'binance_testnet_enabled' => true,
                    'binance_live_enabled' => false,
                    'max_leverage' => 20,
                    'max_fixed_investment' => 1000,
                    'max_daily_orders' => 20,
                    'auto_pause_after_failures' => 5,
                    'allowed_symbols' => 'BTCUSDT,ETHUSDT,SOLUSDT',
                    'binance_testnet_base_url' => 'https://testnet.binancefuture.com',
                    'binance_live_base_url' => 'https://fapi.binance.com',
                    'binance_demo_base_url' => 'https://demo-fapi.binance.com',
                    'binance_ssl_verify' => true,
                    'binance_ca_bundle' => '',
                    ]),
                ]);
            }
            Settings::flushCache();
        }
    }

    public function down()
    {
        Schema::dropIfExists('bot_order_executions');
        Schema::dropIfExists('bot_webhook_events');
        Schema::dropIfExists('user_bots');
        Schema::dropIfExists('exchange_accounts');

        if (Schema::hasTable('settings')) {
            Settings::query()->where('key', 'trading_bots')->delete();
            Settings::flushCache();
        }
    }
};
