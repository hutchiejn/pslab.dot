<?php

namespace App\Services\TradingBots;

use App\Models\Bot;
use App\Models\BotPosition;
use App\Models\BotImportedTrade;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

class BotPerformanceBreakdownService
{
    /**
     * Real bot execution metrics for authenticated bot pages.
     *
     * Imported TradingView history is deliberately excluded because those
     * records exist only to present historical context on the public
     * Marketplace listing.
     */
    public function metricsData(Bot $bot, ?CarbonInterface $cutoff = null): array
    {
        return $this->buildMetricsData($bot, false, cutoff: $cutoff);
    }

    /**
     * Compute the same tabbed metrics for a single execution target. A null
     * target means only legacy/unattributed positions, never the primary account.
     * Bot-wide cumulative snapshots cannot be used here because their sequence
     * is shared by every exchange; each target is recomputed from its own fills.
     */
    public function metricsDataForTarget(Bot $bot, ?int $targetId, float $orderSize, ?CarbonInterface $cutoff = null): array
    {
        return $this->buildMetricsData($bot, false, true, $targetId, $orderSize, cutoff: $cutoff);
    }

    /**
     * The legacy/unattributed bucket also includes records whose target ID
     * no longer exists on this bot. Never assign them to the primary exchange.
     */
    public function metricsDataForUnattributed(Bot $bot, array $configuredTargetIds, ?CarbonInterface $cutoff = null): array
    {
        return $this->buildMetricsData($bot, false, true, null, (float) $bot->order_size, $configuredTargetIds, $cutoff);
    }

    /**
     * Public Marketplace metrics, including the admin-uploaded TradingView
     * history followed by the bot's real PineScriptLab positions.
     */
    public function publicMetricsData(Bot $bot): array
    {
        return $this->buildMetricsData($bot, true);
    }

    private function buildMetricsData(
        Bot $bot,
        bool $includeImportedTrades,
        bool $targetScoped = false,
        ?int $targetId = null,
        ?float $targetOrderSize = null,
        ?array $configuredTargetIds = null,
        ?CarbonInterface $cutoff = null
    ): array {
        $orderSize = $targetOrderSize ?? (float) $bot->order_size;
        $positionQuery = $bot->positions();
        if ($targetScoped) {
            if ($targetId !== null) {
                $positionQuery->where('bot_execution_target_id', $targetId);
            } elseif ($configuredTargetIds !== null && $configuredTargetIds !== []) {
                $positionQuery->where(function ($query) use ($configuredTargetIds) {
                    $query->whereNull('bot_execution_target_id')
                        ->orWhereNotIn('bot_execution_target_id', $configuredTargetIds);
                });
            } else {
                $positionQuery->whereNull('bot_execution_target_id');
            }
        }
        $closedPositions = $positionQuery
            ->when($cutoff, fn ($query) => $query->whereRaw(BotPosition::CLOSE_TIMESTAMP_SQL . ' >= ?', [$cutoff]))
            ->where(function ($query) {
                $query->whereNotNull('price_exit')
                    ->orWhere('close_status', BotPosition::CLOSE_STATUS_SYNCED);
            })
            ->get()
            ->reject(function (BotPosition $position): bool {
                return in_array((string) $position->close_status, [
                    BotPosition::CLOSE_STATUS_PENDING_SYNC,
                    BotPosition::CLOSE_STATUS_SYNC_FAILED,
                ], true);
            })
            ->sortBy(function (BotPosition $position) {
                return ($this->resolveCloseTimestamp($position)?->getTimestamp() ?? 0) . '-' . $position->id;
            })
            ->values();

        $cumulativeEntries = $targetScoped || $cutoff
            ? collect()
            : $bot->cumulativePnlEntries()
                ->oldest('created_at')
                ->oldest('id')
                ->get()
                ->values();

        $importedTrades = $includeImportedTrades
            ? $bot->importedTrades()
                ->where('source', BotImportedTrade::SOURCE_TRADINGVIEW)
                ->oldest('exit_at')
                ->oldest('id')
                ->get()
                ->values()
            : collect();

        $liveTrades = $this->buildChronologicalTradeBreakdown(
            $closedPositions,
            $cumulativeEntries,
            $orderSize
        );

        $chronologicalTrades = $this->resequenceCombinedTrades(
            array_merge(
                $this->buildImportedTradeBreakdown($importedTrades, $orderSize),
                $liveTrades
            ),
            $orderSize
        );
        $headlineSummaryMetrics = $this->buildHeadlineSummaryMetrics($chronologicalTrades);
        $dailySummaryMetrics = $this->buildDailySummaryMetrics($chronologicalTrades);
        $monthlyBreakdown = $this->buildPeriodBreakdown($chronologicalTrades, 'month');
        $monthlySummaryMetrics = $this->buildMonthlySummaryMetrics($monthlyBreakdown);
        $yearlyBreakdown = $this->buildPeriodBreakdown($chronologicalTrades, 'year');
        $bestYear = $this->findBestPeriod($yearlyBreakdown, 'year');
        $worstYear = $this->findWorstPeriod($yearlyBreakdown, 'year');
        $bestTrade = $this->findBestTrade($chronologicalTrades);
        $worstTrade = $this->findWorstTrade($chronologicalTrades);

        return [
            'order_size' => $orderSize,
            'trade_breakdown' => array_reverse($chronologicalTrades),
            'summary_cumulative_pnl' => $headlineSummaryMetrics['summary_cumulative_pnl'],
            'summary_total_trades' => $headlineSummaryMetrics['summary_total_trades'],
            'summary_total_wins' => $headlineSummaryMetrics['summary_total_wins'],
            'summary_total_losses' => $headlineSummaryMetrics['summary_total_losses'],
            'summary_win_rate' => $headlineSummaryMetrics['summary_win_rate'],
            'monthly_breakdown' => $monthlyBreakdown,
            'yearly_breakdown' => $yearlyBreakdown,
            'profit_at_new_peak_total' => $dailySummaryMetrics['profit_at_new_peak_total'],
            'all_time_high_date' => $dailySummaryMetrics['all_time_high_date'],
            'highest_profit_at_new_peak' => $dailySummaryMetrics['highest_profit_at_new_peak'],
            'highest_profit_at_new_peak_date' => $dailySummaryMetrics['highest_profit_at_new_peak_date'],
            'max_drawdown' => $dailySummaryMetrics['max_drawdown'],
            'max_drawdown_date' => $dailySummaryMetrics['max_drawdown_date'],
            'avg_raw_pnl_per_day' => $dailySummaryMetrics['avg_raw_pnl_per_day'],
            'total_days' => $dailySummaryMetrics['total_days'],
            'avg_raw_pnl_per_month' => $monthlySummaryMetrics['avg_raw_pnl_per_month'],
            'total_months' => $monthlySummaryMetrics['total_months'],
            'drawdown_series' => $dailySummaryMetrics['drawdown_series'],
            'profit_at_new_peak' => $dailySummaryMetrics['profit_at_new_peak'],
            'cumulative_pnl' => $dailySummaryMetrics['cumulative_pnl'],
            'raw_pnl' => $dailySummaryMetrics['raw_pnl'],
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

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function buildChronologicalTradeBreakdown(Collection $closedPositions, Collection $cumulativeEntries, float $fallbackOrderSize): array
    {
        $rows = [];
        $runningCumulativePnl = 0.0;
        $highWaterMark = 0.0;

        foreach ($closedPositions->values() as $index => $position) {
            $cumulativeEntry = $cumulativeEntries->get($index);
            $netPnl = (float) ($position->pnl ?? 0);
            $runningCumulativePnl += $netPnl;

            $positionValue = $this->resolvePositionValue($position);
            $netPnlPercent = $cumulativeEntry
                ? (float) ($cumulativeEntry->net_pnl_percentage ?? 0)
                : $this->resolvePercent($netPnl, $positionValue ?: $fallbackOrderSize);
            $cumulativePnlUsdt = $cumulativeEntry
                ? (float) ($cumulativeEntry->total_cumulative_pnl ?? 0)
                : $runningCumulativePnl;
            $cumulativePnlPercent = $cumulativeEntry
                ? (float) ($cumulativeEntry->total_cumulative_pnl_percentage ?? 0)
                : $this->resolvePercent($cumulativePnlUsdt, $fallbackOrderSize);
            $profitAtNewPeakUsdt = max(0.0, $cumulativePnlUsdt - $highWaterMark);

            if ($profitAtNewPeakUsdt > 0) {
                $highWaterMark = $cumulativePnlUsdt;
            }

            $cumulativeDrawdownUsdt = $cumulativePnlUsdt - $highWaterMark;

            if (abs($cumulativeDrawdownUsdt) < 1e-9) {
                $cumulativeDrawdownUsdt = 0.0;
            }

            $closeTimestamp = $this->resolveCloseTimestamp($position);
            $openTimestamp = $position->created_at instanceof CarbonInterface
                ? $position->created_at
                : Carbon::parse((string) $position->created_at);
            $direction = ucfirst((string) $position->type ?: 'Trade');

            $rows[] = [
                'position_id' => (int) $position->id,
                'execution_target_id' => $position->bot_execution_target_id === null
                    ? null : (int) $position->bot_execution_target_id,
                'trade_number' => $index + 1,
                'source' => 'bot_execution',
                'source_trade_number' => null,
                'direction' => $direction,
                'entry' => [
                    'date' => $openTimestamp?->toDateTimeString(),
                    'signal' => $direction . ' Entry',
                    'price' => (float) ($position->price_entry ?? 0),
                ],
                'exit' => [
                    'date' => $closeTimestamp?->toDateTimeString(),
                    'signal' => $this->resolveExitSignal($position),
                    'price' => is_null($position->price_exit) ? null : (float) $position->price_exit,
                ],
                'position_size_qty' => (float) ($position->contracts ?? 0),
                'position_size_value' => $positionValue,
                'net_pnl_usdt' => $netPnl,
                'net_pnl_percent' => $netPnlPercent,
                'cumulative_pnl_usdt' => $cumulativePnlUsdt,
                'cumulative_pnl_percent' => $cumulativePnlPercent,
                'display_cumulative_pnl_usdt' => $cumulativePnlUsdt,
                'display_cumulative_pnl_percent' => $cumulativePnlPercent,
                'cumulative_drawdown_usdt' => $cumulativeDrawdownUsdt,
                'cumulative_drawdown_percent' => $this->resolvePercent($cumulativeDrawdownUsdt, $fallbackOrderSize),
                'profit_at_new_peak_usdt' => $profitAtNewPeakUsdt,
                'profit_at_new_peak_percent' => $this->resolvePercent($profitAtNewPeakUsdt, $fallbackOrderSize),
            ];
        }

        return $rows;
    }

    /**
     * Convert imported TradingView rows to the same internal trade shape used
     * by real bot positions. Imported rows remain separate database records;
     * this merge exists only for public performance calculations.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function buildImportedTradeBreakdown(Collection $importedTrades, float $fallbackOrderSize): array
    {
        $rows = [];

        foreach ($importedTrades as $trade) {
            if (!$trade instanceof BotImportedTrade) {
                continue;
            }

            $positionValue = is_null($trade->position_size_value)
                ? null
                : (float) $trade->position_size_value;
            $netPnl = (float) $trade->net_pnl_usdt;
            $netPnlPercent = is_null($trade->net_pnl_percent)
                ? $this->resolvePercent($netPnl, $positionValue ?: $fallbackOrderSize)
                : (float) $trade->net_pnl_percent;

            $rows[] = [
                'trade_number' => 0,
                'source' => BotImportedTrade::SOURCE_TRADINGVIEW,
                'source_trade_number' => (string) $trade->source_trade_number,
                'direction' => ucfirst((string) $trade->direction ?: 'Trade'),
                'entry' => [
                    'date' => $trade->entry_at?->toDateTimeString(),
                    'signal' => $trade->entry_signal ?: ucfirst((string) $trade->direction) . ' Entry',
                    'price' => (float) $trade->entry_price,
                ],
                'exit' => [
                    'date' => $trade->exit_at?->toDateTimeString(),
                    'signal' => $trade->exit_signal ?: 'TradingView Exit',
                    'price' => (float) $trade->exit_price,
                ],
                'position_size_qty' => is_null($trade->position_size_qty)
                    ? 0.0
                    : (float) $trade->position_size_qty,
                'position_size_value' => $positionValue,
                'net_pnl_usdt' => $netPnl,
                'net_pnl_percent' => $netPnlPercent,
                'cumulative_pnl_usdt' => 0.0,
                'cumulative_pnl_percent' => 0.0,
                'display_cumulative_pnl_usdt' => 0.0,
                'display_cumulative_pnl_percent' => 0.0,
                'cumulative_drawdown_usdt' => 0.0,
                'cumulative_drawdown_percent' => 0.0,
                'profit_at_new_peak_usdt' => 0.0,
                'profit_at_new_peak_percent' => 0.0,
            ];
        }

        return $rows;
    }

    /**
     * Re-number and re-calculate cumulative fields across the historical
     * TradingView segment and the real PineScriptLab execution segment.
     *
     * @param  array<int, array<string, mixed>>  $trades
     * @return array<int, array<string, mixed>>
     */
    protected function resequenceCombinedTrades(array $trades, float $fallbackOrderSize): array
    {
        usort($trades, function (array $left, array $right): int {
            $leftExit = (string) ($left['exit']['date'] ?? '');
            $rightExit = (string) ($right['exit']['date'] ?? '');
            $dateComparison = strcmp($leftExit, $rightExit);

            if ($dateComparison !== 0) {
                return $dateComparison;
            }

            if (($left['source'] ?? null) !== ($right['source'] ?? null)) {
                return ($left['source'] ?? null) === BotImportedTrade::SOURCE_TRADINGVIEW ? -1 : 1;
            }

            return strnatcasecmp(
                (string) ($left['source_trade_number'] ?? $left['trade_number'] ?? ''),
                (string) ($right['source_trade_number'] ?? $right['trade_number'] ?? '')
            );
        });

        $runningCumulativePnl = 0.0;
        $highWaterMark = 0.0;

        foreach ($trades as $index => &$trade) {
            $netPnl = (float) ($trade['net_pnl_usdt'] ?? 0);
            $runningCumulativePnl += $netPnl;

            $profitAtNewPeakUsdt = max(0.0, $runningCumulativePnl - $highWaterMark);

            if ($profitAtNewPeakUsdt > 0) {
                $highWaterMark = $runningCumulativePnl;
            }

            $cumulativeDrawdownUsdt = $runningCumulativePnl - $highWaterMark;

            if (abs($cumulativeDrawdownUsdt) < 1e-9) {
                $cumulativeDrawdownUsdt = 0.0;
            }

            $positionValue = $trade['position_size_value'] ?? null;
            $baseline = is_numeric($positionValue) && (float) $positionValue > 0
                ? (float) $positionValue
                : $fallbackOrderSize;

            $trade['trade_number'] = $index + 1;
            $trade['cumulative_pnl_usdt'] = $runningCumulativePnl;
            $trade['cumulative_pnl_percent'] = $this->resolvePercent(
                $runningCumulativePnl,
                $fallbackOrderSize
            );
            $trade['display_cumulative_pnl_usdt'] = $runningCumulativePnl;
            $trade['display_cumulative_pnl_percent'] = $trade['cumulative_pnl_percent'];
            $trade['cumulative_drawdown_usdt'] = $cumulativeDrawdownUsdt;
            $trade['cumulative_drawdown_percent'] = $this->resolvePercent(
                $cumulativeDrawdownUsdt,
                $fallbackOrderSize
            );
            $trade['profit_at_new_peak_usdt'] = $profitAtNewPeakUsdt;
            $trade['profit_at_new_peak_percent'] = $this->resolvePercent(
                $profitAtNewPeakUsdt,
                $baseline
            );
        }
        unset($trade);

        return $trades;
    }
    /**
     * @param  array<int, array<string, mixed>>  $chronologicalTrades
     * @return array{
     *     summary_cumulative_pnl: float,
     *     summary_total_trades: int,
     *     summary_total_wins: int,
     *     summary_total_losses: int,
     *     summary_win_rate: ?float
     * }
     */
    protected function buildHeadlineSummaryMetrics(array $chronologicalTrades): array
    {
        $totalTrades = count($chronologicalTrades);
        $totalWins = 0;
        $totalLosses = 0;

        foreach ($chronologicalTrades as $trade) {
            $netPnl = (float) ($trade['net_pnl_usdt'] ?? 0);

            if ($netPnl > 0) {
                $totalWins++;
            } elseif ($netPnl < 0) {
                $totalLosses++;
            }
        }

        $lastTrade = $totalTrades > 0 ? $chronologicalTrades[$totalTrades - 1] : null;

        return [
            'summary_cumulative_pnl' => (float) ($lastTrade['cumulative_pnl_usdt'] ?? 0),
            'summary_total_trades' => $totalTrades,
            'summary_total_wins' => $totalWins,
            'summary_total_losses' => $totalLosses,
            'summary_win_rate' => $totalTrades > 0 ? ($totalWins / $totalTrades) * 100 : null,
        ];
    }

    /**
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
                    'trades' => 0,
                    'wins' => 0,
                    'losses' => 0,
                    'win_rate' => 0.0,
                    'profit' => 0.0,
                ];
            }

            $rows[$key]['trades']++;
            $rows[$key]['profit'] += $netPnl;

            if ($netPnl > 0) {
                $rows[$key]['wins']++;
            } elseif ($netPnl < 0) {
                $rows[$key]['losses']++;
            }
        }

        foreach ($rows as &$row) {
            $row['win_rate'] = $row['trades'] > 0
                ? round(($row['wins'] / $row['trades']) * 100, 2)
                : 0.0;
        }
        unset($row);

        return array_values($rows);
    }

    /**
     * @param  array<int, array<string, mixed>>  $monthlyBreakdown
     * @return array{avg_raw_pnl_per_month: float, total_months: int}
     */
    protected function buildMonthlySummaryMetrics(array $monthlyBreakdown): array
    {
        $totalMonths = count($monthlyBreakdown);

        if ($totalMonths === 0) {
            return [
                'avg_raw_pnl_per_month' => 0.0,
                'total_months' => 0,
            ];
        }

        $totalPnl = array_sum(array_map(
            fn (array $row): float => (float) ($row['profit'] ?? 0),
            $monthlyBreakdown
        ));

        return [
            'avg_raw_pnl_per_month' => $totalPnl / $totalMonths,
            'total_months' => $totalMonths,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $chronologicalTrades
     * @return array<string, mixed>
     */
    protected function buildDailySummaryMetrics(array $chronologicalTrades): array
    {
        if (empty($chronologicalTrades)) {
            return [
                'profit_at_new_peak_total' => 0.0,
                'all_time_high_date' => null,
                'highest_profit_at_new_peak' => 0.0,
                'highest_profit_at_new_peak_date' => null,
                'max_drawdown' => 0.0,
                'max_drawdown_date' => null,
                'avg_raw_pnl_per_day' => 0.0,
                'total_days' => 0,
                'drawdown_series' => [],
                'profit_at_new_peak' => [],
                'cumulative_pnl' => [],
                'raw_pnl' => [],
            ];
        }

        $dailySums = [];

        foreach ($chronologicalTrades as $trade) {
            $exitDate = $trade['exit']['date'] ?? null;

            if (!$exitDate) {
                continue;
            }

            $dateKey = Carbon::parse((string) $exitDate)->format('Y-m-d');
            $dailySums[$dateKey] = ($dailySums[$dateKey] ?? 0.0) + (float) ($trade['net_pnl_usdt'] ?? 0);
        }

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
                'drawdown_series' => [],
                'profit_at_new_peak' => [],
                'cumulative_pnl' => [],
                'raw_pnl' => [],
            ];
        }

        ksort($dailySums);

        $startDate = Carbon::parse((string) array_key_first($dailySums));
        $endDate = Carbon::parse((string) array_key_last($dailySums));
        $allDays = $this->listDaysInclusive($startDate, $endDate);
        $dailySumsPadded = array_replace(array_fill_keys($allDays, 0.0), $dailySums);

        $cumulative = 0.0;
        $hwm = 0.0;
        $maxDrawdown = 0.0;
        $maxDrawdownDate = null;
        $profitAtNewPeakTotal = 0.0;
        $allTimeHighDate = null;
        $highestProfitAtNewPeak = 0.0;
        $highestProfitAtNewPeakDate = null;
        $drawdownSeries = [];
        $profitAtNewPeak = [];
        $cumulativePnl = [];
        $rawPnl = [];

        foreach ($dailySumsPadded as $date => $value) {
            $cumulative += $value;
            $profit = max(0.0, $cumulative - $hwm);

            if ($profit > 0) {
                $hwm = $cumulative;
                $profitAtNewPeakTotal += $profit;
                $allTimeHighDate = $date;
                $profitAtNewPeak[] = [
                    'date' => $date,
                    'value' => $profit,
                ];

                if ($profit > $highestProfitAtNewPeak) {
                    $highestProfitAtNewPeak = $profit;
                    $highestProfitAtNewPeakDate = $date;
                }
            }

            $drawdown = $cumulative - $hwm;

            if (abs($drawdown) < 1e-9) {
                $drawdown = 0.0;
            }

            if ($drawdown < $maxDrawdown) {
                $maxDrawdown = $drawdown;
                $maxDrawdownDate = $date;
            }

            $drawdownSeries[] = ['date' => $date, 'value' => $drawdown];
            $cumulativePnl[] = ['date' => $date, 'value' => $cumulative];
            $rawPnl[] = ['date' => $date, 'value' => $value];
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
            'avg_raw_pnl_per_day' => $totalDays > 0 ? $totalProfit / $totalDays : 0.0,
            'total_days' => $totalDays,
            'drawdown_series' => $drawdownSeries,
            'profit_at_new_peak' => $profitAtNewPeak,
            'cumulative_pnl' => $cumulativePnl,
            'raw_pnl' => $rawPnl,
        ];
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
            ?? null;

        if ($value instanceof CarbonInterface) {
            return $value;
        }

        if (!$value) {
            return null;
        }

        return Carbon::parse((string) $value);
    }

    protected function resolvePositionValue(BotPosition $position): ?float
    {
        if ($position->contracts === null || $position->price_entry === null) {
            return null;
        }

        return (float) $position->contracts * (float) $position->price_entry;
    }

    protected function resolvePercent(float $value, ?float $baseline): float
    {
        if (!$baseline || abs($baseline) < 1e-9) {
            return 0.0;
        }

        return ($value / $baseline) * 100;
    }

    protected function resolveExitSignal(BotPosition $position): string
    {
        return match ((string) $position->close_source) {
            BotPosition::CLOSE_SOURCE_MANUAL_UI => 'Manual Close',
            BotPosition::CLOSE_SOURCE_EXCHANGE_AUTO_CLOSED => 'Exchange Auto-Close',
            BotPosition::CLOSE_SOURCE_EXCHANGE_LIQUIDATED => 'Exchange Liquidated',
            BotPosition::CLOSE_SOURCE_BOT_SIGNAL => 'Bot Close',
            default => 'Close',
        };
    }
}
