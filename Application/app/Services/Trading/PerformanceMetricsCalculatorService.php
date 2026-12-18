<?php

namespace App\Services\Trading;

use App\Services\Trading\Contracts\MetricsCalculatorInterface;
use App\Services\Trading\DTOs\TradeDataCollection;
use App\Services\Trading\DTOs\AnalysisConfig;
use App\Services\Trading\DTOs\PerformanceMetrics;

/**
 * Service for calculating comprehensive trading performance metrics
 */
class PerformanceMetricsCalculatorService implements MetricsCalculatorInterface
{
    /**
     * Calculate all performance metrics from trade data
     * 1. Calculate P&L per trade
     * 2. Aggregate by day
     * 3. Calculate HWM on daily aggregates
     * 
     * @param TradeDataCollection $trades Collection of trade data to analyze
     * @param AnalysisConfig $config Configuration including order size and leverage
     * @return PerformanceMetrics Complete set of calculated performance metrics
     */
    public function calculate(TradeDataCollection $trades, AnalysisConfig $config): PerformanceMetrics
    {
        $orderSize = $config->orderSize;
        $originalTradeCount = count($trades);
        
        // Filter trades if needed
        if ($config->onlyClosedTrades) {
            $trades = $trades->filter(fn($t) => $t->isClosed);
        }
        
        // Extract strategy name from first trade or use default
        $strategyName = 'Trading Strategy';
        $sheetName = 'List of trades';
        
        // Calculate basic statistics (per trade)
        $totalTrades = count($trades);
        $winningTrades = $this->countWinningTrades($trades, $config);
        $losingTrades = $totalTrades - $winningTrades;
        $winRate = $totalTrades > 0 ? ($winningTrades / $totalTrades) * 100 : 0;
        
        // Calculate average trade duration and find longest/shortest holding positions
        $totalDurationDays = 0;
        $tradesWithDuration = 0;
        $longestDuration = null;
        $longestDurationRange = null;
        $shortestDuration = null;
        $shortestDurationRange = null;
        
        foreach ($trades as $trade) {
            $duration = $trade->getDurationDays();
            if ($duration !== null) {
                $totalDurationDays += $duration;
                $tradesWithDuration++;
                
                // Track longest holding position
                if ($longestDuration === null || $duration > $longestDuration) {
                    $longestDuration = $duration;
                    if ($trade->entryDate && $trade->exitDate) {
                        $longestDurationRange = $trade->entryDate->format('M d, Y') . ' → ' . $trade->exitDate->format('M d, Y');
                    }
                }
                
                // Track shortest holding position
                if ($shortestDuration === null || $duration < $shortestDuration) {
                    $shortestDuration = $duration;
                    if ($trade->entryDate && $trade->exitDate) {
                        $shortestDurationRange = $trade->entryDate->format('M d, Y') . ' → ' . $trade->exitDate->format('M d, Y');
                    }
                }
            }
        }
        $avgTradeDuration = $tradesWithDuration > 0 ? $totalDurationDays / $tradesWithDuration : null;
        
        $dailySums = [];
        $minDate = null;
        $maxDate = null;
        $bestTrade = null;
        $bestTradeDate = null;
        $worstTrade = null;
        $worstTradeDate = null;
        $dailySignals = []; // Track signals by date
        
        foreach ($trades as $trade) {
            // Aggregate metrics must always honor the active order size and
            // leverage config for this run. Source-preserved values are used
            // only for the optional trade-breakdown display rows.
            $profit = $config->calculateNetProfitLoss($trade->profitLossPercent);
            $dateKey = $trade->date->format('Y-m-d');
            
            // Aggregate by day
            if (!isset($dailySums[$dateKey])) {
                $dailySums[$dateKey] = 0.0;
            }
            $dailySums[$dateKey] += $profit;
            
            // Store signal for this date (last signal wins if multiple trades per day)
            if ($trade->signal !== null) {
                $dailySignals[$dateKey] = $trade->signal;
            }
            
            // Track backtest range:
            // start from first entry date, end at last exit date.
            // Fallback to trade date when paired entry/exit dates are unavailable.
            $rangeStartDate = $trade->entryDate ?? $trade->date;
            $rangeEndDate = $trade->exitDate ?? $trade->date;

            if ($minDate === null || $rangeStartDate < $minDate) {
                $minDate = $rangeStartDate;
            }
            if ($maxDate === null || $rangeEndDate > $maxDate) {
                $maxDate = $rangeEndDate;
            }
            
            // Track best/worst individual trades
            if ($bestTrade === null || $profit > $bestTrade) {
                $bestTrade = $profit;
                $bestTradeDate = $dateKey;
            }
            if ($worstTrade === null || $profit < $worstTrade) {
                $worstTrade = $profit;
                $worstTradeDate = $dateKey;
            }
        }
        
        if (empty($dailySums)) {
            throw new \RuntimeException('No trade data to analyze');
        }
        
        // Sort by date
        ksort($dailySums);
        
        $allDays = $this->listDaysInclusive($minDate, $maxDate);
        
        $dailySumsPadded = array_replace(array_fill_keys($allDays, 0.0), $dailySums);
        
        $hwmData = $this->calculateHWMOnDailySums($dailySumsPadded, $dailySignals);
        
        // Calculate total profit
        $totalProfit = array_sum($dailySumsPadded);
        
        // Calculate date range for daily average
        $totalDays = count($allDays);
        $avgRawPnlPerDay = $totalDays > 0 ? $totalProfit / $totalDays : 0;
        
        // Extract HWM metrics
        $maxDrawdown = abs($hwmData['max_drawdown']);
        $maxDrawdownDate = $hwmData['max_drawdown_date'];
        $profitAtNewPeakTotal = $hwmData['profit_at_new_peak_total'];
        $allTimeHighDate = $hwmData['all_time_high_date'];
        $highestProfitAtNewPeak = $hwmData['highest_profit_at_new_peak'];
        $highestProfitAtNewPeakDate = $hwmData['highest_profit_at_new_peak_date'];
        $drawdownSeries = $hwmData['drawdown_series'];
        $profitAtNewPeak = $hwmData['profit_at_new_peak'];
        $cumulativePnL = $hwmData['cumulative_pnl'];
        $rawPnL = $hwmData['raw_pnl'];
        $tradeBreakdown = $this->recalculateTradeBreakdown($trades->getTradeBreakdown(), $config);
        
        // Calculate capital needed with detailed breakdown
        $capitalMetrics = $this->calculateCapitalMetrics($maxDrawdown, $config->orderSize, $config->leverage);
        
        // Calculate breakdowns
        $monthlyBreakdown = $this->calculateMonthlyBreakdownFromTrades($trades, $dailySumsPadded, $config);
        $yearlyBreakdown = $this->calculateYearlyBreakdownFromTrades($trades, $dailySumsPadded, $config);
        
        // Calculate best/worst metrics with totals
        $bestYearData = $this->findBestYearWithTotal($yearlyBreakdown);
        $worstYearData = $this->findWorstYearWithTotal($yearlyBreakdown);
        
        // Calculate streaks with date ranges (on daily aggregates)
        $profitStreaks = $this->calculateProfitStreaksFromDaily($dailySumsPadded, $hwmData['hwm_rows']);
        
        return new PerformanceMetrics(
            // Basic info
            strategyName: $strategyName,
            sheetName: $sheetName,
            rowsProcessed: $originalTradeCount,
            orderSize: $config->orderSize,
            leverage: $config->leverage,
            positionSize: $config->getPositionSize(),
            usedNetPnlPercent: true,
            backtestFromDate: $minDate?->format('Y-m-d'),
            backtestToDate: $maxDate?->format('Y-m-d'),
            
            // Trade statistics
            totalTrades: $totalTrades,
            winningTrades: $winningTrades,
            losingTrades: $losingTrades,
            winRate: $winRate,
            avgTradeDuration: $avgTradeDuration,
            longestHoldingDuration: $longestDuration,
            longestHoldingDurationRange: $longestDurationRange,
            shortestHoldingDuration: $shortestDuration,
            shortestHoldingDurationRange: $shortestDurationRange,
            
            // Profit metrics
            totalProfit: $totalProfit,
            profitAtNewPeakTotal: $profitAtNewPeakTotal,
            allTimeHighDate: $allTimeHighDate,
            avgRawPnlPerDay: $avgRawPnlPerDay,
            totalDays: $totalDays,
            returnOnInitialCapital: $config->orderSize > 0 ? ($totalProfit / $config->orderSize) * 100 : 0.0,
            
            // Peak metrics
            highestProfitAtNewPeak: $highestProfitAtNewPeak,
            highestProfitAtNewPeakDate: $highestProfitAtNewPeakDate,
            
            // Capital metrics
            capitalNeeded: $capitalMetrics['capital_needed'],
            capitalBase: $capitalMetrics['capital_base'],
            capitalBackup: $capitalMetrics['capital_backup'],
            capitalBaseMultiplier: $capitalMetrics['capital_base_multiplier'],
            capitalBackupPercent: $capitalMetrics['capital_backup_percent'],
            
            // Streak metrics
            longestNoProfitStreak: $profitStreaks['no_profit_streak'],
            longestNoProfitStreakRange: $profitStreaks['no_profit_range'],
            longestProfitStreak: $profitStreaks['profit_streak'],
            longestProfitStreakRange: $profitStreaks['profit_range'],
            
            // Year metrics
            bestYear: $bestYearData['year'],
            bestYearTotal: $bestYearData['total'],
            worstYear: $worstYearData['year'],
            worstYearTotal: $worstYearData['total'],
            
            // Trade extremes
            bestTrade: $bestTrade ?? 0.0,
            bestTradeDate: $bestTradeDate,
            worstTrade: $worstTrade ?? 0.0,
            worstTradeDate: $worstTradeDate,
            
            // Time series data
            monthlyBreakdown: $monthlyBreakdown,
            yearlyBreakdown: $yearlyBreakdown,
            cumulativePnL: $cumulativePnL,
            rawPnL: $rawPnL,
            drawdownSeries: $drawdownSeries,
            profitAtNewPeak: $profitAtNewPeak,
            tradeBreakdown: $tradeBreakdown,
            
            // Legacy compatibility
            longestWinStreak: $profitStreaks['win_streak'] ?? 0,
            longestLoseStreak: $profitStreaks['lose_streak'] ?? 0,
            
            // Drawdown metrics (at end for backward compatibility)
            maxDrawdown: $maxDrawdown,
            maxDrawdownDate: $maxDrawdownDate
        );
    }
    
    /**
     * List all days between start and end dates (inclusive)
     */
    protected function listDaysInclusive(\DateTimeInterface $start, \DateTimeInterface $end): array
    {
        $days = [];
        // Convert to DateTimeImmutable if needed
        $current = $start instanceof \DateTimeImmutable ? $start : \DateTimeImmutable::createFromMutable($start);
        $endDate = $end instanceof \DateTimeImmutable ? $end : \DateTimeImmutable::createFromMutable($end);
        
        while ($current <= $endDate) {
            $days[] = $current->format('Y-m-d');
            $current = $current->modify('+1 day');
        }
        return $days;
    }

    protected function calculateHWMOnDailySums(array $dailySumsPadded, array $dailySignals = []): array
    {
        $cumulative = 0.0;
        $hwm = 0.0;
        $maxDrawdown = 0.0;
        $maxDrawdownDate = null;
        $profitAtNewPeakTotal = 0.0;
        $highestProfitAtNewPeak = 0.0;
        $highestProfitAtNewPeakDate = null;
        $allTimeHighDate = null; // Track when the all-time high was reached
        
        $hwmRows = [];
        $drawdownSeries = [];
        $profitAtNewPeak = [];
        $cumulativePnL = [];
        $rawPnL = [];
        
        foreach ($dailySumsPadded as $date => $val) {
            $cumulative += $val;
            
            $profit = max(0.0, $cumulative - $hwm);
            
            if ($profit > 0) {
                $hwm = $cumulative;
                $profitAtNewPeakTotal += $profit;
                $allTimeHighDate = $date; // Update the all-time high date
                
                $profitAtNewPeak[] = [
                    'date' => $date,
                    'value' => $profit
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
            
            // Track max drawdown
            if ($drawdown < $maxDrawdown) {
                $maxDrawdown = $drawdown;
                $maxDrawdownDate = $date;
            }
            
            $hwmRows[$date] = [
                'profit' => $profit,
                'drawdown' => $drawdown,
                'cumulative' => $cumulative
            ];
            
            $signal = $dailySignals[$date] ?? null;
            
            $drawdownSeries[] = ['date' => $date, 'value' => $drawdown];
            $cumulativePnL[] = ['date' => $date, 'value' => $cumulative, 'signal' => $signal];
            $rawPnL[] = ['date' => $date, 'value' => $val];
        }
        
        return [
            'hwm_rows' => $hwmRows,
            'max_drawdown' => $maxDrawdown, // negative value
            'max_drawdown_date' => $maxDrawdownDate,
            'profit_at_new_peak_total' => $profitAtNewPeakTotal,
            'all_time_high_date' => $allTimeHighDate, // Date when all-time high was reached
            'highest_profit_at_new_peak' => $highestProfitAtNewPeak,
            'highest_profit_at_new_peak_date' => $highestProfitAtNewPeakDate,
            'drawdown_series' => $drawdownSeries,
            'profit_at_new_peak' => $profitAtNewPeak,
            'cumulative_pnl' => $cumulativePnL,
            'raw_pnl' => $rawPnL,
        ];
    }

    /**
     * Calculate monthly breakdown from trades
     */
    protected function calculateMonthlyBreakdownFromTrades(TradeDataCollection $trades, array $dailySums, AnalysisConfig $config): array
    {
        $monthData = [];
        
        // Count actual trades per month and track wins/losses
        foreach ($trades as $trade) {
            $monthKey = $trade->date->format('Y-m');
            if (!isset($monthData[$monthKey])) {
                $monthData[$monthKey] = ['trades' => 0, 'wins' => 0, 'losses' => 0, 'profit' => 0.0];
            }
            $monthData[$monthKey]['trades']++;
            
            // Track wins and losses based on individual trade profit/loss
            $tradeNetPercent = $config->adjustProfitLossPercent($trade->profitLossPercent);

            if ($tradeNetPercent > 0) {
                $monthData[$monthKey]['wins']++;
            } elseif ($tradeNetPercent < 0) {
                $monthData[$monthKey]['losses']++;
            }
        }
        
        // Sum profits from daily sums
        foreach ($dailySums as $date => $value) {
            $monthKey = substr($date, 0, 7); // Y-m format
            if (!isset($monthData[$monthKey])) {
                $monthData[$monthKey] = ['trades' => 0, 'wins' => 0, 'losses' => 0, 'profit' => 0.0];
            }
            $monthData[$monthKey]['profit'] += $value;
        }
        
        // Sort by month key chronologically before building result
        ksort($monthData);
        
        $result = [];
        foreach ($monthData as $key => $data) {
            $winRate = $data['trades'] > 0 ? ($data['wins'] / $data['trades']) * 100 : 0;
            $result[] = [
                'month' => date('M Y', strtotime($key . '-01')),
                'trades' => $data['trades'],
                'wins' => $data['wins'],
                'losses' => $data['losses'],
                'win_rate' => $winRate,
                'profit' => $data['profit']
            ];
        }
        return $result;
    }
    
    /**
     * Calculate yearly breakdown from trades
     */
    protected function calculateYearlyBreakdownFromTrades(TradeDataCollection $trades, array $dailySums, AnalysisConfig $config): array
    {
        $yearData = [];
        
        // Count actual trades per year and track wins/losses
        foreach ($trades as $trade) {
            $year = (int)$trade->date->format('Y');
            if (!isset($yearData[$year])) {
                $yearData[$year] = ['trades' => 0, 'wins' => 0, 'losses' => 0, 'profit' => 0.0];
            }
            $yearData[$year]['trades']++;
            
            // Track wins and losses based on individual trade profit/loss
            $tradeNetPercent = $config->adjustProfitLossPercent($trade->profitLossPercent);

            if ($tradeNetPercent > 0) {
                $yearData[$year]['wins']++;
            } elseif ($tradeNetPercent < 0) {
                $yearData[$year]['losses']++;
            }
        }
        
        // Sum profits from daily sums
        foreach ($dailySums as $date => $value) {
            $year = (int)substr($date, 0, 4);
            if (!isset($yearData[$year])) {
                $yearData[$year] = ['trades' => 0, 'wins' => 0, 'losses' => 0, 'profit' => 0.0];
            }
            $yearData[$year]['profit'] += $value;
        }
        
        // Sort by year chronologically before building result
        ksort($yearData);
        
        $result = [];
        foreach ($yearData as $year => $data) {
            $winRate = $data['trades'] > 0 ? ($data['wins'] / $data['trades']) * 100 : 0;
            $result[] = [
                'year' => $year,
                'trades' => $data['trades'],
                'wins' => $data['wins'],
                'losses' => $data['losses'],
                'win_rate' => $winRate,
                'profit' => $data['profit']
            ];
        }
        return $result;
    }
    
    /**
     * Calculate profit streaks from daily sums
     */
    protected function calculateProfitStreaksFromDaily(array $dailySums, array $hwmRows): array
    {
        $allDays = array_keys($dailySums);
        
        $noProfitStreaks = [];
        $profitStreaks = [];
        $inNo = false;
        $noStart = null;
        $noLen = 0;
        $inYes = false;
        $yesStart = null;
        $yesLen = 0;
        
        foreach ($allDays as $i => $day) {
            $profit = $hwmRows[$day]['profit'];
            
            // No-profit streak (profit at new peak <= 0)
            if ($profit <= 1e-9) {
                if (!$inNo) {
                    $inNo = true;
                    $noStart = $day;
                    $noLen = 0;
                }
                $noLen++;
            } else {
                if ($inNo) {
                    $noProfitStreaks[] = [
                        'start' => $noStart,
                        'end' => $allDays[$i - 1],
                        'length' => $noLen
                    ];
                    $inNo = false;
                }
            }
            
            // Profit streak (profit at new peak > 0)
            if ($profit > 1e-9) {
                if (!$inYes) {
                    $inYes = true;
                    $yesStart = $day;
                    $yesLen = 0;
                }
                $yesLen++;
            } else {
                if ($inYes) {
                    $profitStreaks[] = [
                        'start' => $yesStart,
                        'end' => $allDays[$i - 1],
                        'length' => $yesLen
                    ];
                    $inYes = false;
                }
            }
        }
        
        // Close any open streaks
        if ($inNo) {
            $noProfitStreaks[] = [
                'start' => $noStart,
                'end' => end($allDays),
                'length' => $noLen
            ];
        }
        if ($inYes) {
            $profitStreaks[] = [
                'start' => $yesStart,
                'end' => end($allDays),
                'length' => $yesLen
            ];
        }
        
        // Find longest streaks
        $longestNo = 0;
        $longestNoRange = null;
        foreach ($noProfitStreaks as $s) {
            if ($s['length'] > $longestNo) {
                $longestNo = $s['length'];
                $startDate = \DateTime::createFromFormat('Y-m-d', $s['start']);
                $endDate = \DateTime::createFromFormat('Y-m-d', $s['end']);
                $longestNoRange = $startDate->format('M d, Y') . ' → ' . $endDate->format('M d, Y');
            }
        }
        
        $longestYes = 0;
        $longestYesRange = null;
        foreach ($profitStreaks as $s) {
            if ($s['length'] > $longestYes) {
                $longestYes = $s['length'];
                $startDate = \DateTime::createFromFormat('Y-m-d', $s['start']);
                $endDate = \DateTime::createFromFormat('Y-m-d', $s['end']);
                $longestYesRange = $startDate->format('M d, Y') . ' → ' . $endDate->format('M d, Y');
            }
        }
        
        return [
            'no_profit_streak' => $longestNo,
            'no_profit_range' => $longestNoRange,
            'profit_streak' => $longestYes,
            'profit_range' => $longestYesRange,
            'win_streak' => 0,
            'lose_streak' => 0,
        ];
    }
    
    /**
     * Calculate capital metrics with detailed breakdown
     */
    protected function calculateCapitalMetrics(float $maxDrawdown, float $orderSize, float $leverage): array
    {
        $capitalBaseMultiplier = min(5.0, 1.5 + (0.15 * $leverage));
        $capitalBase = $orderSize * $capitalBaseMultiplier;
        $capitalBackup = abs($maxDrawdown);
        $capitalNeeded = $capitalBase + $capitalBackup;
        $capitalBackupPercent = $capitalBase > 0 ? ($capitalBackup / $capitalBase * 100.0) : 0.0;
        
        return [
            'capital_needed' => $capitalNeeded,
            'capital_base' => $capitalBase,
            'capital_backup' => $capitalBackup,
            'capital_base_multiplier' => $capitalBaseMultiplier,
            'capital_backup_percent' => $capitalBackupPercent,
        ];
    }
    
    /**
     * Find best year with total
     */
    protected function findBestYearWithTotal(array $yearlyBreakdown): array
    {
        if (empty($yearlyBreakdown)) {
            return ['year' => null, 'total' => null];
        }
        
        $best = null;
        $maxProfit = PHP_FLOAT_MIN;
        
        foreach ($yearlyBreakdown as $year) {
            if ($year['profit'] > $maxProfit) {
                $maxProfit = $year['profit'];
                $best = $year['year'];
            }
        }
        
        return ['year' => $best, 'total' => $maxProfit !== PHP_FLOAT_MIN ? $maxProfit : null];
    }
    
    /**
     * Find worst year with total
     */
    protected function findWorstYearWithTotal(array $yearlyBreakdown): array
    {
        if (empty($yearlyBreakdown)) {
            return ['year' => null, 'total' => null];
        }
        
        $worst = null;
        $minProfit = PHP_FLOAT_MAX;
        
        foreach ($yearlyBreakdown as $year) {
            if ($year['profit'] < $minProfit) {
                $minProfit = $year['profit'];
                $worst = $year['year'];
            }
        }
        
        return ['year' => $worst, 'total' => $minProfit !== PHP_FLOAT_MAX ? $minProfit : null];
    }
    
    /**
     * Count the number of winning trades
     */
    protected function countWinningTrades(TradeDataCollection $trades, AnalysisConfig $config): int
    {
        $count = 0;
        foreach ($trades as $trade) {
            if ($config->adjustProfitLossPercent($trade->profitLossPercent) > 0) {
                $count++;
            }
        }
        return $count;
    }

    /**
     * Recalculate trade breakdown values with current order size/leverage config.
     * This keeps trade-level table values in sync with recalculated metrics.
     */
    public function recalculateTradeBreakdown(array $tradeBreakdown, AnalysisConfig $config): array
    {
        if (empty($tradeBreakdown)) {
            return [];
        }

        $preserveSourceValues = $config->preserveSourceTradeBreakdown;
        $positionValue = $config->getPositionSize();
        $chronological = $tradeBreakdown;

        usort($chronological, function ($a, $b) {
            $aDate = (string)($a['exit']['date'] ?? $a['entry']['date'] ?? '');
            $bDate = (string)($b['exit']['date'] ?? $b['entry']['date'] ?? '');

            if ($aDate === $bDate) {
                $aTrade = is_numeric($a['trade_number'] ?? null) ? (float)$a['trade_number'] : 0.0;
                $bTrade = is_numeric($b['trade_number'] ?? null) ? (float)$b['trade_number'] : 0.0;
                return $aTrade <=> $bTrade;
            }

            return strcmp($aDate, $bDate);
        });

        $runningCumulativeUsdt = 0.0;
        $recalculatedMap = [];

        foreach ($chronological as $trade) {
            $entryPrice = $trade['entry']['price'] ?? null;
            $exitPrice = $trade['exit']['price'] ?? null;
            $priceForQty = null;

            if (is_numeric($entryPrice) && (float)$entryPrice > 0) {
                $priceForQty = (float)$entryPrice;
            } elseif (is_numeric($exitPrice) && (float)$exitPrice > 0) {
                $priceForQty = (float)$exitPrice;
            }

            $existingPositionValue = $trade['position_size_value'] ?? null;
            $existingPositionQty = $trade['position_size_qty'] ?? null;
            $existingNetPnlPercent = $trade['net_pnl_percent'] ?? null;
            $existingNetPnlUsdt = $trade['net_pnl_usdt'] ?? null;
            $existingCumulativeUsdt = $trade['cumulative_pnl_usdt'] ?? null;
            $existingCumulativePercent = $trade['cumulative_pnl_percent'] ?? null;

            $derivedNetPnlPercent = $this->resolveTradeNetPnlPercent($trade);
            $derivedNetPnlUsdt = $derivedNetPnlPercent !== null
                ? $config->calculateNetProfitLoss($derivedNetPnlPercent)
                : null;

            $positionSizeValue = $preserveSourceValues && is_numeric($existingPositionValue)
                ? (float) $existingPositionValue
                : $positionValue;
            $positionSizeQty = $preserveSourceValues && is_numeric($existingPositionQty)
                ? (float) $existingPositionQty
                : ($priceForQty !== null ? $config->calculatePositionQuantity($priceForQty) : null);
            $netPnlPercent = $preserveSourceValues && is_numeric($existingNetPnlPercent)
                ? (float) $existingNetPnlPercent
                : $derivedNetPnlPercent;
            $netPnlUsdt = $preserveSourceValues && is_numeric($existingNetPnlUsdt)
                ? (float) $existingNetPnlUsdt
                : $derivedNetPnlUsdt;

            if ($preserveSourceValues && is_numeric($existingCumulativeUsdt)) {
                $runningCumulativeUsdt = (float) $existingCumulativeUsdt;
                $cumulativePnlUsdt = (float) $existingCumulativeUsdt;
            } else {
                if ($netPnlUsdt !== null) {
                    $runningCumulativeUsdt += $netPnlUsdt;
                }
                $cumulativePnlUsdt = $runningCumulativeUsdt;
            }

            $cumulativePnlPercent = $preserveSourceValues && is_numeric($existingCumulativePercent)
                ? (float) $existingCumulativePercent
                : ($config->orderSize > 0 ? ($cumulativePnlUsdt / $config->orderSize) * 100.0 : null);

            $trade['position_size_value'] = $positionSizeValue;
            $trade['position_size_qty'] = $positionSizeQty;
            $trade['net_pnl_percent'] = $netPnlPercent;
            $trade['net_pnl_usdt'] = $netPnlUsdt;
            $trade['cumulative_pnl_usdt'] = $cumulativePnlUsdt;
            $trade['cumulative_pnl_percent'] = $cumulativePnlPercent;

            $recalculatedMap[$this->tradeBreakdownKey($trade)] = $trade;
        }

        $result = [];
        foreach ($tradeBreakdown as $trade) {
            $key = $this->tradeBreakdownKey($trade);
            $result[] = $recalculatedMap[$key] ?? $trade;
        }

        return $result;
    }

    /**
     * Resolve net P&L % for a trade row.
     * Prefer deriving percentage from original USDT/position values because
     * the exported percent column is often rounded and can drift when a user
     * recalculates back to the original order size / leverage.
     */
    protected function resolveTradeNetPnlPercent(array $trade): ?float
    {
        $existingUsdt = $trade['net_pnl_usdt'] ?? null;
        $existingPositionValue = $trade['position_size_value'] ?? null;

        if (is_numeric($existingUsdt) && is_numeric($existingPositionValue) && (float)$existingPositionValue != 0.0) {
            return ((float)$existingUsdt / (float)$existingPositionValue) * 100.0;
        }

        $existingPercent = $trade['net_pnl_percent'] ?? null;
        if (is_numeric($existingPercent)) {
            return (float)$existingPercent;
        }

        return null;
    }

    /**
     * Build a stable trade key for mapping recalculated rows back to display order.
     */
    protected function tradeBreakdownKey(array $trade): string
    {
        return implode('|', [
            (string)($trade['trade_number'] ?? ''),
            (string)($trade['entry']['date'] ?? ''),
            (string)($trade['exit']['date'] ?? ''),
        ]);
    }
}
