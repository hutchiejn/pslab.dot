<?php

namespace Tests\Feature\TradingBots;

use App\Models\BotExecutionTarget;
use App\Models\BotManualCoinTradeIntent;
use App\Models\BotPosition;
use App\Services\Exchanges\Contracts\ExchangeAdapter;
use App\Services\Exchanges\Contracts\VerifiesTestnetEndpoint;
use App\Services\Exchanges\ExchangeManager;
use App\Services\TradingBots\BotManualCoinDemoMarketAccountInspectionService;
use App\Services\TradingBots\BotManualCoinTargetService;
use App\Services\TradingBots\BotManualCoinTradeIntentService;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Mockery;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

class ManualMultiCoinDemoMarketAccountInspectionTest extends TestCase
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

    private function fixture(string $venue = 'binance'): array
    {
        $user = $this->createSubscribedUser();
        $exchange = $this->createExchange([
            'name' => ucfirst($venue) . ' Futures',
            'driver' => $venue . '_futures',
            'vendor' => $venue,
            'market_type' => 'futures',
        ]);
        $this->createSymbol($exchange, 'BTCUSDT');
        $account = $this->createExchangeApiKey($user, $exchange, ['allowed_symbols' => 'BTCUSDT']);
        $bot = $this->createBot($user, $account)->fresh();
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
        return [$account, $allocation, $intent];
    }

    private function market(string $venue): array
    {
        $basic = [
            'symbol' => 'BTCUSDT', 'quoteAsset' => 'USDT',
            'filters' => [
                ['filterType' => 'MARKET_LOT_SIZE', 'minQty' => '0.001', 'maxQty' => '1000', 'stepSize' => '0.001'],
                ['filterType' => 'MIN_NOTIONAL', 'notional' => '5'],
            ],
        ];
        return match ($venue) {
            'binance' => array_merge($basic, ['baseAsset' => 'BTC', 'marginAsset' => 'USDT', 'status' => 'TRADING', 'contractType' => 'PERPETUAL']),
            'bybit' => array_merge($basic, ['baseCoin' => 'BTC', 'settleCoin' => 'USDT', 'status' => 'Trading', 'contractType' => 'LinearPerpetual']),
            'bitget' => array_merge($basic, ['baseAsset' => 'BTC', 'bitget_raw_quote_coin' => 'USDT', 'bitget_symbol_status' => 'normal', 'bitget_symbol_type' => 'perpetual', 'bitget_product_type' => 'USDT-FUTURES', 'bitget_support_margin_coins' => ['USDT']]),
            'okx' => array_merge($basic, ['okx_inst_id' => 'BTC-USDT-SWAP', 'okx_ct_val_ccy' => 'BTC', 'okx_ct_val' => '0.01', 'okx_lot_sz' => '0.1', 'okx_min_sz' => '0.1', 'okx_max_mkt_sz' => '1000', 'okx_raw_quote_ccy' => 'USDT', 'okx_state' => 'live', 'okx_inst_type' => 'SWAP', 'okx_ct_type' => 'linear', 'okx_settle_ccy' => 'USDT']),
            'kucoin' => array_merge($basic, ['kucoin_contract_symbol' => 'XBTUSDTM', 'kucoin_contract_multiplier' => '0.001', 'kucoin_contract_lot_size' => '1', 'kucoin_max_market_contracts' => '1000', 'kucoin_status' => 'Open', 'kucoin_is_inverse' => false, 'kucoin_expire_date' => null, 'kucoin_base_currency' => 'XBT', 'kucoin_settle_currency' => 'USDT', 'filters' => [['filterType' => 'LOT_SIZE', 'minQty' => '0.001', 'maxQty' => '1000', 'stepSize' => '0.001']]]),
        };
    }

    private function noMutations(object $adapter): void
    {
        foreach (['placeMarketOrder', 'changeLeverage', 'addPositionMargin', 'cancelOpenOrders', 'placeStopLossOrder', 'placeTakeProfitOrder', 'position', 'queryOrder'] as $method) {
            $adapter->shouldNotReceive($method);
        }
    }

    private function bindAdapter(object $adapter): void
    {
        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldReceive('forAccount')->once()->andReturn($adapter);
        $this->app->instance(ExchangeManager::class, $manager);
    }

    private function noAdapter(): void
    {
        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldNotReceive('forAccount');
        $this->app->instance(ExchangeManager::class, $manager);
    }

    public function test_default_is_database_only_no_adapter_network_or_writes(): void
    {
        [, , $intent] = $this->fixture();
        $this->noAdapter();
        $report = app(BotManualCoinDemoMarketAccountInspectionService::class)->inspect($intent);
        $this->assertFalse($report['public_market_queried']);
        $this->assertFalse($report['private_account_queried']);
        $this->assertFalse($report['exchange_submission_authorized']);
        $this->assertSame('prepared', $intent->fresh()->status);
        $this->assertSame(0, BotPosition::query()->count());
    }

    public function test_each_of_five_futures_venues_can_read_market_without_private_get_or_submission(): void
    {
        foreach (['binance', 'bybit', 'bitget', 'okx', 'kucoin'] as $venue) {
            [, , $intent] = $this->fixture($venue);
            $adapter = Mockery::mock(ExchangeAdapter::class);
            $adapter->shouldReceive('symbolInfo')->once()->with('BTCUSDT', 'testnet')->andReturn($this->market($venue));
            $adapter->shouldNotReceive('testConnection');
            $this->noMutations($adapter);
            $this->bindAdapter($adapter);
            $report = app(BotManualCoinDemoMarketAccountInspectionService::class)->inspect($intent, true);
            $this->assertSame($venue, $report['venue']);
            $this->assertTrue($report['public_market_queried']);
            $this->assertTrue($report['market_metadata_complete'], $venue . ' ' . json_encode($report['market_validation_failures']));
            $this->assertFalse($report['market_freshness_verified']);
            $this->assertFalse($report['public_market_endpoint_verified']);
            $this->assertFalse($report['exchange_submission_authorized']);
            $this->assertSame(0, $report['orders_submitted']);
        }
    }

    public function test_live_account_cannot_resolve_adapter_even_when_both_flags_requested(): void
    {
        [$account, , $intent] = $this->fixture();
        $account->update(['is_live' => true]);
        $this->noAdapter();
        $result = app(BotManualCoinDemoMarketAccountInspectionService::class)->inspect($intent, true, true);
        $this->assertFalse($result['public_market_queried']);
        $this->assertFalse($result['private_account_queried']);
        $this->assertStringContainsString('LIVE', implode(' ', $result['blockers']));
    }

    public function test_disabled_allocation_refuses_all_network(): void
    {
        [, $allocation, $intent] = $this->fixture();
        $allocation->update(['enabled' => false]);
        $this->noAdapter();
        $result = app(BotManualCoinDemoMarketAccountInspectionService::class)->inspect($intent, true, true);
        $this->assertFalse($result['market_response_received']);
        $this->assertFalse($result['private_account_queried']);
    }

    public function test_changed_account_owner_refuses_all_network(): void
    {
        [$account, , $intent] = $this->fixture();
        $account->update(['user_id' => $this->createSubscribedUser()->id]);
        $this->noAdapter();
        $result = app(BotManualCoinDemoMarketAccountInspectionService::class)->inspect($intent, true, true);
        $this->assertFalse($result['public_market_queried']);
        $this->assertNotEmpty($result['blockers']);
    }

    public function test_incomplete_market_response_is_reported_but_never_certified(): void
    {
        [, , $intent] = $this->fixture('bitget');
        $market = $this->market('bitget');
        unset($market['bitget_symbol_status']);
        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->shouldReceive('symbolInfo')->once()->andReturn($market);
        $adapter->shouldNotReceive('testConnection');
        $this->noMutations($adapter);
        $this->bindAdapter($adapter);
        $result = app(BotManualCoinDemoMarketAccountInspectionService::class)->inspect($intent, true);
        $this->assertTrue($result['market_response_received']);
        $this->assertFalse($result['market_metadata_complete']);
        $this->assertNotEmpty($result['market_validation_failures']);
        $this->assertFalse($result['exchange_submission_authorized']);
    }

    public function test_adapter_without_endpoint_guard_cannot_make_signed_get(): void
    {
        [, , $intent] = $this->fixture('okx');
        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->shouldNotReceive('symbolInfo');
        $adapter->shouldNotReceive('testConnection');
        $this->noMutations($adapter);
        $this->bindAdapter($adapter);
        $result = app(BotManualCoinDemoMarketAccountInspectionService::class)->inspect($intent, false, true);
        $this->assertFalse($result['private_endpoint_guard_passed']);
        $this->assertFalse($result['private_account_queried']);
        $this->assertStringContainsString('lacks independent DEMO endpoint', implode(' ', $result['blockers']));
    }

    public function test_guarded_adapter_can_only_report_successful_authenticated_read(): void
    {
        [, , $intent] = $this->fixture('binance');
        $adapter = Mockery::mock(ExchangeAdapter::class . ', ' . VerifiesTestnetEndpoint::class);
        $adapter->shouldReceive('assertTestnetEndpoint')->once()->andReturnNull();
        $adapter->shouldReceive('testConnection')->once()->andReturn(['ok' => true, 'data' => ['secret' => 'MUST_NEVER_OUTPUT']]);
        $adapter->shouldNotReceive('symbolInfo');
        $this->noMutations($adapter);
        $this->bindAdapter($adapter);
        $result = app(BotManualCoinDemoMarketAccountInspectionService::class)->inspect($intent, false, true);
        $this->assertTrue($result['private_endpoint_guard_passed']);
        $this->assertTrue($result['private_account_queried']);
        $this->assertTrue($result['authenticated_read_succeeded']);
        $this->assertFalse($result['account_permissions_verified']);
        $this->assertFalse($result['exchange_submission_authorized']);
        $this->assertStringNotContainsString('MUST_NEVER_OUTPUT', json_encode($result));
    }

    public function test_endpoint_guard_failure_never_calls_private_get_or_leaks_detail(): void
    {
        [, , $intent] = $this->fixture('bitget');
        $adapter = Mockery::mock(ExchangeAdapter::class . ', ' . VerifiesTestnetEndpoint::class);
        $adapter->shouldReceive('assertTestnetEndpoint')->once()->andThrow(new \DomainException('sensitive key and path'));
        $adapter->shouldNotReceive('testConnection');
        $this->noMutations($adapter);
        $this->bindAdapter($adapter);
        $result = app(BotManualCoinDemoMarketAccountInspectionService::class)->inspect($intent, false, true);
        $this->assertFalse($result['private_account_queried']);
        $this->assertStringNotContainsString('sensitive key', json_encode($result));
    }

    public function test_failed_authenticated_get_remains_unverified(): void
    {
        [, , $intent] = $this->fixture();
        $adapter = Mockery::mock(ExchangeAdapter::class . ', ' . VerifiesTestnetEndpoint::class);
        $adapter->shouldReceive('assertTestnetEndpoint')->once()->andReturnNull();
        $adapter->shouldReceive('testConnection')->once()->andReturn(['ok' => false, 'message' => 'private detail']);
        $this->noMutations($adapter);
        $this->bindAdapter($adapter);
        $result = app(BotManualCoinDemoMarketAccountInspectionService::class)->inspect($intent, false, true);
        $this->assertFalse($result['authenticated_read_succeeded']);
        $this->assertFalse($result['exchange_submission_authorized']);
        $this->assertStringNotContainsString('private detail', json_encode($result));
    }

    public function test_cli_without_flags_never_resolves_adapter(): void
    {
        [, , $intent] = $this->fixture();
        $this->noAdapter();
        $this->artisan('bots:inspect-manual-coin-demo-market-account', ['intent_id' => $intent->id])
            ->assertExitCode(1);
        $this->assertSame('prepared', BotManualCoinTradeIntent::findOrFail($intent->id)->status);
    }

    public function test_position_flag_without_authenticated_account_flag_cannot_resolve_adapter(): void
    {
        [, , $intent] = $this->fixture();
        $this->noAdapter();
        $result = app(BotManualCoinDemoMarketAccountInspectionService::class)->inspect($intent, false, false, true);
        $this->assertFalse($result['private_position_queried']);
        $this->assertFalse($result['exchange_submission_authorized']);
        $this->assertStringContainsString('--query-demo-account', implode(' ', $result['blockers']));
    }

    public function test_authenticated_demo_position_lookup_is_sanitized_and_never_authorizes_trading(): void
    {
        [, , $intent] = $this->fixture('binance');
        $row = ['symbol' => 'BTCUSDT', 'positionSide' => 'BOTH', 'marginType' => 'isolated', 'leverage' => '5', 'positionAmt' => '0', 'privateKey' => 'SHOULD_NOT_LEAK'];
        $adapter = Mockery::mock(ExchangeAdapter::class . ', ' . VerifiesTestnetEndpoint::class);
        $adapter->shouldReceive('assertTestnetEndpoint')->once()->andReturnNull();
        $adapter->shouldReceive('testConnection')->once()->andReturn(['ok' => true]);
        $adapter->shouldReceive('position')->once()->with(Mockery::any(), 'BTCUSDT')->andReturn(['ok' => true, 'raw' => ['data' => [$row]], 'data' => $row]);
        foreach (['symbolInfo', 'placeMarketOrder', 'queryOrder', 'changeLeverage', 'addPositionMargin', 'cancelOpenOrders', 'placeStopLossOrder', 'placeTakeProfitOrder'] as $method) {
            $adapter->shouldNotReceive($method);
        }
        $this->bindAdapter($adapter);
        $report = app(BotManualCoinDemoMarketAccountInspectionService::class)->inspect($intent, false, true, true);
        $this->assertTrue($report['private_position_queried']);
        $this->assertTrue($report['exchange_position_verified']);
        $this->assertSame('FLAT', $report['exposure']);
        $this->assertTrue($report['position_mode_verified']);
        $this->assertFalse($report['leverage_verified']);
        $this->assertFalse($report['account_permissions_verified']);
        $this->assertFalse($report['exchange_submission_authorized']);
        $this->assertSame('prepared', $intent->fresh()->status);
        $this->assertSame(0, BotPosition::query()->count());
        $this->assertStringNotContainsString('SHOULD_NOT_LEAK', json_encode($report));
    }

    public function test_invalid_position_response_cannot_claim_flat_after_authenticated_read(): void
    {
        [, , $intent] = $this->fixture('bybit');
        $adapter = Mockery::mock(ExchangeAdapter::class . ', ' . VerifiesTestnetEndpoint::class);
        $adapter->shouldReceive('assertTestnetEndpoint')->once()->andReturnNull();
        $adapter->shouldReceive('testConnection')->once()->andReturn(['ok' => true]);
        $adapter->shouldReceive('position')->once()->andReturn(['ok' => true, 'data' => ['symbol' => 'BTCUSDT', 'positionAmt' => '0'], 'raw' => ['data' => ['result' => ['list' => []]]]]);
        $adapter->shouldNotReceive('placeMarketOrder');
        $this->bindAdapter($adapter);
        $report = app(BotManualCoinDemoMarketAccountInspectionService::class)->inspect($intent, false, true, true);
        $this->assertTrue($report['private_position_queried']);
        $this->assertFalse($report['exchange_position_verified']);
        $this->assertSame('UNKNOWN', $report['exposure']);
        $this->assertFalse($report['exchange_submission_authorized']);
    }

    public function test_failed_demo_auth_never_queries_position(): void
    {
        [, , $intent] = $this->fixture('okx');
        $adapter = Mockery::mock(ExchangeAdapter::class . ', ' . VerifiesTestnetEndpoint::class);
        $adapter->shouldReceive('assertTestnetEndpoint')->once()->andReturnNull();
        $adapter->shouldReceive('testConnection')->once()->andReturn(['ok' => false]);
        $adapter->shouldNotReceive('position');
        $this->bindAdapter($adapter);
        $report = app(BotManualCoinDemoMarketAccountInspectionService::class)->inspect($intent, false, true, true);
        $this->assertFalse($report['private_position_queried']);
        $this->assertFalse($report['authenticated_read_succeeded']);
    }

    public function test_failed_endpoint_guard_never_queries_position(): void
    {
        [, , $intent] = $this->fixture('kucoin');
        $adapter = Mockery::mock(ExchangeAdapter::class . ', ' . VerifiesTestnetEndpoint::class);
        $adapter->shouldReceive('assertTestnetEndpoint')->once()->andThrow(new \RuntimeException('SECRET_HOST'));
        $adapter->shouldNotReceive('testConnection');
        $adapter->shouldNotReceive('position');
        $this->bindAdapter($adapter);
        $report = app(BotManualCoinDemoMarketAccountInspectionService::class)->inspect($intent, false, true, true);
        $this->assertFalse($report['private_position_queried']);
        $this->assertStringNotContainsString('SECRET_HOST', json_encode($report));
    }

    public function test_no_method_can_submit_an_exchange_order(): void
    {
        [, , $intent] = $this->fixture();
        $this->expectException(\LogicException::class);
        app(BotManualCoinDemoMarketAccountInspectionService::class)->submit($intent);
    }
}
