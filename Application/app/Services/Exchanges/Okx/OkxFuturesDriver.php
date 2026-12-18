<?php

namespace App\Services\Exchanges\Okx;

use App\Models\Exchange;
use App\Services\Exchanges\Contracts\ExchangeAdapter;
use App\Services\Exchanges\Contracts\ExchangeDriver;

class OkxFuturesDriver implements ExchangeDriver
{
    public function __construct(
        private ExchangeAdapter $adapter
    ) {
    }

    public function key(): string
    {
        return Exchange::DRIVER_OKX_FUTURES;
    }

    public function vendor(): string
    {
        return Exchange::VENDOR_OKX;
    }

    public function marketType(): string
    {
        return Exchange::MARKET_TYPE_FUTURES;
    }

    public function label(): string
    {
        return 'OKX Futures';
    }

    public function adapter(): ExchangeAdapter
    {
        return $this->adapter;
    }
}

