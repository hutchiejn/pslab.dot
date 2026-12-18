<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->string('stripe_subscription_id')->nullable()->after('plan_id');
            $table->string('stripe_subscription_item_id')->nullable()->after('stripe_subscription_id');
            $table->string('stripe_price_id')->nullable()->after('stripe_subscription_item_id');
            $table->string('stripe_status')->nullable()->after('stripe_price_id');
            $table->timestamp('current_period_start_at')->nullable()->after('expiry_at');
            $table->timestamp('current_period_end_at')->nullable()->after('current_period_start_at');
            $table->boolean('cancel_at_period_end')->default(false)->after('current_period_end_at');
            $table->timestamp('cancel_at')->nullable()->after('cancel_at_period_end');
            $table->timestamp('canceled_at')->nullable()->after('cancel_at');
            $table->timestamp('ended_at')->nullable()->after('canceled_at');
            $table->string('latest_invoice_id')->nullable()->after('ended_at');
            $table->string('default_payment_method_id')->nullable()->after('latest_invoice_id');
        });
    }

    public function down(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->dropColumn([
                'stripe_subscription_id',
                'stripe_subscription_item_id',
                'stripe_price_id',
                'stripe_status',
                'current_period_start_at',
                'current_period_end_at',
                'cancel_at_period_end',
                'cancel_at',
                'canceled_at',
                'ended_at',
                'latest_invoice_id',
                'default_payment_method_id',
            ]);
        });
    }
};
