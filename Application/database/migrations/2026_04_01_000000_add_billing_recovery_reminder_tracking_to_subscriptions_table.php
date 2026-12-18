<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->timestamp('billing_recovery_reminder_last_sent_at')
                ->nullable()
                ->after('billing_action_required_invoice_id');
            $table->unsignedInteger('billing_recovery_reminder_count')
                ->default(0)
                ->after('billing_recovery_reminder_last_sent_at');

            $table->index('billing_recovery_reminder_last_sent_at');
        });
    }

    public function down(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->dropIndex(['billing_recovery_reminder_last_sent_at']);

            $table->dropColumn([
                'billing_recovery_reminder_last_sent_at',
                'billing_recovery_reminder_count',
            ]);
        });
    }
};
