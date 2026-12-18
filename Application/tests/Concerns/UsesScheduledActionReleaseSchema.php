<?php

namespace Tests\Concerns;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

trait UsesScheduledActionReleaseSchema
{
    use UsesMinimalTradingBotSchema;

    protected function bootScheduledActionReleaseSchema(): void
    {
        // SCHEDULED_ACTION_PHASE6_1_TEST_ISOLATION_FIX
        //
        // bootMinimalTradingBotSchema() switches the test connection to isolated
        // in-memory SQLite through UsesMinimalBillingSchema. It MUST happen
        // before this helper performs any destructive schema operation.
        $this->bootMinimalTradingBotSchema();

        if (DB::connection()->getDriverName() !== 'sqlite') {
            throw new \RuntimeException(
                'Scheduled Action release tests refused to mutate a non-SQLite database connection.'
            );
        }

        // The production users table includes timezone (varchar 150). The shared
        // minimal billing fixture predates that column, so add it only inside the
        // isolated release-test schema.
        if (!Schema::hasColumn('users', 'timezone')) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('timezone', 150)->nullable();
            });
        }

        Schema::disableForeignKeyConstraints();
        Schema::dropIfExists('bot_scheduled_actions');
        Schema::dropIfExists('symbol_prices');
        Schema::enableForeignKeyConstraints();

        Schema::create('symbol_prices', function (Blueprint $table) {
            $table->id();
            $table->string('exchange');
            $table->string('symbol');
            $table->string('market_type', 20);
            $table->string('mode', 20);
            $table->decimal('current_price', 24, 8);
            $table->timestamp('current_price_updated_at');
            $table->timestamps();

            $table->unique(
                ['exchange', 'symbol', 'market_type', 'mode'],
                'symbol_prices_market_identity_unique'
            );
        });

        Schema::create('bot_scheduled_actions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bot_id')->constrained('bots')->cascadeOnDelete();
            $table->foreignId('bot_position_id')->nullable()->constrained('bot_positions')->nullOnDelete();
            $table->string('target_scope', 20)->nullable();
            $table->json('target_ids')->nullable();
            $table->json('target_position_bindings')->nullable();
            $table->string('action', 20);
            $table->string('position_type', 10)->nullable();
            $table->string('trigger_type', 50);
            $table->decimal('reference_price', 24, 8)->nullable();
            $table->decimal('percentage', 12, 4)->nullable();
            $table->decimal('target_price', 24, 8)->nullable();
            $table->string('price_condition', 10)->nullable();
            $table->timestamp('scheduled_at')->nullable();
            $table->string('user_timezone', 150)->nullable();
            $table->json('sl_tp_config')->nullable();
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
}