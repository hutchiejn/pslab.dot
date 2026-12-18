<?php

namespace App\Services\Trading\DTOs;

class PerformanceMetrics
{
    public function __construct(
        // Basic info
        public readonly string $strategyName,
        public readonly string $sheetName,
        public readonly int $rowsProcessed,
        public readonly float $orderSize,
        public readonly float $leverage,
        public readonly float $positionSize,
        public readonly bool $usedNetPnlPercent,
        public readonly ?string $backtestFromDate,
        public readonly ?string $backtestToDate,
        
        // Trade statistics
        public readonly int $totalTrades,
        public readonly int $winningTrades,
        public readonly int $losingTrades,
        public readonly float $winRate,
        public readonly ?float $avgTradeDuration,
        public readonly ?int $longestHoldingDuration,
        public readonly ?string $longestHoldingDurationRange,
        public readonly ?int $shortestHoldingDuration,
        public readonly ?string $shortestHoldingDurationRange,
        
        // Profit metrics
        public readonly float $totalProfit,
        public readonly float $profitAtNewPeakTotal,
        public readonly ?string $allTimeHighDate,
        public readonly float $avgRawPnlPerDay,
        public readonly int $totalDays,
        public readonly float $returnOnInitialCapital,
        
        // Peak metrics
        public readonly float $highestProfitAtNewPeak,
        public readonly ?string $highestProfitAtNewPeakDate,
        
        // Capital metrics
        public readonly float $capitalNeeded,
        public readonly float $capitalBase,
        public readonly float $capitalBackup,
        public readonly float $capitalBaseMultiplier,
        public readonly float $capitalBackupPercent,
        
        // Streak metrics
        public readonly int $longestNoProfitStreak,
        public readonly ?string $longestNoProfitStreakRange,
        public readonly int $longestProfitStreak,
        public readonly ?string $longestProfitStreakRange = null,
        
        // Year metrics
        public readonly ?int $bestYear = null,
        public readonly ?float $bestYearTotal = null,
        public readonly ?int $worstYear = null,
        public readonly ?float $worstYearTotal = null,
        
        // Trade extremes
        public readonly ?float $bestTrade = null,
        public readonly ?string $bestTradeDate = null,
        public readonly ?float $worstTrade = null,
        public readonly ?string $worstTradeDate = null,
        
        // Time series data
        public readonly array $monthlyBreakdown = [],
        public readonly array $yearlyBreakdown = [],
        public readonly array $cumulativePnL = [],
        public readonly array $rawPnL = [],
        public readonly array $drawdownSeries = [],
        public readonly array $profitAtNewPeak = [],
        public readonly array $tradeBreakdown = [],
        
        // Legacy compatibility
        public readonly int $longestWinStreak = 0,
        public readonly int $longestLoseStreak = 0,
        
        // Drawdown metrics (at end for backward compatibility)
        public readonly float $maxDrawdown = 0.0,
        public readonly ?string $maxDrawdownDate = null,
        public readonly ?float $maxDrawdownPercent = null
    ) {}
    
    public function toArray(): array
    {
        return [
            // Basic info
            'strategy_name' => $this->strategyName,
            'sheet_name' => $this->sheetName,
            'rows_processed' => $this->rowsProcessed,
            'order_size' => $this->orderSize,
            'leverage' => $this->leverage,
            'position_size' => $this->positionSize,
            'used_net_pnl_percent' => $this->usedNetPnlPercent,
            'backtest_from_date' => $this->backtestFromDate,
            'backtest_to_date' => $this->backtestToDate,
            
            // Trade statistics
            'total_trades' => $this->totalTrades,
            'winning_trades' => $this->winningTrades,
            'losing_trades' => $this->losingTrades,
            'win_rate' => $this->winRate,
            'avg_trade_duration' => $this->avgTradeDuration,
            'longest_holding_duration' => $this->longestHoldingDuration,
            'longest_holding_duration_range' => $this->longestHoldingDurationRange,
            'shortest_holding_duration' => $this->shortestHoldingDuration,
            'shortest_holding_duration_range' => $this->shortestHoldingDurationRange,
            
            // Profit metrics
            'total_profit' => $this->totalProfit,
            'profit_at_new_peak_total' => $this->profitAtNewPeakTotal,
            'all_time_high_date' => $this->allTimeHighDate,
            'avg_raw_pnl_per_day' => $this->avgRawPnlPerDay,
            'total_days' => $this->totalDays,
            'return_on_initial_capital' => $this->returnOnInitialCapital,
            
            // Peak metrics
            'highest_profit_at_new_peak' => $this->highestProfitAtNewPeak,
            'highest_profit_at_new_peak_date' => $this->highestProfitAtNewPeakDate,
            
            // Drawdown metrics
            'max_drawdown' => $this->maxDrawdown,
            'max_drawdown_date' => $this->maxDrawdownDate,
            'max_drawdown_percent' => $this->maxDrawdownPercent,
            
            // Capital metrics
            'capital_needed' => $this->capitalNeeded,
            'capital_base' => $this->capitalBase,
            'capital_backup' => $this->capitalBackup,
            'capital_base_multiplier' => $this->capitalBaseMultiplier,
            'capital_backup_percent' => $this->capitalBackupPercent,
            
            // Streak metrics
            'longest_no_profit_streak' => $this->longestNoProfitStreak,
            'longest_no_profit_streak_range' => $this->longestNoProfitStreakRange,
            'longest_profit_streak' => $this->longestProfitStreak,
            'longest_profit_streak_range' => $this->longestProfitStreakRange,
            
            // Year metrics
            'best_year' => $this->bestYear,
            'best_year_total' => $this->bestYearTotal,
            'worst_year' => $this->worstYear,
            'worst_year_total' => $this->worstYearTotal,
            
            // Trade extremes
            'best_trade' => $this->bestTrade,
            'best_trade_date' => $this->bestTradeDate,
            'worst_trade' => $this->worstTrade,
            'worst_trade_date' => $this->worstTradeDate,
            
            // Time series data
            'monthly_breakdown' => $this->monthlyBreakdown,
            'yearly_breakdown' => $this->yearlyBreakdown,
            'cumulative_pnl' => $this->cumulativePnL,
            'raw_pnl' => $this->rawPnL,
            'drawdown_series' => $this->drawdownSeries,
            'profit_at_new_peak' => $this->profitAtNewPeak,
            'trade_breakdown' => $this->tradeBreakdown,
            
            // Legacy compatibility
            'longest_win_streak' => $this->longestWinStreak,
            'longest_lose_streak' => $this->longestLoseStreak,
        ];
    }
}
