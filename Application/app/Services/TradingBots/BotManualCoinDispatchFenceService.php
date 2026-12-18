<?php

namespace App\Services\TradingBots;

use App\Models\Bot;
use App\Models\BotManualCoinDispatchFence;
use App\Models\BotManualCoinExecutionAttempt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * Pass 1/2: write-ahead, database-only fence shared by all five Futures venues.
 * No adapter resolution, API calls, queue registration, position updates or order submission.
 * Existing operator-supplied offline worksheets are NOT authorization to send.
 */
final class BotManualCoinDispatchFenceService
{
    public const SUBMISSION_ENABLED = false;

    public function __construct(private BotManualCoinDemoAttemptService $attempts) {}

    /** @return array<string, mixed> */
    public function inspect(BotManualCoinExecutionAttempt $attempt): array
    {
        $attempt = BotManualCoinExecutionAttempt::query()->findOrFail($attempt->id);
        $intent = $attempt->intent;
        $p = $intent ? $this->attempts->inspect($intent, (string) $attempt->leg) : null;
        $blockers = $p['blockers'] ?? ['Original intent missing.'];
        if (!$p || !($p['can_reserve_database_only'] ?? false)) {
            $blockers[] = 'Durable staged intent is not currently preparable.';
        }
        if (!$p || !$this->sameIdentity($attempt, $p)) {
            $blockers[] = 'Immutable attempt/intent identity, venue, side or position changed.';
        }
        if ($attempt->status !== BotManualCoinExecutionAttempt::STATUS_RESERVED) {
            $blockers[] = 'Attempt is no longer reserved and unsubmitted.';
        }
        return [
            'attempt_id' => (int) $attempt->id,
            'identity_digest' => $this->identityDigest($attempt),
            'can_prepare_database_fence' => $blockers === [],
            'blockers' => array_values(array_unique($blockers)),
            'submission_enabled' => false,
            'orders_submitted' => 0,
            'notice' => 'Database-only dispatch fence; NO network permission, position or fee accounting.',
        ];
    }

    public function prepare(BotManualCoinExecutionAttempt $attempt): BotManualCoinDispatchFence
    {
        return DB::transaction(function () use ($attempt): BotManualCoinDispatchFence {
            $attempt = BotManualCoinExecutionAttempt::query()->findOrFail($attempt->id);
            Bot::query()->whereKey($attempt->bot_id)->lockForUpdate()->firstOrFail();
            $attempt = BotManualCoinExecutionAttempt::query()->whereKey($attempt->id)->lockForUpdate()->firstOrFail();
            $review = $this->inspect($attempt);
            if (!$review['can_prepare_database_fence']) {
                throw ValidationException::withMessages(['attempt' => implode(' ', $review['blockers'])]);
            }
            $expected = [
                'manual_coin_execution_attempt_id' => (int) $attempt->id,
                'bot_id' => (int) $attempt->bot_id,
                'exchange_api_key_id' => (int) $attempt->exchange_api_key_id,
                'exchange_driver' => (string) $attempt->exchange_driver,
                'symbol' => (string) $attempt->symbol,
                'client_order_id' => (string) $attempt->client_order_id,
                'identity_digest' => (string) $review['identity_digest'],
                'status' => BotManualCoinDispatchFence::STATUS_PREPARED,
            ];
            $existing = BotManualCoinDispatchFence::query()
                ->where('manual_coin_execution_attempt_id', $attempt->id)->lockForUpdate()->first();
            if ($existing) {
                foreach ($expected as $key => $value) {
                    if ((string) $existing->{$key} !== (string) $value) {
                        throw ValidationException::withMessages(['attempt' => 'An existing dispatch fence is altered or no longer in PREPARED state. No retry allowed.']);
                    }
                }
                return $existing;
            }
            return BotManualCoinDispatchFence::query()->create($expected);
        }, 3);
    }

    public function submit(BotManualCoinDispatchFence $fence): never
    {
        throw new LogicException('Manual Multi-Coin dispatch is NOT enabled. An offline fence cannot authorize an exchange order.');
    }

    private function sameIdentity(BotManualCoinExecutionAttempt $attempt, array $p): bool
    {
        foreach ([
            'manual_coin_trade_intent_id' => 'intent_id', 'bot_id' => 'bot_id',
            'manual_coin_target_id' => 'allocation_id', 'exchange_api_key_id' => 'exchange_account_id',
            'exchange_driver' => 'exchange_driver', 'bot_position_id' => 'position_id',
            'symbol' => 'symbol', 'action' => 'action', 'leg' => 'leg',
            'position_type' => 'position_type', 'order_side' => 'order_side',
            'client_order_id' => 'client_order_id',
        ] as $column => $key) {
            if ((string) ($attempt->{$column} ?? '') !== (string) ($p[$key] ?? '')) {
                return false;
            }
        }
        return (bool) $attempt->reduce_only === (bool) $p['reduce_only'];
    }

    public function identityDigest(BotManualCoinExecutionAttempt $attempt): string
    {
        return hash('sha256', json_encode([
            'attempt_id' => (int) $attempt->id,
            'intent_id' => (int) $attempt->manual_coin_trade_intent_id,
            'bot_id' => (int) $attempt->bot_id,
            'target_id' => (int) $attempt->manual_coin_target_id,
            'account_id' => (int) $attempt->exchange_api_key_id,
            'driver' => (string) $attempt->exchange_driver,
            'symbol' => (string) $attempt->symbol,
            'action' => (string) $attempt->action,
            'leg' => (string) $attempt->leg,
            'position_id' => $attempt->bot_position_id === null ? null : (int) $attempt->bot_position_id,
            'side' => (string) $attempt->order_side,
            'position_type' => (string) $attempt->position_type,
            'reduce_only' => (bool) $attempt->reduce_only,
            'client_id' => (string) $attempt->client_order_id,
        ], JSON_THROW_ON_ERROR));
    }
}
