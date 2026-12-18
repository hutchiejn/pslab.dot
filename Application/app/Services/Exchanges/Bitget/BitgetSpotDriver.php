<?php

namespace App\Services\Exchanges\Bitget;

use App\Models\Exchange;
use App\Services\Exchanges\Contracts\ExchangeAdapter;
use App\Services\Exchanges\Contracts\ExchangeDriver;

class BitgetSpotDriver implements ExchangeDriver
{
    public function __construct(
        private ExchangeAdapter $adapter
    ) {
    }

    public function key(): string
    {
        return Exchange::DRIVER_BITGET_SPOT;
    }

    public function vendor(): string
    {
        return Exchange::VENDOR_BITGET;
    }

    public function marketType(): string
    {
        return Exchange::MARKET_TYPE_SPOT;
    }

    public function label(): string
    {
        return 'Bitget Spot';
    }

    public function adapter(): ExchangeAdapter
    {
        return $this->adapter;
    }
}

