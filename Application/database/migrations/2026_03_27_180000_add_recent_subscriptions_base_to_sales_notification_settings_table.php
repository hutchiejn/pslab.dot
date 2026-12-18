<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_notification_settings', function (Blueprint $table) {
            $table->unsignedInteger('recent_subscriptions_base')->default(14)->after('delay_seconds');
        });
    }

    public function down(): void
    {
        Schema::table('sales_notification_settings', function (Blueprint $table) {
            $table->dropColumn('recent_subscriptions_base');
        });
    }
};
