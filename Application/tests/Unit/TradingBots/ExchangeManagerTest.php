<?php

namespace Tests\Unit\TradingBots;

use App\Models\Exchange;
use App\Models\ExchangeApiKey;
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
use App\Services\Exchanges\Kucoin\Adapters\KucoinSpotAdapter;
use App\Services\Exchanges\Kucoin\KucoinFuturesDriver;
use App\Services\Exchanges\Kucoin\KucoinSpotDriver;
use App\Services\Exchanges\Okx\Adapters\OkxFuturesAdapter;
use App\Services\Exchanges\Okx\Adapters\OkxSpotAdapter;
use App\Services\Exchanges\Okx\OkxFuturesDriver;
use App\Services\Exchanges\Okx\OkxSpotDriver;
use App\Services\Exchanges\ExchangeManager;
use App\Services\Exchanges\ExchangeRegistry;
use InvalidArgumentException;
use Mockery;
use PHPUnit\Framework\TestCase;

class ExchangeManagerTest extends TestCase
{
    protected function tearDown(): void
    {
        Mockery::close();

        parent::tearDown();
    }

    public function test_for_account_resolves_binance_spot_accounts_to_the_spot_adapter(): void
    {
        $spotAdapter = Mockery::mock(BinanceSpotAdapter::class);
        $manager = $this->managerWithAdapters(
            Mockery::mock(BinanceFuturesAdapter::class),
            $spotAdapter
        );

        $account = new ExchangeApiKey();
        $account->setRelation('exchange', new Exchange([
            'name' => 'Binance Spot',
        ]));

        $this->assertSame($spotAdapter, $manager->forAccount($account));
    }

    public function test_for_account_prefers_explicit_driver_metadata_over_display_name(): void
    {
        $spotAdapter = Mockery::mock(BinanceSpotAdapter::class);
        $manager = $this->managerWithAdapters(
            Mockery::mock(BinanceFuturesAdapter::class),
            $spotAdapter
        );

        $account = new ExchangeApiKey();
        $account->setRelation('exchange', new Exchange([
            'name' => 'Primary Demo Account',
            'driver' => 'binance_spot',
            'vendor' => 'binance',
            'market_type' => 'spot',
        ]));

        $this->assertSame($spotAdapter, $manager->forAccount($account));
    }

    public function test_for_account_resolves_binance_futures_and_legacy_binance_accounts_to_the_futures_adapter(): void
    {
        $futuresAdapter = Mockery::mock(BinanceFuturesAdapter::class);
        $manager = $this->managerWithAdapters(
            $futuresAdapter,
            Mockery::mock(BinanceSpotAdapter::class)
        );

        foreach (['Binance Futures', 'Binance USD-M Futures', 'Binance'] as $exchangeName) {
            $account = new ExchangeApiKey();
            $account->setRelation('exchange', new Exchange([
                'name' => $exchangeName,
            ]));

            $this->assertSame($futuresAdapter, $manager->forAccount($account));
        }
    }

    public function test_driver_rejects_unsupported_exchange_names(): void
    {
        $manager = $this->managerWithAdapters(
            Mockery::mock(BinanceFuturesAdapter::class),
            Mockery::mock(BinanceSpotAdapter::class)
        );

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unsupported exchange [kraken].');

        $manager->driver('kraken');
    }

    public function test_manager_resolves_adapters_from_exchange_registry(): void
    {
        $spotAdapter = Mockery::mock(BinanceSpotAdapter::class);
        $registry = new ExchangeRegistry([
            new BinanceFuturesDriver(Mockery::mock(BinanceFuturesAdapter::class)),
            new BinanceSpotDriver($spotAdapter),
        ]);
        $manager = new ExchangeManager($registry);

        $account = new ExchangeApiKey();
        $account->setRelation('exchange', new Exchange([
            'name' => 'Display Name Can Change',
            'driver' => 'binance_spot',
            'vendor' => 'binance',
            'market_type' => 'spot',
        ]));

        $this->assertSame($spotAdapter, $manager->forAccount($account));
    }

    public function test_for_account_resolves_bybit_futures_accounts_from_driver_metadata(): void
    {
        $bybitAdapter = Mockery::mock(BybitFuturesAdapter::class);
        $registry = new ExchangeRegistry([
            new BinanceFuturesDriver(Mockery::mock(BinanceFuturesAdapter::class)),
            new BinanceSpotDriver(Mockery::mock(BinanceSpotAdapter::class)),
            new BybitFuturesDriver($bybitAdapter),
        ]);
        $manager = new ExchangeManager($registry);

        $account = new ExchangeApiKey();
        $account->setRelation('exchange', new Exchange([
            'name' => 'Bybit Futures',
            'driver' => Exchange::DRIVER_BYBIT_FUTURES,
            'vendor' => Exchange::VENDOR_BYBIT,
            'market_type' => Exchange::MARKET_TYPE_FUTURES,
        ]));

        $this->assertSame($bybitAdapter, $manager->forAccount($account));
    }

    public function test_driver_resolves_bybit_futures_aliases(): void
    {
        $bybitAdapter = Mockery::mock(BybitFuturesAdapter::class);
        $manager = new ExchangeManager(new ExchangeRegistry([
            new BinanceFuturesDriver(Mockery::mock(BinanceFuturesAdapter::class)),
            new BinanceSpotDriver(Mockery::mock(BinanceSpotAdapter::class)),
            new BybitFuturesDriver($bybitAdapter),
        ]));

        $this->assertSame($bybitAdapter, $manager->driver('bybit'));
        $this->assertSame($bybitAdapter, $manager->driverForTradingType('bybit', 'futures'));
    }

    public function test_for_account_resolves_bybit_spot_accounts_from_driver_metadata(): void
    {
        $bybitSpotAdapter = Mockery::mock(BybitSpotAdapter::class);
        $registry = new ExchangeRegistry([
            new BinanceFuturesDriver(Mockery::mock(BinanceFuturesAdapter::class)),
            new BinanceSpotDriver(Mockery::mock(BinanceSpotAdapter::class)),
            new BybitFuturesDriver(Mockery::mock(BybitFuturesAdapter::class)),
            new BybitSpotDriver($bybitSpotAdapter),
        ]);
        $manager = new ExchangeManager($registry);

        $account = new ExchangeApiKey();
        $account->setRelation('exchange', new Exchange([
            'name' => 'Bybit Spot',
            'driver' => Exchange::DRIVER_BYBIT_SPOT,
            'vendor' => Exchange::VENDOR_BYBIT,
            'market_type' => Exchange::MARKET_TYPE_SPOT,
        ]));

        $this->assertSame($bybitSpotAdapter, $manager->forAccount($account));
    }

    public function test_driver_resolves_bybit_spot_aliases_without_falling_back_to_binance_spot(): void
    {
        $bybitSpotAdapter = Mockery::mock(BybitSpotAdapter::class);
        $manager = new ExchangeManager(new ExchangeRegistry([
            new BinanceFuturesDriver(Mockery::mock(BinanceFuturesAdapter::class)),
            new BinanceSpotDriver(Mockery::mock(BinanceSpotAdapter::class)),
            new BybitFuturesDriver(Mockery::mock(BybitFuturesAdapter::class)),
            new BybitSpotDriver($bybitSpotAdapter),
        ]));

        $this->assertSame($bybitSpotAdapter, $manager->driver('bybit spot'));
        $this->assertSame($bybitSpotAdapter, $manager->driverForTradingType('bybit', 'spot'));
        $this->assertSame($bybitSpotAdapter, $manager->driverForExchangeName('Bybit Spot'));
    }

    public function test_for_account_resolves_kucoin_futures_accounts_from_driver_metadata(): void
    {
        $adapter = Mockery::mock(KucoinFuturesAdapter::class);
        $manager = new ExchangeManager(new ExchangeRegistry([
            new BinanceFuturesDriver(Mockery::mock(BinanceFuturesAdapter::class)),
            new BinanceSpotDriver(Mockery::mock(BinanceSpotAdapter::class)),
            new KucoinFuturesDriver($adapter),
        ]));

        $account = new ExchangeApiKey();
        $account->setRelation('exchange', new Exchange([
            'name' => 'KuCoin Futures',
            'driver' => Exchange::DRIVER_KUCOIN_FUTURES,
            'vendor' => Exchange::VENDOR_KUCOIN,
            'market_type' => Exchange::MARKET_TYPE_FUTURES,
        ]));

        $this->assertSame($adapter, $manager->forAccount($account));
    }

    public function test_for_account_resolves_kucoin_spot_accounts_from_driver_metadata(): void
    {
        $adapter = Mockery::mock(KucoinSpotAdapter::class);
        $manager = new ExchangeManager(new ExchangeRegistry([
            new BinanceFuturesDriver(Mockery::mock(BinanceFuturesAdapter::class)),
            new BinanceSpotDriver(Mockery::mock(BinanceSpotAdapter::class)),
            new KucoinSpotDriver($adapter),
        ]));

        $account = new ExchangeApiKey();
        $account->setRelation('exchange', new Exchange([
            'name' => 'KuCoin Spot',
            'driver' => Exchange::DRIVER_KUCOIN_SPOT,
            'vendor' => Exchange::VENDOR_KUCOIN,
            'market_type' => Exchange::MARKET_TYPE_SPOT,
        ]));

        $this->assertSame($adapter, $manager->forAccount($account));
    }

    public function test_driver_resolves_kucoin_aliases(): void
    {
        $futuresAdapter = Mockery::mock(KucoinFuturesAdapter::class);
        $spotAdapter = Mockery::mock(KucoinSpotAdapter::class);
        $manager = new ExchangeManager(new ExchangeRegistry([
            new BinanceFuturesDriver(Mockery::mock(BinanceFuturesAdapter::class)),
            new BinanceSpotDriver(Mockery::mock(BinanceSpotAdapter::class)),
            new KucoinFuturesDriver($futuresAdapter),
            new KucoinSpotDriver($spotAdapter),
        ]));

        $this->assertSame($futuresAdapter, $manager->driver('kucoin'));
        $this->assertSame($futuresAdapter, $manager->driverForTradingType('kucoin', 'futures'));
        $this->assertSame($spotAdapter, $manager->driver('kucoin spot'));
        $this->assertSame($spotAdapter, $manager->driverForTradingType('kucoin', 'spot'));
        $this->assertSame($spotAdapter, $manager->driverForExchangeName('KuCoin Spot'));
    }

    public function test_for_account_resolves_bitget_futures_accounts_from_driver_metadata(): void
    {
        $adapter = Mockery::mock(BitgetFuturesAdapter::class);
        $manager = new ExchangeManager(new ExchangeRegistry([
            new BinanceFuturesDriver(Mockery::mock(BinanceFuturesAdapter::class)),
            new BinanceSpotDriver(Mockery::mock(BinanceSpotAdapter::class)),
            new BitgetFuturesDriver($adapter),
        ]));

        $account = new ExchangeApiKey();
        $account->setRelation('exchange', new Exchange([
            'name' => 'Bitget Futures',
            'driver' => Exchange::DRIVER_BITGET_FUTURES,
            'vendor' => Exchange::VENDOR_BITGET,
            'market_type' => Exchange::MARKET_TYPE_FUTURES,
        ]));

        $this->assertSame($adapter, $manager->forAccount($account));
    }

    public function test_for_account_resolves_bitget_spot_accounts_from_driver_metadata(): void
    {
        $adapter = Mockery::mock(BitgetSpotAdapter::class);
        $manager = new ExchangeManager(new ExchangeRegistry([
            new BinanceFuturesDriver(Mockery::mock(BinanceFuturesAdapter::class)),
            new BinanceSpotDriver(Mockery::mock(BinanceSpotAdapter::class)),
            new BitgetSpotDriver($adapter),
        ]));

        $account = new ExchangeApiKey();
        $account->setRelation('exchange', new Exchange([
            'name' => 'Bitget Spot',
            'driver' => Exchange::DRIVER_BITGET_SPOT,
            'vendor' => Exchange::VENDOR_BITGET,
            'market_type' => Exchange::MARKET_TYPE_SPOT,
        ]));

        $this->assertSame($adapter, $manager->forAccount($account));
    }

    public function test_driver_resolves_bitget_aliases(): void
    {
        $futuresAdapter = Mockery::mock(BitgetFuturesAdapter::class);
        $spotAdapter = Mockery::mock(BitgetSpotAdapter::class);
        $manager = new ExchangeManager(new ExchangeRegistry([
            new BinanceFuturesDriver(Mockery::mock(BinanceFuturesAdapter::class)),
            new BinanceSpotDriver(Mockery::mock(BinanceSpotAdapter::class)),
            new BitgetFuturesDriver($futuresAdapter),
            new BitgetSpotDriver($spotAdapter),
        ]));

        $this->assertSame($futuresAdapter, $manager->driver('bitget'));
        $this->assertSame($futuresAdapter, $manager->driverForTradingType('bitget', 'futures'));
        $this->assertSame($spotAdapter, $manager->driver('bitget spot'));
        $this->assertSame($spotAdapter, $manager->driverForTradingType('bitget', 'spot'));
        $this->assertSame($spotAdapter, $manager->driverForExchangeName('Bitget Spot'));
    }

    public function test_for_account_resolves_okx_futures_accounts_from_driver_metadata(): void
    {
        $adapter = Mockery::mock(OkxFuturesAdapter::class);
        $manager = new ExchangeManager(new ExchangeRegistry([
            new BinanceFuturesDriver(Mockery::mock(BinanceFuturesAdapter::class)),
            new BinanceSpotDriver(Mockery::mock(BinanceSpotAdapter::class)),
            new OkxFuturesDriver($adapter),
        ]));

        $account = new ExchangeApiKey();
        $account->setRelation('exchange', new Exchange([
            'name' => 'OKX Futures',
            'driver' => Exchange::DRIVER_OKX_FUTURES,
            'vendor' => Exchange::VENDOR_OKX,
            'market_type' => Exchange::MARKET_TYPE_FUTURES,
        ]));

        $this->assertSame($adapter, $manager->forAccount($account));
    }

    public function test_driver_resolves_okx_spot_aliases(): void
    {
        $futuresAdapter = Mockery::mock(OkxFuturesAdapter::class);
        $spotAdapter = Mockery::mock(OkxSpotAdapter::class);
        $manager = new ExchangeManager(new ExchangeRegistry([
            new BinanceFuturesDriver(Mockery::mock(BinanceFuturesAdapter::class)),
            new BinanceSpotDriver(Mockery::mock(BinanceSpotAdapter::class)),
            new OkxFuturesDriver($futuresAdapter),
            new OkxSpotDriver($spotAdapter),
        ]));

        $this->assertSame($futuresAdapter, $manager->driver('okx'));
        $this->assertSame($futuresAdapter, $manager->driverForTradingType('okx', 'futures'));
        $this->assertSame($spotAdapter, $manager->driver('okx spot'));
        $this->assertSame($spotAdapter, $manager->driverForTradingType('okx', 'spot'));
        $this->assertSame($spotAdapter, $manager->driverForExchangeName('OKX Spot'));
    }

    protected function managerWithAdapters(
        BinanceFuturesAdapter $futuresAdapter,
        BinanceSpotAdapter $spotAdapter
    ): ExchangeManager {
        return new ExchangeManager(new ExchangeRegistry([
            new BinanceFuturesDriver($futuresAdapter),
            new BinanceSpotDriver($spotAdapter),
        ]));
    }
}
