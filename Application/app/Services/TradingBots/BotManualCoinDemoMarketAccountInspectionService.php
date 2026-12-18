<?php

namespace App\Services\TradingBots;

use App\Models\BotManualCoinTradeIntent;
use App\Models\Exchange;
use App\Services\Exchanges\Contracts\ExchangeAdapter;
use App\Services\Exchanges\Contracts\VerifiesTestnetEndpoint;
use App\Services\Exchanges\ExchangeManager;
use App\Services\Exchanges\Support\ManualCoinFuturesMetadataAssessor;
use App\Services\Exchanges\Support\ManualCoinDemoPositionEvidenceAssessor;
use Throwable;

/**
 * Operator-invoked, non-persistent read-only inspection across five USDT-M Futures venues.
 * Public symbolInfo('testnet') can be cached or served by a venue's production
 * public-data host: it is NOT a freshness, DEMO endpoint or execution certificate.
 * Private authenticated GET is allowed ONLY if the adapter has the existing
 * explicit VerifiesTestnetEndpoint contract and successfully enforces it.
 */
final class BotManualCoinDemoMarketAccountInspectionService
{
    public const SUBMISSION_ENABLED = false;

    private const VENUES = [
        Exchange::DRIVER_BINANCE_FUTURES => 'binance',
        Exchange::DRIVER_BYBIT_FUTURES => 'bybit',
        Exchange::DRIVER_BITGET_FUTURES => 'bitget',
        Exchange::DRIVER_OKX_FUTURES => 'okx',
        Exchange::DRIVER_KUCOIN_FUTURES => 'kucoin',
    ];

    public function __construct(
        private BotManualCoinExecutionEnvelopeService $envelopes,
        private ExchangeManager $exchanges,
        private ManualCoinFuturesMetadataAssessor $assessor,
        private ManualCoinDemoPositionEvidenceAssessor $positionEvidence
    ) {}

    /** @return array<string, mixed> */
    public function inspect(
        BotManualCoinTradeIntent $intent,
        bool $queryPublicMarket = false,
        bool $queryDemoAccount = false,
        bool $queryDemoPosition = false
    ): array {
        $scope = $this->envelopes->inspect($intent);
        $intent = BotManualCoinTradeIntent::query()->findOrFail($scope['intent_id']);
        $account = $intent->allocation?->exchangeApiKey;
        $exchange = $account?->exchange;
        $driver = $exchange?->driverKey();
        $venue = $driver ? (self::VENUES[$driver] ?? null) : null;
        $blockers = $scope['blockers'];

        if ($queryDemoPosition && !$queryDemoAccount) {
            $blockers[] = 'A DEMO position lookup also requires explicit authenticated --query-demo-account authorization.';
        }
        if (!$scope['pre_submission_checks_passed']) {
            $blockers[] = 'The staged intent failed current database ownership or allocation checks.';
        }
        if (!$account || (int) $account->id !== (int) $scope['exchange_api_key_id']
            || (int) $account->user_id !== (int) ($intent->bot?->user_id ?? 0)
            || (int) $account->exchange_id !== (int) ($exchange?->id ?? 0)) {
            $blockers[] = 'Exact exchange account, bot owner or exchange identity is not verified.';
        }
        if ($account && $account->is_live !== false) {
            $blockers[] = 'LIVE exchange accounts are prohibited from this diagnostic.';
        }
        if ($venue === null || $exchange?->marketType() !== Exchange::MARKET_TYPE_FUTURES) {
            $blockers[] = 'Only explicitly registered Futures drivers for the five supported exchanges are allowed.';
        }
        if (!preg_match('/^[A-Z0-9]{2,20}USDT$/D', (string) $scope['symbol'])) {
            $blockers[] = 'The immutable intent symbol must be an exact canonical USDT Futures symbol.';
        }

        $result = [
            'intent_id' => (int) $scope['intent_id'],
            'bot_id' => (int) $scope['bot_id'],
            'exchange_account_id' => (int) $scope['exchange_api_key_id'],
            'symbol' => (string) $scope['symbol'],
            'venue' => $venue,
            'account_mode' => !$account ? 'UNKNOWN' : ($account->is_live === false ? 'DEMO_CONFIGURED' : 'LIVE_OR_UNKNOWN'),
            'public_market_requested' => $queryPublicMarket,
            'public_market_queried' => false,
            'market_response_received' => false,
            'market_metadata_complete' => false,
            'market_snapshot_sha256' => null,
            'market_validation_failures' => [],
            'market_snapshot_from_cache_possible' => true,
            'public_market_endpoint_verified' => false,
            'market_freshness_verified' => false,
            'private_account_requested' => $queryDemoAccount,
            'private_position_requested' => $queryDemoPosition,
            'private_position_queried' => false,
            'position_response_succeeded' => false,
            'unique_instrument_row_verified' => false,
            'position_mode' => 'UNKNOWN',
            'margin_mode' => 'UNKNOWN',
            'leverage_reported' => false,
            'exchange_position_verified' => false,
            'exposure' => 'UNKNOWN',
            'position_evidence_failures' => [],
            'private_endpoint_guard_passed' => false,
            'private_account_queried' => false,
            'authenticated_read_succeeded' => false,
            'account_permissions_verified' => false,
            'position_mode_verified' => false,
            'margin_mode_verified' => false,
            'leverage_verified' => false,
            'exchange_submission_authorized' => self::SUBMISSION_ENABLED,
            'orders_submitted' => 0,
            'manual_trading_state_written' => false,
            'blockers' => [],
            'notice' => 'Position assessment reads existing signed GET evidence only. Account-wide position mode, trading permissions, freshness and order submission remain unverified. No writes, fills or retries.',
        ];

        // Refuse adapter resolution and ALL network calls when the existing
        // durable identity and LIVE account gates are not satisfied.
        if ($blockers !== []) {
            $result['blockers'] = array_values(array_unique($blockers));
            return $result;
        }

        if (!$queryPublicMarket && !$queryDemoAccount && !$queryDemoPosition) {
            $result['blockers'][] = 'Explicit --query-public-market or --query-demo-account required for network access.';
            return $result;
        }

        try {
            $adapter = $this->exchanges->forAccount($account);
            if (!$adapter instanceof ExchangeAdapter) {
                $result['blockers'][] = 'Selected account did not resolve to an ExchangeAdapter.';
                return $result;
            }
        } catch (Throwable $e) {
            $result['blockers'][] = 'Adapter resolution failed; no market or private account call was made.';
            return $result;
        }

        if ($queryPublicMarket) {
            try {
                // Request only public market metadata. This mode parameter is
                // not proof of which remote host actually served the response.
                $market = $adapter->symbolInfo((string) $scope['symbol'], 'testnet');
                $result['public_market_queried'] = true;
                if (is_array($market) && $market !== [] && !array_is_list($market)) {
                    $result['market_response_received'] = true;
                    $report = $this->assessor->inspect($venue, (string) $scope['symbol'], $market);
                    $result['market_metadata_complete'] = (bool) $report['metadata_fields_complete'];
                    $result['market_snapshot_sha256'] = $report['snapshot_sha256'];
                    $result['market_validation_failures'] = $report['validation_failures'];
                    if (!$result['market_metadata_complete']) {
                        $result['blockers'][] = 'The exchange market response failed strict metadata validation.';
                    }
                } else {
                    $result['blockers'][] = 'Public market query returned no usable instrument data.';
                }
            } catch (Throwable $e) {
                // Do not surface transport errors that could contain credentials.
                $result['blockers'][] = 'Public market metadata GET failed.';
            }
        }

        if ($queryDemoAccount) {
            if (!$adapter instanceof VerifiesTestnetEndpoint) {
                $result['blockers'][] = 'Adapter lacks independent DEMO endpoint verification; signed account GET refused.';
            } else {
                try {
                    $adapter->assertTestnetEndpoint($account);
                    $result['private_endpoint_guard_passed'] = true;
                } catch (Throwable $e) {
                    $result['blockers'][] = 'DEMO endpoint verification failed; signed account GET refused.';
                }
                if ($result['private_endpoint_guard_passed']) {
                    try {
                        // Existing adapter contract: authenticated GET only.
                        // Never expose account balances or API diagnostics here.
                        $response = $adapter->testConnection($account);
                        $result['private_account_queried'] = true;
                        $result['authenticated_read_succeeded'] = is_array($response)
                            && ($response['ok'] ?? false) === true;
                        if (!$result['authenticated_read_succeeded']) {
                            $result['blockers'][] = 'Authenticated DEMO account GET was unsuccessful or inconclusive.';
                        } elseif ($queryDemoPosition) {
                            // A separate signed GET only after current account + endpoint
                            // + authenticated-read checks. Never persist or expose raw data.
                            try {
                                $result['private_position_queried'] = true;
                                $position = $adapter->position($account, (string) $scope['symbol']);
                                $evidence = $this->positionEvidence->inspect(
                                    $venue,
                                    (string) $scope['symbol'],
                                    is_array($position) ? $position : []
                                );
                                foreach ([
                                    'position_response_succeeded', 'unique_instrument_row_verified',
                                    'position_mode', 'position_mode_verified', 'margin_mode',
                                    'margin_mode_verified', 'leverage_reported', 'leverage_verified',
                                    'exchange_position_verified', 'exposure',
                                ] as $field) {
                                    $result[$field] = $evidence[$field];
                                }
                                $result['position_evidence_failures'] = $evidence['evidence_failures'];
                                if (!$result['exchange_position_verified']
                                    || !$result['position_mode_verified']
                                    || !$result['margin_mode_verified']) {
                                    $result['blockers'][] = 'Selected Futures position, one-way mode or margin mode evidence is incomplete.';
                                }
                            } catch (Throwable $e) {
                                $result['blockers'][] = 'Read-only DEMO position GET failed or could not be assessed.';
                            }
                        }
                    } catch (Throwable $e) {
                        $result['blockers'][] = 'Authenticated DEMO account GET failed.';
                    }
                }
            }
        }
        // Always retain the hard execution gate regardless of success.
        $result['blockers'][] = 'Account-wide position mode, trading permissions, certified leverage, freshness and executable endpoint remain unverified.';
        $result['blockers'] = array_values(array_unique($result['blockers']));
        return $result;
    }

    public function submit(BotManualCoinTradeIntent $intent): never
    {
        throw new \LogicException('Read-only market/account inspection never authorizes manual coin exchange orders.');
    }
}
