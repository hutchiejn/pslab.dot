<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            if (!Schema::hasColumn('subscriptions', 'bot_limits_enforce_after')) {
                $table->timestamp('bot_limits_enforce_after')->nullable();
            }

            if (!Schema::hasColumn('subscriptions', 'bot_limits_enforced_at')) {
                $table->timestamp('bot_limits_enforced_at')->nullable();
            }

            if (!Schema::hasColumn('subscriptions', 'bot_limits_blocked_due_to_open_positions_at')) {
                $table->timestamp('bot_limits_blocked_due_to_open_positions_at')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            if (Schema::hasColumn('subscriptions', 'bot_limits_blocked_due_to_open_positions_at')) {
                $table->dropColumn('bot_limits_blocked_due_to_open_positions_at');
            }

            if (Schema::hasColumn('subscriptions', 'bot_limits_enforced_at')) {
                $table->dropColumn('bot_limits_enforced_at');
            }

            if (Schema::hasColumn('subscriptions', 'bot_limits_enforce_after')) {
                $table->dropColumn('bot_limits_enforce_after');
            }
        });
    }
};
