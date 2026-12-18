<?php

namespace Tests\Feature\TradingBots;

use App\Services\TradingBots\BotManualCoinRestrictedDemoPost;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Response;
use LogicException;
use Tests\TestCase;

final class ManualMultiCoinRestrictedDemoPostTest extends TestCase
{
    private function signed(string $driver = 'bybit_futures'): array
    {
        $hosts = [
            'binance_futures' => ['testnet.binancefuture.com', '/fapi/v1/order', ['X-MBX-APIKEY' => 'test-key', 'Content-Type' => 'application/x-www-form-urlencoded']],
            'bybit_futures' => ['api-testnet.bybit.com', '/v5/order/create', ['X-BAPI-API-KEY' => 'test-key', 'X-BAPI-SIGN' => 'test-sign', 'Content-Type' => 'application/json']],
            'bitget_futures' => ['api.bitget.com', '/api/v2/mix/order/place-order', ['ACCESS-KEY' => 'test-key', 'ACCESS-SIGN' => 'test-sign', 'ACCESS-PASSPHRASE' => 'test-pass', 'paptrading' => '1']],
            'okx_futures' => ['openapi.okx.com', '/api/v5/trade/order', ['OK-ACCESS-KEY' => 'test-key', 'OK-ACCESS-SIGN' => 'test-sign', 'OK-ACCESS-PASSPHRASE' => 'test-pass', 'x-simulated-trading' => '1']],
            'kucoin_futures' => ['api-sandbox-futures.kucoin.com', '/api/v1/orders', ['KC-API-KEY' => 'test-key', 'KC-API-SIGN' => 'test-sign', 'KC-API-PASSPHRASE' => 'test-pass', 'KC-API-KEY-VERSION' => '2']],
        ];
        [$host, $path, $headers] = $hosts[$driver];
        return [
            'method' => 'POST', 'url' => 'https://' . $host . $path,
            'headers' => $headers, 'body' => '{"symbol":"BTCUSDT"}',
            'verify_tls' => true, 'allow_redirects' => false,
            'automatic_retry' => false, 'submission_enabled' => false,
        ];
    }

    public function test_no_real_submission_entry_point(): void
    {
        $this->expectException(LogicException::class);
        app(BotManualCoinRestrictedDemoPost::class)->submit($this->signed());
    }

    public function test_all_five_venue_signed_posts_consume_one_mock_response_only(): void
    {
        $json = [
            'binance_futures' => ['orderId' => 1, 'clientOrderId' => 'mc-A'],
            'bybit_futures' => ['retCode' => 0, 'result' => ['orderId' => '2', 'orderLinkId' => 'mc-A']],
            'bitget_futures' => ['code' => '00000', 'data' => ['orderId' => '3', 'clientOid' => 'mc-A']],
            'okx_futures' => ['code' => '0', 'data' => [['ordId' => '4', 'clOrdId' => 'mc-A', 'sCode' => '0']]],
            'kucoin_futures' => ['code' => '200000', 'data' => ['orderId' => '5', 'clientOid' => 'mc-A']],
        ];
        foreach ($json as $driver => $body) {
            $mock = new MockHandler([new Response(200, [], json_encode($body, JSON_THROW_ON_ERROR)), new Response(201)]);
            $r = app(BotManualCoinRestrictedDemoPost::class)->simulateSignedPost($driver, 'mc-A', $this->signed($driver), $mock);
            self::assertSame(1, $mock->count(), $driver);
            self::assertTrue($r['acknowledged'], $driver);
            self::assertFalse($r['retry_allowed']);
            self::assertFalse($r['position_accounted']);
            self::assertFalse($r['submission_enabled']);
            self::assertArrayNotHasKey('body', $r);
            self::assertArrayNotHasKey('headers', $r);
        }
    }

    public function test_timeout_does_not_attempt_second_post(): void
    {
        $mock = new MockHandler([new \RuntimeException('private_secret_never_display'), new Response(200)]);
        $r = app(BotManualCoinRestrictedDemoPost::class)->simulateSignedPost('bybit_futures', 'mc-A', $this->signed(), $mock);
        self::assertSame(1, $mock->count());
        self::assertSame('delivery_uncertain', $r['outcome']);
        self::assertArrayNotHasKey('error', $r);
        self::assertFalse($r['retry_allowed']);
    }

    public function test_unsafe_endpoint_rejected_before_http(): void
    {
        $signed = $this->signed();
        $signed['url'] = 'https://api.bybit.com/v5/order/create';
        $mock = new MockHandler([new Response(200)]);
        $this->expectException(LogicException::class);
        try {
            app(BotManualCoinRestrictedDemoPost::class)->simulateSignedPost('bybit_futures', 'mc-A', $signed, $mock);
        } finally {
            self::assertSame(1, $mock->count());
        }
    }

    public function test_demo_header_missing_rejected_before_http(): void
    {
        $signed = $this->signed('okx_futures');
        unset($signed['headers']['x-simulated-trading']);
        $mock = new MockHandler([new Response(200)]);
        $this->expectException(LogicException::class);
        try {
            app(BotManualCoinRestrictedDemoPost::class)->simulateSignedPost('okx_futures', 'mc-A', $signed, $mock);
        } finally {
            self::assertSame(1, $mock->count());
        }
    }

    public function test_http_redirect_does_not_follow(): void
    {
        $mock = new MockHandler([new Response(302, ['Location' => 'https://evil.invalid/']), new Response(200)]);
        $r = app(BotManualCoinRestrictedDemoPost::class)->simulateSignedPost('bybit_futures', 'mc-A', $this->signed(), $mock);
        self::assertSame(1, $mock->count());
        self::assertFalse($r['acknowledged']);
        self::assertSame(302, $r['http_status']);
    }
}
