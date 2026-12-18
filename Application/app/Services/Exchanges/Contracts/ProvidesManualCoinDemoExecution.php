<?php

namespace App\Services\Exchanges\Contracts;

interface ProvidesManualCoinDemoExecution
{
    public function manualCoinDemoExecution(): ManualCoinDemoClient;
}
