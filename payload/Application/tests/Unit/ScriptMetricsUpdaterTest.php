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
    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function it_uses_the_app_classifier_service_when_persisting_classifier_fields(): void
    {
        $parser = Mockery::mock(FileParserInterface::class);
        $calculator = Mockery::mock(MetricsCalculatorInterface::class);
        $classifier = Mockery::mock(ScriptClassifierService::class);

        $tempPath = tempnam(sys_get_temp_dir(), 'script-metrics-updater');
        file_put_contents($tempPath, 'not-a-real-xlsx');
        $file = new UploadedFile($tempPath, 'metrics.xlsx', null, null, true);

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

        $classifierData = [
            'pros_cons' => [
                'pros' => ['Strong profit factor'],
                'cons' => ['Requires discipline and risk control'],
            ],
            'who_its_for' => ['Rule-based traders'],
            'not_for' => ['Conservative traders'],
            'marketplace_status' => 'Verified Core',
            'marketplace_card' => ['category' => 'Daily Swing / Position'],
            'performance_profile' => ['tag' => 'Balanced Positive Expectancy Profile'],
            'drawdown_tier' => ['tag' => 'Moderate Drawdown'],
            'badges' => ['PF-Good'],
            'marketplace_cta_copy' => 'Verified core preset for rule-based traders.',
            'preset_warning_level' => 'low',
        ];

        $classifier->shouldReceive('classifyFromMetrics')
            ->once()
            ->with(Mockery::on(function (array $payload): bool {
                return $payload['timeframe'] === '1H'
                    && $payload['win_rate_pct'] === 58.33
                    && $payload['total_return_pct'] === 45.67
                    && $payload['total_trades'] === 120
                    && $payload['backtest_start'] === '2024-01-01'
                    && $payload['backtest_end'] === '2025-01-01';
            }))
            ->andReturn($classifierData);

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

        $this->assertSame($classifierData['pros_cons']['pros'], $script->updatedPayload['pros']);
        $this->assertSame($classifierData['pros_cons']['cons'], $script->updatedPayload['cons']);
        $this->assertSame($classifierData['who_its_for'], $script->updatedPayload['who_its_for']);
        $this->assertSame($classifierData['not_for'], $script->updatedPayload['not_for']);
        $this->assertSame($classifierData['marketplace_status'], $script->updatedPayload['marketplace_status']);
        $this->assertSame($classifierData['marketplace_card'], $script->updatedPayload['marketplace_card']);
        $this->assertSame($classifierData['performance_profile'], $script->updatedPayload['performance_profile']);
        $this->assertSame($classifierData['drawdown_tier'], $script->updatedPayload['drawdown_tier']);
        $this->assertSame($classifierData['badges'], $script->updatedPayload['badges']);
        $this->assertSame($classifierData['marketplace_cta_copy'], $script->updatedPayload['marketplace_cta_copy']);
        $this->assertSame($classifierData['preset_warning_level'], $script->updatedPayload['preset_warning_level']);
        $this->assertTrue($script->refreshCalled);

        @unlink($tempPath);
    }
}
