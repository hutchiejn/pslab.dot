<?php

namespace App\Services\Exchanges;

use App\Models\Exchange;
use App\Models\ExchangeApiKey;
use App\Services\Exchanges\Binance\Adapters\BinanceFuturesAdapter;
use App\Services\Exchanges\Binance\Adapters\BinanceSpotAdapter;
use App\Services\Exchanges\Binance\BinanceFuturesDriver;
use App\Services\Exchanges\Binance\BinanceSpotDriver;
use App\Services\Exchanges\Bybit\Adapters\BybitFuturesAdapter;
use App\Services\Exchanges\Bybit\Adapters\BybitSpotAdapter;
use App\Services\Exchanges\Bybit\BybitFuturesDriver;
use App\Services\Exchanges\Bybit\BybitSpotDriver;
use App\Services\Exchanges\Contracts\ExchangeAdapter;
use InvalidArgumentException;

class ExchangeManager
{
    private ExchangeRegistry $registry;

    public function __construct(
        ExchangeRegistry|BinanceFuturesAdapter $registryOrFuturesAdapter,
        ?BinanceSpotAdapter $binanceSpotAdapter = null
    ) {
        if ($registryOrFuturesAdapter instanceof ExchangeRegistry) {
            $this->registry = $registryOrFuturesAdapter;

            return;
        }

        if (!$binanceSpotAdapter instanceof BinanceSpotAdapter) {
            throw new InvalidArgumentException('Binance Spot adapter is required when constructing ExchangeManager without a registry.');
        }

        $this->registry = new ExchangeRegistry([
            new BinanceFuturesDriver($registryOrFuturesAdapter),
            new BinanceSpotDriver($binanceSpotAdapter),
        ]);
    }

    public function forAccount(ExchangeApiKey $account): ExchangeAdapter
    {
        $account->loadMissing('exchange');

        if ($account->exchange instanceof Exchange) {
            return $this->driverForExchange($account->exchange);
        }

        return $this->driverForExchangeName('Binance');
    }

    public function driverForTradingType(string $exchange, string $tradingType = 'futures'): ExchangeAdapter
    {
        $exchange = $this->normalizeExchange($exchange);
        $tradingType = strtolower(trim($tradingType));

        return match (true) {
            $exchange === 'binance' && $tradingType === 'spot' => $this->registry->adapter(Exchange::DRIVER_BINANCE_SPOT),
            $exchange === 'binance' => $this->registry->adapter(Exchange::DRIVER_BINANCE_FUTURES),
            $exchange === 'bybit' && $tradingType === 'spot' => $this->registry->adapter(Exchange::DRIVER_BYBIT_SPOT),
            $exchange === 'bybit' && $tradingType === 'futures' => $this->registry->adapter(Exchange::DRIVER_BYBIT_FUTURES),
            $exchange === 'bitget' && $tradingType === 'spot' => $this->registry->adapter(Exchange::DRIVER_BITGET_SPOT),
            $exchange === 'bitget' && $tradingType === 'futures' => $this->registry->adapter(Exchange::DRIVER_BITGET_FUTURES),
            $exchange === 'kucoin' && $tradingType === 'spot' => $this->registry->adapter(Exchange::DRIVER_KUCOIN_SPOT),
            $exchange === 'kucoin' && $tradingType === 'futures' => $this->registry->adapter(Exchange::DRIVER_KUCOIN_FUTURES),
            $exchange === 'okx' && $tradingType === 'spot' => $this->registry->adapter(Exchange::DRIVER_OKX_SPOT),
            $exchange === 'okx' && $tradingType === 'futures' => $this->registry->adapter(Exchange::DRIVER_OKX_FUTURES),
            default => throw new InvalidArgumentException("Unsupported exchange [{$exchange}] with trading type [{$tradingType}]."),
        };
    }

    /**
     * Get driver based on exchange name (for Binance Spot/Futures distinction).
     * Checks if exchange name contains "spot" (case-insensitive).
     */
    public function driverForExchangeName(string $exchangeName): ExchangeAdapter
    {
        $exchangeName = trim($exchangeName);

        if (stripos($exchangeName, 'bybit') !== false) {
            return stripos($exchangeName, 'spot') !== false
                ? $this->registry->adapter(Exchange::DRIVER_BYBIT_SPOT)
                : $this->registry->adapter(Exchange::DRIVER_BYBIT_FUTURES);
        }

        if (stripos($exchangeName, 'kucoin') !== false) {
            return stripos($exchangeName, 'spot') !== false
                ? $this->registry->adapter(Exchange::DRIVER_KUCOIN_SPOT)
                : $this->registry->adapter(Exchange::DRIVER_KUCOIN_FUTURES);
        }

        if (stripos($exchangeName, 'bitget') !== false) {
            return stripos($exchangeName, 'spot') !== false
                ? $this->registry->adapter(Exchange::DRIVER_BITGET_SPOT)
                : $this->registry->adapter(Exchange::DRIVER_BITGET_FUTURES);
        }

        if (stripos($exchangeName, 'okx') !== false) {
            return stripos($exchangeName, 'spot') !== false
                ? $this->registry->adapter(Exchange::DRIVER_OKX_SPOT)
                : $this->registry->adapter(Exchange::DRIVER_OKX_FUTURES);
        }

        if (stripos($exchangeName, 'spot') !== false) {
            return $this->registry->adapter(Exchange::DRIVER_BINANCE_SPOT);
        }

        return $this->registry->adapter(Exchange::DRIVER_BINANCE_FUTURES);
    }

    public function driverForExchange(Exchange $exchange): ExchangeAdapter
    {
        $driverKey = $exchange->driverKey();

        if ($driverKey !== null) {
            return $this->registry->adapter($driverKey);
        }

        return $this->driverForExchangeName($exchange->name);
    }

    public function driver(string $exchange): ExchangeAdapter
    {
        $normalized = $this->normalizeExchange($exchange);
        
        // Handle all Binance variants
        if ($normalized === 'binance' || stripos($exchange, 'binance') !== false) {
            // If it explicitly mentions Spot, use Spot adapter
            if ($normalized === Exchange::DRIVER_BINANCE_SPOT || stripos($exchange, 'spot') !== false) {
                return $this->registry->adapter(Exchange::DRIVER_BINANCE_SPOT);
            }
            // Default to Futures
            return $this->registry->adapter(Exchange::DRIVER_BINANCE_FUTURES);
        }

        if ($normalized === 'bybit' || stripos($exchange, 'bybit') !== false) {
            if ($normalized === Exchange::DRIVER_BYBIT_SPOT || stripos($exchange, 'spot') !== false) {
                return $this->registry->adapter(Exchange::DRIVER_BYBIT_SPOT);
            }

            return $this->registry->adapter(Exchange::DRIVER_BYBIT_FUTURES);
        }

        if ($normalized === 'kucoin' || stripos($exchange, 'kucoin') !== false) {
            if ($normalized === Exchange::DRIVER_KUCOIN_SPOT || stripos($exchange, 'spot') !== false) {
                return $this->registry->adapter(Exchange::DRIVER_KUCOIN_SPOT);
            }

            return $this->registry->adapter(Exchange::DRIVER_KUCOIN_FUTURES);
        }

        if ($normalized === 'bitget' || stripos($exchange, 'bitget') !== false) {
            if ($normalized === Exchange::DRIVER_BITGET_SPOT || stripos($exchange, 'spot') !== false) {
                return $this->registry->adapter(Exchange::DRIVER_BITGET_SPOT);
            }

            return $this->registry->adapter(Exchange::DRIVER_BITGET_FUTURES);
        }

        if ($normalized === 'okx' || stripos($exchange, 'okx') !== false) {
            if ($normalized === Exchange::DRIVER_OKX_SPOT || stripos($exchange, 'spot') !== false) {
                return $this->registry->adapter(Exchange::DRIVER_OKX_SPOT);
            }

            return $this->registry->adapter(Exchange::DRIVER_OKX_FUTURES);
        }
        
        throw new InvalidArgumentException("Unsupported exchange [{$exchange}].");
    }

    protected function normalizeExchange(string $exchange): string
    {
        return match (strtolower(trim($exchange))) {
            'binance',
            'binance futures',
            'binance usd-m futures',
            'binance usdm futures',
            'binance usd-m',
            'binance usdm',
            Exchange::DRIVER_BINANCE_FUTURES => 'binance',
            Exchange::DRIVER_BINANCE_SPOT => Exchange::DRIVER_BINANCE_SPOT,
            'bybit',
            'bybit futures',
            'bybit usdt perpetual',
            'bybit linear',
            Exchange::DRIVER_BYBIT_FUTURES => 'bybit',
            'bybit spot',
            Exchange::DRIVER_BYBIT_SPOT => Exchange::DRIVER_BYBIT_SPOT,
            'kucoin',
            'kucoin futures',
            'kucoin perpetual',
            Exchange::DRIVER_KUCOIN_FUTURES => 'kucoin',
            'kucoin spot',
            Exchange::DRIVER_KUCOIN_SPOT => Exchange::DRIVER_KUCOIN_SPOT,
            'bitget',
            'bitget futures',
            Exchange::DRIVER_BITGET_FUTURES => 'bitget',
            'bitget spot',
            Exchange::DRIVER_BITGET_SPOT => Exchange::DRIVER_BITGET_SPOT,
            'okx',
            'okx futures',
            'okx swap',
            Exchange::DRIVER_OKX_FUTURES => 'okx',
            'okx spot',
            Exchange::DRIVER_OKX_SPOT => Exchange::DRIVER_OKX_SPOT,
            default => strtolower(trim($exchange)),
        };
    }
}
