<?php

namespace App\Services\TradingBots;

use App\Models\Bot;
use App\Models\BotPosition;
use App\Models\BotExecutionTarget;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class BotListService
{
    public const DEFAULT_ORDER = 'newest';
    public const DEFAULT_STATUS = 'all';
    public const DEFAULT_MARKET = 'all';
    public const DEFAULT_POSITION = 'all';
    public const DEFAULT_EXCHANGE = 'all';
    public const DEFAULT_MODE = 'all';
    public const DEFAULT_TYPE = 'all';

    public function listForUser(User $user, array $filters = [], int $perPage = 12): LengthAwarePaginator
    {
        $order = $this->normalizeOrder($filters['order'] ?? self::DEFAULT_ORDER);
        $query = $this->buildFilteredQuery($user, $filters)
            ->with([
                'exchangeApiKey.exchange',
                'parentBot:id,name,is_public,public_title',
                'activePosition',
                'executionTargets.exchangeApiKey.exchange',
                'executionTargets.activePosition',
                'webhookEvents' => fn ($query) => $query->latest()->limit(1),
            ]);
        if ($cutoff = app(BotDemoVisibilityService::class)->cutoff($user)) {
            $query->select('bots.*');
            foreach (['cumulative_pnl' => 'COALESCE(SUM(pnl), 0)', 'total_trades' => 'COUNT(*)',
                'total_wins' => 'COUNT(CASE WHEN pnl > 0 THEN 1 END)', 'total_losses' => 'COUNT(CASE WHEN pnl < 0 THEN 1 END)'] as $column => $aggregate) {
                $query->addSelect(['demo_' . $column => $this->visibleClosedPositions($cutoff)
                    ->whereColumn('bot_positions.bot_id', 'bots.id')->selectRaw($aggregate)]);
            }
            $query->addSelect(['demo_win_rate' => $this->visibleClosedPositions($cutoff)
                ->whereColumn('bot_positions.bot_id', 'bots.id')
                ->selectRaw('COALESCE(COUNT(CASE WHEN pnl > 0 THEN 1 END) * 1.0 / NULLIF(COUNT(*), 0), 0)')]);
        }

        match ($order) {
            'oldest' => $query->oldest(),
            'equity' => $query->orderByDesc('order_size')->latest('id'),
            'profit' => $query->orderByDesc($cutoff ? 'demo_cumulative_pnl' : 'cumulative_pnl')->latest('id'),
            'loss' => $query->orderBy($cutoff ? 'demo_cumulative_pnl' : 'cumulative_pnl')->latest('id'),
            'growth' => $cutoff ? $query->addSelect(['demo_growth' => $this->visibleClosedPositions($cutoff)
                ->whereColumn('bot_positions.bot_id', 'bots.id')
                ->selectRaw('COALESCE(SUM(pnl) / NULLIF(bots.order_size, 0), 0)')])->orderByDesc('demo_growth')->latest('id')
                : $query->orderByRaw('CASE WHEN order_size > 0 THEN cumulative_pnl / order_size ELSE 0 END DESC')->latest('id'),
            'win_rate' => $query->orderByRaw($cutoff ? 'demo_win_rate DESC' : 'CASE WHEN total_trades > 0 THEN (total_wins * 1.0 / total_trades) ELSE 0 END DESC')->latest('id'),
            default => $query->latest(),
        };

        return $query->paginate($perPage)->withQueryString()->through(function (Bot $bot) use ($cutoff) {
            if ($cutoff) {
                foreach (['cumulative_pnl', 'total_trades', 'total_wins', 'total_losses'] as $column) {
                    $bot->setAttribute($column, $bot->getAttribute('demo_' . $column));
                }
            }

            return $bot;
        });
    }

    public function summaryForUser(User $user, array $filters = []): array
    {
        $filteredQuery = $this->buildFilteredQuery($user, $filters);
        $cutoff = app(BotDemoVisibilityService::class)->cutoff($user);

        $totals = $cutoff
            ? $this->visibleClosedPositions($cutoff)->whereIn('bot_id', (clone $filteredQuery)->select('bots.id'))
                ->selectRaw('COALESCE(SUM(pnl), 0) as cumulative_pnl, COUNT(*) as total_trades, COUNT(CASE WHEN pnl > 0 THEN 1 END) as total_wins, COUNT(CASE WHEN pnl < 0 THEN 1 END) as total_losses')
                ->first()
            : (clone $filteredQuery)
            ->selectRaw('COALESCE(SUM(cumulative_pnl), 0) as cumulative_pnl')
            ->selectRaw('COALESCE(SUM(total_trades), 0) as total_trades')
            ->selectRaw('COALESCE(SUM(total_wins), 0) as total_wins')
            ->selectRaw('COALESCE(SUM(total_losses), 0) as total_losses')
            ->first();

        $totalTrades = (int) ($totals->total_trades ?? 0);
        $totalWins = (int) ($totals->total_wins ?? 0);
        $totalLosses = (int) ($totals->total_losses ?? 0);

        return [
            'cumulative_pnl' => round((float) ($totals->cumulative_pnl ?? 0), 8),
            'total_trades' => $totalTrades,
            'total_wins' => $totalWins,
            'total_losses' => $totalLosses,
            'win_rate' => $totalTrades > 0 ? round(($totalWins / $totalTrades) * 100, 1) : 0.0,
            'overall_metrics' => $this->overallMetricsForQuery(clone $filteredQuery, $cutoff),
        ];
    }

    public function routingSummaryForUser(User $user, array $filters = []): array
    {
        $presenter = app(BotListTargetPresentationService::class);
        $summary = ['capital' => 0.0, 'count' => 0, 'unavailable' => 0, 'multi' => 0, 'single' => 0];
        $pairs = [];

        foreach ($this->buildFilteredQuery($user, $filters)->with([
            'exchangeApiKey.exchange', 'activePosition',
            'executionTargets.exchangeApiKey.exchange', 'executionTargets.activePosition',
        ])->lazyById(100) as $bot) {
            $routing = $presenter->summarize($presenter->forBot($bot));
            foreach (['capital', 'count', 'unavailable'] as $key) {
                $summary[$key] += $routing[$key];
            }
            if ($routing['count'] > 0) {
                $summary[$routing['count'] > 1 ? 'multi' : 'single']++;
                $pairs[$bot->symbol] = ($pairs[$bot->symbol] ?? 0) + $routing['capital'];
            }
        }

        return $summary + ['pair_allocations' => collect($pairs)->map(fn ($value, $symbol) => [
            'symbol' => (string) $symbol, 'value' => round((float) $value, 8),
        ])->sortByDesc('value')->values()->all()];
    }

    public function orderOptions(): array
    {
        return [
            'newest' => 'Newest',
            'oldest' => 'Oldest',
            'equity' => 'Equity',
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
            'paused' => 'Paused',
        ];
    }

    public function marketOptions(): array
    {
        return [
            'all' => 'All',
            'spot' => 'Spot',
            'futures' => 'Futures',
        ];
    }

    public function exchangeOptionsForUser(User $user): array
    {
        // Modern bots are represented by their linked enabled targets. A true
        // legacy bot (no target records at all) retains its primary account.
        $targetExchanges = BotExecutionTarget::query()
            ->where('enabled', true)
            ->whereHas('bot', fn (Builder $query) => $query->where('user_id', $user->id))
            ->whereHas('exchangeApiKey', fn (Builder $query) => $query->where('user_id', $user->id)
                ->whereHas('exchange'))
            ->with('exchangeApiKey.exchange:id,name')
            ->get()
            ->map(fn (BotExecutionTarget $target) => $target->exchangeApiKey?->exchange)
            ->filter();

        $legacyExchanges = Bot::query()
            ->where('user_id', $user->id)
            ->whereDoesntHave('executionTargets')
            ->whereHas('exchangeApiKey.exchange')
            ->with('exchangeApiKey.exchange:id,name')
            ->get()
            ->map(fn (Bot $bot) => $bot->exchangeApiKey?->exchange)
            ->filter();

        $options = ['all' => 'All Exchanges'];
        foreach ($targetExchanges->concat($legacyExchanges)->unique('id')->sortBy('name') as $exchange) {
            $options[(string) $exchange->id] = (string) $exchange->name;
        }

        return $options;
    }

    public function positionOptions(): array
    {
        return [
            'all' => 'All Positions',
            'open' => 'With Open Position',
            'no_open' => 'No Open Position',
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

    public function typeOptions(): array
    {
        return [
            'all' => 'All Bots',
            'default' => 'Default',
            'copied' => 'Copied',
        ];
    }

    public function shouldShowTypeFilterForUser(User $user): bool
    {
        return Bot::query()
            ->where('user_id', $user->id)
            ->where('is_child_bot', true)
            ->exists();
    }

    public function normalizeTypeForUser(User $user, ?string $type): string
    {
        if (!$this->shouldShowTypeFilterForUser($user)) {
            return self::DEFAULT_TYPE;
        }

        return array_key_exists((string) $type, $this->typeOptions())
            ? (string) $type
            : self::DEFAULT_TYPE;
    }

    public function shouldShowModeFilterForUser(User $user): bool
    {
        return Bot::query()
            ->where('user_id', $user->id)
            ->where(function (Builder $query) use ($user) {
                $query->whereHas('executionTargets', fn (Builder $targets) => $targets
                    ->where('enabled', true)
                    ->whereHas('exchangeApiKey', fn (Builder $account) => $account
                        ->where('user_id', $user->id)->where('is_live', false)))
                    ->orWhere(fn (Builder $legacy) => $legacy->whereDoesntHave('executionTargets')
                        ->whereHas('exchangeApiKey', fn (Builder $account) => $account->where('is_live', false)));
            })
            ->exists();
    }

    public function normalizeOrder(?string $order): string
    {
        return array_key_exists((string) $order, $this->orderOptions())
            ? (string) $order
            : self::DEFAULT_ORDER;
    }

    public function normalizeStatus(?string $status): string
    {
        return array_key_exists((string) $status, $this->statusOptions())
            ? (string) $status
            : self::DEFAULT_STATUS;
    }

    public function normalizeMarket(?string $market): string
    {
        return array_key_exists((string) $market, $this->marketOptions())
            ? (string) $market
            : self::DEFAULT_MARKET;
    }

    public function normalizePosition(?string $position): string
    {
        return array_key_exists((string) $position, $this->positionOptions())
            ? (string) $position
            : self::DEFAULT_POSITION;
    }

    public function normalizeExchangeForUser(User $user, ?string $exchange): string
    {
        $options = $this->exchangeOptionsForUser($user);

        return array_key_exists((string) $exchange, $options)
            ? (string) $exchange
            : self::DEFAULT_EXCHANGE;
    }

    public function normalizeModeForUser(User $user, ?string $mode): string
    {
        if (!$this->shouldShowModeFilterForUser($user)) {
            return self::DEFAULT_MODE;
        }

        return array_key_exists((string) $mode, $this->modeOptions())
            ? (string) $mode
            : self::DEFAULT_MODE;
    }

    protected function buildFilteredQuery(User $user, array $filters = []): Builder
    {
        $status = $this->normalizeStatus($filters['status'] ?? self::DEFAULT_STATUS);
        $market = $this->normalizeMarket($filters['market'] ?? self::DEFAULT_MARKET);
        $position = $this->normalizePosition($filters['position'] ?? self::DEFAULT_POSITION);
        $exchange = $this->normalizeExchangeForUser($user, $filters['exchange'] ?? self::DEFAULT_EXCHANGE);
        $mode = $this->normalizeModeForUser($user, $filters['mode'] ?? self::DEFAULT_MODE);
        $type = $this->normalizeTypeForUser($user, $filters['type'] ?? self::DEFAULT_TYPE);

        $query = Bot::query()->where('user_id', $user->id)
            ->when(app(BotDemoVisibilityService::class)->cutoff($user), fn ($query, $cutoff) => $query->where('bots.created_at', '>=', $cutoff));

        $this->applyFilters($query, $status, $market, $position, $exchange, $mode, $type);

        return $query;
    }

    protected function applyFilters(Builder $query, string $status, string $market, string $position, string $exchange, string $mode, string $type): void
    {
        if ($status === 'active') {
            $query->where('status', true);
        } elseif ($status === 'paused') {
            $query->where('status', false);
        }

        // Market, exchange and environment must match the SAME execution
        // target; matching three unrelated targets would be misleading.
        $this->applyExecutionScopeFilters($query, $market, $exchange, $mode);

        if ($type === 'default') {
            $query->where('is_child_bot', false);
        } elseif ($type === 'copied') {
            $query->where('is_child_bot', true);
        }

        if ($position === 'open') {
            $query->where(function (Builder $query) {
                $query->whereHas('activePosition')
                    ->orWhereHas('executionTargets', function (Builder $targets) {
                        $targets->where('position_sync_state', Bot::POSITION_SYNC_AWAITING_FLAT)
                            ->whereNotNull('bot_opened');
                    })
                    ->orWhere(function (Builder $subQuery) {
                        $subQuery->where('position_sync_state', Bot::POSITION_SYNC_AWAITING_FLAT)
                            ->whereNotNull('bot_opened');
                    });
            });
        } elseif ($position === 'no_open') {
            $query->whereDoesntHave('activePosition')
                ->whereDoesntHave('executionTargets', function (Builder $targets) {
                    $targets->where('position_sync_state', Bot::POSITION_SYNC_AWAITING_FLAT)
                        ->whereNotNull('bot_opened');
                })
                ->where(function (Builder $query) {
                    $query->where('position_sync_state', '!=', Bot::POSITION_SYNC_AWAITING_FLAT)
                        ->orWhereNull('position_sync_state')
                        ->orWhereNull('bot_opened');
                });
        }
    }

    /**
     * Filter a logical bot through one eligible linked target (never a join).
     * Disabled targets cannot make a bot appear in exchange/market filters.
     * Legacy primary-account fallback applies ONLY without target records.
     */
    protected function applyExecutionScopeFilters(Builder $query, string $market, string $exchange, string $mode): void
    {
        if ($market === 'all' && $exchange === 'all' && $mode === 'all') {
            return;
        }

        $accountMatches = function (Builder $account) use ($market, $exchange, $mode): void {
            if ($exchange !== 'all') {
                $account->where('exchange_id', (int) $exchange);
            }
            if ($mode !== 'all') {
                $account->where('is_live', $mode === 'live');
            }
            if ($market !== 'all') {
                $account->whereHas('exchange', function (Builder $exchangeQuery) use ($market) {
                    // Include legacy rows whose market_type field was never populated.
                    $exchangeQuery->where(function (Builder $marketQuery) use ($market) {
                        $marketQuery->where('market_type', $market)
                            ->orWhere(function (Builder $legacyMarket) use ($market) {
                                $legacyMarket->whereNull('market_type')->where(function (Builder $match) use ($market) {
                                    $pattern = $market === 'spot' ? '%spot%' : '%future%';
                                    $match->whereRaw('LOWER(name) LIKE ?', [$pattern])
                                        ->orWhereRaw('LOWER(driver) LIKE ?', [$pattern]);
                                });
                            });
                    });
                });
            }
        };

        $query->where(function (Builder $scope) use ($accountMatches) {
            $scope->whereHas('executionTargets', function (Builder $targets) use ($accountMatches) {
                $targets->where('enabled', true)
                    ->whereHas('exchangeApiKey', function (Builder $account) use ($accountMatches) {
                        $account->whereColumn('exchange_api_keys.user_id', 'bots.user_id');
                        $accountMatches($account);
                    });
            })->orWhere(function (Builder $legacy) use ($accountMatches) {
                $legacy->whereDoesntHave('executionTargets')
                    ->whereHas('exchangeApiKey', $accountMatches);
            });
        });
    }

    private function visibleClosedPositions(?CarbonInterface $cutoff): Builder
    {
        return BotPosition::query()
            ->where(function (Builder $query) {
                $query->whereNotNull('price_exit')
                    ->orWhere('close_status', BotPosition::CLOSE_STATUS_SYNCED);
            })
            ->where(function (Builder $query) {
                $query->whereNotIn('close_status', [
                    BotPosition::CLOSE_STATUS_PENDING_SYNC,
                    BotPosition::CLOSE_STATUS_SYNC_FAILED,
                ])->orWhereNull('close_status');
            })->when($cutoff, fn ($query) => $query->whereRaw(BotPosition::CLOSE_TIMESTAMP_SQL . ' >= ?', [$cutoff]));
    }

    protected function overallMetricsForQuery(Builder $filteredQuery, ?CarbonInterface $cutoff = null): array
    {
        $closedPositions = $this->visibleClosedPositions($cutoff)
            ->whereIn('bot_id', $filteredQuery->select('bots.id'))
            ->orderByRaw(BotPosition::CLOSE_TIMESTAMP_SQL . ' ASC')
            ->orderBy('id')
            ->get();

        if ($closedPositions->isEmpty()) {
            return $this->emptyOverallMetrics();
        }

        $chronologicalTrades = [];
        $dailySums = [];
        $runningCumulativePnl = 0.0;

        foreach ($closedPositions as $position) {
            $netPnl = (float) ($position->pnl ?? 0);
            $runningCumulativePnl += $netPnl;

            $closeTimestamp = $this->resolveCloseTimestamp($position);
            $closeDateTime = $closeTimestamp?->toDateTimeString();
            $closeDate = $closeTimestamp?->format('Y-m-d');

            if ($closeDate) {
                $dailySums[$closeDate] = ($dailySums[$closeDate] ?? 0.0) + $netPnl;
            }

            $chronologicalTrades[] = [
                'entry' => ['date' => $position->created_at?->toDateTimeString()],
                'exit' => ['date' => $closeDateTime],
                'net_pnl_usdt' => $netPnl,
                'cumulative_pnl_usdt' => $runningCumulativePnl,
            ];
        }

        $dailySummaryMetrics = $this->buildDailySummaryMetrics($dailySums);
        $monthlyBreakdown = $this->buildPeriodBreakdown($chronologicalTrades, 'month');
        $yearlyBreakdown = $this->buildPeriodBreakdown($chronologicalTrades, 'year');
        $bestYear = $this->findBestPeriod($yearlyBreakdown, 'year');
        $worstYear = $this->findWorstPeriod($yearlyBreakdown, 'year');
        $bestTrade = $this->findBestTrade($chronologicalTrades);
        $worstTrade = $this->findWorstTrade($chronologicalTrades);

        return [
            'trade_breakdown' => $chronologicalTrades,
            'profit_at_new_peak_total' => $dailySummaryMetrics['profit_at_new_peak_total'],
            'all_time_high_date' => $dailySummaryMetrics['all_time_high_date'],
            'highest_profit_at_new_peak' => $dailySummaryMetrics['highest_profit_at_new_peak'],
            'highest_profit_at_new_peak_date' => $dailySummaryMetrics['highest_profit_at_new_peak_date'],
            'max_drawdown' => $dailySummaryMetrics['max_drawdown'],
            'max_drawdown_date' => $dailySummaryMetrics['max_drawdown_date'],
            'avg_raw_pnl_per_day' => $dailySummaryMetrics['avg_raw_pnl_per_day'],
            'total_days' => $dailySummaryMetrics['total_days'],
            'avg_raw_pnl_per_month' => count($monthlyBreakdown) > 0
                ? array_sum(array_map(fn (array $row): float => (float) ($row['profit'] ?? 0), $monthlyBreakdown)) / count($monthlyBreakdown)
                : 0.0,
            'total_months' => count($monthlyBreakdown),
            'best_year' => $bestYear['label'],
            'best_year_total' => $bestYear['total'],
            'worst_year' => $worstYear['label'],
            'worst_year_total' => $worstYear['total'],
            'best_trade' => $bestTrade['amount'],
            'best_trade_date' => $bestTrade['date'],
            'worst_trade' => $worstTrade['amount'],
            'worst_trade_date' => $worstTrade['date'],
        ];
    }

    protected function emptyOverallMetrics(): array
    {
        return [
            'trade_breakdown' => [],
            'profit_at_new_peak_total' => 0.0,
            'all_time_high_date' => null,
            'highest_profit_at_new_peak' => 0.0,
            'highest_profit_at_new_peak_date' => null,
            'max_drawdown' => 0.0,
            'max_drawdown_date' => null,
            'avg_raw_pnl_per_day' => 0.0,
            'total_days' => 0,
            'avg_raw_pnl_per_month' => 0.0,
            'total_months' => 0,
            'best_year' => null,
            'best_year_total' => null,
            'worst_year' => null,
            'worst_year_total' => null,
            'best_trade' => null,
            'best_trade_date' => null,
            'worst_trade' => null,
            'worst_trade_date' => null,
        ];
    }

    /**
     * @param  array<string, float>  $dailySums
     * @return array{
     *     profit_at_new_peak_total: float,
     *     all_time_high_date: string|null,
     *     highest_profit_at_new_peak: float,
     *     highest_profit_at_new_peak_date: string|null,
     *     max_drawdown: float,
     *     max_drawdown_date: string|null,
     *     avg_raw_pnl_per_day: float,
     *     total_days: int
     * }
     */
    public function buildDailySummaryMetrics(array $dailySums): array
    {
        if (empty($dailySums)) {
            return [
                'profit_at_new_peak_total' => 0.0,
                'all_time_high_date' => null,
                'highest_profit_at_new_peak' => 0.0,
                'highest_profit_at_new_peak_date' => null,
                'max_drawdown' => 0.0,
                'max_drawdown_date' => null,
                'avg_raw_pnl_per_day' => 0.0,
                'total_days' => 0,
            ];
        }

        ksort($dailySums);

        $startDate = Carbon::parse((string) array_key_first($dailySums));
        $endDate = Carbon::parse((string) array_key_last($dailySums));
        $allDays = $this->listDaysInclusive($startDate, $endDate);
        $dailySumsPadded = array_replace(array_fill_keys($allDays, 0.0), $dailySums);

        $cumulative = 0.0;
        $highWaterMark = 0.0;
        $maxDrawdown = 0.0;
        $maxDrawdownDate = null;
        $profitAtNewPeakTotal = 0.0;
        $allTimeHighDate = null;
        $highestProfitAtNewPeak = 0.0;
        $highestProfitAtNewPeakDate = null;

        foreach ($dailySumsPadded as $date => $value) {
            $cumulative += $value;
            $profit = max(0.0, $cumulative - $highWaterMark);

            if ($profit > 0) {
                $highWaterMark = $cumulative;
                $profitAtNewPeakTotal += $profit;
                $allTimeHighDate = $date;

                if ($profit > $highestProfitAtNewPeak) {
                    $highestProfitAtNewPeak = $profit;
                    $highestProfitAtNewPeakDate = $date;
                }
            }

            $drawdown = $cumulative - $highWaterMark;

            if (abs($drawdown) < 1e-9) {
                $drawdown = 0.0;
            }

            if ($drawdown < $maxDrawdown) {
                $maxDrawdown = $drawdown;
                $maxDrawdownDate = $date;
            }
        }

        $totalProfit = array_sum($dailySumsPadded);
        $totalDays = count($allDays);

        return [
            'profit_at_new_peak_total' => $profitAtNewPeakTotal,
            'all_time_high_date' => $allTimeHighDate,
            'highest_profit_at_new_peak' => $highestProfitAtNewPeak,
            'highest_profit_at_new_peak_date' => $highestProfitAtNewPeakDate,
            'max_drawdown' => abs($maxDrawdown),
            'max_drawdown_date' => $maxDrawdownDate,
            'avg_raw_pnl_per_day' => $totalDays > 0 ? ($totalProfit / $totalDays) : 0.0,
            'total_days' => $totalDays,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $chronologicalTrades
     * @return array<int, array<string, mixed>>
     */
    protected function buildPeriodBreakdown(array $chronologicalTrades, string $period): array
    {
        $rows = [];

        foreach ($chronologicalTrades as $trade) {
            $exitDate = $trade['exit']['date'] ?? null;

            if (!$exitDate) {
                continue;
            }

            $date = Carbon::parse((string) $exitDate);
            $key = $period === 'year' ? $date->format('Y') : $date->format('Y-m');
            $label = $period === 'year' ? $date->format('Y') : $date->format('M Y');
            $netPnl = (float) ($trade['net_pnl_usdt'] ?? 0);

            if (!isset($rows[$key])) {
                $rows[$key] = [
                    $period => $label,
                    'profit' => 0.0,
                ];
            }

            $rows[$key]['profit'] += $netPnl;
        }

        return array_values($rows);
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return array{label: string|null, total: float|null}
     */
    protected function findBestPeriod(array $rows, string $labelKey): array
    {
        if (empty($rows)) {
            return ['label' => null, 'total' => null];
        }

        $bestRow = null;

        foreach ($rows as $row) {
            if ($bestRow === null || (float) ($row['profit'] ?? 0) > (float) ($bestRow['profit'] ?? 0)) {
                $bestRow = $row;
            }
        }

        return [
            'label' => $bestRow[$labelKey] ?? null,
            'total' => isset($bestRow['profit']) ? (float) $bestRow['profit'] : null,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return array{label: string|null, total: float|null}
     */
    protected function findWorstPeriod(array $rows, string $labelKey): array
    {
        if (empty($rows)) {
            return ['label' => null, 'total' => null];
        }

        $worstRow = null;

        foreach ($rows as $row) {
            if ($worstRow === null || (float) ($row['profit'] ?? 0) < (float) ($worstRow['profit'] ?? 0)) {
                $worstRow = $row;
            }
        }

        return [
            'label' => $worstRow[$labelKey] ?? null,
            'total' => isset($worstRow['profit']) ? (float) $worstRow['profit'] : null,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $chronologicalTrades
     * @return array{amount: float|null, date: string|null}
     */
    protected function findBestTrade(array $chronologicalTrades): array
    {
        if (empty($chronologicalTrades)) {
            return ['amount' => null, 'date' => null];
        }

        $bestTrade = null;

        foreach ($chronologicalTrades as $trade) {
            if ($bestTrade === null || (float) ($trade['net_pnl_usdt'] ?? 0) > (float) ($bestTrade['net_pnl_usdt'] ?? 0)) {
                $bestTrade = $trade;
            }
        }

        return [
            'amount' => isset($bestTrade['net_pnl_usdt']) ? (float) $bestTrade['net_pnl_usdt'] : null,
            'date' => $bestTrade['exit']['date'] ?? null,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $chronologicalTrades
     * @return array{amount: float|null, date: string|null}
     */
    protected function findWorstTrade(array $chronologicalTrades): array
    {
        if (empty($chronologicalTrades)) {
            return ['amount' => null, 'date' => null];
        }

        $worstTrade = null;

        foreach ($chronologicalTrades as $trade) {
            if ($worstTrade === null || (float) ($trade['net_pnl_usdt'] ?? 0) < (float) ($worstTrade['net_pnl_usdt'] ?? 0)) {
                $worstTrade = $trade;
            }
        }

        return [
            'amount' => isset($worstTrade['net_pnl_usdt']) ? (float) $worstTrade['net_pnl_usdt'] : null,
            'date' => $worstTrade['exit']['date'] ?? null,
        ];
    }

    /**
     * @return array<int, string>
     */
    protected function listDaysInclusive(CarbonInterface $start, CarbonInterface $end): array
    {
        $days = [];
        $cursor = $start->copy()->startOfDay();
        $lastDay = $end->copy()->startOfDay();

        while ($cursor->lte($lastDay)) {
            $days[] = $cursor->format('Y-m-d');
            $cursor->addDay();
        }

        return $days;
    }

    protected function resolveCloseTimestamp(BotPosition $position): ?CarbonInterface
    {
        $value = $position->close_synced_at
            ?? $position->close_requested_at
            ?? $position->updated_at
            ?? $position->created_at
            ?? null;

        if ($value instanceof CarbonInterface) {
            return $value;
        }

        if (!$value) {
            return null;
        }

        return Carbon::parse((string) $value);
    }
}
