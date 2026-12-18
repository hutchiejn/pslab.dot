<?php

namespace App\Providers;

use App\Services\Exchanges\Binance\Adapters\BinanceFuturesAdapter;
use App\Services\Exchanges\Binance\Adapters\BinanceSpotAdapter;
use App\Services\Exchanges\Binance\BinanceFuturesDriver;
use App\Services\Exchanges\Binance\BinanceSpotDriver;
use App\Services\Exchanges\Bybit\Adapters\BybitFuturesAdapter;
use App\Services\Exchanges\Bybit\Adapters\BybitSpotAdapter;
use App\Services\Exchanges\Bybit\BybitFuturesDriver;
use App\Services\Exchanges\Bybit\BybitSpotDriver;
use App\Services\Exchanges\Bitget\Adapters\BitgetFuturesAdapter;
use App\Services\Exchanges\Bitget\Adapters\BitgetSpotAdapter;
use App\Services\Exchanges\Bitget\BitgetFuturesDriver;
use App\Services\Exchanges\Bitget\BitgetSpotDriver;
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
use App\Services\Trading\Contracts\FileParserInterface;
use App\Services\Trading\Contracts\MetricsCalculatorInterface;
use App\Services\Trading\Contracts\TradeAnalyzerInterface;
use App\Services\Trading\ExcelFileParserService;
use App\Services\Trading\PerformanceMetricsCalculatorService;
use App\Services\Trading\ScriptClassifierService;
use App\Services\Trading\ScriptMetricsUpdater;
use App\Services\Trading\TradeAnalyzerService;
use Illuminate\Support\ServiceProvider;

class TradingServiceProvider extends ServiceProvider
{
    /**
     * Register services.
     *
     * @return void
     */
    public function register()
    {
        // Register Exchange Adapters and Manager
        $this->app->singleton(BinanceFuturesAdapter::class);
        $this->app->singleton(BinanceSpotAdapter::class);
        $this->app->singleton(BybitFuturesAdapter::class);
        $this->app->singleton(BybitSpotAdapter::class);
        $this->app->singleton(BitgetFuturesAdapter::class);
        $this->app->singleton(BitgetSpotAdapter::class);
        $this->app->singleton(KucoinFuturesAdapter::class);
        $this->app->singleton(KucoinSpotAdapter::class);
        $this->app->singleton(OkxFuturesAdapter::class);
        $this->app->singleton(OkxSpotAdapter::class);
        $this->app->singleton(BinanceFuturesDriver::class, function ($app) {
            return new BinanceFuturesDriver($app->make(BinanceFuturesAdapter::class));
        });
        $this->app->singleton(BinanceSpotDriver::class, function ($app) {
            return new BinanceSpotDriver($app->make(BinanceSpotAdapter::class));
        });
        $this->app->singleton(BybitFuturesDriver::class, function ($app) {
            return new BybitFuturesDriver($app->make(BybitFuturesAdapter::class));
        });
        $this->app->singleton(BybitSpotDriver::class, function ($app) {
            return new BybitSpotDriver($app->make(BybitSpotAdapter::class));
        });
        $this->app->singleton(BitgetFuturesDriver::class, function ($app) {
            return new BitgetFuturesDriver($app->make(BitgetFuturesAdapter::class));
        });
        $this->app->singleton(BitgetSpotDriver::class, function ($app) {
            return new BitgetSpotDriver($app->make(BitgetSpotAdapter::class));
        });
        $this->app->singleton(KucoinFuturesDriver::class, function ($app) {
            return new KucoinFuturesDriver($app->make(KucoinFuturesAdapter::class));
        });
        $this->app->singleton(KucoinSpotDriver::class, function ($app) {
            return new KucoinSpotDriver($app->make(KucoinSpotAdapter::class));
        });
        $this->app->singleton(OkxFuturesDriver::class, function ($app) {
            return new OkxFuturesDriver($app->make(OkxFuturesAdapter::class));
        });
        $this->app->singleton(OkxSpotDriver::class, function ($app) {
            return new OkxSpotDriver($app->make(OkxSpotAdapter::class));
        });
        $this->app->singleton(ExchangeRegistry::class, function ($app) {
            return new ExchangeRegistry([
                $app->make(BinanceFuturesDriver::class),
                $app->make(BinanceSpotDriver::class),
                $app->make(BybitFuturesDriver::class),
                $app->make(BybitSpotDriver::class),
                $app->make(BitgetFuturesDriver::class),
                $app->make(BitgetSpotDriver::class),
                $app->make(KucoinFuturesDriver::class),
                $app->make(KucoinSpotDriver::class),
                $app->make(OkxFuturesDriver::class),
                $app->make(OkxSpotDriver::class),
            ]);
        });
        $this->app->singleton(ExchangeManager::class, fn ($app) => new ExchangeManager(
            $app->make(ExchangeRegistry::class)
        ));

        // Register FileParserInterface binding
        $this->app->singleton(FileParserInterface::class, ExcelFileParserService::class);

        // Register MetricsCalculatorInterface binding
        $this->app->singleton(MetricsCalculatorInterface::class, PerformanceMetricsCalculatorService::class);

        // Register TradeAnalyzerInterface binding
        $this->app->singleton(TradeAnalyzerInterface::class, TradeAnalyzerService::class);
        
        // Register ScriptMetricsUpdater
        $this->app->singleton(ScriptMetricsUpdater::class, function ($app) {
            return new ScriptMetricsUpdater(
                $app->make(FileParserInterface::class),
                $app->make(MetricsCalculatorInterface::class),
                $app->make(ScriptClassifierService::class)
            );
        });
    }

    /**
     * Bootstrap services.
     *
     * @return void
     */
    public function boot()
    {
        //
    }
}
