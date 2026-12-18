<?php

namespace Tests\Feature\TradingBots;

use App\Models\BotPosition;
use App\Models\SymbolPrice;
use App\Services\Exchanges\Contracts\ExchangeAdapter;
use App\Services\Exchanges\ExchangeManager;
use App\Services\TradingBots\BotMarketPriceService;
use Mockery;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

class UpdateBotPositionsPnlCommandTest extends TestCase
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

    public function test_command_records_unrealized_pnl_for_unfinalized_manual_close_position(): void
    {
        $priceService = Mockery::mock(BotMarketPriceService::class);
        $priceService->shouldReceive('freshCachedQuoteForBot')
            ->once()
            ->with(Mockery::type(\App\Models\Bot::class), 180)
            ->andReturn(new SymbolPrice(['current_price' => 42272.85, 'current_price_updated_at' => now()]));

        $this->app->instance(BotMarketPriceService::class, $priceService);

        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'symbol' => 'BTCUSDT',
            'is_live' => false,
        ]);

        $position = BotPosition::query()->create([
            'bot_id' => $bot->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 42125.25,
            'contracts' => 0.125,
            'pnl' => 0,
            'is_manual_close' => true,
            'close_source' => BotPosition::CLOSE_SOURCE_MANUAL_UI,
            'close_status' => null,
            'close_requested_at' => now(),
        ]);

        $this->artisan('bots:update-pnl')->assertExitCode(0);

        $this->assertSame(18.45, (float) $position->fresh()->pnl);
        $this->assertDatabaseHas('bot_position_pnls', [
            'bot_id' => $bot->id,
            'bot_position_id' => $position->id,
            'amount' => 18.45,
        ]);
    }

    public function test_command_skips_pnl_write_when_central_market_price_cache_is_missing(): void
    {
        $priceService = Mockery::mock(BotMarketPriceService::class);
        $priceService->shouldReceive('freshCachedQuoteForBot')
            ->once()
            ->with(Mockery::type(\App\Models\Bot::class), 180)
            ->andReturn(null);
        $this->app->instance(BotMarketPriceService::class, $priceService);

        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'symbol' => 'BTCUSDT',
            'is_live' => false,
        ]);

        $position = BotPosition::query()->create([
            'bot_id' => $bot->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 42125.25,
            'contracts' => 0.125,
            'pnl' => 7.5,
        ]);

        $this->artisan('bots:update-pnl')->assertExitCode(0);

        $this->assertSame(7.5, (float) $position->fresh()->pnl);
        $this->assertDatabaseMissing('bot_position_pnls', [
            'bot_position_id' => $position->id,
        ]);
    }

    public function test_command_uses_position_symbol_and_withholds_stale_or_wrong_venue_prices(): void
    {
        (require database_path('migrations/2026_07_21_130000_create_symbol_prices_table.php'))->up();
        (require database_path('migrations/2026_08_17_000002_add_market_identity_to_symbol_prices.php'))->up();
        $exchange = $this->createExchange();
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, ['symbol' => 'BTCUSDT']);
        $position = $bot->positions()->create([
            'side' => 'sell',
            'type' => 'short',
            'price_entry' => 100,
            'contracts' => 2,
            'pnl' => 5,
            'opening_data' => ['pslab_order_sizing' => ['symbol' => 'ETHUSDT', 'leverage' => 2]],
        ]);
        $market = app(BotMarketPriceService::class)->identityForBot($bot);
        SymbolPrice::query()->create($market + ['current_price' => 200, 'current_price_updated_at' => now()]);
        $ethMarket = array_replace($market, ['symbol' => 'ETHUSDT']);
        SymbolPrice::query()->create(array_replace($ethMarket, ['exchange' => 'another_exchange']) + [
            'current_price' => 250, 'current_price_updated_at' => now(),
        ]);
        $ethPrice = SymbolPrice::query()->create($ethMarket + [
            'current_price' => 95, 'current_price_updated_at' => now()->subMinutes(4),
        ]);

        $this->artisan('bots:update-pnl')->assertExitCode(0);
        $this->assertSame(5.0, (float) $position->fresh()->pnl);
        $this->assertDatabaseCount('bot_position_pnls', 0);

        $quoteTime = now()->subMinute()->startOfSecond();
        $ethPrice->update(['current_price_updated_at' => $quoteTime]);
        $this->artisan('bots:update-pnl')->assertExitCode(0);
        $this->assertSame(10.0, (float) $position->fresh()->pnl);
        $this->assertDatabaseHas('bot_position_pnls', ['bot_position_id' => $position->id, 'amount' => 10]);
        $this->assertTrue($position->pnls()->sole()->created_at->equalTo($quoteTime));
    }

    public function test_command_applies_fallback_to_failed_close_sync_positions(): void
    {
        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->shouldReceive('closeOrderDetails')
            ->once()
            ->andReturn([
                'ok' => false,
                'status' => 'failed',
                'message' => 'KuCoin 100001: error.getOrder.orderNotExist (HTTP 200)',
                'data' => null,
            ]);
        $adapter->shouldReceive('latestPrice')->never();

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldReceive('forAccount')->once()->andReturn($adapter);

        $this->app->instance(ExchangeManager::class, $manager);

        $priceService = Mockery::mock(BotMarketPriceService::class);
        $priceService->shouldReceive('freshCachedQuoteForBot')->never();
        $this->app->instance(BotMarketPriceService::class, $priceService);

        $exchange = $this->createExchange([
            'name' => 'KuCoin Futures',
            'driver' => 'kucoin_futures',
            'vendor' => 'kucoin',
            'market_type' => 'futures',
        ]);
        $this->createSymbol($exchange, 'ETHUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'symbol' => 'ETHUSDT',
            'is_live' => false,
        ]);

        $position = BotPosition::query()->create([
            'bot_id' => $bot->id,
            'side' => 'sell',
            'type' => 'short',
            'price_entry' => 1633.14,
            'contracts' => 0.06,
            'pnl' => 0,
            'closing_data' => [
                'data' => [
                    'status' => 'NEW',
                    'orderId' => 'kucoin-close-order-2',
                    'clientOrderId' => 'kucoin-close-client-2',
                ],
                'local_close_estimate' => [
                    'price_exit' => 1632.14,
                    'source' => 'pre_close_position_snapshot',
                ],
            ],
            'close_source' => BotPosition::CLOSE_SOURCE_BOT_SIGNAL,
            'close_status' => BotPosition::CLOSE_STATUS_SYNC_FAILED,
            'close_client_order_id' => 'kucoin-close-client-2',
            'close_exchange_order_id' => 'kucoin-close-order-2',
            'close_requested_at' => now()->subHour(),
        ]);

        $this->artisan('bots:update-pnl')->assertExitCode(0);

        $position->refresh();
        $this->assertSame(BotPosition::CLOSE_STATUS_SYNCED, $position->close_status);
        $this->assertSame('1632.14000000', $position->price_exit);
        $this->assertSame('0.06000000', $position->pnl);
        $this->assertNull($position->close_sync_error);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('closeReferenceProvider')]
    public function test_command_repairs_synced_close_with_missing_exit_from_saved_local_estimate(bool $hasColumnReferences): void
    {
        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->shouldReceive('closeOrderDetails')
            ->once()
            ->andReturn([
                'ok' => true,
                'status' => 'success',
                'message' => null,
                'data' => [
                    'price_exit' => null,
                    'net_pnl' => null,
                    'trades' => [],
                    'executed_qty' => 0.0032,
                    'order_status' => 'FILLED',
                ],
            ]);
        $adapter->shouldReceive('latestPrice')->never();

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldReceive('forAccount')->once()->andReturn($adapter);
        $this->app->instance(ExchangeManager::class, $manager);

        $priceService = Mockery::mock(BotMarketPriceService::class);
        $priceService->shouldReceive('freshCachedQuoteForBot')->never();
        $this->app->instance(BotMarketPriceService::class, $priceService);

        $exchange = $this->createExchange([
            'name' => 'Binance Futures',
            'driver' => 'binance_futures',
            'vendor' => 'binance',
            'market_type' => 'futures',
        ]);
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'symbol' => 'BTCUSDT',
            'is_live' => false,
        ]);

        $position = BotPosition::query()->create([
            'bot_id' => $bot->id,
            'side' => 'sell',
            'type' => 'short',
            'price_entry' => 76854.3,
            'contracts' => 0.0032,
            'pnl' => 0,
            'closing_data' => [
                'data' => [
                    'status' => 'FILLED',
                    'price' => '0.00',
                    'executedQty' => '0.0032',
                    'orderId' => '28579431974',
                    'clientOrderId' => 'psl561789047425clH4Ah4F',
                ],
                'local_close_estimate' => [
                    'price_exit' => 77076.37808817,
                    'net_pnl' => -0.71064988,
                    'source' => 'pre_close_position_snapshot',
                ],
            ],
            'close_source' => BotPosition::CLOSE_SOURCE_BOT_SIGNAL,
            'close_status' => BotPosition::CLOSE_STATUS_SYNCED,
            'close_client_order_id' => $hasColumnReferences ? 'psl561789047425clH4Ah4F' : null,
            'close_exchange_order_id' => $hasColumnReferences ? '28579431974' : null,
            'close_requested_at' => now()->subHour(),
            'close_synced_at' => now()->subHour(),
        ]);

        $this->artisan('bots:update-pnl')
            ->expectsOutput('Close synchronization: {"synced_fallback":1}')
            ->assertExitCode(0);

        $position->refresh();
        $this->assertSame(BotPosition::CLOSE_STATUS_SYNCED, $position->close_status);
        $this->assertSame('77076.37808817', $position->price_exit);
        $this->assertSame('-0.71064988', $position->pnl);
        $this->assertTrue(data_get($position->closing_data, 'final_sync.data.fallback_applied'));
        $this->assertSame('28579431974', $position->close_exchange_order_id);
        $this->assertSame('psl561789047425clH4Ah4F', $position->close_client_order_id);

        $this->artisan('bots:update-pnl')
            ->expectsOutput('Close synchronization: no positions selected.')
            ->assertExitCode(0);
        $this->assertEqualsWithDelta(-0.71064988, (float) $bot->fresh()->cumulative_pnl, 0.00000001);
        $this->assertSame(1, (int) $bot->fresh()->total_losses);
        $this->assertDatabaseCount('bot_cumulative_pnls', 1);
    }

    public static function closeReferenceProvider(): array
    {
        return ['column references' => [true], 'JSON references only' => [false]];
    }
}
