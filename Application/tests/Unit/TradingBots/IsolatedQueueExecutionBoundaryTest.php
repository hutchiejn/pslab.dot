<?php

namespace Tests\Unit\TradingBots;

use App\Jobs\ProcessSymbolBotsJob;
use App\Jobs\RetryBotSlTpProtectionCleanup;
use App\Jobs\SyncClosedBotPosition;
use App\Services\TradingBots\BotMarketPriceService;
use App\Services\TradingBots\BotOrderExecutionService;
use App\Services\TradingBots\BotPositionCloseSyncService;
use App\Services\TradingBots\BotSlTpService;
use DomainException;
use Mockery;
use Tests\TestCase;

class IsolatedQueueExecutionBoundaryTest extends TestCase
{
    public function test_market_evaluation_job_refuses_isolated_queue_before_any_service_access(): void
    {
        $job = (new ProcessSymbolBotsJob('binance_futures', 'BTCUSDT', [7], [9]))
            ->onQueue('sltp-isolated-testnet-00000000-0000-4000-8000-000000000001');

        $this->expectException(DomainException::class);
        $job->handle(
            Mockery::mock(BotSlTpService::class),
            Mockery::mock(BotMarketPriceService::class),
            Mockery::mock(BotOrderExecutionService::class)
        );
    }

    public function test_synchronization_job_refuses_isolated_queue_before_position_lookup(): void
    {
        $job = (new SyncClosedBotPosition(901))
            ->onQueue('sltp-isolated-testnet-00000000-0000-4000-8000-000000000001');

        $this->expectException(DomainException::class);
        $job->handle(Mockery::mock(BotPositionCloseSyncService::class));
    }

    public function test_protection_cleanup_job_refuses_isolated_queue_before_position_lookup(): void
    {
        $job = (new RetryBotSlTpProtectionCleanup(901))
            ->onQueue('sltp-isolated-testnet-00000000-0000-4000-8000-000000000001');

        $this->expectException(DomainException::class);
        $job->handle(Mockery::mock(BotSlTpService::class));
    }
}
