<?php

namespace Tests\Feature\TradingBots;

use App\Models\ExchangeApiKey;
use App\Services\Exchanges\Bybit\Adapters\BybitFuturesAdapter;
use App\Services\Exchanges\Contracts\VerifiesTestnetEndpoint;
use App\Services\Exchanges\ExchangeSettingsService;
use App\Services\Exchanges\Kucoin\Adapters\KucoinFuturesAdapter;
use App\Services\Exchanges\Okx\Adapters\OkxFuturesAdapter;
use App\Services\Exchanges\Support\ManualCoinDemoEndpointPolicy;
use Illuminate\Support\Facades\Cache;
use Mockery;
use Tests\TestCase;

/** Guards only: no database, HTTP request, order submission or API credentials required. */
class ManualMultiCoinDemoEndpointGuardsTest extends TestCase
{
    private function demoAccount(): ExchangeApiKey
    {
        $account = new ExchangeApiKey();
        $account->is_live = false;
        return $account;
    }

    private function adapter(string $venue, string $url): object
    {
        $settings = Mockery::mock(ExchangeSettingsService::class);
        $exchangeName = match ($venue) {
            'bybit' => 'Bybit Futures',
            'okx' => 'OKX Futures',
            'kucoin' => 'KuCoin Futures',
        };
        $settings->shouldReceive('baseUrlForExchangeName')
            ->with($exchangeName, 'testnet')->andReturn($url);

        return match ($venue) {
            'bybit' => new BybitFuturesAdapter($settings),
            'okx' => new OkxFuturesAdapter($settings),
            'kucoin' => new KucoinFuturesAdapter($settings),
        };
    }

    public function test_all_three_adapters_implement_explicit_demo_endpoint_contract(): void
    {
        foreach (['bybit', 'okx', 'kucoin'] as $venue) {
            $url = match ($venue) {
                'bybit' => 'https://api-testnet.bybit.com',
                'okx' => 'https://www.okx.com',
                'kucoin' => 'https://api-sandbox-futures.kucoin.com',
            };
            $adapter = $this->adapter($venue, $url);
            $this->assertInstanceOf(VerifiesTestnetEndpoint::class, $adapter);
            $adapter->assertTestnetEndpoint($this->demoAccount());
            $this->addToAssertionCount(1);
        }
    }

    public function test_bybit_demo_and_testnet_are_allowed_without_a_production_fallback(): void
    {
        $this->adapter('bybit', 'https://api-demo.bybit.com')
            ->assertTestnetEndpoint($this->demoAccount());
        $this->adapter('bybit', 'https://api-testnet.bybit.com')
            ->assertTestnetEndpoint($this->demoAccount());
        $this->addToAssertionCount(2);
    }

    public function test_bybit_rejects_live_override_even_for_demo_account(): void
    {
        $this->expectException(\DomainException::class);
        $this->adapter('bybit', 'https://api.bybit.com')
            ->assertTestnetEndpoint($this->demoAccount());
    }

    public function test_bybit_rejects_cached_production_endpoint(): void
    {
        $account = $this->demoAccount();
        $cacheKey = 'bybit-api-endpoint:' . hash('sha256', 'Bybit Futures|' . (string) $account->key);
        Cache::put($cacheKey, 'https://api.bybit.com', now()->addMinute());
        try {
            $this->expectException(\DomainException::class);
            $this->adapter('bybit', 'https://api-testnet.bybit.com')->assertTestnetEndpoint($account);
        } finally {
            Cache::forget($cacheKey);
        }
    }

    public function test_okx_shared_hosts_are_only_allowed_in_explicit_demo_mode(): void
    {
        foreach (['www.okx.com', 'openapi.okx.com', 'us.okx.com', 'eea.okx.com'] as $host) {
            $this->adapter('okx', 'https://' . $host)
                ->assertTestnetEndpoint($this->demoAccount());
            $this->addToAssertionCount(1);
        }
    }

    public function test_okx_demo_signed_get_header_is_always_one_and_live_is_not(): void
    {
        $adapter = new class (Mockery::mock(ExchangeSettingsService::class)) extends OkxFuturesAdapter {
            public function headersForTest(ExchangeApiKey $account): array
            {
                return $this->okxSignedHeaders($account, 'GET', '/api/v5/account/balance');
            }
        };
        $account = $this->demoAccount();
        $this->assertSame('1', $adapter->headersForTest($account)['x-simulated-trading']);
        $account->is_live = true;
        $this->assertArrayNotHasKey('x-simulated-trading', $adapter->headersForTest($account));
    }

    public function test_okx_rejects_unapproved_shared_rest_host(): void
    {
        $this->expectException(\DomainException::class);
        $this->adapter('okx', 'https://evil.example')->assertTestnetEndpoint($this->demoAccount());
    }

    public function test_kucoin_sandbox_only_never_production(): void
    {
        $this->adapter('kucoin', 'https://api-sandbox-futures.kucoin.com')
            ->assertTestnetEndpoint($this->demoAccount());
        $this->addToAssertionCount(1);

        $this->expectException(\DomainException::class);
        $this->adapter('kucoin', 'https://api-futures.kucoin.com')
            ->assertTestnetEndpoint($this->demoAccount());
    }

    public function test_all_three_refuse_live_and_unknown_account_modes(): void
    {
        foreach (['bybit' => 'https://api-testnet.bybit.com',
            'okx' => 'https://www.okx.com',
            'kucoin' => 'https://api-sandbox-futures.kucoin.com'] as $venue => $url) {
            foreach ([true, null] as $mode) {
                $account = new ExchangeApiKey();
                $account->is_live = $mode;
                try {
                    $this->adapter($venue, $url)->assertTestnetEndpoint($account);
                    $this->fail($venue . ' accepted a non-DEMO account');
                } catch (\DomainException $e) {
                    $this->addToAssertionCount(1);
                }
            }
        }
    }

    public function test_url_policy_blocks_port_auth_path_query_fragment_and_lookalikes(): void
    {
        foreach ([
            'http://api-demo.bybit.com',
            'https://api-demo.bybit.com:443',
            'https://user:pass@api-demo.bybit.com',
            'https://api-demo.bybit.com/private',
            'https://api-demo.bybit.com?override=1',
            'https://api-demo.bybit.com#other',
            'https://api-demo.bybit.com.attacker.invalid',
            'https://api.bybit.com',
        ] as $url) {
            try {
                ManualCoinDemoEndpointPolicy::requireExactHttpsHost($url, ['api-demo.bybit.com'], 'Bybit Futures');
                $this->fail('Accepted unsafe URL: ' . $url);
            } catch (\DomainException $e) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_testnet_guard_does_not_authorize_submissions(): void
    {
        $this->assertFalse(\App\Services\TradingBots\BotManualCoinDemoMarketAccountInspectionService::SUBMISSION_ENABLED);
        $this->assertFalse(\App\Services\TradingBots\BotManualCoinDemoAttemptService::SUBMISSION_ENABLED);
    }
}
