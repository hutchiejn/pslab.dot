<?php

namespace App\Services\Exchanges\Support;

/** Allow-listed account settings only. A report carries no execution authority. */
final class ManualCoinConfigurationReport
{
    public static function make(?string $marginMode, ?string $positionMode, array $leverage, string $expected, array $checks): array
    {
        $checks['Isolated margin'] = $marginMode === null ? null : $marginMode === 'Isolated';
        $checks['One-way or net position mode'] = $positionMode === null ? null : in_array($positionMode, ['One-way', 'Net'], true);
        foreach ($leverage as $scope => $value) {
            $leverage[$scope] = (is_int($value) || is_float($value) || is_string($value))
                && preg_match('/^[0-9]{1,3}(?:\.[0-9]{1,8})?$/D', (string) $value) ? (string) $value : null;
            $checks[ucfirst($scope).' leverage'] = $leverage[$scope] === null ? null : $leverage[$scope] === $expected;
        }

        $mismatches = array_keys($checks, false, true);
        $unverified = array_keys($checks, null, true);
        return [
            'status' => $mismatches ? 'Mismatch' : ($unverified ? 'Unverified' : 'Match'),
            'margin_mode' => $marginMode,
            'position_mode' => $positionMode,
            'leverage' => $leverage,
            'details' => array_merge(
                array_map(fn ($field) => $field.' differs from the required configuration.', $mismatches),
                array_map(fn ($field) => $field.' could not be verified.', $unverified),
            ),
        ];
    }
}
