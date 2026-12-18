<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasIndex('bot_shares', 'bot_shares_target_index')) {
            Schema::table('bot_shares', function (Blueprint $table) {
                $table->index(
                    ['parent_bot_id', 'owner_user_id', 'source', 'target_email_key'],
                    'bot_shares_target_index'
                );
            });
        }

        if (Schema::hasIndex('bot_shares', 'bot_shares_target_unique')) {
            Schema::table('bot_shares', function (Blueprint $table) {
                $table->dropUnique('bot_shares_target_unique');
            });
        }
    }

    public function down(): void
    {
        // Multiple manual links cannot be collapsed safely during rollback.
    }
};