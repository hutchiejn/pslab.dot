<?php

namespace Tests\Feature\TradingBots;

use App\Models\BotImportedTrade;
use App\Services\TradingBots\TradingViewBotHistoryImportService;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

class TradingViewImportPerformanceSnapshotTest extends TestCase
{
    use UsesMinimalTradingBotSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bootMinimalTradingBotSchema();
    }

    public function test_imported_history_snapshot_calculates_admin_verification_metrics(): void
    {
        $exchange = $this->createExchange(['name' => 'Binance Futures']);
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);

        $bot = $this->createBot($user, $account, [
            'name' => 'TradingView Metrics Bot',
            'symbol' => 'BTCUSDT',
            'order_size' => 1000,
            'is_public' => true,
            'public_slug' => 'tradingview-metrics-bot',
        ]);

        $this->insertImportedTrade(
            $bot->id,
            '1',
            'long',
            '2026-01-01 00:00:00',
            '2026-01-02 00:00:00',
            100
        );

        $this->insertImportedTrade(
            $bot->id,
            '2',
            'short',
            '2026-01-03 00:00:00',
            '2026-01-05 00:00:00',
            -40
        );

        $this->insertImportedTrade(
            $bot->id,
            '3',
            'long',
            '2026-01-06 00:00:00',
            '2026-01-07 00:00:00',
            50
        );

        $this->insertImportedTrade(
            $bot->id,
            '4',
            'short',
            '2026-01-08 00:00:00',
            '2026-01-09 00:00:00',
            -10
        );

        $snapshot = app(TradingViewBotHistoryImportService::class)
            ->performanceSnapshot($bot);

        $this->assertTrue($snapshot['has_data']);
        $this->assertSame(4, $snapshot['total_trades']);
        $this->assertSame(2, $snapshot['wins']);
        $this->assertSame(2, $snapshot['losses']);
        $this->assertSame(0, $snapshot['breakeven']);
        $this->assertSame(50.0, $snapshot['win_rate']);
        $this->assertSame(100.0, $snapshot['total_pnl_usdt']);
        $this->assertSame(25.0, $snapshot['average_trade_pnl_usdt']);
        $this->assertSame(3.0, $snapshot['profit_factor']);
        $this->assertFalse($snapshot['profit_factor_infinite']);
        $this->assertSame(40.0, $snapshot['max_drawdown_usdt']);
        $this->assertSame(4.0, $snapshot['max_drawdown_percent']);
        $this->assertSame(100.0, $snapshot['best_trade_usdt']);
        $this->assertSame(-40.0, $snapshot['worst_trade_usdt']);

        $this->assertCount(4, $snapshot['preview_trades']);

        // Admin preview is newest imported trade first.
        $this->assertSame(
            '4',
            $snapshot['preview_trades'][0]['source_trade_number']
        );
        $this->assertSame(
            '1',
            $snapshot['preview_trades'][3]['source_trade_number']
        );
    }

    public function test_admin_public_bot_edit_wires_snapshot_to_metrics_partial(): void
    {
        $controller = file_get_contents(
            app_path('Http/Controllers/Admin/TradingBotController.php')
        );

        $view = file_get_contents(
            resource_path('views/admin/bots/public-edit.blade.php')
        );

        $partial = file_get_contents(
            resource_path(
                'views/admin/bots/partials/tradingview-import-performance.blade.php'
            )
        );

        $this->assertStringContainsString(
            '$tradingViewPerformance = $historyImporter->performanceSnapshot($bot);',
            $controller
        );

        $this->assertStringContainsString(
            'admin.bots.partials.tradingview-import-performance',
            $view
        );

        foreach ([
            'Calculated TradingView Performance Metrics',
            'Total Trades',
            'Wins',
            'Losses',
            'Win Rate',
            'Net P&L',
            'Profit Factor',
            'Max Drawdown',
            'Avg Trade Duration',
            'Highest Holding Position',
            'Best Trade',
            'Worst Trade',
            'Imported TradingView Positions',
        ] as $label) {
            $this->assertStringContainsString($label, $partial);
        }
    }

    private function insertImportedTrade(
        int $botId,
        string $tradeNumber,
        string $direction,
        string $entryAt,
        string $exitAt,
        float $pnl
    ): void {
        BotImportedTrade::query()->create([
            'bot_id' => $botId,
            'source' => BotImportedTrade::SOURCE_TRADINGVIEW,
            'source_trade_number' => $tradeNumber,
            'direction' => $direction,
            'entry_at' => $entryAt,
            'exit_at' => $exitAt,
            'entry_signal' => ucfirst($direction),
            'exit_signal' => ucfirst($direction) . ' Exit',
            'entry_price' => 100,
            'exit_price' => 110,
            'position_size_qty' => 1,
            'position_size_value' => 1000,
            'net_pnl_usdt' => $pnl,
            'net_pnl_percent' => $pnl / 10,
            'source_file_name' => 'sample.xlsx',
            'source_file_hash' => str_repeat('a', 64),
            'source_symbol' => 'BINANCE:BTCUSDT.P',
            'imported_by_admin_id' => null,
        ]);
    }
}