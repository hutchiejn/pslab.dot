<?php

namespace Tests\Unit\TradingBots;

use App\Models\BotHistory;
use App\Services\TradingBots\BotClosedPnlHistoryService;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

class BotClosedPnlHistoryServiceTest extends TestCase
{
    use UsesMinimalTradingBotSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bootMinimalTradingBotSchema();
    }

    public function test_history_data_returns_finished_trade_chart_points_in_chronological_order_and_entries_latest_first(): void
    {
        DB::table('settings')->updateOrInsert(
            ['key' => 'general'],
            ['value' => json_encode([
                'date_format' => 0,
            ])]
        );

        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account);

        BotHistory::query()->create([
            'bot_id' => $bot->id,
            'type' => 'trade',
            'name' => 'open_success',
            'description' => 'Opened position successfully.',
            'pnl' => 0,
            'created_at' => now()->subHours(3),
            'updated_at' => now()->subHours(3),
        ]);

        BotHistory::query()->create([
            'bot_id' => $bot->id,
            'type' => 'trade',
            'name' => 'close_success',
            'description' => 'Closed position successfully.',
            'pnl' => 42.5,
            'created_at' => now()->subHours(2),
            'updated_at' => now()->subHours(2),
        ]);

        BotHistory::query()->create([
            'bot_id' => $bot->id,
            'type' => 'trade',
            'name' => 'manual_close_success',
            'description' => 'Closed the position manually.',
            'pnl' => -12.25,
            'created_at' => now()->subHour(),
            'updated_at' => now()->subHour(),
        ]);

        $this->actingAs($user);

        $history = app(BotClosedPnlHistoryService::class)->historyData($bot);

        $this->assertCount(2, $history['labels']);
        $this->assertSame([42.5, -12.25], array_map('floatval', $history['values']));
        $this->assertSame([42.5, 30.25], array_map('floatval', $history['cumulative_values']));
        $this->assertCount(2, $history['entries']);
        $this->assertSame('manual_close_success', $history['entries'][0]['name']);
        $this->assertSame('close_success', $history['entries'][1]['name']);
    }

    public function test_history_data_uses_bot_cumulative_pnl_entries_for_cumulative_values_when_available(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account);

        BotHistory::query()->create([
            'bot_id' => $bot->id,
            'type' => 'trade',
            'name' => 'close_success',
            'description' => 'Closed position successfully.',
            'pnl' => 10,
            'created_at' => now()->subHours(2),
            'updated_at' => now()->subHours(2),
        ]);

        BotHistory::query()->create([
            'bot_id' => $bot->id,
            'type' => 'trade',
            'name' => 'manual_close_success',
            'description' => 'Closed the position manually.',
            'pnl' => -5,
            'created_at' => now()->subHour(),
            'updated_at' => now()->subHour(),
        ]);

        DB::table('bot_cumulative_pnls')->insert([
            [
                'bot_id' => $bot->id,
                'net_pnl' => 10,
                'net_pnl_percentage' => 10,
                'total_cumulative_pnl' => 10,
                'total_cumulative_pnl_percentage' => 10,
                'created_at' => now()->subHours(2),
                'updated_at' => now()->subHours(2),
            ],
            [
                'bot_id' => $bot->id,
                'net_pnl' => -5,
                'net_pnl_percentage' => -5,
                'total_cumulative_pnl' => 5,
                'total_cumulative_pnl_percentage' => 5,
                'created_at' => now()->subHour(),
                'updated_at' => now()->subHour(),
            ],
        ]);

        $this->actingAs($user);

        $history = app(BotClosedPnlHistoryService::class)->historyData($bot);

        $this->assertSame([10.0, 5.0], array_map('floatval', $history['cumulative_values']));
    }
}
