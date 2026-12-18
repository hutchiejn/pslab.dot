<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_notification_settings', function (Blueprint $table) {
            $table->string('sound_path')->nullable()->after('recent_subscriptions_base');
        });
    }

    public function down(): void
    {
        Schema::table('sales_notification_settings', function (Blueprint $table) {
            $table->dropColumn('sound_path');
        });
    }
};
