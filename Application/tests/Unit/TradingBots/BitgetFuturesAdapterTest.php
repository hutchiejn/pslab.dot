<?php

namespace Tests\Unit\TradingBots;

use App\Models\ExchangeApiKey;
use App\Services\Exchanges\Bitget\Adapters\BitgetFuturesAdapter;
use App\Services\Exchanges\ExchangeSettingsService;
use DomainException;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;

class BitgetFuturesAdapterTest extends TestCase
{
    public function test_incomplete_position_rows_never_report_flat(): void
    {
        foreach ([['total' => '0'], [['symbol' => 'BTCUSDT']], [['symbol' => 'BTCUSDT', 'total' => 'unknown']], [null]] as $rows) {
            $history = [];
            $adapter = $this->makeAdapter([$this->jsonResponse(['code' => '00000', 'msg' => 'success', 'data' => $rows])], $history);

            $response = $adapter->position($this->account(), 'BTCUSDT');

            $this->assertFalse($response['ok']);
            $this->assertArrayNotHasKey('normalized_position', $response['data']);
        }
    }

    public function test_successful_empty_position_list_reports_explicit_flat_quantity(): void
    {
        $history = [];
        $adapter = $this->makeAdapter([$this->jsonResponse(['code' => '00000', 'msg' => 'success', 'data' => []])], $history);

        $response = $adapter->position($this->account(), 'BTCUSDT');

        $this->assertTrue($response['ok']);
        $this->assertSame(0.0, $response['data']['normalized_position']['quantity']);
    }

    public function test_isolated_testnet_endpoint_requires_demo_mode_and_approved_origin(): void
    {
        $adapter = new BitgetFuturesAdapter($this->makeSettings());
        $adapter->assertTestnetEndpoint($this->account());
        $this->addToAssertionCount(1);

        foreach ([
            ['is_live' => true, 'testnet_base_url' => 'https://api.bitget.com'],
            ['is_live' => false, 'testnet_base_url' => 'https://api.bitget.com.evil.example'],
        ] as $case) {
            $account = $this->account();
            $account->is_live = $case['is_live'];

            try {
                (new BitgetFuturesAdapter($this->makeSettings([
                    'testnet_base_url' => $case['testnet_base_url'],
                ])))->assertTestnetEndpoint($account);
                $this->fail('An unsafe Bitget Futures endpoint was accepted.');
            } catch (DomainException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_signed_demo_position_request_includes_paptrading_header(): void
    {
        $history = [];
        $adapter = $this->makeAdapter([
            $this->jsonResponse([
                'code' => '00000',
                'msg' => 'success',
                'data' => [],
            ]),
        ], $history);

        $adapter->position($this->account(), 'BTCUSDT');

        $this->assertCount(1, $history);
        $this->assertSame('1', $history[0]['request']->getHeaderLine('paptrading'));
        $this->assertFalse($history[0]['options']['allow_redirects']);
    }

    public function test_change_leverage_uses_long_and_short_leverage_for_hedge_mode(): void
    {
        $history = [];
        $adapter = $this->makeAdapter([
            $this->jsonResponse([
                'code' => '00000',
                'msg' => 'success',
                'data' => [],
            ]),
            $this->jsonResponse([
                'code' => '00000',
                'msg' => 'success',
                'data' => [
                    'posMode' => 'hedge_mode',
                ],
            ]),
            $this->jsonResponse([
                'code' => '00000',
                'msg' => 'success',
                'data' => [
                    'symbol' => 'BTCUSDT',
                    'longLeverage' => '10',
                    'shortLeverage' => '10',
                ],
            ]),
        ], $history);

        $response = $adapter->changeLeverage($this->account(), 'BTCUSDT', 10, 'isolated');

        $marginPayload = $this->requestJsonForPath($history, '/api/v2/mix/account/set-margin-mode');
        $payload = $this->requestJsonForPath($history, '/api/v2/mix/account/set-leverage');

        $this->assertTrue($response['ok']);
        $this->assertSame('isolated', $marginPayload['marginMode']);
        $this->assertSame('BTCUSDT', $marginPayload['symbol']);
        $this->assertSame('10', $payload['longLeverage']);
        $this->assertSame('10', $payload['shortLeverage']);
        $this->assertArrayNotHasKey('leverage', $payload);
    }

    public function test_change_leverage_retries_with_hedge_payload_after_bitget_40774_response(): void
    {
        $history = [];
        $adapter = $this->makeAdapter([
            $this->jsonResponse([
                'code' => '00000',
                'msg' => 'success',
                'data' => [],
            ]),
            $this->jsonResponse([
                'code' => '00000',
                'msg' => 'success',
                'data' => [
                    'posMode' => 'one_way_mode',
                ],
            ]),
            $this->jsonResponse([
                'code' => '40774',
                'msg' => 'The order type for unilateral position must also be the unilateral position type.',
                'data' => [],
            ], 400),
            $this->jsonResponse([
                'code' => '00000',
                'msg' => 'success',
                'data' => [
                    'symbol' => 'BTCUSDT',
                    'longLeverage' => '10',
                    'shortLeverage' => '10',
                ],
            ]),
        ], $history);

        $response = $adapter->changeLeverage($this->account(), 'BTCUSDT', 10, 'isolated');

        $payloads = $this->requestJsonsForPath($history, '/api/v2/mix/account/set-leverage');

        $this->assertTrue($response['ok']);
        $this->assertCount(2, $payloads);
        $this->assertSame('10', $payloads[0]['leverage']);
        $this->assertArrayNotHasKey('longLeverage', $payloads[0]);
        $this->assertSame('10', $payloads[1]['longLeverage']);
        $this->assertSame('10', $payloads[1]['shortLeverage']);
        $this->assertArrayNotHasKey('leverage', $payloads[1]);
    }

    public function test_place_market_order_uses_trade_side_for_hedge_mode_open_orders(): void
    {
        $history = [];
        $adapter = $this->makeAdapter([
            $this->jsonResponse([
                'code' => '00000',
                'msg' => 'success',
                'data' => [
                    'posMode' => 'hedge_mode',
                ],
            ]),
            $this->jsonResponse([
                'code' => '00000',
                'msg' => 'success',
                'data' => [
                    'clientOid' => 'bitget-open-1',
                    'orderId' => '12345',
                ],
            ]),
        ], $history);

        $response = $adapter->placeMarketOrder($this->account(), [
            'symbol' => 'BTCUSDT',
            'side' => 'BUY',
            'quantity' => '0.02',
            'margin_mode' => 'isolated',
            'reduce_only' => false,
            'client_order_id' => 'bitget-open-1',
        ]);

        $payload = $this->requestJsonForPath($history, '/api/v2/mix/order/place-order');

        $this->assertTrue($response['ok']);
        $this->assertSame('buy', $payload['side']);
        $this->assertSame('open', $payload['tradeSide']);
        $this->assertArrayNotHasKey('reduceOnly', $payload);
    }

    public function test_place_market_order_uses_trade_side_for_hedge_mode_close_orders(): void
    {
        $history = [];
        $adapter = $this->makeAdapter([
            $this->jsonResponse([
                'code' => '00000',
                'msg' => 'success',
                'data' => [
                    'posMode' => 'hedge_mode',
                ],
            ]),
            $this->jsonResponse([
                'code' => '00000',
                'msg' => 'success',
                'data' => [
                    [
                        'symbol' => 'BTCUSDT',
                        'holdSide' => 'long',
                        'total' => '0.02',
                        'openPriceAvg' => '50000',
                        'markPrice' => '50010',
                        'unrealizedPL' => '1.5',
                    ],
                ],
            ]),
            $this->jsonResponse([
                'code' => '00000',
                'msg' => 'success',
                'data' => [
                    'clientOid' => 'bitget-close-1',
                    'orderId' => '12346',
                ],
            ]),
        ], $history);

        $response = $adapter->placeMarketOrder($this->account(), [
            'symbol' => 'BTCUSDT',
            'side' => 'SELL',
            'quantity' => '0.02',
            'reduce_only' => true,
            'client_order_id' => 'bitget-close-1',
        ]);

        $payload = $this->requestJsonForPath($history, '/api/v2/mix/order/place-order');

        $this->assertTrue($response['ok']);
        $this->assertSame('buy', $payload['side']);
        $this->assertSame('close', $payload['tradeSide']);
        $this->assertArrayNotHasKey('reduceOnly', $payload);
    }

    public function test_place_market_order_uses_reduce_only_for_one_way_mode_close_orders(): void
    {
        $history = [];
        $adapter = $this->makeAdapter([
            $this->jsonResponse([
                'code' => '00000',
                'msg' => 'success',
                'data' => [
                    'posMode' => 'one_way_mode',
                ],
            ]),
            $this->jsonResponse([
                'code' => '00000',
                'msg' => 'success',
                'data' => [
                    'clientOid' => 'bitget-close-2',
                    'orderId' => '12347',
                ],
            ]),
        ], $history);

        $response = $adapter->placeMarketOrder($this->account(), [
            'symbol' => 'BTCUSDT',
            'side' => 'SELL',
            'quantity' => '0.02',
            'reduce_only' => true,
            'client_order_id' => 'bitget-close-2',
        ]);

        $payload = $this->requestJsonForPath($history, '/api/v2/mix/order/place-order');

        $this->assertTrue($response['ok']);
        $this->assertSame('sell', $payload['side']);
        $this->assertSame('YES', $payload['reduceOnly']);
        $this->assertArrayNotHasKey('tradeSide', $payload);
    }

    public function test_place_market_order_retries_with_one_way_payload_after_bitget_40774_response(): void
    {
        $history = [];
        $adapter = $this->makeAdapter([
            $this->jsonResponse([
                'code' => '00000',
                'msg' => 'success',
                'data' => [
                    'posMode' => 'hedge_mode',
                ],
            ]),
            $this->jsonResponse([
                'code' => '40774',
                'msg' => 'The order type for unilateral position must also be the unilateral position type.',
                'data' => [],
            ], 400),
            $this->jsonResponse([
                'code' => '00000',
                'msg' => 'success',
                'data' => [
                    'clientOid' => 'bitget-open-retry',
                    'orderId' => '12348',
                ],
            ]),
        ], $history);

        $response = $adapter->placeMarketOrder($this->account(), [
            'symbol' => 'BTCUSDT',
            'side' => 'BUY',
            'quantity' => '0.02',
            'margin_mode' => 'isolated',
            'reduce_only' => false,
            'client_order_id' => 'bitget-open-retry',
        ]);

        $payloads = $this->requestJsonsForPath($history, '/api/v2/mix/order/place-order');

        $this->assertTrue($response['ok']);
        $this->assertCount(2, $payloads);
        $this->assertSame('open', $payloads[0]['tradeSide']);
        $this->assertArrayNotHasKey('reduceOnly', $payloads[0]);
        $this->assertArrayNotHasKey('tradeSide', $payloads[1]);
        $this->assertArrayNotHasKey('reduceOnly', $payloads[1]);
        $this->assertSame('buy', $payloads[1]['side']);
    }

    public function test_close_order_details_normalizes_filled_order_when_exchange_order_id_is_used(): void
    {
        $history = [];
        $adapter = $this->makeAdapter([
            $this->jsonResponse([
                'code' => '00000',
                'msg' => 'success',
                'data' => [
                    'symbol' => 'BTCUSDT',
                    'size' => '0.0012',
                    'orderId' => '1436179818013458433',
                    'clientOid' => 'psl_5_1778137871_close',
                    'baseVolume' => '0.0012',
                    'priceAvg' => '81439.5',
                    'fee' => '-0.05863644',
                    'state' => 'filled',
                    'side' => 'buy',
                    'totalProfits' => '0.0894',
                    'posSide' => 'long',
                    'quoteVolume' => '97.7274',
                    'orderType' => 'market',
                    'tradeSide' => 'close',
                    'posMode' => 'hedge_mode',
                ],
            ]),
            $this->jsonResponse([
                'code' => '00000',
                'msg' => 'success',
                'data' => [
                    'fillList' => [
                        [
                            'tradeId' => 'fill-1',
                            'symbol' => 'BTCUSDT',
                            'orderId' => '1436179818013458433',
                            'price' => '81439.5',
                            'baseVolume' => '0.0012',
                            'quoteVolume' => '97.7274',
                            'feeDetail' => [
                                [
                                    'feeCoin' => 'USDT',
                                    'totalFee' => '-0.05863644',
                                ],
                            ],
                            'side' => 'buy',
                            'tradeSide' => 'close',
                            'posMode' => 'hedge_mode',
                        ],
                    ],
                ],
            ]),
        ], $history);

        $response = $adapter->closeOrderDetails(
            $this->account(),
            'BTCUSDT',
            'psl_5_1778137871_close',
            '1436179818013458433'
        );

        $this->assertTrue($response['ok']);
        $this->assertSame('success', $response['status']);
        $this->assertSame('FILLED', $response['data']['order_status']);
        $this->assertSame('1436179818013458433', $response['data']['exchange_order_id']);
        $this->assertSame('psl_5_1778137871_close', $response['data']['client_order_id']);
        $this->assertEqualsWithDelta(81439.5, $response['data']['price_exit'], 0.00000001);
        $this->assertEqualsWithDelta(0.0012, $response['data']['executed_qty'], 0.00000001);
        $this->assertEqualsWithDelta(97.7274, $response['data']['quote_qty'], 0.00000001);
        $this->assertEqualsWithDelta(0.05863644, $response['data']['fee_total'], 0.00000001);
        $this->assertSame('USDT', $response['data']['fee_asset']);
    }

    public function test_close_order_details_includes_opening_fee_and_funding_in_net_pnl(): void
    {
        $history = [];
        $adapter = $this->makeAdapter([
            $this->jsonResponse([
                'code' => '00000',
                'msg' => 'success',
                'data' => [
                    'symbol' => 'BTCUSDT',
                    'size' => '0.2584',
                    'orderId' => '1442720027274313729',
                    'clientOid' => 'psl-close-2',
                    'baseVolume' => '0.2584',
                    'priceAvg' => '77285.9',
                    'state' => 'filled',
                    'side' => 'sell',
                    'totalProfits' => '24.05704',
                    'posSide' => 'short',
                    'quoteVolume' => '19970.6765',
                    'orderType' => 'market',
                    'tradeSide' => 'close',
                    'posMode' => 'hedge_mode',
                    'cTime' => '1779697179626',
                    'uTime' => '1779697179686',
                ],
            ]),
            $this->jsonResponse([
                'code' => '00000',
                'msg' => 'success',
                'data' => [
                    'fillList' => [
                        [
                            'tradeId' => 'fill-2',
                            'symbol' => 'BTCUSDT',
                            'orderId' => '1442720027274313729',
                            'price' => '77285.9',
                            'baseVolume' => '0.2584',
                            'quoteVolume' => '19970.6765',
                            'feeDetail' => [
                                [
                                    'feeCoin' => 'USDT',
                                    'totalFee' => '-11.98240593',
                                ],
                            ],
                            'profit' => '24.05704',
                            'side' => 'sell',
                            'tradeSide' => 'close',
                            'posMode' => 'hedge_mode',
                            'cTime' => '1779697179679',
                        ],
                    ],
                ],
            ]),
            $this->jsonResponse([
                'code' => '00000',
                'msg' => 'success',
                'data' => [
                    'bills' => [],
                ],
            ]),
            $this->jsonResponse([
                'code' => '00000',
                'msg' => 'success',
                'data' => [
                    'bills' => [],
                ],
            ]),
            $this->jsonResponse([
                'code' => '00000',
                'msg' => 'success',
                'data' => [
                    'bills' => [],
                ],
            ]),
            $this->jsonResponse([
                'code' => '00000',
                'msg' => 'success',
                'data' => [
                    'bills' => [
                        [
                            'symbol' => 'BTCUSDT',
                            'coin' => 'USDT',
                            'businessType' => 'contract_settle_fee',
                            'amount' => '0.25991810',
                            'fee' => '0',
                            'cTime' => '1779696003152',
                        ],
                        [
                            'symbol' => 'BTCUSDT',
                            'coin' => 'USDT',
                            'businessType' => 'contract_settle_fee',
                            'amount' => '0.19997576',
                            'fee' => '0',
                            'cTime' => '1779692403254',
                        ],
                    ],
                ],
            ]),
            $this->jsonResponse([
                'code' => '00000',
                'msg' => 'success',
                'data' => [
                    'bills' => [
                        [
                            'symbol' => 'BTCUSDT',
                            'coin' => 'USDT',
                            'businessType' => 'open_short',
                            'amount' => '0',
                            'fee' => '-11.99684016',
                            'cTime' => '1779691391000',
                        ],
                    ],
                ],
            ]),
            $this->jsonResponse([
                'code' => '00000',
                'msg' => 'success',
                'data' => [
                    'bills' => [],
                ],
            ]),
            $this->jsonResponse([
                'code' => '00000',
                'msg' => 'success',
                'data' => [
                    'bills' => [],
                ],
            ]),
            $this->jsonResponse([
                'code' => '00000',
                'msg' => 'success',
                'data' => [
                    'bills' => [],
                ],
            ]),
        ], $history);

        $response = $adapter->closeOrderDetails(
            $this->account(),
            'BTCUSDT',
            'psl-close-2',
            '1442720027274313729'
        );

        $this->assertTrue($response['ok']);
        $this->assertSame('success', $response['status']);
        $this->assertEqualsWithDelta(24.05704, $response['data']['closing_pnl'], 0.00000001);
        $this->assertEqualsWithDelta(11.98240593, $response['data']['fee_total'], 0.00000001);
        $this->assertEqualsWithDelta(0.45989386, $response['data']['funding_fee_total'], 0.00000001);
        $this->assertEqualsWithDelta(11.99684016, $response['data']['opening_fee_total'], 0.00000001);
        $this->assertEqualsWithDelta(0.53768777, $response['data']['net_pnl'], 0.00000001);
    }

    public function test_public_dns_resolution_pins_bitget_host_when_lookup_succeeds(): void
    {
        $adapter = new class($this->makeSettings()) extends BitgetFuturesAdapter {
            public function curlOptionsFor(string $url): array
            {
                return $this->withPublicDnsResolution($url, []);
            }

            protected function resolveHostViaPublicDns(?string $host): ?string
            {
                return $host === 'api.bitget.com' ? '172.67.74.61' : null;
            }

            protected function resolveHostIpsViaPublicDns(?string $host): array
            {
                return [];
            }
        };

        $options = $adapter->curlOptionsFor('https://api.bitget.com/api/v2/mix/account/accounts');

        $this->assertSame(['api.bitget.com:443:172.67.74.61'], $options['curl'][CURLOPT_RESOLVE]);
    }

    public function test_connection_retries_without_public_dns_pin_when_pinned_host_times_out(): void
    {
        $history = [];
        $mock = new MockHandler([
            new ConnectException(
                'cURL error 28: Failed to connect to api.bitget.com port 443 after 21177 ms: Couldn\'t connect to server',
                new Request('GET', 'https://api.bitget.com/api/v2/mix/account/accounts')
            ),
            $this->jsonResponse([
                'code' => '00000',
                'msg' => 'success',
                'data' => [
                    'list' => [],
                ],
            ]),
        ]);
        $stack = HandlerStack::create($mock);
        $stack->push(Middleware::history($history));
        $adapter = new class($this->makeSettings(), new Client([
            'handler' => $stack,
            'http_errors' => false,
        ])) extends BitgetFuturesAdapter {
            protected function resolveHostViaPublicDns(?string $host): ?string
            {
                return $host === 'api.bitget.com' ? '172.67.74.61' : null;
            }

            protected function resolveHostIpsViaPublicDns(?string $host): array
            {
                return [];
            }
        };

        $response = $adapter->testConnection($this->account());

        $this->assertTrue($response['ok']);
        $this->assertTrue($response['dns_resolve_fallback']);
        $this->assertSame(['api.bitget.com:443:172.67.74.61'], $history[0]['options']['curl'][CURLOPT_RESOLVE]);
        $this->assertArrayNotHasKey(CURLOPT_RESOLVE, $history[1]['options']['curl'] ?? []);
    }

    public function test_connection_retries_with_next_public_dns_ip_before_local_dns_when_pinned_host_times_out(): void
    {
        $history = [];
        $mock = new MockHandler([
            new ConnectException(
                'cURL error 28: Failed to connect to api.bitget.com port 443 after 21177 ms: Couldn\'t connect to server',
                new Request('GET', 'https://api.bitget.com/api/v2/mix/account/accounts')
            ),
            $this->jsonResponse([
                'code' => '00000',
                'msg' => 'success',
                'data' => [
                    'list' => [],
                ],
            ]),
        ]);
        $stack = HandlerStack::create($mock);
        $stack->push(Middleware::history($history));
        $adapter = new class($this->makeSettings(), new Client([
            'handler' => $stack,
            'http_errors' => false,
        ])) extends BitgetFuturesAdapter {
            protected function resolveHostViaPublicDns(?string $host): ?string
            {
                return $host === 'api.bitget.com' ? '172.67.74.61' : null;
            }

            protected function resolveHostIpsViaPublicDns(?string $host): array
            {
                return $host === 'api.bitget.com'
                    ? ['172.67.74.61', '104.26.13.45']
                    : [];
            }
        };

        $response = $adapter->testConnection($this->account());

        $this->assertTrue($response['ok']);
        $this->assertTrue($response['dns_resolve_fallback']);
        $this->assertSame(['api.bitget.com:443:172.67.74.61'], $history[0]['options']['curl'][CURLOPT_RESOLVE]);
        $this->assertSame(['api.bitget.com:443:104.26.13.45'], $history[1]['options']['curl'][CURLOPT_RESOLVE]);
    }

    protected function jsonResponse(array $payload, int $status = 200): Response
    {
        return new Response($status, ['Content-Type' => 'application/json'], json_encode($payload));
    }

    protected function requestJsonForPath(array $history, string $path): array
    {
        return $this->requestJsonsForPath($history, $path)[0];
    }

    protected function requestJsonsForPath(array $history, string $path): array
    {
        $paths = [];
        $matches = [];

        foreach ($history as $transaction) {
            $requestPath = (string) $transaction['request']->getUri();
            $paths[] = $requestPath;

            if (!str_contains($requestPath, $path)) {
                continue;
            }

            $body = (string) ($transaction['options']['body'] ?? $transaction['request']->getBody());
            $decoded = json_decode($body, true);

            $this->assertIsArray($decoded);

            $matches[] = $decoded;
        }

        if ($matches !== []) {
            return $matches;
        }

        $this->fail('No request matched path: ' . $path . '. Seen: ' . json_encode($paths));
    }

    protected function account(): ExchangeApiKey
    {
        $account = new ExchangeApiKey();
        $account->setRawAttributes([
            'key' => 'test-key-1234567',
            'secret' => 'test-secret-12345',
            'passphrase' => 'test-passphrase',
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
                return array_merge(self::BITGET_FUTURES_DEFAULTS, $this->overrides);
            }

            public function baseUrlForExchangeName(string $exchangeName, string $mode): string
            {
                $settings = $this->forExchangeName($exchangeName);

                return rtrim((string) ($mode === 'live'
                    ? $settings['live_base_url']
                    : $settings['testnet_base_url']), '/');
            }
        };
    }

    protected function makeAdapter(array $responses, array &$history): BitgetFuturesAdapter
    {
        $mock = new MockHandler($responses);
        $stack = HandlerStack::create($mock);
        $stack->push(Middleware::history($history));

        return new class($this->makeSettings(), new Client([
            'handler' => $stack,
            'http_errors' => false,
        ])) extends BitgetFuturesAdapter {
            protected function resolveHostViaPublicDns(?string $host): ?string
            {
                return null;
            }

            protected function resolveHostIpsViaPublicDns(?string $host): array
            {
                return [];
            }
        };
    }
}
