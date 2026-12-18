<?php

namespace Tests\Unit\TradingBots;

use App\Models\BotExecutionTarget;
use App\Services\TradingBots\BotDetailExchangeAnalyticsService;
use App\Services\TradingBots\BotDetailTargetOverviewService;
use App\Services\TradingBots\BotPerformanceBreakdownService;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

class BotDetailExchangeAnalyticsServiceTest extends TestCase
{
    use UsesMinimalTradingBotSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootMinimalTradingBotSchema();
    }

    private function scenario(): array
    {
        $binance = $this->createExchange();
        $bitget = $this->createExchange([
            'name' => 'Bitget Futures',
            'driver' => 'bitget_futures',
            'vendor' => 'bitget',
            'market_type' => 'futures',
        ]);
        $this->createSymbol($binance, 'BTCUSDT');
        $this->createSymbol($bitget, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $firstAccount = $this->createExchangeApiKey($user, $binance, ['name' => 'Primary Binance']);
        $secondAccount = $this->createExchangeApiKey($user, $bitget, ['name' => 'Bitget Demo']);
        $bot = $this->createBot($user, $firstAccount, ['order_size' => 1000]);

        $firstTarget = BotExecutionTarget::query()->create([
            'bot_id' => $bot->id, 'exchange_api_key_id' => $firstAccount->id,
            'order_size' => 1000, 'leverage' => 5, 'enabled' => true,
        ]);
        $secondTarget = BotExecutionTarget::query()->create([
            'bot_id' => $bot->id, 'exchange_api_key_id' => $secondAccount->id,
            'order_size' => 600, 'leverage' => 3, 'enabled' => true,
        ]);

        foreach ([
            [$firstTarget->id, 20, '2026-01-10 12:00:00', 'synced'],
            [$secondTarget->id, -5, '2026-01-11 12:00:00', 'synced'],
            [$firstTarget->id, 10, '2026-02-11 12:00:00', 'synced'],
            [null, 7, '2026-02-13 12:00:00', 'synced'],
            [$secondTarget->id, 99, '2026-02-14 12:00:00', 'pending_sync'],
        ] as [$target, $pnl, $time, $status]) {
            DB::table('bot_positions')->insert([
                'bot_id' => $bot->id,
                'bot_execution_target_id' => $target,
                'side' => 'buy', 'type' => 'long',
                'price_entry' => 80000, 'price_exit' => 81000,
                'contracts' => 0.01,
                'pnl' => $pnl,
                'close_status' => $status,
                'close_synced_at' => $status === 'synced' ? $time : null,
                'created_at' => $time,
                'updated_at' => $time,
            ]);
        }

        $overview = app(BotDetailTargetOverviewService::class)->forBot($bot);
        $overall = app(BotPerformanceBreakdownService::class)->metricsData($bot);
        $result = app(BotDetailExchangeAnalyticsService::class)->forBot($bot, $overview, $overall);

        return [$bot, $firstTarget, $secondTarget, $result];
    }

    public function test_breakdown_is_filtered_to_the_exact_target_and_keeps_unassigned_history_separate(): void
    {
        [, $first, $second, $analytics] = $this->scenario();

        $binance = $analytics['metrics']['target-' . $first->id];
        $bitget = $analytics['metrics']['target-' . $second->id];
        $unassigned = $analytics['metrics']['unassigned'];
        $this->assertSame(2, $binance['summary_total_trades']);
        $this->assertEqualsWithDelta(30, $binance['summary_cumulative_pnl'], 0.0001);
        $this->assertSame(1, $bitget['summary_total_trades']);
        $this->assertEqualsWithDelta(-5, $bitget['summary_cumulative_pnl'], 0.0001);
        $this->assertSame(1, $unassigned['summary_total_trades']);
        $this->assertEqualsWithDelta(7, $unassigned['summary_cumulative_pnl'], 0.0001);
        $this->assertSame(4, $analytics['metrics']['overall']['summary_total_trades']);
        $this->assertEqualsWithDelta(32, $analytics['metrics']['overall']['summary_cumulative_pnl'], 0.0001);
        $this->assertSame(2, count($binance['monthly_breakdown']));
    }

    public function test_exchange_series_have_distinct_labels_and_never_include_pending_sync_results(): void
    {
        [, $first, $second, $analytics] = $this->scenario();

        $binance = $analytics['charts']['target-' . $first->id];
        $bitget = $analytics['charts']['target-' . $second->id];
        $this->assertSame([20.0, 10.0], $binance['closed']);
        $this->assertSame([20.0, 30.0], $binance['cumulative']);
        $this->assertEquals([-5.0], $bitget['closed']);
        $this->assertCount(4, $analytics['charts']['overall']['labels']);
        $series = $analytics['charts']['overall']['comparison']['series'];
        $this->assertCount(3, $series);
        $this->assertStringContainsString('Binance', $series[0]['label']);
        $this->assertStringContainsString('Target #', $series[0]['label']);
        $this->assertStringContainsString('Bitget', $series[1]['label']);
        $this->assertEqualsWithDelta(-5, end($series[1]['cumulative']), 0.0001);
        $this->assertContains(null, $series[0]['closed']);
        $this->assertSame(200.0, (float) $binance['current_margin']);
        $this->assertSame(5, (int) $binance['current_leverage']);
        $this->assertSame(200.0, (float) $bitget['current_margin']);
        $this->assertSame(3, (int) $bitget['current_leverage']);
    }

    public function test_global_cumulative_snapshots_never_leak_into_per_target_drawdown(): void
    {
        [$bot, $first, $second] = $this->scenario();
        DB::table('bot_cumulative_pnls')->insert([
            'bot_id' => $bot->id,
            'net_pnl' => 555,
            'net_pnl_percentage' => 555,
            'total_cumulative_pnl' => 9999,
            'total_cumulative_pnl_percentage' => 9999,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $firstMetrics = app(BotPerformanceBreakdownService::class)
            ->metricsDataForTarget($bot, $first->id, 1000);
        $secondMetrics = app(BotPerformanceBreakdownService::class)
            ->metricsDataForTarget($bot, $second->id, 600);
        $this->assertEqualsWithDelta(30, $firstMetrics['summary_cumulative_pnl'], 0.0001);
        $this->assertEqualsWithDelta(-5, $secondMetrics['summary_cumulative_pnl'], 0.0001);
        $this->assertCount(2, $firstMetrics['trade_breakdown']);
        $this->assertSame(0, $firstMetrics['summary_total_losses']);
        $this->assertSame(1, $secondMetrics['summary_total_losses']);
    }
}
