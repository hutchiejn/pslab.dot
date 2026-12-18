<?php

namespace Tests\Unit\TradingBots;

use App\Models\ExchangeApiKey;
use App\Services\Exchanges\Bybit\Adapters\BybitSpotAdapter;
use App\Services\Exchanges\ExchangeSettingsService;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;

class BybitSpotAdapterTest extends TestCase
{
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
        $this->assertSame('api-demo.bybit.com', $history[0]['request']->getUri()->getHost());
        $this->assertSame('/v5/account/wallet-balance', $history[0]['request']->getUri()->getPath());
        $this->assertStringContainsString('accountType=UNIFIED', (string) $history[0]['request']->getUri());
    }

    public function test_connection_retries_testnet_when_mainnet_demo_rejects_the_key_domain(): void
    {
        $history = [];
        $adapter = $this->makeAdapter([
            new Response(401, ['Content-Type' => 'text/plain'], ''),
            $this->jsonResponse([
                'retCode' => 0,
                'retMsg' => 'OK',
                'result' => ['list' => []],
            ]),
        ], $history);

        $response = $adapter->testConnection($this->account());

        $this->assertTrue($response['ok']);
        $this->assertCount(2, $history);
        $this->assertSame('api-demo.bybit.com', $history[0]['request']->getUri()->getHost());
        $this->assertSame('api-testnet.bybit.com', $history[1]['request']->getUri()->getHost());
    }

    public function test_symbols_fetches_all_trading_usdt_spot_symbols(): void
    {
        $history = [];
        $adapter = $this->makeAdapter([
            $this->jsonResponse([
                'retCode' => 0,
                'retMsg' => 'OK',
                'result' => [
                    'nextPageCursor' => 'next-cursor',
                    'list' => [
                        ['symbol' => 'BTCUSDT', 'status' => 'Trading', 'quoteCoin' => 'USDT'],
                        ['symbol' => 'ETHUSDC', 'status' => 'Trading', 'quoteCoin' => 'USDC'],
                    ],
                ],
            ]),
            $this->jsonResponse([
                'retCode' => 0,
                'retMsg' => 'OK',
                'result' => [
                    'nextPageCursor' => '',
                    'list' => [
                        ['symbol' => 'ETHUSDT', 'status' => 'Trading', 'quoteCoin' => 'USDT'],
                        ['symbol' => 'XRPUSDT', 'status' => 'PreLaunch', 'quoteCoin' => 'USDT'],
                    ],
                ],
            ]),
        ], $history);

        $this->assertSame(['BTCUSDT', 'ETHUSDT'], $adapter->symbols());
        $this->assertStringContainsString('category=spot', (string) $history[0]['request']->getUri());
        $this->assertStringContainsString('cursor=next-cursor', (string) $history[1]['request']->getUri());
    }

    public function test_symbol_info_maps_bybit_spot_lot_size_to_exchange_order_filters(): void
    {
        $adapter = $this->makeAdapter([
            $this->jsonResponse([
                'retCode' => 0,
                'retMsg' => 'OK',
                'result' => [
                    'list' => [[
                        'symbol' => 'ETHUSDT',
                        'status' => 'Trading',
                        'quoteCoin' => 'USDT',
                        'lotSizeFilter' => [
                            'basePrecision' => '0.000001',
                            'quotePrecision' => '0.00000001',
                            'minOrderQty' => '0.0001',
                            'maxOrderQty' => '100',
                            'maxMktOrderQty' => '50',
                            'minOrderAmt' => '5',
                            'minNotionalValue' => '5',
                        ],
                    ]],
                ],
            ]),
        ]);

        $info = $adapter->symbolInfo('ethusdt');

        $this->assertSame('ETHUSDT', $info['symbol']);
        $this->assertSame([
            [
                'filterType' => 'MARKET_LOT_SIZE',
                'minQty' => '0.0001',
                'maxQty' => '50',
                'stepSize' => '0.000001',
            ],
            [
                'filterType' => 'NOTIONAL',
                'minNotional' => '5',
            ],
        ], $info['filters']);
    }

    public function test_latest_price_reads_last_price_from_spot_ticker(): void
    {
        $adapter = $this->makeAdapter([
            $this->jsonResponse([
                'retCode' => 0,
                'retMsg' => 'OK',
                'result' => [
                    'list' => [
                        ['symbol' => 'ETHUSDT', 'lastPrice' => '2284.57'],
                    ],
                ],
            ]),
        ]);

        $this->assertSame('2284.57', $adapter->latestPrice('ETHUSDT'));
    }

    public function test_position_maps_wallet_balance_to_spot_base_and_quote_amounts(): void
    {
        $history = [];
        $adapter = $this->makeAdapter([
            $this->jsonResponse([
                'retCode' => 0,
                'retMsg' => 'OK',
                'result' => [
                    'list' => [[
                        'accountType' => 'UNIFIED',
                        'coin' => [
                            ['coin' => 'ETH', 'walletBalance' => '0.045', 'locked' => '0.005'],
                            ['coin' => 'USDT', 'walletBalance' => '123.45', 'locked' => '3.45'],
                        ],
                    ]],
                ],
            ]),
        ], $history);

        $position = $adapter->position($this->account(), 'ETHUSDT');

        $this->assertTrue($position['ok']);
        $this->assertSame(0.04, $position['data']['positionAmt']);
        $this->assertSame('ETH', $position['data']['baseAsset']);
        $this->assertSame('USDT', $position['data']['quoteAsset']);
        $this->assertSame(0.04, $position['data']['baseAmount']);
        $this->assertSame(120.0, $position['data']['quoteAmount']);
        $this->assertStringContainsString('coin=ETH%2CUSDT', (string) $history[0]['request']->getUri());
    }

    public function test_change_leverage_is_noop_for_spot(): void
    {
        $history = [];
        $adapter = $this->makeAdapter([], $history);

        $response = $adapter->changeLeverage($this->account(), 'ETHUSDT', 10);

        $this->assertTrue($response['ok']);
        $this->assertSame('fulfilled', $response['status']);
        $this->assertSame('Spot trading does not use leverage.', $response['message']);
        $this->assertSame([], $history);
    }

    public function test_place_market_buy_order_sends_spot_market_base_coin_payload(): void
    {
        $history = [];
        $adapter = $this->makeAdapter([
            $this->jsonResponse([
                'retCode' => 0,
                'retMsg' => 'OK',
                'result' => [
                    'orderId' => 'bybit-spot-order-1',
                    'orderLinkId' => 'client-open-1',
                ],
            ]),
        ], $history);

        $response = $adapter->placeMarketOrder($this->account(), [
            'symbol' => 'ethusdt',
            'side' => 'BUY',
            'quantity' => '0.04',
            'reduce_only' => false,
            'client_order_id' => 'client-open-1',
        ]);

        $this->assertTrue($response['ok']);
        $this->assertSame('bybit-spot-order-1', $response['data']['orderId']);
        $this->assertSame('client-open-1', $response['data']['clientOrderId']);
        $this->assertSame('/v5/order/create', $history[0]['request']->getUri()->getPath());
        $this->assertSame([
            'category' => 'spot',
            'marketUnit' => 'baseCoin',
            'orderLinkId' => 'client-open-1',
            'orderType' => 'Market',
            'qty' => '0.04',
            'side' => 'Buy',
            'symbol' => 'ETHUSDT',
        ], $this->requestJson($history[0]));
    }

    public function test_query_order_returns_first_spot_order_for_client_order_id(): void
    {
        $history = [];
        $adapter = $this->makeAdapter([
            $this->jsonResponse([
                'retCode' => 0,
                'retMsg' => 'OK',
                'result' => [
                    'list' => [[
                        'orderId' => 'bybit-spot-order-1',
                        'orderLinkId' => 'client-close-1',
                        'orderStatus' => 'Filled',
                        'avgPrice' => '2300',
                        'cumExecQty' => '0.04',
                        'cumExecValue' => '92',
                    ]],
                ],
            ]),
        ], $history);

        $response = $adapter->queryOrder($this->account(), 'ETHUSDT', 'client-close-1');

        $this->assertTrue($response['ok']);
        $this->assertSame('bybit-spot-order-1', $response['data']['orderId']);
        $this->assertSame('FILLED', $response['data']['status']);
        $this->assertStringContainsString('category=spot', (string) $history[0]['request']->getUri());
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
                        'orderId' => 'bybit-spot-history-1',
                        'orderLinkId' => 'client-history-1',
                        'orderStatus' => 'Filled',
                        'avgPrice' => '2300',
                        'cumExecQty' => '0.04',
                        'cumExecValue' => '92',
                    ]],
                ],
            ]),
        ], $history);

        $response = $adapter->queryOrder($this->account(), 'ETHUSDT', 'client-history-1');

        $this->assertTrue($response['ok']);
        $this->assertSame('FILLED', $response['data']['status']);
        $this->assertSame('bybit-spot-history-1', $response['data']['orderId']);
        $this->assertCount(2, $history);
        $this->assertSame('/v5/order/realtime', $history[0]['request']->getUri()->getPath());
        $this->assertSame('/v5/order/history', $history[1]['request']->getUri()->getPath());
        $this->assertStringContainsString('orderLinkId=client-history-1', (string) $history[1]['request']->getUri());
    }

    public function test_close_order_details_combines_spot_order_and_executions_without_exchange_pnl(): void
    {
        $history = [];
        $adapter = $this->makeAdapter([
            $this->jsonResponse([
                'retCode' => 0,
                'retMsg' => 'OK',
                'result' => [
                    'list' => [[
                        'orderId' => 'bybit-spot-order-1',
                        'orderLinkId' => 'client-close-1',
                        'orderStatus' => 'Filled',
                        'avgPrice' => '2300',
                        'cumExecQty' => '0.04',
                        'cumExecValue' => '92',
                    ]],
                ],
            ]),
            $this->jsonResponse([
                'retCode' => 0,
                'retMsg' => 'OK',
                'result' => [
                    'list' => [
                        [
                            'orderId' => 'bybit-spot-order-1',
                            'execPrice' => '2290',
                            'execQty' => '0.02',
                            'execValue' => '45.8',
                            'execFee' => '0.00002',
                            'feeCurrency' => 'ETH',
                        ],
                        [
                            'orderId' => 'bybit-spot-order-1',
                            'execPrice' => '2310',
                            'execQty' => '0.02',
                            'execValue' => '46.2',
                            'execFee' => '0.00002',
                            'feeCurrency' => 'ETH',
                        ],
                    ],
                ],
            ]),
        ], $history);

        $response = $adapter->closeOrderDetails($this->account(), 'ETHUSDT', 'client-close-1');

        $this->assertTrue($response['ok']);
        $this->assertSame('success', $response['status']);
        $this->assertSame('bybit-spot-order-1', $response['data']['exchange_order_id']);
        $this->assertSame('client-close-1', $response['data']['client_order_id']);
        $this->assertSame('FILLED', $response['data']['order_status']);
        $this->assertSame(2300.0, $response['data']['price_exit']);
        $this->assertSame(0.04, $response['data']['executed_qty']);
        $this->assertSame(92.0, $response['data']['quote_qty']);
        $this->assertNull($response['data']['net_pnl']);
        $this->assertSame(0.00004, $response['data']['fee_total']);
        $this->assertSame('ETH', $response['data']['fee_asset']);
        $this->assertSame('/v5/execution/list', $history[1]['request']->getUri()->getPath());
    }

    protected function makeAdapter(array $responses = [], array &$history = [], array $settingsOverrides = []): BybitSpotAdapter
    {
        $mock = new MockHandler($responses);
        $stack = HandlerStack::create($mock);
        $stack->push(Middleware::history($history));

        return new class($this->makeSettings($settingsOverrides), new Client([
            'handler' => $stack,
            'http_errors' => false,
        ])) extends BybitSpotAdapter {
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
                return array_merge(self::BYBIT_SPOT_DEFAULTS, $this->overrides);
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
