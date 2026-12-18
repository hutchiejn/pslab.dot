<?php

namespace Tests\Unit;

use App\Models\Script;
use App\Services\Trading\Contracts\FileParserInterface;
use App\Services\Trading\Contracts\MetricsCalculatorInterface;
use App\Services\Trading\DTOs\PerformanceMetrics;
use App\Services\Trading\DTOs\TradeDataCollection;
use App\Services\Trading\ScriptClassifierService;
use App\Services\Trading\ScriptMetricsUpdater;
use Illuminate\Http\UploadedFile;
use Mockery;
use Tests\TestCase;

class ScriptMetricsUpdaterTest extends TestCase
{
    #[\PHPUnit\Framework\Attributes\Test]
    public function it_persists_performance_without_overwriting_classifier_fields(): void
    {
        $parser = Mockery::mock(FileParserInterface::class);
        $calculator = Mockery::mock(MetricsCalculatorInterface::class);
        $classifier = Mockery::mock(ScriptClassifierService::class);

        $file = UploadedFile::fake()->create('metrics.xlsx');

        $trades = new TradeDataCollection();
        $parser->shouldReceive('parse')->once()->with($file)->andReturn($trades);

        $metrics = new PerformanceMetrics(
            strategyName: 'Test Strategy',
            sheetName: 'List of trades',
            rowsProcessed: 120,
            orderSize: 100.0,
            leverage: 2.0,
            positionSize: 200.0,
            usedNetPnlPercent: true,
            backtestFromDate: '2024-01-01',
            backtestToDate: '2025-01-01',
            totalTrades: 120,
            winningTrades: 70,
            losingTrades: 50,
            winRate: 58.33,
            avgTradeDuration: 2.5,
            longestHoldingDuration: 7,
            longestHoldingDurationRange: null,
            shortestHoldingDuration: 1,
            shortestHoldingDurationRange: null,
            totalProfit: 1234.56,
            profitAtNewPeakTotal: 1400.00,
            allTimeHighDate: null,
            avgRawPnlPerDay: 12.5,
            totalDays: 60,
            returnOnInitialCapital: 45.67,
            highestProfitAtNewPeak: 1400.00,
            highestProfitAtNewPeakDate: null,
            capitalNeeded: 1000.00,
            capitalBase: 1000.00,
            capitalBackup: 200.00,
            capitalBaseMultiplier: 1.0,
            capitalBackupPercent: 20.0,
            longestNoProfitStreak: 4,
            longestNoProfitStreakRange: null,
            longestProfitStreak: 8,
            longestProfitStreakRange: null,
            bestYear: 2024,
            bestYearTotal: 600.00,
            worstYear: 2025,
            worstYearTotal: 300.00,
            bestTrade: 100.00,
            bestTradeDate: null,
            worstTrade: -50.00,
            worstTradeDate: null,
            monthlyBreakdown: [],
            yearlyBreakdown: [],
            cumulativePnL: [],
            rawPnL: [],
            drawdownSeries: [],
            profitAtNewPeak: [],
            longestWinStreak: 5,
            longestLoseStreak: 3,
            maxDrawdown: 15.25,
            maxDrawdownDate: null,
            maxDrawdownPercent: 15.25
        );

        $calculator->shouldReceive('calculate')->once()->with($trades, Mockery::type(\App\Services\Trading\DTOs\AnalysisConfig::class))->andReturn($metrics);

        $classifier->shouldNotReceive('classifyFromMetrics');

        $script = new class extends Script
        {
            public array $updatedPayload = [];
            public bool $refreshCalled = false;

            public function update(array $attributes = [], array $options = [])
            {
                $this->updatedPayload = $attributes;
                return true;
            }

            public function refresh()
            {
                $this->refreshCalled = true;
                return $this;
            }
        };
        $script->timeframe = '1H';
        $script->order_size = 100.0;
        $script->leverage = 2.0;

        $updater = new ScriptMetricsUpdater($parser, $calculator, $classifier);
        $updater->updateMetricsFromFile($script, $file, 100.0, 2.0);

        $this->assertSame(120, $script->updatedPayload['total_trades']);
        $this->assertSame(58.33, $script->updatedPayload['win_rate']);
        $this->assertSame(45.67, $script->updatedPayload['return_on_initial_capital']);
        foreach (['pros', 'cons', 'who_its_for', 'not_for', 'marketplace_status', 'marketplace_card',
            'performance_profile', 'drawdown_tier', 'badges', 'marketplace_cta_copy', 'preset_warning_level'] as $field) {
            $this->assertArrayNotHasKey($field, $script->updatedPayload);
        }
        $this->assertTrue($script->refreshCalled);
    }
}
