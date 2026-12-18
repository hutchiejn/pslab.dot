<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('bot_scheduled_actions', function (Blueprint $table) {
            $table->string('target_scope', 20)->nullable()->after('bot_position_id');
            $table->json('target_ids')->nullable()->after('target_scope');
            $table->json('target_position_bindings')->nullable()->after('target_ids');
        });
    }

    public function down(): void
    {
        Schema::table('bot_scheduled_actions', function (Blueprint $table) {
            $table->dropColumn(['target_scope', 'target_ids', 'target_position_bindings']);
        });
    }
};
