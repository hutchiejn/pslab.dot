<?php

namespace App\Services\TradingBots;

use App\Models\BotManualCoinExecutionAttempt;
use App\Models\Exchange;
use App\Services\Exchanges\Contracts\VerifiesTestnetEndpoint;
use App\Services\Exchanges\ExchangeManager;
use Throwable;

/**
 * Operator-invoked, non-mutating Binance USD-M TESTNET order reconciliation.
 * This is observation, NEVER a submission authorization, fill booking, retry,
 * automatic order cancellation, or evidence that an absent order is safe to place.
 */
final class BotManualCoinDemoReconciliationService
{
    public const SUBMISSION_ENABLED = false;

    public function __construct(
        private BotManualCoinExecutionEnvelopeService $envelopes,
        private ExchangeManager $exchanges,
        private BotManualCoinFillEvidenceService $fills
    ) {}

    /** @return array<string, mixed> */
    public function inspect(BotManualCoinExecutionAttempt $attempt, bool $queryDemoExchange = false): array
    {
        // Fresh DB state; never trust a model supplied from another transaction.
        $attempt = BotManualCoinExecutionAttempt::query()->findOrFail($attempt->id);
        $intent = $attempt->intent;
        $blockers = [];
        if (!$intent) {
            $blockers[] = 'The original trade intent is missing.';
        }
        $scope = $intent ? $this->envelopes->inspect($intent) : null;
        if (!$scope || !$scope['pre_submission_checks_passed']) {
            $blockers[] = 'Original intent and exact position ownership are not currently valid.';
        }

        $account = $intent?->allocation?->exchangeApiKey;
        $exchange = $account?->exchange;
        if (!$account || !$intent || (int) $account->id !== (int) $attempt->exchange_api_key_id
            || (int) $account->user_id !== (int) ($intent->bot?->user_id ?? 0)) {
            $blockers[] = 'Account ownership or account identity has changed.';
        }
        if (!$account || $account->is_live !== false) {
            $blockers[] = 'LIVE accounts are forbidden.';
        }
        if ($attempt->exchange_driver !== Exchange::DRIVER_BINANCE_FUTURES) {
            $blockers[] = 'The durable attempt does not contain a matching Binance Futures driver snapshot.';
        }
        if (!$exchange || $exchange->driverKey() !== Exchange::DRIVER_BINANCE_FUTURES) {
            $blockers[] = 'Only Binance USD-M Futures TESTNET is supported.';
        }
        if ($attempt->status !== BotManualCoinExecutionAttempt::STATUS_RESERVED) {
            $blockers[] = 'The attempt is no longer in the reserved-unsubmitted state.';
        }
        if ($scope) {
            $expectedLeg = $scope['action'] === 'reverse' ? 'close' : 'single';
            $expectedClientId = $scope['action'] === 'reverse'
                ? $this->envelopes->reversalClientOrderId($intent, 'close')
                : $scope['client_order_id'];
            foreach ([
                'bot_id' => 'bot_id',
                'manual_coin_target_id' => 'manual_coin_target_id',
                'exchange_api_key_id' => 'exchange_api_key_id',
                'symbol' => 'symbol',
                'action' => 'action',
                'position_type' => 'position_type',
            ] as $column => $scopeColumn) {
                if ((string) $attempt->{$column} !== (string) $scope[$scopeColumn]) {
                    $blockers[] = 'The attempt and staged intent disagree on ' . $column . '.';
                }
            }
            if ((string) $attempt->leg !== $expectedLeg || (string) $attempt->client_order_id !== $expectedClientId) {
                $blockers[] = 'Attempt leg or deterministic client order reference has changed.';
            }
            $expectedSide = match ($scope['action']) {
                'open_long' => 'buy', 'open_short' => 'sell',
                'scale_in' => $scope['position_type'] === 'long' ? 'buy' : 'sell',
                'close', 'reverse' => $scope['position_type'] === 'long' ? 'sell' : 'buy',
                default => '',
            };
            if ((string) $attempt->order_side !== $expectedSide
                || (bool) $attempt->reduce_only !== in_array($scope['action'], ['close', 'reverse'], true)
                || ($attempt->bot_position_id === null ? null : (int) $attempt->bot_position_id) !== $scope['position_id']) {
                $blockers[] = 'Order side, reduce-only mode, or exact position binding has changed.';
            }
        }
        if (!$queryDemoExchange) {
            $blockers[] = 'Explicit --query-demo-exchange flag required for read-only signed TESTNET GET requests.';
        }

        $report = [
            'attempt_id' => (int) $attempt->id,
            'intent_id' => (int) $attempt->manual_coin_trade_intent_id,
            'account_id' => (int) $attempt->exchange_api_key_id,
            'symbol' => (string) $attempt->symbol,
            'leg' => (string) $attempt->leg,
            'client_order_id' => (string) $attempt->client_order_id,
            'classification' => 'NOT_QUERIED',
            'order_state' => 'UNKNOWN',
            'position_state' => 'UNKNOWN',
            'network_queried' => false,
            'consistent_fill_evidence' => false,
            'exchange_submission_enabled' => false,
            'orders_submitted' => 0,
            'database_mutated' => false,
            'safe_to_retry_or_submit' => false,
            'blockers' => array_values(array_unique($blockers)),
            'notice' => 'Read-only TESTNET observation only. Even a verified fill is UNACCOUNTED and never authorizes retry, submission, SL/TP, copying, or local position writes.',
        ];
        if ($blockers !== []) {
            return $report;
        }

        // The adapter must prove its TESTNET host *before* any signed query.
        try {
            $adapter = $this->exchanges->forAccount($account);
            if (!$adapter instanceof VerifiesTestnetEndpoint) {
                $report['blockers'][] = 'Adapter cannot certify the TESTNET endpoint.';
                return $report;
            }
            $adapter->assertTestnetEndpoint($account);
        } catch (Throwable $e) {
            $report['blockers'][] = 'TESTNET endpoint verification failed.';
            return $report;
        }

        $report['network_queried'] = true;
        // Query both independent sources. Neither query permits a retry.
        $order = null;
        try {
            $order = $adapter->queryOrder($account, $attempt->symbol, $attempt->client_order_id);
        } catch (Throwable $e) {
            $report['blockers'][] = 'TESTNET order query failed or timed out.';
        }
        $position = null;
        try {
            $position = $adapter->position($account, $attempt->symbol);
        } catch (Throwable $e) {
            $report['blockers'][] = 'TESTNET position query failed or timed out.';
        }
        // The exact queried symbol alone is not response identity evidence.
        // Binance Futures hedge-mode can return TWO position rows per symbol;
        // its current adapter takes the first one. Refuse all non-BOTH modes.
        $positionData = is_array($position) ? data_get($position, 'data') : null;
        if (!is_array($positionData)
            || strtoupper((string) ($positionData['symbol'] ?? '')) !== strtoupper((string) $attempt->symbol)
            || strtoupper((string) ($positionData['positionSide'] ?? '')) !== 'BOTH') {
            $report['blockers'][] = 'Explicit matching one-way (BOTH) position identity is missing; hedge mode is unsupported.';
        }
        $orderData = is_array($order) ? data_get($order, 'data') : null;
        if (!is_array($orderData)
            || strtoupper((string) ($orderData['side'] ?? '')) !== strtoupper((string) $attempt->order_side)
            || strtoupper((string) ($orderData['type'] ?? '')) !== 'MARKET'
            || strtoupper((string) ($orderData['positionSide'] ?? '')) !== 'BOTH'
            || !array_key_exists('reduceOnly', $orderData)
            || !in_array($orderData['reduceOnly'], [true, false, 'true', 'false'], true)
            || filter_var($orderData['reduceOnly'], FILTER_VALIDATE_BOOLEAN) !== (bool) $attempt->reduce_only) {
            $report['blockers'][] = 'Exchange order side, market type, reduce-only setting or one-way mode is not explicitly verified.';
        }
        $normalizedOrder = is_array($order) ? data_get($order, 'data.normalized_order') : null;
        if (($order['ok'] ?? false) !== true || !is_array($normalizedOrder)) {
            $report['order_state'] = 'UNKNOWN';
            $report['blockers'][] = 'No authoritative order proof. An unsuccessful lookup never proves nonexistence.';
        } else {
            $report['order_state'] = strtoupper((string) ($normalizedOrder['status'] ?? 'UNKNOWN'));
        }
        $normalizedPosition = is_array($position) ? data_get($position, 'data.normalized_position') : null;
        $quantity = is_array($normalizedPosition) ? ($normalizedPosition['quantity'] ?? null) : null;
        if (($position['ok'] ?? false) !== true || !is_numeric($quantity)
            || !is_finite((float) $quantity)) {
            $report['blockers'][] = 'No reliable normalized exchange position quantity.';
        } else {
            $qty = (float) $quantity;
            $report['position_state'] = abs($qty) < 0.0000000001 ? 'FLAT' : 'EXPOSURE';
            $isClosing = (bool) $attempt->reduce_only;
            if ($isClosing && abs($qty) >= 0.0000000001) {
                $report['blockers'][] = 'Closing fill cannot be treated as flat: exchange still reports exposure.';
            }
            if (!$isClosing && (abs($qty) < 0.0000000001
                || ($attempt->position_type === 'long' && $qty <= 0)
                || ($attempt->position_type === 'short' && $qty >= 0))) {
                $report['blockers'][] = 'OPEN or Scale-In lacks matching signed exchange exposure.';
            }
        }
        $fill = is_array($order) ? $this->fills->assess(
            $order, (string) $attempt->client_order_id, (string) $attempt->symbol
        ) : ['evidence_consistent' => false, 'blockers' => ['No order response available.']];
        if (!$fill['evidence_consistent']) {
            $report['blockers'] = array_merge($report['blockers'], $fill['blockers']);
        }
        $report['consistent_fill_evidence'] = $fill['evidence_consistent'];
        $report['blockers'] = array_values(array_unique($report['blockers']));
        $report['classification'] = $report['blockers'] === []
            ? 'FILLED_BUT_UNACCOUNTED'
            : 'RECONCILIATION_REQUIRED';
        return $report;
    }
}
