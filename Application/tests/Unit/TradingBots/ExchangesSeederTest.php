<?php

namespace Tests\Unit\TradingBots;

use App\Models\Exchange;
use Database\Seeders\ExchangesSeeder;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

class ExchangesSeederTest extends TestCase
{
    use UsesMinimalTradingBotSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bootMinimalTradingBotSchema();
    }

    public function test_seeder_contains_only_supported_exchange_drivers(): void
    {
        $this->seed(ExchangesSeeder::class);

        $this->assertSame(
            ['Binance Futures', 'Binance Spot', 'Bybit Futures', 'Bybit Spot', 'Bitget Futures', 'Bitget Spot', 'KuCoin Futures', 'KuCoin Spot', 'OKX Futures', 'OKX Spot'],
            Exchange::query()->orderBy('id')->pluck('name')->all()
        );

        $this->assertDatabaseHas('exchanges', [
            'name' => 'Binance Futures',
            'driver' => Exchange::DRIVER_BINANCE_FUTURES,
            'vendor' => Exchange::VENDOR_BINANCE,
            'market_type' => Exchange::MARKET_TYPE_FUTURES,
            'is_visible' => true,
        ]);
        $this->assertDatabaseHas('exchanges', [
            'name' => 'Binance Spot',
            'driver' => Exchange::DRIVER_BINANCE_SPOT,
            'vendor' => Exchange::VENDOR_BINANCE,
            'market_type' => Exchange::MARKET_TYPE_SPOT,
            'is_visible' => true,
        ]);
        $this->assertDatabaseHas('exchanges', [
            'name' => 'Bybit Futures',
            'driver' => Exchange::DRIVER_BYBIT_FUTURES,
            'vendor' => Exchange::VENDOR_BYBIT,
            'market_type' => Exchange::MARKET_TYPE_FUTURES,
            'is_visible' => true,
        ]);
        $this->assertDatabaseHas('exchanges', [
            'name' => 'Bybit Spot',
            'driver' => Exchange::DRIVER_BYBIT_SPOT,
            'vendor' => Exchange::VENDOR_BYBIT,
            'market_type' => Exchange::MARKET_TYPE_SPOT,
            'is_visible' => true,
        ]);
        $this->assertDatabaseHas('exchanges', [
            'name' => 'Bitget Futures',
            'driver' => Exchange::DRIVER_BITGET_FUTURES,
            'vendor' => Exchange::VENDOR_BITGET,
            'market_type' => Exchange::MARKET_TYPE_FUTURES,
            'is_visible' => true,
        ]);
        $this->assertDatabaseHas('exchanges', [
            'name' => 'Bitget Spot',
            'driver' => Exchange::DRIVER_BITGET_SPOT,
            'vendor' => Exchange::VENDOR_BITGET,
            'market_type' => Exchange::MARKET_TYPE_SPOT,
            'is_visible' => true,
        ]);
        $this->assertDatabaseHas('exchanges', [
            'name' => 'KuCoin Futures',
            'driver' => Exchange::DRIVER_KUCOIN_FUTURES,
            'vendor' => Exchange::VENDOR_KUCOIN,
            'market_type' => Exchange::MARKET_TYPE_FUTURES,
            'is_visible' => true,
        ]);
        $this->assertDatabaseHas('exchanges', [
            'name' => 'KuCoin Spot',
            'driver' => Exchange::DRIVER_KUCOIN_SPOT,
            'vendor' => Exchange::VENDOR_KUCOIN,
            'market_type' => Exchange::MARKET_TYPE_SPOT,
            'is_visible' => true,
        ]);
        $this->assertDatabaseHas('exchanges', [
            'name' => 'OKX Futures',
            'driver' => Exchange::DRIVER_OKX_FUTURES,
            'vendor' => Exchange::VENDOR_OKX,
            'market_type' => Exchange::MARKET_TYPE_FUTURES,
            'is_visible' => true,
        ]);
        $this->assertDatabaseHas('exchanges', [
            'name' => 'OKX Spot',
            'driver' => Exchange::DRIVER_OKX_SPOT,
            'vendor' => Exchange::VENDOR_OKX,
            'market_type' => Exchange::MARKET_TYPE_SPOT,
            'is_visible' => true,
        ]);
    }

    public function test_seeder_preserves_admin_updated_exchange_logo(): void
    {
        $this->seed(ExchangesSeeder::class);

        Exchange::query()
            ->where('name', 'Bybit Futures')
            ->update([
                'description' => 'Old description',
                'logo_url' => 'https://cdn.example.test/custom-bybit.png',
            ]);

        $this->seed(ExchangesSeeder::class);

        $exchange = Exchange::query()->where('name', 'Bybit Futures')->firstOrFail();

        $this->assertSame('https://cdn.example.test/custom-bybit.png', $exchange->logo_url);
        $this->assertSame('Bybit USDT Perpetual Futures', $exchange->description);
    }
}
