<?php

namespace Tests\Unit\TradingBots;

use App\Models\ExchangeApiKey;
use App\Services\Exchanges\ExchangeSettingsService;
use App\Services\Exchanges\Okx\Adapters\OkxSpotAdapter;
use PHPUnit\Framework\TestCase;

class OkxSpotAdapterTest extends TestCase
{
    public function test_change_leverage_is_a_one_x_noop_for_spot(): void
    {
        $adapter = new OkxSpotAdapter(new ExchangeSettingsService());

        $response = $adapter->changeLeverage(new ExchangeApiKey(), 'BTCUSDT', 10, 'isolated');

        $this->assertTrue($response['ok']);
        $this->assertSame('fulfilled', $response['status']);
        $this->assertSame(1, $response['data']['leverage']);
        $this->assertStringContainsString('does not support futures leverage', $response['message']);
    }
}
