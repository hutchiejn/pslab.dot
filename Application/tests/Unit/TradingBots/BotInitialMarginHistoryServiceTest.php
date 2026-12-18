<?php

namespace Tests\Unit\TradingBots;

use App\Models\BotInitialMarginHistory;
use App\Services\TradingBots\BotInitialMarginHistoryService;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

class BotInitialMarginHistoryServiceTest extends TestCase
{
    use UsesMinimalTradingBotSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bootMinimalTradingBotSchema();
    }

    public function test_current_amount_uses_latest_manual_history_instead_of_compounded_order_size(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'order_size' => 1150,
            'leverage' => 10,
            'investment_type' => 'Compounding',
            'compounding_percentage' => 50,
        ]);

        BotInitialMarginHistory::query()->create([
            'bot_id' => $bot->id,
            'amount' => 100,
            'created_at' => now()->subDay(),
            'updated_at' => now()->subDay(),
        ]);

        $amount = app(BotInitialMarginHistoryService::class)->currentAmount($bot);

        $this->assertSame(100.0, $amount);
    }
}
