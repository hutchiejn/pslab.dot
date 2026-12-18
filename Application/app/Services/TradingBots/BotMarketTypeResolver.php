<?php

namespace App\Services\TradingBots;

use App\Models\Bot;
use App\Models\ExchangeApiKey;
use App\Services\Exchanges\ExchangeCapabilityService;

class BotMarketTypeResolver
{
    public static function isSpotBot(Bot $bot): bool
    {
        return self::isSpotAccount($bot->exchangeApiKey);
    }

    public static function isSpotAccount(?ExchangeApiKey $account): bool
    {
        return (new ExchangeCapabilityService())->isSpotAccount($account);
    }

    public static function isSpotExchangeName(?string $exchangeName): bool
    {
        return str_contains(strtolower(trim((string) $exchangeName)), 'spot');
    }
}
