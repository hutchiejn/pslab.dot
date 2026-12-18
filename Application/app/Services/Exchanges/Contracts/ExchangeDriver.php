<?php

namespace App\Services\Exchanges\Contracts;

interface ExchangeDriver
{
    public function key(): string;

    public function vendor(): string;

    public function marketType(): string;

    public function label(): string;

    public function adapter(): ExchangeAdapter;
}
