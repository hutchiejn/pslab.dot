<?php

namespace App\Services\TradingBots;

use App\Models\BotManualCoinDispatchFence;
use App\Models\BotManualCoinExecutionAttempt;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * Read-only binding of an offline market worksheet to an immutable attempt/fence.
 * Operator-supplied inputs are NOT exchange-verified. No POST, database write,
 * dispatch state transition, queue, leverage change or scheduler action occurs.
 */
final class BotManualCoinNativeOrderDraftService
{
    public const SUBMISSION_ENABLED = false;

    public function __construct(
        private BotManualCoinDispatchFenceService $fences,
        private BotManualCoinNativeOrderPayloadCompiler $compiler
    ) {}

    /** @param array<string,mixed> $worksheet A fresh result from DemoOrderPlanService::inspect() */
    public function preview(BotManualCoinExecutionAttempt $attempt, array $worksheet): array
    {
        $attempt = BotManualCoinExecutionAttempt::query()->findOrFail($attempt->id);
        $review = $this->fences->inspect($attempt);
        $fence = $attempt->dispatchFence;
        $intent = $attempt->intent;
        $venue = str_replace('_futures', '', (string) $attempt->exchange_driver);
        if (($review['can_prepare_database_fence'] ?? null) !== true
            || !$fence || $fence->status !== BotManualCoinDispatchFence::STATUS_PREPARED
            || !hash_equals((string) $review['identity_digest'], (string) $fence->identity_digest)
            || (int) $fence->manual_coin_execution_attempt_id !== (int) $attempt->id
            || (int) $fence->bot_id !== (int) $attempt->bot_id
            || (int) $fence->exchange_api_key_id !== (int) $attempt->exchange_api_key_id
            || (string) $fence->exchange_driver !== (string) $attempt->exchange_driver
            || (string) $fence->symbol !== (string) $attempt->symbol
            || (string) $fence->client_order_id !== (string) $attempt->client_order_id
            || !$intent || (string) $intent->status !== 'prepared') {
            throw ValidationException::withMessages(['attempt' => 'Immutable dispatch identity or prepared fence is not currently valid.']);
        }
        if (($worksheet['offline_preview_computable'] ?? null) !== true
            || ($worksheet['exchange_evidence_verified'] ?? null) !== false
            || ($worksheet['submission_enabled'] ?? null) !== false
            || ($worksheet['attempt_id'] ?? null) !== (int) $attempt->id
            || ($worksheet['account_id'] ?? null) !== (int) $attempt->exchange_api_key_id
            || ($worksheet['symbol'] ?? null) !== (string) $attempt->symbol
            || ($worksheet['client_order_id'] ?? null) !== (string) $attempt->client_order_id
            || ($worksheet['order_side'] ?? null) !== (string) $attempt->order_side
            || ($worksheet['reduce_only'] ?? null) !== (bool) $attempt->reduce_only
            || ($worksheet['venue'] ?? null) !== $venue
            || !array_key_exists('contract_quantity_for_audit', $worksheet)
            || !is_string($worksheet['base_quantity'] ?? null)
            || !is_string($worksheet['evidence_digest'] ?? null)
            || !preg_match('/^[a-f0-9]{64}$/D', $worksheet['evidence_digest'])) {
            throw ValidationException::withMessages(['worksheet' => 'Offline worksheet cannot be bound to the exact reserved attempt.']);
        }
        $action = (string) $attempt->action;
        if ($action === 'reverse') {
            if ((string) $attempt->leg !== 'close' || !(bool) $attempt->reduce_only) {
                throw ValidationException::withMessages(['attempt' => 'Reversal OPEN must remain held.']);
            }
            $action = 'reverse_close';
        }
        $compiled = $this->compiler->compile(
            (string) $attempt->exchange_driver,
            (string) $attempt->symbol,
            (string) $attempt->client_order_id,
            $action,
            (string) $attempt->position_type,
            (string) $attempt->order_side,
            (bool) $attempt->reduce_only,
            (string) $worksheet['base_quantity'],
            $worksheet['contract_quantity_for_audit'] === null
                ? null : (string) $worksheet['contract_quantity_for_audit'],
            (int) $intent->leverage
        );
        $compiled['attempt_id'] = (int) $attempt->id;
        $compiled['fence_id'] = (int) $fence->id;
        $compiled['dispatch_identity_digest'] = (string) $fence->identity_digest;
        $compiled['offline_worksheet_digest'] = (string) $worksheet['evidence_digest'];
        $compiled['submission_enabled'] = false;
        return $compiled;
    }

    public function submit(array $draft): never
    {
        throw new LogicException('Manual Multi-Coin native request drafts are offline and never executable.');
    }
}
