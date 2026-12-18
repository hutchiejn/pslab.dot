<?php

namespace App\Services\TradingBots;

use DateTimeImmutable;
use DomainException;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Str;
use JsonException;

/**
 * Fail-closed JobProcessing gate for reserved isolated TESTNET queues.
 * Inspects raw payload identity, without deserializing its queued command.
 * Ordinary queues never enter this gate.
 */
final class SlTpIsolatedQueueWorkerGuard
{
    public function __construct(private readonly SlTpExecutionIsolation $isolation)
    {
    }

    public function assertAuthorized(JobProcessing $event): void
    {
        $queue = $event->job->getQueue();
        if (!is_string($queue) || !str_starts_with($queue, SlTpExecutionIsolation::QUEUE_PREFIX)) {
            return;
        }

        if ($event->connectionName !== 'database') {
            throw new DomainException('Isolated SL/TP jobs must be reserved on the database queue.');
        }

        $raw = $event->job->getRawBody();
        if (!is_string($raw) || $raw === '') {
            throw new DomainException('The isolated SL/TP reserved job payload is missing.');
        }

        try {
            $payload = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new DomainException('The isolated SL/TP reserved job JSON is invalid.', 0, $exception);
        }

        if (
            !is_array($payload)
            || !is_string($payload['uuid'] ?? null)
            || !Str::isUuid($payload['uuid'])
            || ($payload['job'] ?? null) !== 'Illuminate\\Queue\\CallQueuedHandler@call'
            || !is_string($payload['displayName'] ?? null)
            || !is_array($payload['data'] ?? null)
            || !is_string($payload['data']['commandName'] ?? null)
            || !is_string($payload['data']['command'] ?? null)
            || !is_array($payload['data']['isolation'] ?? null)
            || !is_string($payload['data']['isolation_command_seal'] ?? null)
        ) {
            throw new DomainException('The isolated SL/TP reserved job structure is invalid.');
        }

        $class = $payload['data']['commandName'];
        $this->isolation->assertAllowedJobClass($class);
        $serializedClass = $this->serializedCommandClass($payload['data']['command']);

        if ($class !== $payload['displayName'] || $serializedClass !== $class) {
            throw new DomainException('The isolated SL/TP reserved job class identity is inconsistent.');
        }

        $metadata = $payload['data']['isolation'];
        $keys = array_keys($metadata);
        sort($keys);
        if (
            $keys !== ['envelope', 'expected_position_ids', 'job_class', 'queue', 'run_id']
            || !is_string($metadata['run_id'])
            || !is_string($metadata['queue'])
            || !is_string($metadata['job_class'])
            || !is_array($metadata['expected_position_ids'])
            || !is_string($metadata['envelope'])
            || $metadata['envelope'] === ''
            || $metadata['queue'] !== $queue
            || $metadata['job_class'] !== $class
        ) {
            throw new DomainException('The isolated SL/TP reserved job authentication sidecar is invalid.');
        }

        // Verify exact serialized bytes before Laravel may deserialize anything.
        // The seal is created by our isolated dispatcher after serialization.
        $this->isolation->assertReservedSerializedCommandSeal(
            $payload['data']['isolation_command_seal'],
            $payload['data']['command'],
            $metadata
        );

        // openEnvelope authenticates the ciphertext, purpose, expiration,
        // run, queue, bot, and approved target scope; no untrusted command is
        // unserialized here. The independent cache/claim check below confirms
        // that a signed envelope still has current authority to be executed.
        $envelope = $this->isolation->openEnvelope(
            $metadata['envelope'],
            $queue,
            new DateTimeImmutable()
        );

        if (
            $envelope['run_id'] !== $metadata['run_id']
            || $envelope['job_class'] !== $class
            || $envelope['expected_position_ids'] !== $metadata['expected_position_ids']
        ) {
            throw new DomainException('The isolated SL/TP reservation does not match its sealed identity.');
        }

        $this->isolation->assertWorkerReservationScope(
            $envelope['run_id'],
            $queue,
            $class,
            $envelope['expected_position_ids'],
            $envelope['market_identities']
        );
    }

    private function serializedCommandClass(string $command): string
    {
        // Parse *only* the outer serialized class header. Laravel will not
        // deserialize the command until this authorization listener returns.
        if (preg_match('/^O:(\\d+):"([^"\\r\\n]+)":/', $command, $matches) !== 1) {
            throw new DomainException('The isolated SL/TP serialized job identity is unreadable.');
        }

        if (strlen($matches[2]) !== (int) $matches[1]) {
            throw new DomainException('The isolated SL/TP serialized job identity is malformed.');
        }

        return $matches[2];
    }
}
