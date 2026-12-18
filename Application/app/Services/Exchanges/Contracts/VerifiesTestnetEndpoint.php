<?php

namespace App\Services\Exchanges\Contracts;

use App\Models\ExchangeApiKey;

interface VerifiesTestnetEndpoint
{
    public function assertTestnetEndpoint(ExchangeApiKey $account): void;
}
