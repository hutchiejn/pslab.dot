<?php

namespace Tests\Unit\TradingBots;

use App\Models\Bot;
use App\Models\BotPosition;
use App\Models\BotPositionPnl;
use App\Services\TradingBots\BotPerformanceBreakdownService;
use App\Services\TradingBots\PublicBotPerformanceService;
use Mockery;
use Tests\TestCase;

class PublicBotPerformanceServiceTest extends TestCase
{
    public function test_marketplace_performance_includes_public_safe_current_open_position(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-08-14 09:25:00'));
        $bot = new Bot();
        $position = new BotPosition([
            'type' => 'short',
            'side' => 'sell',
            'price_entry' => 63496.9,
            'contracts' => 0.059,
            'pnl' => -1.50,
        ]);
        $position->setCreatedAt('2026-08-14 09:09:00');
        $position->setUpdatedAt('2026-08-14 09:20:00');
        $latestPnl = new BotPositionPnl(['amount' => -1.36]);
        $latestPnl->setCreatedAt('2026-08-14 09:24:00');
        $position->setRelation('latestPnl', $latestPnl);
        $bot->setRelation('activePosition', $position);

        $breakdown = Mockery::mock(BotPerformanceBreakdownService::class);
        $breakdown->shouldReceive('publicMetricsData')->once()->with($bot)->andReturn([]);

        $data = (new PublicBotPerformanceService($breakdown))->data($bot);

        $this->assertSame('short', $data['active_position']['direction']);
        $this->assertSame(63496.9, $data['active_position']['entry_price']);
        $this->assertSame(0.059, $data['active_position']['contracts']);
        $this->assertSame(-1.36, $data['active_position']['unrealized_pnl']);
        $this->assertArrayNotHasKey('id', $data['active_position']);
        $this->assertArrayNotHasKey('opening_data', $data['active_position']);
    }
    public function test_marketplace_performance_includes_trade_position_sizing_without_exposing_bot_order_size(): void
    {
        $bot = new Bot();

        $breakdown = Mockery::mock(BotPerformanceBreakdownService::class);
        $breakdown->shouldReceive('publicMetricsData')
            ->once()
            ->with($bot)
            ->andReturn([
                'order_size' => 3750,
                'summary_cumulative_pnl' => 12.5,
                'summary_total_trades' => 1,
                'summary_total_wins' => 1,
                'summary_total_losses' => 0,
                'summary_win_rate' => 100,
                'max_drawdown' => -1.25,
                'trade_breakdown' => [[
                    'trade_number' => 1,
                    'direction' => 'Long',
                    'entry' => [
                        'date' => '2026-08-01 10:00:00',
                        'signal' => 'Long Entry',
                        'price' => 65000,
                    ],
                    'exit' => [
                        'date' => '2026-08-01 11:00:00',
                        'signal' => 'Take Profit',
                        'price' => 65300,
                    ],
                    'position_size_qty' => 0.0577,
                    'position_size_value' => 3750,
                    'net_pnl_usdt' => 12.5,
                    'cumulative_pnl_usdt' => 12.5,
                    'cumulative_drawdown_usdt' => 0,
                    'profit_at_new_peak_usdt' => 12.5,
                ]],
                'monthly_breakdown' => [[
                    'month' => 'Aug 2026',
                    'trades' => 1,
                    'wins' => 1,
                    'losses' => 0,
                    'win_rate' => 100,
                    'profit' => 12.5,
                ]],
                'yearly_breakdown' => [[
                    'year' => '2026',
                    'trades' => 1,
                    'wins' => 1,
                    'losses' => 0,
                    'win_rate' => 100,
                    'profit' => 12.5,
                ]],
            ]);

        $data = (new PublicBotPerformanceService($breakdown))->data($bot);

        $this->assertArrayNotHasKey('order_size', $data);
        $this->assertSame(12.5, $data['summary_cumulative_pnl']);
        $this->assertSame(1, $data['summary_total_trades']);

        $trade = $data['trade_breakdown'][0];

        $this->assertSame(0.0577, $trade['position_size_qty']);
        $this->assertSame(3750.0, $trade['position_size_value']);
        $this->assertSame(65000.0, $trade['entry']['price']);
        $this->assertSame(65300.0, $trade['exit']['price']);
        $this->assertSame(12.5, $trade['net_pnl_usdt']);
    }
}
