<?php

namespace Tests\Feature\TradingBots;

use App\Models\BotExecutionTarget;
use App\Models\BotManualCoinTradeIntent;
use App\Models\BotPosition;
use App\Models\ExchangeApiKey;
use App\Services\Exchanges\Contracts\ExchangeAdapter;
use App\Services\Exchanges\Contracts\VerifiesTestnetEndpoint;
use App\Services\Exchanges\ExchangeManager;
use App\Services\TradingBots\BotManualCoinDemoExchangeProbeService;
use App\Services\TradingBots\BotManualCoinTargetService;
use App\Services\TradingBots\BotManualCoinTradeIntentService;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Mockery;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

class ManualMultiCoinDemoExchangeProbeTest extends TestCase
{
    use UsesMinimalTradingBotSchema;

    protected function setUp(): void
    {
        parent::setUp();
        Schema::dropIfExists('bot_manual_coin_settlement_reviews');
        Schema::dropIfExists('bot_manual_coin_order_observations');
        Schema::dropIfExists('bot_manual_coin_dispatch_fences');
        Schema::dropIfExists('bot_manual_coin_demo_order_plans');
        Schema::dropIfExists('bot_manual_coin_execution_attempts');
        Schema::dropIfExists('bot_manual_coin_reversal_legs');
        Schema::dropIfExists('bot_manual_coin_trade_intents');
        Schema::dropIfExists('bot_manual_coin_targets');
        $this->bootMinimalTradingBotSchema();
        (require database_path('migrations/2026_10_26_170000_create_bot_manual_coin_targets_table.php'))->up();
        (require database_path('migrations/2026_10_27_180000_add_manual_coin_identity_to_bot_positions.php'))->up();
        (require database_path('migrations/2026_10_28_140000_create_bot_manual_coin_trade_intents_table.php'))->up();
    }

    private function fixture(): array
    {
        $owner = $this->createSubscribedUser();
        $exchange = $this->createExchange(['name' => 'Binance Futures']);
        $this->createSymbol($exchange, 'BTCUSDT');
        $account = $this->createExchangeApiKey($owner, $exchange, ['allowed_symbols' => 'BTCUSDT']);
        $bot = $this->createBot($owner, $account)->fresh();
        BotExecutionTarget::query()->create([
            'bot_id' => $bot->id, 'exchange_api_key_id' => $account->id,
            'investment_type' => 'Fixed', 'order_size' => 100, 'leverage' => 5, 'enabled' => true,
        ]);
        $allocation = app(BotManualCoinTargetService::class)->create($bot, [
            'exchange_api_key_id' => $account->id, 'symbol' => 'BTCUSDT',
            'margin_amount' => 25, 'leverage' => 5,
        ]);
        $intent = app(BotManualCoinTradeIntentService::class)
            ->stage($bot, $allocation, 'open_long', (string) Str::uuid());
        return [$bot, $allocation, $account, $intent];
    }

    /** @return ExchangeAdapter&VerifiesTestnetEndpoint */
    private function adapter(array $position = [], array $order = []): object
    {
        $adapter = Mockery::mock(ExchangeAdapter::class . ', ' . VerifiesTestnetEndpoint::class);
        $adapter->shouldReceive('assertTestnetEndpoint')->once()->andReturnNull();
        $adapter->shouldReceive('symbolInfo')->once()->with('BTCUSDT', 'testnet')->andReturn(['symbol' => 'BTCUSDT']);
        $adapter->shouldReceive('latestPrice')->once()->with('BTCUSDT', 'testnet')->andReturn('100');
        $adapter->shouldReceive('position')->once()->andReturn($position ?: [
            'ok' => true, 'data' => ['normalized_position' => ['quantity' => 0]],
        ]);
        $adapter->shouldReceive('queryOrder')->once()->andReturn($order ?: ['ok' => false, 'message' => 'not found']);
        $adapter->shouldNotReceive('placeMarketOrder');
        $adapter->shouldNotReceive('changeLeverage');
        $adapter->shouldNotReceive('addPositionMargin');
        $adapter->shouldNotReceive('cancelOpenOrders');
        $adapter->shouldNotReceive('placeStopLossOrder');
        $adapter->shouldNotReceive('placeTakeProfitOrder');
        return $adapter;
    }

    private function bindAdapter(object $adapter): void
    {
        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldReceive('forAccount')->once()->andReturn($adapter);
        $this->app->instance(ExchangeManager::class, $manager);
    }

    public function test_default_operator_mode_never_calls_any_exchange_adapter(): void
    {
        [, , , $intent] = $this->fixture();
        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldNotReceive('forAccount');
        $this->app->instance(ExchangeManager::class, $manager);
        $report = app(BotManualCoinDemoExchangeProbeService::class)->inspect($intent);
        $this->assertFalse($report['demo_network_queried']);
        $this->assertFalse($report['submission_enabled']);
        $this->assertSame(0, $report['orders_submitted']);
        $this->assertSame('prepared', $intent->fresh()->status);
        $this->assertSame(0, BotPosition::query()->count());
    }

    public function test_live_account_is_rejected_before_creating_an_adapter(): void
    {
        [, , $account, $intent] = $this->fixture();
        $account->update(['is_live' => true]);
        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldNotReceive('forAccount');
        $this->app->instance(ExchangeManager::class, $manager);
        $report = app(BotManualCoinDemoExchangeProbeService::class)->inspect($intent, true);
        $this->assertSame('LIVE', $report['account_mode']);
        $this->assertFalse($report['demo_network_queried']);
        $this->assertStringContainsString('LIVE accounts', implode(' ', $report['blockers']));
    }

    public function test_binance_demo_gets_are_read_only_and_unknown_order_remains_blocked(): void
    {
        [, , , $intent] = $this->fixture();
        $this->bindAdapter($this->adapter());
        $report = app(BotManualCoinDemoExchangeProbeService::class)->inspect($intent, true);
        $this->assertTrue($report['demo_network_queried']);
        $this->assertTrue($report['market_symbol_verified']);
        $this->assertTrue($report['reference_price_available']);
        $this->assertSame('FLAT_REPORTED', $report['position_state']);
        $this->assertSame('UNKNOWN', $report['order_lookup_state']);
        $this->assertFalse($report['exchange_proof_sufficient_for_execution']);
        $this->assertSame('prepared', $intent->fresh()->status);
        $this->assertSame(0, BotPosition::query()->count());
    }

    public function test_open_exchange_exposure_and_existing_order_remain_unsafe(): void
    {
        [, , , $intent] = $this->fixture();
        $this->bindAdapter($this->adapter(
            ['ok' => true, 'data' => ['normalized_position' => ['quantity' => 2.5]]],
            ['ok' => true, 'data' => ['normalized_order' => ['status' => 'FILLED']]]
        ));
        $report = app(BotManualCoinDemoExchangeProbeService::class)->inspect($intent, true);
        $this->assertSame('EXPOSURE_REPORTED', $report['position_state']);
        $this->assertSame('ORDER_RESPONSE_PRESENT', $report['order_lookup_state']);
        $this->assertNotEmpty($report['blockers']);
        $this->assertFalse($report['submission_enabled']);
    }

    public function test_allocation_configuration_drift_prevents_demo_network(): void
    {
        [, $allocation, , $intent] = $this->fixture();
        $allocation->update(['enabled' => false]);
        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldNotReceive('forAccount');
        $this->app->instance(ExchangeManager::class, $manager);
        $report = app(BotManualCoinDemoExchangeProbeService::class)->inspect($intent, true);
        $this->assertFalse($report['demo_network_queried']);
        $this->assertFalse($report['exchange_proof_sufficient_for_execution']);
    }

    public function test_testnet_endpoint_failure_prevents_all_exchange_gets(): void
    {
        [, , , $intent] = $this->fixture();
        $adapter = Mockery::mock(ExchangeAdapter::class . ', ' . VerifiesTestnetEndpoint::class);
        $adapter->shouldReceive('assertTestnetEndpoint')->once()
            ->andThrow(new \DomainException('sensitive diagnostic detail'));
        $adapter->shouldNotReceive('symbolInfo');
        $adapter->shouldNotReceive('latestPrice');
        $adapter->shouldNotReceive('position');
        $adapter->shouldNotReceive('queryOrder');
        $adapter->shouldNotReceive('placeMarketOrder');
        $this->bindAdapter($adapter);
        $report = app(BotManualCoinDemoExchangeProbeService::class)->inspect($intent, true);
        $this->assertFalse($report['demo_network_queried']);
        $this->assertStringNotContainsString('sensitive diagnostic', json_encode($report));
        $this->assertFalse($report['submission_enabled']);
    }

    public function test_foreign_account_owner_change_blocks_before_adapter_resolution(): void
    {
        [, , $account, $intent] = $this->fixture();
        $otherUser = $this->createSubscribedUser();
        $account->update(['user_id' => $otherUser->id]);
        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldNotReceive('forAccount');
        $this->app->instance(ExchangeManager::class, $manager);
        $report = app(BotManualCoinDemoExchangeProbeService::class)->inspect($intent, true);
        $this->assertFalse($report['demo_network_queried']);
        $this->assertStringContainsString('owner', implode(' ', $report['blockers']));
    }

    public function test_command_without_flag_does_not_query_adapter(): void
    {
        [, , , $intent] = $this->fixture();
        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldNotReceive('forAccount');
        $this->app->instance(ExchangeManager::class, $manager);
        $this->artisan('bots:probe-manual-coin-demo', ['intent_id' => $intent->id])
            ->assertExitCode(1);
        $this->assertSame('prepared', BotManualCoinTradeIntent::findOrFail($intent->id)->status);
    }
}
