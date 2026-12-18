<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach ([
            'scale_in_enabled',
            'scale_in_mode',
            'scale_in_value',
            'max_scale_ins',
            'max_position_margin',
            'scale_in_min_distance_percent',
            'scale_in_cooldown_minutes',
            'order_size',
            'leverage',
            'exchange_api_key_id',
        ] as $column) {
            if (!Schema::hasColumn('bots', $column)) {
                return;
            }
        }

        if (!Schema::hasTable('exchange_api_keys') || !Schema::hasTable('exchanges')) {
            return;
        }

        $query = DB::table('bots')
            ->join('exchange_api_keys', 'exchange_api_keys.id', '=', 'bots.exchange_api_key_id')
            ->join('exchanges', 'exchanges.id', '=', 'exchange_api_keys.exchange_id')
            ->select([
                'bots.id',
                'bots.scale_in_enabled',
                'bots.scale_in_mode',
                'bots.scale_in_value',
                'bots.max_scale_ins',
                'bots.max_position_margin',
                'bots.order_size',
                'bots.leverage',
                'exchanges.name as exchange_name',
                'exchanges.driver as exchange_driver',
                'exchanges.market_type as exchange_market_type',
            ])
            ->where(function ($builder): void {
                $builder->where('bots.scale_in_enabled', false)
                    ->orWhere('bots.scale_in_value', '<=', 0)
                    ->orWhere('bots.max_scale_ins', '<=', 0)
                    ->orWhereNull('bots.max_position_margin')
                    ->orWhere('bots.max_position_margin', '<=', 0);
            });

        if (Schema::hasTable('bot_histories') && Schema::hasColumn('bot_histories', 'name')) {
            $query->whereNotExists(function ($builder): void {
                $builder->selectRaw('1')
                    ->from('bot_histories')
                    ->whereColumn('bot_histories.bot_id', 'bots.id')
                    ->where('bot_histories.name', 'scale_in_protection_degraded');
            });
        }

        $query->chunkById(200, function ($bots): void {
            foreach ($bots as $bot) {
                $wasDisabled = !(bool) $bot->scale_in_enabled;
                $marketType = strtolower(trim((string) $bot->exchange_market_type));
                $driver = strtolower(trim((string) $bot->exchange_driver));
                $exchangeName = strtolower(trim((string) $bot->exchange_name));
                $isSpot = $marketType === 'spot'
                    || str_contains($driver, 'spot')
                    || str_contains($exchangeName, 'spot');

                $mode = strtolower(trim((string) $bot->scale_in_mode));
                if ($wasDisabled || $mode === '' || ($isSpot && $mode !== 'percentage')) {
                    $mode = 'percentage';
                }

                $value = $wasDisabled || (float) $bot->scale_in_value <= 0
                    ? 10.0
                    : (float) $bot->scale_in_value;
                $maxScaleIns = $wasDisabled || (int) $bot->max_scale_ins <= 0
                    ? 3
                    : (int) $bot->max_scale_ins;

                $maxPositionMargin = (float) $bot->max_position_margin;
                if ($wasDisabled || $maxPositionMargin <= 0) {
                    $initialBasis = $isSpot
                        ? max(0.0, (float) $bot->order_size)
                        : max(0.0, (float) $bot->order_size) / max(1, (int) $bot->leverage);
                    $scaleRatio = $value / 100;
                    $growthRatio = $isSpot
                        ? pow(1 + $scaleRatio, $maxScaleIns)
                        : 1 + ($scaleRatio * $maxScaleIns);
                    $maxPositionMargin = round($initialBasis * ($growthRatio + 0.02), 8);
                }

                DB::table('bots')->where('id', $bot->id)->update([
                    'scale_in_enabled' => true,
                    'scale_in_mode' => $mode,
                    'scale_in_value' => $value,
                    'max_scale_ins' => $maxScaleIns,
                    'max_position_margin' => $maxPositionMargin,
                    'scale_in_min_distance_percent' => 0,
                    'scale_in_cooldown_minutes' => 0,
                ]);
            }
        }, 'bots.id', 'id');
    }

    public function down(): void
    {
        // Legacy user-selected state and safety history cannot be reconstructed safely.
    }
};
