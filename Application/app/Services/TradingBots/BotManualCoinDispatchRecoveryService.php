<?php

namespace App\Services\TradingBots;

use App\Models\Bot;
use App\Models\BotManualCoinDispatchFence;
use App\Models\BotManualCoinExecutionAttempt;
use App\Models\BotManualCoinOrderObservation;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Persist-first dispatch protocol, not an exchange transport.
 * Once an attempt crosses the uncertainty boundary it is NEVER eligible for a
 * second send. No public route, scheduler or queue invokes this service.
 */
final class BotManualCoinDispatchRecoveryService
{
    public const SUBMISSION_ENABLED = false;

    public function __construct(
        private BotManualCoinDispatchFenceService $fences,
        private BotManualCoinCrossExchangeReconciliationService $reconciler,
        private BotManualCoinDispatchStateMachine $states,
        private BotManualCoinOrderObservationClassifier $classifier
    ) {}

    /**
     * Future worker integration point: durable uncertainty MUST COMMIT before
     * any HTTP POST, even if that POST later times out or the process crashes.
     * Deliberately does not submit or return any permission to retry.
     */
    public function markSendMayHaveOccurred(BotManualCoinExecutionAttempt $attempt): BotManualCoinDispatchFence
    {
        return DB::transaction(function () use ($attempt): BotManualCoinDispatchFence {
            $attempt = BotManualCoinExecutionAttempt::query()->findOrFail($attempt->id);
            Bot::query()->whereKey($attempt->bot_id)->lockForUpdate()->firstOrFail();
            $attempt = BotManualCoinExecutionAttempt::query()->whereKey($attempt->id)->lockForUpdate()->firstOrFail();
            $fence = BotManualCoinDispatchFence::query()
                ->where('manual_coin_execution_attempt_id', $attempt->id)->lockForUpdate()->first();
            $review = $this->fences->inspect($attempt);
            if (!$fence || !$review['can_prepare_database_fence']
                || !$this->sameScope($fence, $attempt, (string) $review['identity_digest'])
                || $fence->status !== BotManualCoinDispatchFence::STATUS_PREPARED) {
                throw ValidationException::withMessages(['attempt' => 'Dispatch fence is no longer safely claimable. Do not send or retry.']);
            }
            $fence->status = $this->states->next((string) $fence->status, 'fence_before_network');
            $fence->save();
            return $fence;
        }, 3);
    }

    /**
     * Operator-invoked signed GET only. The result is sanitized and stored
     * once per identical observation; there is no position/fee/funding write.
     * A lookup failure is uncertainty, not proof that a POST is safe to retry.
     */
    public function observeSignedDemoOrder(BotManualCoinExecutionAttempt $attempt): BotManualCoinOrderObservation
    {
        $attempt = BotManualCoinExecutionAttempt::query()->findOrFail($attempt->id);
        $before = $this->snapshot($attempt);
        $report = $this->reconciler->inspect($attempt, true);
        if (($report['network_queried'] ?? false) !== true) {
            throw ValidationException::withMessages(['attempt' => 'Signed DEMO order lookup was not authorized; no observation stored.']);
        }
        $summary = $this->classifier->classify($report);
        $classification = $summary['classification'];
        $digest = $summary['digest'];

        return DB::transaction(function () use ($attempt, $before, $classification, $digest): BotManualCoinOrderObservation {
            Bot::query()->whereKey($before['bot_id'])->lockForUpdate()->firstOrFail();
            $fresh = BotManualCoinExecutionAttempt::query()->whereKey($attempt->id)->lockForUpdate()->firstOrFail();
            $fence = BotManualCoinDispatchFence::query()->whereKey($before['fence_id'])->lockForUpdate()->firstOrFail();
            $again = $this->snapshot($fresh);
            if ($again !== $before || !$this->sameScope($fence, $fresh, $before['identity_digest'])) {
                throw ValidationException::withMessages(['attempt' => 'Attempt or exchange scope changed during signed lookup. Evidence discarded.']);
            }
            $existing = BotManualCoinOrderObservation::query()
                ->where('manual_coin_dispatch_fence_id', $fence->id)
                ->where('observation_digest', $digest)->lockForUpdate()->first();
            if ($existing) {
                if (!$this->sameObservation($existing, $before, $classification)) {
                    throw ValidationException::withMessages(['attempt' => 'Existing observation identity or classification changed.']);
                }
                return $existing;
            }
            return BotManualCoinOrderObservation::query()->create([
                'manual_coin_dispatch_fence_id' => $fence->id,
                'manual_coin_execution_attempt_id' => $fresh->id,
                'bot_id' => $before['bot_id'],
                'exchange_api_key_id' => $before['exchange_api_key_id'],
                'exchange_driver' => $before['exchange_driver'],
                'symbol' => $before['symbol'],
                'client_order_id' => $before['client_order_id'],
                'identity_digest' => $before['identity_digest'],
                'observation_digest' => $digest,
                'classification' => $classification,
                'source' => 'signed_demo_order_lookup',
            ]);
        }, 3);
    }

    /** @return array<string,int|string> */
    private function snapshot(BotManualCoinExecutionAttempt $attempt): array
    {
        $fence = BotManualCoinDispatchFence::query()
            ->where('manual_coin_execution_attempt_id', $attempt->id)->first();
        $review = $this->fences->inspect($attempt);
        $intent = $attempt->intent;
        $allocation = $intent?->allocation;
        $account = $allocation?->exchangeApiKey;
        if (!$fence || !$this->sameScope($fence, $attempt, (string) $review['identity_digest'])
            || !$intent || $intent->status !== 'prepared'
            || !$allocation || !$allocation->enabled
            || (int) $allocation->id !== (int) $attempt->manual_coin_target_id
            || (int) $allocation->bot_id !== (int) $attempt->bot_id
            || (int) $allocation->exchange_api_key_id !== (int) $attempt->exchange_api_key_id
            || !$account || $account->is_live !== false
            || (int) $account->id !== (int) $attempt->exchange_api_key_id
            || (int) $account->user_id !== (int) ($intent->bot?->user_id ?? 0)
            || $account->exchange?->driverKey() !== (string) $attempt->exchange_driver
            || $attempt->status !== BotManualCoinExecutionAttempt::STATUS_RESERVED
            || !in_array($fence->status, [
                BotManualCoinDispatchFence::STATUS_PREPARED,
                BotManualCoinDispatchFence::STATUS_SEND_UNCERTAIN,
                BotManualCoinDispatchFence::STATUS_REVIEW,
                BotManualCoinDispatchFence::STATUS_FILL_EVIDENCE,
            ], true)) {
            throw ValidationException::withMessages(['attempt' => 'Invalid immutable DEMO dispatch identity or account.']);
        }
        return [
            'fence_id' => (int) $fence->id,
            'attempt_id' => (int) $attempt->id,
            'bot_id' => (int) $attempt->bot_id,
            'exchange_api_key_id' => (int) $attempt->exchange_api_key_id,
            'exchange_driver' => (string) $attempt->exchange_driver,
            'symbol' => (string) $attempt->symbol,
            'client_order_id' => (string) $attempt->client_order_id,
            'identity_digest' => (string) $fence->identity_digest,
            'fence_status' => (string) $fence->status,
        ];
    }

    private function sameScope(BotManualCoinDispatchFence $fence, BotManualCoinExecutionAttempt $attempt, string $digest): bool
    {
        return (int) $fence->manual_coin_execution_attempt_id === (int) $attempt->id
            && (int) $fence->bot_id === (int) $attempt->bot_id
            && (int) $fence->exchange_api_key_id === (int) $attempt->exchange_api_key_id
            && (string) $fence->exchange_driver === (string) $attempt->exchange_driver
            && (string) $fence->symbol === (string) $attempt->symbol
            && hash_equals((string) $fence->client_order_id, (string) $attempt->client_order_id)
            && hash_equals((string) $fence->identity_digest, $digest);
    }

    private function sameObservation(BotManualCoinOrderObservation $row, array $snapshot, string $classification): bool
    {
        return (int) $row->manual_coin_execution_attempt_id === $snapshot['attempt_id']
            && (int) $row->manual_coin_dispatch_fence_id === $snapshot['fence_id']
            && (int) $row->bot_id === $snapshot['bot_id']
            && (int) $row->exchange_api_key_id === $snapshot['exchange_api_key_id']
            && (string) $row->exchange_driver === $snapshot['exchange_driver']
            && (string) $row->symbol === $snapshot['symbol']
            && (string) $row->client_order_id === $snapshot['client_order_id']
            && hash_equals((string) $row->identity_digest, $snapshot['identity_digest'])
            && (string) $row->classification === $classification
            && (string) $row->source === 'signed_demo_order_lookup';
    }
}
