<?php

namespace App\Services\TradingBots;

/**
 * Immutable, read-only sizing evidence attached to a filled position.
 * The exchange's executed notional may differ from requested notional because
 * of market-lot rounding, partial fills and execution price differences.
 */
class BotOrderSizingSnapshotService
{
    public const KEY = 'pslab_order_sizing';

    /**
     * @param array<string, mixed> $order The original exchange submission intent.
     * @param array<string, mixed> $metrics Authoritative resolved fill metrics.
     * @return array<string, mixed>
     */
    public function fromFill(array $order, array $metrics): array
    {
        $leverage = max(1, (int) ($order['leverage'] ?? 1));
        $requestedNotional = $this->positive($order['requested_notional'] ?? null);
        $executedNotional = $this->positive($metrics['amount'] ?? null);
        $entryPrice = $this->positive($metrics['price_entry'] ?? null);
        $contracts = $this->positive($metrics['contracts'] ?? null);

        return [
            'version' => 1,
            'symbol' => $order['symbol'] ?? null,
            'leverage' => $leverage,
            'requested_notional' => $requestedNotional,
            'requested_initial_margin' => $requestedNotional !== null
                ? round($requestedNotional / $leverage, 8) : null,
            'executed_notional' => $executedNotional,
            'executed_initial_margin_estimate' => $executedNotional !== null
                ? round($executedNotional / $leverage, 8) : null,
            'fill_quantity' => $contracts,
            'fill_price' => $entryPrice,
            // No inference about live cross/isolated margin, margin fees or funding.
            'is_exchange_margin_proof' => false,
        ];
    }

    /** @param array<string, mixed>|null $openingData */
    public function executedMarginFromOpeningData(?array $openingData): ?float
    {
        return $this->positive($openingData[self::KEY]['executed_initial_margin_estimate'] ?? null);
    }

    private function positive(mixed $value): ?float
    {
        if (!is_numeric($value) || !is_finite((float) $value) || (float) $value <= 0) {
            return null;
        }

        return round((float) $value, 8);
    }
}
