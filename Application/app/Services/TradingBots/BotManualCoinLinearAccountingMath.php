<?php

namespace App\Services\TradingBots;

use DomainException;

/**
 * Pure fixed-point, eight-decimal USDT linear Futures accounting calculator.
 * For verified, normalized BASE quantities only. It is NOT a fee source,
 * exchange-fill authenticator, persistence service, or permission to trade.
 * All inputs are decimal strings. No float arithmetic or implicit fee defaults.
 */
final class BotManualCoinLinearAccountingMath
{
    private const UNIT = 100000000;

    /**
     * OPEN, Scale-In or full CLOSE projection. Fees/funding must come from
     * authenticated venue trade/funding evidence before authoritative booking.
     * The output is NOT a persisted accounting record.
     * @return array<string, string|bool|null>
     */
    public function project(
        string $action,
        string $direction,
        string $oldQuantity,
        string $oldEntry,
        string $fillQuantity,
        string $fillPrice,
        string $exitFee,
        string $allocatedEntryFee,
        string $funding
    ): array {
        if (!in_array($action, ['open_long', 'open_short', 'scale_in', 'close'], true)
            || !in_array($direction, ['long', 'short'], true)
            || ($action === 'open_long' && $direction !== 'long')
            || ($action === 'open_short' && $direction !== 'short')) {
            throw new DomainException('Unsupported action or inconsistent position direction. Reversal must be two independently reconciled legs.');
        }
        $oldQty = $this->units($oldQuantity, false);
        $oldPrice = $this->units($oldEntry, false);
        $fillQty = $this->units($fillQuantity);
        $price = $this->units($fillPrice);
        $exitFeeUnits = $this->units($exitFee, false);
        $entryFeeUnits = $this->units($allocatedEntryFee, false);
        $fundingUnits = $this->units($funding, false, true);
        if (in_array($action, ['open_long', 'open_short'], true)) {
            if ($oldQty !== 0 || $oldPrice !== 0) {
                throw new DomainException('OPEN must start from an explicitly flat local position.');
            }
            if ($exitFeeUnits !== 0 || $entryFeeUnits !== 0 || $fundingUnits !== 0) {
                throw new DomainException('OPEN accounting cannot assign closing fees or funding as realized P&L.');
            }
            return $this->result($fillQty, $price, null, null);
        }
        if ($oldQty <= 0 || $oldPrice <= 0) {
            throw new DomainException('Scale-In/CLOSE requires exact positive prior base quantity and entry price.');
        }
        if ($action === 'scale_in') {
            if ($exitFeeUnits !== 0 || $entryFeeUnits !== 0 || $fundingUnits !== 0) {
                throw new DomainException('Scale-In cannot book closing fees or funding through this projection.');
            }
            $totalQty = $this->checkedAdd($oldQty, $fillQty);
            $oldNotional = $this->mulScaled($oldQty, $oldPrice);
            $newNotional = $this->mulScaled($fillQty, $price);
            $average = $this->divideScaled($this->checkedAdd($oldNotional, $newNotional), $totalQty);
            return $this->result($totalQty, $average, null, null);
        }
        if ($fillQty !== $oldQty) {
            throw new DomainException('Full CLOSE must exactly equal attributed local position quantity; no silent partial closing.');
        }
        $difference = $direction === 'long' ? $price - $oldPrice : $oldPrice - $price;
        $gross = $this->mulScaled($difference, $oldQty);
        $net = $this->checkedAddSigned($this->checkedAddSigned($gross, -$exitFeeUnits), -$entryFeeUnits);
        $net = $this->checkedAddSigned($net, $fundingUnits);
        return $this->result(0, 0, $gross, $net);
    }

    /** @return array<string, string|bool|null> */
    private function result(int $quantity, int $entry, ?int $gross, ?int $net): array
    {
        return [
            'position_quantity_base' => $this->format($quantity),
            'average_entry_usdt' => $quantity === 0 ? null : $this->format($entry),
            'gross_realized_pnl_usdt' => $gross === null ? null : $this->format($gross),
            'net_realized_pnl_usdt' => $net === null ? null : $this->format($net),
            'calculation_only' => true,
            'position_recorded' => false,
            'funding_and_fees_externally_authenticated' => false,
        ];
    }

    private function units(string $text, bool $positive = true, bool $signed = false): int
    {
        if (!preg_match($signed
            ? '/^-?(?:0|[1-9][0-9]{0,8})(?:\.[0-9]{1,8})?$/D'
            : '/^(?:0|[1-9][0-9]{0,8})(?:\.[0-9]{1,8})?$/D', $text)) {
            throw new DomainException('Invalid decimal scale or range.');
        }
        $negative = str_starts_with($text, '-');
        if ($negative) { $text = substr($text, 1); }
        [$whole, $fraction] = array_pad(explode('.', $text, 2), 2, '');
        $value = (int) $whole * self::UNIT + (int) str_pad($fraction, 8, '0');
        if ($positive && $value === 0) {
            throw new DomainException('A strictly positive quantity/price is required.');
        }
        return $negative ? -$value : $value;
    }

    private function checkedAdd(int $a, int $b): int
    {
        if ($a < 0 || $b < 0 || $a > PHP_INT_MAX - $b) {
            throw new DomainException('Fixed-point sum overflow.');
        }
        return $a + $b;
    }

    private function checkedAddSigned(int $a, int $b): int
    {
        if (($b > 0 && $a > PHP_INT_MAX - $b)
            || ($b < 0 && $a < PHP_INT_MIN - $b)) {
            throw new DomainException('Signed fixed-point overflow.');
        }
        return $a + $b;
    }

    private function mulScaled(int $a, int $b): int
    {
        $negative = ($a < 0) !== ($b < 0);
        $a = abs($a); $b = abs($b);
        $aw = intdiv($a, self::UNIT); $af = $a % self::UNIT;
        $bw = intdiv($b, self::UNIT); $bf = $b % self::UNIT;
        if ($aw > 0 && $bw > intdiv(PHP_INT_MAX, $aw)) {
            throw new DomainException('Fixed-point multiplication overflow.');
        }
        $whole = $aw * $bw;
        if ($whole > intdiv(PHP_INT_MAX, self::UNIT)) {
            throw new DomainException('Fixed-point multiplication overflow.');
        }
        $result = $whole * self::UNIT;
        $result = $this->checkedAdd($result, $aw * $bf);
        $result = $this->checkedAdd($result, $bw * $af);
        $result = $this->checkedAdd($result, intdiv($af * $bf, self::UNIT));
        return $negative ? -$result : $result;
    }

    /** Truncate to 8 decimals; exchange quote/fee values remain authoritative. */
    private function divideScaled(int $numerator, int $denominator): int
    {
        if ($numerator < 0 || $denominator <= 0) {
            throw new DomainException('Invalid weighted-entry operands.');
        }
        $whole = intdiv($numerator, $denominator);
        if ($whole > intdiv(PHP_INT_MAX, self::UNIT)) {
            throw new DomainException('Weighted-entry overflow.');
        }
        $result = $whole * self::UNIT;
        $remainder = $numerator % $denominator;
        for ($place = 10000000; $place >= 1; $place = intdiv($place, 10)) {
            if ($remainder > intdiv(PHP_INT_MAX, 10)) {
                throw new DomainException('Weighted-entry division overflow.');
            }
            $remainder *= 10;
            $digit = intdiv($remainder, $denominator);
            $result = $this->checkedAdd($result, $digit * $place);
            $remainder %= $denominator;
        }
        return $result;
    }

    private function format(int $value): string
    {
        $negative = $value < 0;
        $value = abs($value);
        $text = intdiv($value, self::UNIT) . '.' . str_pad((string) ($value % self::UNIT), 8, '0', STR_PAD_LEFT);
        $text = rtrim(rtrim($text, '0'), '.');
        return ($negative && $value !== 0 ? '-' : '') . ($text === '' ? '0' : $text);
    }
}
