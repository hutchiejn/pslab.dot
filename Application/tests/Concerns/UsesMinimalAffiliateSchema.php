<?php

namespace Tests\Concerns;

use Database\Seeders\SettingsTableSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

trait UsesMinimalAffiliateSchema
{
    protected function bootMinimalAffiliateSchema(): void
    {
        Config::set('database.default', 'sqlite');
        Config::set('database.connections.sqlite.database', ':memory:');

        DB::purge('sqlite');
        DB::reconnect('sqlite');
        DB::statement('PRAGMA foreign_keys=ON');

        foreach ([
            'affiliate_commissions',
            'affiliate_payout_requests',
            'affiliate_payout_details',
            'transactions',
            'subscriptions',
            'plans',
            'settings',
            'users',
        ] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('firstname')->nullable();
            $table->string('lastname')->nullable();
            $table->string('email')->unique()->nullable();
            $table->string('referral_code', 32)->nullable()->unique();
            $table->unsignedBigInteger('referrer_id')->nullable();
            $table->timestamp('referred_at')->nullable();
            $table->decimal('affiliate_commission_percentage', 5, 2)->nullable();
            $table->text('address')->nullable();
            $table->string('avatar')->nullable();
            $table->string('password')->nullable();
            $table->string('stripe_customer_id')->nullable();
            $table->timestamp('email_verified_at')->nullable();
            $table->boolean('google2fa_status')->default(false);
            $table->text('google2fa_secret')->nullable();
            $table->boolean('status')->default(true);
            $table->rememberToken();
            $table->boolean('is_viewed')->default(false);
            $table->timestamps();

            $table->foreign('referrer_id')->references('id')->on('users')->nullOnDelete();
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->longText('value');
        });

        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('short_description')->default('Test plan');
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
            $table->text('allowed_exchange_ids')->nullable();
            $table->boolean('is_free')->default(false);
            $table->boolean('is_featured')->default(false);
            $table->timestamps();
        });

        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('plan_id')->constrained()->cascadeOnDelete();
            $table->boolean('status')->default(true);
            $table->dateTime('expiry_at');
            $table->timestamp('current_period_start_at')->nullable();
            $table->timestamp('current_period_end_at')->nullable();
            $table->string('stripe_subscription_id')->nullable();
            $table->string('stripe_status')->nullable();
            $table->timestamps();
        });

        Schema::create('transactions', function (Blueprint $table) {
            $table->id();
            $table->string('checkout_id')->nullable();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('plan_id')->nullable()->constrained()->nullOnDelete();
            $table->text('details_before_discount')->nullable();
            $table->text('details_after_discount')->nullable();
            $table->decimal('price', 12, 2)->default(0);
            $table->decimal('tax', 12, 2)->default(0);
            $table->decimal('fees', 12, 2)->default(0);
            $table->decimal('total', 12, 2)->default(0);
            $table->unsignedBigInteger('payment_gateway_id')->nullable();
            $table->string('payment_id')->nullable();
            $table->string('stripe_checkout_session_id')->nullable();
            $table->string('stripe_invoice_id')->nullable();
            $table->string('stripe_payment_intent_id')->nullable();
            $table->string('payer_id')->nullable();
            $table->string('payer_email')->nullable();
            $table->unsignedTinyInteger('type')->default(1);
            $table->unsignedTinyInteger('status')->default(0);
            $table->timestamps();
        });

        Schema::create('affiliate_payout_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('affiliate_user_id')->constrained('users')->cascadeOnDelete();
            $table->string('payout_method', 50);
            $table->longText('payout_details_snapshot')->nullable();
            $table->decimal('total_amount', 12, 2);
            $table->string('currency', 10)->default('USD');
            $table->string('status', 20)->default('pending');
            $table->text('admin_notes')->nullable();
            $table->string('payout_reference')->nullable();
            $table->timestamp('requested_at')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
        });

        Schema::create('affiliate_commissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('affiliate_user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('referred_user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('subscription_id')->nullable()->constrained('subscriptions')->nullOnDelete();
            $table->foreignId('transaction_id')->nullable()->unique()->constrained('transactions')->nullOnDelete();
            $table->string('payment_id')->nullable();
            $table->decimal('amount_paid', 12, 2);
            $table->decimal('commission_percentage', 5, 2);
            $table->decimal('commission_amount', 12, 2);
            $table->string('currency', 10)->default('USD');
            $table->string('status', 20)->default('pending');
            $table->string('eligible_period', 50)->nullable();
            $table->string('source_type', 50)->nullable();
            $table->foreignId('affiliate_payout_request_id')->nullable()->constrained('affiliate_payout_requests')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('affiliate_payout_details', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('payout_method', 50)->nullable();
            $table->text('payout_details')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        $this->seed(SettingsTableSeeder::class);
    }
}
