<?php

namespace Tests\Unit;

use App\Services\Trading\DTOs\AnalysisConfig;
use App\Services\Trading\DTOs\TradeData;
use App\Services\Trading\DTOs\TradeDataCollection;
use App\Services\Trading\PerformanceMetricsCalculatorService;
use DateTime;
use Tests\TestCase;

class PerformanceMetricsCalculatorServiceTest extends TestCase
{
    #[\PHPUnit\Framework\Attributes\Test]
    public function it_keeps_exported_net_pnl_and_rounds_position_quantity_up_to_six_decimals(): void
    {
        $service = new PerformanceMetricsCalculatorService();
        $trades = new TradeDataCollection();

        $trades->add(new TradeData(
            date: new DateTime('2026-01-01 01:00:00'),
            profitLossPercent: 0.1,
            profitUsdt: null,
            isClosed: true,
            signal: 'Long',
            entryDate: new DateTime('2026-01-01 00:00:00'),
            exitDate: new DateTime('2026-01-01 01:00:00')
        ));

        $trades->setTradeBreakdown([
            [
                'trade_number' => 1,
                'direction' => 'Long',
                'entry' => [
                    'date' => '2026-01-01 00:00:00',
                    'signal' => 'Long',
                    'price' => 69940.46,
                ],
                'exit' => [
                    'date' => '2026-01-01 01:00:00',
                    'signal' => 'Close Long',
                    'price' => 70010.00,
                ],
                'position_size_qty' => null,
                'position_size_value' => null,
                'net_pnl_usdt' => null,
                'net_pnl_percent' => 0.1,
                'cumulative_pnl_usdt' => null,
                'cumulative_pnl_percent' => null,
            ],
        ]);

        $config = new AnalysisConfig(
            orderSize: 100.0,
            leverage: 1.0,
            onlyClosedTrades: true
        );

        $metrics = $service->calculate($trades, $config)->toArray();
        $trade = $metrics['trade_breakdown'][0];

        $this->assertSame(100.0, $metrics['position_size']);
        $this->assertSame(1, $metrics['winning_trades']);
        $this->assertSame(0, $metrics['losing_trades']);
        $this->assertEqualsWithDelta(0.1, $metrics['total_profit'], 0.000001);
        $this->assertEqualsWithDelta(0.00143, $trade['position_size_qty'], 0.000001);
        $this->assertEqualsWithDelta(100.0, $trade['position_size_value'], 0.000001);
        $this->assertEqualsWithDelta(0.1, $trade['net_pnl_percent'], 0.000001);
        $this->assertEqualsWithDelta(0.1, $trade['net_pnl_usdt'], 0.000001);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function analysis_config_rounds_position_size_up_to_two_decimals(): void
    {
        $config = new AnalysisConfig(
            orderSize: 10.001,
            leverage: 10.001,
            onlyClosedTrades: true
        );

        $this->assertEqualsWithDelta(100.03, $config->getPositionSize(), 0.000001);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function analysis_config_does_not_double_deduct_exported_fees(): void
    {
        $config = new AnalysisConfig(
            orderSize: 100.0,
            leverage: 1.0,
            onlyClosedTrades: true
        );

        $this->assertEqualsWithDelta(0.0, $config->getTotalFeePercent(), 0.000001);
        $this->assertEqualsWithDelta(0.0, $config->getEntryFeePercent(), 0.000001);
        $this->assertEqualsWithDelta(0.0, $config->getExitFeePercent(), 0.000001);
        $this->assertEqualsWithDelta(2.0, $config->adjustProfitLossPercent(2.0), 0.000001);
        $this->assertEqualsWithDelta(2.0, $config->calculateNetProfitLoss(2.0), 0.000001);
        $this->assertEqualsWithDelta(-2.0, $config->adjustProfitLossPercent(-2.0), 0.000001);
        $this->assertEqualsWithDelta(-2.0, $config->calculateNetProfitLoss(-2.0), 0.000001);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function it_preserves_excel_trade_breakdown_values_when_present(): void
    {
        $service = new PerformanceMetricsCalculatorService();
        $trades = new TradeDataCollection();

        $trades->add(new TradeData(
            date: new DateTime('2026-01-02 01:00:00'),
            profitLossPercent: 15.22,
            profitUsdt: null,
            isClosed: true,
            signal: 'Short',
            entryDate: new DateTime('2026-01-01 00:00:00'),
            exitDate: new DateTime('2026-01-02 01:00:00')
        ));

        $trades->setTradeBreakdown([
            [
                'trade_number' => 1,
                'direction' => 'Short',
                'entry' => [
                    'date' => '2026-01-01 00:00:00',
                    'signal' => 'Short',
                    'price' => 8729.9,
                ],
                'exit' => [
                    'date' => '2026-01-02 01:00:00',
                    'signal' => 'Short Exit',
                    'price' => 7383.7,
                ],
                'position_size_qty' => 1.145619,
                'position_size_value' => 10001.1393081,
                'net_pnl_usdt' => 1523.77,
                'net_pnl_percent' => 15.22,
                'cumulative_pnl_usdt' => 1523.77,
                'cumulative_pnl_percent' => 152.38,
            ],
        ]);

        $config = new AnalysisConfig(
            orderSize: 100.0,
            leverage: 1.0,
            onlyClosedTrades: true,
            preserveSourceTradeBreakdown: true
        );

        $metrics = $service->calculate($trades, $config)->toArray();
        $trade = $metrics['trade_breakdown'][0];

        $this->assertEqualsWithDelta(1.145619, $trade['position_size_qty'], 0.000001);
        $this->assertEqualsWithDelta(10001.1393081, $trade['position_size_value'], 0.000001);
        $this->assertEqualsWithDelta(1523.77, $trade['net_pnl_usdt'], 0.000001);
        $this->assertEqualsWithDelta(15.22, $trade['net_pnl_percent'], 0.000001);
        $this->assertEqualsWithDelta(1523.77, $trade['cumulative_pnl_usdt'], 0.000001);
        $this->assertEqualsWithDelta(152.38, $trade['cumulative_pnl_percent'], 0.000001);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function it_recalculates_trade_breakdown_values_for_custom_order_size_and_leverage(): void
    {
        $service = new PerformanceMetricsCalculatorService();
        $trades = new TradeDataCollection();

        $trades->add(new TradeData(
            date: new DateTime('2026-01-02 01:00:00'),
            profitLossPercent: 15.22,
            profitUsdt: null,
            isClosed: true,
            signal: 'Short',
            entryDate: new DateTime('2026-01-01 00:00:00'),
            exitDate: new DateTime('2026-01-02 01:00:00')
        ));

        $trades->setTradeBreakdown([
            [
                'trade_number' => 1,
                'direction' => 'Short',
                'entry' => [
                    'date' => '2026-01-01 00:00:00',
                    'signal' => 'Short',
                    'price' => 8729.9,
                ],
                'exit' => [
                    'date' => '2026-01-02 01:00:00',
                    'signal' => 'Short Exit',
                    'price' => 7383.7,
                ],
                'position_size_qty' => 1.145619,
                'position_size_value' => 10001.1393081,
                'net_pnl_usdt' => 1523.77,
                'net_pnl_percent' => 15.22,
                'cumulative_pnl_usdt' => 1523.77,
                'cumulative_pnl_percent' => 152.38,
            ],
        ]);

        $config = new AnalysisConfig(
            orderSize: 100.0,
            leverage: 1.0,
            onlyClosedTrades: true,
            preserveSourceTradeBreakdown: false
        );

        $metrics = $service->calculate($trades, $config)->toArray();
        $trade = $metrics['trade_breakdown'][0];

        $this->assertEqualsWithDelta(100.0, $trade['position_size_value'], 0.000001);
        $this->assertEqualsWithDelta(0.011456, $trade['position_size_qty'], 0.000001);
        $this->assertEqualsWithDelta(15.235964154262774, $trade['net_pnl_percent'], 0.000001);
        $this->assertEqualsWithDelta(15.235964154262774, $trade['net_pnl_usdt'], 0.000001);
        $this->assertEqualsWithDelta(15.235964154262774, $trade['cumulative_pnl_usdt'], 0.000001);
        $this->assertEqualsWithDelta(15.235964154262774, $trade['cumulative_pnl_percent'], 0.000001);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function it_restores_the_exact_original_pnl_when_recalculated_back_to_the_original_settings(): void
    {
        $service = new PerformanceMetricsCalculatorService();
        $trades = new TradeDataCollection();

        $trades->add(new TradeData(
            date: new DateTime('2026-01-02 01:00:00'),
            profitLossPercent: 9.24,
            profitUsdt: null,
            isClosed: true,
            signal: 'Long',
            entryDate: new DateTime('2026-01-01 00:00:00'),
            exitDate: new DateTime('2026-01-02 01:00:00')
        ));

        $trades->setTradeBreakdown([
            [
                'trade_number' => 1,
                'direction' => 'Long',
                'entry' => [
                    'date' => '2026-01-01 00:00:00',
                    'signal' => 'Long',
                    'price' => 50000.0,
                ],
                'exit' => [
                    'date' => '2026-01-02 01:00:00',
                    'signal' => 'Long Exit',
                    'price' => 54619.0,
                ],
                'position_size_qty' => 0.1,
                'position_size_value' => 5000.0,
                'net_pnl_usdt' => 461.87,
                'net_pnl_percent' => 9.24,
                'cumulative_pnl_usdt' => 461.87,
                'cumulative_pnl_percent' => 46.187,
            ],
        ]);

        $config = new AnalysisConfig(
            orderSize: 1000.0,
            leverage: 5.0,
            onlyClosedTrades: true,
            preserveSourceTradeBreakdown: false
        );

        $metrics = $service->calculate($trades, $config)->toArray();
        $trade = $metrics['trade_breakdown'][0];

        $this->assertEqualsWithDelta(5000.0, $trade['position_size_value'], 0.000001);
        $this->assertEqualsWithDelta(461.87, $trade['net_pnl_usdt'], 0.000001);
        $this->assertEqualsWithDelta(461.87, $trade['cumulative_pnl_usdt'], 0.000001);
    }
}
