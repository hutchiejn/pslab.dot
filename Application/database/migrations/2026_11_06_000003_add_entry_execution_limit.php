<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bots', function (Blueprint $table) {
            $table->unsignedInteger('entry_execution_limit')->nullable();
            $table->timestamp('entry_execution_tracking_started_at')->nullable();
        });
        Schema::table('bot_order_executions', function (Blueprint $table) {
            $table->string('entry_batch_key', 69)->nullable();
            $table->index(['bot_id', 'entry_batch_key'], 'bot_order_entry_batches_idx');
        });
    }

    public function down(): void
    {
        Schema::table('bot_order_executions', function (Blueprint $table) {
            $table->dropIndex('bot_order_entry_batches_idx');
            $table->dropColumn('entry_batch_key');
        });
        Schema::table('bots', fn (Blueprint $table) => $table->dropColumn([
            'entry_execution_limit', 'entry_execution_tracking_started_at',
        ]));
    }
};
