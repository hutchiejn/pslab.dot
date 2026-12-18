<?php

namespace Tests\Unit\TradingBots;

use App\Models\ExchangeApiKey;
use App\Services\Exchanges\ExchangeSettingsService;
use App\Services\Exchanges\Kucoin\Adapters\KucoinFuturesAdapter;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;

class KucoinFuturesAdapterTest extends TestCase
{
    public function test_change_leverage_switches_to_saved_isolated_margin_mode(): void
    {
        $history = [];
        $adapter = $this->makeAdapter([
            $this->jsonResponse($this->contractsPayload()),
            $this->jsonResponse([
                'code' => '200000',
                'data' => [
                    'symbol' => 'XBTUSDTM',
                    'marginMode' => 'ISOLATED',
                ],
            ]),
        ], $history);

        $response = $adapter->changeLeverage($this->account(), 'BTCUSDT', 5, 'isolated');
        $marginPayload = $this->requestJsonForPath($history, '/api/v2/position/changeMarginMode');

        $this->assertTrue($response['ok']);
        $this->assertSame('XBTUSDTM', $marginPayload['symbol']);
        $this->assertSame('ISOLATED', $marginPayload['marginMode']);
        $this->assertSame(5, $response['data']['leverage']);
    }

    public function test_place_market_order_uses_saved_cross_margin_mode(): void
    {
        $history = [];
        $adapter = $this->makeAdapter([
            $this->jsonResponse($this->contractsPayload()),
            $this->jsonResponse([
                'code' => '200000',
                'data' => [
                    'orderId' => 'kucoin-order-1',
                ],
            ]),
        ], $history);

        $response = $adapter->placeMarketOrder($this->account(), [
            'symbol' => 'BTCUSDT',
            'side' => 'BUY',
            'quantity' => '0.002',
            'margin_mode' => 'cross',
            'reduce_only' => false,
            'client_order_id' => 'kucoin-open-1',
        ]);

        $orderPayload = $this->requestJsonForPath($history, '/api/v1/orders');

        $this->assertTrue($response['ok']);
        $this->assertSame('CROSS', $orderPayload['marginMode']);
        $this->assertSame('BOTH', $orderPayload['positionSide']);
        $this->assertArrayNotHasKey('leverage', $orderPayload);
    }

    public function test_place_market_order_keeps_isolated_margin_mode_and_order_leverage(): void
    {
        $history = [];
        $adapter = $this->makeAdapter([
            $this->jsonResponse($this->contractsPayload()),
            $this->jsonResponse([
                'code' => '200000',
                'data' => [
                    'orderId' => 'kucoin-order-2',
                ],
            ]),
        ], $history);

        $response = $adapter->placeMarketOrder($this->account(), [
            'symbol' => 'BTCUSDT',
            'side' => 'SELL',
            'quantity' => '0.002',
            'margin_mode' => 'isolated',
            'leverage' => 5,
            'reduce_only' => true,
            'client_order_id' => 'kucoin-close-1',
        ]);

        $orderPayload = $this->requestJsonForPath($history, '/api/v1/orders');

        $this->assertTrue($response['ok']);
        $this->assertSame('ISOLATED', $orderPayload['marginMode']);
        $this->assertSame(5, $orderPayload['leverage']);
        $this->assertTrue($orderPayload['reduceOnly']);
    }

    public function test_place_market_order_does_not_retry_after_margin_mode_mismatch(): void
    {
        $history = [];
        $adapter = $this->makeAdapter([
            $this->jsonResponse($this->contractsPayload()),
            $this->jsonResponse([
                'code' => '330005',
                'msg' => "The order's margin mode does not match the selected one. Please switch and try again.",
            ], 200),
        ], $history);

        $response = $adapter->placeMarketOrder($this->account(), [
            'symbol' => 'BTCUSDT',
            'side' => 'SELL',
            'quantity' => '0.002',
            'margin_mode' => 'isolated',
            'leverage' => 5,
            'reduce_only' => true,
            'client_order_id' => 'kucoin-close-1',
        ]);

        $orderPayloads = $this->requestJsonsForPath($history, '/api/v1/orders');

        $this->assertFalse($response['ok']);
        $this->assertCount(1, $orderPayloads);
        $this->assertSame('ISOLATED', $orderPayloads[0]['marginMode']);
        $this->assertSame(5, $orderPayloads[0]['leverage']);
        $this->assertTrue($orderPayloads[0]['reduceOnly']);
    }

    public function test_place_market_order_marks_insufficient_balance_as_a_definitive_rejection(): void
    {
        $history = [];
        $adapter = $this->makeAdapter([
            $this->jsonResponse($this->contractsPayload()),
            $this->jsonResponse(['code' => '300003', 'msg' => 'Insufficient balance.']),
        ], $history);

        $response = $adapter->placeMarketOrder($this->account(), [
            'symbol' => 'BTCUSDT', 'side' => 'BUY', 'quantity' => '0.002',
            'margin_mode' => 'isolated', 'client_order_id' => 'kucoin-open-insufficient',
        ]);

        $this->assertFalse($response['ok']);
        $this->assertSame('rejected', $response['status']);
        $this->assertCount(1, $this->requestJsonsForPath($history, '/api/v1/orders'));
    }

    public function test_close_order_details_signs_the_exact_fills_query_with_key_version_three(): void
    {
        $history = [];
        $adapter = $this->makeAdapter([
            $this->jsonResponse($this->contractsPayload()),
            $this->jsonResponse([
                'code' => '200000',
                'data' => [
                    'id' => 'close-order-1',
                    'clientOid' => 'close-client-1',
                    'status' => 'done',
                    'avgDealPrice' => '100',
                    'dealSize' => 5,
                    'dealValue' => '0.5',
                ],
            ]),
            $this->jsonResponse([
                'code' => '200000',
                'data' => [
                    'items' => [[
                        'price' => '100',
                        'size' => 5,
                        'value' => '0.5',
                        'fee' => '0.01',
                        'feeCurrency' => 'USDT',
                        'pnl' => '0.4715',
                    ]],
                ],
            ]),
            $this->jsonResponse($this->contractsPayload()),
        ], $history);

        $response = $adapter->closeOrderDetails(
            $this->account(),
            'BTCUSDT',
            'close-client-1',
            'close-order-1'
        );

        $fillsRequest = collect($history)
            ->first(fn (array $transaction) => $transaction['request']->getUri()->getPath() === '/api/v1/fills')['request'];
        $requestTarget = $fillsRequest->getUri()->getPath() . '?' . $fillsRequest->getUri()->getQuery();
        $timestamp = $fillsRequest->getHeaderLine('KC-API-TIMESTAMP');
        $expectedSignature = base64_encode(hash_hmac(
            'sha256',
            $timestamp . 'GET' . $requestTarget,
            'test-secret-12345',
            true
        ));

        $this->assertTrue($response['ok']);
        $this->assertSame(100.0, $response['data']['price_exit']);
        $this->assertSame(0.4615, $response['data']['net_pnl']);
        $this->assertSame('orderId=close-order-1&symbol=XBTUSDTM&pageSize=50&currentPage=1', $fillsRequest->getUri()->getQuery());
        $this->assertSame($expectedSignature, $fillsRequest->getHeaderLine('KC-API-SIGN'));
        $this->assertSame('3', $fillsRequest->getHeaderLine('KC-API-KEY-VERSION'));
    }

    protected function contractsPayload(): array
    {
        return [
            'code' => '200000',
            'data' => [
                [
                    'symbol' => 'XBTUSDTM',
                    'quoteCurrency' => 'USDT',
                    'multiplier' => '0.001',
                    'lotSize' => 1,
                    'marketMaxOrderQty' => 100000,
                ],
            ],
        ];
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
                return array_merge(self::KUCOIN_FUTURES_DEFAULTS, $this->overrides);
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

    protected function makeAdapter(array $responses, array &$history): KucoinFuturesAdapter
    {
        $mock = new MockHandler($responses);
        $stack = HandlerStack::create($mock);
        $stack->push(Middleware::history($history));

        return new KucoinFuturesAdapter($this->makeSettings(), new Client([
            'handler' => $stack,
            'http_errors' => false,
        ]));
    }
}
