<?php

namespace Tests\Unit\TradingBots;

use App\Jobs\EvaluateChildBotSlTp;
use App\Jobs\ProcessSymbolBotsJob;
use App\Services\TradingBots\SlTpExecutionIsolation;
use DateTimeImmutable;
use DomainException;
use Illuminate\Contracts\Queue\Job as ReservedJob;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * TEST FIRST: reserved isolated queue jobs must be authorized before Laravel
 * deserializes/invokes the queued command. The existing queue-check CLI is not
 * a worker gate, and handlers cannot police unexpected job classes.
 *
 * Mocked JobProcessing events only. No queue worker, persistent DB, HTTP,
 * exchange adapter, order submission, or position mutation is invoked.
 */
class SlTpIsolatedQueueWorkerAuthorizationTest extends TestCase
{
    private const RUN_ID = '00000000-0000-4000-8000-000000000013';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
    }

    #[DataProvider('unauthorizedWorkerPayloads')]
    public function test_reserved_isolation_queue_rejects_untrusted_command_before_execution(string $scenario): void
    {
        $queue = SlTpExecutionIsolation::QUEUE_PREFIX . self::RUN_ID;
        $class = ProcessSymbolBotsJob::class;
        $command = $this->evaluationJob();
        $payload = $this->laravelPayload($command);
        $connection = 'database';

        switch ($scenario) {
            case 'unapproved_child_evaluator':
                $payload = $this->laravelPayload(new EvaluateChildBotSlTp(7, 9));
                break;

            case 'unapproved_plain_command':
                $payload = $this->laravelPayload(new \stdClass());
                break;

            case 'missing_authorization_sidecar':
                break;

            case 'forged_authentication_ciphertext':
                $payload['data']['isolation'] = $this->metadata('forged-encrypted-envelope');
                break;

            case 'display_name_spoofed':
                $payload = $this->laravelPayload(new EvaluateChildBotSlTp(7, 9));
                $payload['displayName'] = $class;
                $payload['data']['commandName'] = $class;
                $payload['data']['isolation'] = $this->metadata('forged-encrypted-envelope');
                break;

            case 'mismatched_serialized_command':
                $payload['data']['command'] = serialize(new EvaluateChildBotSlTp(7, 9));
                $payload['data']['isolation'] = $this->metadata('forged-encrypted-envelope');
                break;

            case 'unexpected_laravel_handler':
                $payload['job'] = 'App\\Jobs\\EvaluateChildBotSlTp@handle';
                $payload['data']['isolation'] = $this->metadata('forged-encrypted-envelope');
                break;

            case 'wrong_sidecar_queue':
                $payload['data']['isolation'] = $this->metadata('forged-encrypted-envelope');
                $payload['data']['isolation']['queue'] .= '-different';
                break;

            case 'expired_signed_envelope':
                $issued = $this->envelope(new DateTimeImmutable('-10 minutes'));
                $payload['data']['isolation'] = $this->metadata($issued['envelope']);
                $payload['data']['isolation_command_seal'] = app(SlTpExecutionIsolation::class)
                    ->sealReservedSerializedCommand($payload['data']['command'], $payload['data']['isolation']);
                break;

            case 'signed_envelope_without_active_run':
                // Encryption alone cannot authorize a job: there is no run or
                // exclusive position claim for this deliberately unused UUID.
                $issued = $this->envelope(new DateTimeImmutable());
                $payload['data']['isolation'] = $this->metadata($issued['envelope']);
                $payload['data']['isolation_command_seal'] = app(SlTpExecutionIsolation::class)
                    ->sealReservedSerializedCommand($payload['data']['command'], $payload['data']['isolation']);
                break;

            case 'tampered_serialized_command_with_valid_seal':
                $issued = $this->envelope(new DateTimeImmutable());
                $payload['data']['isolation'] = $this->metadata($issued['envelope']);
                $payload['data']['isolation_command_seal'] = app(SlTpExecutionIsolation::class)
                    ->sealReservedSerializedCommand($payload['data']['command'], $payload['data']['isolation']);
                $payload['data']['command'] .= 'tampered';
                break;

            case 'wrong_reserved_connection':
                $payload['data']['isolation'] = $this->metadata('forged-encrypted-envelope');
                $connection = 'redis';
                break;

            case 'malformed_json_payload':
                $payload = null;
                break;

            default:
                $this->fail('Unknown unauthorized worker scenario: ' . $scenario);
        }

        $raw = $payload === null
            ? '{invalid-json'
            : json_encode($payload, JSON_THROW_ON_ERROR);
        $reserved = $this->reservedJob($queue, $raw, $payload ?? []);
        $rejection = null;

        try {
            // Same framework event raised by the queue worker *before* fire().
            Event::dispatch(new JobProcessing($connection, $reserved));
        } catch (DomainException $exception) {
            $rejection = $exception;
        }

        $this->assertInstanceOf(
            DomainException::class,
            $rejection,
            'The worker event accepted an unauthorized isolated job: ' . $scenario
        );
        Http::assertNothingSent();
    }

    public static function unauthorizedWorkerPayloads(): array
    {
        return [
            'unapproved child evaluator' => ['unapproved_child_evaluator'],
            'unapproved plain command' => ['unapproved_plain_command'],
            'missing authenticated sidecar' => ['missing_authorization_sidecar'],
            'forged authentication ciphertext' => ['forged_authentication_ciphertext'],
            'displayName and commandName spoofing' => ['display_name_spoofed'],
            'different serialized job class' => ['mismatched_serialized_command'],
            'unexpected Laravel handler' => ['unexpected_laravel_handler'],
            'sidecar from another queue' => ['wrong_sidecar_queue'],
            'expired authenticated envelope' => ['expired_signed_envelope'],
            'signed envelope with no active run or claim' => ['signed_envelope_without_active_run'],
            'sealed command altered without re-signing' => ['tampered_serialized_command_with_valid_seal'],
            'isolated job reserved on Redis' => ['wrong_reserved_connection'],
            'malformed raw JSON' => ['malformed_json_payload'],
        ];
    }

    #[DataProvider('normalQueueNames')]
    public function test_ordinary_production_queues_remain_untouched_by_isolation_gate(string $queue): void
    {
        $payload = $this->laravelPayload(new EvaluateChildBotSlTp(77));
        $raw = json_encode($payload, JSON_THROW_ON_ERROR);

        Event::dispatch(new JobProcessing('database', $this->reservedJob($queue, $raw, $payload)));

        $this->assertTrue(true, 'Normal production queue processing must not be blocked.');
        Http::assertNothingSent();
    }

    public static function normalQueueNames(): array
    {
        return [
            'normal default queue' => ['default'],
            'normal child bot copy queue' => ['bot-copy'],
        ];
    }

    private function evaluationJob(): ProcessSymbolBotsJob
    {
        return new ProcessSymbolBotsJob('binance_futures', 'BTCUSDT', [7], [9]);
    }

    private function laravelPayload(object $command): array
    {
        $class = get_class($command);

        return [
            'uuid' => (string) Str::uuid(),
            'displayName' => $class,
            'job' => 'Illuminate\\Queue\\CallQueuedHandler@call',
            'data' => [
                'commandName' => $class,
                'command' => serialize($command),
            ],
        ];
    }

    private function metadata(string $envelope): array
    {
        return [
            'run_id' => self::RUN_ID,
            'queue' => SlTpExecutionIsolation::QUEUE_PREFIX . self::RUN_ID,
            'job_class' => ProcessSymbolBotsJob::class,
            'expected_position_ids' => [9 => 901],
            'envelope' => $envelope,
        ];
    }

    private function envelope(DateTimeImmutable $issuedAt): array
    {
        return app(SlTpExecutionIsolation::class)->issueEnvelope(
            self::RUN_ID,
            ProcessSymbolBotsJob::class,
            [9 => 901],
            [9 => [
                'exchange' => 'binance_futures',
                'symbol' => 'BTCUSDT',
                'market_type' => 'futures',
                'mode' => 'testnet',
            ]],
            $issuedAt
        );
    }

    private function reservedJob(string $queue, string $raw, array $payload): ReservedJob
    {
        $job = Mockery::mock(ReservedJob::class);
        $job->shouldReceive('getQueue')->andReturn($queue);
        $job->shouldReceive('getRawBody')->andReturn($raw);
        $job->shouldReceive('payload')->andReturn($payload);

        return $job;
    }
}
