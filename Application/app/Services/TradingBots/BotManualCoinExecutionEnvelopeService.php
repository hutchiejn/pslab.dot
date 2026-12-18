<?php

namespace App\Services\TradingBots;

use App\Models\BotManualCoinTradeIntent;

/**
 * Phase 2B-2B1: read-only, deterministic pre-submission boundary.
 *
 * This is deliberately NOT a quantity calculator or order executor. It never
 * calls an exchange adapter, dispatches a job, changes a position, or changes
 * the intent status. A complete account/symbol-specific exchange lifecycle
 * must be reviewed separately before this output can become an order.
 */
final class BotManualCoinExecutionEnvelopeService
{
    public const SUBMISSION_ENABLED = false;

    public function __construct(private BotManualCoinTradePreparationService $readiness)
    {
    }

    /** Reproducible across process crashes and retries; <= 32 safe ASCII chars. */
    public function clientOrderId(BotManualCoinTradeIntent $intent): string
    {
        if (!$intent->exists || (int) $intent->id < 1) {
            throw new \LogicException('A persisted manual coin intent is required.');
        }
        if ($intent->native_client_order_id !== null) {
            if (!preg_match('/^[A-Za-z0-9]{1,32}$/D', (string) $intent->native_client_order_id)) {
                throw new \LogicException('Persisted native client order identity is invalid.');
            }
            return (string) $intent->native_client_order_id;
        }

        $fingerprint = implode('|', [
            $intent->id, $intent->bot_id, $intent->manual_coin_target_id,
            $intent->exchange_api_key_id, $intent->symbol,
            $intent->idempotency_key,
        ]);

        return 'mc-' . base_convert((string) $intent->id, 10, 36)
            . '-' . substr(hash('sha256', $fingerprint), 0, 14);
    }

    /** Separate immutable CLOSE and OPEN references. Never reuse the CLOSE ID for OPEN. */
    public function reversalClientOrderId(BotManualCoinTradeIntent $intent, string $leg): string
    {
        if ((string) $intent->action !== 'reverse' || !in_array($leg, ['close', 'open'], true)) {
            throw new \LogicException('A persisted reversal and an explicit close/open leg are required.');
        }
        if (!$intent->exists || (int) $intent->id < 1) {
            throw new \LogicException('A persisted reversal intent is required.');
        }
        $fingerprint = implode('|', [
            $intent->id, $intent->bot_id, $intent->manual_coin_target_id,
            $intent->exchange_api_key_id, $intent->symbol, $intent->idempotency_key,
            'reverse', $leg,
        ]);
        // 3 + at most 13 (base36 bigint) + 3 + 13 <= 32 ASCII chars.
        $reference = 'mc-' . base_convert((string) $intent->id, 10, 36)
            . '-' . ($leg === 'close' ? 'c' : 'o') . '-'
            . substr(hash('sha256', $fingerprint), 0, 13);
        return $intent->native_client_order_id !== null ? str_replace('-', '', $reference) : $reference;
    }

    /**
     * Revalidate DB-scoped intent ownership after staging. Never equate this
     * with an exchange position or submission permit.
     *
     * @return array<string, mixed>
     */
    public function inspect(BotManualCoinTradeIntent $intent): array
    {
        $intent = BotManualCoinTradeIntent::query()->findOrFail($intent->id);
        $blockers = [];
        $bot = $intent->bot;
        $allocation = $intent->allocation;

        if ($intent->status !== BotManualCoinTradeIntent::STATUS_PREPARED) {
            $blockers[] = 'Only a PREPARED, never-submitted intent may be considered for pre-submission review.';
        }
        if (!$bot || !$allocation || (int) $allocation->bot_id !== (int) $intent->bot_id) {
            $blockers[] = 'Original bot or allocation is missing or no longer belongs to this intent.';
        }
        if (!$allocation || (int) $allocation->exchange_api_key_id !== (int) $intent->exchange_api_key_id
            || (string) $allocation->symbol !== (string) $intent->symbol
            || !$this->sameDecimal($allocation->margin_amount, $intent->margin_amount)
            || (int) $allocation->leverage !== (int) $intent->leverage) {
            $blockers[] = 'Allocation configuration has drifted from the immutable staged account/coin/margin/leverage snapshot.';
        }

        $action = (string) $intent->action;
        if (!in_array($action, ['open_long', 'open_short', 'scale_in', 'close', 'reverse'], true)) {
            $blockers[] = 'The staged action is unsupported.';
        }
        if (!in_array((string) $intent->position_type, ['long', 'short'], true)) {
            $blockers[] = 'The staged position direction is invalid.';
        }
        if ((in_array($action, ['open_long', 'open_short'], true) && $intent->bot_position_id !== null)
            || (in_array($action, ['scale_in', 'close', 'reverse'], true) && $intent->bot_position_id === null)) {
            $blockers[] = 'The staged action has an invalid position binding.';
        }
        if (($action === 'open_long' && $intent->position_type !== 'long')
            || ($action === 'open_short' && $intent->position_type !== 'short')) {
            $blockers[] = 'OPEN action and staged direction disagree.';
        }

        $reversalLegs = null;
        if ($action === 'reverse') {
            $reversalLegs = $intent->reversalLegs()->get()->keyBy('leg');
            $sourceType = (string) $intent->position_type;
            $opposite = $sourceType === 'long' ? 'short' : 'long';
            $expected = [
                'close' => [
                    'status' => 'prepared', 'type' => $sourceType,
                    'side' => $sourceType === 'long' ? 'sell' : 'buy', 'reduce_only' => true,
                ],
                'open' => [
                    'status' => 'awaiting_verified_flat', 'type' => $opposite,
                    'side' => $opposite === 'long' ? 'buy' : 'sell', 'reduce_only' => false,
                ],
            ];
            if ($reversalLegs->count() !== 2) {
                $blockers[] = 'Reversal requires exactly two immutable durable legs.';
            }
            foreach ($expected as $leg => $spec) {
                $row = $reversalLegs->get($leg);
                if (!$row || (int) $row->manual_coin_trade_intent_id !== (int) $intent->id
                    || $row->status !== $spec['status'] || $row->position_type !== $spec['type']
                    || $row->order_side !== $spec['side'] || (bool) $row->reduce_only !== $spec['reduce_only']
                    || $row->client_order_id !== $this->reversalClientOrderId($intent, $leg)) {
                    $blockers[] = 'Reversal ' . strtoupper($leg) . ' leg is absent, modified or no longer unsubmitted.';
                }
            }
        }

        if ($bot && $allocation && $blockers === []) {
            // A prepared intent is an intentionally unresolved bot-wide lock.
            // Exclude ONLY this row from the readiness check; other uncertain
            // executions, positions, and pending intents still block.
            $review = $this->readiness->review($bot, $allocation, (int) $intent->id);
            $plan = $review['actions'][$action];
            $blockers = array_merge($blockers, $plan['blockers']);
            if (in_array($action, ['scale_in', 'close', 'reverse'], true)) {
                if ((int) ($review['matching_position_id'] ?? 0) !== (int) $intent->bot_position_id) {
                    $blockers[] = 'Exactly attributed open position no longer matches the staged position ID.';
                }
                if ($intent->position && $intent->position->type !== $intent->position_type) {
                    $blockers[] = 'Position side has drifted from the staged direction.';
                }
            }
        }

        $blockers = array_values(array_unique($blockers));

        return [
            'intent_id' => (int) $intent->id,
            'status' => (string) $intent->status,
            'bot_id' => (int) $intent->bot_id,
            'manual_coin_target_id' => (int) $intent->manual_coin_target_id,
            'exchange_api_key_id' => (int) $intent->exchange_api_key_id,
            'symbol' => (string) $intent->symbol,
            'action' => $action,
            'position_type' => (string) $intent->position_type,
            'position_id' => $intent->bot_position_id === null ? null : (int) $intent->bot_position_id,
            'margin_amount' => (string) $intent->margin_amount,
            'leverage' => (int) $intent->leverage,
            'client_order_id' => $this->clientOrderId($intent),
            'order_type' => 'market',
            'reduce_only_requested' => in_array($action, ['close', 'reverse'], true),
            'reversal_legs' => $action === 'reverse' ? [
                'close_client_order_id' => $this->reversalClientOrderId($intent, 'close'),
                'open_client_order_id' => $this->reversalClientOrderId($intent, 'open'),
                'opening_requires_verified_flat' => true,
                'opening_leg_authorized' => false,
            ] : null,
            'quantity_resolved' => false,
            'exchange_checked' => false,
            'pre_submission_checks_passed' => $blockers === [],
            'blockers' => $blockers,
            'submission_enabled' => self::SUBMISSION_ENABLED,
            'order_submitted' => false,
            'notice' => 'Database-only evidence. No quantity, account mode, exchange fill, fee, SL/TP, or copy-trading verification. No exchange requests or writes.',
        ];
    }

    /** Do not let a view, job, parameter, or environment flag bypass the gate. */
    public function submit(BotManualCoinTradeIntent $intent): never
    {
        throw new \LogicException('Manual Multi-Coin exchange submission is disabled. Do not replay or infer fills from a staged intent.');
    }

    private function sameDecimal(mixed $a, mixed $b): bool
    {
        // Normalize decimal text WITHOUT casting through floating point.
        // Both values originate from DECIMAL(20,8), not an arbitrary JSON float.
        $normalize = static function (mixed $value): ?string {
            $value = trim((string) $value);
            if (!preg_match('/^\d+(?:\.\d{1,8})?$/D', $value)) {
                return null;
            }
            [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');
            return (ltrim($whole, '0') ?: '0') . '.' . str_pad($fraction, 8, '0');
        };
        $left = $normalize($a);
        return $left !== null && $left === $normalize($b);
    }
}
