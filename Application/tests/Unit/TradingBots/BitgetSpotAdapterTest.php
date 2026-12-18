<?php

namespace Tests\Unit\TradingBots;

use App\Models\ExchangeApiKey;
use App\Services\Exchanges\Bitget\Adapters\BitgetSpotAdapter;
use App\Services\Exchanges\ExchangeSettingsService;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;

class BitgetSpotAdapterTest extends TestCase
{
    public function test_public_dns_resolution_pins_bitget_host_when_lookup_succeeds(): void
    {
        $adapter = new class($this->makeSettings()) extends BitgetSpotAdapter {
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

        $options = $adapter->curlOptionsFor('https://api.bitget.com/api/v2/spot/account/info');

        $this->assertSame(['api.bitget.com:443:172.67.74.61'], $options['curl'][CURLOPT_RESOLVE]);
    }

    public function test_market_buy_sends_quote_size_required_by_bitget_spot(): void
    {
        $history = [];
        $mock = new MockHandler([
            new Response(200, [], json_encode([
                'code' => '00000',
                'msg' => 'success',
                'data' => [
                    'orderId' => 'bitget-spot-open-1',
                    'clientOid' => 'bot-open-client-1',
                ],
            ])),
        ]);
        $handler = HandlerStack::create($mock);
        $handler->push(Middleware::history($history));
        $client = new Client([
            'handler' => $handler,
            'http_errors' => false,
        ]);
        $adapter = new class($this->makeSettings(), $client) extends BitgetSpotAdapter {
            public function latestPrice(string $symbol, string $mode = 'testnet'): string
            {
                return '80000';
            }

            protected function resolveHostViaPublicDns(?string $host): ?string
            {
                return null;
            }

            protected function resolveHostIpsViaPublicDns(?string $host): array
            {
                return [];
            }
        };

        $response = $adapter->placeMarketOrder($this->account(), [
            'symbol' => 'BTCUSDT',
            'side' => 'BUY',
            'quantity' => '0.00125',
            'client_order_id' => 'bot-open-client-1',
        ]);

        $this->assertTrue($response['ok']);
        $this->assertSame('/api/v2/spot/trade/place-order', $history[0]['request']->getUri()->getPath());
        $payload = json_decode((string) $history[0]['request']->getBody(), true);
        $this->assertSame('buy', $payload['side']);
        $this->assertSame('market', $payload['orderType']);
        $this->assertSame('100', $payload['size']);
        $this->assertSame('bot-open-client-1', $payload['clientOid']);
    }

    public function test_query_order_normalizes_filled_order_by_stable_client_id(): void
    {
        $history = [];
        $mock = new MockHandler([
            new Response(200, [], json_encode([
                'code' => '00000',
                'msg' => 'success',
                'data' => [[
                    'orderId' => 'bitget-scale-in-1',
                    'clientOid' => 'pslsi-bitget-recovery',
                    'status' => 'filled',
                    'priceAvg' => '100.50',
                    'baseVolume' => '0.10',
                    'quoteVolume' => '10.05',
                ]],
            ])),
        ]);
        $handler = HandlerStack::create($mock);
        $handler->push(Middleware::history($history));
        $adapter = new class($this->makeSettings(), new Client([
            'handler' => $handler,
            'http_errors' => false,
        ])) extends BitgetSpotAdapter {
            protected function resolveHostViaPublicDns(?string $host): ?string
            {
                return null;
            }

            protected function resolveHostIpsViaPublicDns(?string $host): array
            {
                return [];
            }
        };

        $response = $adapter->queryOrder($this->account(), 'BTCUSDT', 'pslsi-bitget-recovery');

        $this->assertTrue($response['ok']);
        $this->assertSame('FILLED', data_get($response, 'data.status'));
        $this->assertSame('0.1', data_get($response, 'data.executedQty'));
        $this->assertSame('100.5', data_get($response, 'data.avgPrice'));
        $this->assertSame('pslsi-bitget-recovery', data_get($response, 'data.clientOrderId'));
        $this->assertSame('/api/v2/spot/trade/orderInfo', $history[0]['request']->getUri()->getPath());
        $this->assertStringContainsString('clientOid=pslsi-bitget-recovery', (string) $history[0]['request']->getUri());
    }

    public function test_close_order_details_normalizes_order_info_when_exchange_order_id_is_used(): void
    {
        $history = [];
        $mock = new MockHandler([
            new Response(200, [], json_encode([
                'code' => '00000',
                'msg' => 'success',
                'data' => [
                    [
                        'orderId' => 'spot-close-123',
                        'clientOid' => 'spot-close-client-1',
                        'status' => 'filled',
                        'priceAvg' => '80745.59',
                        'baseVolume' => '0.000309',
                        'quoteVolume' => '24.95',
                    ],
                ],
            ])),
            new Response(200, [], json_encode([
                'code' => '00000',
                'msg' => 'success',
                'data' => [
                    [
                        'tradeId' => 'fill-1',
                        'priceAvg' => '80745.59',
                        'baseVolume' => '0.000309',
                        'quoteVolume' => '24.95',
                        'feeDetail' => [
                            'feeCoin' => 'USDT',
                            'totalFee' => '-0.02',
                        ],
                    ],
                ],
            ])),
        ]);
        $handler = HandlerStack::create($mock);
        $handler->push(Middleware::history($history));
        $client = new Client([
            'handler' => $handler,
            'http_errors' => false,
        ]);
        $adapter = new class($this->makeSettings(), $client) extends BitgetSpotAdapter {
            protected function resolveHostViaPublicDns(?string $host): ?string
            {
                return null;
            }

            protected function resolveHostIpsViaPublicDns(?string $host): array
            {
                return [];
            }
        };

        $response = $adapter->closeOrderDetails(
            $this->account(),
            'BTCUSDT',
            'spot-close-client-1',
            'spot-close-123'
        );

        $this->assertTrue($response['ok']);
        $this->assertSame('success', $response['status']);
        $this->assertSame('FILLED', $response['data']['order_status']);
        $this->assertSame('spot-close-123', $response['data']['exchange_order_id']);
        $this->assertSame('spot-close-client-1', $response['data']['client_order_id']);
        $this->assertEqualsWithDelta(24.95 / 0.000309, $response['data']['price_exit'], 0.00000001);
        $this->assertEqualsWithDelta(0.000309, $response['data']['executed_qty'], 0.00000001);
        $this->assertEqualsWithDelta(24.95, $response['data']['quote_qty'], 0.00000001);
        $this->assertEqualsWithDelta(0.02, $response['data']['fee_total'], 0.00000001);
        $this->assertSame('USDT', $response['data']['fee_asset']);
    }

    public function test_close_order_details_reads_fills_for_terminal_canceled_partial_order(): void
    {
        $history = [];
        $mock = new MockHandler([
            new Response(200, [], json_encode([
                'code' => '00000',
                'msg' => 'success',
                'data' => [[
                    'orderId' => 'bitget-partial-cancel-1',
                    'clientOid' => 'pslsi-partial-cancel-1',
                    'status' => 'canceled',
                    'priceAvg' => '110',
                    'baseVolume' => '0.05',
                    'quoteVolume' => '5.5',
                ]],
            ])),
            new Response(200, [], json_encode([
                'code' => '00000',
                'msg' => 'success',
                'data' => [[
                    'tradeId' => 'partial-fill-1',
                    'priceAvg' => '110',
                    'baseVolume' => '0.05',
                    'quoteVolume' => '5.5',
                    'feeDetail' => [
                        'feeCoin' => 'BTC',
                        'totalFee' => '-0.00005',
                    ],
                ]],
            ])),
        ]);
        $handler = HandlerStack::create($mock);
        $handler->push(Middleware::history($history));
        $adapter = new class($this->makeSettings(), new Client([
            'handler' => $handler,
            'http_errors' => false,
        ])) extends BitgetSpotAdapter {
            protected function resolveHostViaPublicDns(?string $host): ?string
            {
                return null;
            }

            protected function resolveHostIpsViaPublicDns(?string $host): array
            {
                return [];
            }
        };

        $response = $adapter->closeOrderDetails(
            $this->account(),
            'BTCUSDT',
            'pslsi-partial-cancel-1',
            'bitget-partial-cancel-1'
        );

        $this->assertTrue($response['ok']);
        $this->assertSame('success', $response['status']);
        $this->assertSame('CANCELED', $response['data']['order_status']);
        $this->assertEqualsWithDelta(0.05, $response['data']['executed_qty'], 0.00000001);
        $this->assertEqualsWithDelta(5.5, $response['data']['quote_qty'], 0.00000001);
        $this->assertEqualsWithDelta(0.00005, $response['data']['fee_total'], 0.000000001);
        $this->assertSame('BTC', $response['data']['fee_asset']);
        $this->assertCount(2, $history);
        $this->assertSame('/api/v2/spot/trade/fills', $history[1]['request']->getUri()->getPath());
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
                return array_merge(self::BITGET_SPOT_DEFAULTS, $this->overrides);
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
