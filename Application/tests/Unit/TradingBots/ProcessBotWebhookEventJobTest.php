<?php

namespace Tests\Unit\TradingBots;

use App\Jobs\ProcessBotWebhookEvent;
use App\Services\TradingBots\BotWebhookService;
use Mockery;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

class ProcessBotWebhookEventJobTest extends TestCase
{
    use UsesMinimalTradingBotSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bootMinimalTradingBotSchema();
    }

    public function test_job_processes_event_without_releasing_when_not_locked(): void
    {
        $service = Mockery::mock(BotWebhookService::class);
        $service->shouldReceive('processQueuedEvent')
            ->once()
            ->with(123)
            ->andReturn('processed');

        $job = Mockery::mock(ProcessBotWebhookEvent::class . '[release]', [123])->makePartial();
        $job->shouldNotReceive('release');

        $job->handle($service);
    }

    public function test_job_releases_with_short_delay_when_event_lock_is_busy(): void
    {
        $service = Mockery::mock(BotWebhookService::class);
        $service->shouldReceive('processQueuedEvent')
            ->once()
            ->with(456)
            ->andReturn('locked');

        $job = Mockery::mock(ProcessBotWebhookEvent::class . '[release]', [456])->makePartial();
        $job->shouldReceive('release')
            ->once()
            ->with(2);

        $job->handle($service);
    }

    public function test_job_releases_for_exchange_fill_reconciliation(): void
    {
        $service = Mockery::mock(BotWebhookService::class);
        $service->shouldReceive('processQueuedEvent')
            ->once()
            ->with(789)
            ->andReturn('pending');

        $job = Mockery::mock(ProcessBotWebhookEvent::class . '[release]', [789])->makePartial();
        $job->shouldReceive('release')
            ->once()
            ->with(5);

        $job->handle($service);
    }
}
