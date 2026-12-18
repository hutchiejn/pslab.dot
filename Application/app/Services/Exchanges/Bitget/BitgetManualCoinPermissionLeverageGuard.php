<?php

namespace App\Services\Exchanges\Bitget;

use DomainException;

/**
 * Read-only analysis of exact Classic DEMO account evidence.
 * A numerically equivalent but differently formatted leverage is still blocked,
 * preserving the original client certification contract.
 */
final class BitgetManualCoinPermissionLeverageGuard
{
    /** @return array{futures_order_permission:string,isolated_long_leverage:string,isolated_short_leverage:string} */
    public static function diagnose(array $permissions, array $configuration, string $expectedLeverage): array
    {
        $authorities = $permissions['authorities'] ?? null;
        $permission = !is_array($authorities) ? 'UNVERIFIED'
            : (in_array('coow', $authorities, true) ? 'PRESENT' : 'MISSING');

        return [
            'futures_order_permission' => $permission,
            'isolated_long_leverage' => self::leverageState($configuration, 'isolatedLongLever', $expectedLeverage),
            'isolated_short_leverage' => self::leverageState($configuration, 'isolatedShortLever', $expectedLeverage),
        ];
    }

    public static function assertCertified(array $permissions, array $configuration, string $expectedLeverage): void
    {
        $states = self::diagnose($permissions, $configuration, $expectedLeverage);
        if ($states['futures_order_permission'] !== 'PRESENT') {
            throw new DomainException('Bitget DEMO certification blocked: futures order authority coow missing or unverified.');
        }
        foreach ([
            'isolatedLongLever' => 'isolated_long_leverage',
            'isolatedShortLever' => 'isolated_short_leverage',
        ] as $field => $key) {
            if ($states[$key] !== 'MATCH') {
                $reason = match ($states[$key]) {
                    'MISSING' => 'missing',
                    'INVALID' => 'invalid',
                    'NUMERIC_FORMAT_ONLY' => 'numeric-format mismatch',
                    default => 'mismatch',
                };
                throw new DomainException('Bitget DEMO certification blocked: '.$field.' '.$reason.' (requires exact saved intent leverage).');
            }
        }
    }

    private static function leverageState(array $configuration, string $field, string $expected): string
    {
        if (!array_key_exists($field, $configuration) || $configuration[$field] === null || $configuration[$field] === '') {
            return 'MISSING';
        }
        if (is_bool($configuration[$field]) || !is_scalar($configuration[$field])) { return 'INVALID'; }
        $actual = (string) $configuration[$field];
        if ($actual === $expected) { return 'MATCH'; }
        $a = self::decimalCanonical($actual);
        $b = self::decimalCanonical($expected);
        if ($a !== null && $a === $b) { return 'NUMERIC_FORMAT_ONLY'; }
        return 'MISMATCH';
    }

    /** Normalize only for diagnostics; never use this to authorize a trade. */
    private static function decimalCanonical(string $value): ?string
    {
        if (!preg_match('/^[0-9]+(?:\.[0-9]+)?$/D', $value)) { return null; }
        $parts = explode('.', $value, 2);
        $whole = ltrim($parts[0], '0');
        if ($whole === '') { $whole = '0'; }
        $fraction = rtrim($parts[1] ?? '', '0');
        return $fraction === '' ? $whole : $whole.'.'.$fraction;
    }
}
