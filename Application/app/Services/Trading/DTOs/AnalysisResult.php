<?php

namespace App\Services\Trading\DTOs;

use DateTime;

class AnalysisResult
{
    public function __construct(
        public readonly PerformanceMetrics $metrics,
        public readonly AnalysisConfig $config,
        public readonly DateTime $analyzedAt,
        public readonly ?float $profitFactor = null,
        public readonly ?float $maxDrawdownPercent = null
    ) {}
    
    public function toArray(): array
    {
        $metrics = $this->metrics->toArray();
        if ($this->profitFactor !== null) {
            $metrics['profit_factor'] = $this->profitFactor;
        }
        if ($this->maxDrawdownPercent !== null) {
            $metrics['max_drawdown_percent'] = $this->maxDrawdownPercent;
        }

        return [
            'metrics' => $metrics,
            'config' => [
                'order_size' => $this->config->orderSize,
                'leverage' => $this->config->leverage,
                'position_size' => $this->config->getPositionSize(),
                'pnl_values_are_net' => true,
                'trade_breakdown_uses_source_values' => $this->config->preserveSourceTradeBreakdown,
            ],
            'analyzed_at' => $this->analyzedAt->format('Y-m-d H:i:s'),
        ];
    }
}
