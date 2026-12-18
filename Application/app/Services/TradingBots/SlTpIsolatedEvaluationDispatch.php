<?php

namespace App\Services\TradingBots;

use App\Jobs\ProcessSymbolBotsJob;
use App\Models\SymbolPrice;
use DomainException;
use Illuminate\Contracts\Queue\Factory as QueueFactory;
use JsonException;

/**
 * Dispatches only authenticated, position-specific TESTNET evaluation snapshots.
 * Does not evaluate signals, reconcile positions or submit exchange orders.
 */
final class SlTpIsolatedEvaluationDispatch
{
    public function __construct(
        private readonly SlTpExecutionIsolation $isolation,
        private readonly SlTpIsolatedMarketScope $scope,
        private readonly QueueFactory $queues
    ) {
    }

    public function dispatch(string $runId): int
    {
        // Validates both configured accounts and resolved endpoints before any queue write.
        $markets = $this->scope->openMarkets($runId);
        $snapshots = [];

        // Verify all fresh price evidence before acquiring any position ownership.
        foreach ($markets as $targetId => $market) {
            $positionId = (int) $market['position']->getKey();
            $identity = $market['market_identity'];
            $cached = SymbolPrice::query()->where($identity)->first();

            if (!$cached instanceof SymbolPrice) {
                throw new DomainException('An isolated SL/TP market has no collected cached price.');
            }

            $this->isolation->assertRecentlyCollectedMarketPrice(
                $runId, (int) $targetId, $positionId, $identity, $cached
            );
            $snapshots[(int) $targetId] = [
                'market' => $market,
                'position_id' => $positionId,
                'identity' => $identity,
            ];
        }

        foreach ($snapshots as $targetId => $snapshot) {
            $market = $snapshot['market'];
            $this->isolation->claimPosition(
                $runId,
                $market['bot'],
                $market['target'],
                $market['target']->exchangeApiKey,
                $market['target']->exchangeApiKey->exchange,
                $market['position'],
                $snapshot['identity']
            );
        }

        $queueName = $this->isolation->queueName($runId);
        $connection = $this->queues->connection('database');
        $dispatched = 0;

        foreach ($snapshots as $targetId => $snapshot) {
            // A stopped run, a replacement position or a price update invalidates dispatch.
            $this->scope->assertMarketStillCurrent(
                $runId, $targetId, $snapshot['position_id'], $snapshot['identity']
            );
            $cached = SymbolPrice::query()->where($snapshot['identity'])->first();
            if (!$cached instanceof SymbolPrice) {
                throw new DomainException('An isolated SL/TP cached price disappeared before dispatch.');
            }
            $this->isolation->assertRecentlyCollectedMarketPrice(
                $runId, $targetId, $snapshot['position_id'], $snapshot['identity'], $cached
            );

            $expectedPositions = [$targetId => $snapshot['position_id']];
            $authority = $this->isolation->issueRunEnvelope(
                $runId, ProcessSymbolBotsJob::class,
                $expectedPositions, [$targetId => $snapshot['identity']]
            );
            $metadata = [
                'run_id' => $runId,
                'queue' => $queueName,
                'job_class' => ProcessSymbolBotsJob::class,
                'expected_position_ids' => $expectedPositions,
                'envelope' => $authority['envelope'],
            ];

            $job = new ProcessSymbolBotsJob(
                $snapshot['identity']['exchange'],
                $snapshot['identity']['symbol'],
                [SlTpExecutionIsolation::BOT_ID],
                [$targetId],
                $metadata
            );
            $job->onConnection('database')->onQueue($queueName);

            // Use Laravel's standard job serializer, then add the inspector sidecar.
            // Never unserialize a queued payload to reconstruct authority.
            $payload = app(SlTpIsolatedQueuePayloadBuilder::class)
                ->buildEvaluationPayload($job, $queueName, $metadata);
            $connection->pushRaw($payload, $queueName);
            $dispatched++;
        }

        return $dispatched;
    }

    public static function attachAuthenticatedMetadata(string $payload, array $metadata): string
    {
        try {
            $decoded = json_decode($payload, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new DomainException('Laravel produced an invalid isolated job payload.', 0, $exception);
        }

        if (
            !is_array($decoded)
            || ($decoded['job'] ?? null) !== 'Illuminate\\Queue\\CallQueuedHandler@call'
            || ($decoded['displayName'] ?? null) !== ProcessSymbolBotsJob::class
            || ($decoded['data']['commandName'] ?? null) !== ProcessSymbolBotsJob::class
            || !is_string($decoded['data']['command'] ?? null)
            || !is_array($decoded['data'] ?? null)
            || !isset($metadata['run_id'], $metadata['queue'], $metadata['envelope'])
            || ($metadata['job_class'] ?? null) !== ProcessSymbolBotsJob::class
            || !is_array($metadata['expected_position_ids'] ?? null)
            || count($metadata['expected_position_ids']) !== 1
        ) {
            throw new DomainException('An isolated evaluation job or its authorization metadata is invalid.');
        }

        // Keep precisely the keys expected by the read-only queue inspector.
        $decoded['data']['isolation'] = $metadata;

        try {
            return json_encode($decoded, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new DomainException('An isolated evaluation job could not be serialized.', 0, $exception);
        }
    }
}
