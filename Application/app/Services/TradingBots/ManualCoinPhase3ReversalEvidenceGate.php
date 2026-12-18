<?php

namespace App\Services\TradingBots;

use DomainException;

/**
 * Structural cross-check for TWO independent, operator-supplied evidence claims.
 * An arbitrary array can never prove a signed exchange lookup or book a close.
 * This class cannot grant opening-leg authorization, even for matching claims.
 */
final class ManualCoinPhase3ReversalEvidenceGate
{
    public function __construct(private ManualCoinPhase3ExactPricePolicy $decimals) {}

    /** @param array<string,mixed> $expected @param array<string,mixed> $close @param array<string,mixed> $flat */
    public function inspect(array $expected, array $close, array $flat): array
    {
        $blockers = [];
        foreach (['driver', 'account_id', 'symbol', 'client_order_id', 'position_id', 'side'] as $field) {
            $wanted = $expected[$field] ?? null;
            if (!is_string($wanted) || $wanted === '') {
                $blockers[] = 'Invalid immutable expected scope: ' . $field;
                continue;
            }
            if (!is_string($close[$field] ?? null) || !hash_equals($wanted, $close[$field])) {
                $blockers[] = 'CLOSE evidence does not match ' . $field;
            }
            if (!in_array($field, ['client_order_id', 'side'], true)
                && (!is_string($flat[$field] ?? null) || !hash_equals($wanted, $flat[$field]))) {
                $blockers[] = 'Flat position evidence does not match ' . $field;
            }
        }
        if (($expected['reduce_only'] ?? null) !== true || ($close['reduce_only'] ?? null) !== true
            || ($close['order_type'] ?? null) !== 'market') {
            $blockers[] = 'The CLOSE leg must be a reduce-only market order.';
        }
        if (($close['status'] ?? null) !== 'FILLED' || !is_string($close['native_order_id'] ?? null)
            || !preg_match('/\A[A-Za-z0-9_-]{1,96}\z/D', (string) ($close['native_order_id'] ?? ''))) {
            $blockers[] = 'A terminal CLOSE with an explicit native order ID is required.';
        }
        try {
            $old = $this->decimals->normalize($expected['quantity_base'] ?? null);
            $filled = $this->decimals->normalize($close['filled_quantity_base'] ?? null);
            $after = $this->decimals->normalize($flat['position_quantity_base'] ?? null, true);
            if ($this->decimals->compare($old, $filled) !== 0) {
                $blockers[] = 'The CLOSE filled quantity is not the entire attributed position.';
            }
            if ($this->decimals->compare($after, '0.00000000') !== 0) {
                $blockers[] = 'The exchange position is not flat.';
            }
        } catch (DomainException) {
            $blockers[] = 'Position and fill quantities must be exact decimal strings.';
        }
        if (($flat['position_mode'] ?? null) !== 'one_way'
            || ($flat['margin_mode'] ?? null) !== 'isolated') {
            $blockers[] = 'Separate flat evidence must confirm one-way isolated Futures.';
        }
        $closeTime = $close['observed_at_ms'] ?? null;
        $flatTime = $flat['observed_at_ms'] ?? null;
        if (!is_int($closeTime) || !is_int($flatTime) || $closeTime < 1 || $flatTime <= $closeTime) {
            $blockers[] = 'Flat-position evidence must be newer than CLOSE order evidence.';
        }
        return [
            'structure_consistent' => $blockers === [],
            'requires_authenticated_close_trades_and_fees' => true,
            'requires_independent_authenticated_flat_lookup' => true,
            'operator_evidence_is_not_authentication' => true,
            'opening_leg_authorized' => false,
            'exchange_order_submitted' => false,
            'position_booked' => false,
            'blockers' => array_values(array_unique($blockers)),
        ];
    }

    public function releaseOpeningLeg(): never
    {
        throw new \LogicException('Reversal OPEN remains disabled until authenticated settlement and flat reconciliation are implemented.');
    }
}
