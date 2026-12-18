<?php

namespace App\Services\TradingBots;

use App\Models\BotManualCoinDispatchFence;
use App\Models\BotManualCoinExecutionAttempt;
use App\Services\Exchanges\Contracts\ExchangeAdapter;
use App\Services\Exchanges\Contracts\VerifiesTestnetEndpoint;
use App\Services\Exchanges\ExchangeManager;
use LogicException;
use Throwable;

/**
 * Read-only five-venue order lookup against a *previously reserved* dispatch identity.
 * Never uses a failed GET as permission to resend. Does not persist or authorize
 * order submission, local positions, reversals, copier trades or SL/TP.
 */
final class BotManualCoinCrossExchangeReconciliationService
{
    public const SUBMISSION_ENABLED = false;

    public function __construct(
        private ExchangeManager $exchanges,
        private BotManualCoinDispatchFenceService $fences,
        private BotManualCoinCrossExchangeOrderEvidenceService $evidence
    ) {}

    /** @return array<string,mixed> */
    public function inspect(BotManualCoinExecutionAttempt $attempt, bool $queryDemoExchange = false): array
    {
        $attempt = BotManualCoinExecutionAttempt::query()->findOrFail($attempt->id);
        $fence = BotManualCoinDispatchFence::query()
            ->where('manual_coin_execution_attempt_id', $attempt->id)->first();
        $intent = $attempt->intent;
        $allocation = $intent?->allocation;
        $account = $allocation?->exchangeApiKey;
        $driver = $account?->exchange?->driverKey();
        $review = $this->fences->inspect($attempt);
        $blockers = [];
        if (!$fence || (int) $fence->bot_id !== (int) $attempt->bot_id
            || (int) $fence->exchange_api_key_id !== (int) $attempt->exchange_api_key_id
            || (string) $fence->exchange_driver !== (string) $attempt->exchange_driver
            || (string) $fence->symbol !== (string) $attempt->symbol
            || (string) $fence->client_order_id !== (string) $attempt->client_order_id
            || !hash_equals((string) $fence->identity_digest, (string) $review['identity_digest'])) {
            $blockers[] = 'Dispatch fence is missing, changed, or does not bind the exact durable attempt.';
        }
        if ($fence && !in_array((string) $fence->status, [
            BotManualCoinDispatchFence::STATUS_PREPARED,
            BotManualCoinDispatchFence::STATUS_SEND_UNCERTAIN,
            BotManualCoinDispatchFence::STATUS_REVIEW,
            BotManualCoinDispatchFence::STATUS_FILL_EVIDENCE,
        ], true)) {
            $blockers[] = 'Dispatch fence is in an unsupported state.';
        }
        if (!$intent || !$allocation || (int) $allocation->id !== (int) $attempt->manual_coin_target_id
            || (int) $intent->bot_id !== (int) $attempt->bot_id
            || (int) $intent->exchange_api_key_id !== (int) $attempt->exchange_api_key_id
            || (string) $intent->symbol !== (string) $attempt->symbol
            || (int) $allocation->bot_id !== (int) $attempt->bot_id
            || (int) $allocation->exchange_api_key_id !== (int) $attempt->exchange_api_key_id) {
            $blockers[] = 'Original immutable intent/allocation/account/symbol ownership was not verified.';
        }
        if (!$account || $account->is_live !== false
            || (int) $account->id !== (int) $attempt->exchange_api_key_id
            || (int) $account->user_id !== (int) ($intent?->bot?->user_id ?? 0)
            || $driver !== (string) $attempt->exchange_driver) {
            $blockers[] = 'LIVE, missing, wrong-owner or changed-driver exchange account refused.';
        }
        if ($attempt->status !== BotManualCoinExecutionAttempt::STATUS_RESERVED) {
            $blockers[] = 'Durable attempt is no longer in the expected reserved state.';
        }
        $result = [
            'attempt_id' => (int) $attempt->id,
            'fence_id' => $fence?->id,
            'venue_driver' => (string) $attempt->exchange_driver,
            'symbol' => (string) $attempt->symbol,
            'network_requested' => $queryDemoExchange,
            'network_queried' => false,
            'native_evidence' => null,
            'blockers' => [],
            'submission_enabled' => false,
            'position_accounted' => false,
            'can_retry_order' => false,
            'reversal_open_released' => false,
            'copy_or_sltp_authorized' => false,
        ];
        if (!$queryDemoExchange) {
            $blockers[] = 'Signed DEMO lookup requires an explicit operator request.';
        }
        // Reject any identity / LIVE / account drift BEFORE adapter resolution.
        if ($blockers !== []) {
            $result['blockers'] = array_values(array_unique($blockers));
            return $result;
        }
        try {
            $adapter = $this->exchanges->forAccount($account);
            if (!$adapter instanceof ExchangeAdapter || !$adapter instanceof VerifiesTestnetEndpoint) {
                $result['blockers'][] = 'Adapter does not implement certified signed DEMO read contract.';
                return $result;
            }
            $adapter->assertTestnetEndpoint($account);
        } catch (Throwable $e) {
            $result['blockers'][] = 'TESTNET endpoint certification failed; no order lookup performed.';
            return $result;
        }
        try {
            $result['network_queried'] = true;
            $response = $adapter->queryOrder($account, (string) $attempt->symbol, (string) $attempt->client_order_id);
            $result['native_evidence'] = $this->evidence->inspect(
                (string) $attempt->exchange_driver,
                (string) $attempt->symbol,
                (string) $attempt->client_order_id,
                (string) $attempt->order_side,
                (bool) $attempt->reduce_only,
                is_array($response) ? $response : []
            );
        } catch (Throwable $e) {
            // Exception messages may contain credentials or signed request URLs.
            $result['blockers'][] = 'Signed DEMO order lookup failed; order existence is uncertain.';
        }
        $result['blockers'][] = 'Authenticated fills/fees/funding, complete position reconciliation, and booking are not implemented.';
        return $result;
    }

    public function submit(BotManualCoinExecutionAttempt $attempt): never
    {
        throw new LogicException('Cross-exchange reconciliation is observation only; no submission or retry authority.');
    }
}
