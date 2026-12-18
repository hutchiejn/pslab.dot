<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->timestamp('overdue_started_at')->nullable()->after('ended_at');
            $table->timestamp('grace_ends_at')->nullable()->after('overdue_started_at');
            $table->timestamp('expired_at')->nullable()->after('grace_ends_at');
            $table->string('expired_reason', 64)->nullable()->after('expired_at');
            $table->timestamp('expired_admin_notified_at')->nullable()->after('expired_reason');

            $table->index('overdue_started_at');
            $table->index('grace_ends_at');
            $table->index('expired_at');
        });
    }

    public function down(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->dropIndex(['overdue_started_at']);
            $table->dropIndex(['grace_ends_at']);
            $table->dropIndex(['expired_at']);

            $table->dropColumn([
                'overdue_started_at',
                'grace_ends_at',
                'expired_at',
                'expired_reason',
                'expired_admin_notified_at',
            ]);
        });
    }
};
