<?php

namespace Tests\Unit\TradingBots;

use App\Models\Exchange;
use App\Models\Symbol;
use App\Services\TradingBots\SymbolService;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

class SymbolServiceTest extends TestCase
{
    use UsesMinimalTradingBotSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bootMinimalTradingBotSchema();
    }

    public function test_metadata_for_bot_falls_back_to_related_exchange_symbol_when_exact_exchange_symbol_is_missing(): void
    {
        $legacyExchange = $this->createExchange([
            'name' => 'Binance',
        ]);
        $futuresExchange = $this->createExchange([
            'name' => 'Binance Futures',
        ]);

        Symbol::query()->create([
            'exchange_id' => $legacyExchange->id,
            'name' => 'Bitcoin',
            'symbol' => 'BTCUSDT',
            'quantity_decimal' => 3,
            'quantity_min' => 0.001,
            'price_decimal' => 2,
            'logo_url' => 'https://example.com/btc-legacy-logo.png',
            'is_enabled' => true,
        ]);

        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $futuresExchange);
        $bot = $this->createBot($user, $account, [
            'symbol' => 'BTCUSDT',
        ]);

        $service = app(SymbolService::class);

        $symbolInfo = $service->metadataForBot($bot);
        $batchedSymbolInfo = $service->metadataForBots(collect([$bot]))->get($bot->id);

        $this->assertNotNull($symbolInfo);
        $this->assertSame('https://example.com/btc-legacy-logo.png', $symbolInfo->logo_url);
        $this->assertNotNull($batchedSymbolInfo);
        $this->assertSame('https://example.com/btc-legacy-logo.png', $batchedSymbolInfo->logo_url);
    }

    public function test_metadata_for_bot_prefers_exact_exchange_symbol_over_family_fallback(): void
    {
        $legacyExchange = $this->createExchange([
            'name' => 'Binance',
        ]);
        $futuresExchange = $this->createExchange([
            'name' => 'Binance Futures',
        ]);

        Symbol::query()->create([
            'exchange_id' => $legacyExchange->id,
            'name' => 'Bitcoin',
            'symbol' => 'BTCUSDT',
            'quantity_decimal' => 3,
            'quantity_min' => 0.001,
            'price_decimal' => 2,
            'logo_url' => 'https://example.com/btc-legacy-logo.png',
            'is_enabled' => true,
        ]);

        Symbol::query()->create([
            'exchange_id' => $futuresExchange->id,
            'name' => 'Bitcoin Futures',
            'symbol' => 'BTCUSDT',
            'quantity_decimal' => 3,
            'quantity_min' => 0.001,
            'price_decimal' => 2,
            'logo_url' => 'https://example.com/btc-futures-logo.png',
            'is_enabled' => true,
        ]);

        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $futuresExchange);
        $bot = $this->createBot($user, $account, [
            'symbol' => 'BTCUSDT',
        ]);

        $symbolInfo = app(SymbolService::class)->metadataForBot($bot);

        $this->assertNotNull($symbolInfo);
        $this->assertSame('https://example.com/btc-futures-logo.png', $symbolInfo->logo_url);
    }

    public function test_metadata_for_bot_uses_vendor_metadata_for_related_exchange_symbol_when_display_name_changes(): void
    {
        $legacyExchange = $this->createExchange([
            'name' => 'Binance',
        ]);
        $futuresExchange = $this->createExchange([
            'name' => 'Primary Futures Venue',
            'driver' => Exchange::DRIVER_BINANCE_FUTURES,
            'vendor' => Exchange::VENDOR_BINANCE,
            'market_type' => Exchange::MARKET_TYPE_FUTURES,
        ]);

        Symbol::query()->create([
            'exchange_id' => $legacyExchange->id,
            'name' => 'Bitcoin',
            'symbol' => 'BTCUSDT',
            'quantity_decimal' => 3,
            'quantity_min' => 0.001,
            'price_decimal' => 2,
            'logo_url' => 'https://example.com/btc-vendor-logo.png',
            'is_enabled' => true,
        ]);

        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $futuresExchange);
        $bot = $this->createBot($user, $account, [
            'symbol' => 'BTCUSDT',
        ]);

        $symbolInfo = app(SymbolService::class)->metadataForBot($bot);

        $this->assertNotNull($symbolInfo);
        $this->assertSame('https://example.com/btc-vendor-logo.png', $symbolInfo->logo_url);
    }

    public function test_enabled_names_prefers_symbol_column_for_bot_and_account_forms(): void
    {
        $exchange = $this->createExchange([
            'name' => 'Binance Futures',
        ]);

        Symbol::query()->create([
            'exchange_id' => $exchange->id,
            'name' => 'VIRTUALS PROTOCOL',
            'symbol' => 'VIRTUALUSDT',
            'quantity_decimal' => 3,
            'quantity_min' => 0.001,
            'price_decimal' => 2,
            'is_enabled' => true,
        ]);

        $enabled = app(SymbolService::class)->enabledNames();

        $this->assertContains('VIRTUALUSDT', $enabled);
        $this->assertNotContains('VIRTUALS PROTOCOL', $enabled);
    }

    public function test_enabled_options_keeps_same_symbol_for_multiple_exchanges(): void
    {
        $binanceExchange = $this->createExchange([
            'name' => 'Binance Futures',
            'driver' => Exchange::DRIVER_BINANCE_FUTURES,
            'vendor' => Exchange::VENDOR_BINANCE,
            'market_type' => Exchange::MARKET_TYPE_FUTURES,
        ]);
        $okxExchange = $this->createExchange([
            'name' => 'OKX Futures',
            'driver' => Exchange::DRIVER_OKX_FUTURES,
            'vendor' => Exchange::VENDOR_OKX,
            'market_type' => Exchange::MARKET_TYPE_FUTURES,
        ]);

        Symbol::query()->create([
            'exchange_id' => $binanceExchange->id,
            'name' => 'BTCUSDT',
            'symbol' => 'BTCUSDT',
            'is_enabled' => true,
        ]);
        Symbol::query()->create([
            'exchange_id' => $okxExchange->id,
            'name' => 'BTCUSDT',
            'symbol' => 'BTCUSDT',
            'is_enabled' => true,
        ]);

        $options = app(SymbolService::class)->enabledOptions();
        $btcOptions = $options->where('value', 'BTCUSDT')->values();
        // Exactly one logical symbol, with all compatible exchanges retained.
        $this->assertCount(1, $btcOptions);
        $exchangeIdsForBtc = collect($btcOptions->first()['exchange_ids'])
            ->map(fn ($id) => (int) $id)
            ->sort()
            ->values()
            ->all();

        $this->assertSame(
            collect([$binanceExchange->id, $okxExchange->id])->sort()->values()->all(),
            $exchangeIdsForBtc
        );
    }

    public function test_enabled_names_falls_back_to_name_when_symbol_column_is_empty(): void
    {
        $exchange = $this->createExchange([
            'name' => 'Binance Futures',
        ]);

        Symbol::query()->create([
            'exchange_id' => $exchange->id,
            'name' => 'DOGEUSDT',
            'symbol' => null,
            'quantity_decimal' => 3,
            'quantity_min' => 0.001,
            'price_decimal' => 2,
            'is_enabled' => true,
        ]);

        $enabled = app(SymbolService::class)->enabledNames();

        $this->assertContains('DOGEUSDT', $enabled);
    }

    public function test_enabled_symbols_are_ordered_by_ranking_before_name(): void
    {
        $exchange = $this->createExchange([
            'name' => 'Binance Futures',
        ]);

        Symbol::query()->create([
            'exchange_id' => $exchange->id,
            'name' => 'SOLUSDT',
            'symbol' => 'SOLUSDT',
            'ranking' => 2,
            'is_enabled' => true,
        ]);

        Symbol::query()->create([
            'exchange_id' => $exchange->id,
            'name' => 'BTCUSDT',
            'symbol' => 'BTCUSDT',
            'ranking' => 1,
            'is_enabled' => true,
        ]);

        Symbol::query()->create([
            'exchange_id' => $exchange->id,
            'name' => 'ADAUSDT',
            'symbol' => 'ADAUSDT',
            'ranking' => null,
            'is_enabled' => true,
        ]);

        $symbols = app(SymbolService::class)
            ->enabledForExchange($exchange)
            ->pluck('symbol')
            ->all();

        $this->assertSame(['BTCUSDT', 'SOLUSDT', 'ADAUSDT'], $symbols);
    }

    public function test_ensure_exchange_defaults_seeds_missing_symbols_for_target_exchange(): void
    {
        $binanceExchange = $this->createExchange([
            'name' => 'Binance Futures',
            'driver' => Exchange::DRIVER_BINANCE_FUTURES,
            'vendor' => Exchange::VENDOR_BINANCE,
            'market_type' => Exchange::MARKET_TYPE_FUTURES,
        ]);
        $bybitSpotExchange = $this->createExchange([
            'name' => 'Bybit Spot',
            'driver' => Exchange::DRIVER_BYBIT_SPOT,
            'vendor' => Exchange::VENDOR_BYBIT,
            'market_type' => Exchange::MARKET_TYPE_SPOT,
        ]);

        Symbol::query()->create([
            'exchange_id' => $binanceExchange->id,
            'name' => 'BTCUSDT',
            'symbol' => 'BTCUSDT',
            'is_enabled' => true,
        ]);

        $service = app(SymbolService::class);
        $service->ensureExchangeDefaults($bybitSpotExchange);

        $bybitSymbols = Symbol::query()
            ->where('exchange_id', $bybitSpotExchange->id)
            ->pluck('symbol')
            ->map(fn ($symbol) => strtoupper(trim((string) $symbol)))
            ->values()
            ->all();

        $this->assertContains('BTCUSDT', $bybitSymbols);
        $this->assertContains('ETHUSDT', $bybitSymbols);
        $this->assertContains('SOLUSDT', $bybitSymbols);
    }
}
