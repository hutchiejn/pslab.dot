<?php

namespace App\Services\TradingBots;

use App\Models\BotManualCoinTradeIntent;
use App\Models\Exchange;
use App\Services\Exchanges\Contracts\VerifiesTestnetEndpoint;
use App\Services\Exchanges\ExchangeManager;
use Throwable;

/**
 * Binance USD-M TESTNET only: explicitly requested read-only exchange inspection.
 * This MUST NOT be used as authorization to submit, retry, account for or
 * cancel any order. No mutating ExchangeAdapter method is invoked here.
 */
final class BotManualCoinDemoExchangeProbeService
{
    public function __construct(
        private BotManualCoinExecutionEnvelopeService $envelopes,
        private ExchangeManager $exchanges
    ) {}

    /** @return array<string, mixed> */
    public function inspect(BotManualCoinTradeIntent $intent, bool $allowDemoNetwork = false): array
    {
        $scope = $this->envelopes->inspect($intent);
        $account = $intent->allocation?->exchangeApiKey;
        $exchange = $account?->exchange;
        $blockers = $scope['blockers'];

        if (!$scope['pre_submission_checks_passed']) {
            $blockers[] = 'Staged database execution envelope did not pass its identity checks.';
        }
        if (!$account || (int) $account->id !== (int) $scope['exchange_api_key_id']
            || (int) $account->user_id !== (int) ($intent->bot?->user_id ?? 0)) {
            $blockers[] = 'The exact owner and exchange account could not be verified.';
        }
        if ($account && (bool) $account->is_live) {
            $blockers[] = 'LIVE accounts are prohibited from this DEMO probe.';
        }
        if (!$exchange || $exchange->driverKey() !== Exchange::DRIVER_BINANCE_FUTURES) {
            $blockers[] = 'Only Binance USD-M Futures TESTNET is approved for this first read-only probe.';
        }
        if ((string) $scope['action'] === 'reverse') {
            $blockers[] = 'Reversal requires separate CLOSE and OPEN leg queries plus verified flat state; this first probe does not inspect reversal orders.';
        }
        if (!$allowDemoNetwork) {
            $blockers[] = 'Explicit --query-demo-exchange authorization is required for signed DEMO GET requests.';
        }

        $result = [
            'intent_id' => (int) $scope['intent_id'],
            'action' => (string) $scope['action'],
            'bot_id' => (int) $scope['bot_id'],
            'exchange_account_id' => (int) $scope['exchange_api_key_id'],
            'symbol' => (string) $scope['symbol'],
            'client_order_id' => $scope['client_order_id'],
            'account_mode' => !$account ? 'UNKNOWN' : ((bool) $account->is_live ? 'LIVE' : 'DEMO'),
            'supported_exchange' => $exchange?->driverKey() === Exchange::DRIVER_BINANCE_FUTURES,
            'demo_network_queried' => false,
            'market_symbol_verified' => false,
            'reference_price_available' => false,
            'position_state' => 'UNKNOWN',
            'order_lookup_state' => 'NOT_QUERIED',
            'exchange_proof_sufficient_for_execution' => false,
            'submission_enabled' => false,
            'orders_submitted' => 0,
            'position_updated' => false,
            'blockers' => array_values(array_unique($blockers)),
            'notice' => 'Operator-only read-only DEMO probe. No order, leverage change, margin change, cancellation, queue job, SL/TP or copier dispatch. Exchange GET data is not execution authorization.',
        ];
        if ($blockers !== []) {
            return $result;
        }

        // Resolve the precise account's adapter and independently verify the
        // TESTNET host. Never permit fallback or an adapter without this contract.
        try {
            $adapter = $this->exchanges->forAccount($account);
            if (!$adapter instanceof VerifiesTestnetEndpoint) {
                $result['blockers'][] = 'Adapter cannot prove the TESTNET endpoint; no request was made.';
                return $result;
            }
            $adapter->assertTestnetEndpoint($account);
        } catch (Throwable $e) {
            // Never echo exception details: signed HTTP failures may contain credentials.
            $result['blockers'][] = 'TESTNET adapter or endpoint verification failed; no account query authorized.';
            return $result;
        }

        $result['demo_network_queried'] = true;
        $symbol = (string) $scope['symbol'];
        // Independent GET calls. Failure of any one cannot produce a green
        // execution signal. No evidence is persisted or treated as a fill.
        try {
            $market = $adapter->symbolInfo($symbol, 'testnet');
            $result['market_symbol_verified'] = strtoupper((string) ($market['symbol'] ?? '')) === strtoupper($symbol);
            if (!$result['market_symbol_verified']) {
                $result['blockers'][] = 'The TESTNET market metadata did not explicitly match the staged symbol.';
            }
        } catch (Throwable $e) {
            $result['blockers'][] = 'TESTNET market metadata query failed.';
        }
        try {
            $quote = $adapter->latestPrice($symbol, 'testnet');
            $result['reference_price_available'] = is_numeric($quote)
                && is_finite((float) $quote) && (float) $quote > 0;
            if (!$result['reference_price_available']) {
                $result['blockers'][] = 'TESTNET price was missing or invalid.';
            }
        } catch (Throwable $e) {
            $result['blockers'][] = 'TESTNET reference-price query failed.';
        }
        try {
            $position = $adapter->position($account, $symbol);
            $normalized = data_get($position, 'data.normalized_position');
            if (($position['ok'] ?? false) === true && is_array($normalized)
                && array_key_exists('quantity', $normalized)
                && is_numeric($normalized['quantity']) && is_finite((float) $normalized['quantity'])) {
                $quantity = (float) $normalized['quantity'];
                $result['position_state'] = abs($quantity) < 0.0000000001 ? 'FLAT_REPORTED' : 'EXPOSURE_REPORTED';
            } else {
                $result['blockers'][] = 'Exchange position GET lacked trustworthy normalized quantity evidence.';
            }
        } catch (Throwable $e) {
            $result['blockers'][] = 'TESTNET account position query failed.';
        }
        try {
            $order = $adapter->queryOrder($account, $symbol, (string) $scope['client_order_id']);
            // An unsuccessful query is UNKNOWN, not proof an order is absent.
            $normalized = data_get($order, 'data.normalized_order');
            if (($order['ok'] ?? false) === true && is_array($normalized)) {
                $result['order_lookup_state'] = 'ORDER_RESPONSE_PRESENT';
                $result['blockers'][] = 'The staged reference returned an exchange order; operator reconciliation is required.';
            } else {
                $result['order_lookup_state'] = 'UNKNOWN';
                $result['blockers'][] = 'The order lookup did not establish authoritative nonexistence; do not submit or retry.';
            }
        } catch (Throwable $e) {
            $result['order_lookup_state'] = 'UNKNOWN';
            $result['blockers'][] = 'Exchange order lookup failed; do not submit or retry.';
        }
        $result['blockers'] = array_values(array_unique($result['blockers']));
        return $result;
    }
}
