<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bot_scheduled_actions', function (Blueprint $table) {
            $table->json('sl_tp_config')->nullable()->after('user_timezone');
        });

        Schema::table('bot_positions', function (Blueprint $table) {
            $table->json('sl_tp_config')->nullable()->after('opening_data');
        });
    }

    public function down(): void
    {
        Schema::table('bot_positions', function (Blueprint $table) {
            $table->dropColumn('sl_tp_config');
        });

        Schema::table('bot_scheduled_actions', function (Blueprint $table) {
            $table->dropColumn('sl_tp_config');
        });
    }
};
