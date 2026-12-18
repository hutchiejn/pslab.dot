<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('system_operation_runs')) {
            return;
        }

        $needsUserId = ! Schema::hasColumn('system_operation_runs', 'user_id');
        $needsBotId = ! Schema::hasColumn('system_operation_runs', 'bot_id');
        $needsContextLabel = ! Schema::hasColumn('system_operation_runs', 'context_label');

        Schema::table('system_operation_runs', function (Blueprint $table) use ($needsUserId, $needsBotId, $needsContextLabel) {
            if ($needsUserId) {
                $table->unsignedBigInteger('user_id')->nullable()->after('queue')->index();
            }
            if ($needsBotId) {
                $table->unsignedBigInteger('bot_id')->nullable()->after('user_id')->index();
            }
            if ($needsContextLabel) {
                $table->string('context_label', 120)->nullable()->after('bot_id');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('system_operation_runs')) {
            return;
        }

        $columns = collect(['context_label', 'bot_id', 'user_id'])
            ->filter(fn (string $column) => Schema::hasColumn('system_operation_runs', $column))
            ->values()
            ->all();

        if ($columns !== []) {
            Schema::table('system_operation_runs', function (Blueprint $table) use ($columns) {
                $table->dropColumn($columns);
            });
        }
    }
};
