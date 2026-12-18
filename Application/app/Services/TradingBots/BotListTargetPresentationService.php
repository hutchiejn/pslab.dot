<?php

namespace App\Services\TradingBots;

use App\Models\Bot;
use App\Models\BotExecutionTarget;

/** Read-only listing projection. Never submits exchange actions or updates bot state. */
class BotListTargetPresentationService
{
    public function summarize(array $targets): array
    {
        $configured = collect($targets)->where('enabled', true)->whereNotNull('is_live')->whereNotNull('market_type');

        return [
            'capital' => (float) $configured->sum('initial_margin'),
            'count' => $configured->count(),
            'unavailable' => $configured->whereNull('initial_margin')->count(),
        ];
    }

    public function forBot(Bot $bot): array
    {
        $targets = $bot->relationLoaded('executionTargets')
            ? $bot->executionTargets
            : $bot->executionTargets()->with('exchangeApiKey.exchange', 'activePosition')->get();

        if ($targets->isNotEmpty()) {
            return $targets->sortBy('id')->map(function (BotExecutionTarget $target) use ($bot): array {
                $account = $target->exchangeApiKey;
                // Account ownership is required even for a read-only projection.
                $account = $account && (int) $account->user_id === (int) $bot->user_id ? $account : null;
                $exchange = $account?->exchange;
                $leverage = is_numeric($target->leverage) && (int) $target->leverage > 0
                    ? (int) $target->leverage : null;
                $size = is_numeric($target->order_size) ? (float) $target->order_size : null;
                $spot = $exchange?->isSpotMarket();

                return [
                    'id' => (int) $target->id,
                    'name' => $exchange?->displayLabel() ?? 'Unavailable account',
                    'market_type' => $exchange ? ($spot ? 'spot' : 'futures') : null,
                    'logo_url' => $exchange?->logo_url,
                    'account_label' => $account?->name,
                    'is_live' => $account?->is_live,
                    'enabled' => (bool) $target->enabled,
                    'investment_type' => $target->investment_type,
                    'compounding_percentage' => $target->compounding_percentage,
                    'initial_margin' => $size !== null && $leverage !== null ? $size / ($spot ? 1 : $leverage) : null,
                    'leverage' => $leverage,
                    'has_open_position' => $target->relationLoaded('activePosition')
                        ? $target->activePosition !== null : $target->activePosition()->exists(),
                    'awaiting_flat' => $target->position_sync_state === Bot::POSITION_SYNC_AWAITING_FLAT
                        && $target->bot_opened !== null,
                ];
            })->values()->all();
        }

        $account = $bot->exchangeApiKey;
        $account = $account && (int) $account->user_id === (int) $bot->user_id ? $account : null;
        $exchange = $account?->exchange;
        $leverage = max(1, (int) $bot->leverage);
        return [[
            'id' => null,
            'name' => $exchange?->displayLabel() ?? 'Unknown exchange',
            'market_type' => $exchange ? ($exchange->isSpotMarket() ? 'spot' : 'futures') : null,
            'logo_url' => $exchange?->logo_url,
            'account_label' => $account?->name,
            'is_live' => $account?->is_live,
            'enabled' => true,
            'investment_type' => $bot->investment_type,
            'compounding_percentage' => $bot->compounding_percentage,
            'initial_margin' => is_numeric($bot->order_size)
                ? (float) $bot->order_size / (($exchange?->isSpotMarket() ?? false) ? 1 : $leverage) : null,
            'leverage' => $leverage,
            'has_open_position' => $bot->activePosition !== null,
            'awaiting_flat' => $bot->position_sync_state === Bot::POSITION_SYNC_AWAITING_FLAT
                && $bot->bot_opened !== null,
        ]];
    }
}
