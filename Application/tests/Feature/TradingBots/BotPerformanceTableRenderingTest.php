<?php

namespace Tests\Feature\TradingBots;

use Tests\TestCase;

class BotPerformanceTableRenderingTest extends TestCase
{
    public function test_trade_breakdown_drawdown_matches_displayed_rounded_net_pnl_values(): void
    {
        $metrics = [
            'order_size' => 396.0,
            'trade_breakdown' => [
                $this->trade(5, '2026-04-24 10:05:00', -0.066, -0.672),
                $this->trade(4, '2026-04-24 10:04:00', -0.254, -0.606),
                $this->trade(3, '2026-04-24 10:03:00', -0.326, -0.352),
                $this->trade(2, '2026-04-24 10:02:00', -0.376, -0.026),
                $this->trade(1, '2026-04-24 10:01:00', 0.35, 0.35),
            ],
        ];

        $html = view('scripts.partials.performance.trade-breakdown-table', [
            'metrics' => $metrics,
        ])->render();

        $this->assertStringContainsString('-1.03 <span class="ldp-tiny">USDT</span>', $html);
    }

    public function test_trade_breakdown_position_size_displays_contract_quantity_without_rounding_up(): void
    {
        $metrics = [
            'order_size' => 396.0,
            'trade_breakdown' => [
                $this->trade(1, '2026-04-24 10:01:00', -0.07, -0.07, 0.0051, 396.01),
            ],
        ];

        $html = view('scripts.partials.performance.trade-breakdown-table', [
            'metrics' => $metrics,
        ])->render();

        $this->assertStringContainsString('<span>0.0051</span>', $html);
        $this->assertStringNotContainsString('<span>0.01</span>', $html);
    }

    public function test_trade_breakdown_displays_long_and_short_direction_badges(): void
    {
        $metrics = [
            'order_size' => 396.0,
            'trade_breakdown' => [
                $this->trade(2, '2026-04-24 10:02:00', -0.07, -0.07, 0.0051, 396.01, 'Short'),
                $this->trade(1, '2026-04-24 10:01:00', 0.04, 0.04, 0.0051, 396.01, 'Long'),
            ],
        ];

        $html = view('scripts.partials.performance.trade-breakdown-table', [
            'metrics' => $metrics,
        ])->render();

        $this->assertStringContainsString('bot-direction-badge bot-direction-short', $html);
        $this->assertStringContainsString('bot-direction-badge bot-direction-long', $html);
    }

    public function test_trade_breakdown_prefers_exact_bot_trade_metrics_when_present(): void
    {
        $metrics = [
            'order_size' => 100.0,
            'trade_breakdown' => [
                $this->trade(3, '2026-04-22 08:01:00', -0.239, -0.211, 0.01, 100.0, 'Short', [
                    'display_cumulative_pnl_usdt' => -0.211,
                    'display_cumulative_pnl_percent' => -0.211,
                    'cumulative_drawdown_usdt' => -0.239,
                    'cumulative_drawdown_percent' => -0.239,
                    'profit_at_new_peak_usdt' => 0.0,
                    'profit_at_new_peak_percent' => 0.0,
                ]),
                $this->trade(2, '2026-04-21 08:01:00', 0.014, 0.028, 0.01, 100.0, 'Long', [
                    'display_cumulative_pnl_usdt' => 0.028,
                    'display_cumulative_pnl_percent' => 0.028,
                    'cumulative_drawdown_usdt' => 0.0,
                    'cumulative_drawdown_percent' => 0.0,
                    'profit_at_new_peak_usdt' => 0.028,
                    'profit_at_new_peak_percent' => 0.028,
                ]),
                $this->trade(1, '2026-04-20 08:01:00', 0.014, 0.014, 0.01, 100.0, 'Long', [
                    'display_cumulative_pnl_usdt' => 0.014,
                    'display_cumulative_pnl_percent' => 0.014,
                    'cumulative_drawdown_usdt' => 0.0,
                    'cumulative_drawdown_percent' => 0.0,
                    'profit_at_new_peak_usdt' => 0.014,
                    'profit_at_new_peak_percent' => 0.014,
                ]),
            ],
        ];

        $html = view('scripts.partials.performance.trade-breakdown-table', [
            'metrics' => $metrics,
        ])->render();

        $this->assertStringContainsString('-0.21 <span class="ldp-tiny">USDT</span>', $html);
        $this->assertStringNotContainsString('-0.22 <span class="ldp-tiny">USDT</span>', $html);
    }

    private function trade(
        int $number,
        string $date,
        float $netPnl,
        float $cumulativePnl,
        float $positionQuantity = 0.01,
        float $positionValue = 396.0,
        string $direction = 'Long',
        array $overrides = []
    ): array
    {
        return array_merge([
            'trade_number' => $number,
            'direction' => $direction,
            'entry' => [
                'date' => $date,
                'signal' => 'Long Entry',
                'price' => 78000,
            ],
            'exit' => [
                'date' => $date,
                'signal' => 'Bot Close',
                'price' => 78010,
            ],
            'position_size_qty' => $positionQuantity,
            'position_size_value' => $positionValue,
            'net_pnl_usdt' => $netPnl,
            'net_pnl_percent' => ($netPnl / 396.0) * 100,
            'cumulative_pnl_usdt' => $cumulativePnl,
            'cumulative_pnl_percent' => ($cumulativePnl / 396.0) * 100,
        ], $overrides);
    }
}
