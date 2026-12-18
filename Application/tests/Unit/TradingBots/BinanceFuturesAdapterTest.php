<?php

namespace Tests\Unit\TradingBots;

use App\Models\ExchangeApiKey;
use App\Services\Exchanges\Binance\Adapters\BinanceFuturesAdapter;
use App\Services\Exchanges\ExchangeSettingsService;
use DomainException;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;

class BinanceFuturesAdapterTest extends TestCase
{
    public function test_isolated_testnet_endpoint_accepts_only_recognized_binance_origins(): void
    {
        $adapter = new BinanceFuturesAdapter($this->makeSettings());
        $adapter->assertTestnetEndpoint($this->account());

        $demoAdapter = new BinanceFuturesAdapter($this->makeSettings([
            'testnet_base_url' => 'https://demo-fapi.binance.com',
            'demo_base_url' => 'https://demo-fapi.binance.com',
        ]));
        $demoAdapter->assertTestnetEndpoint($this->account());

        $this->addToAssertionCount(2);
    }

    public function test_isolated_testnet_endpoint_rejects_live_and_deceptive_origins_without_http(): void
    {
        foreach ([
            'https://fapi.binance.com',
            'https://testnet.binancefuture.com.evil.example',
            'http://testnet.binancefuture.com',
            'https://user@testnet.binancefuture.com',
            'https://testnet.binancefuture.com:444',
            'https://testnet.binancefuture.com/unsafe',
            'https://testnet.binancefuture.com?next=evil',
        ] as $unsafeEndpoint) {
            $history = [];
            $adapter = $this->makeAdapter([], $history);
            $account = $this->account();
            $account->setAttribute('metadata', ['binance_base_url' => $unsafeEndpoint]);

            try {
                $adapter->assertTestnetEndpoint($account);
                $this->fail('An unsafe Binance Futures endpoint was accepted.');
            } catch (DomainException) {
                $this->assertSame([], $history);
            }
        }

        $liveAccount = $this->account();
        $liveAccount->is_live = true;

        $this->expectException(DomainException::class);
        (new BinanceFuturesAdapter($this->makeSettings()))->assertTestnetEndpoint($liveAccount);
    }

    public function test_signed_payload_adds_hmac_signature(): void
    {
        $adapter = new BinanceFuturesAdapter($this->makeSettings());

        $payload = $adapter->signedPayload([
            'symbol' => 'BTCUSDT',
            'side' => 'BUY',
            'type' => 'MARKET',
            'timestamp' => 1700000000000,
        ], 'test-secret');

        $this->assertSame('BTCUSDT', $payload['symbol']);
        $this->assertSame(5000, $payload['recvWindow']);
        $this->assertSame('942731cbecb97d90369a42381d19666b49b35bd53d3504cec478c44a9c9171c4', $payload['signature']);
    }

    public function test_position_timestamp_recovery_signs_one_reduce_only_close_with_binance_time(): void
    {
        $history = [];
        $serverTime = (int) (microtime(true) * 1000) + 8000;
        $adapter = $this->makeAdapter([
            $this->jsonResponse(['code' => -1021, 'msg' => 'Timestamp for this request is outside of the recvWindow.'], 400),
            $this->jsonResponse(['serverTime' => $serverTime]),
            $this->jsonResponse([['symbol' => 'ETHUSDT', 'positionAmt' => '-0.02']]),
            $this->jsonResponse(['orderId' => 123, 'status' => 'FILLED', 'executedQty' => '0.02', 'avgPrice' => '3000']),
        ], $history);
        $account = $this->account();
        $account->setAttribute('metadata', ['binance_base_url' => 'https://demo-fapi.binance.com']);

        $position = $adapter->position($account, 'ETHUSDT');
        $this->assertTrue($position['ok'], $position['message'] ?? '');
        $this->assertSame(-0.02, $position['data']['normalized_position']['quantity']);
        $order = $adapter->placeMarketOrder($account, [
            'symbol' => 'ETHUSDT', 'side' => 'BUY', 'quantity' => '0.02',
            'reduce_only' => true, 'client_order_id' => 'fixture-close',
        ]);
        $this->assertTrue($order['ok']);
        $this->assertSame(['GET', 'GET', 'GET', 'POST'], array_map(fn ($entry) => $entry['request']->getMethod(), $history));
        $this->assertSame(['/fapi/v3/positionRisk', '/fapi/v1/time', '/fapi/v3/positionRisk', '/fapi/v1/order'],
            array_map(fn ($entry) => $entry['request']->getUri()->getPath(), $history));
        foreach ($history as $entry) {
            $this->assertSame('demo-fapi.binance.com', $entry['request']->getUri()->getHost());
        }
        $this->assertFalse($history[1]['request']->hasHeader('X-MBX-APIKEY'));
        $this->assertSame('', $history[1]['request']->getUri()->getQuery());

        foreach ([$history[2]['request'], $history[3]['request']] as $request) {
            parse_str($request->getMethod() === 'GET' ? $request->getUri()->getQuery() : (string) $request->getBody(), $params);
            $this->assertGreaterThanOrEqual($serverTime, (int) $params['timestamp']);
            $this->assertSame('5000', $params['recvWindow']);
            $signature = $params['signature'];
            unset($params['signature']);
            $this->assertSame(hash_hmac('sha256', http_build_query($params, '', '&', PHP_QUERY_RFC3986), $account->secret), $signature);
        }
        $this->assertSame('true', $params['reduceOnly']);
    }

    public function test_position_remains_unverified_if_timestamp_recovery_fails(): void
    {
        foreach ([(int) (microtime(true) * 1000), 'unavailable'] as $serverTime) {
            $history = [];
            $error = ['code' => -1021, 'msg' => 'Timestamp for this request is outside of the recvWindow.'];
            $adapter = $this->makeAdapter([
                $this->jsonResponse($error, 400),
                $this->jsonResponse(['serverTime' => $serverTime]),
                $this->jsonResponse($error, 400),
            ], $history);

            $position = $adapter->position($this->account(), 'ETHUSDT');

            $this->assertFalse($position['ok']);
            $this->assertSame([], $position['data']);
            $this->assertStringContainsString('Binance -1021', $position['message']);
            $this->assertCount(is_int($serverTime) ? 3 : 2, $history);
        }
    }

    public function test_rejected_close_order_does_not_trigger_a_timestamp_retry(): void
    {
        $history = [];
        $adapter = $this->makeAdapter([
            $this->jsonResponse(['code' => -1021, 'msg' => 'Timestamp for this request is outside of the recvWindow.'], 400),
        ], $history);

        $result = $adapter->placeMarketOrder($this->account(), [
            'symbol' => 'ETHUSDT', 'side' => 'BUY', 'quantity' => '0.02',
            'reduce_only' => true, 'client_order_id' => 'fixture-close',
        ]);

        $this->assertFalse($result['ok']);
        $this->assertSame(-1021, $result['data']['code']);
        $this->assertCount(1, $history);
        $this->assertSame('POST', $history[0]['request']->getMethod());
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('positionRiskResponses')]
    public function test_position_risk_accepts_only_verifiable_quantities(string $body, int $status, ?float $quantity): void
    {
        $history = [];
        $adapter = $this->makeAdapter([new Response($status, ['Content-Type' => 'application/json'], $body)], $history);

        $result = $adapter->position($this->account(), 'BTCUSDT');

        $this->assertSame($quantity !== null, $result['ok']);
        $this->assertSame($quantity, $result['data']['normalized_position']['quantity'] ?? null);
        $this->assertCount(1, $history);
        $this->assertSame('GET', $history[0]['request']->getMethod());
        $this->assertSame('/fapi/v3/positionRisk', $history[0]['request']->getUri()->getPath());
    }

    public static function positionRiskResponses(): array
    {
        return [
            'flat list' => ["[\n]", 200, 0.0],
            'matching zero' => ['[{"symbol":"BTCUSDT","positionAmt":"0"}]', 200, 0.0],
            'matching short' => ['[{"symbol":"BTCUSDT","positionAmt":"-0.025"}]', 200, -0.025],
            'empty object' => ['{}', 200, null],
            'numeric-key object' => ['{"0":{"symbol":"BTCUSDT","positionAmt":"0"}}', 200, null],
            'different symbol' => ['[{"symbol":"ETHUSDT","positionAmt":"0"}]', 200, null],
            'missing quantity' => ['[{"symbol":"BTCUSDT"}]', 200, null],
            'invalid quantity' => ['[{"symbol":"BTCUSDT","positionAmt":"invalid"}]', 200, null],
            'non-finite quantity' => ['[{"symbol":"BTCUSDT","positionAmt":"1e999"}]', 200, null],
            'failed HTTP response' => ['[]', 503, null],
        ];
    }

    public function test_close_order_details_includes_funding_and_trading_fee_components_in_net_pnl(): void
    {
        $history = [];
        $adapter = $this->makeAdapter([
            $this->jsonResponse([
                'orderId' => 9001,
                'clientOrderId' => 'client-close-1',
                'symbol' => 'BTCUSDT',
                'status' => 'FILLED',
                'avgPrice' => '70000',
                'executedQty' => '0.02',
                'cumQuote' => '1400',
                'updateTime' => 1710000000000,
            ]),
            $this->jsonResponse([
                [
                    'id' => 1001,
                    'symbol' => 'BTCUSDT',
                    'price' => '69900',
                    'qty' => '0.01',
                    'time' => 1709999999000,
                    'realizedPnl' => '-17',
                    'commission' => '0.36',
                    'commissionAsset' => 'USDT',
                ],
                [
                    'id' => 1002,
                    'symbol' => 'BTCUSDT',
                    'price' => '70100',
                    'qty' => '0.01',
                    'time' => 1710000000000,
                    'realizedPnl' => '-18.16',
                    'commission' => '0.36',
                    'commissionAsset' => 'USDT',
                ],
            ]),
            $this->jsonResponse([
                [
                    'symbol' => 'BTCUSDT',
                    'incomeType' => 'REALIZED_PNL',
                    'income' => '-17',
                    'asset' => 'USDT',
                    'tradeId' => '1001',
                    'time' => 1709999999000,
                ],
                [
                    'symbol' => 'BTCUSDT',
                    'incomeType' => 'REALIZED_PNL',
                    'income' => '-18.16',
                    'asset' => 'USDT',
                    'tradeId' => '1002',
                    'time' => 1710000000000,
                ],
                [
                    'symbol' => 'BTCUSDT',
                    'incomeType' => 'COMMISSION',
                    'income' => '-0.36',
                    'asset' => 'USDT',
                    'tradeId' => '1001',
                    'time' => 1709999999000,
                ],
                [
                    'symbol' => 'BTCUSDT',
                    'incomeType' => 'COMMISSION',
                    'income' => '-0.36',
                    'asset' => 'USDT',
                    'tradeId' => '1002',
                    'time' => 1710000000000,
                ],
                [
                    'symbol' => 'BTCUSDT',
                    'incomeType' => 'COMMISSION',
                    'income' => '-0.91',
                    'asset' => 'USDT',
                    'tradeId' => '99001',
                    'time' => 1709998000000,
                ],
                [
                    'symbol' => 'BTCUSDT',
                    'incomeType' => 'FUNDING_FEE',
                    'income' => '-5.33',
                    'asset' => 'USDT',
                    'tradeId' => '',
                    'time' => 1709996400000,
                ],
            ]),
        ], $history);

        $response = $adapter->closeOrderDetails($this->account(), 'BTCUSDT', 'client-close-1');

        $this->assertTrue($response['ok']);
        $this->assertSame('success', $response['status']);
        $this->assertSame(-41.21, $response['data']['net_pnl']);
        $this->assertSame(-35.16, $response['data']['closing_pnl']);
        $this->assertSame(-5.33, $response['data']['funding_fee_total']);
        $this->assertSame(-0.72, $response['data']['commission_income_total']);
        $this->assertSame(0.72, $response['data']['fee_total']);
        $this->assertCount(3, $response['data']['commission_rows']);
        $this->assertSame('/fapi/v1/income', $history[2]['request']->getUri()->getPath());
        $this->assertStringContainsString('startTime=', (string) $history[2]['request']->getUri());
        $this->assertStringContainsString('endTime=', (string) $history[2]['request']->getUri());
    }

    public function test_open_market_order_sets_isolated_margin_before_order(): void
    {
        $history = [];
        $adapter = $this->makeAdapter([
            $this->jsonResponse(['code' => 200, 'msg' => 'success']),
            $this->jsonResponse([
                'orderId' => 123,
                'symbol' => 'BTCUSDT',
                'status' => 'FILLED',
                'executedQty' => '0.01',
            ]),
        ], $history);

        $response = $adapter->placeMarketOrder($this->account(), [
            'symbol' => 'BTCUSDT',
            'side' => 'BUY',
            'quantity' => '0.01',
            'margin_mode' => 'isolated',
            'client_order_id' => 'open-client-1',
        ]);

        $this->assertTrue($response['ok']);
        $this->assertSame('/fapi/v1/marginType', $history[0]['request']->getUri()->getPath());
        $this->assertStringContainsString('marginType=ISOLATED', (string) $history[0]['request']->getBody());
        $this->assertSame('/fapi/v1/order', $history[1]['request']->getUri()->getPath());
    }

    public function test_scale_in_market_order_does_not_reconfigure_an_existing_position(): void
    {
        $history = [];
        $adapter = $this->makeAdapter([
            $this->jsonResponse([
                'orderId' => 124,
                'symbol' => 'BTCUSDT',
                'status' => 'FILLED',
                'executedQty' => '0.01',
            ]),
        ], $history);

        $response = $adapter->placeMarketOrder($this->account(), [
            'symbol' => 'BTCUSDT',
            'side' => 'BUY',
            'quantity' => '0.01',
            'margin_mode' => 'isolated',
            'configure_position' => false,
            'client_order_id' => 'scale-in-client-1',
        ]);

        $this->assertTrue($response['ok']);
        $this->assertCount(1, $history);
        $this->assertSame('/fapi/v1/order', $history[0]['request']->getUri()->getPath());
    }

    public function test_add_margin_cross_position_error_is_user_friendly(): void
    {
        $adapter = $this->makeAdapter([
            $this->jsonResponse([
                'code' => -4096,
                'msg' => 'Add margin only support for isolated position.',
            ], 400),
        ]);

        $response = $adapter->addPositionMargin($this->account(), 'BTCUSDT', '10', 'long');

        $this->assertFalse($response['ok']);
        $this->assertSame(
            'This Binance position is using cross margin. Manual add margin only works for isolated futures positions. Close this position and let the bot open the next trade in isolated margin.',
            $response['message']
        );
    }

    public function test_close_order_details_falls_back_to_trade_realized_minus_fee_when_income_lookup_fails(): void
    {
        $adapter = $this->makeAdapter([
            $this->jsonResponse([
                'orderId' => 9002,
                'clientOrderId' => 'client-close-2',
                'symbol' => 'BTCUSDT',
                'status' => 'FILLED',
                'avgPrice' => '70000',
                'executedQty' => '0.02',
                'cumQuote' => '1400',
                'updateTime' => 1710000000000,
            ]),
            $this->jsonResponse([
                [
                    'id' => 2001,
                    'symbol' => 'BTCUSDT',
                    'price' => '69900',
                    'qty' => '0.01',
                    'time' => 1709999999000,
                    'realizedPnl' => '-17',
                    'commission' => '0.36',
                    'commissionAsset' => 'USDT',
                ],
                [
                    'id' => 2002,
                    'symbol' => 'BTCUSDT',
                    'price' => '70100',
                    'qty' => '0.01',
                    'time' => 1710000000000,
                    'realizedPnl' => '-18.16',
                    'commission' => '0.36',
                    'commissionAsset' => 'USDT',
                ],
            ]),
            new Response(500, ['Content-Type' => 'application/json'], json_encode([
                'code' => -1000,
                'msg' => 'internal error',
            ])),
        ]);

        $response = $adapter->closeOrderDetails($this->account(), 'BTCUSDT', 'client-close-2');

        $this->assertTrue($response['ok']);
        $this->assertSame('success', $response['status']);
        $this->assertSame(-35.88, $response['data']['net_pnl']);
        $this->assertNull($response['data']['funding_fee_total']);
    }

    public function test_close_order_details_returns_pending_when_filled_order_has_no_trade_rows_yet(): void
    {
        $adapter = $this->makeAdapter([
            $this->jsonResponse([
                'orderId' => 9003,
                'clientOrderId' => 'client-close-3',
                'symbol' => 'BTCUSDT',
                'status' => 'FILLED',
                'avgPrice' => '70000',
                'executedQty' => '0.02',
                'cumQuote' => '1400',
                'updateTime' => 1710000000000,
            ]),
            $this->jsonResponse([]),
        ]);

        $response = $adapter->closeOrderDetails($this->account(), 'BTCUSDT', 'client-close-3');

        $this->assertTrue($response['ok']);
        $this->assertSame('pending', $response['status']);
        $this->assertSame('Close order is filled, but Binance trade details are not available yet.', $response['message']);
        $this->assertSame([], $response['data']['trades']);
    }


    public function test_native_stop_and_take_profit_use_binance_algo_service(): void
    {
        $history = [];
        $adapter = $this->makeAdapter([
            $this->jsonResponse([
                'algoId' => 91001,
                'clientAlgoId' => 'pslp-test-sl',
                'algoStatus' => 'NEW',
            ]),
            $this->jsonResponse([
                'algoId' => 91002,
                'clientAlgoId' => 'pslp-test-tp',
                'algoStatus' => 'NEW',
            ]),
        ], $history);

        $sl = $adapter->placeStopLossOrder($this->account(), [
            'symbol' => 'BTCUSDT',
            'side' => 'SELL',
            'quantity' => '0.02',
            'stopPrice' => '49000',
            'clientAlgoId' => 'pslp-test-sl',
        ]);
        $tp = $adapter->placeTakeProfitOrder($this->account(), [
            'symbol' => 'BTCUSDT',
            'side' => 'SELL',
            'quantity' => '0.02',
            'stopPrice' => '55000',
            'clientAlgoId' => 'pslp-test-tp',
        ]);

        $this->assertTrue($sl['ok']);
        $this->assertTrue($tp['ok']);
        $this->assertCount(2, $history);

        parse_str((string) $history[0]['request']->getBody(), $slBody);
        parse_str((string) $history[1]['request']->getBody(), $tpBody);

        $this->assertSame('/fapi/v1/algoOrder', $history[0]['request']->getUri()->getPath());
        $this->assertSame('/fapi/v1/algoOrder', $history[1]['request']->getUri()->getPath());
        $this->assertSame('POST', $history[0]['request']->getMethod());
        $this->assertSame('CONDITIONAL', $slBody['algoType']);
        $this->assertSame('STOP_MARKET', $slBody['type']);
        $this->assertSame('49000', $slBody['triggerPrice']);
        $this->assertSame('true', $slBody['reduceOnly']);
        $this->assertSame('ACK', $slBody['newOrderRespType']);
        $this->assertArrayNotHasKey('stopPrice', $slBody);
        $this->assertSame('TAKE_PROFIT_MARKET', $tpBody['type']);
        $this->assertSame('55000', $tpBody['triggerPrice']);
    }

    public function test_regular_order_endpoint_self_routes_conditional_orders_to_algo_service(): void
    {
        $history = [];
        $mock = new MockHandler([
            $this->jsonResponse([
                'algoId' => 91003,
                'clientAlgoId' => 'legacy-stop-client',
                'algoStatus' => 'NEW',
            ]),
        ]);
        $stack = HandlerStack::create($mock);
        $stack->push(Middleware::history($history));

        $adapter = new class($this->makeSettings(), new Client([
            'handler' => $stack,
            'http_errors' => false,
        ])) extends BinanceFuturesAdapter {
            public function submitLegacyConditionalOrderForTest(ExchangeApiKey $account): array
            {
                return $this->signedRequest($account, 'POST', '/fapi/v1/order', [
                    'symbol' => 'BTCUSDT',
                    'side' => 'SELL',
                    'type' => 'STOP_MARKET',
                    'quantity' => '0.02',
                    'stopPrice' => '49000',
                    'newClientOrderId' => 'legacy-stop-client',
                ]);
            }

            protected function resolveHostViaPublicDns(?string $host): ?string
            {
                return null;
            }
        };

        $response = $adapter->submitLegacyConditionalOrderForTest($this->account());

        $this->assertTrue($response['ok']);
        $this->assertCount(1, $history);
        $this->assertSame('/fapi/v1/algoOrder', $history[0]['request']->getUri()->getPath());

        parse_str((string) $history[0]['request']->getBody(), $body);
        $this->assertSame('CONDITIONAL', $body['algoType']);
        $this->assertSame('STOP_MARKET', $body['type']);
        $this->assertSame('49000', $body['triggerPrice']);
        $this->assertSame('legacy-stop-client', $body['clientAlgoId']);
        $this->assertArrayNotHasKey('stopPrice', $body);
    }

    public function test_cancel_native_protection_prefers_its_client_id_over_a_potentially_swapped_numeric_id(): void
    {
        $history = [];
        $adapter = $this->makeAdapter([
            $this->jsonResponse(['algoStatus' => 'CANCELED']),
        ], $history);

        $result = $adapter->cancelProtectionOrders($this->account(), [
            'provider' => 'binance_futures_algo',
            'stop_loss' => [
                'algo_id' => 999999,
                'client_algo_id' => 'pslp-a1b2c3d4e5f60708-sl-1',
            ],
            'take_profit' => null,
        ]);

        $this->assertTrue($result['ok']);
        $this->assertCount(1, $history);
        $this->assertSame('DELETE', $history[0]['request']->getMethod());
        parse_str((string) $history[0]['request']->getBody(), $payload);
        $this->assertSame('pslp-a1b2c3d4e5f60708-sl-1', $payload['clientAlgoId']);
        $this->assertArrayNotHasKey('algoId', $payload);
    }

    public function test_sync_protection_orders_cancels_only_tracked_algo_orders_and_replaces_them(): void
    {
        $history = [];
        $adapter = $this->makeAdapter([
            $this->jsonResponse(['algoId' => 1001, 'algoStatus' => 'CANCELED']),
            $this->jsonResponse(['algoId' => 1002, 'algoStatus' => 'CANCELED']),
            $this->jsonResponse([
                'algoId' => 2001,
                'clientAlgoId' => 'replacement-sl',
                'algoStatus' => 'NEW',
            ]),
            $this->jsonResponse([
                'algoId' => 2002,
                'clientAlgoId' => 'replacement-tp',
                'algoStatus' => 'NEW',
            ]),
        ], $history);

        $response = $adapter->syncProtectionOrders($this->account(), [
            'symbol' => 'BTCUSDT',
            'owner_key' => 'pslp-a1b2c3d4e5f60708',
            'existing' => [
                'provider' => 'binance_futures_algo',
                'fingerprint' => 'old-fingerprint',
                'status' => 'ok',
                'stop_loss' => [
                    'algo_id' => 1001,
                    'client_algo_id' => 'old-sl',
                ],
                'take_profit' => [
                    'algo_id' => 1002,
                    'client_algo_id' => 'old-tp',
                ],
            ],
            'stop_loss' => [
                'side' => 'SELL',
                'quantity' => '0.03',
                'stopPrice' => '49000',
            ],
            'take_profit' => [
                'side' => 'SELL',
                'quantity' => '0.03',
                'stopPrice' => '56000',
            ],
            'force_replace' => true,
        ]);

        $this->assertTrue($response['ok']);
        $this->assertSame('ok', $response['data']['protection']['status']);
        $this->assertSame(
            BinanceFuturesAdapter::NATIVE_PROTECTION_RELEASE,
            $response['data']['protection']['release']
        );
        $this->assertSame(2001, $response['data']['protection']['stop_loss']['algo_id']);
        $this->assertSame(2002, $response['data']['protection']['take_profit']['algo_id']);
        $this->assertCount(4, $history);

        $paths = array_map(
            fn ($entry) => $entry['request']->getUri()->getPath(),
            $history
        );
        $this->assertSame([
            '/fapi/v1/algoOrder',
            '/fapi/v1/algoOrder',
            '/fapi/v1/algoOrder',
            '/fapi/v1/algoOrder',
        ], $paths);
        $this->assertSame('DELETE', $history[0]['request']->getMethod());
        $this->assertSame('DELETE', $history[1]['request']->getMethod());
        $this->assertSame('POST', $history[2]['request']->getMethod());
        $this->assertSame('POST', $history[3]['request']->getMethod());

        parse_str((string) $history[0]['request']->getBody(), $cancelSlBody);
        parse_str((string) $history[1]['request']->getBody(), $cancelTpBody);
        $this->assertSame('old-sl', (string) $cancelSlBody['clientAlgoId']);
        $this->assertSame('old-tp', (string) $cancelTpBody['clientAlgoId']);
        $this->assertArrayNotHasKey('algoId', $cancelSlBody);
        $this->assertArrayNotHasKey('algoId', $cancelTpBody);

        foreach ($history as $entry) {
            $this->assertNotSame('/fapi/v1/allOpenOrders', $entry['request']->getUri()->getPath());
            $this->assertNotSame('/fapi/v1/algoOpenOrders', $entry['request']->getUri()->getPath());
        }
    }

    public function test_sync_protection_orders_skips_duplicate_exchange_writes_when_state_matches(): void
    {
        $history = [];
        $adapter = $this->makeAdapter([
            $this->jsonResponse([
                'algoId' => 3001,
                'clientAlgoId' => 'stable-sl',
                'algoStatus' => 'NEW',
            ]),
        ], $history);

        $params = [
            'symbol' => 'BTCUSDT',
            'owner_key' => 'pslp-a1b2c3d4e5f60708',
            'existing' => [],
            'stop_loss' => [
                'side' => 'SELL',
                'quantity' => '0.02',
                'stopPrice' => '49000',
            ],
            'take_profit' => null,
            'force_replace' => false,
        ];

        $first = $adapter->syncProtectionOrders($this->account(), $params);
        $this->assertTrue($first['ok']);
        $this->assertCount(1, $history);

        $params['existing'] = $first['data']['protection'];
        $second = $adapter->syncProtectionOrders($this->account(), $params);

        $this->assertTrue($second['ok']);
        $this->assertStringContainsString('already matches', $second['message']);
        $this->assertCount(1, $history);
    }

    protected function makeAdapter(array $responses = [], array &$history = []): BinanceFuturesAdapter
    {
        $mock = new MockHandler($responses);
        $stack = HandlerStack::create($mock);
        $stack->push(Middleware::history($history));

        return new class($this->makeSettings(), new Client([
            'handler' => $stack,
            'http_errors' => false,
        ])) extends BinanceFuturesAdapter {
            protected function resolveHostViaPublicDns(?string $host): ?string
            {
                return null;
            }
        };
    }

    protected function jsonResponse(array $payload, int $status = 200): Response
    {
        return new Response($status, ['Content-Type' => 'application/json'], json_encode($payload));
    }

    protected function account(): ExchangeApiKey
    {
        $account = new ExchangeApiKey();
        $account->setRawAttributes([
            'key' => 'test-key-1234567',
            'secret' => 'test-secret-12345',
            'is_live' => false,
        ]);

        return $account;
    }

    protected function makeSettings(array $overrides = []): ExchangeSettingsService
    {
        return new class($overrides) extends ExchangeSettingsService {
            public function __construct(private array $overrides = [])
            {
            }

            public function forExchangeName(string $exchangeName): array
            {
                return array_merge(self::BINANCE_FUTURES_DEFAULTS, $this->overrides);
            }

            public function baseUrlForExchangeName(string $exchangeName, string $mode): string
            {
                $settings = $this->forExchangeName($exchangeName);

                return rtrim((string) ($mode === 'live'
                    ? $settings['live_base_url']
                    : $settings['testnet_base_url']), '/');
            }

            public function demoBaseUrlForExchangeName(string $exchangeName): string
            {
                $settings = $this->forExchangeName($exchangeName);

                return rtrim((string) ($settings['demo_base_url'] ?? ''), '/');
            }
        };
    }
}
