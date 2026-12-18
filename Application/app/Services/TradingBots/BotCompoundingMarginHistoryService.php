<?php

namespace App\Services\TradingBots;

use App\Models\Bot;
use App\Models\BotCumulativePnl;
use App\Services\UserTimezoneService;
use Carbon\CarbonInterface;

class BotCompoundingMarginHistoryService
{
    public function __construct(
        private UserTimezoneService $userTimezoneService,
        private BotInitialMarginHistoryService $initialMarginHistoryService
    ) {
    }

    public function chartData(Bot $bot, int $limit = 12, ?CarbonInterface $cutoff = null): array
    {
        if (strtolower((string) $bot->investment_type) !== 'compounding') {
            return [
                'labels' => [],
                'values' => [],
            ];
        }

        $rate = max(0.0, min(1.0, (float) $bot->compounding_percentage / 100));

        if ($rate <= 0.0) {
            return [
                'labels' => [],
                'values' => [],
            ];
        }

        $manualInitialMargin = $this->initialMarginHistoryService->currentAmount($bot);
        $baselineEntry = $bot->initialMarginHistories()
            ->latest('created_at')
            ->latest('id')
            ->first();
        $baselineCreatedAt = $baselineEntry?->created_at ?? $bot->created_at;

        $entries = $bot->cumulativePnlEntries()
            ->when($baselineCreatedAt, fn ($query) => $query->where('created_at', '>=', $baselineCreatedAt))
            ->when($cutoff, fn ($query) => $query->where('created_at', '>=', $cutoff))
            ->latest('created_at')
            ->latest('id')
            ->limit(max(1, $limit - 1))
            ->get()
            ->reverse()
            ->values();

        $labels = $cutoff && (!$baselineCreatedAt || $baselineCreatedAt->lt($cutoff)) ? [] : [
            $this->userTimezoneService->formatDateForUser($baselineCreatedAt, authUser()) ?? '--',
        ];
        $values = $labels === [] ? [] : [
            round($manualInitialMargin, 8),
        ];

        foreach ($entries as $entry) {
            /** @var BotCumulativePnl $entry */
            $labels[] = $this->userTimezoneService->formatDateForUser($entry->created_at, authUser()) ?? '--';
            $values[] = round($manualInitialMargin + ((float) $entry->total_cumulative_pnl * $rate), 8);
        }

        return [
            'labels' => $labels,
            'values' => $values,
        ];
    }
}
