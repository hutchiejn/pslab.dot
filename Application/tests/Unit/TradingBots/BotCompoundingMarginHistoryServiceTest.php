<?php

namespace Tests\Unit\TradingBots;

use App\Models\BotCumulativePnl;
use App\Models\BotInitialMarginHistory;
use App\Services\TradingBots\BotCompoundingMarginHistoryService;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

class BotCompoundingMarginHistoryServiceTest extends TestCase
{
    use UsesMinimalTradingBotSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bootMinimalTradingBotSchema();
    }

    public function test_chart_data_tracks_compounded_margin_from_manual_initial_margin_and_realized_pnl(): void
    {
        DB::table('settings')->updateOrInsert(
            ['key' => 'general'],
            ['value' => json_encode(['date_format' => 0])]
        );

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
            'created_at' => now()->subHours(3),
            'updated_at' => now()->subHours(3),
        ]);

        BotCumulativePnl::query()->create([
            'bot_id' => $bot->id,
            'net_pnl' => 30,
            'net_pnl_percentage' => 3,
            'total_cumulative_pnl' => 30,
            'total_cumulative_pnl_percentage' => 3,
            'created_at' => now()->subHours(2),
            'updated_at' => now()->subHours(2),
        ]);

        BotCumulativePnl::query()->create([
            'bot_id' => $bot->id,
            'net_pnl' => -10,
            'net_pnl_percentage' => -1,
            'total_cumulative_pnl' => 20,
            'total_cumulative_pnl_percentage' => 2,
            'created_at' => now()->subHour(),
            'updated_at' => now()->subHour(),
        ]);

        $this->actingAs($user);

        $chart = app(BotCompoundingMarginHistoryService::class)->chartData($bot);

        $this->assertCount(3, $chart['labels']);
        $this->assertSame([100.0, 115.0, 110.0], array_map('floatval', $chart['values']));
    }
}
