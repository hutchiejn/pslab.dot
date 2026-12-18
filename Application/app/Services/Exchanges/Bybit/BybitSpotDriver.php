<?php

namespace App\Services\Exchanges\Bybit;

use App\Models\Exchange;
use App\Services\Exchanges\Contracts\ExchangeAdapter;
use App\Services\Exchanges\Contracts\ExchangeDriver;

class BybitSpotDriver implements ExchangeDriver
{
    public function __construct(private ExchangeAdapter $adapter)
    {
    }

    public function key(): string
    {
        return Exchange::DRIVER_BYBIT_SPOT;
    }

    public function vendor(): string
    {
        return Exchange::VENDOR_BYBIT;
    }

    public function marketType(): string
    {
        return Exchange::MARKET_TYPE_SPOT;
    }

    public function label(): string
    {
        return 'Bybit Spot';
    }

    public function adapter(): ExchangeAdapter
    {
        return $this->adapter;
    }
}
