<?php

namespace Tests\Feature\Telegram;

use App\Jobs\SendTelegramNotification;
use App\Models\BotHistory;
use App\Models\BotPosition;
use App\Services\Exchanges\Contracts\ExchangeAdapter;
use App\Services\Exchanges\ExchangeManager;
use App\Services\TradingBots\BotPositionCloseSyncService;
use Illuminate\Support\Facades\Queue;
use Mockery;
use Tests\Concerns\UsesTelegramNotificationSchema;
use Tests\TestCase;

class TelegramFinalCloseNotificationTest extends TestCase
{
    use UsesTelegramNotificationSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootTelegramNotificationSchema();
        Queue::fake();
    }

    public function test_provisional_close_is_suppressed_and_final_reconciliation_queues_exactly_once(): void
    {
        $exchange = $this->createExchange([
            'name' => 'Bitget Futures',
            'driver' => 'bitget_futures',
            'vendor' => 'bitget',
            'market_type' => 'futures',
        ]);
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser(['timezone' => 'Asia/Singapore']);
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, ['cumulative_pnl' => 0]);
        $this->connectTelegramUser($user->id);
        $position = BotPosition::query()->create([
            'bot_id' => $bot->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 64820.5,
            'contracts' => 0.015,
            'pnl' => 0,
            'opening_data' => ['status' => 'open'],
            'closing_data' => [
                'close_source' => BotPosition::CLOSE_SOURCE_BOT_SIGNAL,
                'close_reason' => 'take_profit',
            ],
            'close_source' => BotPosition::CLOSE_SOURCE_BOT_SIGNAL,
            'close_status' => BotPosition::CLOSE_STATUS_PENDING_SYNC,
            'close_client_order_id' => 'close-client-final-1',
            'close_exchange_order_id' => 'close-order-final-1',
            'close_requested_at' => now()->subMinute(),
        ]);

        BotHistory::query()->create([
            'bot_id' => $bot->id,
            'bot_position_id' => $position->id,
            'type' => 'trade',
            'name' => 'close_success',
            'description' => 'Take Profit reached. Closed position successfully.',
            'pnl' => 0,
        ]);

        Queue::assertNotPushed(SendTelegramNotification::class);

        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->shouldReceive('closeOrderDetails')->once()->andReturn([
            'ok' => true,
            'status' => 'success',
            'data' => [
                'price_exit' => 66120.2,
                'net_pnl' => 19.49,
                'fee_total' => 0.25,
                'fee_asset' => 'USDT',
                'exchange_order_id' => 'close-order-final-1',
                'client_order_id' => 'close-client-final-1',
            ],
        ]);
        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldReceive('forAccount')->once()->andReturn($adapter);
        $service = new BotPositionCloseSyncService($manager);

        $this->assertSame('synced', $service->sync($position));
        $this->assertSame('skipped', $service->sync($position));
        $this->assertSame('19.49000000', $position->fresh()->pnl);

        Queue::assertPushed(SendTelegramNotification::class, 1);
        Queue::assertPushedOn('default', SendTelegramNotification::class, function ($job) use ($position) {
            return $job->connection === 'database'
                && $job->kind === SendTelegramNotification::KIND_FINALIZED_CLOSE
                && $job->recordId === $position->id;
        });
    }
}
