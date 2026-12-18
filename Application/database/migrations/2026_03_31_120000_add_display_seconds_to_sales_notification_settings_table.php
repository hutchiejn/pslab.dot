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
            $table->unsignedInteger('display_seconds')->default(3)->after('delay_seconds');
        });

        DB::table('sales_notification_settings')->update([
            'display_seconds' => 3,
        ]);
    }

    public function down(): void
    {
        Schema::table('sales_notification_settings', function (Blueprint $table) {
            $table->dropColumn('display_seconds');
        });
    }
};
