<?php

namespace App\Services\Exchanges\Contracts;

use App\Models\ExchangeApiKey;

interface ExchangeAdapter
{
    public function testConnection(ExchangeApiKey $account): array;

    public function symbols(string $mode = 'testnet'): array;

    public function symbolInfo(string $symbol, string $mode = 'testnet'): array;

    public function latestPrice(string $symbol, string $mode = 'testnet'): string;

    public function changeLeverage(ExchangeApiKey $account, string $symbol, int $leverage, ?string $marginMode = null): array;

    public function addPositionMargin(ExchangeApiKey $account, string $symbol, string $amount, ?string $positionSide = null): array;

    public function position(ExchangeApiKey $account, string $symbol): array;

    public function placeMarketOrder(ExchangeApiKey $account, array $order): array;

    public function queryOrder(ExchangeApiKey $account, string $symbol, string $clientOrderId): array;

    public function closeOrderDetails(
        ExchangeApiKey $account,
        string $symbol,
        ?string $clientOrderId,
        ?string $exchangeOrderId = null
    ): array;

    public function supportsNativeProtectionOrders(): bool;

    public function placeStopLossOrder(ExchangeApiKey $account, array $params): array;

    public function placeTakeProfitOrder(ExchangeApiKey $account, array $params): array;

    public function cancelOpenOrders(ExchangeApiKey $account, string $symbol): array;
}
