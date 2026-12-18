<?php

namespace Tests\Isolation;

use App\Services\Exchanges\Binance\Adapters\BinanceFuturesAdapter;
use App\Services\Exchanges\Bitget\Adapters\BitgetFuturesAdapter;
use App\Services\Exchanges\Bybit\Adapters\BybitFuturesAdapter;
use App\Services\Exchanges\ExchangeSettingsService;
use App\Services\Exchanges\Kucoin\Adapters\KucoinFuturesAdapter;
use App\Services\Exchanges\Okx\Adapters\OkxFuturesAdapter;
use App\Services\Telegram\TelegramBotApiClient;
use App\Services\Telegram\TelegramConfigurationService;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use OutOfBoundsException;
use RuntimeException;
use Stripe\ApiRequestor;
use Stripe\HttpClient\ClientInterface;
use Stripe\StripeClient;
use Tests\TestCase;

final class ExternalBoundaryProbeTest extends TestCase
{
    public function test_laravel_and_telegram_use_explicit_fixtures(): void
    {
        $token = 'synthetic-token';
        $telegram = new TelegramBotApiClient($this->createStub(TelegramConfigurationService::class));
        Http::fake(['https://api.telegram.org/botsynthetic-token/setWebhook' => Http::response(['ok' => true])]);
        $result = $telegram->setWebhook($token, 'https://hook.synthetic.invalid', 'synthetic-secret');
        $this->assertSame(TelegramBotApiClient::STATUS_SENT, $result['status']);
        Http::assertSent(fn (Request $request) => $request->method() === 'POST' && $request['url'] === 'https://hook.synthetic.invalid');
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('without a matching fake');
        Http::get('https://unexpected.synthetic.invalid/');
    }

    public function test_each_exchange_futures_adapter_uses_its_own_injected_transport(): void
    {
        $fixtures = [
            [BinanceFuturesAdapter::class, ['/fapi/v2/ticker/price' => ['price' => '101.25']]],
            [BybitFuturesAdapter::class, ['/v5/market/tickers' => ['retCode' => 0, 'result' => ['list' => [['lastPrice' => '101.25']]]]]],
            [BitgetFuturesAdapter::class, ['/api/v2/mix/market/symbol-price' => ['code' => '00000', 'data' => [['price' => '101.25']]]]],
            [OkxFuturesAdapter::class, ['/api/v5/market/ticker' => ['code' => '0', 'data' => [['last' => '101.25']]]]],
            [KucoinFuturesAdapter::class, [
                '/api/v1/contracts/active' => ['code' => '200000', 'data' => [['symbol' => 'XBTUSDTM', 'baseCurrency' => 'XBT', 'quoteCurrency' => 'USDT', 'settleCurrency' => 'USDT', 'status' => 'Open', 'type' => 'FFWCSX']]],
                '/api/v1/ticker' => ['code' => '200000', 'data' => ['price' => '101.25']],
            ]],
        ];
        $settings = $this->createStub(ExchangeSettingsService::class);
        $settings->method('baseUrlForExchangeName')->willReturn('https://exchange.synthetic.invalid');
        $settings->method('demoBaseUrlForExchangeName')->willReturn('https://exchange.synthetic.invalid');
        foreach ($fixtures as [$class, $responses]) {
            $history = [];
            $handler = new MockHandler(array_map(static fn (array $payload) => new Response(200, ['Content-Type' => 'application/json'], json_encode($payload)), array_values($responses)));
            $stack = HandlerStack::create($handler);
            $stack->push(Middleware::history($history));
            $adapter = new $class($settings, new Client(['handler' => $stack]));
            $this->assertSame('101.25', $adapter->latestPrice('BTCUSDT'), $class);
            $this->assertSame(array_keys($responses), array_map(static fn (array $entry) => $entry['request']->getUri()->getPath(), $history));
            $this->assertSame(0, $handler->count());
        }
        $this->expectException(OutOfBoundsException::class);
        (new Client(['handler' => new MockHandler()]))->get('https://unexpected.synthetic.invalid/');
    }

    public function test_stripe_transport_requires_a_fixture_and_preserves_sdk_decoding(): void
    {
        $stripe = new StripeClient('synthetic_key');
        try {
            $stripe->customers->retrieve('cus_synthetic', []);
            $this->fail('An unconfigured Stripe operation reached its transport.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('No Stripe HTTP fixture registered', $exception->getMessage());
        }
        $transport = $this->createMock(ClientInterface::class);
        $transport->expects($this->once())->method('request')->with('get', 'https://api.stripe.com/v1/customers/cus_synthetic')
            ->willReturn(['{"id":"cus_synthetic","object":"customer","email":"test@example.invalid"}', 200, []]);
        ApiRequestor::setHttpClient($transport);
        try {
            $customer = $stripe->customers->retrieve('cus_synthetic', []);
            $this->assertSame('cus_synthetic', $customer->id);
            $this->assertSame('test@example.invalid', $customer->email);
        } finally { ApiRequestor::setHttpClient(new ExternalTransports()); }
    }
}
