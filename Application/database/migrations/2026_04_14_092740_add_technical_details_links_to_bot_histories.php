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
        Schema::table('bot_histories', function (Blueprint $table) {
            $table->foreignId('bot_webhook_event_id')->nullable()->after('bot_position_id')->constrained('bot_webhook_events')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('bot_histories', function (Blueprint $table) {
            $table->dropForeign(['bot_webhook_event_id']);
            $table->dropColumn('bot_webhook_event_id');
        });
    }
};
