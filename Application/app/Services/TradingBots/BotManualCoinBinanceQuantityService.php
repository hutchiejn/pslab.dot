<?php

namespace App\Services\TradingBots;

use DomainException;

/**
 * Binance USD-M PERPETUAL, one-way mode, base-asset MARKET sizing.
 * Deterministic decimal arithmetic with eight fractional digits and integer
 * step rounding. NO floats, credentials, exchange calls, or order submission.
 * Reference price and market metadata MUST be re-fetched by a future executor;
 * this offline calculation is never a permit to submit.
 */
final class BotManualCoinBinanceQuantityService
{
    private const UNIT = 100000000;

    /**
     * @param array<string,mixed> $market Signed-off symbol metadata (not proof of freshness).
     * @return array{quantity:string,reference_price:string,requested_notional:string,minimum_notional:string,reduce_only:bool}
     */
    public function calculate(
        string $symbol,
        string $action,
        string $direction,
        string $margin,
        int $leverage,
        string $referencePrice,
        array $market,
        ?string $positionQuantity = null,
        ?string $exchangeSignedQuantity = null,
        ?string $requestedReduction = null
    ): array {
        $symbol = strtoupper($symbol);
        if (!preg_match('/^[A-Z0-9]{3,20}USDT$/D', $symbol)
            || strtoupper((string) ($market['symbol'] ?? '')) !== $symbol
            || strtoupper((string) ($market['status'] ?? '')) !== 'TRADING'
            || strtoupper((string) ($market['quoteAsset'] ?? '')) !== 'USDT'
            || strtoupper((string) ($market['contractType'] ?? '')) !== 'PERPETUAL') {
            throw new DomainException('Verified TRADING USDT perpetual market identity is required.');
        }
        if (!in_array($direction, ['long', 'short'], true)
            || !in_array($action, ['open_long', 'open_short', 'scale_in', 'close', 'reverse'], true)
            || ($action === 'open_long' && $direction !== 'long')
            || ($action === 'open_short' && $direction !== 'short')) {
            throw new DomainException('Invalid action or position direction.');
        }
        if ($leverage < 1 || $leverage > 125) {
            throw new DomainException('Unsupported leverage.');
        }
        $price = $this->units($referencePrice, 'reference price');
        $marginUnits = $this->units($margin, 'margin');
        if ($price <= 0 || $marginUnits <= 0) {
            throw new DomainException('Positive margin and reference price required.');
        }
        if (!is_array($market['filters'] ?? null)) {
            throw new DomainException('Market metadata filters are invalid.');
        }
        if ($marginUnits > intdiv(PHP_INT_MAX, $leverage)) {
            throw new DomainException('Notional exceeds exact arithmetic range.');
        }
        $filter = null;
        $notionalFilter = null;
        foreach (($market['filters'] ?? []) as $item) {
            if (!is_array($item)) { continue; }
            if (($item['filterType'] ?? '') === 'MARKET_LOT_SIZE') { $filter = $item; }
            if (in_array(($item['filterType'] ?? ''), ['NOTIONAL', 'MIN_NOTIONAL'], true)) { $notionalFilter = $item; }
        }
        if (!$filter || !$notionalFilter) {
            throw new DomainException('Explicit MARKET_LOT_SIZE and notional market filters are mandatory.');
        }
        $step = $this->units((string) ($filter['stepSize'] ?? ''), 'market step');
        $min = $this->units((string) ($filter['minQty'] ?? ''), 'minimum quantity', false);
        $max = $this->units((string) ($filter['maxQty'] ?? ''), 'maximum quantity');
        $minimumNotional = $this->units((string) ($notionalFilter['notional'] ?? $notionalFilter['minNotional'] ?? ''), 'minimum notional', false);
        if ($step <= 0 || $max <= 0 || $min > $max) {
            throw new DomainException('Invalid MARKET_LOT_SIZE rules.');
        }
        $closing = in_array($action, ['close', 'reverse'], true);
        $exchangeUnits = $exchangeSignedQuantity === null ? null : $this->signedUnits($exchangeSignedQuantity);
        if ($closing) {
            if ($positionQuantity === null || $exchangeUnits === null) {
                throw new DomainException('CLOSE requires both the exact local position and verified signed exchange quantity.');
            }
            $qty = $this->units($positionQuantity, 'position quantity');
            $requiredSign = $direction === 'long' ? 1 : -1;
            if ($qty === 0 || ($exchangeUnits > 0 ? 1 : -1) !== $requiredSign
                || abs($exchangeUnits) !== $qty) {
                throw new DomainException('Local position quantity and exchange exposure disagree.');
            }
            if ($qty % $step !== 0) {
                throw new DomainException('CLOSE quantity does not exactly match the exchange market step; never round a reduction.');
            }
            if ($requestedReduction !== null) {
                $reduction = $this->units($requestedReduction, 'requested reduction');
                if ($reduction > $qty || $reduction % $step !== 0) {
                    throw new DomainException('An explicit reduction must fit the exact attributed exposure and venue step.');
                }
                $qty = $reduction;
            }
        } else {
            if ($exchangeUnits === null) {
                throw new DomainException('Explicit signed exchange position quantity is required.');
            }
            if (str_starts_with($action, 'open_') && $exchangeUnits !== 0) {
                throw new DomainException('OPEN requires verified exchange-flat state.');
            }
            if ($action === 'scale_in' && ($exchangeUnits === 0 || ($direction === 'long' ? $exchangeUnits <= 0 : $exchangeUnits >= 0))) {
                throw new DomainException('Scale-In requires matching signed exchange exposure.');
            }
            $notionalUnits = $marginUnits * $leverage;
            $rawUnits = $this->quotientToEightDecimals($notionalUnits, $price);
            $qty = intdiv($rawUnits, $step) * $step;
            if ($qty === 0) {
                throw new DomainException('Quantity rounds to zero.');
            }
            $minNotionalQuantity = $this->quotientToEightDecimals($minimumNotional, $price, true);
            if ($qty < $minNotionalQuantity) {
                throw new DomainException('Rounded quantity is below minimum market notional.');
            }
        }
        if ($qty <= 0 || $qty < $min || $qty > $max) {
            throw new DomainException('Quantity violates market lot limits.');
        }
        return [
            'quantity' => $this->format($qty),
            'reference_price' => $this->format($price),
            'requested_notional' => $this->format($marginUnits * $leverage),
            'minimum_notional' => $this->format($minimumNotional),
            'reduce_only' => $closing,
        ];
    }

    private function units(string $text, string $label, bool $positive = true): int
    {
        $text = trim($text);
        if (!preg_match('/^(?:0|[1-9][0-9]{0,8})(?:\.[0-9]{1,8})?$/D', $text)) {
            throw new DomainException('Invalid decimal precision/range for ' . $label . '.');
        }
        [$whole, $fraction] = array_pad(explode('.', $text, 2), 2, '');
        $value = (int) $whole * self::UNIT + (int) str_pad($fraction, 8, '0');
        if ($positive && $value === 0) { throw new DomainException($label . ' must be positive.'); }
        return $value;
    }

    private function signedUnits(string $value): int
    {
        $value = trim($value);
        $negative = str_starts_with($value, '-');
        if ($negative) { $value = substr($value, 1); }
        $units = $this->units($value, 'exchange position quantity', false);
        return $negative ? -$units : $units;
    }

    /** Exact floor/ceil of (numerator / denominator) in 1e-8 base units. */
    private function quotientToEightDecimals(int $numerator, int $denominator, bool $ceil = false): int
    {
        if ($denominator <= 0 || $numerator < 0) {
            throw new DomainException('Invalid integer-division operands.');
        }
        $whole = intdiv($numerator, $denominator);
        if ($whole > intdiv(PHP_INT_MAX, self::UNIT)) {
            throw new DomainException('Calculated quantity exceeds exact arithmetic capacity.');
        }
        $result = $whole * self::UNIT;
        $remainder = $numerator % $denominator;
        for ($place = intdiv(self::UNIT, 10); $place >= 1; $place = intdiv($place, 10)) {
            if ($remainder > intdiv(PHP_INT_MAX, 10)) {
                throw new DomainException('Decimal division would overflow.');
            }
            $remainder *= 10;
            $digit = intdiv($remainder, $denominator);
            if ($result > PHP_INT_MAX - $digit * $place) {
                throw new DomainException('Calculated quantity exceeds exact arithmetic capacity.');
            }
            $result += $digit * $place;
            $remainder %= $denominator;
        }
        return $ceil && $remainder > 0 ? $result + 1 : $result;
    }

    private function format(int $units): string
    {
        return rtrim(rtrim((string) intdiv($units, self::UNIT) . '.' . str_pad((string) ($units % self::UNIT), 8, '0', STR_PAD_LEFT), '0'), '.') ?: '0';
    }
}
