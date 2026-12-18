<?php

namespace App\Services\Exchanges\Bitget;

use App\Models\Exchange;
use App\Services\Exchanges\Contracts\ExchangeAdapter;
use App\Services\Exchanges\Contracts\ExchangeDriver;

class BitgetFuturesDriver implements ExchangeDriver
{
    public function __construct(
        private ExchangeAdapter $adapter
    ) {
    }

    public function key(): string
    {
        return Exchange::DRIVER_BITGET_FUTURES;
    }

    public function vendor(): string
    {
        return Exchange::VENDOR_BITGET;
    }

    public function marketType(): string
    {
        return Exchange::MARKET_TYPE_FUTURES;
    }

    public function label(): string
    {
        return 'Bitget Futures';
    }

    public function adapter(): ExchangeAdapter
    {
        return $this->adapter;
    }
}

