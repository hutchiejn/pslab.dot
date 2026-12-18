<?php

namespace Tests\Concerns;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

trait UsesMinimalBillingSchema
{
    protected function bootMinimalBillingSchema(): void
    {
        Config::set('database.default', 'sqlite');
        Config::set('database.connections.sqlite.database', ':memory:');

        DB::purge('sqlite');
        DB::reconnect('sqlite');
        DB::statement('PRAGMA foreign_keys=ON');

        foreach (['stripe_setup_intent_usages', 'subscriptions', 'plans', 'users'] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('firstname')->nullable();
            $table->string('lastname')->nullable();
            $table->string('email')->unique();
            $table->string('stripe_customer_id')->nullable();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password')->nullable();
            $table->rememberToken();
            $table->string('avatar')->nullable();
            $table->text('address')->nullable();
            $table->string('referral_code')->nullable();
            $table->boolean('google2fa_status')->default(false);
            $table->text('google2fa_secret')->nullable();
            $table->boolean('status')->default(true);
            $table->timestamps();
        });

        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('short_description');
            $table->tinyInteger('interval')->default(1);
            $table->float('price', 10, 2)->default(0);
            $table->string('stripe_product_id')->nullable();
            $table->string('stripe_price_id')->nullable();
            $table->text('scripts')->nullable();
            $table->boolean('advertisements')->default(false);
            $table->text('custom_features')->nullable();
            $table->unsignedInteger('max_active_bots')->nullable();
            $table->decimal('max_margin_per_bot', 24, 8)->nullable();
            $table->boolean('allow_bot_sharing')->default(false);
            $table->boolean('multi_exchange_enabled')->default(false);
            $table->unsignedSmallInteger('max_exchanges_per_bot')->default(1);
            $table->text('allowed_exchange_ids')->nullable();
            $table->boolean('login_require')->default(true);
            $table->boolean('is_free')->default(false);
            $table->boolean('is_featured')->default(false);
            $table->boolean('is_visible')->default(true);
            $table->timestamps();
        });

        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('plan_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('generated_images')->default(0);
            $table->boolean('status')->default(true);
            $table->dateTime('expiry_at');
            $table->boolean('about_to_expire_reminder')->default(false);
            $table->boolean('expired_reminder')->default(false);
            $table->boolean('is_viewed')->default(false);
            $table->string('stripe_subscription_id')->nullable();
            $table->string('stripe_subscription_item_id')->nullable();
            $table->string('stripe_price_id')->nullable();
            $table->string('stripe_status')->nullable();
            $table->timestamp('current_period_start_at')->nullable();
            $table->timestamp('current_period_end_at')->nullable();
            $table->boolean('cancel_at_period_end')->default(false);
            $table->timestamp('cancel_at')->nullable();
            $table->timestamp('canceled_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->string('latest_invoice_id')->nullable();
            $table->string('default_payment_method_id')->nullable();
            $table->timestamp('billing_action_required_at')->nullable();
            $table->string('billing_action_required_invoice_id')->nullable();
            $table->timestamp('billing_recovery_reminder_last_sent_at')->nullable();
            $table->unsignedInteger('billing_recovery_reminder_count')->default(0);
            $table->timestamp('overdue_started_at')->nullable();
            $table->timestamp('expired_at')->nullable();
            $table->string('expired_reason')->nullable();
            $table->timestamp('expired_admin_notified_at')->nullable();
            $table->timestamp('grace_ends_at')->nullable();
            $table->timestamp('last_stripe_event_at')->nullable();
            $table->timestamp('bot_limits_enforce_after')->nullable();
            $table->timestamp('bot_limits_enforced_at')->nullable();
            $table->timestamp('bot_limits_blocked_due_to_open_positions_at')->nullable();
            $table->timestamp('bot_sharing_grandfathered_until')->nullable();
            $table->string('subscription_source')->default('paid');
            $table->json('pending_feature_changes')->nullable();
            $table->timestamp('pending_feature_changes_apply_at')->nullable();
            $table->timestamp('pending_feature_changes_applied_at')->nullable();
            $table->timestamps();
        });

        Schema::create('stripe_setup_intent_usages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subscription_id')->constrained()->cascadeOnDelete();
            $table->string('setup_intent_id')->unique();
            $table->string('payment_method_id');
            $table->timestamp('processed_at');
            $table->timestamps();
        });
    }
}
