<?php

namespace App\Services\TradingBots;

use App\Services\Exchanges\Support\NormalizedExchangeData;

final class SpotOrderAccountingService
{
    /**
     * Merge the best read-only/execution evidence without double-counting fees.
     * Fee precedence is fill-detail lookup, then order lookup, then submission.
     * Numeric fill precedence is fill-detail lookup, then order lookup, then submission.
     */
    public function mergedOrderData(
        array $submissionResponse,
        array $orderLookupResponse = [],
        array $fillLookupResponse = []
    ): array {
        $submission = NormalizedExchangeData::orderFromResponse($submissionResponse);
        $lookup = NormalizedExchangeData::orderFromResponse($orderLookupResponse);
        $fillLookup = $this->orderFromFillLookup($fillLookupResponse);

        $numeric = $this->firstWithFill([$fillLookup, $lookup, $submission]);
        $status = $this->firstNonEmpty([
            $lookup['status'] ?? null,
            $fillLookup['status'] ?? null,
            $submission['status'] ?? null,
        ]);
        $fees = $this->preferredFees($submission, $lookup, $fillLookup, $fillLookupResponse);

        return NormalizedExchangeData::order(
            $status,
            (float) ($numeric['filled_quantity'] ?? 0),
            $this->positiveFloat($numeric['average_fill_price'] ?? null),
            $this->firstNonEmpty([
                $fillLookup['exchange_order_id'] ?? null,
                $lookup['exchange_order_id'] ?? null,
                $submission['exchange_order_id'] ?? null,
            ]),
            $this->firstNonEmpty([
                $fillLookup['client_order_id'] ?? null,
                $lookup['client_order_id'] ?? null,
                $submission['client_order_id'] ?? null,
            ]),
            $this->positiveFloat($numeric['executed_quote_quantity'] ?? null),
            $fees
        );
    }

    /**
     * Resolve a Spot BUY into fee-adjusted bot-position accounting.
     */
    public function buyAccounting(
        string $symbol,
        array $orderData,
        ?string $baseAsset = null,
        ?string $quoteAsset = null
    ): array {
        $assets = $this->symbolAssets($symbol, $baseAsset, $quoteAsset);
        $grossQuantity = max(0.0, (float) ($orderData['filled_quantity'] ?? 0));
        $averagePrice = max(0.0, (float) ($orderData['average_fill_price'] ?? 0));
        $executedQuote = max(0.0, (float) ($orderData['executed_quote_quantity'] ?? 0));

        if ($executedQuote <= 0 && $grossQuantity > 0 && $averagePrice > 0) {
            $executedQuote = $grossQuantity * $averagePrice;
        }

        $fees = $this->normalizedFees($orderData['fees'] ?? []);
        $baseFee = $this->feeTotalForAsset($fees, $assets['base']);
        $quoteFee = $this->feeTotalForAsset($fees, $assets['quote']);
        $netQuantity = max(0.0, $grossQuantity - $baseFee);
        $totalQuoteCost = max(0.0, $executedQuote + $quoteFee);
        $effectiveEntry = $netQuantity > 0 && $totalQuoteCost > 0
            ? $totalQuoteCost / $netQuantity
            : 0.0;

        return [
            'base_asset' => $assets['base'],
            'quote_asset' => $assets['quote'],
            'gross_filled_quantity' => $grossQuantity,
            'base_fee' => $baseFee,
            'quote_fee' => $quoteFee,
            'net_base_quantity' => $netQuantity,
            'executed_quote_quantity' => $executedQuote,
            'total_quote_cost' => $totalQuoteCost,
            'average_fill_price' => $averagePrice,
            'effective_entry_price' => $effectiveEntry,
            'fees' => $fees,
        ];
    }

    /**
     * Resolve a Spot SELL using actual exchange proceeds and quote-asset fees.
     * Third-asset/base-asset fees are preserved but intentionally not converted.
     */
    public function sellAccounting(
        string $symbol,
        array $orderData,
        ?string $baseAsset = null,
        ?string $quoteAsset = null
    ): array {
        $assets = $this->symbolAssets($symbol, $baseAsset, $quoteAsset);
        $grossQuantity = max(0.0, (float) ($orderData['filled_quantity'] ?? 0));
        $averagePrice = max(0.0, (float) ($orderData['average_fill_price'] ?? 0));
        $executedQuote = max(0.0, (float) ($orderData['executed_quote_quantity'] ?? 0));

        if ($executedQuote <= 0 && $grossQuantity > 0 && $averagePrice > 0) {
            $executedQuote = $grossQuantity * $averagePrice;
        }

        $fees = $this->normalizedFees($orderData['fees'] ?? []);
        $quoteFee = $this->feeTotalForAsset($fees, $assets['quote']);

        return [
            'base_asset' => $assets['base'],
            'quote_asset' => $assets['quote'],
            'gross_filled_quantity' => $grossQuantity,
            'executed_quote_quantity' => $executedQuote,
            'quote_fee' => $quoteFee,
            'net_quote_proceeds' => max(0.0, $executedQuote - $quoteFee),
            'average_fill_price' => $averagePrice,
            'fees' => $fees,
        ];
    }

    /**
     * True only when we have fee-complete evidence instead of merely an order status.
     * A successful fill-detail lookup with trade rows can authoritatively mean zero fees.
     */
    public function hasAuthoritativeFeeEvidence(
        array $submissionResponse,
        array $orderLookupResponse = [],
        array $fillLookupResponse = []
    ): bool {
        if ($this->fillLookupHasTradeRows($fillLookupResponse)) {
            return true;
        }

        if ($this->responseHasTradeRows($orderLookupResponse) || $this->responseHasTradeRows($submissionResponse)) {
            return true;
        }

        $lookupFees = NormalizedExchangeData::orderFromResponse($orderLookupResponse)['fees'] ?? [];
        $submissionFees = NormalizedExchangeData::orderFromResponse($submissionResponse)['fees'] ?? [];

        return (is_array($lookupFees) && $lookupFees !== [])
            || (is_array($submissionFees) && $submissionFees !== []);
    }

    /**
     * Convert the common closeOrderDetails() read-only response into normalized order data.
     */
    public function orderFromFillLookup(array $response): array
    {
        $data = $response['data'] ?? null;
        if (($response['ok'] ?? false) !== true
            || strtolower((string) ($response['status'] ?? '')) !== 'success'
            || !is_array($data)
        ) {
            return NormalizedExchangeData::order('');
        }

        $order = is_array($data['order'] ?? null)
            ? NormalizedExchangeData::orderFromResponse(['ok' => true, 'data' => $data['order']])
            : NormalizedExchangeData::order('');
        $trades = is_array($data['trades'] ?? null)
            ? $data['trades']
            : (is_array($data['fills'] ?? null) ? $data['fills'] : []);

        $tradeQuantity = 0.0;
        $tradeQuote = 0.0;
        $fees = [];

        foreach ($trades as $trade) {
            if (!is_array($trade)) {
                continue;
            }

            $quantity = max(0.0, (float) ($trade['qty'] ?? $trade['quantity'] ?? 0));
            $price = max(0.0, (float) ($trade['price'] ?? 0));
            $tradeQuantity += $quantity;
            $tradeQuote += $quantity * $price;

            $asset = strtoupper(trim((string) (
                $trade['commissionAsset']
                ?? $trade['feeCurrency']
                ?? $trade['feeCcy']
                ?? ''
            )));
            $amount = abs((float) (
                $trade['commission']
                ?? $trade['fee']
                ?? 0
            ));

            if ($asset !== '' && $amount > 0) {
                $fees[] = ['asset' => $asset, 'amount' => $amount];
            }
        }

        $filledQuantity = $this->positiveFloat($data['executed_qty'] ?? null)
            ?? ($tradeQuantity > 0 ? $tradeQuantity : $this->positiveFloat($order['filled_quantity'] ?? null))
            ?? 0.0;
        $executedQuote = $this->positiveFloat($data['quote_qty'] ?? null)
            ?? ($tradeQuote > 0 ? $tradeQuote : $this->positiveFloat($order['executed_quote_quantity'] ?? null));
        $averageFillPrice = $this->positiveFloat($data['price_exit'] ?? null)
            ?? $this->positiveFloat($order['average_fill_price'] ?? null);

        if (!$averageFillPrice && $filledQuantity > 0 && $executedQuote) {
            $averageFillPrice = $executedQuote / $filledQuantity;
        }

        return NormalizedExchangeData::order(
            (string) ($data['order_status'] ?? $order['status'] ?? 'FILLED'),
            $filledQuantity,
            $averageFillPrice,
            isset($data['exchange_order_id']) ? (string) $data['exchange_order_id'] : ($order['exchange_order_id'] ?? null),
            isset($data['client_order_id']) ? (string) $data['client_order_id'] : ($order['client_order_id'] ?? null),
            $executedQuote,
            $fees
        );
    }

    public function feeTotalForAsset(array $fees, string $asset): float
    {
        $asset = strtoupper(trim($asset));
        if ($asset === '') {
            return 0.0;
        }

        $total = 0.0;
        foreach ($this->normalizedFees($fees) as $fee) {
            if ($fee['asset'] === $asset) {
                $total += $fee['amount'];
            }
        }

        return $total;
    }

    private function preferredFees(
        array $submission,
        array $lookup,
        array $fillLookup,
        array $fillLookupResponse
    ): array {
        if ($this->fillLookupHasTradeRows($fillLookupResponse)) {
            return $fillLookup['fees'] ?? [];
        }

        if (($lookup['fees'] ?? []) !== []) {
            return $lookup['fees'];
        }

        return $submission['fees'] ?? [];
    }

    private function firstWithFill(array $rows): array
    {
        foreach ($rows as $row) {
            if (is_array($row) && (float) ($row['filled_quantity'] ?? 0) > 0) {
                return $row;
            }
        }

        foreach ($rows as $row) {
            if (is_array($row) && trim((string) ($row['status'] ?? '')) !== '') {
                return $row;
            }
        }

        return NormalizedExchangeData::order('');
    }

    private function fillLookupHasTradeRows(array $response): bool
    {
        if (($response['ok'] ?? false) !== true
            || strtolower((string) ($response['status'] ?? '')) !== 'success'
        ) {
            return false;
        }

        $data = $response['data'] ?? null;
        if (!is_array($data)) {
            return false;
        }

        $rows = is_array($data['trades'] ?? null)
            ? $data['trades']
            : (is_array($data['fills'] ?? null) ? $data['fills'] : []);

        return $rows !== [];
    }

    private function responseHasTradeRows(array $response): bool
    {
        $data = $response['data'] ?? null;
        if (!is_array($data)) {
            return false;
        }

        return (is_array($data['trades'] ?? null) && $data['trades'] !== [])
            || (is_array($data['fills'] ?? null) && $data['fills'] !== []);
    }

    private function normalizedFees($fees): array
    {
        if (!is_array($fees)) {
            return [];
        }

        $normalized = [];
        foreach ($fees as $fee) {
            if (!is_array($fee)) {
                continue;
            }

            $asset = strtoupper(trim((string) ($fee['asset'] ?? '')));
            $amount = abs((float) ($fee['amount'] ?? 0));
            if ($asset !== '' && is_finite($amount) && $amount > 0) {
                $normalized[] = ['asset' => $asset, 'amount' => $amount];
            }
        }

        return $normalized;
    }

    private function symbolAssets(string $symbol, ?string $baseAsset, ?string $quoteAsset): array
    {
        $symbol = strtoupper(trim($symbol));
        $baseAsset = strtoupper(trim((string) $baseAsset));
        $quoteAsset = strtoupper(trim((string) $quoteAsset));

        if ($baseAsset !== '' && $quoteAsset !== '') {
            return ['base' => $baseAsset, 'quote' => $quoteAsset];
        }

        foreach (['USDT', 'BUSD', 'USDC'] as $candidate) {
            if (str_ends_with($symbol, $candidate)) {
                return [
                    'base' => $baseAsset !== '' ? $baseAsset : (substr($symbol, 0, -strlen($candidate)) ?: $symbol),
                    'quote' => $quoteAsset !== '' ? $quoteAsset : $candidate,
                ];
            }
        }

        return [
            'base' => $baseAsset !== '' ? $baseAsset : (substr($symbol, 0, -4) ?: $symbol),
            'quote' => $quoteAsset !== '' ? $quoteAsset : 'USDT',
        ];
    }

    private function positiveFloat($value): ?float
    {
        if (!is_numeric($value)) {
            return null;
        }

        $value = (float) $value;

        return is_finite($value) && $value > 0 ? $value : null;
    }

    private function firstNonEmpty(array $values): ?string
    {
        foreach ($values as $value) {
            $value = trim((string) $value);
            if ($value !== '') {
                return $value;
            }
        }

        return null;
    }
}
