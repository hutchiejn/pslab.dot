<?php

namespace Tests\Unit\TradingBots;

use App\Models\ExchangeApiKey;
use App\Services\Exchanges\Binance\Adapters\BinanceSpotAdapter;
use App\Services\Exchanges\ExchangeSettingsService;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class BinanceSpotAdapterTest extends TestCase
{
    public function test_native_protection_capability_is_disabled_until_spot_orders_have_tracked_identity(): void
    {
        $adapter = new BinanceSpotAdapter($this->makeSettings());

        $this->assertFalse($adapter->supportsNativeProtectionOrders());
    }

    public function test_non_live_spot_defaults_to_demo_mode_base_url(): void
    {
        $adapter = new class($this->makeSettings()) extends BinanceSpotAdapter {
            public function publicBaseUrls(string $mode): array
            {
                return $this->publicBaseUrlCandidates($mode);
            }
        };

        $this->assertSame(['https://demo-api.binance.com'], $adapter->publicBaseUrls('testnet'));
        $this->assertSame(['https://api.binance.com'], $adapter->publicBaseUrls('live'));
    }

    public function test_public_dns_resolution_pins_binance_host_when_lookup_succeeds(): void
    {
        $adapter = new class($this->makeSettings()) extends BinanceSpotAdapter {
            public function curlOptionsFor(string $url): array
            {
                return $this->withPublicDnsResolution($url, []);
            }

            protected function resolveHostViaPublicDns(?string $host): ?string
            {
                return $host === 'demo-api.binance.com' ? '54.250.31.158' : null;
            }
        };

        $options = $adapter->curlOptionsFor('https://demo-api.binance.com/api/v3/ping');

        $this->assertSame(['demo-api.binance.com:443:54.250.31.158'], $options['curl'][CURLOPT_RESOLVE]);
    }

    public function test_symbol_info_requests_only_the_selected_symbol(): void
    {
        Cache::forget('binance-spot-symbol-info-testnet-BTCUSDT');
        $history = [];
        $stack = HandlerStack::create(new MockHandler([
            new Response(200, [], json_encode([
                'symbols' => [[
                    'symbol' => 'BTCUSDT',
                    'filters' => [],
                ]],
            ], JSON_THROW_ON_ERROR)),
        ]));
        $stack->push(Middleware::history($history));
        $adapter = new class($this->makeSettings(), new Client([
            'handler' => $stack,
            'http_errors' => false,
        ])) extends BinanceSpotAdapter {
            protected function resolveHostViaPublicDns(?string $host): ?string
            {
                return null;
            }
        };

        $symbolInfo = $adapter->symbolInfo('btcusdt', 'testnet');

        $this->assertSame('BTCUSDT', $symbolInfo['symbol'] ?? null);
        $this->assertCount(1, $history);
        parse_str($history[0]['request']->getUri()->getQuery(), $query);
        $this->assertSame(['symbol' => 'BTCUSDT'], $query);
    }

    public function test_signed_payload_adds_hmac_signature(): void
    {
        $adapter = new BinanceSpotAdapter($this->makeSettings());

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

    public function test_test_connection_requires_authenticated_spot_endpoint(): void
    {
        $account = new ExchangeApiKey();
        $account->setRawAttributes([
            'key' => 'spot-key',
            'secret' => 'spot-secret',
            'is_live' => false,
        ], true);

        $adapter = new class($this->makeSettings()) extends BinanceSpotAdapter {
            public array $signedResponses = [];
            public array $publicResponses = [];

            public function queueSignedResponse(array $response): void
            {
                $this->signedResponses[] = $response;
            }

            public function queuePublicResponse(array $response): void
            {
                $this->publicResponses[] = $response;
            }

            protected function signedRequest(ExchangeApiKey $account, string $method, string $path, array $params = [], ?string $baseUrl = null): array
            {
                return array_shift($this->signedResponses) ?: [
                    'ok' => false,
                    'status' => 'failed',
                    'message' => 'No signed response queued.',
                    'data' => null,
                ];
            }

            protected function publicRequest(string $mode, string $method, string $path, array $params = []): array
            {
                return array_shift($this->publicResponses) ?: [
                    'ok' => true,
                    'status' => 'fulfilled',
                    'http_status' => 200,
                    'message' => null,
                    'data' => [],
                ];
            }
        };

        $adapter->queueSignedResponse([
            'ok' => false,
            'status' => 'failed',
            'http_status' => 401,
            'message' => 'Binance -2015: Invalid API-key, IP, or permissions for action. (HTTP 401)',
            'data' => ['code' => -2015, 'msg' => 'Invalid API-key, IP, or permissions for action.'],
        ]);
        $adapter->queuePublicResponse([
            'ok' => true,
            'status' => 'fulfilled',
            'http_status' => 200,
            'message' => null,
            'data' => [],
        ]);

        $response = $adapter->testConnection($account);

        $this->assertFalse($response['ok']);
        $this->assertSame('failed', $response['status']);
        $this->assertTrue($response['connectivity_ok']);
        $this->assertStringContainsString('Binance -2015', $response['message']);
    }

    public function test_response_message_points_non_live_auth_errors_to_demo_mode_keys(): void
    {
        $adapter = new class($this->makeSettings()) extends BinanceSpotAdapter {
            public function responseMessageFor(int $statusCode, string $body, ?array $data, bool $unknown, ?bool $isLive = null): ?string
            {
                return $this->responseMessage($statusCode, $body, $data, $unknown, $isLive);
            }
        };

        $message = $adapter->responseMessageFor(401, '', [
            'code' => -2015,
            'msg' => 'Invalid API-key, IP, or permissions for action.',
        ], false, false);

        $this->assertStringContainsString('demo.binance.com', (string) $message);
        $this->assertStringNotContainsString('SPOT Testnet keys from testnet.binance.vision', (string) $message);
    }

    public function test_response_message_points_non_live_signature_errors_to_trimmed_hmac_demo_keys(): void
    {
        $adapter = new class($this->makeSettings()) extends BinanceSpotAdapter {
            public function responseMessageFor(int $statusCode, string $body, ?array $data, bool $unknown, ?bool $isLive = null): ?string
            {
                return $this->responseMessage($statusCode, $body, $data, $unknown, $isLive);
            }
        };

        $message = $adapter->responseMessageFor(400, '', [
            'code' => -1022,
            'msg' => 'Signature for this request is not valid.',
        ], false, false);

        $this->assertStringContainsString('Re-copy the API key and secret', (string) $message);
        $this->assertStringContainsString('HMAC', (string) $message);
        $this->assertStringContainsString('RSA/Ed25519', (string) $message);
        $this->assertStringContainsString('demo.binance.com', (string) $message);
    }

    public function test_cancel_open_orders_treats_unknown_order_as_success_after_confirming_none_remain(): void
    {
        $account = new ExchangeApiKey();
        $adapter = new class($this->makeSettings()) extends BinanceSpotAdapter {
            public array $requests = [];
            public array $responses = [];

            protected function signedRequest(ExchangeApiKey $account, string $method, string $path, array $params = [], ?string $baseUrl = null): array
            {
                $this->requests[] = compact('method', 'path', 'params');

                return array_shift($this->responses);
            }
        };
        $adapter->responses = [
            [
                'ok' => false,
                'status' => 'failed',
                'http_status' => 400,
                'message' => 'Binance -2011: Unknown order sent. (HTTP 400)',
                'data' => ['code' => -2011, 'msg' => 'Unknown order sent.'],
            ],
            [
                'ok' => true,
                'status' => 'fulfilled',
                'http_status' => 200,
                'message' => null,
                'data' => [],
            ],
        ];

        $response = $adapter->cancelOpenOrders($account, 'btcusdt');

        $this->assertTrue($response['ok']);
        $this->assertSame('fulfilled', $response['status']);
        $this->assertTrue($response['verified_no_open_orders']);
        $this->assertSame([
            ['method' => 'DELETE', 'path' => '/api/v3/openOrders', 'params' => ['symbol' => 'BTCUSDT']],
            ['method' => 'GET', 'path' => '/api/v3/openOrders', 'params' => ['symbol' => 'BTCUSDT']],
        ], $adapter->requests);
    }

    public function test_cancel_open_orders_preserves_unknown_order_failure_when_orders_still_exist(): void
    {
        $account = new ExchangeApiKey();
        $adapter = new class($this->makeSettings()) extends BinanceSpotAdapter {
            public array $responses = [];

            protected function signedRequest(ExchangeApiKey $account, string $method, string $path, array $params = [], ?string $baseUrl = null): array
            {
                return array_shift($this->responses);
            }
        };
        $failure = [
            'ok' => false,
            'status' => 'failed',
            'http_status' => 400,
            'message' => 'Binance -2011: Unknown order sent. (HTTP 400)',
            'data' => ['code' => -2011, 'msg' => 'Unknown order sent.'],
        ];
        $adapter->responses = [
            $failure,
            [
                'ok' => true,
                'status' => 'fulfilled',
                'http_status' => 200,
                'message' => null,
                'data' => [['orderId' => 123]],
            ],
        ];

        $this->assertSame($failure, $adapter->cancelOpenOrders($account, 'BTCUSDT'));
    }

    public function test_native_protection_percent_price_rejection_falls_back_to_application_evaluation(): void
    {
        $account = new ExchangeApiKey();
        $adapter = new class($this->makeSettings()) extends BinanceSpotAdapter {
            public array $response = [];

            protected function signedRequest(ExchangeApiKey $account, string $method, string $path, array $params = [], ?string $baseUrl = null): array
            {
                return $this->response;
            }
        };
        $adapter->response = [
            'ok' => false,
            'status' => 'failed',
            'http_status' => 400,
            'message' => 'Binance -1013: Filter failure: PERCENT_PRICE_BY_SIDE (HTTP 400)',
            'data' => ['code' => -1013, 'msg' => 'Filter failure: PERCENT_PRICE_BY_SIDE'],
        ];

        $response = $adapter->placeTakeProfitOrder($account, [
            'symbol' => 'BTCUSDT',
            'side' => 'SELL',
            'quantity' => '0.00259',
            'stopPrice' => '153433.37',
        ]);

        $this->assertFalse($response['ok']);
        $this->assertSame('not_supported', $response['status']);
        $this->assertStringContainsString('price evaluation remains active', $response['message']);
    }

    public function test_native_protection_other_filter_rejection_remains_failed(): void
    {
        $account = new ExchangeApiKey();
        $adapter = new class($this->makeSettings()) extends BinanceSpotAdapter {
            public array $response = [];

            protected function signedRequest(ExchangeApiKey $account, string $method, string $path, array $params = [], ?string $baseUrl = null): array
            {
                return $this->response;
            }
        };
        $failure = [
            'ok' => false,
            'status' => 'failed',
            'http_status' => 400,
            'message' => 'Binance -1013: Filter failure: LOT_SIZE (HTTP 400)',
            'data' => ['code' => -1013, 'msg' => 'Filter failure: LOT_SIZE'],
        ];
        $adapter->response = $failure;

        $this->assertSame($failure, $adapter->placeTakeProfitOrder($account, [
            'symbol' => 'BTCUSDT',
            'side' => 'SELL',
            'quantity' => '0.00259',
            'stopPrice' => '153433.37',
        ]));
    }

    protected function makeSettings(array $overrides = []): ExchangeSettingsService
    {
        return new class($overrides) extends ExchangeSettingsService {
            public function __construct(private array $overrides = [])
            {
            }

            public function forExchangeName(string $exchangeName): array
            {
                return array_merge(self::BINANCE_SPOT_DEFAULTS, $this->overrides);
            }

            public function baseUrlForExchangeName(string $exchangeName, string $mode): string
            {
                $settings = $this->forExchangeName($exchangeName);

                return rtrim((string) ($mode === 'live'
                    ? $settings['live_base_url']
                    : $settings['demo_base_url']), '/');
            }

            public function demoBaseUrlForExchangeName(string $exchangeName): string
            {
                $settings = $this->forExchangeName($exchangeName);

                return rtrim((string) ($settings['demo_base_url'] ?? ''), '/');
            }

            public function legacyTestnetBaseUrlForExchangeName(string $exchangeName): string
            {
                $settings = $this->forExchangeName($exchangeName);

                return rtrim((string) ($settings['legacy_testnet_base_url'] ?? ''), '/');
            }
        };
    }
}
