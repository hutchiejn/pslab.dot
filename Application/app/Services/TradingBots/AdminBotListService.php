<?php

namespace App\Services\TradingBots;

use App\Models\Bot;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

class AdminBotListService
{
    public const DEFAULT_ORDER = 'newest';
    public const DEFAULT_STATUS = 'all';
    public const DEFAULT_MODE = 'all';
    public const DEFAULT_POSITION = 'all';

    public function listBots(array $filters = [], int $perPage = 20): LengthAwarePaginator
    {
        $order = $this->normalizeOrder($filters['order'] ?? self::DEFAULT_ORDER);
        $query = $this->buildFilteredQuery($filters)
            ->with([
                'user:id,firstname,lastname,email',
                'exchangeApiKey.exchange:id,name,driver,vendor,market_type',
                'activePosition' => function ($builder) {
                    $builder->select([
                        'bot_positions.id',
                        'bot_positions.bot_id',
                        'bot_positions.price_entry',
                        'bot_positions.contracts',
                        'bot_positions.pnl',
                        'bot_positions.created_at',
                        'bot_positions.updated_at',
                    ]);
                },
            ]);

        match ($order) {
            'oldest' => $query->oldest('id'),
            'margin' => $query->orderByDesc('order_size')->latest('id'),
            'profit' => $query->orderByDesc('cumulative_pnl')->latest('id'),
            'loss' => $query->orderBy('cumulative_pnl')->latest('id'),
            'growth' => $query->orderByRaw('CASE WHEN order_size > 0 THEN cumulative_pnl / order_size ELSE 0 END DESC')->latest('id'),
            'win_rate' => $query->orderByRaw('CASE WHEN total_trades > 0 THEN (total_wins * 1.0 / total_trades) ELSE 0 END DESC')->latest('id'),
            default => $query->latest('id'),
        };

        return $query->paginate($perPage)->withQueryString();
    }

    public function summaryForFilters(array $filters = []): array
    {
        $filteredQuery = $this->buildFilteredQuery($filters);
        $totals = (clone $filteredQuery)
            ->selectRaw('COALESCE(SUM(cumulative_pnl), 0) as cumulative_pnl')
            ->selectRaw('COALESCE(SUM(total_trades), 0) as total_trades')
            ->selectRaw('COALESCE(SUM(total_wins), 0) as total_wins')
            ->selectRaw('COALESCE(SUM(total_losses), 0) as total_losses')
            ->first();

        $totalTrades = (int) ($totals->total_trades ?? 0);
        $totalWins = (int) ($totals->total_wins ?? 0);
        $totalLosses = (int) ($totals->total_losses ?? 0);

        $bots = (clone $filteredQuery)
            ->with([
                'exchangeApiKey.exchange:id,name,driver,vendor,market_type',
                'activePosition' => function ($builder) {
                    $builder->select([
                        'bot_positions.id',
                        'bot_positions.bot_id',
                        'bot_positions.pnl',
                        'bot_positions.created_at',
                    ]);
                },
            ])
            ->get();

        $unrealizedProfit = 0.0;
        $totalMargin = 0.0;
        $totalLeverage = 0.0;
        $botCount = 0;

        foreach ($bots as $bot) {
            $botCount++;
            $totalLeverage += max(1.0, (float) $bot->leverage);
            $totalMargin += $this->resolveMarginAmount($bot);
            $unrealizedProfit += (float) ($bot->activePosition?->pnl ?? 0);
        }

        return [
            'overall_pnl' => round((float) ($totals->cumulative_pnl ?? 0), 8),
            'total_trades' => $totalTrades,
            'total_wins' => $totalWins,
            'total_losses' => $totalLosses,
            'win_rate' => $totalTrades > 0 ? round(($totalWins / $totalTrades) * 100, 1) : 0.0,
            'unrealized_profit' => round($unrealizedProfit, 8),
            'total_margin' => round($totalMargin, 8),
            'average_leverage' => $botCount > 0 ? round($totalLeverage / $botCount, 2) : 0.0,
        ];
    }

    public function orderOptions(): array
    {
        return [
            'newest' => 'Newest',
            'oldest' => 'Oldest',
            'margin' => 'Margin',
            'profit' => 'Profit',
            'loss' => 'Loss',
            'growth' => 'Growth',
            'win_rate' => 'Win Rate',
        ];
    }

    public function statusOptions(): array
    {
        return [
            'all' => 'All Statuses',
            'active' => 'Active',
            'disabled' => 'Disabled',
        ];
    }

    public function modeOptions(): array
    {
        return [
            'all' => 'All Modes',
            'live' => 'Live',
            'testnet' => 'Testnet',
        ];
    }

    public function positionOptions(): array
    {
        return [
            'all' => 'All Positions',
            'open' => 'With Open Position',
            'no_open' => 'No Open Position',
        ];
    }

    public function normalizeOrder(mixed $order): string
    {
        return array_key_exists((string) $order, $this->orderOptions())
            ? (string) $order
            : self::DEFAULT_ORDER;
    }

    public function normalizeStatus(mixed $status): string
    {
        return array_key_exists((string) $status, $this->statusOptions())
            ? (string) $status
            : self::DEFAULT_STATUS;
    }

    public function normalizeMode(mixed $mode): string
    {
        return array_key_exists((string) $mode, $this->modeOptions())
            ? (string) $mode
            : self::DEFAULT_MODE;
    }

    public function normalizePosition(mixed $position): string
    {
        return array_key_exists((string) $position, $this->positionOptions())
            ? (string) $position
            : self::DEFAULT_POSITION;
    }

    public function normalizeSearch(mixed $search): ?string
    {
        if (!is_string($search)) {
            return null;
        }

        $value = trim($search);

        return $value !== '' ? $value : null;
    }

    public function normalizeSymbol(mixed $symbol): ?string
    {
        if (!is_string($symbol)) {
            return null;
        }

        $symbol = strtoupper(trim($symbol));

        return $symbol !== '' ? $symbol : null;
    }

    public function showOpenPositionMetrics(array $filters = []): bool
    {
        return $this->normalizePosition($filters['position'] ?? null) === 'open';
    }

    protected function buildFilteredQuery(array $filters = []): Builder
    {
        $status = $this->normalizeStatus($filters['status'] ?? self::DEFAULT_STATUS);
        $mode = $this->normalizeMode($filters['mode'] ?? self::DEFAULT_MODE);
        $position = $this->normalizePosition($filters['position'] ?? self::DEFAULT_POSITION);
        $symbol = $this->normalizeSymbol($filters['symbol'] ?? null);
        $search = $this->normalizeSearch($filters['search'] ?? null);
        $userId = $this->normalizeUserId($filters['user'] ?? null);

        $query = Bot::query();

        if ($userId !== null) {
            $query->where('user_id', $userId);
        }

        $this->applyFilters($query, $status, $mode, $position, $symbol, $search);

        return $query;
    }

    protected function applyFilters(
        Builder $query,
        string $status,
        string $mode,
        string $position,
        ?string $symbol,
        ?string $search
    ): void {
        if ($status === 'active') {
            $query->where('status', true);
        } elseif ($status === 'disabled') {
            $query->where('status', false);
        }

        if ($mode === 'live') {
            $query->whereHas('exchangeApiKey', function (Builder $builder) {
                $builder->where('is_live', true);
            });
        } elseif ($mode === 'testnet') {
            $query->whereHas('exchangeApiKey', function (Builder $builder) {
                $builder->where('is_live', false);
            });
        }

        if ($position === 'open') {
            $query->where(function (Builder $builder) {
                $builder->whereHas('activePosition')
                    ->orWhere(function (Builder $subQuery) {
                        $subQuery->where('position_sync_state', Bot::POSITION_SYNC_AWAITING_FLAT)
                            ->whereNotNull('bot_opened');
                    });
            });
        } elseif ($position === 'no_open') {
            $query->whereDoesntHave('activePosition')
                ->where(function (Builder $builder) {
                    $builder->where('position_sync_state', '!=', Bot::POSITION_SYNC_AWAITING_FLAT)
                        ->orWhereNull('position_sync_state')
                        ->orWhereNull('bot_opened');
                });
        }

        if ($symbol !== null) {
            $query->where('symbol', $symbol);
        }

        if ($search !== null) {
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search) . '%';

            $query->where(function (Builder $builder) use ($like) {
                $builder->where('name', 'like', $like)
                    ->orWhere('symbol', 'like', $like)
                    ->orWhereHas('user', function (Builder $userQuery) use ($like) {
                        $userQuery->where('firstname', 'like', $like)
                            ->orWhere('lastname', 'like', $like)
                            ->orWhereRaw("CONCAT(COALESCE(firstname,''), ' ', COALESCE(lastname,'')) like ?", [$like])
                            ->orWhere('email', 'like', $like);
                    });
            });
        }
    }

    protected function resolveMarginAmount(Bot $bot): float
    {
        $orderSize = (float) $bot->order_size;
        $exchange = $bot->exchangeApiKey?->exchange;

        if ($exchange && $exchange->isSpotMarket()) {
            return $orderSize;
        }

        return $orderSize / max(1.0, (float) $bot->leverage);
    }

    protected function normalizeUserId(mixed $userId): ?int
    {
        if ($userId === null || $userId === '') {
            return null;
        }

        return (int) $userId;
    }
}
