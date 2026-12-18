<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            if (!Schema::hasColumn('subscriptions', 'pending_feature_changes')) {
                $table->json('pending_feature_changes')
                    ->nullable()
                    ->after('subscription_source');
            }

            if (!Schema::hasColumn('subscriptions', 'pending_feature_changes_apply_at')) {
                $table->timestamp('pending_feature_changes_apply_at')
                    ->nullable()
                    ->after('pending_feature_changes');
            }

            if (!Schema::hasColumn('subscriptions', 'pending_feature_changes_applied_at')) {
                $table->timestamp('pending_feature_changes_applied_at')
                    ->nullable()
                    ->after('pending_feature_changes_apply_at');
            }
        });
    }

    public function down(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            if (Schema::hasColumn('subscriptions', 'pending_feature_changes_applied_at')) {
                $table->dropColumn('pending_feature_changes_applied_at');
            }

            if (Schema::hasColumn('subscriptions', 'pending_feature_changes_apply_at')) {
                $table->dropColumn('pending_feature_changes_apply_at');
            }

            if (Schema::hasColumn('subscriptions', 'pending_feature_changes')) {
                $table->dropColumn('pending_feature_changes');
            }
        });
    }
};
