<?php

namespace Tests\Concerns;

use App\Models\Admin;
use App\Models\Bot;
use App\Models\Exchange;
use App\Models\ExchangeApiKey;
use App\Models\Settings;
use App\Models\Subscription;
use App\Models\Symbol;
use App\Models\User;
use App\Services\TradingBots\BotMarketTypeResolver;
use App\Services\TradingBots\BotSettingsService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

trait UsesMinimalTradingBotSchema
{
    use UsesMinimalBillingSchema;

    protected function bootMinimalTradingBotSchema(): void
    {
        $this->bootMinimalBillingSchema();
        require_once database_path('migrations/2026_04_03_000001_add_timezone_to_users_table.php');
        (new \AddTimezoneToUsersTable())->up();
        (require database_path('migrations/2026_08_25_000001_create_telegram_connections_table.php'))->up();
        $this->resetMinimalTradingBotCaches();

        foreach ([
            'public_bot_synthetic_copiers',
            'uploaded_files',
            'script_categories',
            'bot_copiers',
            'bot_shares',
            'bot_scheduled_actions',
            'bot_order_executions',
            'bot_scale_in_executions',
            'bot_webhook_events',
            'bot_position_pnls',
            'bot_cumulative_pnls',
            'bot_initial_margin_histories',
            'bot_order_size_histories',
            'bot_leverage_histories',
            'bot_histories',
            'bot_imported_trades',
            'bot_positions',
            'bot_execution_targets',
            'bots',
            'failed_jobs',
            'jobs',
            'exchange_api_keys',
            'symbols',
            'exchanges',
            'extensions',
            'advertisements',
            'settings',
            'admins',
        ] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::create('admins', function (Blueprint $table) {
            $table->id();
            $table->string('firstname')->nullable();
            $table->string('lastname')->nullable();
            $table->string('email')->unique();
            $table->string('password')->nullable();
            $table->string('avatar')->nullable();
            $table->timestamp('email_verified_at')->nullable();
            $table->rememberToken();
            $table->boolean('google2fa_status')->default(false);
            $table->text('google2fa_secret')->nullable();
            $table->timestamps();
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->longText('value')->nullable();
        });

        Schema::create('advertisements', function (Blueprint $table) {
            $table->id();
            $table->string('position')->nullable();
            $table->string('size')->nullable();
            $table->string('alias')->nullable();
            $table->longText('code')->nullable();
            $table->boolean('status')->default(false);
            $table->timestamps();
        });

        Schema::create('extensions', function (Blueprint $table) {
            $table->id();
            $table->string('alias')->nullable();
            $table->longText('credentials')->nullable();
            $table->boolean('status')->default(false);
            $table->timestamps();
        });

        Schema::create('languages', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('flag')->nullable();
            $table->string('code')->nullable();
            $table->string('direction')->nullable();
            $table->integer('sort_id')->default(0);
            $table->timestamps();
        });

        Schema::create('seo_configurations', function (Blueprint $table) {
            $table->id();
            $table->string('lang')->nullable();
            $table->string('title')->nullable();
            $table->text('description')->nullable();
            $table->text('keywords')->nullable();
            $table->boolean('robots_index')->default(true);
            $table->boolean('robots_follow_links')->default(true);
            $table->timestamps();
        });

        Schema::create('navbar_menu', function (Blueprint $table) {
            $table->id();
            $table->string('lang')->nullable();
            $table->string('name')->nullable();
            $table->string('link')->nullable();
            $table->unsignedBigInteger('parent_id')->nullable();
            $table->integer('order')->default(0);
            $table->timestamps();
        });

        Schema::create('footer_menu', function (Blueprint $table) {
            $table->id();
            $table->string('lang')->nullable();
            $table->string('name')->nullable();
            $table->string('link')->nullable();
            $table->unsignedBigInteger('parent_id')->nullable();
            $table->integer('order')->default(0);
            $table->timestamps();
        });

        Schema::create('jobs', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('queue')->index();
            $table->longText('payload');
            $table->unsignedTinyInteger('attempts');
            $table->unsignedInteger('reserved_at')->nullable();
            $table->unsignedInteger('available_at');
            $table->unsignedInteger('created_at');
        });

        Schema::create('failed_jobs', function (Blueprint $table) {
            $table->id();
            $table->string('uuid')->unique();
            $table->text('connection');
            $table->text('queue');
            $table->longText('payload');
            $table->longText('exception');
            $table->timestamp('failed_at')->useCurrent();
        });

        Schema::create('exchanges', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('driver', 80)->nullable();
            $table->string('vendor', 80)->nullable();
            $table->string('market_type', 30)->nullable();
            $table->text('description')->nullable();
            $table->string('link')->nullable();
            $table->string('logo_url')->nullable();
            $table->boolean('is_visible')->default(true);
            $table->timestamps();
        });

        Schema::create('symbols', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exchange_id')->constrained('exchanges')->cascadeOnDelete();
            $table->string('name', 30);
            $table->string('symbol')->nullable();
            $table->unsignedInteger('quantity_decimal')->default(0);
            $table->decimal('quantity_min', 24, 8)->default(0);
            $table->unsignedInteger('price_decimal')->default(0);
            $table->text('logo_url')->nullable();
            $table->unsignedInteger('ranking')->nullable();
            $table->boolean('is_enabled')->default(true);
            $table->timestamps();

            $table->unique(['exchange_id', 'name']);
        });

        Schema::create('tradingview_usernames', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('username')->nullable();
            $table->unsignedTinyInteger('status')->default(1);
            $table->timestamps();
        });

        Schema::create('script_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('description')->nullable();
            $table->unsignedBigInteger('sort_id')->default(0);
            $table->timestamps();
        });

        Schema::create('uploaded_files', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('mime_type');
            $table->string('extension');
            $table->unsignedBigInteger('size');
            $table->string('path');
            $table->dateTime('expiry_at');
            $table->foreignId('category_id')->constrained('script_categories')->cascadeOnDelete();
            $table->timestamps();
        });

        Schema::create('scripts', function (Blueprint $table) {
            $table->id();
            $table->string('title')->nullable();
            $table->timestamps();
        });

        Schema::create('user_plan_pinescript_access', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('tradingview_username_id')->nullable()->constrained('tradingview_usernames')->nullOnDelete();
            $table->foreignId('script_id')->nullable()->constrained('scripts')->nullOnDelete();
            $table->unsignedTinyInteger('status')->default(1);
            $table->timestamps();
        });

        Schema::create('exchange_api_keys', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('exchange_id')->constrained('exchanges')->cascadeOnDelete();
            $table->string('name');
            $table->text('description')->nullable();
            $table->boolean('is_live')->default(true);
            $table->text('key');
            $table->text('secret');
            $table->text('passphrase')->nullable();
            $table->text('allowed_symbols')->nullable();
            $table->string('account_scope_hash', 64)->nullable()->index();
            $table->string('account_scope_source', 40)->nullable();
            $table->string('account_scope_label')->nullable();
            $table->timestamps();
        });

        Schema::create('bots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('exchange_api_key_id')->constrained('exchange_api_keys')->cascadeOnDelete();
            $table->unsignedBigInteger('parent_bot_id')->nullable();
            $table->boolean('is_child_bot')->default(false);
            $table->unsignedBigInteger('share_id')->nullable();
            $table->unsignedInteger('copier_count')->default(0);
            $table->boolean('allow_copier_multi_exchange')->default(false);
            $table->string('hash', 32)->unique();
            $table->string('name');
            $table->string('public_title')->nullable();
            $table->string('public_slug')->nullable()->unique();
            $table->string('preview_image')->nullable();
            $table->json('screenshots')->nullable();
            $table->text('description')->nullable();
            $table->text('public_description')->nullable();
            $table->string('public_short_description', 200)->nullable();
            $table->string('public_seo_keywords', 500)->nullable();
            $table->json('public_features')->nullable();
            $table->json('public_access_plan_ids')->nullable();
            $table->boolean('public_metrics_require_auth')->default(false);
            $table->string('symbol', 30);
            $table->json('trade_symbol_allowlist')->nullable();
            $table->decimal('order_size', 24, 8)->default(0);
            $table->decimal('cumulative_pnl', 24, 8)->default(0);
            $table->unsignedInteger('leverage')->default(1);
            $table->string('margin_mode', 20)->nullable();
            $table->boolean('scale_in_enabled')->default(true);
            $table->string('scale_in_mode', 20)->default('fixed');
            $table->decimal('scale_in_value', 20, 8)->default(0);
            $table->unsignedSmallInteger('max_scale_ins')->default(0);
            $table->decimal('max_position_margin', 20, 8)->nullable();
            $table->decimal('scale_in_min_distance_percent', 8, 4)->default(0);
            $table->unsignedInteger('scale_in_cooldown_minutes')->default(0);
            $table->boolean('is_live')->default(false);
            $table->boolean('status')->default(true);
            $table->boolean('is_public')->default(false)->index();
            $table->string('bot_type', 20)->default('oneway');
            $table->string('entry_direction', 5)->default('both');
            $table->date('execution_end_date')->nullable();
            $table->string('execution_end_timezone', 64)->nullable();
            $table->unsignedInteger('entry_execution_limit')->nullable();
            $table->boolean('execution_settings_editable')->default(false);
            $table->timestamp('entry_execution_tracking_started_at')->nullable();
            $table->string('investment_type', 20)->default('Fixed');
            $table->decimal('compounding_percentage', 5, 2)->default(0);
            $table->unsignedInteger('total_trades')->default(0);
            $table->unsignedInteger('total_wins')->default(0);
            $table->unsignedInteger('total_losses')->default(0);
            $table->text('webhook_url')->nullable();
            $table->string('webhook_token_hash', 64)->nullable()->unique();
            $table->string('webhook_id', 64)->nullable()->unique();
            $table->timestamp('bot_opened')->nullable();
            $table->timestamp('bot_closed')->nullable();
            $table->string('position_sync_state', 30)->default(Bot::POSITION_SYNC_READY);
            $table->string('inherited_position_type', 20)->nullable();
            $table->string('webhook_connection_status', 20)->default(Bot::WEBHOOK_CONNECTION_PENDING);
            $table->timestamp('webhook_verified_at')->nullable();
            $table->timestamp('admin_activated_at')->nullable();
            $table->string('stop_loss_type', 20)->nullable();
            $table->decimal('stop_loss_value', 20, 8)->nullable();
            $table->string('take_profit_type', 20)->nullable();
            $table->decimal('take_profit_value', 20, 8)->nullable();
            $table->boolean('sl_tp_active')->default(false);
            $table->timestamps();
        });

        (require database_path('migrations/2026_11_30_000001_add_terms_acceptance_to_bots_table.php'))->up();

        Schema::create('bot_execution_targets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bot_id')->constrained('bots')->cascadeOnDelete();
            $table->foreignId('exchange_api_key_id')->constrained('exchange_api_keys')->restrictOnDelete();
            $table->string('investment_type', 20)->default('Fixed');
            $table->decimal('compounding_percentage', 5, 2)->default(0);
            $table->decimal('order_size', 24, 8)->default(0);
            $table->unsignedInteger('leverage')->default(1);
            $table->boolean('enabled')->default(true);
            $table->string('position_sync_state', 30)->default(Bot::POSITION_SYNC_READY);
            $table->string('inherited_position_type', 20)->nullable();
            $table->timestamp('bot_opened')->nullable();
            $table->timestamp('bot_closed')->nullable();
            $table->timestamps();

            $table->unique(['bot_id', 'exchange_api_key_id']);
        });

        Schema::create('bot_shares', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parent_bot_id')->constrained('bots')->cascadeOnDelete();
            $table->foreignId('owner_user_id')->constrained('users')->cascadeOnDelete();
            $table->string('email')->nullable();
            $table->string('share_code', 20)->unique();
            $table->string('source', 30)->default('manual')->index();
            $table->string('status', 20)->default('active');
            $table->unsignedInteger('max_copiers')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });

        Schema::create('bot_copiers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('share_id')->constrained('bot_shares')->cascadeOnDelete();
            $table->foreignId('parent_bot_id')->constrained('bots')->cascadeOnDelete();
            $table->foreignId('child_bot_id')->constrained('bots')->cascadeOnDelete();
            $table->foreignId('copier_user_id')->constrained('users')->cascadeOnDelete();
            $table->string('status', 20)->default('active');
            $table->decimal('initial_margin', 20, 8)->default(0);
            $table->json('symbol_filter')->nullable();
            $table->decimal('total_copied_pnl', 20, 8)->default(0);
            $table->timestamp('started_at')->nullable();
            $table->timestamp('parent_paused_at')->nullable();
            $table->timestamp('stopped_at')->nullable();
            $table->timestamps();
        });

        Schema::create('bot_positions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bot_id')->constrained('bots')->cascadeOnDelete();
            $table->foreignId('bot_execution_target_id')->nullable()->constrained('bot_execution_targets')->nullOnDelete();
            $table->string('side', 10);
            $table->string('type', 20);
            $table->decimal('price_entry', 24, 8);
            $table->decimal('price_exit', 24, 8)->nullable();
            $table->decimal('contracts', 24, 8)->default(0);
            $table->decimal('pnl', 24, 8)->default(0);
            $table->decimal('gross_pnl', 24, 8)->nullable();
            $table->decimal('closed_pnl', 24, 8)->nullable();
            $table->json('opening_data')->nullable();
            $table->json('sl_tp_config')->nullable();
            $table->json('native_protection')->nullable();
            $table->json('closing_data')->nullable();
            $table->boolean('is_manual_close')->default(false);
            $table->string('close_source', 40)->nullable();
            $table->string('close_status', 40)->nullable();
            $table->string('close_client_order_id', 64)->nullable();
            $table->string('close_exchange_order_id', 128)->nullable();
            $table->timestamp('close_requested_at')->nullable();
            $table->timestamp('close_synced_at')->nullable();
            $table->text('close_sync_error')->nullable();
            $table->decimal('close_fee_amount', 24, 8)->nullable();
            $table->string('close_fee_asset', 20)->nullable();
            $table->timestamps();
        });

        Schema::create('bot_scheduled_actions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bot_id')->constrained('bots')->cascadeOnDelete();
            $table->foreignId('bot_position_id')->nullable()->constrained('bot_positions')->nullOnDelete();
            $table->string('action', 20);
            $table->string('position_type', 10)->nullable();
            $table->string('trigger_type', 50);
            $table->decimal('reference_price', 24, 8)->nullable();
            $table->decimal('percentage', 12, 4)->nullable();
            $table->decimal('target_price', 24, 8)->nullable();
            $table->string('price_condition', 10)->nullable();
            $table->timestamp('scheduled_at')->nullable();
            $table->string('user_timezone', 150)->nullable();
            $table->json('sl_tp_config')->nullable();
            $table->string('status', 20)->default('pending');
            $table->unsignedInteger('attempt_count')->default(0);
            $table->timestamp('triggered_at')->nullable();
            $table->timestamp('queued_at')->nullable();
            $table->timestamp('last_attempt_at')->nullable();
            $table->timestamp('executed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->text('failure_message')->nullable();
            $table->json('execution_result')->nullable();
            $table->timestamps();

            $table->index(
                ['bot_id', 'status'],
                'bot_scheduled_actions_bot_status_index'
            );

            $table->index(
                ['status', 'trigger_type', 'scheduled_at'],
                'bot_scheduled_actions_due_index'
            );

            $table->index(
                ['status', 'triggered_at', 'queued_at'],
                'bot_scheduled_actions_queue_index'
            );
        });

        Schema::create('bot_imported_trades', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bot_id')->constrained('bots')->cascadeOnDelete();
            $table->string('source', 40)->default('tradingview_import');
            $table->string('source_trade_number', 64);
            $table->string('direction', 10);
            $table->dateTime('entry_at');
            $table->dateTime('exit_at');
            $table->string('entry_signal', 160)->nullable();
            $table->string('exit_signal', 160)->nullable();
            $table->decimal('entry_price', 24, 8);
            $table->decimal('exit_price', 24, 8);
            $table->decimal('position_size_qty', 24, 8)->nullable();
            $table->decimal('position_size_value', 24, 8)->nullable();
            $table->decimal('net_pnl_usdt', 24, 8);
            $table->decimal('net_pnl_percent', 24, 8)->nullable();
            $table->string('source_file_name');
            $table->char('source_file_hash', 64);
            $table->string('source_symbol', 100)->nullable();
            $table->foreignId('imported_by_admin_id')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamps();

            $table->unique(['bot_id', 'source', 'source_trade_number']);
            $table->index(['bot_id', 'exit_at']);
        });

        Schema::create('public_bot_synthetic_copiers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bot_id')->constrained('bots')->cascadeOnDelete();
            $table->foreignId('exchange_id')->nullable()->constrained('exchanges')->nullOnDelete();
            $table->string('first_name', 100);
            $table->string('email');
            $table->decimal('initial_margin', 20, 8);
            $table->unsignedSmallInteger('leverage')->default(1);
            $table->string('start_source_trade_number', 64);
            $table->dateTime('started_at');
            $table->timestamps();

            $table->unique(['bot_id', 'start_source_trade_number']);
            $table->index(['bot_id', 'started_at']);
        });
        Schema::create('bot_webhook_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bot_id')->constrained('bots')->cascadeOnDelete();
            $table->string('alert_id')->nullable();
            $table->text('webhook_token');
            $table->string('webhook_id', 64)->nullable();
            $table->string('symbol', 30)->nullable();
            $table->string('action', 30)->nullable();
            $table->string('side', 20)->nullable();
            $table->string('position_type', 20)->nullable();
            $table->json('payload')->nullable();
            $table->string('status', 30)->default('pending');
            $table->text('status_message')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamp('received_at')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->unique(['bot_id', 'alert_id']);
        });

        Schema::create('bot_order_executions', function (Blueprint $table) {
            $table->id();
            $table->string('entry_batch_key', 69)->nullable();
            $table->foreignId('bot_id')->constrained('bots')->cascadeOnDelete();
            $table->foreignId('bot_execution_target_id')->nullable()->constrained('bot_execution_targets')->nullOnDelete();
            $table->foreignId('bot_position_id')->nullable()->constrained('bot_positions')->nullOnDelete();
            $table->foreignId('bot_webhook_event_id')->nullable()->constrained('bot_webhook_events')->nullOnDelete();
            $table->string('execution_key', 128)->unique();
            $table->string('client_order_id', 32)->unique();
            $table->string('source', 40);
            $table->string('position_type', 10);
            $table->string('side', 10);
            $table->string('status', 30)->default('prepared');
            $table->decimal('requested_quantity', 24, 12)->nullable();
            $table->string('exchange_order_id', 128)->nullable();
            $table->json('request_payload')->nullable();
            $table->json('response_payload')->nullable();
            $table->text('status_message')->nullable();
            $table->unsignedSmallInteger('reconcile_attempts')->default(0);
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('exchange_fulfilled_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('copy_dispatched_at')->nullable();
            $table->timestamp('protection_processed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('bot_scale_in_executions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bot_id')->constrained('bots')->cascadeOnDelete();
            $table->foreignId('bot_execution_target_id')->nullable()->constrained('bot_execution_targets')->nullOnDelete();
            $table->foreignId('bot_position_id')->nullable()->constrained('bot_positions')->nullOnDelete();
            $table->foreignId('bot_webhook_event_id')->nullable()->constrained('bot_webhook_events')->nullOnDelete();
            $table->string('execution_key', 128)->unique();
            $table->string('client_order_id', 32)->unique();
            $table->string('source', 40);
            $table->string('position_type', 10);
            $table->string('status', 30)->default('prepared');
            $table->string('protection_status', 30)->nullable();
            $table->decimal('requested_margin', 24, 8);
            $table->decimal('requested_quantity', 24, 12)->nullable();
            $table->decimal('contracts_before', 24, 12);
            $table->decimal('entry_price_before', 24, 8);
            $table->decimal('filled_quantity', 24, 12)->nullable();
            $table->decimal('fill_price', 24, 8)->nullable();
            $table->decimal('contracts_after', 24, 12)->nullable();
            $table->decimal('entry_price_after', 24, 8)->nullable();
            $table->string('exchange_order_id', 128)->nullable();
            $table->json('request_payload')->nullable();
            $table->json('response_payload')->nullable();
            $table->text('status_message')->nullable();
            $table->unsignedSmallInteger('reconcile_attempts')->default(0);
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('filled_at')->nullable();
            $table->timestamp('copy_dispatched_at')->nullable();
            $table->timestamps();
        });

        Schema::create('bot_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bot_id')->constrained('bots')->cascadeOnDelete();
            $table->foreignId('bot_execution_target_id')->nullable()->constrained('bot_execution_targets')->nullOnDelete();
            $table->foreignId('bot_position_id')->nullable()->constrained('bot_positions')->nullOnDelete();
            $table->foreignId('bot_webhook_event_id')->nullable()->constrained('bot_webhook_events')->nullOnDelete();
            $table->string('type', 20);
            $table->string('name');
            $table->text('description')->nullable();
            $table->json('configuration_snapshot')->nullable();
            $table->decimal('pnl', 24, 8)->nullable();
            $table->decimal('amount', 24, 8)->nullable();
            $table->decimal('margin_after', 24, 8)->nullable();
            $table->timestamps();
        });

        Schema::create('bot_leverage_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bot_id')->constrained('bots')->cascadeOnDelete();
            $table->unsignedInteger('leverage');
            $table->timestamps();
        });

        Schema::create('bot_initial_margin_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bot_id')->constrained('bots')->cascadeOnDelete();
            $table->decimal('amount', 24, 8);
            $table->timestamps();
        });

        Schema::create('bot_order_size_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bot_id')->constrained('bots')->cascadeOnDelete();
            $table->decimal('amount', 24, 8);
            $table->timestamps();
        });

        Schema::create('bot_cumulative_pnls', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bot_id')->constrained('bots')->cascadeOnDelete();
            $table->decimal('net_pnl', 24, 8)->default(0);
            $table->decimal('net_pnl_percentage', 24, 8)->default(0);
            $table->decimal('total_cumulative_pnl', 24, 8)->default(0);
            $table->decimal('total_cumulative_pnl_percentage', 24, 8)->default(0);
            $table->timestamps();
        });

        Schema::create('bot_position_pnls', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bot_id')->constrained('bots')->cascadeOnDelete();
            $table->foreignId('bot_position_id')->constrained('bot_positions')->cascadeOnDelete();
            $table->decimal('amount', 24, 8)->default(0);
            $table->timestamps();
        });

        $this->seedTradingBotSettings();
    }

    protected function seedTradingBotSettings(array $overrides = []): void
    {
        DB::table('settings')->updateOrInsert(
            ['key' => 'actions'],
            ['value' => json_encode([
                'language_type' => false,
                'force_ssl_status' => false,
            ])]
        );

        DB::table('settings')->updateOrInsert(
            ['key' => 'general'],
            ['value' => json_encode([
                'site_name' => 'PinescriptLab',
            ])]
        );

        DB::table('settings')->updateOrInsert(
            ['key' => 'media'],
            ['value' => json_encode([
                'social_image' => 'images/social-image.png',
            ])]
        );

        DB::table('settings')->updateOrInsert(
            ['key' => 'colors'],
            ['value' => json_encode([
                'primary_color' => '#6f42c1',
            ])]
        );

        DB::table('languages')->updateOrInsert(
            ['code' => 'en'],
            [
                'name' => 'English',
                'flag' => 'images/flags/en.svg',
                'direction' => 'ltr',
                'sort_id' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );

        app(BotSettingsService::class)->update(array_merge([
            'enabled' => true,
            'global_kill_switch' => false,
            'manual_test_payloads_enabled' => true,
            'max_leverage' => 20,
            'max_fixed_investment' => 1000,
            'max_daily_orders' => 20,
            'auto_pause_after_failures' => 5,
            'allowed_symbols' => 'BTCUSDT,ETHUSDT,SOLUSDT',
            'webhook_ip_whitelist_enabled' => false,
            'tradingview_allowed_cidrs' => '',
            'webhook_timestamp_max_skew_seconds' => 0,
            'enabled_bot_types' => 'oneway,reversal',
        ], $overrides));

        Settings::flushCache();
    }

    protected function createSubscribedUser(array $userOverrides = [], array $subscriptionOverrides = []): User
    {
        $now = now();

        $userId = DB::table('users')->insertGetId(array_merge([
            'firstname' => 'Bot',
            'lastname' => 'Tester',
            'email' => 'bot-' . Str::lower(Str::random(8)) . '@example.com',
            'password' => bcrypt('password'),
            'status' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ], $userOverrides));

        $planId = DB::table('plans')->insertGetId([
            'name' => 'Trading Bot Plan',
            'short_description' => 'Bot plan',
            'interval' => 1,
            'price' => 99,
            'scripts' => json_encode([]),
            'advertisements' => false,
            'custom_features' => null,
            'login_require' => true,
            'is_free' => false,
            'is_featured' => false,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DB::table('subscriptions')->insert(array_merge([
            'user_id' => $userId,
            'plan_id' => $planId,
            'generated_images' => 0,
            'status' => Subscription::STATUS_ACTIVE,
            'expiry_at' => $now->copy()->addDay(),
            'about_to_expire_reminder' => false,
            'expired_reminder' => false,
            'is_viewed' => false,
            'created_at' => $now,
            'updated_at' => $now,
        ], $subscriptionOverrides));

        return User::query()->findOrFail($userId);
    }

    protected function createAdmin(array $overrides = []): Admin
    {
        return Admin::query()->create(array_merge([
            'firstname' => 'Admin',
            'lastname' => 'User',
            'email' => 'admin-' . Str::lower(Str::random(8)) . '@example.com',
            'password' => bcrypt('password'),
            'google2fa_status' => false,
        ], $overrides));
    }

    protected function createExchange(array $overrides = []): Exchange
    {
        $payload = array_merge([
            'name' => 'Binance',
            'description' => 'Binance Futures',
            'link' => 'https://binance.com',
            'logo_url' => null,
            'is_visible' => true,
        ], $overrides);

        $name = strtolower(trim((string) ($payload['name'] ?? '')));

        if (!array_key_exists('driver', $payload) && str_contains($name, 'binance')) {
            $payload['driver'] = str_contains($name, 'spot') ? 'binance_spot' : 'binance_futures';
        }

        if (!array_key_exists('vendor', $payload) && str_contains($name, 'binance')) {
            $payload['vendor'] = 'binance';
        }

        if (!array_key_exists('market_type', $payload) && str_contains($name, 'binance')) {
            $payload['market_type'] = str_contains($name, 'spot') ? 'spot' : 'futures';
        }

        return Exchange::query()->create($payload);
    }

    protected function createSymbol(Exchange $exchange, string $name, bool $isEnabled = true): Symbol
    {
        return Symbol::query()->create([
            'exchange_id' => $exchange->id,
            'name' => strtoupper($name),
            'is_enabled' => $isEnabled,
        ]);
    }

    protected function createExchangeApiKey(User $user, Exchange $exchange, array $overrides = []): ExchangeApiKey
    {
        return ExchangeApiKey::query()->create(array_merge([
            'user_id' => $user->id,
            'exchange_id' => $exchange->id,
            'name' => 'Primary Binance',
            'description' => 'Test account',
            'is_live' => false,
            'key' => 'api-key-' . Str::random(8),
            'secret' => 'api-secret-' . Str::random(8),
        ], $overrides));
    }

    protected function createBot(User $user, ExchangeApiKey $account, array $overrides = []): Bot
    {
        return Bot::query()->create(array_merge([
            'user_id' => $user->id,
            'exchange_api_key_id' => $account->id,
            'hash' => Str::random(15),
            'name' => 'Momentum Bot',
            'description' => 'Test bot',
            'symbol' => 'BTCUSDT',
            'order_size' => 1000,
            'cumulative_pnl' => 0,
            'leverage' => 10,
            'margin_mode' => BotMarketTypeResolver::isSpotAccount($account)
                ? null
                : Bot::MARGIN_MODE_ISOLATED,
            'is_live' => false,
            'status' => true,
            'bot_type' => 'oneway',
            'investment_type' => 'Fixed',
            'compounding_percentage' => 0,
            'total_trades' => 0,
            'total_wins' => 0,
            'total_losses' => 0,
            'webhook_url' => Str::random(32),
            'webhook_id' => 'tv_prod_' . Str::lower(Str::random(32)),
            'bot_opened' => null,
            'bot_closed' => null,
            'position_sync_state' => Bot::POSITION_SYNC_READY,
            'inherited_position_type' => null,
            'webhook_connection_status' => Bot::WEBHOOK_CONNECTION_VERIFIED,
            'webhook_verified_at' => now(),
            'admin_activated_at' => now(),
        ], $overrides));
    }

    protected function resetMinimalTradingBotCaches(): void
    {
        Cache::flush();
        Settings::flushCache();

        $settingsTableExists = new \ReflectionProperty(Settings::class, 'settingsTableExists');
        $settingsTableExists->setValue(null, null);

        $subscriptionColumns = new \ReflectionProperty(Subscription::class, 'columnAvailabilityCache');
        $subscriptionColumns->setValue(null, []);
    }
}
