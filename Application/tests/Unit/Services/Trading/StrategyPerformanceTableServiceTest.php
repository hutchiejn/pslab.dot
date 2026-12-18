<?php

namespace Tests\Unit\Services\Trading;

use App\Models\Script;
use App\Models\Bot;
use App\Models\Plan;
use App\Services\Trading\DTOs\TradeData;
use App\Services\Trading\DTOs\TradeDataCollection;
use App\Services\Trading\ExcelFileParserService;
use App\Services\Trading\PerformanceMetricsCalculatorService;
use App\Services\Trading\ScriptUploadFileResolver;
use App\Services\Trading\StrategyPerformanceTableService;
use App\Services\TradingBots\PublicBotPerformanceService;
use DateTime;
use Illuminate\Http\UploadedFile;
use Mockery;
use Tests\TestCase;

class StrategyPerformanceTableServiceTest extends TestCase
{
    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function combined_capital_matches_the_old_standalone_result_for_a_single_strategy(): void
    {
        $summary = $this->makeService()->summarizeMergedPortfolio([
            $this->makeContext(1, 'Strategy 1', '1h', 100.0, 1.0, [
                ['entry' => '2026-01-01 00:00:00', 'exit' => '2026-01-01 12:00:00', 'profit_loss_percent' => 10.0],
                ['entry' => '2026-01-02 00:00:00', 'exit' => '2026-01-02 12:00:00', 'profit_loss_percent' => -5.0],
            ]),
        ]);

        $this->assertEqualsWithDelta(170.0, $summary['combined_capital_needed'], 0.000001);
        $this->assertEqualsWithDelta(-5.0, $summary['overall_drawdown'], 0.000001);
        $this->assertEqualsWithDelta(5.0, $summary['overall_pnl'], 0.000001);
        $this->assertEqualsWithDelta(2.0, $summary['overall_profit_factor'], 0.000001);
        $this->assertSame(2, $summary['overall_trades']);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function combined_capital_uses_one_portfolio_drawdown_buffer_for_offsetting_strategies(): void
    {
        $summary = $this->makeService()->summarizeMergedPortfolio([
            $this->makeContext(1, 'Strategy 1', '1h', 100.0, 1.0, [
                ['entry' => '2026-01-01 00:00:00', 'exit' => '2026-01-01 12:00:00', 'profit_loss_percent' => 50.0],
                ['entry' => '2026-01-02 00:00:00', 'exit' => '2026-01-02 12:00:00', 'profit_loss_percent' => -40.0],
            ]),
            $this->makeContext(2, 'Strategy 2', '4h', 200.0, 2.0, [
                ['entry' => '2026-01-01 06:00:00', 'exit' => '2026-01-01 18:00:00', 'profit_loss_percent' => -2.5],
                ['entry' => '2026-01-02 06:00:00', 'exit' => '2026-01-02 18:00:00', 'profit_loss_percent' => 5.0],
            ]),
        ]);

        $this->assertEqualsWithDelta(545.0, $summary['combined_capital_needed'], 0.000001);
        $this->assertEqualsWithDelta(-20.0, $summary['overall_drawdown'], 0.000001);
        $this->assertEqualsWithDelta(20.0, $summary['overall_pnl'], 0.000001);
        $this->assertLessThan(575.0, $summary['combined_capital_needed']);
        $this->assertSame(4, $summary['overall_trades']);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function workbook_portfolio_payload_groups_monthly_results_by_exit_month_and_keeps_matrix_totals_in_sync(): void
    {
        $analytics = $this->makeService()->buildPortfolioAnalyticsFromContexts([
            $this->makeContext(1, 'BTC Trend', '1h', 100.0, 2.0, [
                ['trade_number' => 1, 'entry' => '2026-01-31 10:00:00', 'exit' => '2026-02-01 10:00:00', 'profit_loss_percent' => 10.0, 'direction' => 'Long'],
                ['trade_number' => 2, 'entry' => '2026-02-10 10:00:00', 'exit' => '2026-02-12 10:00:00', 'profit_loss_percent' => -5.0, 'direction' => 'Long'],
            ]),
            $this->makeContext(2, 'ETH Mean Revert', '4h', 200.0, 1.0, [
                ['trade_number' => 1, 'entry' => '2026-02-01 08:00:00', 'exit' => '2026-02-03 09:00:00', 'profit_loss_percent' => 5.0, 'direction' => 'Short'],
                ['trade_number' => 2, 'entry' => '2026-03-01 08:00:00', 'exit' => '2026-03-04 09:00:00', 'profit_loss_percent' => -2.5, 'direction' => 'Short'],
            ]),
        ]);

        $selected = $analytics['portfolio']['modes']['selected'];
        $overview = $selected['overview'];
        $monthly = $selected['merged_monthly_breakdown'];
        $matrix = $selected['by_strategy_monthly_matrix'];
        $timeline = $selected['trade_timeline'];

        $this->assertSame(4, $overview['total_trades_merged']);
        $this->assertEqualsWithDelta(50.0, $overview['win_rate'], 0.000001);
        $this->assertSame('2026-01-31 10:00:00', $overview['trading_range_start']);
        $this->assertSame('2026-03-04 09:00:00', $overview['trading_range_end']);
        $this->assertEqualsWithDelta(20.0, $overview['max_winning_trade'], 0.000001);
        $this->assertEqualsWithDelta(-10.0, $overview['max_losing_trade'], 0.000001);
        $this->assertEqualsWithDelta(-15.0, $overview['max_closed_trade_drawdown'], 0.000001);
        $this->assertSame('2026-02', $monthly[0]['month']);
        $this->assertSame('2026-03', $monthly[1]['month']);
        $this->assertEqualsWithDelta(20.0, $monthly[0]['pnl'], 0.000001);
        $this->assertEqualsWithDelta(15.0, $monthly[1]['cumulative_pnl'], 0.000001);
        $this->assertEqualsWithDelta($monthly[0]['pnl'], $matrix['rows'][0]['total'], 0.000001);
        $this->assertEqualsWithDelta($monthly[1]['pnl'], $matrix['rows'][1]['total'], 0.000001);
        $this->assertSame('BTC Trend', $timeline[0]['strategy_name']);
        $this->assertSame('ETH Mean Revert', $timeline[1]['strategy_name']);
        $this->assertSame('2026-02-01 10:00:00', $timeline[0]['exit_time']);
        $this->assertSame('2026-02-03 09:00:00', $timeline[1]['exit_time']);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function normalized_mode_rescales_each_strategy_to_one_thousand_and_uses_open_count_for_exposure(): void
    {
        $analytics = $this->makeService()->buildPortfolioAnalyticsFromContexts([
            $this->makeContext(1, 'BTC Trend', '1h', 100.0, 2.0, [
                ['trade_number' => 1, 'entry' => '2026-02-01 08:00:00', 'exit' => '2026-02-03 08:00:00', 'profit_loss_percent' => 10.0, 'direction' => 'Long'],
            ]),
            $this->makeContext(2, 'ETH Mean Revert', '4h', 200.0, 1.0, [
                ['trade_number' => 1, 'entry' => '2026-02-01 09:00:00', 'exit' => '2026-02-04 08:00:00', 'profit_loss_percent' => -5.0, 'direction' => 'Short'],
            ]),
        ]);

        $selected = $analytics['portfolio']['modes']['selected'];
        $normalized = $analytics['portfolio']['modes']['normalized_1000'];

        $this->assertEqualsWithDelta(20.0, $selected['overview']['max_winning_trade'], 0.000001);
        $this->assertEqualsWithDelta(200.0, $normalized['overview']['max_winning_trade'], 0.000001);
        $this->assertEqualsWithDelta(-50.0, $normalized['overview']['max_losing_trade'], 0.000001);
        $this->assertSame(2, $normalized['portfolio_exposure']['max_simultaneous_open_strategies']);
        $this->assertEqualsWithDelta(2000.0, $normalized['portfolio_exposure']['max_simultaneous_notional'], 0.000001);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function workbook_monthly_views_include_uploaded_settings_and_normalized_variants(): void
    {
        $analytics = $this->makeService()->buildPortfolioAnalyticsFromContexts([
            $this->makeContext(1, 'BTC Trend', '1h', 500.0, 2.0, [
                ['trade_number' => 1, 'entry' => '2026-02-01 08:00:00', 'exit' => '2026-02-03 08:00:00', 'profit_loss_percent' => 10.0, 'direction' => 'Long'],
            ], 100.0, 'BTCUSDT.P', 'BINANCE'),
            $this->makeContext(2, 'ETH Mean Revert', '4h', 300.0, 1.0, [
                ['trade_number' => 1, 'entry' => '2026-02-01 09:00:00', 'exit' => '2026-02-04 08:00:00', 'profit_loss_percent' => -5.0, 'direction' => 'Short'],
            ], 200.0, 'ETHUSDT.P', 'BYBIT'),
        ]);

        $monthlyViews = $analytics['portfolio']['monthly_views'];
        $actualUploaded = $monthlyViews['views']['actual_uploaded'];
        $normalized = $monthlyViews['views']['normalized_1000'];

        $this->assertSame('actual_uploaded', $monthlyViews['default_view']);
        $this->assertSame('BINANCE:BTCUSDT.P', $actualUploaded['by_strategy_monthly_matrix']['columns'][0]['workbook_label']);
        $this->assertSame('BYBIT:ETHUSDT.P', $actualUploaded['by_strategy_monthly_matrix']['columns'][1]['workbook_label']);
        $this->assertSame(1000.0, $normalized['applied_order_size']);
        $this->assertEqualsWithDelta(20.0, $actualUploaded['by_strategy_monthly_matrix']['rows'][0]['values'][1], 0.000001);
        $this->assertEqualsWithDelta(-10.0, $actualUploaded['by_strategy_monthly_matrix']['rows'][0]['values'][2], 0.000001);
        $this->assertEqualsWithDelta(10.0, $actualUploaded['by_strategy_monthly_matrix']['rows'][0]['total'], 0.000001);
        $this->assertEqualsWithDelta(150.0, $normalized['by_strategy_monthly_matrix']['rows'][0]['total'], 0.000001);
        $this->assertEqualsWithDelta(
            $actualUploaded['by_strategy_monthly_matrix']['rows'][0]['total'],
            $actualUploaded['merged_monthly_breakdown'][0]['pnl'],
            0.000001
        );
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function margin_scenarios_use_exposure_plus_closed_trade_drawdown_buffer(): void
    {
        $analytics = $this->makeService()->buildPortfolioAnalyticsFromContexts([
            $this->makeContext(1, 'BTC Trend', '1h', 100.0, 2.0, [
                ['trade_number' => 1, 'entry' => '2026-02-01 08:00:00', 'exit' => '2026-02-03 08:00:00', 'profit_loss_percent' => 10.0, 'direction' => 'Long'],
            ]),
            $this->makeContext(2, 'ETH Mean Revert', '4h', 200.0, 1.0, [
                ['trade_number' => 1, 'entry' => '2026-02-01 09:00:00', 'exit' => '2026-02-04 08:00:00', 'profit_loss_percent' => -5.0, 'direction' => 'Short'],
            ]),
        ]);

        $normalizedMarginScenarios = $analytics['portfolio']['modes']['normalized_1000']['margin_scenarios'];

        $this->assertEqualsWithDelta(400.0, $normalizedMarginScenarios[0]['opening_margin_needed'], 0.000001);
        $this->assertEqualsWithDelta(450.0, $normalizedMarginScenarios[0]['opening_margin_plus_closed_dd'], 0.000001);
        $this->assertEqualsWithDelta(200.0, $normalizedMarginScenarios[1]['opening_margin_needed'], 0.000001);
        $this->assertEqualsWithDelta(250.0, $normalizedMarginScenarios[1]['opening_margin_plus_closed_dd'], 0.000001);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function dashboard_payload_reuses_a_single_parse_result_for_rows_and_portfolio(): void
    {
        $tempPath = tempnam(sys_get_temp_dir(), 'strategy-performance-dashboard');
        file_put_contents($tempPath, 'placeholder');

        $fileResolver = Mockery::mock(ScriptUploadFileResolver::class);
        $fileResolver->shouldReceive('createTemporaryUploadFile')
            ->once()
            ->andReturn(new UploadedFile($tempPath, 'strategy.xlsx', null, null, true));

        $parser = Mockery::mock(ExcelFileParserService::class);
        $parser->shouldReceive('parse')
            ->once()
            ->with(Mockery::type(UploadedFile::class))
            ->andReturn($this->makeTrades(100.0, 1.0, [
                ['trade_number' => 1, 'entry' => '2026-01-01 00:00:00', 'exit' => '2026-01-01 12:00:00', 'profit_loss_percent' => 10.0, 'direction' => 'Long'],
                ['trade_number' => 2, 'entry' => '2026-01-02 00:00:00', 'exit' => '2026-01-02 12:00:00', 'profit_loss_percent' => -5.0, 'direction' => 'Long'],
            ]));

        $script = new Script();
        $script->id = 1;
        $script->name = 'BTC Trend';
        $script->slug = 'btc-trend';
        $script->timeframe = '1h';
        $script->order_size = 100.0;
        $script->leverage = 1.0;
        $script->upload_path = 'uploads/strategy.xlsx';

        $service = new StrategyPerformanceTableService(
            $parser,
            new PerformanceMetricsCalculatorService(),
            $fileResolver,
            Mockery::mock(PublicBotPerformanceService::class)
        );

        $payload = $service->buildDashboardPayload(
            [['id' => 1, 'order_size' => 100.0]],
            collect([$script->id => $script])
        );

        $this->assertSame('ready', $payload['rows'][1]['status']);
        $this->assertEqualsWithDelta(5.0, $payload['rows'][1]['pnl'], 0.000001);
        $this->assertSame(2, $payload['rows'][1]['trades']);
        $this->assertEqualsWithDelta(5.0, $payload['summary']['overall_pnl'], 0.000001);
        $this->assertCount(2, $payload['portfolio']['modes']['selected']['trade_timeline']);

        @unlink($tempPath);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function dashboard_payload_uses_the_global_order_size_for_normalized_mode(): void
    {
        $tempPath = tempnam(sys_get_temp_dir(), 'strategy-performance-normalized');
        file_put_contents($tempPath, 'placeholder');

        $fileResolver = Mockery::mock(ScriptUploadFileResolver::class);
        $fileResolver->shouldReceive('createTemporaryUploadFile')
            ->once()
            ->andReturn(new UploadedFile($tempPath, 'strategy.xlsx', null, null, true));

        $parser = Mockery::mock(ExcelFileParserService::class);
        $parser->shouldReceive('parse')
            ->once()
            ->with(Mockery::type(UploadedFile::class))
            ->andReturn($this->makeTrades(100.0, 2.0, [
                ['trade_number' => 1, 'entry' => '2026-01-01 00:00:00', 'exit' => '2026-01-01 12:00:00', 'profit_loss_percent' => 10.0, 'direction' => 'Long'],
            ]));

        $script = new Script();
        $script->id = 3;
        $script->name = 'Normalized Strategy';
        $script->slug = 'normalized-strategy';
        $script->timeframe = '1h';
        $script->order_size = 100.0;
        $script->leverage = 2.0;
        $script->upload_path = 'uploads/normalized.xlsx';

        $service = new StrategyPerformanceTableService(
            $parser,
            new PerformanceMetricsCalculatorService(),
            $fileResolver,
            Mockery::mock(PublicBotPerformanceService::class)
        );

        $payload = $service->buildDashboardPayload(
            [['id' => 3, 'order_size' => 100.0]],
            collect([$script->id => $script]),
            [],
            null,
            null,
            null,
            777.0
        );

        $normalized = $payload['portfolio']['modes']['normalized_1000'];

        $this->assertEqualsWithDelta(155.4, $normalized['overview']['max_winning_trade'], 0.000001);
        $this->assertEqualsWithDelta(777.0, $normalized['portfolio_exposure']['max_simultaneous_notional'], 0.000001);
        $this->assertEqualsWithDelta(1554.0, $normalized['trade_timeline'][0]['entry_value_actual'], 0.000001);

        @unlink($tempPath);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function dashboard_payload_falls_back_to_saved_summary_when_parsing_fails_and_keeps_portfolio_trade_sections_empty(): void
    {
        $tempPath = tempnam(sys_get_temp_dir(), 'strategy-performance-fallback');
        file_put_contents($tempPath, 'placeholder');

        $fileResolver = Mockery::mock(ScriptUploadFileResolver::class);
        $fileResolver->shouldReceive('createTemporaryUploadFile')
            ->once()
            ->andReturn(new UploadedFile($tempPath, 'strategy.xlsx', null, null, true));

        $parser = Mockery::mock(ExcelFileParserService::class);
        $parser->shouldReceive('parse')
            ->once()
            ->with(Mockery::type(UploadedFile::class))
            ->andThrow(new \RuntimeException('Parser failed'));

        $script = new Script();
        $script->id = 2;
        $script->name = 'Fallback Strategy';
        $script->slug = 'fallback-strategy';
        $script->timeframe = '4h';
        $script->order_size = 100.0;
        $script->leverage = 2.0;
        $script->upload_path = 'uploads/fallback.xlsx';
        $script->overall_profit = 120.0;
        $script->average_profit = 10.0;
        $script->win_rate = 60.0;
        $script->profit_factor = 1.8;
        $script->max_drawdown_percent = 12.0;
        $script->total_trades = 12;
        $script->backtest_start = '2025-01-01';
        $script->backtest_end = '2025-12-31';

        $service = new StrategyPerformanceTableService(
            $parser,
            new PerformanceMetricsCalculatorService(),
            $fileResolver,
            Mockery::mock(PublicBotPerformanceService::class)
        );

        $payload = $service->buildDashboardPayload(
            [['id' => 2, 'order_size' => 100.0]],
            collect([$script->id => $script])
        );

        $this->assertSame('fallback', $payload['rows'][2]['status']);
        $this->assertEqualsWithDelta(120.0, $payload['rows'][2]['pnl'], 0.000001);
        $this->assertSame(12, $payload['rows'][2]['trades']);
        $this->assertSame([], $payload['portfolio']['modes']['selected']['trade_timeline']);
        $this->assertSame([], $payload['portfolio']['modes']['selected']['merged_monthly_breakdown']);

        @unlink($tempPath);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function dashboard_payload_uses_public_marketplace_bot_history_without_parsing_a_script_workbook(): void
    {
        $bot = new Bot();
        $bot->id = 42;
        $bot->name = 'Private Name';
        $bot->public_title = 'BTC Marketplace Bot';
        $bot->public_slug = 'btc-marketplace-bot';
        $bot->symbol = 'BTCUSDT';
        $bot->bot_type = 'reversal';
        $bot->order_size = 100.0;
        $bot->leverage = 2;

        $publicPerformance = Mockery::mock(PublicBotPerformanceService::class);
        $publicPerformance->shouldReceive('data')
            ->once()
            ->with($bot)
            ->andReturn([
                'trade_breakdown' => [[
                    'trade_number' => 1,
                    'direction' => 'Long',
                    'entry' => [
                        'date' => '2026-01-01 00:00:00',
                        'signal' => 'Long Entry',
                        'price' => 100.0,
                    ],
                    'exit' => [
                        'date' => '2026-01-02 00:00:00',
                        'signal' => 'Long Exit',
                        'price' => 110.0,
                    ],
                    'position_size_qty' => 2.0,
                    'position_size_value' => 200.0,
                    'net_pnl_usdt' => 20.0,
                ]],
            ]);

        $service = new StrategyPerformanceTableService(
            Mockery::mock(ExcelFileParserService::class),
            new PerformanceMetricsCalculatorService(),
            Mockery::mock(ScriptUploadFileResolver::class),
            $publicPerformance
        );

        $plan = new Plan();
        $plan->id = 7;
        $plan->name = 'Marketplace Plan';
        $plan->interval = Plan::INTERVAL_MONTHLY;
        $plan->price = 5.0;

        $payload = $service->buildDashboardPayload(
            [['id' => 42, 'order_size' => 50.0]],
            collect([$bot->id => $bot]),
            [$plan],
            null,
            null,
            7,
            null,
            [42 => [7]]
        );

        $this->assertSame('BTC Marketplace Bot', $payload['rows'][42]['name']);
        $this->assertSame('BTCUSDT', $payload['rows'][42]['symbol']);
        $this->assertSame('ready', $payload['rows'][42]['status']);
        $this->assertEqualsWithDelta(10.0, $payload['rows'][42]['pnl'], 0.000001);
        $this->assertSame(1, $payload['rows'][42]['trades']);
        $this->assertCount(1, $payload['portfolio']['modes']['selected']['trade_timeline']);
        $this->assertEqualsWithDelta(10.0, $payload['summary']['plan_comparison'][0]['overall_pnl'], 0.000001);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function public_bot_analyzer_rescales_marketplace_history_with_the_requested_margin_and_leverage(): void
    {
        $bot = new Bot();
        $bot->id = 84;

        $publicPerformance = Mockery::mock(PublicBotPerformanceService::class);
        $publicPerformance->shouldReceive('data')
            ->once()
            ->with($bot)
            ->andReturn([
                'trade_breakdown' => [
                    [
                        'trade_number' => 1,
                        'direction' => 'Long',
                        'entry' => ['date' => '2026-01-01 00:00:00', 'price' => 100.0],
                        'exit' => ['date' => '2026-01-02 00:00:00', 'price' => 110.0],
                        'position_size_value' => 200.0,
                        'net_pnl_usdt' => 20.0,
                    ],
                    [
                        'trade_number' => 2,
                        'direction' => 'Long',
                        'entry' => ['date' => '2026-01-03 00:00:00', 'price' => 110.0],
                        'exit' => ['date' => '2026-01-04 00:00:00', 'price' => 104.5],
                        'position_size_value' => 200.0,
                        'net_pnl_usdt' => -10.0,
                    ],
                ],
            ]);

        $service = new StrategyPerformanceTableService(
            Mockery::mock(ExcelFileParserService::class),
            new PerformanceMetricsCalculatorService(),
            Mockery::mock(ScriptUploadFileResolver::class),
            $publicPerformance
        );

        $result = $service->calculatePublicBotMetrics($bot, 50.0, 4.0);

        $this->assertSame(200.0, $result['config']['position_size']);
        $this->assertEqualsWithDelta(10.0, $result['metrics']['total_profit'], 0.000001);
        $this->assertEqualsWithDelta(2.0, $result['metrics']['profit_factor'], 0.000001);
        $this->assertSame(2, $result['metrics']['total_trades']);
        $this->assertEqualsWithDelta(50.0, $result['metrics']['win_rate'], 0.000001);
    }

    private function makeService(): StrategyPerformanceTableService
    {
        return new StrategyPerformanceTableService(
            new ExcelFileParserService(),
            new PerformanceMetricsCalculatorService(),
            new ScriptUploadFileResolver(),
            Mockery::mock(PublicBotPerformanceService::class)
        );
    }

    private function makeTrades(float $orderSize, float $leverage, array $rows): TradeDataCollection
    {
        $trades = new TradeDataCollection();
        $tradeBreakdown = [];
        $positionSizeValue = round($orderSize * $leverage, 2);

        foreach ($rows as $index => $row) {
            $entryDate = new DateTime($row['entry']);
            $exitDate = new DateTime($row['exit']);
            $profitLossPercent = (float) $row['profit_loss_percent'];
            $netPnlUsdt = $positionSizeValue * ($profitLossPercent / 100.0);
            $tradeNumber = $row['trade_number'] ?? ($index + 1);
            $direction = $row['direction'] ?? null;

            $trades->add(new TradeData(
                date: clone $exitDate,
                profitLossPercent: $profitLossPercent,
                profitUsdt: $netPnlUsdt,
                isClosed: true,
                signal: $direction,
                entryDate: clone $entryDate,
                exitDate: clone $exitDate
            ));

            $tradeBreakdown[] = [
                'trade_number' => $tradeNumber,
                'direction' => $direction,
                'entry' => [
                    'date' => $entryDate->format('Y-m-d H:i:s'),
                    'signal' => $direction,
                ],
                'exit' => [
                    'date' => $exitDate->format('Y-m-d H:i:s'),
                    'signal' => $direction,
                ],
                'position_size_value' => $positionSizeValue,
                'net_pnl_usdt' => $netPnlUsdt,
                'net_pnl_percent' => $profitLossPercent,
            ];
        }

        $trades->setTradeBreakdown($tradeBreakdown);

        return $trades;
    }

    private function makeContext(
        int $strategyId,
        string $strategyName,
        string $timeframe,
        float $orderSize,
        float $leverage,
        array $rows,
        ?float $sourceOrderSize = null,
        ?string $instrument = null,
        ?string $marketLabel = null
    ): array {
        $trades = $this->makeTrades($orderSize, $leverage, $rows);
        $sourceOrderSize = $sourceOrderSize ?? $orderSize;

        return [
            'strategy_id' => $strategyId,
            'strategy_name' => $strategyName,
            'symbol' => $instrument ?? $strategyName,
            'instrument' => $instrument,
            'market_label' => $marketLabel,
            'timeframe' => $timeframe,
            'selected_order_size' => $orderSize,
            'source_order_size' => $sourceOrderSize,
            'leverage' => $leverage,
            'trades' => $trades,
            'trade_breakdown' => $trades->getTradeBreakdown(),
        ];
    }
}
