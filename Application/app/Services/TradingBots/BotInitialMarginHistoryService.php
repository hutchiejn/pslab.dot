<?php

namespace App\Services\TradingBots;

use App\Models\Bot;
use App\Models\BotPosition;
use App\Services\UserTimezoneService;
use Carbon\CarbonInterface;

class BotInitialMarginHistoryService
{
    public function __construct(
        private UserTimezoneService $userTimezoneService
    ) {
    }

    public function chartData(Bot $bot, int $limit = 12, ?CarbonInterface $cutoff = null): array
    {
        $history = $bot->initialMarginHistories()
            ->when($cutoff, fn ($query) => $query->where('created_at', '>=', $cutoff))
            ->latest('created_at')
            ->latest('id')
            ->limit(max(1, $limit))
            ->get()
            ->reverse()
            ->values();

        return [
            'labels' => $history
                ->map(fn ($entry) => $this->userTimezoneService->formatDateForUser($entry->created_at, authUser()) ?? '--')
                ->all(),
            'values' => $history
                ->map(fn ($entry) => round((float) $entry->amount, 8))
                ->all(),
        ];
    }

    public function currentAmount(Bot $bot): float
    {
        $target = $bot->currentExecutionTarget();
        if ($target) {
            return round((float) $target->order_size / max(1, (int) $target->leverage), 8);
        }

        $latestManualMargin = $bot->initialMarginHistories()
            ->latest('created_at')
            ->latest('id')
            ->value('amount');

        if ($latestManualMargin !== null) {
            return round((float) $latestManualMargin, 8);
        }

        return round((float) $bot->order_size / max(1, (int) $bot->leverage), 8);
    }

    public function currentPositionAmount(Bot $bot, BotPosition $position): float
    {
        return round(
            $this->currentAmount($bot)
            + (float) data_get($position->opening_data, 'manual_added_margin_total', 0)
            + (float) data_get($position->opening_data, 'scale_in_margin_total', 0),
            8
        );
    }
}
