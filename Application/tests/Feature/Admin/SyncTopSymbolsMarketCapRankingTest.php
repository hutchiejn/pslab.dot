<?php

namespace Tests\Feature\Admin;

use App\Jobs\CollectTopSymbols;
use App\Models\AdminNotification;
use App\Models\Exchange;
use App\Models\Symbol;
use App\Services\Exchanges\CoinGeckoTopSymbolsFetchService;
use App\Services\Exchanges\TopSymbolsFetchService;
use App\Services\TradingBots\SymbolService;
use Illuminate\Support\Facades\Queue;
use Mockery;
use RuntimeException;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

class SyncTopSymbolsMarketCapRankingTest extends TestCase
{
    use UsesMinimalTradingBotSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bootMinimalTradingBotSchema();
    }

    public function test_sync_top_symbols_orders_ranking_by_market_cap_and_assigns_sequential_ranks(): void
    {
        $exchange = $this->createExchange([
            'name' => 'Binance Spot',
            'driver' => Exchange::DRIVER_BINANCE_SPOT,
            'vendor' => Exchange::VENDOR_BINANCE,
            'market_type' => Exchange::MARKET_TYPE_SPOT,
        ]);

        $this->createSymbol($exchange, 'BTCUSDT');
        $this->createSymbol($exchange, 'ETHUSDT');
        $this->createSymbol($exchange, 'SOLUSDT');

        $beforeCount = Symbol::query()->where('exchange_id', $exchange->id)->count();

        $fetcher = Mockery::mock(TopSymbolsFetchService::class);
        $fetcher->shouldReceive('topBinanceSpotSymbols')
            ->once()
            ->andReturn(['SOLUSDT', 'ETHUSDT', 'BTCUSDT']);
        $this->app->instance(TopSymbolsFetchService::class, $fetcher);

        $coinGecko = Mockery::mock(CoinGeckoTopSymbolsFetchService::class);
        $coinGecko->shouldReceive('marketCapRanksForBaseSymbols')
            ->once()
            ->andReturn([
                'BTC' => 1,
                'ETH' => 2,
                'SOL' => 5,
            ]);
        $coinGecko->shouldReceive('logoUrlsForBaseSymbols')
            ->once()
            ->andReturn([]);
        $this->app->instance(CoinGeckoTopSymbolsFetchService::class, $coinGecko);

        $this->artisan('exchanges:sync-top-symbols', [
            '--exchange' => [Exchange::DRIVER_BINANCE_SPOT],
            '--provider' => 'exchange',
            '--limit' => 3,
            '--quote' => 'USDT',
        ])->assertSuccessful();

        $symbols = Symbol::query()
            ->where('exchange_id', $exchange->id)
            ->orderBy('ranking')
            ->get(['name', 'ranking'])
            ->map(fn (Symbol $symbol) => [$symbol->name, (int) $symbol->ranking])
            ->all();

        $afterCount = Symbol::query()->where('exchange_id', $exchange->id)->count();

        $this->assertSame([
            ['BTCUSDT', 1],
            ['ETHUSDT', 2],
            ['SOLUSDT', 3],
        ], $symbols);
        $this->assertSame($beforeCount, $afterCount);
    }

    public function test_sync_top_symbols_unranks_stale_symbols_missing_from_latest_result_without_changing_enabled_state(): void
    {
        $exchange = $this->createExchange([
            'name' => 'Binance Spot',
            'driver' => Exchange::DRIVER_BINANCE_SPOT,
            'vendor' => Exchange::VENDOR_BINANCE,
            'market_type' => Exchange::MARKET_TYPE_SPOT,
        ]);

        Symbol::query()->create([
            'exchange_id' => $exchange->id,
            'name' => 'BTCUSDT',
            'symbol' => 'BTCUSDT',
            'ranking' => 3,
            'is_enabled' => true,
        ]);
        Symbol::query()->create([
            'exchange_id' => $exchange->id,
            'name' => 'ETHUSDT',
            'symbol' => 'ETHUSDT',
            'ranking' => 4,
            'is_enabled' => false,
        ]);
        Symbol::query()->create([
            'exchange_id' => $exchange->id,
            'name' => 'OLDUSDT',
            'symbol' => 'OLDUSDT',
            'ranking' => 1,
            'is_enabled' => true,
        ]);
        Symbol::query()->create([
            'exchange_id' => $exchange->id,
            'name' => 'DISABLEDUSDT',
            'symbol' => 'DISABLEDUSDT',
            'ranking' => 2,
            'is_enabled' => false,
        ]);

        $beforeCount = Symbol::query()->where('exchange_id', $exchange->id)->count();

        $fetcher = Mockery::mock(TopSymbolsFetchService::class);
        $fetcher->shouldReceive('topBinanceSpotSymbols')
            ->once()
            ->andReturn(['ETHUSDT', 'BTCUSDT']);
        $this->app->instance(TopSymbolsFetchService::class, $fetcher);

        $coinGecko = Mockery::mock(CoinGeckoTopSymbolsFetchService::class);
        $coinGecko->shouldReceive('marketCapRanksForBaseSymbols')
            ->once()
            ->andReturn([
                'BTC' => 1,
                'ETH' => 2,
            ]);
        $coinGecko->shouldReceive('logoUrlsForBaseSymbols')
            ->once()
            ->andReturn([]);
        $this->app->instance(CoinGeckoTopSymbolsFetchService::class, $coinGecko);

        $this->artisan('exchanges:sync-top-symbols', [
            '--exchange' => [Exchange::DRIVER_BINANCE_SPOT],
            '--provider' => 'exchange',
            '--limit' => 2,
            '--quote' => 'USDT',
        ])->assertSuccessful();

        $this->assertDatabaseHas('symbols', [
            'exchange_id' => $exchange->id,
            'name' => 'BTCUSDT',
            'ranking' => 1,
            'is_enabled' => true,
        ]);
        $this->assertDatabaseHas('symbols', [
            'exchange_id' => $exchange->id,
            'name' => 'ETHUSDT',
            'ranking' => 2,
            'is_enabled' => false,
        ]);
        $this->assertDatabaseHas('symbols', [
            'exchange_id' => $exchange->id,
            'name' => 'OLDUSDT',
            'ranking' => null,
            'is_enabled' => true,
        ]);
        $this->assertDatabaseHas('symbols', [
            'exchange_id' => $exchange->id,
            'name' => 'DISABLEDUSDT',
            'ranking' => null,
            'is_enabled' => false,
        ]);
        $this->assertSame($beforeCount, Symbol::query()->where('exchange_id', $exchange->id)->count());
    }

    public function test_sync_top_symbols_falls_back_to_exchange_provider_when_coingecko_tickers_are_throttled(): void
    {
        $exchange = $this->createExchange([
            'name' => 'Binance Spot',
            'driver' => Exchange::DRIVER_BINANCE_SPOT,
            'vendor' => Exchange::VENDOR_BINANCE,
            'market_type' => Exchange::MARKET_TYPE_SPOT,
        ]);

        $this->createSymbol($exchange, 'SOLUSDT');
        $this->createSymbol($exchange, 'BTCUSDT');

        $beforeCount = Symbol::query()->where('exchange_id', $exchange->id)->count();

        $fetcher = Mockery::mock(TopSymbolsFetchService::class);
        $fetcher->shouldReceive('topBinanceSpotSymbols')
            ->once()
            ->andReturn(['SOLUSDT', 'BTCUSDT']);
        $this->app->instance(TopSymbolsFetchService::class, $fetcher);

        $coinGecko = Mockery::mock(CoinGeckoTopSymbolsFetchService::class);
        $coinGecko->shouldReceive('topSpotSymbolsForExchange')
            ->once()
            ->andThrow(new \RuntimeException('CoinGecko request failed (HTTP 429: Throttled).'));
        $this->app->instance(CoinGeckoTopSymbolsFetchService::class, $coinGecko);

        $this->artisan('exchanges:sync-top-symbols', [
            '--exchange' => [Exchange::DRIVER_BINANCE_SPOT],
            '--provider' => 'coingecko',
            '--limit' => 2,
            '--quote' => 'USDT',
        ])->assertSuccessful();

        $symbols = Symbol::query()
            ->where('exchange_id', $exchange->id)
            ->orderBy('ranking')
            ->get(['name', 'ranking'])
            ->map(fn (Symbol $symbol) => [$symbol->name, (int) $symbol->ranking])
            ->all();

        $afterCount = Symbol::query()->where('exchange_id', $exchange->id)->count();

        $this->assertSame([
            ['SOLUSDT', 1],
            ['BTCUSDT', 2],
        ], $symbols);
        $this->assertSame($beforeCount, $afterCount);
    }

    public function test_sync_top_symbols_falls_back_to_exchange_provider_when_coingecko_returns_empty_symbols(): void
    {
        $exchange = $this->createExchange([
            'name' => 'Bybit Spot',
            'driver' => Exchange::DRIVER_BYBIT_SPOT,
            'vendor' => Exchange::VENDOR_BYBIT,
            'market_type' => Exchange::MARKET_TYPE_SPOT,
        ]);

        $this->createSymbol($exchange, 'BTCUSDT');
        $this->createSymbol($exchange, 'ETHUSDT');

        $fetcher = Mockery::mock(TopSymbolsFetchService::class);
        $fetcher->shouldReceive('topBybitSpotSymbols')
            ->once()
            ->andReturn(['ETHUSDT', 'BTCUSDT']);
        $this->app->instance(TopSymbolsFetchService::class, $fetcher);

        $coinGecko = Mockery::mock(CoinGeckoTopSymbolsFetchService::class);
        $coinGecko->shouldReceive('topSpotSymbolsForExchange')
            ->once()
            ->with(['bybit'], 2, 'USDT')
            ->andReturn([]);
        $coinGecko->shouldReceive('marketCapRanksForBaseSymbols')
            ->once()
            ->andReturn([
                'BTC' => 1,
                'ETH' => 2,
            ]);
        $coinGecko->shouldReceive('logoUrlsForBaseSymbols')
            ->once()
            ->andReturn([]);
        $this->app->instance(CoinGeckoTopSymbolsFetchService::class, $coinGecko);

        $this->artisan('exchanges:sync-top-symbols', [
            '--exchange' => [Exchange::DRIVER_BYBIT_SPOT],
            '--provider' => 'coingecko',
            '--limit' => 2,
            '--quote' => 'USDT',
        ])->assertSuccessful();

        $symbols = Symbol::query()
            ->where('exchange_id', $exchange->id)
            ->orderBy('ranking')
            ->get(['name', 'ranking'])
            ->map(fn (Symbol $symbol) => [$symbol->name, (int) $symbol->ranking])
            ->all();

        $this->assertSame([
            ['BTCUSDT', 1],
            ['ETHUSDT', 2],
        ], $symbols);
    }

    public function test_sync_top_symbols_uses_kumex_coingecko_market_id_for_kucoin_futures(): void
    {
        $exchange = $this->createExchange([
            'name' => 'KuCoin Futures',
            'driver' => Exchange::DRIVER_KUCOIN_FUTURES,
            'vendor' => Exchange::VENDOR_KUCOIN,
            'market_type' => Exchange::MARKET_TYPE_FUTURES,
        ]);

        $this->createSymbol($exchange, 'BTCUSDT');

        $fetcher = Mockery::mock(TopSymbolsFetchService::class);
        $this->app->instance(TopSymbolsFetchService::class, $fetcher);

        $coinGecko = Mockery::mock(CoinGeckoTopSymbolsFetchService::class);
        $coinGecko->shouldReceive('topDerivativesSymbolsForExchange')
            ->once()
            ->with(['kumex', 'kucoin_futures'], 1, 'USDT')
            ->andReturn(['BTCUSDT']);
        $coinGecko->shouldReceive('marketCapRanksForBaseSymbols')
            ->once()
            ->andReturn(['BTC' => 1]);
        $coinGecko->shouldReceive('logoUrlsForBaseSymbols')
            ->once()
            ->andReturn([]);
        $this->app->instance(CoinGeckoTopSymbolsFetchService::class, $coinGecko);

        $this->artisan('exchanges:sync-top-symbols', [
            '--exchange' => [Exchange::DRIVER_KUCOIN_FUTURES],
            '--provider' => 'coingecko',
            '--limit' => 1,
            '--quote' => 'USDT',
        ])->assertSuccessful();

        $this->assertDatabaseHas('symbols', [
            'exchange_id' => $exchange->id,
            'name' => 'BTCUSDT',
            'ranking' => 1,
        ]);
    }

    public function test_sync_top_symbols_uses_okx_coingecko_market_ids_for_spot(): void
    {
        $exchange = $this->createExchange([
            'name' => 'OKX Spot',
            'driver' => Exchange::DRIVER_OKX_SPOT,
            'vendor' => Exchange::VENDOR_OKX,
            'market_type' => Exchange::MARKET_TYPE_SPOT,
        ]);

        $this->createSymbol($exchange, 'BTCUSDT');

        $fetcher = Mockery::mock(TopSymbolsFetchService::class);
        $this->app->instance(TopSymbolsFetchService::class, $fetcher);

        $coinGecko = Mockery::mock(CoinGeckoTopSymbolsFetchService::class);
        $coinGecko->shouldReceive('topSpotSymbolsForExchange')
            ->once()
            ->with(['okx', 'okex'], 1, 'USDT')
            ->andReturn(['BTCUSDT']);
        $coinGecko->shouldReceive('marketCapRanksForBaseSymbols')
            ->once()
            ->andReturn(['BTC' => 1]);
        $coinGecko->shouldReceive('logoUrlsForBaseSymbols')
            ->once()
            ->andReturn([]);
        $this->app->instance(CoinGeckoTopSymbolsFetchService::class, $coinGecko);

        $this->artisan('exchanges:sync-top-symbols', [
            '--exchange' => [Exchange::DRIVER_OKX_SPOT],
            '--provider' => 'coingecko',
            '--limit' => 1,
            '--quote' => 'USDT',
        ])->assertSuccessful();

        $this->assertDatabaseHas('symbols', [
            'exchange_id' => $exchange->id,
            'name' => 'BTCUSDT',
            'ranking' => 1,
        ]);
    }

    public function test_sync_top_symbols_uses_okx_coingecko_market_ids_for_futures(): void
    {
        $exchange = $this->createExchange([
            'name' => 'OKX Futures',
            'driver' => Exchange::DRIVER_OKX_FUTURES,
            'vendor' => Exchange::VENDOR_OKX,
            'market_type' => Exchange::MARKET_TYPE_FUTURES,
        ]);

        $this->createSymbol($exchange, 'BTCUSDT');

        $fetcher = Mockery::mock(TopSymbolsFetchService::class);
        $this->app->instance(TopSymbolsFetchService::class, $fetcher);

        $coinGecko = Mockery::mock(CoinGeckoTopSymbolsFetchService::class);
        $coinGecko->shouldReceive('topDerivativesSymbolsForExchange')
            ->once()
            ->with(['okex_swap', 'okx'], 1, 'USDT')
            ->andReturn(['BTCUSDT']);
        $coinGecko->shouldReceive('marketCapRanksForBaseSymbols')
            ->once()
            ->andReturn(['BTC' => 1]);
        $coinGecko->shouldReceive('logoUrlsForBaseSymbols')
            ->once()
            ->andReturn([]);
        $this->app->instance(CoinGeckoTopSymbolsFetchService::class, $coinGecko);

        $this->artisan('exchanges:sync-top-symbols', [
            '--exchange' => [Exchange::DRIVER_OKX_FUTURES],
            '--provider' => 'coingecko',
            '--limit' => 1,
            '--quote' => 'USDT',
        ])->assertSuccessful();

        $this->assertDatabaseHas('symbols', [
            'exchange_id' => $exchange->id,
            'name' => 'BTCUSDT',
            'ranking' => 1,
        ]);
    }

    public function test_admin_can_queue_top_symbol_collection_that_enables_new_symbols(): void
    {
        $exchange = $this->createExchange([
            'name' => 'Bitget Spot',
            'driver' => Exchange::DRIVER_BITGET_SPOT,
            'vendor' => Exchange::VENDOR_BITGET,
            'market_type' => Exchange::MARKET_TYPE_SPOT,
        ]);

        $fetcher = Mockery::mock(TopSymbolsFetchService::class);
        $fetcher->shouldReceive('topBitgetSpotSymbols')
            ->once()
            ->andReturn(['BTCUSDT', 'ETHUSDT']);
        $this->app->instance(TopSymbolsFetchService::class, $fetcher);

        $coinGecko = Mockery::mock(CoinGeckoTopSymbolsFetchService::class);
        $coinGecko->shouldReceive('marketCapRanksForBaseSymbols')
            ->once()
            ->andReturn([
                'BTC' => 1,
                'ETH' => 2,
            ]);
        $coinGecko->shouldReceive('logoUrlsForBaseSymbols')
            ->once()
            ->andReturn([]);
        $this->app->instance(CoinGeckoTopSymbolsFetchService::class, $coinGecko);

        $this->assertSame(0, Symbol::query()->where('exchange_id', $exchange->id)->count());

        $this->createAdminNotificationsTable();
        Queue::fake();
        $collect = route('admin.trading-bots.symbols.collect');
        $index = route('admin.trading-bots.symbols.index');

        $this->post($collect)->assertRedirect(route('admin.login'));
        Queue::assertNothingPushed();

        $this->actingAs($this->createAdmin(), 'admin')->post($collect)->assertRedirect($index);
        $this->post($collect)->assertRedirect($index);
        Queue::assertPushed(CollectTopSymbols::class, 1);
        $job = Queue::pushed(CollectTopSymbols::class)->sole();
        $this->assertSame('database', $job->connection);
        $job->handle();

        $this->assertDatabaseHas('admin_notifications', [
            'title' => 'Top symbol collection completed',
            'link' => route('admin.trading-bots.symbols.index', absolute: false),
        ]);
        $symbols = Symbol::query()
            ->where('exchange_id', $exchange->id)
            ->orderBy('ranking')
            ->get(['name', 'ranking', 'is_enabled'])
            ->map(fn (Symbol $symbol) => [$symbol->name, (int) $symbol->ranking, (bool) $symbol->is_enabled])
            ->all();

        $this->assertSame([
            ['BTCUSDT', 1, true],
            ['ETHUSDT', 2, true],
        ], $symbols);
        $this->assertSame(['BTCUSDT', 'ETHUSDT'], app(SymbolService::class)->enabledForExchange($exchange)->pluck('name')->all());
        $this->get($index)->assertOk()->assertSee('Collect Top Symbols')->assertSee($collect);
    }

    public function test_existing_symbol_collection_notification_redirects_to_the_current_https_admin_origin(): void
    {
        $this->createAdminNotificationsTable();
        $path = route('admin.trading-bots.symbols.index', absolute: false);
        adminNotify('Top symbol collection completed', '/images/notifications/comment.png', 'http://pscriptlab.test' . $path);
        $id = AdminNotification::query()->value('id');
        $origin = 'https://pscriptlab.test';
        $notification = $origin . route('admin.notifications.view', hashid($id), absolute: false);

        $this->actingAs($this->createAdmin(), 'admin')->get($notification)->assertRedirect($origin . $path);
        $this->assertDatabaseHas('admin_notifications', ['id' => $id, 'status' => 1]);
    }

    public function test_collection_reports_partial_failure_and_keeps_successful_imports(): void
    {
        $binance = $this->createExchange(['name' => 'Binance Spot']);
        $this->createExchange([
            'name' => 'Bitget Spot',
            'driver' => Exchange::DRIVER_BITGET_SPOT,
            'vendor' => Exchange::VENDOR_BITGET,
            'market_type' => Exchange::MARKET_TYPE_SPOT,
        ]);
        $this->createAdminNotificationsTable();
        $fetcher = $this->mock(TopSymbolsFetchService::class);
        $fetcher->shouldReceive('topBinanceSpotSymbols')->once()->andReturn(['BTCUSDT']);
        $fetcher->shouldReceive('topBitgetSpotSymbols')->once()->andReturn([]);
        $coinGecko = $this->mock(CoinGeckoTopSymbolsFetchService::class);
        $coinGecko->shouldReceive('marketCapRanksForBaseSymbols')->once()->andReturn(['BTC' => 1]);
        $coinGecko->shouldReceive('logoUrlsForBaseSymbols')->once()->andReturn([]);

        try {
            CollectTopSymbols::dispatchSync();
            $this->fail('An incomplete collection should fail.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('No symbols collected', $exception->getMessage());
        }

        $this->assertDatabaseHas('symbols', ['exchange_id' => $binance->id, 'name' => 'BTCUSDT', 'is_enabled' => true]);
        $this->assertDatabaseHas('admin_notifications', [
            'title' => 'Top symbol collection failed or was incomplete',
            'link' => route('admin.trading-bots.symbols.index', absolute: false),
        ]);
        $this->assertDatabaseCount('admin_notifications', 1);
    }

    private function createAdminNotificationsTable(): void
    {
        require_once database_path('migrations/2021_12_01_100425_create_admin_notifications_table.php');
        (new \CreateAdminNotificationsTable())->up();
    }

    public function test_sync_top_symbols_includes_stable_base_pairs_by_default(): void
    {
        $exchange = $this->createExchange([
            'name' => 'Binance Spot',
            'driver' => Exchange::DRIVER_BINANCE_SPOT,
            'vendor' => Exchange::VENDOR_BINANCE,
            'market_type' => Exchange::MARKET_TYPE_SPOT,
        ]);

        $fetcher = Mockery::mock(TopSymbolsFetchService::class);
        $fetcher->shouldReceive('topBinanceSpotSymbols')
            ->once()
            ->andReturn(['USDTUSDT', 'BTCUSDT']);
        $this->app->instance(TopSymbolsFetchService::class, $fetcher);

        $coinGecko = Mockery::mock(CoinGeckoTopSymbolsFetchService::class);
        $coinGecko->shouldReceive('marketCapRanksForBaseSymbols')
            ->once()
            ->andReturn([
                'BTC' => 1,
                'USDT' => 3,
            ]);
        $coinGecko->shouldReceive('logoUrlsForBaseSymbols')
            ->once()
            ->andReturn([]);
        $this->app->instance(CoinGeckoTopSymbolsFetchService::class, $coinGecko);

        $this->artisan('exchanges:sync-top-symbols', [
            '--exchange' => [Exchange::DRIVER_BINANCE_SPOT],
            '--provider' => 'exchange',
            '--limit' => 2,
            '--quote' => 'USDT',
        ])->assertSuccessful();

        $symbols = Symbol::query()
            ->where('exchange_id', $exchange->id)
            ->orderBy('ranking')
            ->get(['name', 'ranking'])
            ->map(fn (Symbol $symbol) => [$symbol->name, (int) $symbol->ranking])
            ->all();

        $this->assertSame([
            ['BTCUSDT', 1],
            ['USDTUSDT', 2],
        ], $symbols);
    }
}
