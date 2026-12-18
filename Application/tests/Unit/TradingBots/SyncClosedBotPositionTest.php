<?php

namespace Tests\Unit\TradingBots;

use App\Jobs\SyncClosedBotPosition;
use App\Models\Bot;
use App\Models\BotExecutionTarget;
use App\Models\BotPosition;
use App\Services\Exchanges\Contracts\ExchangeAdapter;
use App\Services\Exchanges\ExchangeManager;
use App\Services\TradingBots\BotPositionCloseSyncService;
use App\Services\TradingBots\SlTpExecutionIsolation;
use DomainException;
use Illuminate\Contracts\Queue\Job as QueueJob;
use Illuminate\Support\Carbon;
use Mockery;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

class SyncClosedBotPositionTest extends TestCase
{
    use UsesMinimalTradingBotSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootMinimalTradingBotSchema();
    }

    public function test_close_sync_retries_at_ten_seconds_and_ten_minutes_before_thirty_minute_fallback(): void
    {
        $job = new class(1) extends SyncClosedBotPosition {
            public function retryDelayForTest(BotPosition $position, int $attempt): ?int
            {
                return $this->retryDelaySeconds($position, $attempt);
            }
        };

        Carbon::setTestNow('2026-07-13 09:00:00');

        try {
            $position = new BotPosition();
            $position->setRawAttributes(['close_requested_at' => now()]);

            $this->assertSame(4, $job->tries);
            $this->assertSame(10, $job->retryDelayForTest($position, 1));

            Carbon::setTestNow('2026-07-13 09:00:10');
            $this->assertSame(590, $job->retryDelayForTest($position, 2));

            Carbon::setTestNow('2026-07-13 09:10:00');
            $this->assertSame(1200, $job->retryDelayForTest($position, 3));

            Carbon::setTestNow('2026-07-13 09:30:00');
            $this->assertNull($job->retryDelayForTest($position, 4));
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_queued_close_sync_uses_complete_bot_and_target_account_while_preserving_legacy_account(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $primaryAccount = $this->createExchangeApiKey($user, $exchange);
        $targetAccount = $this->createExchangeApiKey($user, $exchange, ['name' => 'Target']);
        $bot = $this->createBot($user, $primaryAccount, ['symbol' => 'BTCUSDT']);
        $target = BotExecutionTarget::query()->create([
            'bot_id' => $bot->id,
            'exchange_api_key_id' => $targetAccount->id,
            'investment_type' => 'Fixed',
            'compounding_percentage' => 0,
            'order_size' => 500,
            'leverage' => 5,
            'enabled' => true,
            'position_sync_state' => Bot::POSITION_SYNC_READY,
        ]);
        $targetPosition = BotPosition::query()->create([
            'bot_id' => $bot->id,
            'bot_execution_target_id' => $target->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 100,
            'contracts' => 1,
            'pnl' => 0,
            'closing_data' => ['status' => 'submitted'],
            'close_status' => BotPosition::CLOSE_STATUS_PENDING_SYNC,
            'close_client_order_id' => 'target-client-close',
            'close_exchange_order_id' => 'target-exchange-close',
            'close_requested_at' => now(),
        ]);
        $legacyPosition = BotPosition::query()->create([
            'bot_id' => $bot->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 100,
            'contracts' => 1,
            'pnl' => 0,
            'closing_data' => ['status' => 'submitted'],
            'close_status' => BotPosition::CLOSE_STATUS_PENDING_SYNC,
            'close_client_order_id' => 'legacy-client-close',
            'close_exchange_order_id' => 'legacy-exchange-close',
            'close_requested_at' => now(),
        ]);

        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->shouldReceive('closeOrderDetails')
            ->once()
            ->ordered()
            ->with(
                Mockery::on(fn ($account) => (int) $account->id === (int) $targetAccount->id),
                'BTCUSDT',
                'target-client-close',
                'target-exchange-close'
            )
            ->andReturn([
                'ok' => true,
                'status' => 'success',
                'data' => [
                    'price_exit' => 110,
                    'net_pnl' => 10,
                    'exchange_order_id' => 'target-exchange-close',
                    'client_order_id' => 'target-client-close',
                ],
            ]);
        $adapter->shouldReceive('closeOrderDetails')
            ->once()
            ->ordered()
            ->with(
                Mockery::on(fn ($account) => (int) $account->id === (int) $primaryAccount->id),
                'BTCUSDT',
                'legacy-client-close',
                'legacy-exchange-close'
            )
            ->andReturn([
                'ok' => true,
                'status' => 'success',
                'data' => [
                    'price_exit' => 105,
                    'net_pnl' => 5,
                    'exchange_order_id' => 'legacy-exchange-close',
                    'client_order_id' => 'legacy-client-close',
                ],
            ]);

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldReceive('forAccount')
            ->once()
            ->ordered()
            ->with(Mockery::on(fn ($account) => (int) $account->id === (int) $targetAccount->id))
            ->andReturn($adapter);
        $manager->shouldReceive('forAccount')
            ->once()
            ->ordered()
            ->with(Mockery::on(fn ($account) => (int) $account->id === (int) $primaryAccount->id))
            ->andReturn($adapter);
        $syncService = new BotPositionCloseSyncService($manager);

        (new SyncClosedBotPosition($targetPosition->id))->handle($syncService);
        (new SyncClosedBotPosition($legacyPosition->id))->handle($syncService);

        $this->assertSame(BotPosition::CLOSE_STATUS_SYNCED, $targetPosition->fresh()->close_status);
        $this->assertSame(BotPosition::CLOSE_STATUS_SYNCED, $legacyPosition->fresh()->close_status);
    }

    public function test_pending_close_sync_releases_the_first_attempt_on_the_existing_schedule(): void
    {
        Carbon::setTestNow('2026-07-13 09:00:00');

        try {
            $exchange = $this->createExchange();
            $user = $this->createSubscribedUser();
            $account = $this->createExchangeApiKey($user, $exchange);
            $bot = $this->createBot($user, $account);
            $position = BotPosition::query()->create([
                'bot_id' => $bot->id,
                'side' => 'buy',
                'type' => 'long',
                'price_entry' => 100,
                'contracts' => 1,
                'pnl' => 0,
                'closing_data' => ['status' => 'submitted'],
                'close_status' => BotPosition::CLOSE_STATUS_PENDING_SYNC,
                'close_client_order_id' => 'pending-client-close',
                'close_requested_at' => now(),
            ]);
            $syncService = Mockery::mock(BotPositionCloseSyncService::class);
            $syncService->shouldReceive('sync')
                ->once()
                ->with(Mockery::on(fn (BotPosition $loaded) => $loaded->id === $position->id))
                ->andReturn('pending');
            $queueJob = Mockery::mock(QueueJob::class);
            $queueJob->shouldReceive('getQueue')->once()->andReturn('default');
            $queueJob->shouldReceive('attempts')->once()->andReturn(1);
            $queueJob->shouldReceive('release')->once()->with(10);
            $job = new SyncClosedBotPosition($position->id);
            $job->setJob($queueJob);

            $job->handle($syncService);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_unverified_isolation_queue_cannot_execute_close_sync(): void
    {
        $queueJob = Mockery::mock(QueueJob::class);
        $queueJob->shouldReceive('getQueue')
            ->once()
            ->andReturn(SlTpExecutionIsolation::QUEUE_PREFIX . 'unauthorized');
        $syncService = Mockery::mock(BotPositionCloseSyncService::class);
        $syncService->shouldNotReceive('sync');

        $job = new SyncClosedBotPosition(1);
        $job->setJob($queueJob);

        $this->expectException(DomainException::class);
        $job->handle($syncService);
    }

    public function test_declared_isolation_queue_cannot_execute_close_sync_without_reserved_job(): void
    {
        $syncService = Mockery::mock(BotPositionCloseSyncService::class);
        $syncService->shouldNotReceive('sync');

        $job = new SyncClosedBotPosition(1);
        $job->onQueue(SlTpExecutionIsolation::QUEUE_PREFIX . 'unauthorized');

        $this->expectException(DomainException::class);
        $job->handle($syncService);
    }

}
