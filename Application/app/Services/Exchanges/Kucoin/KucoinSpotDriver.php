<?php

namespace App\Services\Exchanges\Kucoin;

use App\Models\Exchange;
use App\Services\Exchanges\Contracts\ExchangeAdapter;
use App\Services\Exchanges\Contracts\ExchangeDriver;

class KucoinSpotDriver implements ExchangeDriver
{
    public function __construct(
        private ExchangeAdapter $adapter
    ) {
    }

    public function key(): string
    {
        return Exchange::DRIVER_KUCOIN_SPOT;
    }

    public function vendor(): string
    {
        return Exchange::VENDOR_KUCOIN;
    }

    public function marketType(): string
    {
        return Exchange::MARKET_TYPE_SPOT;
    }

    public function label(): string
    {
        return 'KuCoin Spot';
    }

    public function adapter(): ExchangeAdapter
    {
        return $this->adapter;
    }
}

