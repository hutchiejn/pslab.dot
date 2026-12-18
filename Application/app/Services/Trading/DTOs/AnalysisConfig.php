<?php

namespace App\Services\Trading\DTOs;

class AnalysisConfig
{
    public const ENTRY_FEE_RATE = 0.0;
    public const EXIT_FEE_RATE = 0.0;
    public const POSITION_SIZE_DECIMALS = 2;
    public const POSITION_QTY_DECIMALS = 6;

    public function __construct(
        public readonly float $orderSize,
        public readonly float $leverage,
        public readonly bool $onlyClosedTrades = true,
        public readonly bool $preserveSourceTradeBreakdown = false
    ) {}

    public function getPositionSize(): float
    {
        return $this->roundUp($this->orderSize * $this->leverage, self::POSITION_SIZE_DECIMALS);
    }

    public function getEntryFeeRate(): float
    {
        return self::ENTRY_FEE_RATE;
    }

    public function getEntryFeePercent(): float
    {
        return $this->getEntryFeeRate() * 100.0;
    }

    public function getExitFeeRate(): float
    {
        return self::EXIT_FEE_RATE;
    }

    public function getExitFeePercent(): float
    {
        return $this->getExitFeeRate() * 100.0;
    }

    public function getTotalFeeRate(): float
    {
        return $this->getEntryFeeRate() + $this->getExitFeeRate();
    }

    public function getTotalFeePercent(): float
    {
        return $this->getTotalFeeRate() * 100.0;
    }

    public function adjustProfitLossPercent(float $profitLossPercent): float
    {
        // TradingView exports already provide net P&L values, so we do not
        // deduct entry/exit fees again in application-side calculations.
        return $profitLossPercent;
    }

    public function calculateNetProfitLoss(float $profitLossPercent): float
    {
        return $this->getPositionSize() * ($profitLossPercent / 100.0);
    }

    public function calculatePositionQuantity(?float $price): ?float
    {
        if ($price === null || $price <= 0) {
            return null;
        }

        return $this->roundUp(
            $this->getPositionSize() / $price,
            self::POSITION_QTY_DECIMALS
        );
    }

    private function roundUp(float $value, int $decimals): float
    {
        if ($value <= 0) {
            return round($value, $decimals);
        }

        $factor = 10 ** $decimals;

        return ceil(($value * $factor) - 1e-9) / $factor;
    }
}
