<?php

namespace App\Services\TradingBots;

use App\Models\Bot;
use App\Models\BotHistory;
use App\Services\UserTimezoneService;
use Carbon\CarbonInterface;

class BotClosedPnlHistoryService
{
    private const FINISHED_TRADE_NAMES = [
        'close_success',
        'manual_close_success',
    ];

    public function __construct(
        private UserTimezoneService $userTimezoneService
    ) {
    }

    public function historyData(Bot $bot, int $limit = 12, ?CarbonInterface $cutoff = null): array
    {
        $history = $bot->histories()
            ->where('type', 'trade')
            ->whereIn('name', self::FINISHED_TRADE_NAMES)
            ->when($cutoff, fn ($query) => $query->where('created_at', '>=', $cutoff))
            ->latest('created_at')
            ->latest('id')
            ->limit(max(1, $limit))
            ->get()
            ->reverse()
            ->values();

        $latestFirstEntries = $history
            ->reverse()
            ->values();

        $cumulativeEntries = $cutoff ? collect() : $bot->cumulativePnlEntries()
            ->latest('created_at')
            ->latest('id')
            ->limit(max(1, $limit))
            ->get()
            ->reverse()
            ->values();

        $runningPnl = 0.0;
        $cumulativeValues = $history
            ->map(function (BotHistory $entry, int $index) use (&$runningPnl, $cumulativeEntries) {
                $runningPnl += (float) $entry->pnl;
                $entryCumulative = $cumulativeEntries->get($index);

                if ($entryCumulative) {
                    return round((float) $entryCumulative->total_cumulative_pnl, 8);
                }

                return round($runningPnl, 8);
            })
            ->all();

        return [
            'labels' => $history
                ->map(fn (BotHistory $entry) => $this->userTimezoneService->formatDateForUser($entry->created_at, authUser()) ?? '--')
                ->all(),
            'values' => $history
                ->map(fn (BotHistory $entry) => round((float) $entry->pnl, 8))
                ->all(),
            'cumulative_values' => $cumulativeValues,
            'entries' => $latestFirstEntries
                ->map(fn (BotHistory $entry) => [
                    'id' => (int) $entry->id,
                    'name' => (string) $entry->name,
                    'label' => $this->labelForHistory($entry),
                    'pnl' => round((float) $entry->pnl, 8),
                    'recorded_at' => optional($entry->created_at)?->toIso8601String(),
                ])
                ->all(),
        ];
    }

    private function labelForHistory(BotHistory $entry): string
    {
        return match ((string) $entry->name) {
            'manual_close_success' => 'Manual Close',
            default => 'Bot Close',
        };
    }
}
