<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('bot_positions', 'native_protection')) {
            Schema::table('bot_positions', function (Blueprint $table) {
                $table->json('native_protection')->nullable()->after('sl_tp_config');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('bot_positions', 'native_protection')) {
            Schema::table('bot_positions', function (Blueprint $table) {
                $table->dropColumn('native_protection');
            });
        }
    }
};
