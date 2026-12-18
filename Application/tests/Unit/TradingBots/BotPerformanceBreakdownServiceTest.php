<?php

namespace Tests\Unit\TradingBots;

use App\Services\TradingBots\BotPerformanceBreakdownService;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

class BotPerformanceBreakdownServiceTest extends TestCase
{
    use UsesMinimalTradingBotSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bootMinimalTradingBotSchema();
    }

    public function test_metrics_data_builds_trade_monthly_and_yearly_breakdowns_from_closed_positions(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'order_size' => 100,
        ]);

        DB::table('bot_positions')->insert([
            [
                'bot_id' => $bot->id,
                'side' => 'buy',
                'type' => 'long',
                'price_entry' => 50000,
                'price_exit' => 50500,
                'contracts' => 0.002,
                'pnl' => 12,
                'gross_pnl' => 12,
                'opening_data' => json_encode(['status' => 'open']),
                'closing_data' => json_encode(['status' => 'closed']),
                'is_manual_close' => false,
                'close_source' => 'bot_signal',
                'close_status' => 'synced',
                'close_requested_at' => '2026-01-15 10:00:00',
                'close_synced_at' => '2026-01-15 10:05:00',
                'created_at' => '2026-01-15 09:00:00',
                'updated_at' => '2026-01-15 10:05:00',
            ],
            [
                'bot_id' => $bot->id,
                'side' => 'sell',
                'type' => 'short',
                'price_entry' => 52000,
                'price_exit' => 51800,
                'contracts' => 0.003,
                'pnl' => -4,
                'gross_pnl' => -4,
                'opening_data' => json_encode(['status' => 'open']),
                'closing_data' => json_encode(['status' => 'closed']),
                'is_manual_close' => true,
                'close_source' => 'manual_ui',
                'close_status' => 'synced',
                'close_requested_at' => '2026-02-03 12:00:00',
                'close_synced_at' => '2026-02-03 12:03:00',
                'created_at' => '2026-02-03 11:00:00',
                'updated_at' => '2026-02-03 12:03:00',
            ],
            [
                'bot_id' => $bot->id,
                'side' => 'buy',
                'type' => 'long',
                'price_entry' => 53000,
                'price_exit' => 53400,
                'contracts' => 0.0015,
                'pnl' => 8,
                'gross_pnl' => 8,
                'opening_data' => json_encode(['status' => 'open']),
                'closing_data' => json_encode(['status' => 'closed']),
                'is_manual_close' => false,
                'close_source' => 'bot_signal',
                'close_status' => 'synced',
                'close_requested_at' => '2026-02-10 15:00:00',
                'close_synced_at' => '2026-02-10 15:04:00',
                'created_at' => '2026-02-10 14:00:00',
                'updated_at' => '2026-02-10 15:04:00',
            ],
        ]);

        DB::table('bot_cumulative_pnls')->insert([
            [
                'bot_id' => $bot->id,
                'net_pnl' => 12,
                'net_pnl_percentage' => 12,
                'total_cumulative_pnl' => 12,
                'total_cumulative_pnl_percentage' => 12,
                'created_at' => '2026-01-15 10:05:00',
                'updated_at' => '2026-01-15 10:05:00',
            ],
            [
                'bot_id' => $bot->id,
                'net_pnl' => -4,
                'net_pnl_percentage' => -4,
                'total_cumulative_pnl' => 8,
                'total_cumulative_pnl_percentage' => 8,
                'created_at' => '2026-02-03 12:03:00',
                'updated_at' => '2026-02-03 12:03:00',
            ],
            [
                'bot_id' => $bot->id,
                'net_pnl' => 8,
                'net_pnl_percentage' => 8,
                'total_cumulative_pnl' => 16,
                'total_cumulative_pnl_percentage' => 16,
                'created_at' => '2026-02-10 15:04:00',
                'updated_at' => '2026-02-10 15:04:00',
            ],
        ]);

        $metrics = app(BotPerformanceBreakdownService::class)->metricsData($bot);

        $this->assertSame(100.0, (float) $metrics['order_size']);
        $this->assertCount(3, $metrics['trade_breakdown']);
        $this->assertSame(3, $metrics['trade_breakdown'][0]['trade_number']);
        $this->assertSame('Long', $metrics['trade_breakdown'][0]['direction']);
        $this->assertSame('Manual Close', $metrics['trade_breakdown'][1]['exit']['signal']);
        $this->assertSame(16.0, (float) $metrics['trade_breakdown'][0]['cumulative_pnl_usdt']);
        $this->assertSame(8.0, (float) $metrics['trade_breakdown'][1]['cumulative_pnl_usdt']);

        $this->assertCount(2, $metrics['monthly_breakdown']);
        $this->assertSame('Jan 2026', $metrics['monthly_breakdown'][0]['month']);
        $this->assertSame(1, $metrics['monthly_breakdown'][0]['trades']);
        $this->assertSame(12.0, (float) $metrics['monthly_breakdown'][0]['profit']);
        $this->assertSame('Feb 2026', $metrics['monthly_breakdown'][1]['month']);
        $this->assertSame(2, $metrics['monthly_breakdown'][1]['trades']);
        $this->assertSame(1, $metrics['monthly_breakdown'][1]['wins']);
        $this->assertSame(1, $metrics['monthly_breakdown'][1]['losses']);
        $this->assertSame(4.0, (float) $metrics['monthly_breakdown'][1]['profit']);

        $this->assertCount(1, $metrics['yearly_breakdown']);
        $this->assertSame('2026', (string) $metrics['yearly_breakdown'][0]['year']);
        $this->assertSame(3, $metrics['yearly_breakdown'][0]['trades']);
        $this->assertSame(2, $metrics['yearly_breakdown'][0]['wins']);
        $this->assertSame(1, $metrics['yearly_breakdown'][0]['losses']);
        $this->assertSame(16.0, (float) $metrics['yearly_breakdown'][0]['profit']);
    }

    public function test_metrics_data_includes_existing_profit_loss_summary_metrics_for_bot_data(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'order_size' => 100,
        ]);

        DB::table('bot_positions')->insert([
            [
                'bot_id' => $bot->id,
                'side' => 'buy',
                'type' => 'long',
                'price_entry' => 50000,
                'price_exit' => 50500,
                'contracts' => 0.002,
                'pnl' => 12,
                'gross_pnl' => 12,
                'opening_data' => json_encode(['status' => 'open']),
                'closing_data' => json_encode(['status' => 'closed']),
                'is_manual_close' => false,
                'close_source' => 'bot_signal',
                'close_status' => 'synced',
                'close_requested_at' => '2025-12-28 10:00:00',
                'close_synced_at' => '2025-12-28 10:05:00',
                'created_at' => '2025-12-28 09:00:00',
                'updated_at' => '2025-12-28 10:05:00',
            ],
            [
                'bot_id' => $bot->id,
                'side' => 'sell',
                'type' => 'short',
                'price_entry' => 52000,
                'price_exit' => 51800,
                'contracts' => 0.003,
                'pnl' => -4,
                'gross_pnl' => -4,
                'opening_data' => json_encode(['status' => 'open']),
                'closing_data' => json_encode(['status' => 'closed']),
                'is_manual_close' => true,
                'close_source' => 'manual_ui',
                'close_status' => 'synced',
                'close_requested_at' => '2026-01-02 12:00:00',
                'close_synced_at' => '2026-01-02 12:03:00',
                'created_at' => '2026-01-02 11:00:00',
                'updated_at' => '2026-01-02 12:03:00',
            ],
            [
                'bot_id' => $bot->id,
                'side' => 'buy',
                'type' => 'long',
                'price_entry' => 53000,
                'price_exit' => 53400,
                'contracts' => 0.0015,
                'pnl' => 8,
                'gross_pnl' => 8,
                'opening_data' => json_encode(['status' => 'open']),
                'closing_data' => json_encode(['status' => 'closed']),
                'is_manual_close' => false,
                'close_source' => 'bot_signal',
                'close_status' => 'synced',
                'close_requested_at' => '2026-01-10 15:00:00',
                'close_synced_at' => '2026-01-10 15:04:00',
                'created_at' => '2026-01-10 14:00:00',
                'updated_at' => '2026-01-10 15:04:00',
            ],
        ]);

        DB::table('bot_cumulative_pnls')->insert([
            [
                'bot_id' => $bot->id,
                'net_pnl' => 12,
                'net_pnl_percentage' => 12,
                'total_cumulative_pnl' => 12,
                'total_cumulative_pnl_percentage' => 12,
                'created_at' => '2025-12-28 10:05:00',
                'updated_at' => '2025-12-28 10:05:00',
            ],
            [
                'bot_id' => $bot->id,
                'net_pnl' => -4,
                'net_pnl_percentage' => -4,
                'total_cumulative_pnl' => 8,
                'total_cumulative_pnl_percentage' => 8,
                'created_at' => '2026-01-02 12:03:00',
                'updated_at' => '2026-01-02 12:03:00',
            ],
            [
                'bot_id' => $bot->id,
                'net_pnl' => 8,
                'net_pnl_percentage' => 8,
                'total_cumulative_pnl' => 16,
                'total_cumulative_pnl_percentage' => 16,
                'created_at' => '2026-01-10 15:04:00',
                'updated_at' => '2026-01-10 15:04:00',
            ],
        ]);

        $metrics = app(BotPerformanceBreakdownService::class)->metricsData($bot);

        $this->assertArrayHasKey('profit_at_new_peak_total', $metrics);
        $this->assertArrayHasKey('all_time_high_date', $metrics);
        $this->assertArrayHasKey('highest_profit_at_new_peak', $metrics);
        $this->assertArrayHasKey('highest_profit_at_new_peak_date', $metrics);
        $this->assertArrayHasKey('max_drawdown', $metrics);
        $this->assertArrayHasKey('max_drawdown_date', $metrics);
        $this->assertArrayHasKey('avg_raw_pnl_per_day', $metrics);
        $this->assertArrayHasKey('total_days', $metrics);
        $this->assertArrayHasKey('best_year', $metrics);
        $this->assertArrayHasKey('best_year_total', $metrics);
        $this->assertArrayHasKey('worst_year', $metrics);
        $this->assertArrayHasKey('worst_year_total', $metrics);
        $this->assertArrayHasKey('best_trade', $metrics);
        $this->assertArrayHasKey('best_trade_date', $metrics);
        $this->assertArrayHasKey('worst_trade', $metrics);
        $this->assertArrayHasKey('worst_trade_date', $metrics);

        $this->assertSame(16.0, (float) $metrics['profit_at_new_peak_total']);
        $this->assertSame('2026-01-10', $metrics['all_time_high_date']);
        $this->assertSame(12.0, (float) $metrics['highest_profit_at_new_peak']);
        $this->assertSame('2025-12-28', $metrics['highest_profit_at_new_peak_date']);
        $this->assertSame(4.0, (float) $metrics['max_drawdown']);
        $this->assertSame('2026-01-02', $metrics['max_drawdown_date']);
        $this->assertEqualsWithDelta(1.142857, (float) $metrics['avg_raw_pnl_per_day'], 0.000001);
        $this->assertSame(14, (int) $metrics['total_days']);
        $this->assertSame('2025', (string) $metrics['best_year']);
        $this->assertSame(12.0, (float) $metrics['best_year_total']);
        $this->assertSame('2026', (string) $metrics['worst_year']);
        $this->assertSame(4.0, (float) $metrics['worst_year_total']);
        $this->assertSame(12.0, (float) $metrics['best_trade']);
        $this->assertSame('2025-12-28 10:05:00', $metrics['best_trade_date']);
        $this->assertSame(-4.0, (float) $metrics['worst_trade']);
        $this->assertSame('2026-01-02 12:03:00', $metrics['worst_trade_date']);
    }

    public function test_metrics_data_reports_average_monthly_pnl_from_actual_monthly_buckets(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'order_size' => 100,
        ]);

        DB::table('bot_positions')->insert([
            [
                'bot_id' => $bot->id,
                'side' => 'buy',
                'type' => 'long',
                'price_entry' => 50000,
                'price_exit' => 50100,
                'contracts' => 0.002,
                'pnl' => 0.02,
                'gross_pnl' => 0.02,
                'opening_data' => json_encode(['status' => 'open']),
                'closing_data' => json_encode(['status' => 'closed']),
                'is_manual_close' => false,
                'close_source' => 'bot_signal',
                'close_status' => 'synced',
                'close_requested_at' => '2026-04-21 00:05:00',
                'close_synced_at' => '2026-04-21 00:06:00',
                'created_at' => '2026-04-21 00:00:00',
                'updated_at' => '2026-04-21 00:06:00',
            ],
            [
                'bot_id' => $bot->id,
                'side' => 'sell',
                'type' => 'short',
                'price_entry' => 52000,
                'price_exit' => 52100,
                'contracts' => 0.003,
                'pnl' => -0.17,
                'gross_pnl' => -0.17,
                'opening_data' => json_encode(['status' => 'open']),
                'closing_data' => json_encode(['status' => 'closed']),
                'is_manual_close' => false,
                'close_source' => 'bot_signal',
                'close_status' => 'synced',
                'close_requested_at' => '2026-04-22 09:20:00',
                'close_synced_at' => '2026-04-22 09:22:00',
                'created_at' => '2026-04-22 09:16:00',
                'updated_at' => '2026-04-22 09:22:00',
            ],
            [
                'bot_id' => $bot->id,
                'side' => 'buy',
                'type' => 'long',
                'price_entry' => 53000,
                'price_exit' => 52900,
                'contracts' => 0.0015,
                'pnl' => -0.17,
                'gross_pnl' => -0.17,
                'opening_data' => json_encode(['status' => 'open']),
                'closing_data' => json_encode(['status' => 'closed']),
                'is_manual_close' => false,
                'close_source' => 'bot_signal',
                'close_status' => 'synced',
                'close_requested_at' => '2026-04-24 10:02:00',
                'close_synced_at' => '2026-04-24 10:04:00',
                'created_at' => '2026-04-24 09:58:00',
                'updated_at' => '2026-04-24 10:04:00',
            ],
        ]);

        $metrics = app(BotPerformanceBreakdownService::class)->metricsData($bot);

        $this->assertSame(-0.32, round((float) $metrics['avg_raw_pnl_per_month'], 2));
        $this->assertSame(0.34, round((float) $metrics['max_drawdown'], 2));
        $this->assertSame(1, (int) $metrics['total_months']);
    }

    public function test_metrics_data_exposes_exact_trade_and_summary_values_for_bot_display(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'order_size' => 100,
        ]);

        DB::table('bot_positions')->insert([
            [
                'bot_id' => $bot->id,
                'side' => 'buy',
                'type' => 'long',
                'price_entry' => 50000,
                'price_exit' => 50050,
                'contracts' => 0.002,
                'pnl' => 0.014,
                'gross_pnl' => 0.014,
                'opening_data' => json_encode(['status' => 'open']),
                'closing_data' => json_encode(['status' => 'closed']),
                'is_manual_close' => false,
                'close_source' => 'bot_signal',
                'close_status' => 'synced',
                'close_requested_at' => '2026-04-20 08:00:00',
                'close_synced_at' => '2026-04-20 08:01:00',
                'created_at' => '2026-04-20 07:55:00',
                'updated_at' => '2026-04-20 08:01:00',
            ],
            [
                'bot_id' => $bot->id,
                'side' => 'buy',
                'type' => 'long',
                'price_entry' => 50100,
                'price_exit' => 50150,
                'contracts' => 0.002,
                'pnl' => 0.014,
                'gross_pnl' => 0.014,
                'opening_data' => json_encode(['status' => 'open']),
                'closing_data' => json_encode(['status' => 'closed']),
                'is_manual_close' => false,
                'close_source' => 'bot_signal',
                'close_status' => 'synced',
                'close_requested_at' => '2026-04-21 08:00:00',
                'close_synced_at' => '2026-04-21 08:01:00',
                'created_at' => '2026-04-21 07:55:00',
                'updated_at' => '2026-04-21 08:01:00',
            ],
            [
                'bot_id' => $bot->id,
                'side' => 'sell',
                'type' => 'short',
                'price_entry' => 50200,
                'price_exit' => 50300,
                'contracts' => 0.002,
                'pnl' => -0.239,
                'gross_pnl' => -0.239,
                'opening_data' => json_encode(['status' => 'open']),
                'closing_data' => json_encode(['status' => 'closed']),
                'is_manual_close' => true,
                'close_source' => 'manual_ui',
                'close_status' => 'synced',
                'close_requested_at' => '2026-04-22 08:00:00',
                'close_synced_at' => '2026-04-22 08:01:00',
                'created_at' => '2026-04-22 07:55:00',
                'updated_at' => '2026-04-22 08:01:00',
            ],
        ]);

        DB::table('bot_cumulative_pnls')->insert([
            [
                'bot_id' => $bot->id,
                'net_pnl' => 0.014,
                'net_pnl_percentage' => 0.014,
                'total_cumulative_pnl' => 0.014,
                'total_cumulative_pnl_percentage' => 0.014,
                'created_at' => '2026-04-20 08:01:00',
                'updated_at' => '2026-04-20 08:01:00',
            ],
            [
                'bot_id' => $bot->id,
                'net_pnl' => 0.014,
                'net_pnl_percentage' => 0.014,
                'total_cumulative_pnl' => 0.028,
                'total_cumulative_pnl_percentage' => 0.028,
                'created_at' => '2026-04-21 08:01:00',
                'updated_at' => '2026-04-21 08:01:00',
            ],
            [
                'bot_id' => $bot->id,
                'net_pnl' => -0.239,
                'net_pnl_percentage' => -0.239,
                'total_cumulative_pnl' => -0.211,
                'total_cumulative_pnl_percentage' => -0.211,
                'created_at' => '2026-04-22 08:01:00',
                'updated_at' => '2026-04-22 08:01:00',
            ],
        ]);

        $metrics = app(BotPerformanceBreakdownService::class)->metricsData($bot);

        $latestTrade = $metrics['trade_breakdown'][0];
        $middleTrade = $metrics['trade_breakdown'][1];

        $this->assertSame(-0.211, (float) $metrics['summary_cumulative_pnl']);
        $this->assertSame(3, (int) $metrics['summary_total_trades']);
        $this->assertSame(2, (int) $metrics['summary_total_wins']);
        $this->assertSame(1, (int) $metrics['summary_total_losses']);
        $this->assertEqualsWithDelta(66.666667, (float) $metrics['summary_win_rate'], 0.000001);

        $this->assertSame(-0.211, (float) $latestTrade['display_cumulative_pnl_usdt']);
        $this->assertSame(-0.239, (float) $latestTrade['cumulative_drawdown_usdt']);
        $this->assertSame(0.0, (float) $latestTrade['profit_at_new_peak_usdt']);
        $this->assertSame(0.014, (float) $middleTrade['profit_at_new_peak_usdt']);
        $this->assertSame(0.028, (float) $middleTrade['display_cumulative_pnl_usdt']);
    }

    public function test_metrics_data_does_not_count_unfinalized_manual_close_as_realized_trade(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'order_size' => 100,
            'cumulative_pnl' => 0,
        ]);

        DB::table('bot_positions')->insert([
            'bot_id' => $bot->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 50000,
            'price_exit' => null,
            'contracts' => 0.002,
            'pnl' => 7.5,
            'gross_pnl' => null,
            'opening_data' => json_encode(['status' => 'open']),
            'closing_data' => json_encode(['status' => 'close_requested']),
            'is_manual_close' => true,
            'close_source' => 'manual_ui',
            'close_status' => null,
            'close_requested_at' => '2026-05-01 12:00:00',
            'close_synced_at' => null,
            'created_at' => '2026-05-01 11:55:00',
            'updated_at' => '2026-05-01 12:00:00',
        ]);

        $metrics = app(BotPerformanceBreakdownService::class)->metricsData($bot);

        $this->assertSame(0, (int) $metrics['summary_total_trades']);
        $this->assertSame(0.0, (float) $metrics['summary_cumulative_pnl']);
        $this->assertSame([], $metrics['trade_breakdown']);
        $this->assertSame([], $metrics['monthly_breakdown']);
        $this->assertSame([], $metrics['yearly_breakdown']);
    }
}
