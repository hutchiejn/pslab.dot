<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bots', function (Blueprint $table) {
            $table->foreignId('parent_bot_id')->nullable()->after('id')->constrained('bots')->nullOnDelete();
            $table->boolean('is_child_bot')->default(false)->after('parent_bot_id');
            $table->foreignId('share_id')->nullable()->after('is_child_bot')->constrained('bot_shares')->nullOnDelete();
            $table->unsignedInteger('copier_count')->default(0)->after('share_id');
        });
    }

    public function down(): void
    {
        Schema::table('bots', function (Blueprint $table) {
            $table->dropForeign(['parent_bot_id']);
            $table->dropForeign(['share_id']);
            $table->dropColumn(['parent_bot_id', 'is_child_bot', 'share_id', 'copier_count']);
        });
    }
};
