<?php

namespace Tests\Feature\TradingBots;

use App\Services\TradingBots\BotManualCoinOneShotDemoTransport;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Response;
use LogicException;
use Tests\TestCase;

final class ManualMultiCoinOneShotMockTransportTest extends TestCase
{
    private function request(): array
    {
        return [
            'method' => 'POST', 'url' => 'https://api-testnet.bybit.com/v5/order/create',
            'headers' => ['Content-Type' => 'application/json'],
            'body' => '{"symbol":"BTCUSDT"}', 'verify_tls' => true,
            'allow_redirects' => false, 'automatic_retry' => false,
            'submission_enabled' => false,
        ];
    }

    public function test_production_submit_gate_is_always_disabled(): void
    {
        $this->expectException(LogicException::class);
        (new BotManualCoinOneShotDemoTransport())->submit($this->request());
    }

    public function test_mock_success_is_unreconciled_not_a_fill(): void
    {
        $mock = new MockHandler([new Response(200, [], '{"retCode":0}')]);
        $r = (new BotManualCoinOneShotDemoTransport())->simulateWithMockHandler($this->request(), $mock);
        self::assertTrue($r['attempted']);
        self::assertSame(200, $r['http_status']);
        self::assertSame('submission_result_unreconciled', $r['outcome']);
        self::assertFalse($r['retry_allowed']);
        self::assertSame(0, $mock->count());
    }

    public function test_mock_server_failure_does_not_attempt_second_post(): void
    {
        $mock = new MockHandler([new Response(503), new Response(200)]);
        $r = (new BotManualCoinOneShotDemoTransport())->simulateWithMockHandler($this->request(), $mock);
        self::assertSame(503, $r['http_status']);
        self::assertFalse($r['retry_allowed']);
        self::assertSame(1, $mock->count());
    }

    public function test_mock_transport_failure_never_retries(): void
    {
        $mock = new MockHandler([new \RuntimeException('sensitive credential http error'), new Response(200)]);
        $r = (new BotManualCoinOneShotDemoTransport())->simulateWithMockHandler($this->request(), $mock);
        self::assertSame('delivery_uncertain', $r['outcome']);
        self::assertArrayNotHasKey('message', $r);
        self::assertFalse($r['retry_allowed']);
        self::assertSame(1, $mock->count());
    }

    public function test_unsafe_redirect_or_retry_flags_rejected_before_http(): void
    {
        $r = $this->request();
        $r['automatic_retry'] = true;
        $this->expectException(LogicException::class);
        (new BotManualCoinOneShotDemoTransport())->simulateWithMockHandler($r, new MockHandler([new Response(200)]));
    }
}
