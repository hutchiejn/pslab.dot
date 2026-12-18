<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('bots')) {
            Schema::table('bots', function (Blueprint $table) {
                $table->string('position_sync_state', 30)
                    ->default('ready')
                    ->after('bot_closed');
                $table->string('inherited_position_type', 20)
                    ->nullable()
                    ->after('position_sync_state');
            });

            DB::table('bots')
                ->whereNotNull('bot_opened')
                ->whereNull('bot_closed')
                ->whereNotExists(function ($query) {
                    $query->select(DB::raw(1))
                        ->from('bot_positions')
                        ->whereColumn('bot_positions.bot_id', 'bots.id')
                        ->whereNull('bot_positions.price_exit')
                        ->whereNull('bot_positions.close_source');
                })
                ->update([
                    'position_sync_state' => 'awaiting_flat',
                    'inherited_position_type' => null,
                ]);
        }

        if (Schema::hasTable('bot_webhook_events')) {
            $duplicateAlertRows = DB::table('bot_webhook_events as events')
                ->join(
                    DB::raw('(
                        SELECT bot_id, alert_id, MIN(id) as keep_id
                        FROM bot_webhook_events
                        WHERE alert_id IS NOT NULL
                        GROUP BY bot_id, alert_id
                        HAVING COUNT(*) > 1
                    ) as duplicates'),
                    function ($join) {
                        $join->on('events.bot_id', '=', 'duplicates.bot_id')
                            ->on('events.alert_id', '=', 'duplicates.alert_id');
                    }
                )
                ->whereColumn('events.id', '!=', 'duplicates.keep_id')
                ->pluck('events.id');

            if ($duplicateAlertRows->isNotEmpty()) {
                DB::table('bot_webhook_events')
                    ->whereIn('id', $duplicateAlertRows->all())
                    ->update(['alert_id' => null]);
            }

            Schema::table('bot_webhook_events', function (Blueprint $table) {
                $table->unique(['bot_id', 'alert_id'], 'bot_webhook_events_bot_id_alert_id_unique');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('bot_webhook_events')) {
            try {
                Schema::table('bot_webhook_events', function (Blueprint $table) {
                    $table->dropUnique('bot_webhook_events_bot_id_alert_id_unique');
                });
            } catch (\Throwable $e) {
                // Ignore missing index errors during rollback.
            }
        }

        if (Schema::hasTable('bots')) {
            Schema::table('bots', function (Blueprint $table) {
                $table->dropColumn(['position_sync_state', 'inherited_position_type']);
            });
        }
    }
};
