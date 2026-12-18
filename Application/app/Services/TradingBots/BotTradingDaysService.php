<?php

namespace App\Services\TradingBots;

use App\Models\Bot;

class BotTradingDaysService
{
    public function totalDays(Bot $bot): int
    {
        if (!$bot->created_at) {
            return 0;
        }

        return max(0, (int) $bot->created_at->copy()->startOfDay()->diffInDays(now()->copy()->startOfDay(), false));
    }
}
