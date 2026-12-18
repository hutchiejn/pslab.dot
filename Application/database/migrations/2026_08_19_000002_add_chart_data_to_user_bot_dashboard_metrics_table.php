<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user_bot_dashboard_metrics', function (Blueprint $table) {
            $table->json('chart_data')->nullable()->after('win_rate');
        });
    }

    public function down(): void
    {
        Schema::table('user_bot_dashboard_metrics', function (Blueprint $table) {
            $table->dropColumn('chart_data');
        });
    }
};
