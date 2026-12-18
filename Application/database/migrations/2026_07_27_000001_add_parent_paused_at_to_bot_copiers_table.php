<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bot_copiers', function (Blueprint $table) {
            $table->timestamp('parent_paused_at')->nullable()->after('started_at');
            $table->index(['parent_bot_id', 'status', 'parent_paused_at'], 'bot_copiers_parent_pause_index');
        });
    }

    public function down(): void
    {
        Schema::table('bot_copiers', function (Blueprint $table) {
            $table->dropIndex('bot_copiers_parent_pause_index');
            $table->dropColumn('parent_paused_at');
        });
    }
};
