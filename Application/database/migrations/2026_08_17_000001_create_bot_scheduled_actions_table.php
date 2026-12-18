<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bot_scheduled_actions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bot_id')->constrained('bots')->cascadeOnDelete();
            $table->foreignId('bot_position_id')->nullable()->constrained('bot_positions')->nullOnDelete();
            $table->string('action', 20);
            $table->string('position_type', 10)->nullable();
            $table->string('trigger_type', 50);
            $table->decimal('reference_price', 24, 8)->nullable();
            $table->decimal('percentage', 12, 4)->nullable();
            $table->decimal('target_price', 24, 8)->nullable();
            $table->string('price_condition', 10)->nullable();
            $table->timestamp('scheduled_at')->nullable();
            $table->string('user_timezone', 150)->nullable();
            $table->string('status', 20)->default('pending');
            $table->unsignedInteger('attempt_count')->default(0);
            $table->timestamp('triggered_at')->nullable();
            $table->timestamp('queued_at')->nullable();
            $table->timestamp('last_attempt_at')->nullable();
            $table->timestamp('executed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->text('failure_message')->nullable();
            $table->json('execution_result')->nullable();
            $table->timestamps();

            $table->index(['bot_id', 'status'], 'bot_scheduled_actions_bot_status_index');
            $table->index(['status', 'trigger_type', 'scheduled_at'], 'bot_scheduled_actions_due_index');
            $table->index(['status', 'triggered_at', 'queued_at'], 'bot_scheduled_actions_queue_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bot_scheduled_actions');
    }
};
