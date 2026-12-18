<?php

namespace App\Services\Trading\Contracts;

use App\Services\Trading\DTOs\TradeDataCollection;
use App\Services\Trading\DTOs\AnalysisConfig;
use App\Services\Trading\DTOs\PerformanceMetrics;

/**
 * Interface for calculating trading performance metrics
 */
interface MetricsCalculatorInterface
{
    /**
     * Calculate all performance metrics from trade data
     * 
     * @param TradeDataCollection $trades Collection of trade data to analyze
     * @param AnalysisConfig $config Configuration including order size and leverage
     * @return PerformanceMetrics Complete set of calculated performance metrics
     */
    public function calculate(TradeDataCollection $trades, AnalysisConfig $config): PerformanceMetrics;
}
