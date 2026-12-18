<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bot_scale_in_executions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bot_id')->constrained('bots')->cascadeOnDelete();
            $table->foreignId('bot_position_id')->nullable()->constrained('bot_positions')->nullOnDelete();
            $table->foreignId('bot_webhook_event_id')->nullable()->constrained('bot_webhook_events')->nullOnDelete();
            $table->string('execution_key', 128)->unique();
            $table->string('client_order_id', 32)->unique();
            $table->string('source', 40);
            $table->string('position_type', 10);
            $table->string('status', 30)->default('prepared');
            $table->string('protection_status', 30)->nullable();
            $table->decimal('requested_margin', 24, 8);
            $table->decimal('requested_quantity', 24, 12)->nullable();
            $table->decimal('contracts_before', 24, 12);
            $table->decimal('entry_price_before', 24, 8);
            $table->decimal('filled_quantity', 24, 12)->nullable();
            $table->decimal('fill_price', 24, 8)->nullable();
            $table->decimal('contracts_after', 24, 12)->nullable();
            $table->decimal('entry_price_after', 24, 8)->nullable();
            $table->string('exchange_order_id', 128)->nullable();
            $table->json('request_payload')->nullable();
            $table->json('response_payload')->nullable();
            $table->text('status_message')->nullable();
            $table->unsignedSmallInteger('reconcile_attempts')->default(0);
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('filled_at')->nullable();
            $table->timestamp('copy_dispatched_at')->nullable();
            $table->timestamps();

            $table->index(['bot_id', 'status']);
            $table->index(['bot_position_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bot_scale_in_executions');
    }
};
