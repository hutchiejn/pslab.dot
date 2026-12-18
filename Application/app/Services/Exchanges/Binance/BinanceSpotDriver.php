<?php

namespace App\Services\Exchanges\Binance;

use App\Models\Exchange;
use App\Services\Exchanges\Contracts\ExchangeAdapter;
use App\Services\Exchanges\Contracts\ExchangeDriver;

class BinanceSpotDriver implements ExchangeDriver
{
    public function __construct(private ExchangeAdapter $adapter)
    {
    }

    public function key(): string
    {
        return Exchange::DRIVER_BINANCE_SPOT;
    }

    public function vendor(): string
    {
        return Exchange::VENDOR_BINANCE;
    }

    public function marketType(): string
    {
        return Exchange::MARKET_TYPE_SPOT;
    }

    public function label(): string
    {
        return 'Binance Spot';
    }

    public function adapter(): ExchangeAdapter
    {
        return $this->adapter;
    }
}
