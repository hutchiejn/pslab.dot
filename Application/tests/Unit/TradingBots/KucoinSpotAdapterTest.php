<?php

namespace Tests\Unit\TradingBots;

use App\Models\ExchangeApiKey;
use App\Services\Exchanges\ExchangeSettingsService;
use App\Services\Exchanges\Kucoin\Adapters\KucoinSpotAdapter;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;

class KucoinSpotAdapterTest extends TestCase
{
    public function test_close_order_details_includes_symbol_when_querying_hf_order_by_exchange_order_id(): void
    {
        $history = [];
        $adapter = $this->makeAdapter([
            $this->jsonResponse([
                'code' => '200000',
                'data' => [
                    'id' => 'kucoin-spot-order-1',
                    'symbol' => 'BTC-USDT',
                    'status' => 'done',
                    'active' => false,
                    'dealSize' => '0.000194',
                    'dealFunds' => '15.03015',
                    'dealAveragePrice' => '77475',
                    'clientOid' => 'psl_9_close',
                ],
            ]),
            $this->jsonResponse([
                'code' => '200000',
                'data' => [
                    'items' => [
                        [
                            'orderId' => 'kucoin-spot-order-1',
                            'symbol' => 'BTC-USDT',
                            'price' => '77475',
                            'size' => '0.000194',
                            'funds' => '15.03015',
                            'fee' => '0.015',
                            'feeCurrency' => 'USDT',
                        ],
                    ],
                ],
            ]),
        ], $history);

        $response = $adapter->closeOrderDetails(
            $this->account(),
            'BTCUSDT',
            'psl_9_close',
            'kucoin-spot-order-1'
        );

        $orderLookupQuery = $this->requestQueryForPath($history, '/api/v1/hf/orders/kucoin-spot-order-1');
        $fillsQuery = $this->requestQueryForPath($history, '/api/v1/hf/fills');

        $this->assertTrue($response['ok']);
        $this->assertSame('success', $response['status']);
        $this->assertSame('BTC-USDT', $orderLookupQuery['symbol']);
        $this->assertSame('BTC-USDT', $fillsQuery['symbol']);
        $this->assertSame('kucoin-spot-order-1', $fillsQuery['orderId']);
        $this->assertEqualsWithDelta(77475.0, $response['data']['price_exit'], 0.00000001);
        $this->assertEqualsWithDelta(0.000194, $response['data']['executed_qty'], 0.00000001);
    }

    protected function jsonResponse(array $payload, int $status = 200): Response
    {
        return new Response($status, ['Content-Type' => 'application/json'], json_encode($payload));
    }

    protected function requestQueryForPath(array $history, string $path): array
    {
        $paths = [];

        foreach ($history as $transaction) {
            $requestPath = (string) $transaction['request']->getUri();
            $paths[] = $requestPath;

            if (!str_contains($requestPath, $path)) {
                continue;
            }

            parse_str($transaction['request']->getUri()->getQuery(), $query);

            return $query;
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
                return array_merge(self::KUCOIN_SPOT_DEFAULTS, $this->overrides);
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

    protected function makeAdapter(array $responses, array &$history): KucoinSpotAdapter
    {
        $mock = new MockHandler($responses);
        $stack = HandlerStack::create($mock);
        $stack->push(Middleware::history($history));

        return new KucoinSpotAdapter($this->makeSettings(), new Client([
            'handler' => $stack,
            'http_errors' => false,
        ]));
    }
}
