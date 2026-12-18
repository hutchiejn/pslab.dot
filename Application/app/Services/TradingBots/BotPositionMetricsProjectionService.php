<?php

namespace App\Services\TradingBots;

use App\Models\Bot;
use App\Models\BotPosition;

class BotPositionMetricsProjectionService
{
    public function project(
        Bot $bot,
        BotPosition $position,
        array $exchangeMetrics = [],
        ?float $fallbackCurrentPrice = null
    ): array {
        $isSpot = BotMarketTypeResolver::isSpotBot($bot);
        $localQuantity = abs((float) $position->contracts);
        $localEntry = max(0.0, (float) $position->price_entry);
        $exchangeQuantity = is_numeric($exchangeMetrics['quantity'] ?? null)
            ? (float) $exchangeMetrics['quantity']
            : 0.0;
        $matchesDirection = $this->matchesDirection($position, $exchangeQuantity, $isSpot);
        $quantity = !$isSpot && $matchesDirection
            ? abs($exchangeQuantity)
            : $localQuantity;
        $averageEntry = !$isSpot && $matchesDirection && $this->positive($exchangeMetrics['average_entry_price'] ?? null)
            ? (float) $exchangeMetrics['average_entry_price']
            : $localEntry;
        $currentPrice = $this->positive($exchangeMetrics['current_price'] ?? null)
            ? (float) $exchangeMetrics['current_price']
            : max(0.0, (float) ($fallbackCurrentPrice ?? 0));

        if ($isSpot) {
            $costBasis = $averageEntry > 0 && $quantity > 0
                ? $averageEntry * $quantity
                : null;
            $unrealizedPnl = $currentPrice > 0 && $averageEntry > 0 && $quantity > 0
                ? ($currentPrice - $averageEntry) * $quantity
                : (float) $position->pnl;
            $roi = $costBasis && $costBasis > 0
                ? ($unrealizedPnl / $costBasis) * 100
                : null;

            return $this->result(
                $quantity,
                $averageEntry,
                $currentPrice,
                $unrealizedPnl,
                null,
                $costBasis,
                $roi
            );
        }

        $hasAuthoritativePnl = $matchesDirection
            && array_key_exists('unrealized_pnl', $exchangeMetrics)
            && is_numeric($exchangeMetrics['unrealized_pnl']);
        $unrealizedPnl = $hasAuthoritativePnl
            ? (float) $exchangeMetrics['unrealized_pnl']
            : $this->fallbackFuturesPnl($position, $averageEntry, $currentPrice, $quantity);
        $positionInitialMargin = $matchesDirection && $this->positive($exchangeMetrics['position_initial_margin'] ?? null)
            ? (float) $exchangeMetrics['position_initial_margin']
            : ($currentPrice > 0 && $quantity > 0
                ? ($quantity * $currentPrice) / max(1, (int) $bot->leverage)
                : null);
        $roi = $positionInitialMargin && $positionInitialMargin > 0
            ? ($unrealizedPnl / $positionInitialMargin) * 100
            : null;

        return $this->result(
            $quantity,
            $averageEntry,
            $currentPrice,
            $unrealizedPnl,
            $positionInitialMargin,
            null,
            $roi
        );
    }

    public function scaleInBasis(
        Bot $bot,
        BotPosition $position,
        array $exchangeMetrics = [],
        ?float $fallbackCurrentPrice = null
    ): float {
        $projection = $this->project($bot, $position, $exchangeMetrics, $fallbackCurrentPrice);

        return round((float) (
            BotMarketTypeResolver::isSpotBot($bot)
                ? ($projection['position_cost_basis'] ?? 0)
                : ($projection['position_initial_margin'] ?? 0)
        ), 8);
    }

    public function weightedAverageEntry(
        float $quantityBefore,
        float $entryBefore,
        float $addedQuantity,
        float $fillPrice
    ): float {
        $quantityAfter = max(0.0, $quantityBefore) + max(0.0, $addedQuantity);

        if ($quantityAfter <= 0) {
            return 0.0;
        }

        return (($quantityBefore * $entryBefore) + ($addedQuantity * $fillPrice)) / $quantityAfter;
    }

    private function fallbackFuturesPnl(
        BotPosition $position,
        float $entryPrice,
        float $currentPrice,
        float $quantity
    ): float {
        if ($entryPrice <= 0 || $currentPrice <= 0 || $quantity <= 0) {
            return (float) $position->pnl;
        }

        return strtolower((string) $position->side) === 'sell'
            ? ($entryPrice - $currentPrice) * $quantity
            : ($currentPrice - $entryPrice) * $quantity;
    }

    private function matchesDirection(BotPosition $position, float $exchangeQuantity, bool $isSpot): bool
    {
        if (abs($exchangeQuantity) <= 0.00000001) {
            return false;
        }

        if ($isSpot) {
            return strtolower((string) $position->side) !== 'sell' && $exchangeQuantity > 0;
        }

        return strtolower((string) $position->side) === 'sell'
            ? $exchangeQuantity < 0
            : $exchangeQuantity > 0;
    }

    private function positive($value): bool
    {
        return is_numeric($value) && (float) $value > 0;
    }

    private function result(
        float $quantity,
        float $averageEntry,
        float $currentPrice,
        float $unrealizedPnl,
        ?float $positionInitialMargin,
        ?float $positionCostBasis,
        ?float $roi
    ): array {
        return [
            'quantity' => round($quantity, 12),
            'average_entry_price' => round($averageEntry, 8),
            'current_price' => round($currentPrice, 8),
            'unrealized_pnl' => round($unrealizedPnl, 8),
            'unrealized_roi_percentage' => $roi === null ? null : round($roi, 4),
            'position_initial_margin' => $positionInitialMargin === null ? null : round($positionInitialMargin, 8),
            'position_cost_basis' => $positionCostBasis === null ? null : round($positionCostBasis, 8),
        ];
    }
}
