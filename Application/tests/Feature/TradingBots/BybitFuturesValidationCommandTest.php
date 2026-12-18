<?php

namespace Tests\Feature\TradingBots;

use App\Models\Exchange;
use App\Services\Exchanges\Contracts\ExchangeAdapter;
use App\Services\Exchanges\ExchangeManager;
use Mockery;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

class BybitFuturesValidationCommandTest extends TestCase
{
    use UsesMinimalTradingBotSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bootMinimalTradingBotSchema();
    }

    protected function tearDown(): void
    {
        Mockery::close();

        parent::tearDown();
    }

    public function test_command_runs_read_only_bybit_testnet_validation_checks(): void
    {
        $exchange = $this->createExchange([
            'name' => 'Bybit Futures',
            'driver' => Exchange::DRIVER_BYBIT_FUTURES,
            'vendor' => Exchange::VENDOR_BYBIT,
            'market_type' => Exchange::MARKET_TYPE_FUTURES,
            'is_visible' => false,
        ]);
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange, [
            'name' => 'Primary Bybit Testnet',
            'is_live' => false,
        ]);

        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->shouldReceive('testConnection')->once()->withArgs(fn ($passedAccount) => $passedAccount->is($account))->andReturn([
            'ok' => true,
            'message' => null,
            'data' => ['result' => ['list' => [['accountType' => 'UNIFIED']]]],
        ]);
        $adapter->shouldReceive('symbols')->once()->with('testnet')->andReturn(['BTCUSDT', 'ETHUSDT']);
        $adapter->shouldReceive('symbolInfo')->once()->with('BTCUSDT', 'testnet')->andReturn([
            'symbol' => 'BTCUSDT',
            'filters' => [
                ['filterType' => 'MARKET_LOT_SIZE', 'minQty' => '0.001', 'stepSize' => '0.001'],
                ['filterType' => 'NOTIONAL', 'minNotional' => '5'],
            ],
        ]);
        $adapter->shouldReceive('latestPrice')->once()->with('BTCUSDT', 'testnet')->andReturn('50000');
        $adapter->shouldReceive('position')->once()->withArgs(fn ($passedAccount, string $symbol) => $passedAccount->is($account) && $symbol === 'BTCUSDT')->andReturn([
            'ok' => true,
            'data' => ['positionAmt' => '0'],
        ]);
        $adapter->shouldNotReceive('placeMarketOrder');
        $adapter->shouldNotReceive('changeLeverage');

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldReceive('forAccount')->atLeast()->once()->withArgs(fn ($passedAccount) => $passedAccount->is($account))->andReturn($adapter);

        $this->app->instance(ExchangeManager::class, $manager);

        $this->artisan('exchanges:validate-bybit-futures', [
            'account' => $account->id,
            '--symbol' => 'BTCUSDT',
        ])->assertExitCode(0);
    }

    public function test_command_refuses_live_accounts_by_default(): void
    {
        $exchange = $this->createExchange([
            'name' => 'Bybit Futures',
            'driver' => Exchange::DRIVER_BYBIT_FUTURES,
            'vendor' => Exchange::VENDOR_BYBIT,
            'market_type' => Exchange::MARKET_TYPE_FUTURES,
        ]);
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange, [
            'name' => 'Primary Bybit Live',
            'is_live' => true,
        ]);

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldNotReceive('forAccount');

        $this->app->instance(ExchangeManager::class, $manager);

        $this->artisan('exchanges:validate-bybit-futures', [
            'account' => $account->id,
            '--symbol' => 'BTCUSDT',
        ])->assertExitCode(1);
    }
}
