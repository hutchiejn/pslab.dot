<?php

namespace Tests\Unit\TradingBots;

use App\Models\Exchange;
use App\Models\ExchangeApiKey;
use App\Services\TradingBots\BotMarketTypeResolver;
use PHPUnit\Framework\TestCase;

class BotMarketTypeResolverTest extends TestCase
{
    public function test_spot_detection_prefers_explicit_market_type_metadata(): void
    {
        $account = new ExchangeApiKey();
        $account->setRelation('exchange', new Exchange([
            'name' => 'Primary Demo Account',
            'driver' => 'binance_futures',
            'vendor' => 'binance',
            'market_type' => 'spot',
        ]));

        $this->assertTrue(BotMarketTypeResolver::isSpotAccount($account));
    }

    public function test_spot_detection_keeps_name_based_fallback_for_legacy_rows(): void
    {
        $account = new ExchangeApiKey();
        $account->setRelation('exchange', new Exchange([
            'name' => 'Binance Spot',
        ]));

        $this->assertTrue(BotMarketTypeResolver::isSpotAccount($account));
    }
}
