<?php

namespace App\Services\TradingBots;

use App\Models\Bot;
use App\Models\BotManualCoinDispatchFence;
use App\Models\BotManualCoinExecutionAttempt;
use App\Models\BotManualCoinSettlementReview;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * Phase 2 guarded, immutable *unverified* fill-set review journal.
 * No network, adapters, position rows, P&L booking, SL/TP, copy routes or sends.
 * Operator input is NEVER upgraded to authenticated settlement by this service.
 */
final class BotManualCoinSettlementReviewService
{
    public const AUTHENTICATED_BOOKING_ENABLED = false;

    public function __construct(
        private BotManualCoinDispatchFenceService $fences,
        private BotManualCoinExactFillSetReview $calculator
    ) {}

    /** @param array<string,mixed> $unverifiedBundle */
    public function recordUnverified(BotManualCoinExecutionAttempt $attempt, array $unverifiedBundle): BotManualCoinSettlementReview
    {
        return DB::transaction(function () use ($attempt, $unverifiedBundle): BotManualCoinSettlementReview {
            $attempt = BotManualCoinExecutionAttempt::query()->findOrFail($attempt->id);
            Bot::query()->whereKey($attempt->bot_id)->lockForUpdate()->firstOrFail();
            $attempt = BotManualCoinExecutionAttempt::query()->whereKey($attempt->id)->lockForUpdate()->firstOrFail();
            $fence = BotManualCoinDispatchFence::query()
                ->where('manual_coin_execution_attempt_id', $attempt->id)->lockForUpdate()->first();
            $review = $this->fences->inspect($attempt);
            $intent = $attempt->intent;
            $allocation = $intent?->allocation;
            $account = $allocation?->exchangeApiKey;
            if (!$fence || !$review['can_prepare_database_fence']
                || $attempt->status !== BotManualCoinExecutionAttempt::STATUS_RESERVED
                || !in_array((string) $fence->status, [
                    BotManualCoinDispatchFence::STATUS_PREPARED,
                    BotManualCoinDispatchFence::STATUS_SEND_UNCERTAIN,
                    BotManualCoinDispatchFence::STATUS_REVIEW,
                    BotManualCoinDispatchFence::STATUS_FILL_EVIDENCE,
                ], true)
                || (int) $fence->manual_coin_execution_attempt_id !== (int) $attempt->id
                || (int) $fence->bot_id !== (int) $attempt->bot_id
                || (int) $fence->exchange_api_key_id !== (int) $attempt->exchange_api_key_id
                || (string) $fence->exchange_driver !== (string) $attempt->exchange_driver
                || (string) $fence->symbol !== (string) $attempt->symbol
                || !hash_equals((string) $fence->client_order_id, (string) $attempt->client_order_id)
                || !hash_equals((string) $fence->identity_digest, (string) $review['identity_digest'])
                || !$intent || $intent->status !== 'prepared'
                || !$allocation || !$allocation->enabled
                || (int) $allocation->id !== (int) $attempt->manual_coin_target_id
                || (int) $allocation->exchange_api_key_id !== (int) $attempt->exchange_api_key_id
                || !$account || $account->is_live !== false
                || (int) $account->id !== (int) $attempt->exchange_api_key_id
                || (int) $account->user_id !== (int) ($intent->bot?->user_id ?? 0)
                || $account->exchange?->driverKey() !== (string) $attempt->exchange_driver) {
                throw ValidationException::withMessages(['attempt' => 'Unverified settlement review blocked: immutable DEMO scope or dispatch fence changed.']);
            }
            $calculation = $this->calculator->calculate([
                'driver' => (string) $attempt->exchange_driver,
                'symbol' => (string) $attempt->symbol,
                'client_order_id' => (string) $attempt->client_order_id,
                'side' => (string) $attempt->order_side,
                'action' => (string) $attempt->action,
                'direction' => (string) $attempt->position_type,
                'reduce_only' => (bool) $attempt->reduce_only,
            ], $unverifiedBundle);
            $existing = BotManualCoinSettlementReview::query()
                ->where('manual_coin_dispatch_fence_id', $fence->id)->lockForUpdate()->first();
            if ($existing) {
                if ((int) $existing->manual_coin_execution_attempt_id !== (int) $attempt->id
                    || (int) $existing->bot_id !== (int) $attempt->bot_id
                    || (int) $existing->exchange_api_key_id !== (int) $attempt->exchange_api_key_id
                    || (string) $existing->exchange_driver !== (string) $attempt->exchange_driver
                    || (string) $existing->symbol !== (string) $attempt->symbol
                    || (string) $existing->client_order_id !== (string) $attempt->client_order_id
                    || !hash_equals((string) $existing->fence_identity_digest, (string) $fence->identity_digest)
                    || !hash_equals((string) $existing->fill_set_digest, $calculation['identity_digest'])
                    || $existing->status !== BotManualCoinSettlementReview::STATUS_UNVERIFIED) {
                    throw ValidationException::withMessages(['attempt' => 'Conflicting settlement input for this fence. Human reconciliation required, no overwrite.']);
                }
                return $existing;
            }
            return BotManualCoinSettlementReview::query()->create([
                'manual_coin_dispatch_fence_id' => $fence->id,
                'manual_coin_execution_attempt_id' => $attempt->id,
                'bot_id' => $attempt->bot_id,
                'exchange_api_key_id' => $attempt->exchange_api_key_id,
                'exchange_driver' => $attempt->exchange_driver,
                'symbol' => $attempt->symbol,
                'client_order_id' => $attempt->client_order_id,
                'fence_identity_digest' => $fence->identity_digest,
                'fill_set_digest' => $calculation['identity_digest'],
                'trade_count' => $calculation['trade_count'],
                'filled_quantity_base' => $calculation['quantity_base'],
                'average_price_usdt' => $calculation['average_price_usdt'],
                'trade_fees_usdt' => $calculation['trade_fees_usdt'],
                'allocated_entry_fee_usdt' => $calculation['allocated_entry_fee_usdt'],
                'funding_usdt' => $calculation['funding_usdt'],
                'projected_position_quantity_base' => $calculation['projected_position_quantity_base'],
                'projected_entry_usdt' => $calculation['projected_entry_usdt'],
                'projected_gross_pnl_usdt' => $calculation['projected_gross_pnl_usdt'],
                'projected_net_pnl_usdt' => $calculation['projected_net_pnl_usdt'],
                'status' => BotManualCoinSettlementReview::STATUS_UNVERIFIED,
                'source' => 'operator_supplied_unverified',
            ]);
        }, 3);
    }

    public function book(BotManualCoinExecutionAttempt $attempt): never
    {
        throw new LogicException('Settlement reviews are not authenticated fills. Position/P&L booking is disabled.');
    }
}
