<?php

namespace App\Services\Exchanges\Support;

use DomainException;

final class NormalizedExchangeData
{
    public static function singlePositionRow(array $rows, string $symbol, string $symbolKey, string $quantityKey): ?array
    {
        $flat = null;
        $open = null;

        if (!array_is_list($rows)) {
            throw new DomainException('The exchange position response was not a list.');
        }

        foreach ($rows as $row) {
            if (!is_array($row) || !is_string($row[$symbolKey] ?? null) || trim($row[$symbolKey]) === ''
                || !is_numeric($row[$quantityKey] ?? null) || !is_finite((float) $row[$quantityKey])) {
                throw new DomainException('The exchange position quantity or symbol is unavailable.');
            }

            if (strtoupper($row[$symbolKey]) !== $symbol) {
                continue;
            }

            if ((float) $row[$quantityKey] === 0.0) {
                $flat ??= $row;
                continue;
            }

            if ($open !== null) {
                throw new DomainException('The exchange reports multiple open positions for ' . $symbol . '.');
            }

            $open = $row;
        }

        return $open ?? $flat;
    }

    public static function position(
        ?float $quantity,
        ?float $averageEntryPrice = null,
        ?float $currentPrice = null,
        ?float $unrealizedPnl = null,
        ?float $positionInitialMargin = null,
        ?float $positionCostBasis = null
    ): array {
        return [
            'quantity' => self::finiteOrNull($quantity),
            'average_entry_price' => self::positiveOrNull($averageEntryPrice),
            'current_price' => self::positiveOrNull($currentPrice),
            'unrealized_pnl' => self::finiteOrNull($unrealizedPnl),
            'position_initial_margin' => self::positiveOrNull($positionInitialMargin),
            'position_cost_basis' => self::positiveOrNull($positionCostBasis),
        ];
    }

    public static function order(
        string $status,
        float $filledQuantity = 0.0,
        ?float $averageFillPrice = null,
        ?string $exchangeOrderId = null,
        ?string $clientOrderId = null,
        ?float $executedQuoteQuantity = null,
        array $fees = []
    ): array {
        return [
            'status' => strtoupper(trim($status)),
            'filled_quantity' => max(0.0, $filledQuantity),
            'average_fill_price' => self::positiveOrNull($averageFillPrice),
            'executed_quote_quantity' => self::positiveOrNull($executedQuoteQuantity),
            'exchange_order_id' => self::nonEmptyString($exchangeOrderId),
            'client_order_id' => self::nonEmptyString($clientOrderId),
            'fees' => self::fees($fees),
        ];
    }

    public static function markRejectedSubmission(array $response, string $errorPath, array $rejectionCodes): array
    {
        $httpStatus = (int) ($response['http_status'] ?? 0);
        if ($httpStatus >= 200 && $httpStatus < 500 && !in_array($httpStatus, [408, 409, 425, 429], true)
            && in_array((string) data_get($response, $errorPath, ''), $rejectionCodes, true)) {
            $response['ok'] = false;
            $response['status'] = 'rejected';
        }

        return $response;
    }

    public static function positionFromResponse(array $response): array
    {
        $normalized = data_get($response, 'data.normalized_position', []);
        if (is_array($normalized) && array_key_exists('quantity', $normalized)) {
            return $normalized;
        }

        $data = $response['data'] ?? [];
        if (!is_array($data)) {
            return self::position(null);
        }

        $quantity = is_numeric($data['positionAmt'] ?? null)
            ? (float) $data['positionAmt']
            : (is_numeric($data['baseAmount'] ?? null) ? (float) $data['baseAmount'] : null);

        return self::position(
            $quantity,
            is_numeric($data['entryPrice'] ?? null) ? (float) $data['entryPrice'] : null,
            is_numeric($data['markPrice'] ?? null) ? (float) $data['markPrice'] : null,
            is_numeric($data['unRealizedProfit'] ?? null) ? (float) $data['unRealizedProfit'] : null,
            is_numeric($data['positionInitialMargin'] ?? null) ? (float) $data['positionInitialMargin'] : null
        );
    }

    public static function orderFromResponse(array $response): array
    {
        $normalized = data_get($response, 'data.normalized_order', []);
        if (is_array($normalized) && array_key_exists('status', $normalized)) {
            return $normalized;
        }

        $data = $response['data'] ?? [];
        if (!is_array($data)) {
            return self::order('');
        }

        $filledQuantity = is_numeric($data['executedQty'] ?? null)
            ? (float) $data['executedQty']
            : 0.0;
        $executedQuoteQuantity = is_numeric($data['cummulativeQuoteQty'] ?? null)
            ? (float) $data['cummulativeQuoteQty']
            : (is_numeric($data['cumQuote'] ?? null) ? (float) $data['cumQuote'] : null);
        $averageFillPrice = is_numeric($data['avgPrice'] ?? null)
            ? (float) $data['avgPrice']
            : null;

        if ((!$averageFillPrice || $averageFillPrice <= 0)
            && $filledQuantity > 0
            && $executedQuoteQuantity
            && $executedQuoteQuantity > 0
        ) {
            $averageFillPrice = $executedQuoteQuantity / $filledQuantity;
        }

        $fees = [];
        if (is_numeric($data['commission'] ?? null) && (float) $data['commission'] > 0) {
            $fees[] = [
                'asset' => (string) ($data['commissionAsset'] ?? ''),
                'amount' => (float) $data['commission'],
            ];
        }

        $fillQuantity = 0.0;
        $fillNotional = 0.0;
        $legacyFills = is_array($data['trades'] ?? null)
            ? $data['trades']
            : (is_array($data['fills'] ?? null) ? $data['fills'] : []);
        foreach ($legacyFills as $fill) {
            if (!is_array($fill)) {
                continue;
            }

            $quantity = max(0.0, (float) ($fill['qty'] ?? 0));
            $price = max(0.0, (float) ($fill['price'] ?? 0));
            $fillQuantity += $quantity;
            $fillNotional += $quantity * $price;
            $fees[] = [
                'asset' => (string) ($fill['commissionAsset'] ?? ''),
                'amount' => (float) ($fill['commission'] ?? 0),
            ];
        }

        if ($filledQuantity <= 0 && $fillQuantity > 0) {
            $filledQuantity = $fillQuantity;
        }
        if ((!$executedQuoteQuantity || $executedQuoteQuantity <= 0) && $fillNotional > 0) {
            $executedQuoteQuantity = $fillNotional;
        }
        if ((!$averageFillPrice || $averageFillPrice <= 0) && $filledQuantity > 0 && $executedQuoteQuantity) {
            $averageFillPrice = $executedQuoteQuantity / $filledQuantity;
        }

        return self::order(
            (string) ($data['status'] ?? (($response['ok'] ?? false) ? 'FILLED' : '')),
            $filledQuantity,
            $averageFillPrice,
            isset($data['orderId']) ? (string) $data['orderId'] : null,
            isset($data['clientOrderId']) ? (string) $data['clientOrderId'] : null,
            $executedQuoteQuantity,
            $fees
        );
    }

    private static function fees(array $fees): array
    {
        return array_values(array_filter(array_map(static function ($fee): ?array {
            if (!is_array($fee)) {
                return null;
            }

            $asset = strtoupper(trim((string) ($fee['asset'] ?? '')));
            $amount = is_numeric($fee['amount'] ?? null) ? (float) $fee['amount'] : 0.0;

            return $asset !== '' && is_finite($amount) && $amount > 0
                ? ['asset' => $asset, 'amount' => $amount]
                : null;
        }, $fees)));
    }

    private static function positiveOrNull(?float $value): ?float
    {
        return $value !== null && is_finite($value) && $value > 0 ? $value : null;
    }

    private static function finiteOrNull(?float $value): ?float
    {
        return $value !== null && is_finite($value) ? $value : null;
    }

    private static function nonEmptyString(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
