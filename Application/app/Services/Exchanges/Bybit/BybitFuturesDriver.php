<?php

namespace App\Services\Exchanges\Bybit;

use App\Models\Exchange;
use App\Services\Exchanges\Contracts\ExchangeAdapter;
use App\Services\Exchanges\Contracts\ExchangeDriver;

class BybitFuturesDriver implements ExchangeDriver
{
    public function __construct(private ExchangeAdapter $adapter)
    {
    }

    public function key(): string
    {
        return Exchange::DRIVER_BYBIT_FUTURES;
    }

    public function vendor(): string
    {
        return Exchange::VENDOR_BYBIT;
    }

    public function marketType(): string
    {
        return Exchange::MARKET_TYPE_FUTURES;
    }

    public function label(): string
    {
        return 'Bybit Futures';
    }

    public function adapter(): ExchangeAdapter
    {
        return $this->adapter;
    }
}
