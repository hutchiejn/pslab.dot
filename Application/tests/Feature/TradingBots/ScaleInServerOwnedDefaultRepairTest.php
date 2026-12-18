<?php

namespace Tests\Feature\TradingBots;

use App\Models\BotHistory;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

class ScaleInServerOwnedDefaultRepairTest extends TestCase
{
    use UsesMinimalTradingBotSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bootMinimalTradingBotSchema();
    }

    public function test_repair_enables_safe_legacy_bots_with_complete_server_defaults_only(): void
    {
        $futuresExchange = $this->createExchange();
        $spotExchange = $this->createExchange([
            'name' => 'Binance Spot',
            'description' => 'Binance Spot Trading',
            'driver' => 'binance_spot',
            'vendor' => 'binance',
            'market_type' => 'spot',
        ]);
        $user = $this->createSubscribedUser();
        $futuresAccount = $this->createExchangeApiKey($user, $futuresExchange);
        $spotAccount = $this->createExchangeApiKey($user, $spotExchange, ['name' => 'Primary Binance Spot']);

        $safeFuturesBot = $this->createBot($user, $futuresAccount, [
            'symbol' => 'BTCUSDT',
            'scale_in_enabled' => false,
            'scale_in_mode' => 'fixed',
            'scale_in_value' => 0,
            'max_scale_ins' => 0,
            'max_position_margin' => null,
        ]);
        $safeSpotBot = $this->createBot($user, $spotAccount, [
            'symbol' => 'ETHUSDT',
            'order_size' => 100,
            'leverage' => 1,
            'margin_mode' => null,
            'scale_in_enabled' => false,
            'scale_in_mode' => 'fixed',
            'scale_in_value' => 0,
            'max_scale_ins' => 0,
            'max_position_margin' => null,
        ]);
        $safetyDisabledBot = $this->createBot($user, $futuresAccount, [
            'symbol' => 'SOLUSDT',
            'scale_in_enabled' => false,
            'scale_in_mode' => 'percentage',
            'scale_in_value' => 10,
            'max_scale_ins' => 3,
            'max_position_margin' => 132,
        ]);

        BotHistory::query()->create([
            'bot_id' => $safetyDisabledBot->id,
            'type' => 'trade',
            'name' => 'scale_in_protection_degraded',
            'description' => 'Protection reconciliation requires review.',
            'pnl' => 0,
        ]);

        $migration = require database_path('migrations/2026_09_01_000002_repair_server_owned_scale_in_defaults.php');
        $migration->up();
        $migration->up();

        $safeFuturesBot->refresh();
        $this->assertTrue($safeFuturesBot->scale_in_enabled);
        $this->assertSame('percentage', $safeFuturesBot->scale_in_mode);
        $this->assertSame('10.00000000', $safeFuturesBot->scale_in_value);
        $this->assertSame(3, $safeFuturesBot->max_scale_ins);
        $this->assertSame('132.00000000', $safeFuturesBot->max_position_margin);

        $safeSpotBot->refresh();
        $this->assertTrue($safeSpotBot->scale_in_enabled);
        $this->assertSame('percentage', $safeSpotBot->scale_in_mode);
        $this->assertSame('10.00000000', $safeSpotBot->scale_in_value);
        $this->assertSame(3, $safeSpotBot->max_scale_ins);
        $this->assertSame('135.10000000', $safeSpotBot->max_position_margin);

        $safetyDisabledBot->refresh();
        $this->assertFalse($safetyDisabledBot->scale_in_enabled);
        $this->assertSame('10.00000000', $safetyDisabledBot->scale_in_value);
        $this->assertSame(3, $safetyDisabledBot->max_scale_ins);
        $this->assertSame('132.00000000', $safetyDisabledBot->max_position_margin);
    }
}
