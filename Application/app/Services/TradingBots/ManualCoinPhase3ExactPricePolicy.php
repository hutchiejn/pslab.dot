<?php

namespace App\Services\TradingBots;

use DomainException;

/**
 * Exchange-agnostic, strictly decimal, OFFLINE protection geometry.
 * There is no quote authentication, trigger-order mapping, cancellation,
 * or exchange submission in this value object.
 */
final class ManualCoinPhase3ExactPricePolicy
{
    private const SCALE = 8;

    public function normalize(mixed $value, bool $allowZero = false): string
    {
        if (!is_string($value) || !preg_match('/\A(?:0|[1-9][0-9]{0,11})(?:\.([0-9]{1,8}))?\z/D', $value)) {
            throw new DomainException('A canonical, non-scientific decimal string of up to eight places is required.');
        }
        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');
        $number = $whole . '.' . str_pad($fraction, self::SCALE, '0');
        if (!$allowZero && $this->compare($number, '0.00000000') === 0) {
            throw new DomainException('Price and quantity must be positive.');
        }
        return $number;
    }

    /** Both inputs must be normalized strings. No PHP floats or integer overflows. */
    public function compare(string $left, string $right): int
    {
        [$lw, $lf] = explode('.', $left, 2);
        [$rw, $rf] = explode('.', $right, 2);
        $lw = ltrim($lw, '0') ?: '0';
        $rw = ltrim($rw, '0') ?: '0';
        return strlen($lw) <=> strlen($rw) ?: strcmp($lw, $rw) ?: strcmp($lf, $rf);
    }

    /**
     * @return array<string,mixed>
     */
    public function compile(
        string $direction,
        mixed $entry,
        mixed $quantity,
        mixed $stopLoss,
        mixed $takeProfit,
        mixed $referenceMark
    ): array {
        if (!in_array($direction, ['long', 'short'], true)) {
            throw new DomainException('Only one-way long/short Futures positions are supported.');
        }
        $entry = $this->normalize($entry);
        $quantity = $this->normalize($quantity);
        $mark = $this->normalize($referenceMark);
        if ($stopLoss === null && $takeProfit === null) {
            throw new DomainException('At least one protection threshold is required.');
        }
        $sl = $stopLoss === null ? null : $this->normalize($stopLoss);
        $tp = $takeProfit === null ? null : $this->normalize($takeProfit);
        $long = $direction === 'long';
        if ($sl !== null && ($long ? $this->compare($sl, $entry) >= 0 : $this->compare($sl, $entry) <= 0)) {
            throw new DomainException('Stop loss must be on the loss side of the attributed entry.');
        }
        if ($tp !== null && ($long ? $this->compare($tp, $entry) <= 0 : $this->compare($tp, $entry) >= 0)) {
            throw new DomainException('Take profit must be on the profit side of the attributed entry.');
        }
        // The supplied mark is only a reference value, NOT an authenticated quote.
        if ($sl !== null && ($long ? $this->compare($mark, $sl) <= 0 : $this->compare($mark, $sl) >= 0)) {
            throw new DomainException('Stop loss would already be triggered at the reference mark.');
        }
        if ($tp !== null && ($long ? $this->compare($mark, $tp) >= 0 : $this->compare($mark, $tp) <= 0)) {
            throw new DomainException('Take profit would already be triggered at the reference mark.');
        }
        return [
            'direction' => $direction,
            'entry_price_usdt' => $entry,
            'base_quantity' => $quantity,
            'reference_mark_usdt' => $mark,
            'stop_loss_price_usdt' => $sl,
            'take_profit_price_usdt' => $tp,
            'exit_side' => $long ? 'sell' : 'buy',
            'reduce_only' => true,
            'unverified_reference' => true,
            'exchange_orders_enabled' => false,
        ];
    }
}
