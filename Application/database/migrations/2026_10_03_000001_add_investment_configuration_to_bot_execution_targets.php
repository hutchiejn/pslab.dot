<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('bot_execution_targets')) {
            throw new RuntimeException(
                'The multi-exchange execution-target base migration is missing. Restore it before adding investment configuration.'
            );
        }

        $columns = [
            'investment_type',
            'compounding_percentage',
            'order_size',
            'leverage',
        ];
        $missing = array_values(array_filter($columns, fn (string $column): bool => !Schema::hasColumn('bot_execution_targets', $column)));
        if ($missing === []) {
            // Existing deployments may already have the correct structure.
            // Never overwrite independent investment settings on those targets.
            return;
        }

        Schema::table('bot_execution_targets', function (Blueprint $table) use ($missing): void {
            if (in_array('investment_type', $missing, true)) {
                $table->string('investment_type', 30)->default('Fixed');
            }
            if (in_array('compounding_percentage', $missing, true)) {
                $table->decimal('compounding_percentage', 5, 2)->default(0);
            }
            if (in_array('order_size', $missing, true)) {
                $table->decimal('order_size', 20, 8)->default(0);
            }
            if (in_array('leverage', $missing, true)) {
                $table->unsignedInteger('leverage')->default(1);
            }
        });

        // Only backfill columns newly introduced by this migration. Existing
        // target-specific values must never be reset from the legacy Bot snapshot.
        DB::table('bot_execution_targets')
            ->join('bots', 'bots.id', '=', 'bot_execution_targets.bot_id')
            ->select([
                'bot_execution_targets.id as target_id',
                'bots.investment_type as bot_investment_type',
                'bots.compounding_percentage as bot_compounding_percentage',
                'bots.order_size as bot_order_size',
                'bots.leverage as bot_leverage',
            ])
            ->orderBy('bot_execution_targets.id')
            ->chunkById(250, function ($rows) use ($missing): void {
                foreach ($rows as $row) {
                    $snapshot = [
                        'investment_type' => $row->bot_investment_type ?? 'Fixed',
                        'compounding_percentage' => $row->bot_compounding_percentage ?? 0,
                        'order_size' => $row->bot_order_size ?? 0,
                        'leverage' => max(1, (int) ($row->bot_leverage ?? 1)),
                    ];
                    DB::table('bot_execution_targets')
                        ->where('id', $row->target_id)
                        ->update(array_intersect_key($snapshot, array_flip($missing)));
                }
            }, 'bot_execution_targets.id', 'target_id');
    }

    public function down(): void
    {
        // Non-destructive by design: some databases already had these columns
        // before the migration file was restored. Never drop customer settings.
    }
};
