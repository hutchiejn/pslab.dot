<?php

namespace Tests\Unit\TradingBots;

use App\Models\ExchangeApiKey;
use App\Services\Exchanges\ExchangeSettingsService;
use App\Services\Exchanges\Okx\Adapters\OkxFuturesAdapter;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;

class OkxFuturesAdapterTest extends TestCase
{
    public function test_incomplete_position_rows_never_report_flat(): void
    {
        foreach ([['pos' => '0'], [['instId' => 'BTC-USDT-SWAP']], [['instId' => 'BTC-USDT-SWAP', 'pos' => 'unknown']],
            [['instId' => 'ETH-USDT-SWAP', 'pos' => '1']], [null]] as $rows) {
            $mock = new MockHandler([$this->jsonResponse(['code' => '0', 'msg' => '', 'data' => $rows])]);
            $adapter = new class($this->makeSettings(), new Client(['handler' => HandlerStack::create($mock)])) extends OkxFuturesAdapter {
                protected function resolveHostViaPublicDns(?string $host): ?string { return null; }
                protected function resolveHostIpsViaPublicDns(?string $host): array { return []; }
            };

            $response = $adapter->position($this->account(), 'BTCUSDT');

            $this->assertFalse($response['ok']);
            $this->assertArrayNotHasKey('normalized_position', $response['data']);
        }
    }

    public function test_successful_empty_position_list_reports_explicit_flat_quantity(): void
    {
        $mock = new MockHandler([$this->jsonResponse(['code' => '0', 'msg' => '', 'data' => []])]);
        $adapter = new class($this->makeSettings(), new Client(['handler' => HandlerStack::create($mock)])) extends OkxFuturesAdapter {
            protected function resolveHostViaPublicDns(?string $host): ?string { return null; }
            protected function resolveHostIpsViaPublicDns(?string $host): array { return []; }
        };

        $response = $adapter->position($this->account(), 'BTCUSDT');

        $this->assertTrue($response['ok']);
        $this->assertSame(0.0, $response['data']['normalized_position']['quantity']);
    }

    public function test_change_leverage_applies_saved_margin_mode_to_okx_swap(): void
    {
        $history = [];
        $mock = new MockHandler([
            $this->jsonResponse([
                'code' => '0',
                'msg' => '',
                'data' => [[
                    'instId' => 'BTC-USDT-SWAP',
                    'lever' => '5',
                    'mgnMode' => 'isolated',
                ]],
            ]),
        ]);
        $stack = HandlerStack::create($mock);
        $stack->push(Middleware::history($history));
        $adapter = new class($this->makeSettings(), new Client([
            'handler' => $stack,
            'http_errors' => false,
        ])) extends OkxFuturesAdapter {
            protected function resolveHostViaPublicDns(?string $host): ?string
            {
                return null;
            }

            protected function resolveHostIpsViaPublicDns(?string $host): array
            {
                return [];
            }
        };

        $response = $adapter->changeLeverage($this->account(), 'BTCUSDT', 5, 'isolated');
        $payload = json_decode((string) $history[0]['request']->getBody(), true);

        $this->assertTrue($response['ok']);
        $this->assertSame('/api/v5/account/set-leverage', $history[0]['request']->getUri()->getPath());
        $this->assertSame('BTC-USDT-SWAP', $payload['instId']);
        $this->assertSame('isolated', $payload['mgnMode']);
        $this->assertSame('5', $payload['lever']);
    }

    public function test_public_dns_resolution_pins_okx_host_when_lookup_succeeds(): void
    {
        $adapter = new class($this->makeSettings()) extends OkxFuturesAdapter {
            public function curlOptionsFor(string $url): array
            {
                return $this->withPublicDnsResolution($url, []);
            }

            protected function resolveHostViaPublicDns(?string $host): ?string
            {
                return $host === 'www.okx.com' ? '13.248.241.88' : null;
            }

            protected function resolveHostIpsViaPublicDns(?string $host): array
            {
                return [];
            }
        };

        $options = $adapter->curlOptionsFor('https://www.okx.com/api/v5/account/balance');

        $this->assertSame(['www.okx.com:443:13.248.241.88'], $options['curl'][CURLOPT_RESOLVE]);
    }

    public function test_connection_retries_without_public_dns_pin_when_pinned_host_times_out(): void
    {
        $history = [];
        $mock = new MockHandler([
            new ConnectException(
                'cURL error 28: Failed to connect to www.okx.com port 443 after 21055 ms: Couldn\'t connect to server',
                new Request('GET', 'https://www.okx.com/api/v5/account/balance')
            ),
            $this->jsonResponse([
                'code' => '0',
                'msg' => '',
                'data' => [],
            ]),
        ]);
        $stack = HandlerStack::create($mock);
        $stack->push(Middleware::history($history));
        $adapter = new class($this->makeSettings(), new Client([
            'handler' => $stack,
            'http_errors' => false,
        ])) extends OkxFuturesAdapter {
            protected function resolveHostViaPublicDns(?string $host): ?string
            {
                return $host === 'www.okx.com' ? '13.248.241.88' : null;
            }

            protected function resolveHostIpsViaPublicDns(?string $host): array
            {
                return [];
            }
        };

        $response = $adapter->testConnection($this->account());

        $this->assertTrue($response['ok']);
        $this->assertTrue($response['dns_resolve_fallback']);
        $this->assertSame(['www.okx.com:443:13.248.241.88'], $history[0]['options']['curl'][CURLOPT_RESOLVE]);
        $this->assertArrayNotHasKey(CURLOPT_RESOLVE, $history[1]['options']['curl'] ?? []);
    }

    public function test_connection_retries_with_next_public_dns_ip_before_local_dns_when_pinned_host_times_out(): void
    {
        $history = [];
        $mock = new MockHandler([
            new ConnectException(
                'cURL error 28: Failed to connect to www.okx.com port 443 after 21055 ms: Couldn\'t connect to server',
                new Request('GET', 'https://www.okx.com/api/v5/account/balance')
            ),
            $this->jsonResponse([
                'code' => '0',
                'msg' => '',
                'data' => [],
            ]),
        ]);
        $stack = HandlerStack::create($mock);
        $stack->push(Middleware::history($history));
        $adapter = new class($this->makeSettings(), new Client([
            'handler' => $stack,
            'http_errors' => false,
        ])) extends OkxFuturesAdapter {
            protected function resolveHostViaPublicDns(?string $host): ?string
            {
                return $host === 'www.okx.com' ? '13.248.241.88' : null;
            }

            protected function resolveHostIpsViaPublicDns(?string $host): array
            {
                return $host === 'www.okx.com'
                    ? ['13.248.241.88', '76.223.0.84']
                    : [];
            }
        };

        $response = $adapter->testConnection($this->account());

        $this->assertTrue($response['ok']);
        $this->assertTrue($response['dns_resolve_fallback']);
        $this->assertSame(['www.okx.com:443:13.248.241.88'], $history[0]['options']['curl'][CURLOPT_RESOLVE]);
        $this->assertSame(['www.okx.com:443:76.223.0.84'], $history[1]['options']['curl'][CURLOPT_RESOLVE]);
    }

    public function test_connection_invalid_signature_returns_actionable_message(): void
    {
        $history = [];
        $mock = new MockHandler([
            $this->jsonResponse([
                'code' => '50113',
                'msg' => 'Invalid Sign',
                'data' => [],
            ], 401),
        ]);
        $stack = HandlerStack::create($mock);
        $stack->push(Middleware::history($history));
        $adapter = new class($this->makeSettings(), new Client([
            'handler' => $stack,
            'http_errors' => false,
        ])) extends OkxFuturesAdapter {
            protected function resolveHostViaPublicDns(?string $host): ?string
            {
                return null;
            }

            protected function resolveHostIpsViaPublicDns(?string $host): array
            {
                return [];
            }
        };

        $response = $adapter->testConnection($this->account());

        $this->assertFalse($response['ok']);
        $this->assertStringContainsString('Invalid signature', $response['message']);
        $this->assertStringContainsString('demo vs live', $response['message']);
        $this->assertStringContainsString('us.okx.com', $response['message']);
        $this->assertSame('/api/v5/account/balance', $history[0]['request']->getUri()->getPath());
    }

    public function test_place_market_order_surfaces_operation_error_when_okx_returns_code_one(): void
    {
        $history = [];
        $mock = new MockHandler([
            $this->jsonResponse([
                'code' => '0',
                'msg' => '',
                'data' => [
                    ['posMode' => 'net_mode'],
                ],
            ]),
            $this->instrumentResponse(),
            $this->jsonResponse([
                'code' => '1',
                'msg' => 'All operations failed',
                'data' => [
                    [
                        'clOrdId' => 'psl-order-1',
                        'ordId' => '',
                        'sCode' => '51008',
                        'sMsg' => 'Insufficient margin',
                    ],
                ],
            ], 200),
        ]);
        $stack = HandlerStack::create($mock);
        $stack->push(Middleware::history($history));
        $adapter = new class($this->makeSettings(), new Client([
            'handler' => $stack,
            'http_errors' => false,
        ])) extends OkxFuturesAdapter {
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
            'side' => 'buy',
            'quantity' => 0.01,
            'margin_mode' => 'isolated',
            'reduce_only' => false,
            'client_order_id' => 'psl-order-1',
        ]);

        $this->assertFalse($response['ok']);
        $this->assertStringContainsString('OKX operation 51008: Insufficient margin', $response['message']);
        $this->assertStringContainsString('(HTTP 200)', $response['message']);
        $this->assertSame('/api/v5/account/config', $history[0]['request']->getUri()->getPath());
        $this->assertSame('/api/v5/public/instruments', $history[1]['request']->getUri()->getPath());
        $this->assertSame('/api/v5/trade/order', $history[2]['request']->getUri()->getPath());
        $payload = json_decode((string) $history[2]['request']->getBody(), true);
        $this->assertSame('isolated', $payload['tdMode'] ?? null);
    }

    public function test_place_market_order_code_one_includes_operation_summary_when_smsg_missing(): void
    {
        $history = [];
        $mock = new MockHandler([
            $this->jsonResponse([
                'code' => '0',
                'msg' => '',
                'data' => [
                    ['posMode' => 'net_mode'],
                ],
            ]),
            $this->instrumentResponse(),
            $this->jsonResponse([
                'code' => '1',
                'msg' => 'All operations failed',
                'data' => [
                    [
                        'clOrdId' => 'psl-order-2',
                        'ordId' => '',
                        'sCode' => '51008',
                        'subCode' => '51008',
                        'sMsg' => '',
                    ],
                ],
            ], 200),
        ]);
        $stack = HandlerStack::create($mock);
        $stack->push(Middleware::history($history));
        $adapter = new class($this->makeSettings(), new Client([
            'handler' => $stack,
            'http_errors' => false,
        ])) extends OkxFuturesAdapter {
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
            'side' => 'buy',
            'quantity' => 0.01,
            'margin_mode' => 'isolated',
            'reduce_only' => false,
            'client_order_id' => 'psl-order-2',
        ]);

        $this->assertFalse($response['ok']);
        $this->assertStringContainsString('OKX 1: All operations failed', $response['message']);
        $this->assertStringContainsString('Details: code=51008/51008, id=psl-order-2', $response['message']);
        $this->assertStringContainsString('(HTTP 200)', $response['message']);
        $this->assertSame('/api/v5/account/config', $history[0]['request']->getUri()->getPath());
        $this->assertSame('/api/v5/public/instruments', $history[1]['request']->getUri()->getPath());
        $this->assertSame('/api/v5/trade/order', $history[2]['request']->getUri()->getPath());
        $payload = json_decode((string) $history[2]['request']->getBody(), true);
        $this->assertSame('isolated', $payload['tdMode'] ?? null);
    }

    public function test_place_market_order_adds_pos_side_for_okx_long_short_mode(): void
    {
        $history = [];
        $mock = new MockHandler([
            $this->jsonResponse([
                'code' => '0',
                'msg' => '',
                'data' => [
                    ['posMode' => 'long_short_mode'],
                ],
            ]),
            $this->instrumentResponse(),
            $this->jsonResponse([
                'code' => '0',
                'msg' => '',
                'data' => [
                    [
                        'clOrdId' => 'psl-order-3',
                        'ordId' => '12345',
                        'sCode' => '0',
                        'sMsg' => '',
                    ],
                ],
            ], 200),
        ]);
        $stack = HandlerStack::create($mock);
        $stack->push(Middleware::history($history));
        $adapter = new class($this->makeSettings(), new Client([
            'handler' => $stack,
            'http_errors' => false,
        ])) extends OkxFuturesAdapter {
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
            'side' => 'sell',
            'quantity' => 0.01,
            'margin_mode' => 'isolated',
            'reduce_only' => false,
            'client_order_id' => 'psl-order-3',
        ]);

        $payload = json_decode((string) $history[2]['request']->getBody(), true);

        $this->assertTrue($response['ok']);
        $this->assertSame('/api/v5/account/config', $history[0]['request']->getUri()->getPath());
        $this->assertSame('/api/v5/public/instruments', $history[1]['request']->getUri()->getPath());
        $this->assertSame('/api/v5/trade/order', $history[2]['request']->getUri()->getPath());
        $this->assertSame('isolated', $payload['tdMode'] ?? null);
        $this->assertSame('short', $payload['posSide'] ?? null);
        $this->assertSame('1', $payload['sz'] ?? null);
    }

    public function test_place_market_order_omits_pos_side_for_okx_net_mode(): void
    {
        $history = [];
        $mock = new MockHandler([
            $this->jsonResponse([
                'code' => '0',
                'msg' => '',
                'data' => [
                    ['posMode' => 'net_mode'],
                ],
            ]),
            $this->instrumentResponse(),
            $this->jsonResponse([
                'code' => '0',
                'msg' => '',
                'data' => [
                    [
                        'clOrdId' => 'psl-order-4',
                        'ordId' => '12346',
                        'sCode' => '0',
                        'sMsg' => '',
                    ],
                ],
            ], 200),
        ]);
        $stack = HandlerStack::create($mock);
        $stack->push(Middleware::history($history));
        $adapter = new class($this->makeSettings(), new Client([
            'handler' => $stack,
            'http_errors' => false,
        ])) extends OkxFuturesAdapter {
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
            'side' => 'buy',
            'quantity' => 0.01,
            'margin_mode' => 'isolated',
            'reduce_only' => false,
            'client_order_id' => 'psl-order-4',
        ]);

        $payload = json_decode((string) $history[2]['request']->getBody(), true);

        $this->assertTrue($response['ok']);
        $this->assertSame('isolated', $payload['tdMode'] ?? null);
        $this->assertArrayNotHasKey('posSide', $payload);
        $this->assertSame('1', $payload['sz'] ?? null);
    }

    public function test_symbol_info_exposes_okx_swap_lot_rules_in_base_quantity_units(): void
    {
        $mock = new MockHandler([
            $this->instrumentResponse([
                'ctVal' => '0.01',
                'minSz' => '0.01',
                'lotSz' => '0.01',
                'maxMktSz' => '100',
            ]),
        ]);
        $adapter = new class($this->makeSettings(), new Client([
            'handler' => HandlerStack::create($mock),
            'http_errors' => false,
        ])) extends OkxFuturesAdapter {
            protected function resolveHostViaPublicDns(?string $host): ?string
            {
                return null;
            }

            protected function resolveHostIpsViaPublicDns(?string $host): array
            {
                return [];
            }
        };

        $symbolInfo = $adapter->symbolInfo('BTCUSDT');

        $filter = $symbolInfo['filters'][0] ?? [];

        $this->assertSame('0.0001', $filter['minQty'] ?? null);
        $this->assertSame('0.0001', $filter['stepSize'] ?? null);
        $this->assertSame('1', $filter['maxQty'] ?? null);
        $this->assertSame('0.01', $symbolInfo['okx_ct_val'] ?? null);
        $this->assertSame('0.01', $symbolInfo['okx_lot_sz'] ?? null);
    }

    public function test_position_converts_okx_swap_contract_position_to_base_quantity(): void
    {
        $history = [];
        $mock = new MockHandler([
            $this->jsonResponse([
                'code' => '0',
                'msg' => '',
                'data' => [
                    [
                        'instId' => 'BTC-USDT-SWAP',
                        'pos' => '2',
                        'posSide' => 'long',
                        'avgPx' => '50000',
                        'markPx' => '50100',
                        'upl' => '2',
                    ],
                ],
            ]),
            $this->instrumentResponse([
                'ctVal' => '0.01',
            ]),
        ]);
        $stack = HandlerStack::create($mock);
        $stack->push(Middleware::history($history));
        $adapter = new class($this->makeSettings(), new Client([
            'handler' => $stack,
            'http_errors' => false,
        ])) extends OkxFuturesAdapter {
            protected function resolveHostViaPublicDns(?string $host): ?string
            {
                return null;
            }

            protected function resolveHostIpsViaPublicDns(?string $host): array
            {
                return [];
            }
        };

        $position = $adapter->position($this->account(), 'BTCUSDT');

        $this->assertTrue($position['ok']);
        $this->assertSame('0.02', $position['data']['positionAmt']);
        $this->assertSame('2', $position['data']['okx_contracts']);
        $this->assertSame('/api/v5/account/positions', $history[0]['request']->getUri()->getPath());
        $this->assertSame('/api/v5/public/instruments', $history[1]['request']->getUri()->getPath());
    }

    protected function jsonResponse(array $payload, int $status = 200): Response
    {
        return new Response($status, ['Content-Type' => 'application/json'], json_encode($payload));
    }

    protected function instrumentResponse(array $overrides = []): Response
    {
        return $this->jsonResponse([
            'code' => '0',
            'msg' => '',
            'data' => [
                array_merge([
                    'instType' => 'SWAP',
                    'instId' => 'BTC-USDT-SWAP',
                    'baseCcy' => 'BTC',
                    'quoteCcy' => 'USDT',
                    'settleCcy' => 'USDT',
                    'state' => 'live',
                    'ctVal' => '0.01',
                    'ctValCcy' => 'BTC',
                    'minSz' => '0.01',
                    'lotSz' => '0.01',
                    'maxMktSz' => '100',
                    'maxLmtSz' => '100',
                ], $overrides),
            ],
        ]);
    }

    protected function account(): ExchangeApiKey
    {
        $account = new ExchangeApiKey();
        $account->setRawAttributes([
            'key' => 'test-okx-key',
            'secret' => 'test-okx-secret',
            'passphrase' => 'test-okx-passphrase',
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
                return array_merge(self::OKX_FUTURES_DEFAULTS, $this->overrides);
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
