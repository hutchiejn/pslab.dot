<?php

namespace App\Services\TradingBots;

use App\Models\Bot;
use App\Services\UserTimezoneService;
use Carbon\CarbonInterface;

class BotLeverageHistoryService
{
    public function __construct(
        private UserTimezoneService $userTimezoneService
    ) {
    }

    public function chartData(Bot $bot, int $limit = 12, ?CarbonInterface $cutoff = null): array
    {
        $history = $bot->leverageHistories()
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
                ->map(fn ($entry) => round((float) $entry->leverage, 8))
                ->all(),
        ];
    }
}
