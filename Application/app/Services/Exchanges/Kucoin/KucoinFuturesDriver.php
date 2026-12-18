<?php

namespace App\Services\Exchanges\Kucoin;

use App\Models\Exchange;
use App\Services\Exchanges\Contracts\ExchangeAdapter;
use App\Services\Exchanges\Contracts\ExchangeDriver;

class KucoinFuturesDriver implements ExchangeDriver
{
    public function __construct(
        private ExchangeAdapter $adapter
    ) {
    }

    public function key(): string
    {
        return Exchange::DRIVER_KUCOIN_FUTURES;
    }

    public function vendor(): string
    {
        return Exchange::VENDOR_KUCOIN;
    }

    public function marketType(): string
    {
        return Exchange::MARKET_TYPE_FUTURES;
    }

    public function label(): string
    {
        return 'KuCoin Futures';
    }

    public function adapter(): ExchangeAdapter
    {
        return $this->adapter;
    }
}

