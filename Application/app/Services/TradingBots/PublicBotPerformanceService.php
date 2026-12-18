<?php

namespace App\Services\TradingBots;

use App\Models\Bot;

class PublicBotPerformanceService
{
    public function __construct(
        private BotPerformanceBreakdownService $performanceBreakdownService
    ) {
    }

    public function data(Bot $bot): array
    {
        $metrics = $this->performanceBreakdownService->publicMetricsData($bot);

        return [
            'active_position' => $this->publicActivePosition($bot),
            'summary_cumulative_pnl' => (float) ($metrics['summary_cumulative_pnl'] ?? 0),
            'summary_total_trades' => (int) ($metrics['summary_total_trades'] ?? 0),
            'summary_total_wins' => (int) ($metrics['summary_total_wins'] ?? 0),
            'summary_total_losses' => (int) ($metrics['summary_total_losses'] ?? 0),
            'summary_win_rate' => isset($metrics['summary_win_rate'])
                ? (float) $metrics['summary_win_rate']
                : null,
            'max_drawdown' => (float) ($metrics['max_drawdown'] ?? 0),
            'max_drawdown_date' => $metrics['max_drawdown_date'] ?? null,
            'highest_profit_at_new_peak' => (float) ($metrics['highest_profit_at_new_peak'] ?? 0),
            'highest_profit_at_new_peak_date' => $metrics['highest_profit_at_new_peak_date'] ?? null,
            'avg_raw_pnl_per_day' => (float) ($metrics['avg_raw_pnl_per_day'] ?? 0),
            'total_days' => (int) ($metrics['total_days'] ?? 0),
            'avg_raw_pnl_per_month' => (float) ($metrics['avg_raw_pnl_per_month'] ?? 0),
            'total_months' => (int) ($metrics['total_months'] ?? 0),
            'best_year' => $metrics['best_year'] ?? null,
            'best_year_total' => isset($metrics['best_year_total'])
                ? (float) $metrics['best_year_total']
                : null,
            'worst_year' => $metrics['worst_year'] ?? null,
            'worst_year_total' => isset($metrics['worst_year_total'])
                ? (float) $metrics['worst_year_total']
                : null,
            'best_trade' => isset($metrics['best_trade'])
                ? (float) $metrics['best_trade']
                : null,
            'best_trade_date' => $metrics['best_trade_date'] ?? null,
            'worst_trade' => isset($metrics['worst_trade'])
                ? (float) $metrics['worst_trade']
                : null,
            'worst_trade_date' => $metrics['worst_trade_date'] ?? null,
            'trade_breakdown' => $this->publicTrades(
                $metrics['trade_breakdown'] ?? []
            ),
            'monthly_breakdown' => $this->publicPeriods(
                $metrics['monthly_breakdown'] ?? [],
                'month'
            ),
            'yearly_breakdown' => $this->publicPeriods(
                $metrics['yearly_breakdown'] ?? [],
                'year'
            ),
        ];
    }

    private function publicActivePosition(Bot $bot): ?array
    {
        if (!$bot->relationLoaded('activePosition')) {
            return null;
        }

        $position = $bot->getRelation('activePosition');

        if (!$position) {
            return null;
        }

        $direction = strtolower((string) ($position->type ?: $position->side));
        $direction = in_array($direction, ['short', 'sell'], true) ? 'short' : 'long';
        $position->loadMissing('latestPnl');
        $latestPnl = $position->getRelation('latestPnl');
        $trackedAt = $latestPnl?->created_at;
        $fresh = $trackedAt && $trackedAt->gte(now()->subSeconds(BotMarketPriceService::PNL_MAX_AGE_SECONDS))
            && !$position->isManualCoinPosition();

        return [
            'direction' => $direction,
            'entry_price' => (float) $position->price_entry,
            'contracts' => (float) $position->contracts,
            'unrealized_pnl' => $fresh ? (float) $latestPnl->amount : null,
            'pnl_status' => $fresh ? 'Estimated unrealized P&L' : ($trackedAt ? 'P&L is stale' : 'P&L unavailable'),
            'opened_at' => optional($position->created_at)->toIso8601String(),
            'refreshed_at' => $trackedAt?->toIso8601String(),
        ];
    }

    private function publicTrades(array $trades): array
    {
        return collect($trades)
            ->map(function (array $trade): array {
                return [
                    'trade_number' => (int) ($trade['trade_number'] ?? 0),
                    'direction' => (string) ($trade['direction'] ?? 'Trade'),
                    'entry' => [
                        'date' => $trade['entry']['date'] ?? null,
                        'signal' => $trade['entry']['signal'] ?? null,
                        'price' => isset($trade['entry']['price'])
                            ? (float) $trade['entry']['price']
                            : null,
                    ],
                    'exit' => [
                        'date' => $trade['exit']['date'] ?? null,
                        'signal' => $trade['exit']['signal'] ?? null,
                        'price' => isset($trade['exit']['price'])
                            ? (float) $trade['exit']['price']
                            : null,
                    ],
                    'position_size_qty' => isset($trade['position_size_qty'])
                        ? (float) $trade['position_size_qty']
                        : null,
                    'position_size_value' => isset($trade['position_size_value'])
                        ? (float) $trade['position_size_value']
                        : null,
                    'net_pnl_usdt' => (float) ($trade['net_pnl_usdt'] ?? 0),
                    'cumulative_pnl_usdt' => (float) ($trade['cumulative_pnl_usdt'] ?? 0),
                    'cumulative_drawdown_usdt' => (float) ($trade['cumulative_drawdown_usdt'] ?? 0),
                    'profit_at_new_peak_usdt' => (float) ($trade['profit_at_new_peak_usdt'] ?? 0),
                ];
            })
            ->values()
            ->all();
    }

    private function publicPeriods(array $rows, string $periodKey): array
    {
        return collect($rows)
            ->map(function (array $row) use ($periodKey): array {
                return [
                    $periodKey => $row[$periodKey] ?? null,
                    'trades' => (int) ($row['trades'] ?? 0),
                    'wins' => (int) ($row['wins'] ?? 0),
                    'losses' => (int) ($row['losses'] ?? 0),
                    'win_rate' => (float) ($row['win_rate'] ?? 0),
                    'profit' => (float) ($row['profit'] ?? 0),
                ];
            })
            ->values()
            ->all();
    }
}
