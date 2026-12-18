<?php

namespace App\Services\TradingBots;

use App\Models\Bot;
use App\Models\BotPosition;
use App\Models\BotPositionPnl;
use Illuminate\Support\Collection;

class BotDetailSnapshotService
{
    public function forBot(Bot $bot, int $historyLimit = 12, array $positionsPnl = [], ?\Carbon\CarbonInterface $cutoff = null): array
    {
        $bot->loadMissing('exchangeApiKey.exchange', 'activePosition');

        /** @var BotPosition|null $activePosition */
        $activePosition = $bot->getRelation('activePosition');
        $activePosition = $activePosition ?: $this->unfinalizedManualClosePosition($bot);

        if (!$activePosition) {
            return [
                'has_active_position' => false,
                'active_position' => null,
                'pnl_history' => [],
            ];
        }

        $history = BotPositionPnl::query()
            ->where('bot_position_id', $activePosition->id)
            ->when($cutoff, fn ($query) => $query->where('created_at', '>=', $cutoff))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(max(1, $historyLimit))
            ->get()
            ->values();

        $latestHistory = $history->first();
        $current = $positionsPnl[$activePosition->id] ?? [];
        $pnl = $current['pnl'] ?? null;
        $margin = $current['margin'] ?? null;
        $isSpot = $current['is_spot'] ?? false;
        $calculatedAt = $current['calculated_at'] ?? null;
        $lastTrackedAt = $latestHistory?->created_at;

        return [
            'has_active_position' => true,
            'active_position' => [
                'id' => (int) $activePosition->id,
                'type' => (string) $activePosition->type,
                'side' => (string) $activePosition->side,
                'entry_price' => $activePosition->price_entry === null ? null : (float) $activePosition->price_entry,
                'contracts' => $activePosition->contracts === null ? null : (float) $activePosition->contracts,
                'current_price' => $current['current_price'] ?? null,
                'unrealized_pnl' => $pnl,
                'pnl_status' => $current['status'] ?? 'unavailable',
                'pnl_message' => $current['message'] ?? 'Exchange P&L unavailable',
                'unrealized_roi_percentage' => $pnl !== null && $margin > 0 ? round($pnl / $margin * 100, 4) : null,
                'position_initial_margin' => $isSpot ? null : $margin,
                'position_cost_basis' => $isSpot ? $margin : null,
                'pnl_change' => $pnl !== null && $latestHistory ? round($pnl - (float) $latestHistory->amount, 8) : null,
                'calculated_at' => $calculatedAt,
                'opened_at' => optional($activePosition->created_at)->toIso8601String(),
                'updated_at' => optional($activePosition->updated_at)->toIso8601String(),
                'last_tracked_at' => optional($lastTrackedAt)->toIso8601String(),
            ],
            'pnl_history' => $this->buildDisplayHistory($history, $pnl, $calculatedAt, $historyLimit),
        ];
    }

    protected function transformHistory(Collection $history): array
    {
        return $history
            ->map(function (BotPositionPnl $point) {
                return [
                    'id' => (int) $point->id,
                    'amount' => (float) $point->amount,
                    'recorded_at' => optional($point->created_at)->toIso8601String(),
                ];
            })
            ->values()
            ->all();
    }

    protected function buildDisplayHistory(Collection $history, ?float $pnl, ?string $recordedAt, int $limit): array
    {
        $points = $this->transformHistory($history);
        if ($pnl !== null && $recordedAt !== null) {
            array_unshift($points, ['id' => null, 'amount' => $pnl, 'recorded_at' => $recordedAt]);
        }

        return array_slice($points, 0, max(1, $limit));
    }

    protected function unfinalizedManualClosePosition(Bot $bot): ?BotPosition
    {
        if (!$bot->exists) {
            return null;
        }

        return $bot->positions()
            ->whereNull('price_exit')
            ->where('close_source', BotPosition::CLOSE_SOURCE_MANUAL_UI)
            ->whereNull('close_status')
            ->latest()
            ->first();
    }
}
