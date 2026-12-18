<?php

namespace Tests\Unit\TradingBots;

use App\Jobs\ProcessSymbolBotsJob;
use App\Services\TradingBots\BotMarketPriceService;
use App\Services\TradingBots\BotOrderExecutionService;
use App\Services\TradingBots\BotSlTpService;
use App\Services\TradingBots\SlTpExecutionIsolation;
use DomainException;
use Illuminate\Contracts\Queue\Job as ReservedJob;
use Illuminate\Support\Facades\Http;
use Mockery;
use Tests\TestCase;

class SlTpIsolatedEvaluationAuthorizationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
    }

    public function test_existing_production_job_constructor_remains_compatible(): void
    {
        $job = new ProcessSymbolBotsJob('kucoin_spot', 'BTCUSDT', [22], []);
        $restored = unserialize(serialize($job));

        $this->assertSame([22], $restored->botIds);
        $this->assertSame([], $restored->executionTargetIds);
        $this->assertNull($restored->slTpIsolation);
    }

    public function test_job_on_isolated_queue_without_authority_fails_before_trading_work(): void
    {
        $job = new ProcessSymbolBotsJob('binance_futures', 'BTCUSDT', [7], [9]);
        $job->onQueue(SlTpExecutionIsolation::QUEUE_PREFIX . 'unverified');

        $this->assertRejectedWithoutHttp($job);
    }

    public function test_incomplete_context_cannot_fall_back_to_production(): void
    {
        $job = new ProcessSymbolBotsJob('binance_futures', 'BTCUSDT', [7], [9], ['run_id' => 'partial']);
        $job->onConnection('database')->onQueue('default');

        $this->assertRejectedWithoutHttp($job);
    }

    public function test_wrong_reserved_queue_cannot_use_declared_isolation_identity(): void
    {
        $job = $this->isolatedJob('default');
        $this->assertRejectedWithoutHttp($job);
    }

    public function test_non_decryptable_envelope_is_rejected_before_market_queries(): void
    {
        $queue = SlTpExecutionIsolation::QUEUE_PREFIX . 'placeholder';
        $job = $this->isolatedJob($queue);
        $this->assertRejectedWithoutHttp($job);
    }

    private function isolatedJob(string $reservedQueue): ProcessSymbolBotsJob
    {
        $queue = SlTpExecutionIsolation::QUEUE_PREFIX . 'placeholder';
        $metadata = [
            'run_id' => 'placeholder',
            'queue' => $queue,
            'job_class' => ProcessSymbolBotsJob::class,
            'expected_position_ids' => [9 => 901],
            'envelope' => 'tampered-encrypted-payload',
        ];
        $job = new ProcessSymbolBotsJob('binance_futures', 'BTCUSDT', [7], [9], $metadata);
        $job->onConnection('database')->onQueue($queue);
        $reserved = Mockery::mock(ReservedJob::class);
        $reserved->shouldReceive('getQueue')->andReturn($reservedQueue);
        $reserved->shouldReceive('getConnectionName')->andReturn('database');
        $job->setJob($reserved);

        return $job;
    }

    private function assertRejectedWithoutHttp(ProcessSymbolBotsJob $job): void
    {
        try {
            $job->handle(
                Mockery::mock(BotSlTpService::class),
                Mockery::mock(BotMarketPriceService::class),
                Mockery::mock(BotOrderExecutionService::class)
            );
            $this->fail('An unauthorized isolated evaluation reached its normal trading handler.');
        } catch (DomainException) {
            $this->addToAssertionCount(1);
        }

        Http::assertNothingSent();
    }
}
