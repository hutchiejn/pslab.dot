<?php

namespace App\Services\TradingBots;

use App\Jobs\ProcessSymbolBotsJob;
use DomainException;
use JsonException;
use Illuminate\Queue\SyncQueue;

/**
 * Uses Laravel's queued-job serializer without executing a job or creating a
 * database queue row. The caller writes the authenticated payload atomically
 * using the configured database queue's public pushRaw() API.
 */
final class SlTpIsolatedQueuePayloadBuilder extends SyncQueue
{
    public function buildEvaluationPayload(
        ProcessSymbolBotsJob $job,
        string $queueName,
        array $metadata
    ): string {
        $positions = $metadata['expected_position_ids'] ?? null;
        $expectedTargetIds = is_array($positions) ? array_keys($positions) : [];

        if (
            !str_starts_with($queueName, SlTpExecutionIsolation::QUEUE_PREFIX)
            || count($expectedTargetIds) !== 1
            || $job->connection !== 'database'
            || $job->queue !== $queueName
            || ($metadata['queue'] ?? null) !== $queueName
            || $job->slTpIsolation !== $metadata
            || $job->botIds !== [SlTpExecutionIsolation::BOT_ID]
            || count($job->executionTargetIds) !== 1
            || $job->executionTargetIds !== $expectedTargetIds
        ) {
            throw new DomainException('Isolated SL/TP queue payload does not match its job and queue.');
        }

        // Mirror a queue connection's Laravel container setup so the normal
        // framework serializer (including registered payload hooks) is used.
        $this->setContainer(app());

        $serializedPayload = SlTpIsolatedEvaluationDispatch::attachAuthenticatedMetadata(
            $this->createPayload($job, $queueName),
            $metadata
        );

        try {
            $decoded = json_decode($serializedPayload, true, 512, JSON_THROW_ON_ERROR);
            $decoded['data']['isolation_command_seal'] = app(SlTpExecutionIsolation::class)
                ->sealReservedSerializedCommand($decoded['data']['command'], $metadata);

            return json_encode($decoded, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new DomainException('The isolated SL/TP job payload seal could not be encoded.', 0, $exception);
        }
    }
}
