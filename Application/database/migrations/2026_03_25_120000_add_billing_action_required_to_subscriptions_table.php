<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->timestamp('billing_action_required_at')->nullable()->after('default_payment_method_id');
            $table->string('billing_action_required_invoice_id')->nullable()->after('billing_action_required_at');

            $table->index('billing_action_required_at');
        });
    }

    public function down(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->dropIndex(['billing_action_required_at']);

            $table->dropColumn([
                'billing_action_required_at',
                'billing_action_required_invoice_id',
            ]);
        });
    }
};
