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
        Schema::table('bot_webhook_events', function (Blueprint $table) {
            $table->string('position_type', 20)->nullable()->after('side');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('bot_webhook_events', function (Blueprint $table) {
            $table->dropColumn('position_type');
        });
    }
};
