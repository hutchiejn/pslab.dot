<?php

namespace App\Services\Exchanges\Support;

use DomainException;

/** Exact exchange decimal validation; arithmetic uses the installed BCMath extension. */
final class ManualCoinDecimal
{
    public static function product(string $left, string $right): string
    {
        $exact = bcmul(self::value($left), self::value($right), 16);
        $value = bcadd($exact, '0', 8);
        if (bccomp($exact, $value, 16) !== 0) {
            throw new DomainException('Contract conversion would lose base-quantity precision.');
        }
        return self::value($value);
    }

    public static function value(mixed $value, bool $signed = false, bool $positive = false): string
    {
        if (!extension_loaded('bcmath') || !is_string($value)
            || !preg_match($signed ? '/^-?(?:0|[1-9][0-9]{0,18})(?:\.[0-9]{1,8})?$/D' : '/^(?:0|[1-9][0-9]{0,18})(?:\.[0-9]{1,8})?$/D', $value)
            || ($positive && bccomp($value, '0', 8) <= 0)) {
            throw new DomainException('Exact decimal evidence is missing, out of range, or exceeds eight decimal places.');
        }
        return bcadd($value, '0', 8);
    }
}
