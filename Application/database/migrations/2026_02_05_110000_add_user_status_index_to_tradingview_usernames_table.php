<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::hasTable('tradingview_usernames')) {
            Schema::table('tradingview_usernames', function (Blueprint $table) {
                // Add composite index on user_id and status for optimized active username counting
                $table->index(['user_id', 'status'], 'idx_tradingview_usernames_user_status');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('tradingview_usernames')) {
            Schema::table('tradingview_usernames', function (Blueprint $table) {
                // Drop the composite index
                $table->dropIndex('idx_tradingview_usernames_user_status');
            });
        }
    }
};
