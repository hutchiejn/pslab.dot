<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Repair the two tables that Phase 6 v2's release-test helper could drop
     * from the active non-test database before switching to isolated SQLite.
     *
     * This migration is intentionally idempotent. symbol_prices is an ephemeral
     * cache and can be repopulated by prices:collect. Lost bot_scheduled_actions
     * rows cannot be reconstructed by schema migration.
     */
    public function up(): void
    {
        if (!Schema::hasTable('symbol_prices')) {
            Schema::create('symbol_prices', function (Blueprint $table) {
                $table->id();
                $table->string('exchange');
                $table->string('symbol');
                $table->string('market_type', 20)->default('futures');
                $table->string('mode', 20)->default('testnet');
                $table->decimal('current_price', 20, 8);
                $table->timestamp('current_price_updated_at');
                $table->timestamps();

                $table->unique(
                    ['exchange', 'symbol', 'market_type', 'mode'],
                    'symbol_prices_market_identity_unique'
                );
            });
        } else {
            $addMarketType = !Schema::hasColumn('symbol_prices', 'market_type');
            $addMode = !Schema::hasColumn('symbol_prices', 'mode');

            if ($addMarketType || $addMode) {
                Schema::table('symbol_prices', function (Blueprint $table) use ($addMarketType, $addMode) {
                    if ($addMarketType) {
                        $table->string('market_type', 20)->default('futures')->after('symbol');
                    }

                    if ($addMode) {
                        $table->string('mode', 20)->default('testnet')->after('market_type');
                    }
                });
            }

            // Price rows are cache data. Clear ambiguous legacy identities before
            // replacing the old two-column uniqueness rule.
            DB::table('symbol_prices')->delete();

            if (Schema::hasIndex('symbol_prices', 'symbol_prices_exchange_symbol_unique')) {
                Schema::table('symbol_prices', function (Blueprint $table) {
                    $table->dropUnique('symbol_prices_exchange_symbol_unique');
                });
            }

            if (!Schema::hasIndex('symbol_prices', 'symbol_prices_market_identity_unique')) {
                Schema::table('symbol_prices', function (Blueprint $table) {
                    $table->unique(
                        ['exchange', 'symbol', 'market_type', 'mode'],
                        'symbol_prices_market_identity_unique'
                    );
                });
            }
        }

        if (!Schema::hasTable('bot_scheduled_actions')) {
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
    }

    /**
     * Deliberately non-destructive.
     *
     * These tables are canonical application tables, not temporary objects
     * introduced by this repair. A rollback of the repair marker must never
     * delete restored trading data/cache schema.
     */
    public function down(): void
    {
        // No-op by design.
    }
};