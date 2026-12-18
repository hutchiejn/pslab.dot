<?php

namespace App\Services\Exchanges\Bitget;

use DomainException;

/**
 * Strict, offline account-mode validation for Bitget Classic USDT-M DEMO.
 * No network, database, state changes, or order capabilities.
 * Only field names and expected constants are returned in error messages.
 */
final class BitgetManualCoinAccountModeGuard
{
    private const REQUIRED = [
        'marginCoin' => 'USDT',
        'marginMode' => 'isolated',
        'posMode' => 'one_way_mode',
        'assetMode' => 'single',
    ];

    public static function assertCertified(array $configuration): void
    {
        foreach (self::REQUIRED as $field => $expected) {
            if (!array_key_exists($field, $configuration) || $configuration[$field] === null
                || $configuration[$field] === '') {
                throw new DomainException(sprintf(
                    'Bitget DEMO account certification blocked: %s missing (requires %s). Review account settings; do not resubmit.',
                    $field,
                    $expected
                ));
            }

            if ($configuration[$field] !== $expected) {
                throw new DomainException(sprintf(
                    'Bitget DEMO account certification blocked: %s mismatch (requires %s). Review account settings; do not resubmit.',
                    $field,
                    $expected
                ));
            }
        }
    }
}
