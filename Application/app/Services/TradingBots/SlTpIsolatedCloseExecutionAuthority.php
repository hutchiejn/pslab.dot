<?php

namespace App\Services\TradingBots;

use DomainException;

/**
 * Deliberately non-configurable authority for isolated exchange access.
 *
 * Production resolves this implementation and therefore always denies. Tests
 * may inject a mock to prove the guarded lifecycle without enabling runtime
 * exchange transmission through an environment or configuration switch.
 */
class SlTpIsolatedCloseExecutionAuthority
{
    public const OPERATION_SUBMIT = 'submit';
    public const OPERATION_RECOVER = 'recover';
    public const OPERATION_SYNCHRONIZE = 'synchronize';
    public const OPERATION_CLEANUP = 'cleanup';
    public const OPERATION_COMPLETE = 'complete';

    public const OPERATIONS = [
        self::OPERATION_SUBMIT,
        self::OPERATION_RECOVER,
        self::OPERATION_SYNCHRONIZE,
        self::OPERATION_CLEANUP,
        self::OPERATION_COMPLETE,
    ];

    /** @param array<string, int|string> $scope */
    public function assertAuthorized(string $operation, array $scope): void
    {
        throw new DomainException(
            'Isolated SL/TP exchange execution has no runtime authority. Only an injected mock may authorize tests.'
        );
    }
}
