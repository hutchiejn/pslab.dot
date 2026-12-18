<?php

namespace Tests\Unit\TradingBots;

use App\Models\ExchangeApiKey;
use App\Services\Exchanges\Bybit\Adapters\BybitFuturesAdapter;
use App\Services\Exchanges\ExchangeSettingsService;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;

class BybitFuturesAdapterTest extends TestCase
{
    public function test_verified_empty_position_list_returns_explicit_flat_quantity(): void
    {
        $adapter = $this->makeAdapter([$this->jsonResponse([
            'retCode' => 0, 'retMsg' => 'OK', 'result' => ['list' => []],
        ])]);

        $response = $adapter->position($this->account(), 'BTCUSDT');

        $this->assertTrue($response['ok']);
        $this->assertSame(0.0, $response['data']['normalized_position']['quantity']);
    }

    public function test_incomplete_position_payload_does_not_report_flat(): void
    {
        foreach ([[], ['list' => null], ['list' => [['symbol' => 'BTCUSDT']]]] as $result) {
            $adapter = $this->makeAdapter([$this->jsonResponse([
                'retCode' => 0, 'retMsg' => 'OK', 'result' => $result,
            ])]);
            $response = $adapter->position($this->account(), 'BTCUSDT');

            $this->assertFalse($response['ok']);
            $this->assertArrayNotHasKey('normalized_position', $response['data']);
        }
    }

    public function test_position_recovers_from_bybit_timestamp_rejection_and_signs_the_next_order_with_server_time(): void
    {
        $history = [];
        $serverTime = (int) (microtime(true) * 1000) + 7697;
        $adapter = $this->makeAdapter([
            $this->jsonResponse(['retCode' => 10002, 'retMsg' => 'request time exceeds window', 'time' => $serverTime]),
            $this->jsonResponse(['retCode' => 0, 'result' => ['list' => []]]),
            $this->jsonResponse(['retCode' => 0, 'result' => ['orderId' => 'fixture-order', 'orderLinkId' => 'fixture-open']]),
        ], $history);
        $account = $this->account();
        $account->is_live = true;

        $position = $adapter->position($account, 'ETHUSDT');
        $this->assertTrue($position['ok'], $position['message'] ?? '');
        $this->assertSame(0.0, $position['data']['normalized_position']['quantity']);

        $order = $adapter->placeMarketOrder($account, [
            'symbol' => 'ETHUSDT', 'side' => 'BUY', 'quantity' => '0.01',
            'configure_position' => false, 'client_order_id' => 'fixture-open',
        ]);
        $this->assertTrue($order['ok']);
        $this->assertSame(['GET', 'GET', 'POST'], array_map(fn ($entry) => $entry['request']->getMethod(), $history));
        $this->assertSame((string) $history[0]['request']->getUri(), (string) $history[1]['request']->getUri());
        $this->assertLessThan($serverTime - 5000, (int) $history[0]['request']->getHeaderLine('X-BAPI-TIMESTAMP'));

        foreach ([$history[1]['request'], $history[2]['request']] as $request) {
            $timestamp = $request->getHeaderLine('X-BAPI-TIMESTAMP');
            $window = $request->getHeaderLine('X-BAPI-RECV-WINDOW');
            $payload = $request->getMethod() === 'GET' ? $request->getUri()->getQuery() : (string) $request->getBody();
            $this->assertGreaterThanOrEqual($serverTime, (int) $timestamp);
            $this->assertSame('5000', $window);
            $this->assertSame(
                hash_hmac('sha256', $timestamp . $account->key . $window . $payload, $account->secret),
                $request->getHeaderLine('X-BAPI-SIGN')
            );
        }
    }

    public function test_position_fails_closed_after_one_timestamp_retry_or_without_valid_exchange_time(): void
    {
        foreach ([(int) (microtime(true) * 1000) + 7697, 'invalid'] as $time) {
            $history = [];
            $rejection = ['retCode' => 10002, 'retMsg' => 'request time exceeds window', 'time' => $time];
            $adapter = $this->makeAdapter([
                $this->jsonResponse($rejection),
                $this->jsonResponse($rejection),
            ], $history);

            $position = $adapter->position($this->account(), 'ETHUSDT');

            $this->assertFalse($position['ok']);
            $this->assertArrayNotHasKey('normalized_position', $position['data']);
            $this->assertCount(is_int($time) ? 2 : 1, $history);
        }
    }

    public function test_market_order_is_not_resubmitted_after_bybit_timestamp_rejection(): void
    {
        $history = [];
        $adapter = $this->makeAdapter([
            $this->jsonResponse([
                'retCode' => 10002, 'retMsg' => 'request time exceeds window',
                'time' => (int) (microtime(true) * 1000) + 7697,
            ]),
        ], $history);

        $order = $adapter->placeMarketOrder($this->account(), [
            'symbol' => 'ETHUSDT', 'side' => 'SELL', 'quantity' => '0.01',
            'reduce_only' => true, 'client_order_id' => 'fixture-close',
        ]);

        $this->assertFalse($order['ok']);
        $this->assertSame(10002, $order['data']['retCode']);
        $this->assertCount(1, $history);
        $this->assertSame('POST', $history[0]['request']->getMethod());
    }

    public function test_position_request_is_signed_after_dns_resolution(): void
    {
        $client = new Client(['handler' => HandlerStack::create(new MockHandler([
            $this->jsonResponse(['retCode' => 0, 'result' => ['list' => []]]),
        ]))]);
        $adapter = new class($this->makeSettings(), $client) extends BybitFuturesAdapter {
            private bool $dnsResolved = false;

            protected function withPublicDnsResolution(string $url, array $options = []): array
            {
                $this->dnsResolved = true;

                return $options;
            }

            public function signedHeaders(string $apiKey, string $secret, string $payload, ?int $timestamp = null, int $recvWindow = 5000): array
            {
                TestCase::assertTrue($this->dnsResolved);

                return parent::signedHeaders($apiKey, $secret, $payload, $timestamp, $recvWindow);
            }
        };

        $this->assertTrue($adapter->position($this->account(), 'ETHUSDT')['ok']);
    }

    public function test_signed_headers_match_bybit_hmac_payload_rules(): void
    {
        $adapter = $this->makeAdapter();

        $headers = $adapter->signedHeaders(
            'test-key',
            'test-secret',
            'category=linear&symbol=BTCUSDT',
            1700000000000
        );

        $this->assertSame('test-key', $headers['X-BAPI-API-KEY']);
        $this->assertSame('1700000000000', $headers['X-BAPI-TIMESTAMP']);
        $this->assertSame('5000', $headers['X-BAPI-RECV-WINDOW']);
        $this->assertSame('2', $headers['X-BAPI-SIGN-TYPE']);
        $this->assertSame('9a7c8cfd6ba1a7c498aa4dd5a7f9cfbba01fcb6eebae734ffe0d775870a1a3fb', $headers['X-BAPI-SIGN']);
    }

    public function test_public_dns_resolution_pins_bybit_host_when_lookup_succeeds(): void
    {
        $adapter = new class($this->makeSettings()) extends BybitFuturesAdapter {
            public function curlOptionsFor(string $url): array
            {
                return $this->withPublicDnsResolution($url, []);
            }

            protected function resolveHostViaPublicDns(?string $host): ?string
            {
                return $host === 'api-testnet.bybit.com' ? '18.141.37.120' : null;
            }

            protected function resolveHostIpsViaPublicDns(?string $host): array
            {
                return [];
            }
        };

        $options = $adapter->curlOptionsFor('https://api-testnet.bybit.com/v5/account/wallet-balance');

        $this->assertSame(['api-testnet.bybit.com:443:18.141.37.120'], $options['curl'][CURLOPT_RESOLVE]);
    }

    public function test_connection_http_401_returns_actionable_authentication_message(): void
    {
        $adapter = $this->makeAdapter([
            new Response(401, ['Content-Type' => 'text/plain'], ''),
            new Response(401, ['Content-Type' => 'text/plain'], ''),
        ]);

        $response = $adapter->testConnection($this->account());

        $this->assertFalse($response['ok']);
        $this->assertStringContainsString('Bybit authentication failed', $response['message']);
        $this->assertStringContainsString('both official sandbox environments', $response['message']);
        $this->assertStringContainsString('HMAC', $response['message']);
    }

    public function test_connection_retries_mainnet_demo_when_testnet_rejects_the_key_domain(): void
    {
        $history = [];
        $adapter = $this->makeAdapter([
            new Response(401, ['Content-Type' => 'text/plain'], ''),
            $this->jsonResponse([
                'retCode' => 0,
                'retMsg' => 'OK',
                'result' => [
                    'list' => [],
                ],
            ]),
        ], $history);

        $response = $adapter->testConnection($this->account());

        $this->assertTrue($response['ok']);
        $this->assertCount(2, $history);
        $this->assertSame('api-testnet.bybit.com', $history[0]['request']->getUri()->getHost());
        $this->assertSame('api-demo.bybit.com', $history[1]['request']->getUri()->getHost());
    }

    public function test_order_insufficient_balance_error_returns_readable_message(): void
    {
        $adapter = $this->makeAdapter([
            $this->jsonResponse([
                'retCode' => 0,
                'retMsg' => 'OK',
                'result' => [
                    'unifiedMarginStatus' => 1,
                    'marginMode' => 'REGULAR_MARGIN',
                ],
            ]),
            $this->jsonResponse([
                'retCode' => 0,
                'retMsg' => 'OK',
                'result' => [],
            ]),
            $this->jsonResponse([
                'retCode' => 110007,
                'retMsg' => 'ab not enough for new order',
                'result' => [],
            ]),
        ]);

        $response = $adapter->placeMarketOrder($this->account(), [
            'symbol' => 'ETHUSDT',
            'side' => 'BUY',
            'quantity' => '0.01',
            'margin_mode' => 'isolated',
            'reduce_only' => false,
            'client_order_id' => 'client-open-1',
        ]);

        $this->assertFalse($response['ok']);
        $this->assertSame(
            'Bybit 110007: Available balance is not enough for this new order. Add funds or reduce the bot order size/leverage exposure. (HTTP 200)',
            $response['message']
        );
    }

    public function test_public_dns_resolution_pins_bybit_demo_host_when_lookup_succeeds(): void
    {
        $adapter = new class($this->makeSettings()) extends BybitFuturesAdapter {
            public function curlOptionsFor(string $url): array
            {
                return $this->withPublicDnsResolution($url, []);
            }

            protected function resolveHostViaPublicDns(?string $host): ?string
            {
                return $host === 'api-demo.bybit.com' ? '18.141.37.120' : null;
            }
        };

        $options = $adapter->curlOptionsFor('https://api-demo.bybit.com/v5/account/wallet-balance');

        $this->assertSame(['api-demo.bybit.com:443:18.141.37.120'], $options['curl'][CURLOPT_RESOLVE]);
    }

    public function test_symbols_fetches_all_trading_usdt_linear_symbols(): void
    {
        $history = [];
        $adapter = $this->makeAdapter([
            $this->jsonResponse([
                'retCode' => 0,
                'retMsg' => 'OK',
                'result' => [
                    'nextPageCursor' => 'next-cursor',
                    'list' => [
                        ['symbol' => 'BTCUSDT', 'status' => 'Trading', 'quoteCoin' => 'USDT', 'contractType' => 'LINEARPERPETUAL'],
                        ['symbol' => 'ETHUSDC', 'status' => 'Trading', 'quoteCoin' => 'USDC', 'contractType' => 'LINEARPERPETUAL'],
                    ],
                ],
            ]),
            $this->jsonResponse([
                'retCode' => 0,
                'retMsg' => 'OK',
                'result' => [
                    'nextPageCursor' => '',
                    'list' => [
                        ['symbol' => 'ETHUSDT', 'status' => 'Trading', 'quoteCoin' => 'USDT', 'contractType' => 'LINEARPERPETUAL'],
                        ['symbol' => 'XRPUSDT', 'status' => 'PreLaunch', 'quoteCoin' => 'USDT', 'contractType' => 'LINEARPERPETUAL'],
                    ],
                ],
            ]),
        ], $history);

        $this->assertSame(['BTCUSDT', 'ETHUSDT'], $adapter->symbols());
        $this->assertStringContainsString('cursor=next-cursor', (string) $history[1]['request']->getUri());
    }

    public function test_symbol_info_maps_bybit_lot_size_to_exchange_order_filters(): void
    {
        $adapter = $this->makeAdapter([
            $this->jsonResponse([
                'retCode' => 0,
                'retMsg' => 'OK',
                'result' => [
                    'list' => [
                        [
                            'symbol' => 'BTCUSDT',
                            'status' => 'Trading',
                            'quoteCoin' => 'USDT',
                            'lotSizeFilter' => [
                                'minOrderQty' => '0.001',
                                'maxMktOrderQty' => '100',
                                'qtyStep' => '0.001',
                                'minNotionalValue' => '5',
                            ],
                        ],
                    ],
                ],
            ]),
        ]);

        $info = $adapter->symbolInfo('btcusdt');

        $this->assertSame('BTCUSDT', $info['symbol']);
        $this->assertSame([
            [
                'filterType' => 'MARKET_LOT_SIZE',
                'minQty' => '0.001',
                'maxQty' => '100',
                'stepSize' => '0.001',
            ],
            [
                'filterType' => 'NOTIONAL',
                'minNotional' => '5',
            ],
        ], $info['filters']);
    }

    public function test_latest_price_reads_last_price_from_linear_ticker(): void
    {
        $adapter = $this->makeAdapter([
            $this->jsonResponse([
                'retCode' => 0,
                'retMsg' => 'OK',
                'result' => [
                    'list' => [
                        ['symbol' => 'BTCUSDT', 'lastPrice' => '67321.5'],
                    ],
                ],
            ]),
        ]);

        $this->assertSame('67321.5', $adapter->latestPrice('BTCUSDT'));
    }

    public function test_position_maps_bybit_short_size_to_negative_position_amount(): void
    {
        $history = [];
        $adapter = $this->makeAdapter([
            $this->jsonResponse([
                'retCode' => 0,
                'retMsg' => 'OK',
                'result' => [
                    'list' => [
                        [
                            'symbol' => 'BTCUSDT',
                            'side' => 'Sell',
                            'size' => '0.25',
                            'avgPrice' => '67000',
                            'markPrice' => '66500',
                            'unrealisedPnl' => '125',
                        ],
                    ],
                ],
            ]),
        ], $history);

        $position = $adapter->position($this->account(), 'BTCUSDT');

        $this->assertTrue($position['ok']);
        $this->assertSame('-0.25', $position['data']['positionAmt']);
        $this->assertSame('125', $position['data']['unRealizedProfit']);
        $this->assertSame('/v5/position/list', $history[0]['request']->getUri()->getPath());
        $this->assertSame('test-key-1234567', $history[0]['request']->getHeaderLine('X-BAPI-API-KEY'));
    }

    public function test_paginated_open_position_keeps_quantity_and_pnl_when_terminal_row_is_uninitialised(): void
    {
        $actual = [
            'symbol' => 'ETHUSDT', 'positionIdx' => 0, 'side' => 'Buy', 'size' => '0.04',
            'avgPrice' => '1720.04', 'leverage' => '2', 'tradeMode' => 0, 'positionStatus' => 'Normal',
            'isReduceOnly' => false, 'createdTime' => '1792485118346', 'updatedTime' => '1795149412922',
            'markPrice' => '1720.36', 'unrealisedPnl' => '0.0128',
        ];
        $placeholder = array_replace($actual, [
            'side' => '', 'size' => '0', 'avgPrice' => '', 'leverage' => '10', 'positionStatus' => '',
            'createdTime' => '', 'updatedTime' => '', 'unrealisedPnl' => '',
        ]);
        $history = [];
        $adapter = $this->makeAdapter([
            $this->jsonResponse(['retCode' => 0, 'retMsg' => 'OK', 'result' => [
                'category' => 'linear', 'list' => [$actual], 'nextPageCursor' => 'next',
            ]]),
            $this->jsonResponse(['retCode' => 0, 'retMsg' => 'OK', 'result' => [
                'category' => 'linear', 'list' => [$placeholder], 'nextPageCursor' => '',
            ]]),
        ], $history);

        $position = $adapter->position($this->account(), 'ETHUSDT');
        $this->assertTrue($position['ok']);
        $this->assertSame('0.04', $position['data']['positionAmt']);
        $this->assertSame('1720.04', $position['data']['entryPrice']);
        $this->assertSame('2', $position['data']['leverage']);
        $this->assertSame('0.0128', $position['data']['unRealizedProfit']);
        $this->assertCount(2, $history);
        parse_str($history[1]['request']->getUri()->getQuery(), $query);
        $this->assertSame('next', $query['cursor']);
        $this->assertSame(['GET', 'GET'], array_map(static fn ($entry) => $entry['request']->getMethod(), $history));
    }

    public function test_position_retries_without_public_dns_pin_when_pinned_host_times_out(): void
    {
        $history = [];
        $mock = new MockHandler([
            new ConnectException(
                'cURL error 28: Failed to connect to api-testnet.bybit.com port 443 after 8004 ms: Timeout was reached',
                new Request('GET', 'https://api-testnet.bybit.com/v5/position/list')
            ),
            $this->jsonResponse([
                'retCode' => 0,
                'retMsg' => 'OK',
                'result' => [
                    'list' => [],
                ],
            ]),
        ]);
        $stack = HandlerStack::create($mock);
        $stack->push(Middleware::history($history));
        $adapter = new class($this->makeSettings(), new Client([
            'handler' => $stack,
            'http_errors' => false,
        ])) extends BybitFuturesAdapter {
            protected function resolveHostViaPublicDns(?string $host): ?string
            {
                return $host === 'api-testnet.bybit.com' ? '18.141.37.120' : null;
            }

            protected function resolveHostIpsViaPublicDns(?string $host): array
            {
                return [];
            }
        };

        $response = $adapter->position($this->account(), 'ETHUSDT');

        $this->assertTrue($response['ok']);
        $this->assertTrue($response['dns_resolve_fallback']);
        $this->assertSame(['api-testnet.bybit.com:443:18.141.37.120'], $history[0]['options']['curl'][CURLOPT_RESOLVE]);
        $this->assertArrayNotHasKey(CURLOPT_RESOLVE, $history[1]['options']['curl'] ?? []);
    }

    public function test_position_retries_with_next_public_dns_ip_before_local_dns_when_pinned_host_times_out(): void
    {
        $history = [];
        $mock = new MockHandler([
            new ConnectException(
                'cURL error 28: Failed to connect to api-demo.bybit.com port 443 after 8004 ms: Timeout was reached',
                new Request('GET', 'https://api-demo.bybit.com/v5/position/list')
            ),
            $this->jsonResponse([
                'retCode' => 0,
                'retMsg' => 'OK',
                'result' => [
                    'list' => [],
                ],
            ]),
        ]);
        $stack = HandlerStack::create($mock);
        $stack->push(Middleware::history($history));
        $adapter = new class($this->makeSettings(['testnet_base_url' => 'https://api-demo.bybit.com']), new Client([
            'handler' => $stack,
            'http_errors' => false,
        ])) extends BybitFuturesAdapter {
            protected function resolveHostViaPublicDns(?string $host): ?string
            {
                return $host === 'api-demo.bybit.com' ? '54.230.70.107' : null;
            }

            protected function resolveHostIpsViaPublicDns(?string $host): array
            {
                return $host === 'api-demo.bybit.com'
                    ? ['54.230.70.107', '54.230.70.63']
                    : [];
            }
        };

        $response = $adapter->position($this->account(), 'ETHUSDT');

        $this->assertTrue($response['ok']);
        $this->assertTrue($response['dns_resolve_fallback']);
        $this->assertSame(['api-demo.bybit.com:443:54.230.70.107'], $history[0]['options']['curl'][CURLOPT_RESOLVE]);
        $this->assertSame(['api-demo.bybit.com:443:54.230.70.63'], $history[1]['options']['curl'][CURLOPT_RESOLVE]);
    }

    public function test_connection_uses_unified_wallet_balance_endpoint(): void
    {
        $history = [];
        $adapter = $this->makeAdapter([
            $this->jsonResponse([
                'retCode' => 0,
                'retMsg' => 'OK',
                'result' => ['list' => [['accountType' => 'UNIFIED']]],
            ]),
        ], $history);

        $response = $adapter->testConnection($this->account());

        $this->assertTrue($response['ok']);
        $this->assertSame('/v5/account/wallet-balance', $history[0]['request']->getUri()->getPath());
        $this->assertStringContainsString('accountType=UNIFIED', (string) $history[0]['request']->getUri());
    }

    public function test_testnet_connection_does_not_retry_without_ssl_verification(): void
    {
        $history = [];
        $adapter = $this->makeAdapter([
            new RequestException(
                'cURL error 60: SSL certificate problem: unable to get local issuer certificate',
                new Request('GET', 'https://api-testnet.bybit.com/v5/account/wallet-balance')
            ),
        ], $history);

        $response = $adapter->testConnection($this->account());

        $this->assertFalse($response['ok']);
        $this->assertCount(1, $history);
        $this->assertTrue($history[0]['options']['verify']);
        $this->assertArrayNotHasKey('ssl_verify_fallback', $response);
    }

    public function test_change_leverage_sets_buy_and_sell_leverage_for_oneway_mode(): void
    {
        $history = [];
        $adapter = $this->makeAdapter([
            $this->jsonResponse([
                'retCode' => 0,
                'retMsg' => 'OK',
                'result' => [
                    'unifiedMarginStatus' => 1,
                    'marginMode' => 'REGULAR_MARGIN',
                ],
            ]),
            $this->jsonResponse([
                'retCode' => 0,
                'retMsg' => 'OK',
                'result' => [],
            ]),
            $this->jsonResponse([
                'retCode' => 0,
                'retMsg' => 'OK',
                'result' => [],
            ]),
        ], $history);

        $response = $adapter->changeLeverage($this->account(), 'btcusdt', 6, 'isolated');

        $this->assertTrue($response['ok']);
        $this->assertSame('/v5/position/set-leverage', $history[2]['request']->getUri()->getPath());
        $this->assertSame([
            'buyLeverage' => '6',
            'category' => 'linear',
            'sellLeverage' => '6',
            'symbol' => 'BTCUSDT',
        ], $this->requestJson($history[2]));
    }

    public function test_change_leverage_treats_already_set_leverage_as_success(): void
    {
        $adapter = $this->makeAdapter([
            $this->jsonResponse([
                'retCode' => 0,
                'retMsg' => 'OK',
                'result' => [
                    'unifiedMarginStatus' => 1,
                    'marginMode' => 'REGULAR_MARGIN',
                ],
            ]),
            $this->jsonResponse([
                'retCode' => 110026,
                'retMsg' => 'cross/isolated margin mode not modified',
                'result' => [],
            ]),
            $this->jsonResponse([
                'retCode' => 110043,
                'retMsg' => 'leverage not modified',
                'result' => [],
            ]),
        ]);

        $response = $adapter->changeLeverage($this->account(), 'btcusdt', 4, 'isolated');

        $this->assertTrue($response['ok']);
        $this->assertSame('fulfilled', $response['status']);
        $this->assertSame('Bybit leverage is already set to the requested value.', $response['message']);
    }

    public function test_change_leverage_continues_when_demo_rejects_redundant_update_and_current_leverage_matches(): void
    {
        $history = [];
        $adapter = $this->makeAdapter([
            $this->jsonResponse([
                'retCode' => 0,
                'retMsg' => 'OK',
                'result' => [
                    'unifiedMarginStatus' => 3,
                    'marginMode' => 'ISOLATED_MARGIN',
                ],
            ]),
            $this->jsonResponse([
                'retCode' => 10032,
                'retMsg' => 'Demo trading are not supported.',
                'result' => [],
            ]),
            $this->jsonResponse([
                'retCode' => 0,
                'retMsg' => 'OK',
                'result' => [
                    'list' => [[
                        'symbol' => 'BTCUSDT',
                        'size' => '0',
                        'side' => '',
                        'leverage' => '10',
                    ]],
                ],
            ]),
        ], $history);

        $response = $adapter->changeLeverage($this->account(), 'btcusdt', 10, 'isolated');

        $this->assertTrue($response['ok']);
        $this->assertSame('fulfilled', $response['status']);
        $this->assertTrue($response['leverage_verification']['verified']);
        $this->assertSame('10', $response['leverage_verification']['current']);
        $this->assertStringContainsString('already set to 10x', $response['message']);
        $this->assertCount(3, $history);
        $this->assertSame('/v5/position/list', $history[2]['request']->getUri()->getPath());
    }

    public function test_change_leverage_still_fails_when_demo_current_leverage_does_not_match(): void
    {
        $adapter = $this->makeAdapter([
            $this->jsonResponse([
                'retCode' => 0,
                'retMsg' => 'OK',
                'result' => [
                    'unifiedMarginStatus' => 3,
                    'marginMode' => 'ISOLATED_MARGIN',
                ],
            ]),
            $this->jsonResponse([
                'retCode' => 10032,
                'retMsg' => 'Demo trading are not supported.',
                'result' => [],
            ]),
            $this->jsonResponse([
                'retCode' => 0,
                'retMsg' => 'OK',
                'result' => [
                    'list' => [[
                        'symbol' => 'BTCUSDT',
                        'size' => '0',
                        'side' => '',
                        'leverage' => '5',
                    ]],
                ],
            ]),
        ]);

        $response = $adapter->changeLeverage($this->account(), 'btcusdt', 10, 'isolated');

        $this->assertFalse($response['ok']);
        $this->assertFalse($response['leverage_verification']['verified']);
        $this->assertStringContainsString('currently reports 5x', $response['message']);
        $this->assertStringContainsString('requires 10x', $response['message']);
    }

    public function test_change_leverage_uses_account_margin_mode_for_uta_one_accounts(): void
    {
        $history = [];
        $adapter = $this->makeAdapter([
            $this->jsonResponse([
                'retCode' => 0,
                'retMsg' => 'OK',
                'result' => [
                    'unifiedMarginStatus' => 3,
                    'marginMode' => 'ISOLATED_MARGIN',
                ],
            ]),
            $this->jsonResponse([
                'retCode' => 0,
                'retMsg' => 'OK',
                'result' => [],
            ]),
        ], $history);

        $response = $adapter->changeLeverage($this->account(), 'btcusdt', 6, 'isolated');

        $this->assertTrue($response['ok']);
        $this->assertCount(2, $history);
        $this->assertSame('/v5/account/info', $history[0]['request']->getUri()->getPath());
        $this->assertSame('/v5/position/set-leverage', $history[1]['request']->getUri()->getPath());
    }

    public function test_change_leverage_switches_and_verifies_uta_account_margin_mode_before_setting_leverage(): void
    {
        $history = [];
        $adapter = $this->makeAdapter([
            $this->jsonResponse([
                'retCode' => 0,
                'retMsg' => 'OK',
                'result' => [
                    'unifiedMarginStatus' => 4,
                    'marginMode' => 'REGULAR_MARGIN',
                ],
            ]),
            $this->jsonResponse([
                'retCode' => 0,
                'retMsg' => 'OK',
                'result' => ['reasons' => []],
            ]),
            $this->jsonResponse([
                'retCode' => 0,
                'retMsg' => 'OK',
                'result' => [
                    'unifiedMarginStatus' => 4,
                    'marginMode' => 'ISOLATED_MARGIN',
                ],
            ]),
            $this->jsonResponse([
                'retCode' => 0,
                'retMsg' => 'OK',
                'result' => [],
            ]),
        ], $history);

        $response = $adapter->changeLeverage($this->account(), 'btcusdt', 6, 'isolated');

        $this->assertTrue($response['ok']);
        $this->assertCount(4, $history);
        $this->assertSame('/v5/account/info', $history[0]['request']->getUri()->getPath());
        $this->assertSame('/v5/account/set-margin-mode', $history[1]['request']->getUri()->getPath());
        $this->assertSame(['setMarginMode' => 'ISOLATED_MARGIN'], $this->requestJson($history[1]));
        $this->assertSame('/v5/account/info', $history[2]['request']->getUri()->getPath());
        $this->assertSame('/v5/position/set-leverage', $history[3]['request']->getUri()->getPath());
    }

    public function test_change_leverage_stops_when_uta_account_margin_mode_switch_is_rejected(): void
    {
        $history = [];
        $adapter = $this->makeAdapter([
            $this->jsonResponse([
                'retCode' => 0,
                'retMsg' => 'OK',
                'result' => [
                    'unifiedMarginStatus' => 4,
                    'marginMode' => 'REGULAR_MARGIN',
                ],
            ]),
            $this->jsonResponse([
                'retCode' => 3400045,
                'retMsg' => 'Set margin mode failed',
                'result' => [
                    'reasons' => [[
                        'reasonCode' => '3400000',
                        'reasonMsg' => 'Cancel active orders before changing margin mode.',
                    ]],
                ],
            ]),
        ], $history);

        $response = $adapter->changeLeverage($this->account(), 'btcusdt', 6, 'isolated');

        $this->assertFalse($response['ok']);
        $this->assertCount(2, $history);
        $this->assertStringContainsString('Set margin mode failed', $response['message']);
        $this->assertStringContainsString('Cancel active orders', $response['message']);
    }

    public function test_place_market_order_sends_linear_market_order_payload(): void
    {
        $history = [];
        $adapter = $this->makeAdapter([
            $this->jsonResponse([
                'retCode' => 0,
                'retMsg' => 'OK',
                'result' => [
                    'unifiedMarginStatus' => 1,
                    'marginMode' => 'REGULAR_MARGIN',
                ],
            ]),
            $this->jsonResponse([
                'retCode' => 0,
                'retMsg' => 'OK',
                'result' => [],
            ]),
            $this->jsonResponse([
                'retCode' => 0,
                'retMsg' => 'OK',
                'result' => [
                    'orderId' => 'bybit-order-1',
                    'orderLinkId' => 'client-open-1',
                ],
            ]),
        ], $history);

        $response = $adapter->placeMarketOrder($this->account(), [
            'symbol' => 'btcusdt',
            'side' => 'BUY',
            'quantity' => '0.01',
            'leverage' => 10,
            'margin_mode' => 'isolated',
            'reduce_only' => false,
            'client_order_id' => 'client-open-1',
        ]);

        $this->assertTrue($response['ok']);
        $this->assertSame('bybit-order-1', $response['data']['orderId']);
        $this->assertSame('client-open-1', $response['data']['clientOrderId']);
        $this->assertSame('/v5/account/info', $history[0]['request']->getUri()->getPath());
        $this->assertSame('/v5/position/switch-isolated', $history[1]['request']->getUri()->getPath());
        $this->assertSame([
            'buyLeverage' => '10',
            'category' => 'linear',
            'sellLeverage' => '10',
            'symbol' => 'BTCUSDT',
            'tradeMode' => 1,
        ], $this->requestJson($history[1]));
        $this->assertSame('/v5/order/create', $history[2]['request']->getUri()->getPath());
        $this->assertSame([
            'category' => 'linear',
            'orderLinkId' => 'client-open-1',
            'orderType' => 'Market',
            'positionIdx' => 0,
            'qty' => '0.01',
            'reduceOnly' => false,
            'side' => 'Buy',
            'symbol' => 'BTCUSDT',
            'timeInForce' => 'IOC',
        ], $this->requestJson($history[2]));
    }

    public function test_scale_in_market_order_does_not_reconfigure_an_existing_position(): void
    {
        $history = [];
        $adapter = $this->makeAdapter([
            $this->jsonResponse([
                'retCode' => 0,
                'retMsg' => 'OK',
                'result' => [
                    'orderId' => 'bybit-scale-in-1',
                    'orderLinkId' => 'scale-in-client-1',
                ],
            ]),
        ], $history);

        $response = $adapter->placeMarketOrder($this->account(), [
            'symbol' => 'btcusdt',
            'side' => 'BUY',
            'quantity' => '0.01',
            'leverage' => 10,
            'margin_mode' => 'isolated',
            'reduce_only' => false,
            'configure_position' => false,
            'client_order_id' => 'scale-in-client-1',
        ]);

        $this->assertTrue($response['ok']);
        $this->assertCount(1, $history);
        $this->assertSame('/v5/order/create', $history[0]['request']->getUri()->getPath());
    }

    public function test_query_order_returns_first_order_for_client_order_id(): void
    {
        $history = [];
        $adapter = $this->makeAdapter([
            $this->jsonResponse([
                'retCode' => 0,
                'retMsg' => 'OK',
                'result' => [
                    'list' => [
                        [
                            'orderId' => 'bybit-order-1',
                            'orderLinkId' => 'client-close-1',
                            'orderStatus' => 'Filled',
                            'avgPrice' => '68000',
                            'cumExecQty' => '0.01',
                            'cumExecValue' => '680',
                        ],
                    ],
                ],
            ]),
        ], $history);

        $response = $adapter->queryOrder($this->account(), 'BTCUSDT', 'client-close-1');

        $this->assertTrue($response['ok']);
        $this->assertSame('bybit-order-1', $response['data']['orderId']);
        $this->assertSame('FILLED', $response['data']['status']);
        $this->assertStringContainsString('orderLinkId=client-close-1', (string) $history[0]['request']->getUri());
    }


    public function test_query_order_falls_back_to_history_when_realtime_has_no_closed_order(): void
    {
        $history = [];
        $adapter = $this->makeAdapter([
            $this->jsonResponse([
                'retCode' => 0,
                'retMsg' => 'OK',
                'result' => ['list' => []],
            ]),
            $this->jsonResponse([
                'retCode' => 0,
                'retMsg' => 'OK',
                'result' => [
                    'list' => [[
                        'orderId' => 'bybit-history-1',
                        'orderLinkId' => 'client-history-1',
                        'orderStatus' => 'Filled',
                        'avgPrice' => '68000',
                        'cumExecQty' => '0.01',
                        'cumExecValue' => '680',
                    ]],
                ],
            ]),
        ], $history);

        $response = $adapter->queryOrder($this->account(), 'BTCUSDT', 'client-history-1');

        $this->assertTrue($response['ok']);
        $this->assertSame('FILLED', $response['data']['status']);
        $this->assertSame('bybit-history-1', $response['data']['orderId']);
        $this->assertCount(2, $history);
        $this->assertSame('/v5/order/realtime', $history[0]['request']->getUri()->getPath());
        $this->assertSame('/v5/order/history', $history[1]['request']->getUri()->getPath());
        $this->assertStringContainsString('orderLinkId=client-history-1', (string) $history[1]['request']->getUri());
    }

    public function test_query_order_normalizes_terminal_partial_fill_status(): void
    {
        $adapter = $this->makeAdapter([
            $this->jsonResponse([
                'retCode' => 0,
                'retMsg' => 'OK',
                'result' => [
                    'list' => [
                        [
                            'orderId' => 'bybit-partial-1',
                            'orderLinkId' => 'client-partial-1',
                            'orderStatus' => 'PartiallyFilledCanceled',
                            'avgPrice' => '68000',
                            'cumExecQty' => '0.005',
                            'cumExecValue' => '340',
                        ],
                    ],
                ],
            ]),
        ]);

        $response = $adapter->queryOrder($this->account(), 'BTCUSDT', 'client-partial-1');

        $this->assertTrue($response['ok']);
        $this->assertSame('PARTIALLY_FILLED_CANCELED', $response['data']['status']);
        $this->assertSame('0.005', $response['data']['executedQty']);
    }

    public function test_close_order_details_returns_pending_when_order_is_not_filled(): void
    {
        $adapter = $this->makeAdapter([
            $this->jsonResponse([
                'retCode' => 0,
                'retMsg' => 'OK',
                'result' => [
                    'list' => [
                        [
                            'orderId' => 'bybit-order-1',
                            'orderLinkId' => 'client-close-1',
                            'orderStatus' => 'New',
                        ],
                    ],
                ],
            ]),
        ]);

        $response = $adapter->closeOrderDetails($this->account(), 'BTCUSDT', 'client-close-1');

        $this->assertTrue($response['ok']);
        $this->assertSame('pending', $response['status']);
        $this->assertSame('NEW', $response['data']['order_status']);
    }

    public function test_close_order_details_combines_order_executions_and_closed_pnl(): void
    {
        $history = [];
        $adapter = $this->makeAdapter([
            $this->jsonResponse([
                'retCode' => 0,
                'retMsg' => 'OK',
                'result' => [
                    'list' => [
                        [
                            'orderId' => 'bybit-order-1',
                            'orderLinkId' => 'client-close-1',
                            'orderStatus' => 'Filled',
                            'avgPrice' => '68000',
                            'cumExecQty' => '0.02',
                            'cumExecValue' => '1360',
                        ],
                    ],
                ],
            ]),
            $this->jsonResponse([
                'retCode' => 0,
                'retMsg' => 'OK',
                'result' => [
                    'list' => [
                        [
                            'orderId' => 'bybit-order-1',
                            'execPrice' => '67900',
                            'execQty' => '0.01',
                            'execValue' => '679',
                            'execFee' => '0.4074',
                            'feeCurrency' => 'USDT',
                        ],
                        [
                            'orderId' => 'bybit-order-1',
                            'execPrice' => '68100',
                            'execQty' => '0.01',
                            'execValue' => '681',
                            'execFee' => '0.4086',
                            'feeCurrency' => 'USDT',
                        ],
                    ],
                ],
            ]),
            $this->jsonResponse([
                'retCode' => 0,
                'retMsg' => 'OK',
                'result' => [
                    'list' => [
                        [
                            'orderId' => 'bybit-order-1',
                            'closedPnl' => '12.34',
                            'avgExitPrice' => '68000',
                            'closedSize' => '0.02',
                            'closeFee' => '0.816',
                        ],
                    ],
                ],
            ]),
        ], $history);

        $response = $adapter->closeOrderDetails($this->account(), 'BTCUSDT', 'client-close-1');

        $this->assertTrue($response['ok']);
        $this->assertSame('success', $response['status']);
        $this->assertSame('bybit-order-1', $response['data']['exchange_order_id']);
        $this->assertSame('client-close-1', $response['data']['client_order_id']);
        $this->assertSame('FILLED', $response['data']['order_status']);
        $this->assertSame(68000.0, $response['data']['price_exit']);
        $this->assertSame(0.02, $response['data']['executed_qty']);
        $this->assertSame(1360.0, $response['data']['quote_qty']);
        // Bybit closedPnl already includes close fees; do not subtract 0.816 again.
        $this->assertSame(12.34, $response['data']['net_pnl']);
        $this->assertSame('exchange_closed_pnl', $response['data']['net_pnl_source']);
        $this->assertSame(12.34, $response['data']['closing_pnl']);
        $this->assertSame(0.816, $response['data']['fee_total']);
        $this->assertSame('USDT', $response['data']['fee_asset']);
        $this->assertSame('/v5/execution/list', $history[1]['request']->getUri()->getPath());
        $this->assertSame('/v5/position/closed-pnl', $history[2]['request']->getUri()->getPath());
    }

    public function test_close_order_details_keeps_bybit_closed_pnl_authoritative_when_funding_rows_exist(): void
    {
        $startMs = 1779706800000;
        $endMs = 1779706860000;
        $adapter = $this->makeAdapter([
            $this->jsonResponse([
                'retCode' => 0,
                'result' => ['list' => [[
                    'orderId' => 'bybit-funded-close',
                    'orderLinkId' => 'client-funded-close',
                    'orderStatus' => 'Filled',
                    'avgPrice' => '68000',
                    'cumExecQty' => '0.02',
                    'createdTime' => (string) $startMs,
                    'updatedTime' => (string) $endMs,
                ]]],
            ]),
            $this->jsonResponse([
                'retCode' => 0,
                'result' => ['list' => [[
                    'orderId' => 'bybit-funded-close',
                    'execPrice' => '68000',
                    'execQty' => '0.02',
                    'execValue' => '1360',
                    'execFee' => '0.816',
                    'feeCurrency' => 'USDT',
                    'execTime' => (string) $endMs,
                ]]],
            ]),
            $this->jsonResponse([
                'retCode' => 0,
                'result' => ['list' => [[
                    'orderId' => 'bybit-funded-close',
                    'closedPnl' => '12.34',
                    'closedSize' => '0.02',
                    'closeFee' => '0.816',
                    'createdTime' => (string) $startMs,
                    'updatedTime' => (string) $endMs,
                ]]],
            ]),
            $this->jsonResponse([
                'retCode' => 0,
                'result' => ['list' => [[
                    'symbol' => 'BTCUSDT',
                    'transactionTime' => (string) ($startMs + 10000),
                    'funding' => '-0.25',
                    'currency' => 'USDT',
                ]]],
            ]),
        ]);

        $result = $adapter->closeOrderDetails($this->account(), 'BTCUSDT', 'client-funded-close');

        $this->assertTrue($result['ok']);
        $this->assertSame('success', $result['status']);
        $this->assertSame(12.34, $result['data']['net_pnl']);
        $this->assertSame(12.34, $result['data']['closing_pnl']);
        $this->assertSame(-0.25, $result['data']['funding_fee_total']);
        $this->assertSame(0.816, $result['data']['fee_total']);
        $this->assertSame('exchange_closed_pnl', $result['data']['net_pnl_source']);
    }

    public function test_close_order_details_returns_pending_when_closed_pnl_row_is_not_available_yet(): void
    {
        $adapter = $this->makeAdapter([
            $this->jsonResponse([
                'retCode' => 0,
                'retMsg' => 'OK',
                'result' => [
                    'list' => [
                        [
                            'orderId' => 'bybit-order-1',
                            'orderLinkId' => 'client-close-1',
                            'orderStatus' => 'Filled',
                            'avgPrice' => '68000',
                            'cumExecQty' => '0.02',
                            'cumExecValue' => '1360',
                        ],
                    ],
                ],
            ]),
            $this->jsonResponse([
                'retCode' => 0,
                'retMsg' => 'OK',
                'result' => [
                    'list' => [
                        [
                            'orderId' => 'bybit-order-1',
                            'execPrice' => '67900',
                            'execQty' => '0.01',
                            'execValue' => '679',
                            'execFee' => '0.4074',
                            'feeCurrency' => 'USDT',
                        ],
                    ],
                ],
            ]),
            $this->jsonResponse([
                'retCode' => 0,
                'retMsg' => 'OK',
                'result' => [
                    'list' => [
                        [
                            'orderId' => 'another-order',
                            'closedPnl' => '-0.0811',
                        ],
                    ],
                ],
            ]),
        ]);

        $response = $adapter->closeOrderDetails($this->account(), 'BTCUSDT', 'client-close-1');

        $this->assertTrue($response['ok']);
        $this->assertSame('pending', $response['status']);
        $this->assertSame('bybit-order-1', $response['data']['exchange_order_id']);
    }

    public function test_close_order_details_matches_closed_pnl_by_order_link_id_when_order_id_differs(): void
    {
        $adapter = $this->makeAdapter([
            $this->jsonResponse([
                'retCode' => 0,
                'retMsg' => 'OK',
                'result' => [
                    'list' => [
                        [
                            'orderId' => 'bybit-order-1',
                            'orderLinkId' => 'client-close-1',
                            'orderStatus' => 'Filled',
                            'avgPrice' => '68000',
                            'cumExecQty' => '0.02',
                            'cumExecValue' => '1360',
                            'side' => 'Buy',
                            'updatedTime' => '1779706800000',
                        ],
                    ],
                ],
            ]),
            $this->jsonResponse([
                'retCode' => 0,
                'retMsg' => 'OK',
                'result' => [
                    'list' => [
                        [
                            'orderId' => 'bybit-order-1',
                            'execPrice' => '68000',
                            'execQty' => '0.02',
                            'execValue' => '1360',
                            'execFee' => '0.816',
                            'feeCurrency' => 'USDT',
                            'execTime' => '1779706801000',
                        ],
                    ],
                ],
            ]),
            $this->jsonResponse([
                'retCode' => 0,
                'retMsg' => 'OK',
                'result' => [
                    'list' => [
                        [
                            'orderId' => 'another-order',
                            'orderLinkId' => 'client-close-1',
                            'closedPnl' => '12.34',
                            'avgExitPrice' => '68000',
                            'closedSize' => '0.02',
                            'closeFee' => '0.816',
                            'side' => 'Buy',
                            'updatedTime' => '1779706802000',
                        ],
                    ],
                ],
            ]),
        ]);

        $response = $adapter->closeOrderDetails($this->account(), 'BTCUSDT', 'client-close-1');

        $this->assertTrue($response['ok']);
        $this->assertSame('success', $response['status']);
        $this->assertSame('bybit-order-1', $response['data']['exchange_order_id']);
        $this->assertSame('client-close-1', $response['data']['client_order_id']);
        $this->assertSame(12.34, $response['data']['closing_pnl']);
    }

    public function test_close_order_details_does_not_match_stale_closed_pnl_without_order_or_link_match(): void
    {
        $adapter = $this->makeAdapter([
            $this->jsonResponse([
                'retCode' => 0,
                'retMsg' => 'OK',
                'result' => [
                    'list' => [
                        [
                            'orderId' => 'current-order-id',
                            'orderLinkId' => 'client-close-current',
                            'orderStatus' => 'Filled',
                            'avgPrice' => '77500.1',
                            'cumExecQty' => '0.645',
                            'cumExecValue' => '49987.5645',
                            'side' => 'Buy',
                            'updatedTime' => '1779706136542',
                        ],
                    ],
                ],
            ]),
            $this->jsonResponse([
                'retCode' => 0,
                'retMsg' => 'OK',
                'result' => [
                    'list' => [
                        [
                            'orderId' => 'current-order-id',
                            'execPrice' => '77500.1',
                            'execQty' => '0.645',
                            'execValue' => '49987.5645',
                            'execFee' => '27.49316048',
                            'feeCurrency' => 'USDT',
                            'execTime' => '1779706136542',
                        ],
                    ],
                ],
            ]),
            $this->jsonResponse([
                'retCode' => 0,
                'retMsg' => 'OK',
                'result' => [
                    'list' => [
                        [
                            'orderId' => 'older-order-id',
                            'orderLinkId' => 'older-client-link',
                            'closedPnl' => '3.48638738',
                            'closedSize' => '0.644',
                            'side' => 'Buy',
                            'updatedTime' => '1779704893650',
                        ],
                    ],
                ],
            ]),
        ]);

        $response = $adapter->closeOrderDetails($this->account(), 'BTCUSDT', 'client-close-current', 'current-order-id');

        $this->assertTrue($response['ok']);
        $this->assertSame('pending', $response['status']);
        $this->assertSame('current-order-id', $response['data']['exchange_order_id']);
        $this->assertSame('client-close-current', $response['data']['client_order_id']);
    }

    protected function makeAdapter(array $responses = [], array &$history = [], array $settingsOverrides = []): BybitFuturesAdapter
    {
        $mock = new MockHandler($responses);
        $stack = HandlerStack::create($mock);
        $stack->push(Middleware::history($history));

        return new class($this->makeSettings($settingsOverrides), new Client([
            'handler' => $stack,
            'http_errors' => false,
        ])) extends BybitFuturesAdapter {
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

    protected function requestJson(array $historyEntry): array
    {
        return json_decode((string) $historyEntry['request']->getBody(), true);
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
                return array_merge(self::BYBIT_FUTURES_DEFAULTS, $this->overrides);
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
}
