<?php

namespace Tests\Feature\TradingBots;

use App\Http\Middleware\EnsureEmailIsVerified;
use App\Http\Middleware\OAuthDataComplete;
use App\Http\Middleware\TowFactorVerify;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use App\Services\Exchanges\Contracts\ExchangeAdapter;
use App\Services\Exchanges\ExchangeManager;
use App\Services\Exchanges\ExchangeSettingsService;
use App\Services\TradingBots\BotSettingsService;
use App\Services\TradingBots\ExchangeAccountService;
use App\Services\TradingBots\ExchangeAccountIdentityService;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

class ExchangeAccountTestRateLimitTest extends TestCase
{
    use UsesMinimalTradingBotSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bootMinimalTradingBotSchema();
    }

    public function test_exchange_account_test_endpoint_is_rate_limited(): void
    {
        $exchange = $this->createExchange();
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);

        // Avoid real outbound traffic during throttling assertions.
        $this->mock(ExchangeAccountService::class, function ($mock) {
            $mock->shouldReceive('test')->andReturn([
                'ok' => false,
                'status' => 'failed',
                'message' => 'Connection failed.',
            ]);
        });

        // Keep auth + throttle, but skip unrelated account-setup middlewares.
        $this->withoutMiddleware([
            OAuthDataComplete::class,
            EnsureEmailIsVerified::class,
            TowFactorVerify::class,
        ]);

        for ($i = 0; $i < 6; $i++) {
            $this->actingAs($user)
                ->post(route('user.exchange-accounts.test', $account))
                ->assertRedirect();
        }

        // Some environments render a custom error view for 429 responses; assert on the thrown exception
        // to avoid coupling the test to view layer behavior.
        $this->withoutExceptionHandling();

        try {
            $this->actingAs($user)->post(route('user.exchange-accounts.test', $account));
            $this->fail('Expected the exchange account test endpoint to be throttled.');
        } catch (\Throwable $e) {
            $this->assertInstanceOf(ThrottleRequestsException::class, $e);
        }
    }

    public function test_exchange_account_connection_test_has_a_short_cooldown(): void
    {
        $exchange = $this->createExchange();
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);

        $adapter = \Mockery::mock(ExchangeAdapter::class);
        $adapter->shouldReceive('testConnection')
            ->once()
            ->andReturn([
                'ok' => false,
                'status' => 'failed',
                'message' => 'Connection failed.',
            ]);

        $exchangeManager = \Mockery::mock(ExchangeManager::class);
        $exchangeManager->shouldReceive('forAccount')->andReturn($adapter);

        $service = new ExchangeAccountService(
            $exchangeManager,
            app(BotSettingsService::class),
            app(ExchangeSettingsService::class),
            app(ExchangeAccountIdentityService::class)
        );

        // First call: should proceed to adapter (will fail in this environment, but should not be cooldown-blocked).
        $first = $service->test($account);
        $this->assertIsArray($first);

        // Second call immediately: should be blocked by cooldown guard before adapter call.
        $second = $service->test($account);
        $this->assertFalse($second['ok'] ?? true);
        $this->assertSame('failed', $second['status'] ?? null);
        $this->assertStringContainsString('Please wait', (string) ($second['message'] ?? ''));
    }
}
