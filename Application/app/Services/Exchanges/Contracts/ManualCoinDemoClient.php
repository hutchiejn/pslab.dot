<?php

namespace App\Services\Exchanges\Contracts;

use App\Models\BotManualCoinExecutionAttempt;
use App\Models\ExchangeApiKey;

interface ManualCoinDemoClient
{
    public function baseUrl(): string;
    /** Bounded authenticated configuration reads for a single saved USDT symbol. */
    public function configurationCompatibility(ExchangeApiKey $account, string $symbol, string $leverage): array;
    /** Fresh authenticated permissions/configuration/exposure and uncached market rules. */
    public function certify(ExchangeApiKey $account, BotManualCoinExecutionAttempt $attempt, array $permittedPending = []): array;

    /** Authenticated order, complete bounded fill history, and independent exposure. */
    public function evidence(ExchangeApiKey $account, BotManualCoinExecutionAttempt $attempt): array;

    public function funding(ExchangeApiKey $account, string $symbol, int $startMs, int $endMs): array;
}
