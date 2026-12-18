<?php

namespace App\Services\TradingBots;

use App\Models\Bot;
use App\Models\BotPosition;
use App\Models\BotHistory;
use App\Models\User;
use App\Models\UserBotDashboardMetric;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class UserBotDashboardMetricService
{
    private const EQUITY_DAYS = 365;
    private const MONTHS = 12;
    private const BOT_CONTRIBUTION_LIMIT = 6;

    /**
     * Refresh the database-backed dashboard cache for every user who either
     * owns a bot now or already has a cached metrics row.
     *
     * This service is intentionally DB-only. It must never resolve exchange
     * adapters or make HTTP/API calls.
     */
    public function refreshAll(): int
    {
        $botCounts = Bot::query()
            ->select('user_id')
            ->selectRaw('COUNT(*) as total_bots')
            ->selectRaw('SUM(CASE WHEN status = 1 THEN 1 ELSE 0 END) as active_bots')
            ->groupBy('user_id')
            ->get()
            ->keyBy(fn ($row) => (int) $row->user_id);

        $performance = $this->closedPositionQuery()
            ->select('bots.user_id')
            ->selectRaw('COUNT(bot_positions.id) as total_trades')
            ->selectRaw('SUM(CASE WHEN bot_positions.pnl > 0 THEN 1 ELSE 0 END) as total_wins')
            ->selectRaw('SUM(CASE WHEN bot_positions.pnl < 0 THEN 1 ELSE 0 END) as total_losses')
            ->selectRaw('COALESCE(SUM(bot_positions.pnl), 0) as cumulative_pnl')
            ->groupBy('bots.user_id')
            ->get()
            ->keyBy(fn ($row) => (int) $row->user_id);

        $now = now();
        $historyStart = $now->copy()->startOfDay()->subDays(self::EQUITY_DAYS - 1)
            ->min($now->copy()->startOfMonth()->subMonths(self::MONTHS - 1));

        $dailyPerformance = $this->closedPositionQuery()
            ->whereRaw(
                'COALESCE(bot_positions.close_synced_at, bot_positions.updated_at) >= ?',
                [$historyStart]
            )
            ->select('bots.user_id')
            ->selectRaw('DATE(COALESCE(bot_positions.close_synced_at, bot_positions.updated_at)) as metric_date')
            ->selectRaw('COALESCE(SUM(bot_positions.pnl), 0) as pnl')
            ->groupBy('bots.user_id')
            ->groupByRaw('DATE(COALESCE(bot_positions.close_synced_at, bot_positions.updated_at))')
            ->orderBy('metric_date')
            ->get()
            ->groupBy(fn ($row) => (int) $row->user_id);

        $botPerformance = $this->closedPositionQuery()
            ->select([
                'bots.user_id',
                'bots.id as bot_id',
                'bots.name as bot_name',
            ])
            ->selectRaw('COUNT(bot_positions.id) as total_trades')
            ->selectRaw('COALESCE(SUM(bot_positions.pnl), 0) as pnl')
            ->groupBy('bots.user_id', 'bots.id', 'bots.name')
            ->get()
            ->groupBy(fn ($row) => (int) $row->user_id);

        $userIds = $botCounts->keys()
            ->merge(UserBotDashboardMetric::query()->pluck('user_id'))
            ->map(fn ($id) => (int) $id)
            ->filter(fn (int $id) => $id > 0)
            ->unique()
            ->values();

        if ($userIds->isEmpty()) {
            return 0;
        }

        $rows = [];

        foreach ($userIds as $userId) {
            $botRow = $botCounts->get($userId);
            $performanceRow = $performance->get($userId);

            $totalBots = (int) ($botRow->total_bots ?? 0);
            $activeBots = (int) ($botRow->active_bots ?? 0);
            $totalTrades = (int) ($performanceRow->total_trades ?? 0);
            $totalWins = (int) ($performanceRow->total_wins ?? 0);
            $totalLosses = (int) ($performanceRow->total_losses ?? 0);
            $cumulativePnl = (float) ($performanceRow->cumulative_pnl ?? 0);
            $chartData = $this->chartDataForUser(
                $cumulativePnl,
                $dailyPerformance->get($userId, collect()),
                $botPerformance->get($userId, collect()),
                $now
            );

            $rows[] = [
                'user_id' => $userId,
                'total_bots' => $totalBots,
                'active_bots' => $activeBots,
                'total_trades' => $totalTrades,
                'total_wins' => $totalWins,
                'total_losses' => $totalLosses,
                'cumulative_pnl' => $cumulativePnl,
                'win_rate' => $totalTrades > 0
                    ? round(($totalWins / $totalTrades) * 100, 4)
                    : null,
                'chart_data' => json_encode($chartData, JSON_THROW_ON_ERROR),
                'calculated_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        UserBotDashboardMetric::query()->upsert(
            $rows,
            ['user_id'],
            [
                'total_bots',
                'active_bots',
                'total_trades',
                'total_wins',
                'total_losses',
                'cumulative_pnl',
                'win_rate',
                'chart_data',
                'calculated_at',
                'updated_at',
            ]
        );

        return count($rows);
    }

    /**
     * Render fresh dashboard data if the background cache is stale or absent.
     * Only the authenticated user's database records are consulted. This does
     * not write metrics, dispatch queue jobs, or connect to any exchange.
     */
    public function readOnlySnapshotForUser(int $userId, ?\Carbon\CarbonInterface $cutoff = null): UserBotDashboardMetric
    {
        if ($userId <= 0) {
            throw new \InvalidArgumentException('A valid user ID is required.');
        }

        $now = now();
        $botCounts = Bot::query()
            ->where('user_id', $userId)
            ->when($cutoff, fn ($query) => $query->where('created_at', '>=', $cutoff))
            ->selectRaw('COUNT(*) as total_bots')
            ->selectRaw('SUM(CASE WHEN status = 1 THEN 1 ELSE 0 END) as active_bots')
            ->first();

        $closed = $this->closedPositionQuery()->where('bots.user_id', $userId)
            ->when($cutoff, fn ($query) => $query->where('bots.created_at', '>=', $cutoff)
                ->whereRaw(BotPosition::CLOSE_TIMESTAMP_SQL . ' >= ?', [$cutoff]));
        $performance = (clone $closed)
            ->selectRaw('COUNT(bot_positions.id) as total_trades')
            ->selectRaw('SUM(CASE WHEN bot_positions.pnl > 0 THEN 1 ELSE 0 END) as total_wins')
            ->selectRaw('SUM(CASE WHEN bot_positions.pnl < 0 THEN 1 ELSE 0 END) as total_losses')
            ->selectRaw('COALESCE(SUM(bot_positions.pnl), 0) as cumulative_pnl')
            ->first();

        $historyStart = $now->copy()->startOfDay()->subDays(self::EQUITY_DAYS - 1)
            ->min($now->copy()->startOfMonth()->subMonths(self::MONTHS - 1));
        $closeDate = $cutoff ? BotPosition::CLOSE_TIMESTAMP_SQL : 'COALESCE(bot_positions.close_synced_at, bot_positions.updated_at)';
        $daily = (clone $closed)
            ->whereRaw($closeDate . ' >= ?', [$historyStart])
            ->selectRaw('DATE(' . $closeDate . ') as metric_date')
            ->selectRaw('COALESCE(SUM(bot_positions.pnl), 0) as pnl')
            ->groupByRaw('DATE(' . $closeDate . ')')
            ->orderBy('metric_date')
            ->get();

        $botPerformance = (clone $closed)
            ->select(['bots.id as bot_id', 'bots.name as bot_name'])
            ->selectRaw('COUNT(bot_positions.id) as total_trades')
            ->selectRaw('COALESCE(SUM(bot_positions.pnl), 0) as pnl')
            ->groupBy('bots.id', 'bots.name')
            ->get();

        $trades = (int) ($performance->total_trades ?? 0);
        $wins = (int) ($performance->total_wins ?? 0);
        $totalPnl = (float) ($performance->cumulative_pnl ?? 0);

        return new UserBotDashboardMetric([
            'user_id' => $userId,
            'total_bots' => (int) ($botCounts->total_bots ?? 0),
            'active_bots' => (int) ($botCounts->active_bots ?? 0),
            'total_trades' => $trades,
            'total_wins' => $wins,
            'total_losses' => (int) ($performance->total_losses ?? 0),
            'cumulative_pnl' => $totalPnl,
            'win_rate' => $trades > 0 ? round($wins * 100 / $trades, 4) : null,
            'chart_data' => $this->chartDataForUser($totalPnl, $daily, $botPerformance, $now),
            'calculated_at' => $now,
        ]);
    }

    public function workspaceForUser(User $user): array
    {
        $cutoff = app(BotDemoVisibilityService::class)->cutoff($user);
        $bots = Bot::query()->where('user_id', $user->id)
            ->when($cutoff, fn ($query) => $query->where('created_at', '>=', $cutoff))
            ->with(['exchangeApiKey.exchange', 'executionTargets.exchangeApiKey.exchange'])
            ->orderByDesc('status')->latest('id')->limit(5)->get();
        $activity = BotHistory::query()
            ->whereHas('bot', fn ($query) => $query->where('user_id', $user->id)
                ->when($cutoff, fn ($query) => $query->where('created_at', '>=', $cutoff)))
            ->when($cutoff, fn ($query) => $query->where('created_at', '>=', $cutoff))
            ->with('bot:id,hash,name,symbol')->latest('id')->limit(12)
            ->get(['id', 'bot_id', 'name', 'description', 'pnl', 'created_at'])
            ->filter(fn ($row) => $row->bot !== null)->values()
            ->map(fn ($row) => [
                'name' => (string) $row->name,
                'bot_name' => (string) $row->bot->name,
                'bot_url' => route('user.bots.show', $row->bot),
                'source' => BotHistory::sourceFromDescription($row->description) ?? BotHistory::SOURCE_PINESCRIPTLAB,
                'pnl' => $row->pnl === null ? null : (float) $row->pnl,
                'at' => $row->created_at,
            ]);

        return [
            'bots' => $bots,
            'activity' => $activity,
            'allocation' => app(BotListService::class)->routingSummaryForUser($user),
            'pause_ids' => $bots->where('status', true)->mapWithKeys(fn ($bot) => [$bot->id => (string) Str::uuid()])->all(),
        ];
    }

    private function closedPositionQuery(): Builder
    {
        return BotPosition::query()
            ->join('bots', 'bot_positions.bot_id', '=', 'bots.id')
            ->where(function ($query) {
                $query->whereNotNull('bot_positions.price_exit')
                    ->orWhere('bot_positions.close_status', BotPosition::CLOSE_STATUS_SYNCED);
            })
            ->where(function ($query) {
                $query->whereNull('bot_positions.close_status')
                    ->orWhereNotIn('bot_positions.close_status', [
                        BotPosition::CLOSE_STATUS_PENDING_SYNC,
                        BotPosition::CLOSE_STATUS_SYNC_FAILED,
                    ]);
            });
    }

    private function chartDataForUser(
        float $totalPnl,
        Collection $dailyRows,
        Collection $botRows,
        Carbon $now
    ): array {
        $dailyMap = $dailyRows->mapWithKeys(
            fn ($row) => [(string) $row->metric_date => (float) $row->pnl]
        );

        $equityStart = $now->copy()->startOfDay()->subDays(self::EQUITY_DAYS - 1);
        $equityWindowPnl = $dailyMap
            ->filter(fn ($value, $date) => $date >= $equityStart->toDateString())
            ->sum();

        $runningPnl = $totalPnl - (float) $equityWindowPnl;
        $equityCurve = [];

        for ($day = 0; $day < self::EQUITY_DAYS; $day++) {
            $date = $equityStart->copy()->addDays($day)->toDateString();
            $runningPnl += (float) $dailyMap->get($date, 0);

            $equityCurve[] = [
                'date' => $date,
                'value' => round($runningPnl, 8),
            ];
        }

        $monthlySums = [];
        foreach ($dailyMap as $date => $value) {
            $month = substr((string) $date, 0, 7);
            $monthlySums[$month] = ($monthlySums[$month] ?? 0) + (float) $value;
        }

        $monthStart = $now->copy()->startOfMonth()->subMonths(self::MONTHS - 1);
        $monthlyPnl = [];

        for ($month = 0; $month < self::MONTHS; $month++) {
            $monthDate = $monthStart->copy()->addMonths($month);
            $key = $monthDate->format('Y-m');

            $monthlyPnl[] = [
                'month' => $key,
                'value' => round((float) ($monthlySums[$key] ?? 0), 8),
            ];
        }

        $botContributions = $botRows
            ->sortByDesc(fn ($row) => abs((float) $row->pnl))
            ->take(self::BOT_CONTRIBUTION_LIMIT)
            ->values()
            ->map(fn ($row) => [
                'name' => (string) ($row->bot_name ?: ('Bot #' . $row->bot_id)),
                'value' => round((float) $row->pnl, 8),
                'trades' => (int) $row->total_trades,
            ])
            ->all();

        return [
            'equity_curve' => $equityCurve,
            'monthly_pnl' => $monthlyPnl,
            'bot_contributions' => $botContributions,
            'equity_days' => self::EQUITY_DAYS,
            'months' => self::MONTHS,
            'summary' => app(BotListService::class)->buildDailySummaryMetrics($dailyMap->all()),
        ];
    }
}
