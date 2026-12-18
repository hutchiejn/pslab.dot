<?php

namespace Tests\Unit\TradingBots;

use App\Models\BotLeverageHistory;
use App\Models\Settings;
use App\Services\TradingBots\BotLeverageHistoryService;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

class BotLeverageHistoryServiceTest extends TestCase
{
    use UsesMinimalTradingBotSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bootMinimalTradingBotSchema();
    }

    public function test_chart_data_returns_leverage_history_in_chronological_order(): void
    {
        $existingGeneral = DB::table('settings')->where('key', 'general')->value('value');
        $general = is_string($existingGeneral) ? json_decode($existingGeneral, true) : [];
        $general = is_array($general) ? $general : [];
        $general['date_format'] = 0;

        DB::table('settings')->updateOrInsert(
            ['key' => 'general'],
            ['value' => json_encode($general)]
        );
        Settings::flushCache();

        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account);

        BotLeverageHistory::query()->create([
            'bot_id' => $bot->id,
            'leverage' => 5,
            'created_at' => now()->subDay(),
            'updated_at' => now()->subDay(),
        ]);

        BotLeverageHistory::query()->create([
            'bot_id' => $bot->id,
            'leverage' => 12,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($user);

        $chart = app(BotLeverageHistoryService::class)->chartData($bot);

        $this->assertCount(2, $chart['labels']);
        $this->assertSame([5, 12], array_map('intval', $chart['values']));
    }
}
