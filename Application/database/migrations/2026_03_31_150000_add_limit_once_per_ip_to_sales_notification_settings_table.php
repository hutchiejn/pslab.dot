<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_notification_settings', function (Blueprint $table) {
            $table->boolean('limit_once_per_ip')->default(true)->after('display_seconds');
        });

        DB::table('sales_notification_settings')->update([
            'limit_once_per_ip' => true,
        ]);
    }

    public function down(): void
    {
        Schema::table('sales_notification_settings', function (Blueprint $table) {
            $table->dropColumn('limit_once_per_ip');
        });
    }
};
