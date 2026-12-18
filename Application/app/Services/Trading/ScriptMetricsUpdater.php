<?php

namespace App\Services\Trading;

use App\Models\Script;
use App\Services\Trading\Contracts\FileParserInterface;
use App\Services\Trading\Contracts\MetricsCalculatorInterface;
use App\Services\Trading\DTOs\AnalysisConfig;
use Illuminate\Http\UploadedFile;

/**
 * Service to calculate and update script performance metrics from Excel file
 */
class ScriptMetricsUpdater
{
    public const DEFAULT_PERFORMANCE_SCHEMA_VERSION = 3;

    public function __construct(
        private FileParserInterface $parser,
        private MetricsCalculatorInterface $calculator,
        private ScriptClassifierService $classifier
    ) {}

    /**
     * Calculate metrics from file WITHOUT saving to database
     * Used for user-initiated recalculations with custom parameters
     * 
     * @param Script $script
     * @param UploadedFile $file
     * @param float $orderSize
     * @param float $leverage
     * @return array
     */
    public function calculateMetricsOnly(Script $script, UploadedFile $file, float $orderSize, float $leverage): array
    {
        // Parse the Excel file
        $trades = $this->parser->parse($file);
        
        // Create analysis config with USER-PROVIDED parameters
        $config = new AnalysisConfig(
            orderSize: $orderSize,
            leverage: $leverage,
            onlyClosedTrades: true,
            preserveSourceTradeBreakdown: false
        );
        
        // Calculate performance metrics
        $metrics = $this->calculator->calculate($trades, $config);
        
        // Extract profit factor and max drawdown directly from Excel file
        $profitFactor = $this->extractProfitFactorFromExcel($file);
        $maxDrawdownPercent = $this->extractMaxDrawdownPercentFromExcel($file);
        
        // Convert metrics to array and add extracted values
        $metricsArray = $metrics->toArray();
        if ($profitFactor !== null) {
            $metricsArray['profit_factor'] = $profitFactor;
        }
        if ($maxDrawdownPercent !== null) {
            $metricsArray['max_drawdown_percent'] = $maxDrawdownPercent;
        }
        
        // Prepare full performance data
        $defaultPerformance = [
            'metrics' => $metricsArray,
            'config' => [
                'default_performance_version' => self::DEFAULT_PERFORMANCE_SCHEMA_VERSION,
                'order_size' => $config->orderSize,
                'leverage' => $config->leverage,
                'only_closed_trades' => $config->onlyClosedTrades,
                'position_size' => $config->getPositionSize(),
                'pnl_values_are_net' => true,
                'aggregate_metrics_use_config_values' => true,
                'trade_breakdown_uses_source_values' => false,
            ]
        ];
        
        // Return calculated data WITHOUT saving to database
        return [
            'metrics' => $defaultPerformance['metrics'],
            'config' => $defaultPerformance['config']
        ];
    }

    /**
     * Calculate and update script metrics from uploaded Excel file
     * This SAVES to database - only use for admin uploads
     * 
     * @param Script $script
     * @param UploadedFile $file
     * @param float|null $orderSize Optional order size to use (if null, uses script's value)
     * @param float|null $leverage Optional leverage to use (if null, uses script's value)
     * @return void
     */
    public function updateMetricsFromFile(Script $script, UploadedFile $file, ?float $orderSize = null, ?float $leverage = null): void
    {
        // Parse the Excel file
        $trades = $this->parser->parse($file);
        
        // Use provided parameters or fall back to script's saved values
        $finalOrderSize = $orderSize ?? $script->order_size ?? 100.0;
        $finalLeverage = $leverage ?? $script->leverage ?? 1.0;
        
        // Create analysis config with the determined values. Default script
        // pages should stay aligned with the script's saved order size and
        // leverage, so we recalculate trade-breakdown rows on that same basis.
        $config = new AnalysisConfig(
            orderSize: $finalOrderSize,
            leverage: $finalLeverage,
            onlyClosedTrades: true,
            preserveSourceTradeBreakdown: false
        );
        
        // Calculate performance metrics
        $metrics = $this->calculator->calculate($trades, $config);
        
        // Extract profit factor and both drawdown metrics from Excel file
        $profitFactor = $this->extractProfitFactorFromExcel($file);
        $maxDrawdownPercent = $this->extractMaxDrawdownPercentFromExcel($file); // Cumulative (for admin panel)
        $peakToTroughDrawdown = $this->extractPeakToTroughDrawdownFromExcel($file); // Peak-to-trough (for classifier)
        
        // Convert metrics to array and add extracted values
        $metricsArray = $metrics->toArray();
        if ($profitFactor !== null) {
            $metricsArray['profit_factor'] = $profitFactor;
        }
        if ($maxDrawdownPercent !== null) {
            $metricsArray['max_drawdown_percent'] = $maxDrawdownPercent;
        }
        
        // Prepare full performance data for default display
        $defaultPerformance = [
            'metrics' => $metricsArray,
            'config' => [
                'default_performance_version' => self::DEFAULT_PERFORMANCE_SCHEMA_VERSION,
                'order_size' => $config->orderSize,
                'leverage' => $config->leverage,
                'only_closed_trades' => $config->onlyClosedTrades,
                'position_size' => $config->getPositionSize(),
                'pnl_values_are_net' => true,
                'aggregate_metrics_use_config_values' => true,
                'trade_breakdown_uses_source_values' => false,
            ]
        ];
        
        $averageProfit = $this->calculateAverageProfitPerMonth($metrics->avgRawPnlPerDay, $metrics->totalDays);
        
        // Calculate classifier-specific metrics
        $winRatePct = round($metrics->winRate, 2);
        $totalReturnPct = round($metrics->returnOnInitialCapital, 2);
        // Use peak-to-trough drawdown for classifier, fallback to cumulative if not available
        $maxEquityDdPct = $peakToTroughDrawdown !== null 
            ? round($peakToTroughDrawdown, 2) 
            : ($maxDrawdownPercent !== null ? round($maxDrawdownPercent, 2) : null);
        
        // Extract backtest date range
        $backtestStart = $metrics->backtestFromDate ?? null;
        $backtestEnd = $metrics->backtestToDate ?? null;
        
        // TEMPORARILY DISABLED:
        // Auto-classifier generation for Pros/Cons/Who It's For/Not For and profile metadata.
        // Keep this block commented (not removed) so it can be restored later.
        // $classifierData = $this->runClassifier([
        //     'timeframe' => $script->timeframe ?? '',
        //     'win_rate_pct' => $winRatePct,
        //     'profit_factor' => $profitFactor ?? 0,
        //     'total_return_pct' => $totalReturnPct,
        //     'max_equity_dd_pct' => $maxEquityDdPct ?? 0,
        //     'total_trades' => $metrics->totalTrades,
        //     'backtest_start' => $backtestStart,
        //     'backtest_end' => $backtestEnd,
        // ]);
        //
        // $pros = $classifierData['pros_cons']['pros'] ?? [];
        // $cons = $classifierData['pros_cons']['cons'] ?? [];
        // $whoItsFor = $classifierData['who_its_for'] ?? [];
        // $notFor = $classifierData['not_for'] ?? [];
        // $marketplaceStatus = $classifierData['marketplace_status'] ?? 'Experimental';
        // $marketplaceCard = $classifierData['marketplace_card'] ?? null;
        // $performanceProfile = $classifierData['performance_profile'] ?? null;
        // $drawdownTier = $classifierData['drawdown_tier'] ?? null;
        // $badges = $classifierData['badges'] ?? [];
        // $marketplaceCtaCopy = $classifierData['marketplace_cta_copy'] ?? null;
        // $presetWarningLevel = $classifierData['preset_warning_level'] ?? 'medium';
        // $inputSummary = $classifierData['input_summary'] ?? null;
        
        // Log the extracted data for debugging
        // \Log::info('Extracted ALL classifier data for script update', [
        //     'script_id' => $script->id,
        //     'script_name' => $script->name,
        //     'pros_count' => count($pros),
        //     'cons_count' => count($cons),
        //     'who_its_for_count' => count($whoItsFor),
        //     'not_for_count' => count($notFor),
        //     'marketplace_status' => $marketplaceStatus,
        //     'badges_count' => count($badges),
        //     'has_marketplace_card' => !is_null($marketplaceCard),
        //     'has_performance_profile' => !is_null($performanceProfile),
        //     'has_drawdown_tier' => !is_null($drawdownTier),
        //     'has_marketplace_cta' => !is_null($marketplaceCtaCopy),
        //     'preset_warning_level' => $presetWarningLevel,
        //     'has_input_summary' => !is_null($inputSummary),
        // ]);
        
        // Update script with calculated metrics and full performance data
        $script->update([
            'total_trades' => $metrics->totalTrades,
            'wins' => $metrics->winningTrades,
            'losses' => $metrics->losingTrades,
            'win_rate' => round($metrics->winRate, 2),
            'win_rate_pct' => $winRatePct,
            'average_trade_duration' => $metrics->avgTradeDuration !== null 
                ? round($metrics->avgTradeDuration, 2) 
                : null,
            'highest_holding_position' => $metrics->longestHoldingDuration !== null
                ? round($metrics->longestHoldingDuration, 2)
                : null,
            'profit_factor' => $profitFactor,
            'max_drawdown_percent' => $maxDrawdownPercent,
            'max_equity_dd_pct' => $maxEquityDdPct,
            'total_return_pct' => $totalReturnPct,
            'max_drawdown' => round($metrics->maxDrawdown, 2),
            'longest_no_profit_streak' => $metrics->longestNoProfitStreak,
            'longest_profitable_streak' => $metrics->longestProfitStreak,
            'backtest_start' => $backtestStart,
            'backtest_end' => $backtestEnd,
            'default_performance' => $defaultPerformance,
            'overall_profit' => round($metrics->totalProfit, 2),
            'return_on_initial_capital' => round($metrics->returnOnInitialCapital, 2),
            'average_profit' => $averageProfit !== null ? round($averageProfit, 2) : null,
            
            // TEMPORARILY DISABLED:
            // Auto-classifier writes are intentionally commented out.
            // 'pros' => $pros,
            // 'cons' => $cons,
            // 'who_its_for' => $whoItsFor,
            // 'not_for' => $notFor,
            // 'marketplace_status' => $marketplaceStatus,
            // 'marketplace_card' => $marketplaceCard,
            // 'performance_profile' => $performanceProfile,
            // 'drawdown_tier' => $drawdownTier,
            // 'badges' => $badges,
            // 'marketplace_cta_copy' => $marketplaceCtaCopy,
            // 'preset_warning_level' => $presetWarningLevel,
        ]);
        
        // Verify the data was saved by refreshing the model
        $script->refresh();
        
        // Log final verification of ALL classifier data
        // \Log::info('Script updated with ALL classifier data - verification', [
        //     'script_id' => $script->id,
        //     'pros_in_db' => count($script->pros ?? []),
        //     'cons_in_db' => count($script->cons ?? []),
        //     'who_its_for_in_db' => count($script->who_its_for ?? []),
        //     'not_for_in_db' => count($script->not_for ?? []),
        //     'marketplace_status_in_db' => $script->marketplace_status,
        //     'badges_in_db' => count($script->badges ?? []),
        //     'has_marketplace_card_in_db' => !is_null($script->marketplace_card),
        //     'has_performance_profile_in_db' => !is_null($script->performance_profile),
        //     'has_drawdown_tier_in_db' => !is_null($script->drawdown_tier),
        //     'has_marketplace_cta_in_db' => !is_null($script->marketplace_cta_copy),
        //     'preset_warning_level_in_db' => $script->preset_warning_level,
        // ]);
    }
    
    private function calculateAverageProfitPerMonth(float $avgRawPnlPerDay, int $totalDays): ?float
    {
        if ($totalDays <= 0) {
            return null;
        }

        // Use exact average: 365 days / 12 months = 30.4167 days per month
        return $avgRawPnlPerDay * 30.4167;
    }
    
    /**
     * Extract profit factor from Risk-adjusted performance sheet in Excel file
     * 
     * @param UploadedFile $file
     * @return float|null
     */
    private function extractProfitFactorFromExcel(UploadedFile $file): ?float
    {
        try {
            $filePath = $file->getRealPath() ?: $file->getPathname();
            
            if (empty($filePath) || !file_exists($filePath)) {
                return null;
            }
            
            $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($filePath);
            
            // Try to find "Risk-adjusted performance" sheet
            $sheetNames = ['Risk-adjusted performance', 'Risk adjusted performance', 'Risk-Adjusted Performance'];
            $sheet = null;
            
            foreach ($sheetNames as $sheetName) {
                try {
                    $sheet = $spreadsheet->getSheetByName($sheetName);
                    if ($sheet) {
                        break;
                    }
                } catch (\Exception $e) {
                    continue;
                }
            }
            
            if (!$sheet) {
                return null;
            }
            
            // Search for "Profit factor" in column A (first 20 rows)
            for ($row = 1; $row <= 20; $row++) {
                $cellA = $sheet->getCell('A' . $row)->getValue();
                
                if ($cellA && is_string($cellA)) {
                    $normalized = strtolower(trim($cellA));
                    
                    if (strpos($normalized, 'profit') !== false && strpos($normalized, 'factor') !== false) {
                        // Found profit factor row, get value from column B (All USDT)
                        $value = $sheet->getCell('B' . $row)->getValue();
                        
                        if (is_numeric($value)) {
                            return (float) $value;
                        }
                    }
                }
            }
            
            return null;
        } catch (\Exception $e) {
            \Log::error('Failed to extract profit factor from Excel: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Extract Max Drawdown Percentage from Excel Performance sheet
     * Looks for "Max equity drawdown as % of initial capital (intrabar)" in column A
     * This is used for admin panel "Calculated Performance Metrics"
     * 
     * @param UploadedFile $file
     * @return float|null
     */
    private function extractMaxDrawdownPercentFromExcel(UploadedFile $file): ?float
    {
        try {
            $filePath = $file->getRealPath() ?: $file->getPathname();
            
            if (empty($filePath) || !file_exists($filePath)) {
                return null;
            }
            
            $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($filePath);
            
            // Try to get the Performance sheet
            $sheetNames = ['Performance'];
            $sheet = null;
            
            foreach ($sheetNames as $sheetName) {
                try {
                    $sheet = $spreadsheet->getSheetByName($sheetName);
                    if ($sheet) {
                        break;
                    }
                } catch (\Exception $e) {
                    continue;
                }
            }
            
            if (!$sheet) {
                return null;
            }
            
            // Search for "Max equity drawdown as % of initial capital (intrabar)" in column A
            // The percentage value is in column C
            for ($row = 1; $row <= 50; $row++) {
                $cellA = $sheet->getCell('A' . $row)->getValue();
                
                if ($cellA && is_string($cellA)) {
                    $normalized = strtolower(trim($cellA));
                    
                    // Look for the cumulative drawdown metric (as % of initial capital)
                    if (strpos($normalized, 'max equity drawdown') !== false && 
                        strpos($normalized, '% of initial capital') !== false &&
                        strpos($normalized, 'intrabar') !== false) {
                        
                        // Get value from column C (percentage column)
                        $value = $sheet->getCell('C' . $row)->getValue();
                        
                        if (is_numeric($value)) {
                            return (float) $value;
                        }
                    }
                }
            }
            
            return null;
        } catch (\Exception $e) {
            \Log::error('Failed to extract max drawdown percent from Excel: ' . $e->getMessage());
            return null;
        }
    }
    
    /**
     * Extract Peak-to-Trough Max Drawdown from Excel Performance sheet
     * Looks for "Max equity drawdown (intrabar)" in column A (WITHOUT "as % of initial capital")
     * This is used for script overview and classifier
     * 
     * @param UploadedFile $file
     * @return float|null
     */
    private function extractPeakToTroughDrawdownFromExcel(UploadedFile $file): ?float
    {
        try {
            $filePath = $file->getRealPath() ?: $file->getPathname();
            
            if (empty($filePath) || !file_exists($filePath)) {
                return null;
            }
            
            $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($filePath);
            
            // Try to get the Performance sheet
            $sheetNames = ['Performance'];
            $sheet = null;
            
            foreach ($sheetNames as $sheetName) {
                try {
                    $sheet = $spreadsheet->getSheetByName($sheetName);
                    if ($sheet) {
                        break;
                    }
                } catch (\Exception $e) {
                    continue;
                }
            }
            
            if (!$sheet) {
                return null;
            }
            
            // Search for "Max equity drawdown (intrabar)" in column A (NOT "as % of initial capital")
            // The percentage value is in column C (All %)
            for ($row = 1; $row <= 50; $row++) {
                $cellA = $sheet->getCell('A' . $row)->getValue();
                
                if ($cellA && is_string($cellA)) {
                    $normalized = strtolower(trim($cellA));
                    
                    // Look for "Max equity drawdown (intrabar)" but NOT "as % of initial capital"
                    // This is the peak-to-trough drawdown metric
                    if (strpos($normalized, 'max equity drawdown') !== false && 
                        strpos($normalized, 'intrabar') !== false &&
                        strpos($normalized, '% of initial capital') === false) {
                        
                        // Get value from column C (All % column)
                        $value = $sheet->getCell('C' . $row)->getValue();
                        
                        if (is_numeric($value)) {
                            return (float) $value;
                        }
                    }
                }
            }
            
            return null;
        } catch (\Exception $e) {
            \Log::error('Failed to extract peak-to-trough drawdown from Excel: ' . $e->getMessage());
            return null;
        }
    }
    
    /**
     * Run the application classifier service to generate marketplace metadata.
     * 
     * @param array $metrics
     * @return array
     */
    private function runClassifier(array $metrics): array
    {
        try {
            $result = $this->classifier->classifyFromMetrics($metrics);
            
            if (!is_array($result)) {
                \Log::error('Classifier returned non-array result', ['result_type' => gettype($result)]);
                return $this->getEmptyClassifierData();
            }
            
            // Log successful classification for debugging
            // \Log::info('Classifier executed successfully', [
            //     'has_pros_cons' => isset($result['pros_cons']),
            //     'pros_count' => isset($result['pros_cons']['pros']) ? count($result['pros_cons']['pros']) : 0,
            //     'cons_count' => isset($result['pros_cons']['cons']) ? count($result['pros_cons']['cons']) : 0,
            //     'has_who_its_for' => isset($result['who_its_for']),
            //     'has_not_for' => isset($result['not_for']),
            // ]);
            
            return $result;
        } catch (\Throwable $e) {
            \Log::error('Classifier execution failed: ' . $e->getMessage(), [
                'exception' => get_class($e),
                'trace' => $e->getTraceAsString()
            ]);
            return $this->getEmptyClassifierData();
        }
    }
    
    /**
     * Get empty classifier data structure
     * 
     * @return array
     */
    private function getEmptyClassifierData(): array
    {
        return [
            'pros_cons' => ['pros' => [], 'cons' => []],
            'who_its_for' => [],
            'not_for' => [],
            'marketplace_status' => 'Experimental',
            'marketplace_card' => null,
            'performance_profile' => null,
            'drawdown_tier' => null,
            'badges' => [],
            'marketplace_cta_copy' => null,
            'preset_warning_level' => 'medium',
        ];
    }
}
