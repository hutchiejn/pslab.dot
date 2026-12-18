<?php

namespace App\Services\TradingBots;

use DomainException;

/**
 * Monotonic order dispatch states. A timeout NEVER returns an attempt to READY.
 * This state machine cannot send orders or book positions by itself.
 */
final class BotManualCoinDispatchStateMachine
{
    public const PREPARED = 'prepared_no_send';
    public const UNCERTAIN = 'send_uncertain';
    public const REVIEW = 'reconciliation_required';
    public const FILL_EVIDENCE = 'fill_evidence_unaccounted';

    public function next(string $current, string $event): string
    {
        return match ($current . ':' . $event) {
            self::PREPARED . ':fence_before_network' => self::UNCERTAIN,
            self::UNCERTAIN . ':query_unavailable',
            self::UNCERTAIN . ':partial_or_mismatch' => self::REVIEW,
            self::UNCERTAIN . ':matching_fill_observed' => self::FILL_EVIDENCE,
            self::REVIEW . ':matching_fill_observed' => self::FILL_EVIDENCE,
            self::REVIEW . ':query_unavailable',
            self::REVIEW . ':partial_or_mismatch' => self::REVIEW,
            default => throw new DomainException('Invalid or potentially replayable manual coin dispatch state transition.'),
        };
    }

    public function canSubmit(string $state): bool
    {
        // No state is permission to submit. The future worker must separately
        // implement and certify a one-shot DEMO transport.
        return false;
    }
}
