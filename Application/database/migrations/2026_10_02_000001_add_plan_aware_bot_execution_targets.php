<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('plans')) {
            Schema::table('plans', function (Blueprint $table): void {
                if (!Schema::hasColumn('plans', 'multi_exchange_enabled')) {
                    $table->boolean('multi_exchange_enabled')->default(false);
                }
                if (!Schema::hasColumn('plans', 'max_exchanges_per_bot')) {
                    $table->unsignedSmallInteger('max_exchanges_per_bot')->default(1);
                }
            });
        }

        if (Schema::hasTable('bots') && !Schema::hasColumn('bots', 'allow_copier_multi_exchange')) {
            Schema::table('bots', fn (Blueprint $table) => $table->boolean('allow_copier_multi_exchange')->default(false));
        }

        if (!Schema::hasTable('bot_execution_targets')) {
            Schema::create('bot_execution_targets', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('bot_id')->constrained('bots')->cascadeOnDelete();
                $table->foreignId('exchange_api_key_id')->constrained('exchange_api_keys')->restrictOnDelete();
                $table->boolean('enabled')->default(true);
                $table->string('position_sync_state', 30)->default('ready');
                $table->string('inherited_position_type', 20)->nullable();
                $table->timestamp('bot_opened')->nullable();
                $table->timestamp('bot_closed')->nullable();
                $table->timestamps();
                $table->unique(['bot_id', 'exchange_api_key_id']);
            });
        }

        // Legacy bots each have one primary account. Restore their target identity
        // without modifying any already-created multi-exchange targets.
        if (Schema::hasTable('bots') && Schema::hasTable('exchange_api_keys')
            && Schema::hasColumn('bots', 'exchange_api_key_id')) {
            DB::table('bots')
                ->whereNotNull('exchange_api_key_id')
                ->select(['id', 'exchange_api_key_id', 'position_sync_state', 'inherited_position_type', 'bot_opened', 'bot_closed'])
                ->orderBy('id')
                ->chunkById(250, function ($bots): void {
                    foreach ($bots as $bot) {
                        $alreadyHasTarget = DB::table('bot_execution_targets')
                            ->where('bot_id', $bot->id)
                            ->exists();
                        if ($alreadyHasTarget) {
                            continue;
                        }
                        // Avoid creating orphan targets from deleted or invalid accounts.
                        if (!DB::table('exchange_api_keys')->where('id', $bot->exchange_api_key_id)->exists()) {
                            continue;
                        }
                        DB::table('bot_execution_targets')->insertOrIgnore([
                            'bot_id' => $bot->id,
                            'exchange_api_key_id' => $bot->exchange_api_key_id,
                            'enabled' => true,
                            'position_sync_state' => $bot->position_sync_state ?? 'ready',
                            'inherited_position_type' => $bot->inherited_position_type,
                            'bot_opened' => $bot->bot_opened,
                            'bot_closed' => $bot->bot_closed,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    }
                });
        }

        foreach (['bot_positions', 'bot_histories', 'bot_order_executions', 'bot_scale_in_executions'] as $tableName) {
            if (!Schema::hasTable($tableName)) {
                continue;
            }
            if (!Schema::hasColumn($tableName, 'bot_execution_target_id')) {
                Schema::table($tableName, function (Blueprint $table): void {
                    $table->unsignedBigInteger('bot_execution_target_id')->nullable()->index();
                });
            }

            if (!Schema::hasColumn($tableName, 'bot_id')) {
                continue;
            }

            // Only identify legacy rows when the bot has exactly one execution target.
            // Ambiguous multi-target history must remain unassigned for review.
            DB::table($tableName)
                ->whereNull('bot_execution_target_id')
                ->select(['id', 'bot_id'])
                ->orderBy('id')
                ->chunkById(250, function ($rows) use ($tableName): void {
                    foreach ($rows as $row) {
                        $targetIds = DB::table('bot_execution_targets')
                            ->where('bot_id', $row->bot_id)
                            ->limit(2)
                            ->pluck('id');
                        if ($targetIds->count() !== 1) {
                            continue;
                        }
                        DB::table($tableName)
                            ->where('id', $row->id)
                            ->whereNull('bot_execution_target_id')
                            ->update(['bot_execution_target_id' => $targetIds->first()]);
                    }
                });
        }
    }

    public function down(): void
    {
        // Intentionally non-destructive: historic positions, target membership and
        // existing customer investment settings must not be deleted by rollback.
    }
};
