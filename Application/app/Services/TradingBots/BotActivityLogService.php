<?php

namespace App\Services\TradingBots;

use App\Models\Bot;
use App\Models\BotHistory;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class BotActivityLogService
{
    public function recentForBot(Bot $bot, string $logFilter = 'all', int $limit = 5, ?CarbonInterface $cutoff = null): Collection
    {
        return $this->queryForBot($bot, $logFilter, $cutoff)
            ->limit($limit)
            ->get();
    }

    public function paginateForBot(Bot $bot, string $logFilter = 'all', int $perPage = 20, string $pageName = 'page', ?CarbonInterface $cutoff = null): LengthAwarePaginator
    {
        return $this->queryForBot($bot, $logFilter, $cutoff)
            ->paginate($perPage, ['*'], $pageName)
            ->withQueryString();
    }

    protected function queryForBot(Bot $bot, string $logFilter, ?CarbonInterface $cutoff = null): Builder
    {
        $query = BotHistory::query()
            ->with([
                'bot:id,leverage,sl_tp_active,stop_loss_type,stop_loss_value,take_profit_type,take_profit_value',
                'webhookEvent',
                'position.scaleInExecutions',
                'executionTarget.exchangeApiKey.exchange',
            ])
            ->where('bot_id', $bot->id)
            ->when($cutoff, fn ($query) => $query->where('created_at', '>=', $cutoff));

        $this->applyTypeFilter($query, $logFilter);

        return $query
            ->orderByDesc('created_at')
            ->orderByDesc('id');
    }

    protected function applyTypeFilter(Builder $query, string $logFilter): void
    {
        if ($logFilter === 'trade') {
            $query->where('type', 'trade');

            return;
        }

        if ($logFilter === 'alert') {
            $query->where('type', 'alert');

            return;
        }

        if ($logFilter === 'status') {
            $query->where('type', 'status');

            return;
        }

        $query->whereIn('type', ['trade', 'alert', 'status']);
    }
}
