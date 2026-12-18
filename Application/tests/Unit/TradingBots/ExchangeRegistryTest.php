<?php

namespace Tests\Unit\TradingBots;

use App\Models\Exchange;
use App\Services\Exchanges\Bitget\Adapters\BitgetFuturesAdapter;
use App\Services\Exchanges\Bitget\Adapters\BitgetSpotAdapter;
use App\Services\Exchanges\Bitget\BitgetFuturesDriver;
use App\Services\Exchanges\Bitget\BitgetSpotDriver;
use App\Services\Exchanges\Binance\Adapters\BinanceFuturesAdapter;
use App\Services\Exchanges\Binance\Adapters\BinanceSpotAdapter;
use App\Services\Exchanges\Binance\BinanceFuturesDriver;
use App\Services\Exchanges\Binance\BinanceSpotDriver;
use App\Services\Exchanges\Bybit\Adapters\BybitFuturesAdapter;
use App\Services\Exchanges\Bybit\Adapters\BybitSpotAdapter;
use App\Services\Exchanges\Bybit\BybitFuturesDriver;
use App\Services\Exchanges\Bybit\BybitSpotDriver;
use App\Services\Exchanges\Kucoin\Adapters\KucoinFuturesAdapter;
use App\Services\Exchanges\Kucoin\KucoinFuturesDriver;
use App\Services\Exchanges\Okx\Adapters\OkxFuturesAdapter;
use App\Services\Exchanges\Okx\Adapters\OkxSpotAdapter;
use App\Services\Exchanges\Okx\OkxFuturesDriver;
use App\Services\Exchanges\Okx\OkxSpotDriver;
use App\Services\Exchanges\ExchangeRegistry;
use InvalidArgumentException;
use Mockery;
use PHPUnit\Framework\TestCase;

class ExchangeRegistryTest extends TestCase
{
    protected function tearDown(): void
    {
        Mockery::close();

        parent::tearDown();
    }

    public function test_registry_resolves_driver_keys_to_adapters(): void
    {
        $spotAdapter = Mockery::mock(BinanceSpotAdapter::class);
        $registry = new ExchangeRegistry([
            new BinanceSpotDriver($spotAdapter),
        ]);

        $this->assertTrue($registry->has(Exchange::DRIVER_BINANCE_SPOT));
        $this->assertSame($spotAdapter, $registry->adapter(Exchange::DRIVER_BINANCE_SPOT));
    }

    public function test_registry_resolves_bybit_futures_driver_key_to_adapter(): void
    {
        $adapter = Mockery::mock(BybitFuturesAdapter::class);
        $registry = new ExchangeRegistry([
            new BybitFuturesDriver($adapter),
        ]);

        $this->assertTrue($registry->has(Exchange::DRIVER_BYBIT_FUTURES));
        $this->assertSame($adapter, $registry->adapter(Exchange::DRIVER_BYBIT_FUTURES));
    }

    public function test_registry_resolves_bybit_spot_driver_key_to_adapter(): void
    {
        $adapter = Mockery::mock(BybitSpotAdapter::class);
        $registry = new ExchangeRegistry([
            new BybitSpotDriver($adapter),
        ]);

        $this->assertTrue($registry->has(Exchange::DRIVER_BYBIT_SPOT));
        $this->assertSame($adapter, $registry->adapter(Exchange::DRIVER_BYBIT_SPOT));
    }

    public function test_registry_resolves_kucoin_futures_driver_key_to_adapter(): void
    {
        $adapter = Mockery::mock(KucoinFuturesAdapter::class);
        $registry = new ExchangeRegistry([
            new KucoinFuturesDriver($adapter),
        ]);

        $this->assertTrue($registry->has(Exchange::DRIVER_KUCOIN_FUTURES));
        $this->assertSame($adapter, $registry->adapter(Exchange::DRIVER_KUCOIN_FUTURES));
    }

    public function test_registry_resolves_bitget_futures_driver_key_to_adapter(): void
    {
        $adapter = Mockery::mock(BitgetFuturesAdapter::class);
        $registry = new ExchangeRegistry([
            new BitgetFuturesDriver($adapter),
        ]);

        $this->assertTrue($registry->has(Exchange::DRIVER_BITGET_FUTURES));
        $this->assertSame($adapter, $registry->adapter(Exchange::DRIVER_BITGET_FUTURES));
    }

    public function test_registry_resolves_bitget_spot_driver_key_to_adapter(): void
    {
        $adapter = Mockery::mock(BitgetSpotAdapter::class);
        $registry = new ExchangeRegistry([
            new BitgetSpotDriver($adapter),
        ]);

        $this->assertTrue($registry->has(Exchange::DRIVER_BITGET_SPOT));
        $this->assertSame($adapter, $registry->adapter(Exchange::DRIVER_BITGET_SPOT));
    }

    public function test_registry_resolves_okx_futures_driver_key_to_adapter(): void
    {
        $adapter = Mockery::mock(OkxFuturesAdapter::class);
        $registry = new ExchangeRegistry([
            new OkxFuturesDriver($adapter),
        ]);

        $this->assertTrue($registry->has(Exchange::DRIVER_OKX_FUTURES));
        $this->assertSame($adapter, $registry->adapter(Exchange::DRIVER_OKX_FUTURES));
    }

    public function test_registry_resolves_okx_spot_driver_key_to_adapter(): void
    {
        $adapter = Mockery::mock(OkxSpotAdapter::class);
        $registry = new ExchangeRegistry([
            new OkxSpotDriver($adapter),
        ]);

        $this->assertTrue($registry->has(Exchange::DRIVER_OKX_SPOT));
        $this->assertSame($adapter, $registry->adapter(Exchange::DRIVER_OKX_SPOT));
    }

    public function test_registry_rejects_unknown_driver_keys(): void
    {
        $registry = new ExchangeRegistry([
            new BinanceFuturesDriver(Mockery::mock(BinanceFuturesAdapter::class)),
        ]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unsupported exchange driver [bybit].');

        $registry->adapter('bybit');
    }
}
