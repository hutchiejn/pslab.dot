<?php

namespace Tests\Feature\TradingBots;

use App\Jobs\ProcessSymbolBotsJob;
use App\Jobs\RetryBotSlTpProtectionCleanup;
use App\Jobs\SyncClosedBotPosition;
use App\Models\Bot;
use App\Models\BotExecutionTarget;
use App\Models\BotPosition;
use App\Models\Exchange;
use App\Models\ExchangeApiKey;
use App\Models\SymbolPrice;
use App\Services\TradingBots\SlTpExecutionIsolation;
use App\Services\TradingBots\SlTpIsolatedEvaluationDispatch;
use App\Services\TradingBots\SlTpIsolatedQueuePayloadBuilder;
use DateTimeImmutable;
use DomainException;
use Illuminate\Cache\CacheManager;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Contracts\Queue\Job as ReservedJob;
use Illuminate\Support\Facades\Event;
use Mockery;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use JsonException;
use stdClass;
use Tests\TestCase;

class SlTpIsolationRunTest extends TestCase
{
    private const CONNECTION = 'sltp_isolation_test';

    private SlTpExecutionIsolation $isolation;
    private DateTimeImmutable $now;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        Queue::fake();

        config([
            'database.default' => self::CONNECTION,
            'database.connections.' . self::CONNECTION => [
                'driver' => 'sqlite',
                'database' => ':memory:',
                'prefix' => '',
                'foreign_key_constraints' => true,
            ],
            'cache.stores.database' => [
                'driver' => 'database',
                'table' => 'cache',
                'connection' => self::CONNECTION,
                'lock_connection' => self::CONNECTION,
            ],
            'queue.connections.database' => [
                'driver' => 'database',
                'connection' => self::CONNECTION,
                'table' => 'jobs',
                'queue' => 'default',
                'retry_after' => 420,
                'after_commit' => false,
            ],
        ]);

        $database = app(DatabaseManager::class);
        $database->purge(self::CONNECTION);
        $schema = $database->connection(self::CONNECTION)->getSchemaBuilder();

        $schema->create('cache', function (Blueprint $table): void {
            $table->string('key')->primary();
            $table->mediumText('value');
            $table->integer('expiration');
        });
        $schema->create('cache_locks', function (Blueprint $table): void {
            $table->string('key')->primary();
            $table->string('owner');
            $table->integer('expiration');
        });
        $schema->create('jobs', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->string('queue')->index();
            $table->longText('payload');
            $table->unsignedTinyInteger('attempts');
            $table->unsignedInteger('reserved_at')->nullable();
            $table->unsignedInteger('available_at');
            $table->unsignedInteger('created_at');
        });
        $schema->create('bot_order_executions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('bot_id');
            $table->unsignedBigInteger('bot_execution_target_id')->nullable();
            $table->unsignedBigInteger('bot_position_id')->nullable();
            $table->string('status', 30);
            $table->json('request_payload')->nullable();
            $table->timestamps();
        });
        $schema->create('bot_scale_in_executions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('bot_id');
            $table->unsignedBigInteger('bot_execution_target_id')->nullable();
            $table->unsignedBigInteger('bot_position_id')->nullable();
            $table->string('status', 30);
            $table->timestamps();
        });

        // Persisted model scopes are necessary for operator recovery: a
        // fabricated in-memory BotPosition must never authorize claim release.
        $schema->create('bots', function (Blueprint $table): void {
            $table->id();
            $table->string('symbol');
            $table->boolean('is_live');
            $table->boolean('status');
            $table->boolean('is_child_bot');
            $table->unsignedBigInteger('parent_bot_id')->nullable();
            $table->unsignedBigInteger('share_id')->nullable();
        });
        $schema->create('exchanges', function (Blueprint $table): void {
            $table->id();
            $table->string('driver');
            $table->string('market_type');
        });
        $schema->create('exchange_api_keys', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('exchange_id');
            $table->boolean('is_live');
        });
        $schema->create('bot_execution_targets', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('bot_id');
            $table->unsignedBigInteger('exchange_api_key_id');
            $table->boolean('enabled');
        });
        $schema->create('sl_tp_no_submission_recovery_audit_events', function (Blueprint $table): void {
            $table->id();
            $table->string('recovery_id', 36);
            $table->string('event_type', 32);
            $table->string('run_id', 36);
            $table->unsignedBigInteger('bot_id');
            $table->unsignedBigInteger('target_id');
            $table->unsignedBigInteger('position_id');
            $table->unsignedBigInteger('account_id');
            $table->char('claim_sha256', 64);
            $table->longText('evidence_ciphertext');
            $table->timestamp('recorded_at');
            $table->unique(['recovery_id', 'event_type'], 'sltp_recovery_unique_event');
        });
        $schema->create('bot_positions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('bot_id');
            $table->unsignedBigInteger('bot_execution_target_id');
            $table->decimal('price_exit', 24, 8)->nullable();
            $table->string('close_source')->nullable();
            $table->string('close_status')->nullable();
            $table->string('close_client_order_id')->nullable();
            $table->string('close_exchange_order_id')->nullable();
            $table->dateTime('close_requested_at')->nullable();
            $table->json('native_protection')->nullable();
        });

        app(CacheManager::class)->forgetDriver('database');
        $this->isolation = app(SlTpExecutionIsolation::class);
        $this->now = new DateTimeImmutable('now');
    }

    protected function tearDown(): void
    {
        app(CacheManager::class)->forgetDriver('database');
        app(DatabaseManager::class)->purge(self::CONNECTION);

        parent::tearDown();
    }

    public function test_worker_accepts_authenticated_isolated_evaluation_with_current_run_and_claim(): void
    {
        $run = $this->startRun();
        $authority = $this->issueEvaluationEnvelope($run['run_id'], $this->now);
        $metadata = [
            'run_id' => $run['run_id'],
            'queue' => $run['queue'],
            'job_class' => ProcessSymbolBotsJob::class,
            'expected_position_ids' => [9 => 901],
            'envelope' => $authority['envelope'],
        ];
        $job = new ProcessSymbolBotsJob(
            $this->marketIdentity(9)['exchange'],
            $this->marketIdentity(9)['symbol'],
            [SlTpExecutionIsolation::BOT_ID],
            [9],
            $metadata
        );
        $job->onConnection('database')->onQueue($run['queue']);
        $raw = app(SlTpIsolatedQueuePayloadBuilder::class)->buildEvaluationPayload(
            $job,
            $run['queue'],
            $metadata
        );

        $reserved = Mockery::mock(ReservedJob::class);
        $reserved->shouldReceive('getQueue')->andReturn($run['queue']);
        $reserved->shouldReceive('getRawBody')->andReturn($raw);

        Event::dispatch(new JobProcessing('database', $reserved));

        $this->assertIsString($raw);
        $this->assertSame(SlTpExecutionIsolation::STATE_ACTIVE, $this->isolation->runStatus($run['run_id'])['state']);
        Queue::assertNothingPushed();
        Http::assertNothingSent();
    }

    public function test_collected_market_price_evidence_is_bound_to_the_exact_run_target_and_position(): void
    {
        $run = $this->startRun();
        $market = $this->priceCacheRecord(9);
        $now = $this->now->modify('+1 second');

        $this->isolation->recordCollectedMarketPrice(
            $run['run_id'], 9, 901, $this->marketIdentity(9), $market, $now
        );
        $this->isolation->assertRecentlyCollectedMarketPrice(
            $run['run_id'], 9, 901, $this->marketIdentity(9), $market, $now
        );
        $this->addToAssertionCount(1);

        $this->assertRejected(fn () => $this->isolation->assertRecentlyCollectedMarketPrice(
            $run['run_id'], 10, 1001, $this->marketIdentity(10), $market, $now
        ));
        $this->assertRejected(fn () => $this->isolation->assertRecentlyCollectedMarketPrice(
            $run['run_id'], 9, 902, $this->marketIdentity(9), $market, $now
        ));
    }

    public function test_collected_price_evidence_rejects_modified_price_and_expired_authority(): void
    {
        $run = $this->startRun();
        $market = $this->priceCacheRecord(9);
        $now = $this->now->modify('+1 second');

        $this->isolation->recordCollectedMarketPrice(
            $run['run_id'], 9, 901, $this->marketIdentity(9), $market, $now
        );
        $altered = clone $market;
        $altered->current_price = '99001.00000000';

        $this->assertRejected(fn () => $this->isolation->assertRecentlyCollectedMarketPrice(
            $run['run_id'], 9, 901, $this->marketIdentity(9), $altered, $now
        ));
        $this->assertRejected(fn () => $this->isolation->assertRecentlyCollectedMarketPrice(
            $run['run_id'], 9, 901, $this->marketIdentity(9), $market, $now->modify('+121 seconds')
        ));
    }

    public function test_terminal_run_cannot_record_new_market_price_evidence(): void
    {
        $run = $this->startRun();
        $stopped = $this->isolation->transitionRun(
            $run['run_id'], SlTpExecutionIsolation::STATE_FAILED, $this->now->modify('+1 second')
        );
        $this->assertSame(SlTpExecutionIsolation::STATE_FAILED, $stopped['state']);
        $this->assertRejected(fn () => $this->isolation->recordCollectedMarketPrice(
            $run['run_id'], 9, 901, $this->marketIdentity(9),
            $this->priceCacheRecord(9), $this->now->modify('+2 seconds')
        ));
    }

    private function priceCacheRecord(int $targetId): SymbolPrice
    {
        $market = new SymbolPrice();
        $market->forceFill($this->marketIdentity($targetId) + [
            'id' => $targetId === 9 ? 101 : 102,
            'current_price' => '82335.00000000',
            'current_price_updated_at' => $this->now->format('Y-m-d H:i:s'),
        ]);

        return $market;
    }

    public function test_preflight_is_read_only_and_start_creates_a_stable_run_identity(): void
    {
        $this->assertSame(0, $this->table('cache')->count());
        $this->assertSame(0, $this->table('jobs')->count());

        $preflight = $this->isolation->preflight();

        $this->assertSame('database', $preflight['cache_store']);
        $this->assertSame('database', $preflight['queue_connection']);
        $this->assertSame(0, $this->table('cache')->count());

        $run = $this->isolation->startRun($this->now);
        $status = $this->isolation->runStatus($run['run_id'], $this->now->modify('+1 second'));

        $this->assertSame(SlTpExecutionIsolation::STATE_ACTIVE, $status['state']);
        $this->assertSame($run['queue'], $status['queue']);
        $this->assertSame($this->isolation->queueName($run['run_id']), $status['queue']);
        $this->assertSame(1, $this->table('cache')->count());
        $this->assertSame(0, $this->table('jobs')->count());
        Queue::assertNothingPushed();
        Http::assertNothingSent();
    }

    public function test_draining_preserves_identity_and_completion_remains_fail_closed(): void
    {
        $run = $this->startRun();
        $recorded = $this->recordClose($run['run_id'], 9);
        $draining = $this->isolation->stopRun($run['run_id'], $this->now->modify('+2 seconds'));

        $this->assertSame(SlTpExecutionIsolation::STATE_ACTIVE, $recorded['state']);
        $this->assertSame(SlTpExecutionIsolation::STATE_DRAINING, $draining['state']);
        $this->assertSame($run['run_id'], $draining['run_id']);
        $this->assertSame($run['queue'], $draining['queue']);
        $this->assertRejected(fn () => $this->isolation->transitionRun(
            $run['run_id'],
            SlTpExecutionIsolation::STATE_COMPLETED,
            $this->now->modify('+3 seconds')
        ));
    }

    public function test_active_run_authorizes_only_its_scoped_evaluation(): void
    {
        $run = $this->startRun();
        $issued = $this->issueEvaluationEnvelope(
            $run['run_id'],
            $this->now->modify('+1 second')
        );
        [$bot, $target, $account, $exchange, $position] = $this->context(9);

        $this->isolation->assertExecution(
            $issued['envelope'],
            $issued['queue'],
            ProcessSymbolBotsJob::class,
            $bot,
            $target,
            $account,
            $exchange,
            $position,
            $this->marketIdentity(9),
            $this->now->modify('+2 seconds')
        );

        $this->addToAssertionCount(1);
    }

    public function test_one_run_exclusively_claims_a_position_and_repeats_idempotently(): void
    {
        $run = $this->startRun();
        $first = $this->claimOpenPosition($run['run_id'], 9, 901, $this->now->modify('+1 second'));
        $repeated = $this->claimOpenPosition($run['run_id'], 9, 901, $this->now->modify('+2 seconds'));

        $this->assertSame($run['run_id'], $first['run_id']);
        $this->assertSame($first, $repeated);
        $this->assertSame(901, $first['position_id']);
        $this->assertSame('owned', $first['state']);
    }

    public function test_competing_runs_cannot_claim_the_same_position(): void
    {
        $owner = $this->startRun();
        $competitor = $this->startRun($this->now->modify('+1 second'));
        $claimed = $this->claimOpenPosition($owner['run_id'], 9, 901, $this->now->modify('+2 seconds'));

        $this->assertRejected(fn () => $this->claimOpenPosition(
            $competitor['run_id'],
            9,
            901,
            $this->now->modify('+3 seconds')
        ));
        $this->assertSame($owner['run_id'], $claimed['run_id']);
        $this->assertSame(
            $owner['run_id'],
            $this->storedClaim(9, 901)['run_id']
        );
    }

    public function test_concurrent_claim_lock_allows_only_one_owner(): void
    {
        $owner = $this->startRun();
        $competitor = $this->startRun($this->now->modify('+1 second'));
        $claimLock = $this->cacheStore()->lock($this->claimCacheKey(9, 901) . ':lock', 10);

        $this->assertTrue($claimLock->get());

        try {
            $this->assertRejected(fn () => $this->claimOpenPosition(
                $competitor['run_id'],
                9,
                901,
                $this->now->modify('+2 seconds')
            ));
            $this->assertNull($this->cacheStore()->get($this->claimCacheKey(9, 901)));
        } finally {
            $claimLock->release();
        }

        $claimed = $this->claimOpenPosition($owner['run_id'], 9, 901, $this->now->modify('+3 seconds'));

        $this->assertRejected(fn () => $this->claimOpenPosition(
            $competitor['run_id'],
            9,
            901,
            $this->now->modify('+4 seconds')
        ));
        $this->assertSame($owner['run_id'], $claimed['run_id']);
    }

    public function test_approved_positions_are_independent_and_replacements_need_their_own_claim(): void
    {
        $run = $this->startRun();
        $binance = $this->claimOpenPosition($run['run_id'], 9, 901, $this->now->modify('+1 second'));
        $bitget = $this->claimOpenPosition($run['run_id'], 10, 1001, $this->now->modify('+2 seconds'));

        $this->assertSame(901, $binance['position_id']);
        $this->assertSame(1001, $bitget['position_id']);
        $this->assertRejected(fn () => $this->isolation->issueRunEnvelope(
            $run['run_id'],
            ProcessSymbolBotsJob::class,
            [9 => 902],
            [9 => $this->marketIdentity(9)],
            $this->now->modify('+3 seconds')
        ));
    }

    public function test_claims_reject_unapproved_targets_live_accounts_and_changed_identity(): void
    {
        $run = $this->startRun();
        [$bot, $target, $account, $exchange, $position] = $this->context(9);
        $unapprovedTarget = clone $target;
        $unapprovedTarget->id = 11;
        $liveAccount = clone $account;
        $liveAccount->is_live = true;
        $changedTarget = clone $target;
        $changedTarget->exchange_api_key_id = 6;

        foreach ([
            [$unapprovedTarget, $account],
            [$target, $liveAccount],
            [$changedTarget, $account],
        ] as [$candidateTarget, $candidateAccount]) {
            $this->assertRejected(fn () => $this->isolation->claimPosition(
                $run['run_id'],
                $bot,
                $candidateTarget,
                $candidateAccount,
                $exchange,
                $position,
                $this->marketIdentity(9),
                $this->now->modify('+1 second')
            ));
        }
    }

    public function test_draining_and_terminal_or_expired_runs_cannot_create_claims(): void
    {
        $draining = $this->startRun();
        $this->recordClose($draining['run_id'], 9);
        $this->isolation->stopRun($draining['run_id'], $this->now->modify('+2 seconds'));
        $this->assertRejected(fn () => $this->claimOpenPosition(
            $draining['run_id'],
            10,
            1001,
            $this->now->modify('+3 seconds')
        ));

        $revoked = $this->startRun($this->now->modify('+4 seconds'));
        $this->isolation->stopRun($revoked['run_id'], $this->now->modify('+5 seconds'));
        $this->assertRejected(fn () => $this->claimOpenPosition(
            $revoked['run_id'],
            10,
            1002,
            $this->now->modify('+6 seconds')
        ));

        $failed = $this->startRun($this->now->modify('+7 seconds'));
        $this->isolation->transitionRun(
            $failed['run_id'],
            SlTpExecutionIsolation::STATE_FAILED,
            $this->now->modify('+8 seconds')
        );
        $this->assertRejected(fn () => $this->claimOpenPosition(
            $failed['run_id'],
            10,
            1003,
            $this->now->modify('+9 seconds')
        ));

        $expired = $this->startRun($this->now->modify('+10 seconds'));
        $this->assertRejected(fn () => $this->claimOpenPosition(
            $expired['run_id'],
            10,
            1004,
            $this->now->modify('+' . (SlTpExecutionIsolation::RUN_TTL_SECONDS + 11) . ' seconds')
        ));
    }

    public function test_expired_owner_claims_remain_non_transferable(): void
    {
        $owner = $this->startRun();
        $this->claimOpenPosition($owner['run_id'], 9, 901, $this->now->modify('+1 second'));
        $this->mutateStoredClaim(9, 901, function (array $claim): array {
            $claim['owner_run_created_at'] = $this->now->modify('-7 hours')->getTimestamp();
            $claim['owner_evaluation_expires_at'] = $claim['owner_run_created_at']
                + SlTpExecutionIsolation::EVALUATION_WINDOW_SECONDS;
            $claim['owner_run_expires_at'] = $claim['owner_run_created_at']
                + SlTpExecutionIsolation::RUN_TTL_SECONDS;
            $claim['claimed_at'] = $claim['owner_run_created_at'] + 1;

            return $claim;
        });
        $competitor = $this->startRun($this->now->modify('+2 seconds'));

        $this->assertRejected(fn () => $this->claimOpenPosition(
            $competitor['run_id'],
            9,
            901,
            $this->now->modify('+3 seconds')
        ));
        $this->assertSame($owner['run_id'], $this->storedClaim(9, 901)['run_id']);
    }

    public function test_corrupted_or_unknown_claims_fail_closed_and_release_locks(): void
    {
        $run = $this->startRun();
        $this->claimOpenPosition($run['run_id'], 9, 901, $this->now->modify('+1 second'));
        $this->cacheStore()->forever($this->claimCacheKey(9, 901), 'corrupted');

        $this->assertRejected(fn () => $this->claimOpenPosition(
            $run['run_id'],
            9,
            901,
            $this->now->modify('+2 seconds')
        ));
        $this->assertLockIsAvailable('sltp-isolation-run:' . $run['run_id'] . ':lock');
        $this->assertLockIsAvailable($this->claimCacheKey(9, 901) . ':lock');

        $this->claimOpenPosition($run['run_id'], 10, 1001, $this->now->modify('+3 seconds'));
        $this->mutateStoredClaim(10, 1001, function (array $claim): array {
            $claim['state'] = 'unknown';

            return $claim;
        });

        $this->assertRejected(fn () => $this->claimOpenPosition(
            $run['run_id'],
            10,
            1001,
            $this->now->modify('+4 seconds')
        ));
        $this->assertLockIsAvailable($this->claimCacheKey(10, 1001) . ':lock');
    }

    public function test_failed_run_is_terminal_and_cannot_authorize_evaluation(): void
    {
        $run = $this->startRun();
        $failed = $this->isolation->transitionRun(
            $run['run_id'],
            SlTpExecutionIsolation::STATE_FAILED,
            $this->now->modify('+1 second')
        );

        $this->assertSame(SlTpExecutionIsolation::STATE_FAILED, $failed['state']);
        $this->assertRejected(fn () => $this->issueEvaluationEnvelope(
            $run['run_id'],
            $this->now->modify('+2 seconds')
        ));
        $this->assertRejected(fn () => $this->isolation->transitionRun(
            $run['run_id'],
            SlTpExecutionIsolation::STATE_ACTIVE,
            $this->now->modify('+3 seconds')
        ));
    }

    public function test_invalid_state_transitions_fail_closed(): void
    {
        $run = $this->startRun();

        $this->assertRejected(fn () => $this->isolation->transitionRun(
            $run['run_id'],
            SlTpExecutionIsolation::STATE_COMPLETED,
            $this->now->modify('+1 second')
        ));
        $this->assertRejected(fn () => $this->isolation->transitionRun(
            $run['run_id'],
            SlTpExecutionIsolation::STATE_DRAINING,
            $this->now->modify('+1 second')
        ));

        $revoked = $this->isolation->stopRun($run['run_id'], $this->now->modify('+2 seconds'));

        $this->assertSame(SlTpExecutionIsolation::STATE_REVOKED, $revoked['state']);
        $this->assertRejected(fn () => $this->isolation->transitionRun(
            $run['run_id'],
            SlTpExecutionIsolation::STATE_ACTIVE,
            $this->now->modify('+3 seconds')
        ));
    }

    public function test_missing_and_expired_runs_are_rejected(): void
    {
        $this->assertRejected(fn () => $this->isolation->runStatus(
            $this->isolation->newRunId(),
            $this->now
        ));

        $run = $this->startRun();

        $this->assertRejected(fn () => $this->isolation->runStatus(
            $run['run_id'],
            $this->now->modify('+' . SlTpExecutionIsolation::RUN_TTL_SECONDS . ' seconds')
        ));
    }

    public function test_revocation_blocks_new_evaluation_authorization(): void
    {
        $run = $this->startRun();
        $revoked = $this->isolation->stopRun($run['run_id'], $this->now->modify('+1 second'));

        $this->assertSame(SlTpExecutionIsolation::STATE_REVOKED, $revoked['state']);
        $this->assertRejected(fn () => $this->issueEvaluationEnvelope(
            $run['run_id'],
            $this->now->modify('+2 seconds')
        ));
    }

    public function test_draining_blocks_new_evaluations_and_submitted_closes(): void
    {
        $run = $this->startRun();
        $this->recordClose($run['run_id'], 9);
        $draining = $this->isolation->stopRun($run['run_id'], $this->now->modify('+2 seconds'));

        $this->assertSame(SlTpExecutionIsolation::STATE_DRAINING, $draining['state']);
        $this->assertRejected(fn () => $this->issueEvaluationEnvelope(
            $run['run_id'],
            $this->now->modify('+3 seconds')
        ));
        $this->assertRejected(fn () => $this->recordClose(
            $run['run_id'],
            10,
            $this->now->modify('+3 seconds')
        ));
    }

    public function test_draining_can_issue_fresh_recovery_for_only_the_recorded_close(): void
    {
        $run = $this->startRun();
        $this->recordClose($run['run_id'], 9);
        $this->isolation->stopRun($run['run_id'], $this->now->modify('+2 seconds'));
        $issued = $this->isolation->issueRunEnvelope(
            $run['run_id'],
            SyncClosedBotPosition::class,
            [9 => 901],
            [9 => $this->marketIdentity(9)],
            $this->now->modify('+121 seconds')
        );
        [$bot, $target, $account, $exchange, $position] = $this->context(9, true);

        $this->isolation->assertExecution(
            $issued['envelope'],
            $issued['queue'],
            SyncClosedBotPosition::class,
            $bot,
            $target,
            $account,
            $exchange,
            $position,
            $this->marketIdentity(9),
            $this->now->modify('+122 seconds')
        );

        $this->addToAssertionCount(1);
        $this->assertRejected(fn () => $this->isolation->issueRunEnvelope(
            $run['run_id'],
            SyncClosedBotPosition::class,
            [9 => 902],
            [9 => $this->marketIdentity(9)],
            $this->now->modify('+123 seconds')
        ));
    }

    public function test_recovery_rejects_replacement_or_missing_close_identity(): void
    {
        $run = $this->startRun();
        $this->recordClose($run['run_id'], 9);
        $this->isolation->stopRun($run['run_id'], $this->now->modify('+2 seconds'));
        $issued = $this->isolation->issueRunEnvelope(
            $run['run_id'],
            SyncClosedBotPosition::class,
            [9 => 901],
            [9 => $this->marketIdentity(9)],
            $this->now->modify('+3 seconds')
        );
        [$bot, $target, $account, $exchange, $replacement] = $this->context(9, true);
        $replacement->close_client_order_id = 'replacement-close-identity';

        $this->assertRejected(fn () => $this->isolation->assertExecution(
            $issued['envelope'],
            $issued['queue'],
            SyncClosedBotPosition::class,
            $bot,
            $target,
            $account,
            $exchange,
            $replacement,
            $this->marketIdentity(9),
            $this->now->modify('+4 seconds')
        ));

        $secondRun = $this->startRun($this->now->modify('+5 seconds'));
        [, , , , $missingIdentity] = $this->context(9, true);
        $missingIdentity->id = 902;
        $missingIdentity->close_client_order_id = null;

        $this->assertRejected(fn () => $this->recordCloseWithContext(
            $secondRun['run_id'],
            9,
            $missingIdentity,
            $this->now->modify('+6 seconds')
        ));
    }

    public function test_submitted_close_record_rejects_wrong_scope_or_live_accounts(): void
    {
        $run = $this->startRun();
        [$bot, $target, $account, $exchange, $position] = $this->context(9, true);
        $this->claimOpenPosition($run['run_id'], 9, 901, $this->now);

        $wrongBot = clone $bot;
        $wrongBot->id = 8;
        $wrongTarget = clone $target;
        $wrongTarget->id = 11;
        $wrongAccount = clone $account;
        $wrongAccount->id = 6;
        $liveAccount = clone $account;
        $liveAccount->is_live = true;
        $wrongExchange = clone $exchange;
        $wrongExchange->driver = Exchange::DRIVER_BITGET_FUTURES;

        foreach ([
            [$wrongBot, $target, $account, $exchange],
            [$bot, $wrongTarget, $account, $exchange],
            [$bot, $target, $wrongAccount, $exchange],
            [$bot, $target, $liveAccount, $exchange],
            [$bot, $target, $account, $wrongExchange],
        ] as [$candidateBot, $candidateTarget, $candidateAccount, $candidateExchange]) {
            $this->assertRejected(fn () => $this->isolation->recordSubmittedClose(
                $run['run_id'],
                $candidateBot,
                $candidateTarget,
                $candidateAccount,
                $candidateExchange,
                $position,
                $this->marketIdentity(9),
                $this->now->modify('+1 second')
            ));
        }
    }

    public function test_queue_inspection_reports_allowed_jobs_without_consuming_any_queue(): void
    {
        $run = $this->startRun();
        $authorization = $this->queueAuthorization(
            $run,
            ProcessSymbolBotsJob::class,
            $this->now
        );
        $isolatedJobId = $this->insertJob(
            $run['queue'],
            ProcessSymbolBotsJob::class,
            2,
            $this->now->getTimestamp() - 1,
            null,
            $authorization
        );
        $unrelatedJobId = $this->insertJob(
            'default',
            stdClass::class,
            0,
            $this->now->getTimestamp() + 60
        );
        $before = $this->table('jobs')->orderBy('id')->get()->map(fn ($row) => (array) $row)->all();

        $inspection = $this->isolation->inspectQueue($run['run_id'], $this->now);
        $after = $this->table('jobs')->orderBy('id')->get()->map(fn ($row) => (array) $row)->all();

        $this->assertCount(1, $inspection['jobs']);
        $this->assertSame($isolatedJobId, $inspection['jobs'][0]['id']);
        $this->assertSame(ProcessSymbolBotsJob::class, $inspection['jobs'][0]['job_class']);
        $this->assertSame(2, $inspection['jobs'][0]['attempts']);
        $this->assertSame('available', $inspection['jobs'][0]['reservation_state']);
        $this->assertTrue($inspection['concurrent_insertion_possible']);
        $this->assertSame($before, $after);
        $this->assertNotNull($this->table('jobs')->find($unrelatedJobId));
    }

    public function test_queue_inspection_rejects_unknown_and_malformed_jobs(): void
    {
        $unknownRun = $this->startRun();
        $this->insertJob($unknownRun['queue'], stdClass::class);

        $this->assertRejected(fn () => $this->isolation->inspectQueue(
            $unknownRun['run_id'],
            $this->now
        ));

        $malformedRun = $this->startRun($this->now->modify('+1 second'));
        $this->table('jobs')->insert([
            'queue' => $malformedRun['queue'],
            'payload' => '{invalid',
            'attempts' => 0,
            'reserved_at' => null,
            'available_at' => $this->now->getTimestamp(),
            'created_at' => $this->now->getTimestamp(),
        ]);

        $this->assertRejected(fn () => $this->isolation->inspectQueue(
            $malformedRun['run_id'],
            $this->now->modify('+1 second')
        ));

        $unauthorizedRun = $this->startRun($this->now->modify('+2 seconds'));
        $this->insertJob($unauthorizedRun['queue'], ProcessSymbolBotsJob::class);

        $this->assertRejected(fn () => $this->isolation->inspectQueue(
            $unauthorizedRun['run_id'],
            $this->now->modify('+2 seconds')
        ));
    }

    public function test_queue_inspection_rejects_inconsistent_authenticated_metadata(): void
    {
        $run = $this->startRun();
        $authorization = $this->queueAuthorization($run, ProcessSymbolBotsJob::class, $this->now);

        foreach ([
            array_merge($authorization, ['queue' => $run['queue'] . '-wrong']),
            array_merge($authorization, ['run_id' => $this->isolation->newRunId()]),
            array_merge($authorization, ['expected_position_ids' => [9 => 902]]),
            array_merge($authorization, ['job_class' => SyncClosedBotPosition::class]),
        ] as $invalidAuthorization) {
            $jobId = $this->insertJob(
                $run['queue'],
                ProcessSymbolBotsJob::class,
                isolation: $invalidAuthorization
            );

            $this->assertRejected(fn () => $this->isolation->inspectQueue($run['run_id'], $this->now));
            $this->table('jobs')->where('id', $jobId)->delete();
        }

        $payload = json_decode(
            $this->queuePayload(ProcessSymbolBotsJob::class, $authorization),
            true,
            512,
            JSON_THROW_ON_ERROR
        );
        $payload['data']['command'] = 'not-serialized';
        $this->table('jobs')->insert([
            'queue' => $run['queue'],
            'payload' => json_encode($payload, JSON_THROW_ON_ERROR),
            'attempts' => 0,
            'reserved_at' => null,
            'available_at' => $this->now->getTimestamp(),
            'created_at' => $this->now->getTimestamp(),
        ]);

        $this->assertRejected(fn () => $this->isolation->inspectQueue($run['run_id'], $this->now));
    }

    /**
     * Old isolated jobs lacking the post-deployment command seal must not be
     * reported safe by queue-check, even with an authentic run envelope.
     */
    public function test_queue_inspection_rejects_unsigned_legacy_job_without_consuming_it(): void
    {
        $run = $this->startRun();
        $authorization = $this->queueAuthorization($run, ProcessSymbolBotsJob::class, $this->now);
        $payload = json_decode(
            $this->queuePayload(ProcessSymbolBotsJob::class, $authorization),
            true, 512, JSON_THROW_ON_ERROR
        );
        unset($payload['data']['isolation_command_seal']);
        $raw = json_encode($payload, JSON_THROW_ON_ERROR);
        $id = $this->insertRawIsolationJob($run['queue'], $raw);

        $this->assertRejected(fn () => $this->isolation->inspectQueue($run['run_id'], $this->now));
        $this->assertSame($raw, $this->table('jobs')->find($id)->payload);
        $this->assertSame(0, $this->table('jobs')->whereNotNull('reserved_at')->count());
        Http::assertNothingSent();
    }

    public function test_queue_inspection_rejects_forged_and_modified_command_seals(): void
    {
        $run = $this->startRun();
        $authorization = $this->queueAuthorization($run, ProcessSymbolBotsJob::class, $this->now);
        $original = json_decode(
            $this->queuePayload(ProcessSymbolBotsJob::class, $authorization),
            true, 512, JSON_THROW_ON_ERROR
        );

        $invalid = $original;
        $invalid['data']['isolation_command_seal'] = 'forged-seal';
        $forgedId = $this->insertRawIsolationJob(
            $run['queue'], json_encode($invalid, JSON_THROW_ON_ERROR)
        );
        $this->assertRejected(fn () => $this->isolation->inspectQueue($run['run_id'], $this->now));
        $this->table('jobs')->where('id', $forgedId)->delete();

        $invalid = $original;
        $invalid['data']['command'] = str_replace(
            'BTCUSDT', 'ETHUSDT', $original['data']['command']
        );
        $this->assertNotSame($original['data']['command'], $invalid['data']['command']);
        $changedId = $this->insertRawIsolationJob(
            $run['queue'], json_encode($invalid, JSON_THROW_ON_ERROR)
        );
        $this->assertRejected(fn () => $this->isolation->inspectQueue($run['run_id'], $this->now));
        $this->assertNotNull($this->table('jobs')->find($changedId));
        Http::assertNothingSent();
    }

    /** Only inserts a mocked database queue row; it never runs the job. */
    private function insertRawIsolationJob(string $queue, string $raw): int
    {
        return (int) $this->table('jobs')->insertGetId([
            'queue' => $queue,
            'payload' => $raw,
            'attempts' => 0,
            'reserved_at' => null,
            'available_at' => $this->now->getTimestamp(),
            'created_at' => $this->now->getTimestamp(),
        ]);
    }

    public function test_queue_inspection_reports_reserved_and_delayed_state(): void
    {
        $run = $this->startRun();
        $this->recordClose($run['run_id'], 9, $this->now);
        $syncAuthorization = $this->queueAuthorization(
            $run,
            SyncClosedBotPosition::class,
            $this->now->modify('+1 second')
        );
        $cleanupAuthorization = $this->queueAuthorization(
            $run,
            RetryBotSlTpProtectionCleanup::class,
            $this->now->modify('+1 second')
        );
        $this->insertJob(
            $run['queue'],
            SyncClosedBotPosition::class,
            1,
            $this->now->getTimestamp() - 10,
            $this->now->getTimestamp() - 5,
            $syncAuthorization
        );
        $this->insertJob(
            $run['queue'],
            RetryBotSlTpProtectionCleanup::class,
            0,
            $this->now->getTimestamp() + 60,
            null,
            $cleanupAuthorization
        );

        $inspection = $this->isolation->inspectQueue($run['run_id'], $this->now->modify('+1 second'));

        $this->assertSame(['reserved', 'delayed'], array_column(
            $inspection['jobs'],
            'reservation_state'
        ));
    }

    public function test_actual_laravel_serialization_and_isolation_sidecar_pass_read_only_inspection(): void
    {
        $run = $this->startRun();
        $authority = $this->queueAuthorization(
            $run, ProcessSymbolBotsJob::class, $this->now->modify('+1 second')
        );
        $metadata = [
            'run_id' => $authority['run_id'],
            'queue' => $authority['queue'],
            'job_class' => $authority['job_class'],
            'expected_position_ids' => $authority['expected_position_ids'],
            'envelope' => $authority['envelope'],
        ];
        $job = new ProcessSymbolBotsJob(
            Exchange::DRIVER_BINANCE_FUTURES, 'BTCUSDT', [7], [9], $metadata
        );
        $job->onConnection('database')->onQueue($run['queue']);
        $signedPayload = app(SlTpIsolatedQueuePayloadBuilder::class)
            ->buildEvaluationPayload($job, $run['queue'], $metadata);
        $decoded = json_decode($signedPayload, true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame($metadata, $decoded['data']['isolation']);
        $this->assertSame(ProcessSymbolBotsJob::class, $decoded['data']['commandName']);
        $this->table('jobs')->insert([
            'queue' => $run['queue'],
            'payload' => $signedPayload,
            'attempts' => 0,
            'reserved_at' => null,
            'available_at' => $this->now->getTimestamp(),
            'created_at' => $this->now->getTimestamp(),
        ]);

        $inspection = $this->isolation->inspectQueue($run['run_id'], $this->now->modify('+1 second'));
        $this->assertCount(1, $inspection['jobs']);
        $this->assertSame([9 => 901], $inspection['jobs'][0]['expected_position_ids']);
        $this->assertSame(0, $this->table('jobs')->whereNotNull('reserved_at')->count());
        Http::assertNothingSent();
    }

    public function test_isolated_payload_builder_rejects_queue_and_job_metadata_mismatches(): void
    {
        $run = $this->startRun();
        $authority = $this->queueAuthorization(
            $run, ProcessSymbolBotsJob::class, $this->now->modify('+1 second')
        );
        $metadata = [
            'run_id' => $authority['run_id'],
            'queue' => $authority['queue'],
            'job_class' => $authority['job_class'],
            'expected_position_ids' => $authority['expected_position_ids'],
            'envelope' => $authority['envelope'],
        ];
        $job = new ProcessSymbolBotsJob(
            Exchange::DRIVER_BINANCE_FUTURES, 'BTCUSDT', [7], [9], $metadata
        );
        $job->onConnection('database')->onQueue($run['queue']);
        $builder = app(SlTpIsolatedQueuePayloadBuilder::class);

        $this->assertRejected(fn () => $builder->buildEvaluationPayload(
            $job, 'default', $metadata
        ));
        $this->assertRejected(fn () => $builder->buildEvaluationPayload(
            $job, $run['queue'], array_replace($metadata, ['envelope' => 'altered'])
        ));
        $job->executionTargetIds = [10];
        $this->assertRejected(fn () => $builder->buildEvaluationPayload(
            $job, $run['queue'], $metadata
        ));

        $this->assertSame(0, $this->table('jobs')->count());
        Http::assertNothingSent();
    }

    public function test_payload_sidecar_rejects_non_laravel_or_wrong_class_data(): void
    {
        $metadata = [
            'run_id' => (string) Str::uuid(),
            'queue' => 'sltp-isolated-testnet-' . Str::uuid(),
            'job_class' => ProcessSymbolBotsJob::class,
            'expected_position_ids' => [9 => 901],
            'envelope' => 'untrusted',
        ];
        $this->assertRejected(fn () => SlTpIsolatedEvaluationDispatch::attachAuthenticatedMetadata(
            '{broken json', $metadata
        ));
        $this->assertRejected(fn () => SlTpIsolatedEvaluationDispatch::attachAuthenticatedMetadata(
            json_encode([
                'job' => 'Illuminate\\Queue\\CallQueuedHandler@call',
                'displayName' => SyncClosedBotPosition::class,
                'data' => [
                    'commandName' => SyncClosedBotPosition::class,
                    'command' => serialize(new SyncClosedBotPosition(901)),
                ],
            ], JSON_THROW_ON_ERROR), $metadata
        ));
        Http::assertNothingSent();
    }

    public function test_artisan_preflight_is_read_only_and_rejects_arbitrary_actions(): void
    {
        $this->artisan('sl-tp:isolation-run', ['action' => 'preflight'])
            ->expectsOutputToContain('preflight passed')
            ->assertSuccessful();
        $this->assertSame(0, $this->table('cache')->count());
        $this->assertSame(0, $this->table('jobs')->count());

        $this->artisan('sl-tp:isolation-run', ['action' => 'unknown'])
            ->expectsOutputToContain('Unknown action')
            ->assertFailed();
    }

    public function test_artisan_start_creates_only_a_run_record(): void
    {
        $this->artisan('sl-tp:isolation-run', ['action' => 'start'])
            ->expectsOutputToContain('No jobs were dispatched')
            ->assertSuccessful();

        $this->assertSame(1, $this->table('cache')->count());
        $this->assertSame(0, $this->table('jobs')->count());
        Queue::assertNothingPushed();
        Http::assertNothingSent();
    }

    public function test_artisan_status_stop_and_queue_check_use_only_the_requested_run_queue(): void
    {
        $run = $this->startRun();
        $this->insertJob(
            $run['queue'],
            ProcessSymbolBotsJob::class,
            isolation: $this->queueAuthorization($run, ProcessSymbolBotsJob::class, $this->now)
        );
        $unrelatedId = $this->insertJob('default', stdClass::class);
        $before = $this->table('jobs')->orderBy('id')->get()->map(fn ($row) => (array) $row)->all();

        $this->artisan('sl-tp:isolation-run', [
            'action' => 'status',
            '--run' => $run['run_id'],
        ])->expectsOutputToContain($run['queue'])->assertSuccessful();
        $this->artisan('sl-tp:isolation-run', [
            'action' => 'queue-check',
            '--run' => $run['run_id'],
        ])->expectsOutputToContain(ProcessSymbolBotsJob::class)->assertSuccessful();
        $this->artisan('sl-tp:isolation-run', [
            'action' => 'stop',
            '--run' => $run['run_id'],
        ])->expectsOutputToContain('revoked')->assertSuccessful();

        $this->assertSame(
            SlTpExecutionIsolation::STATE_REVOKED,
            $this->isolation->runStatus($run['run_id'], $this->now)['state']
        );
        $this->assertSame(
            $before,
            $this->table('jobs')->orderBy('id')->get()->map(fn ($row) => (array) $row)->all()
        );
        $this->assertNotNull($this->table('jobs')->find($unrelatedId));
    }

    public function test_lifecycle_performs_no_http_exchange_order_webhook_or_queue_dispatch(): void
    {
        $run = $this->startRun();
        $this->recordClose($run['run_id'], 9);
        $this->isolation->stopRun($run['run_id'], $this->now->modify('+2 seconds'));
        $this->isolation->issueRunEnvelope(
            $run['run_id'],
            SyncClosedBotPosition::class,
            [9 => 901],
            [9 => $this->marketIdentity(9)],
            $this->now->modify('+3 seconds')
        );

        Queue::assertNothingPushed();
        Http::assertNothingSent();
        $this->assertSame(0, $this->table('jobs')->count());

        $serviceSource = file_get_contents((new \ReflectionClass($this->isolation))->getFileName());
        $commandSource = file_get_contents(app_path('Console/Commands/ManageSlTpIsolationRun.php'));

        foreach (['ExchangeManager', 'BotOrderExecutionService', 'dispatch(', 'Http::'] as $operation) {
            $this->assertStringNotContainsString($operation, $serviceSource);
            $this->assertStringNotContainsString($operation, $commandSource);
        }
    }

    /**
     * Safety baseline: stopping a run must never itself remove a claim.
     * An operator-only no-submission recovery must be separately authorized.
     */
    public function test_no_submission_stop_preserves_claim_until_explicit_recovery(): void
    {
        $run = $this->startRun();
        $this->claimOpenPosition($run['run_id'], 9, 901, $this->now->modify('+1 second'));

        $stopped = $this->isolation->stopRun($run['run_id'], $this->now->modify('+2 seconds'));

        $this->assertSame(SlTpExecutionIsolation::STATE_REVOKED, $stopped['state']);
        $this->assertSame($run['run_id'], $this->storedClaim(9, 901)['run_id']);
        $this->assertSame(0, $this->table('jobs')->count());
        Http::assertNothingSent();
    }

    /**
     * RED contract: a revoked, unsubmitted claim should have an explicit,
     * operator-confirmed recovery path. Merely calling stop is not release.
     */
    public function test_no_submission_recovery_requires_explicit_operator_confirmation(): void
    {
        $run = $this->startRun();
        $this->claimOpenPosition($run['run_id'], 9, 901, $this->now->modify('+1 second'));
        $this->persistNoSubmissionRecoveryScope();
        $this->isolation->stopRun($run['run_id'], $this->now->modify('+2 seconds'));

        $this->assertTrue(
            method_exists($this->isolation, 'recoverNoSubmissionClaim'),
            'The explicit, operator-confirmed no-submission claim recovery API is missing.'
        );

        $result = $this->isolation->recoverNoSubmissionClaim(
            $run['run_id'], 9, 901, $this->noSubmissionOperatorConfirmation(),
            $this->now->modify('+3 seconds')
        );

        $this->assertSame('released', $result['status']);
        $this->assertSame(2, $this->table('sl_tp_no_submission_recovery_audit_events')->count());
        $this->assertSame(['release_authorized', 'claim_released'],
            $this->table('sl_tp_no_submission_recovery_audit_events')->orderBy('id')->pluck('event_type')->all());
        $this->assertSame($result['recovery_id'],
            $this->table('sl_tp_no_submission_recovery_audit_events')->first()->recovery_id);
        $this->assertNull($this->cacheStore()->get($this->claimCacheKey(9, 901)));
        Http::assertNothingSent();
    }

    /** An active run may have a job in flight; it is never a release candidate. */
    public function test_no_submission_recovery_rejects_active_run(): void
    {
        $run = $this->startRun();
        $this->claimOpenPosition($run['run_id'], 9, 901, $this->now->modify('+1 second'));
        $this->persistNoSubmissionRecoveryScope();
        $this->assertNoSubmissionRecoveryRejected($run['run_id'], 9, 901);
    }

    /** A queue row must block recovery whether it is ready or reserved. */
    public function test_no_submission_recovery_rejects_any_remaining_queue_row(): void
    {
        $run = $this->startRun();
        $this->claimOpenPosition($run['run_id'], 9, 901, $this->now->modify('+1 second'));
        $this->persistNoSubmissionRecoveryScope();
        $this->isolation->stopRun($run['run_id'], $this->now->modify('+2 seconds'));
        $this->insertJob($run['queue'], stdClass::class);
        $this->assertNoSubmissionRecoveryRejected($run['run_id'], 9, 901);
    }

    /** A PREPARED order must remain protected even if no submission is logged. */
    public function test_no_submission_recovery_rejects_prepared_close_execution(): void
    {
        $run = $this->startRun();
        $this->claimOpenPosition($run['run_id'], 9, 901, $this->now->modify('+1 second'));
        $this->persistNoSubmissionRecoveryScope();
        $this->isolation->stopRun($run['run_id'], $this->now->modify('+2 seconds'));
        $this->table('bot_order_executions')->insert([
            'bot_id' => 7,
            'bot_execution_target_id' => 9,
            'bot_position_id' => 901,
            'status' => 'prepared',
            'request_payload' => json_encode([], JSON_THROW_ON_ERROR),
        ]);
        $this->assertNoSubmissionRecoveryRejected($run['run_id'], 9, 901);
    }

    /** Changing ownership, account or market must never be repairable by a release. */
    public function test_no_submission_recovery_rejects_changed_claim_owner(): void
    {
        $run = $this->startRun();
        $this->claimOpenPosition($run['run_id'], 9, 901, $this->now->modify('+1 second'));
        $this->persistNoSubmissionRecoveryScope();
        $this->isolation->stopRun($run['run_id'], $this->now->modify('+2 seconds'));
        $this->mutateStoredClaim(9, 901, function (array $claim): array {
            $claim['run_id'] = (string) Str::uuid();
            $claim['queue'] = $this->isolation->queueName($claim['run_id']);
            return $claim;
        });
        $this->assertNoSubmissionRecoveryRejected($run['run_id'], 9, 901);
    }

    /** Operator acknowledgement cannot be omitted or silently assumed. */
    public function test_no_submission_recovery_rejects_missing_operator_evidence(): void
    {
        $run = $this->startRun();
        $this->claimOpenPosition($run['run_id'], 9, 901, $this->now->modify('+1 second'));
        $this->persistNoSubmissionRecoveryScope();
        $this->isolation->stopRun($run['run_id'], $this->now->modify('+2 seconds'));

        $this->assertTrue(method_exists($this->isolation, 'recoverNoSubmissionClaim'));
        $this->assertRejected(fn () => $this->isolation->recoverNoSubmissionClaim(
            $run['run_id'], 9, 901, [], $this->now->modify('+3 seconds')
        ));
        $this->assertSame($run['run_id'], $this->storedClaim(9, 901)['run_id']);
    }

    /** Expiry alone is never proof that no exchange close was submitted. */
    public function test_no_submission_recovery_rejects_expired_owner_without_durable_proof(): void
    {
        $run = $this->startRun();
        $this->claimOpenPosition($run['run_id'], 9, 901, $this->now->modify('+1 second'));
        $this->persistNoSubmissionRecoveryScope();
        $this->isolation->stopRun($run['run_id'], $this->now->modify('+2 seconds'));
        $this->assertNoSubmissionRecoveryRejected(
            $run['run_id'], 9, 901,
            $this->now->modify('+' . (SlTpExecutionIsolation::RUN_TTL_SECONDS + 3) . ' seconds')
        );
    }

    /** Test helper deliberately requires a named, auditable operator workflow. */
    public function test_no_submission_recovery_rejects_unpersisted_position_context(): void
    {
        $run = $this->startRun();
        $this->claimOpenPosition($run['run_id'], 9, 901, $this->now->modify('+1 second'));
        $this->isolation->stopRun($run['run_id'], $this->now->modify('+2 seconds'));
        // The claim exists in cache, but the bot and position never existed in DB.
        $this->assertNoSubmissionRecoveryRejected($run['run_id'], 9, 901);
    }

    public function test_no_submission_recovery_rejects_changed_persisted_market_scope(): void
    {
        $run = $this->startRun();
        $this->claimOpenPosition($run['run_id'], 9, 901, $this->now->modify('+1 second'));
        $this->persistNoSubmissionRecoveryScope();
        $this->isolation->stopRun($run['run_id'], $this->now->modify('+2 seconds'));
        $this->table('bots')->where('id', 7)->update(['symbol' => 'ETHUSDT']);
        $this->assertNoSubmissionRecoveryRejected($run['run_id'], 9, 901);
    }

    public function test_no_submission_recovery_rejects_pending_close_identity(): void
    {
        $run = $this->startRun();
        $this->claimOpenPosition($run['run_id'], 9, 901, $this->now->modify('+1 second'));
        $this->persistNoSubmissionRecoveryScope();
        $this->isolation->stopRun($run['run_id'], $this->now->modify('+2 seconds'));
        $this->table('bot_positions')->where('id', 901)->update([
            'close_status' => BotPosition::CLOSE_STATUS_PENDING_SYNC,
            'close_client_order_id' => 'possibly-submitted-close',
        ]);
        $this->assertNoSubmissionRecoveryRejected($run['run_id'], 9, 901);
    }

    public function test_no_submission_recovery_rejects_unresolved_scale_in(): void
    {
        $run = $this->startRun();
        $this->claimOpenPosition($run['run_id'], 9, 901, $this->now->modify('+1 second'));
        $this->persistNoSubmissionRecoveryScope();
        $this->isolation->stopRun($run['run_id'], $this->now->modify('+2 seconds'));
        $this->table('bot_scale_in_executions')->insert([
            'bot_id' => 7,
            'bot_execution_target_id' => 9,
            'bot_position_id' => 901,
            'status' => 'unknown',
        ]);
        $this->assertNoSubmissionRecoveryRejected($run['run_id'], 9, 901);
    }

    public function test_no_submission_recovery_cannot_release_claim_twice(): void
    {
        $run = $this->startRun();
        $this->claimOpenPosition($run['run_id'], 9, 901, $this->now->modify('+1 second'));
        $this->persistNoSubmissionRecoveryScope();
        $this->isolation->stopRun($run['run_id'], $this->now->modify('+2 seconds'));

        $first = $this->isolation->recoverNoSubmissionClaim(
            $run['run_id'], 9, 901,
            $this->noSubmissionOperatorConfirmation(), $this->now->modify('+3 seconds')
        );
        $this->assertSame('released', $first['status']);
        $auditBeforeRetry = $this->table('sl_tp_no_submission_recovery_audit_events')
            ->orderBy('id')->get()->map(fn ($row) => (array) $row)->all();
        $this->assertCount(2, $auditBeforeRetry);
        $this->assertNull($this->cacheStore()->get($this->claimCacheKey(9, 901)));

        // Unlike rejected first attempts, a rejected retry must NOT preserve
        // the released claim. It must remain absent and keep its audit intact.
        $this->assertRejected(fn () => $this->isolation->recoverNoSubmissionClaim(
            $run['run_id'], 9, 901,
            $this->noSubmissionOperatorConfirmation(), $this->now->modify('+4 seconds')
        ));
        $this->assertNull($this->cacheStore()->get($this->claimCacheKey(9, 901)));
        $this->assertSame($auditBeforeRetry,
            $this->table('sl_tp_no_submission_recovery_audit_events')
                ->orderBy('id')->get()->map(fn ($row) => (array) $row)->all());
        Http::assertNothingSent();
    }

    /** The authorization event must be committed before the claim is released. */
    public function test_durable_recovery_audit_missing_table_blocks_release(): void
    {
        $run = $this->startRun();
        $this->claimOpenPosition($run['run_id'], 9, 901, $this->now->modify('+1 second'));
        $this->persistNoSubmissionRecoveryScope();
        $this->isolation->stopRun($run['run_id'], $this->now->modify('+2 seconds'));
        app(DatabaseManager::class)->connection(self::CONNECTION)->getSchemaBuilder()
            ->drop('sl_tp_no_submission_recovery_audit_events');
        $this->assertNoSubmissionRecoveryRejected($run['run_id'], 9, 901);
    }

    /** A failing durable database write must not release an owned claim. */
    public function test_durable_recovery_audit_write_failure_blocks_release(): void
    {
        $run = $this->startRun();
        $this->claimOpenPosition($run['run_id'], 9, 901, $this->now->modify('+1 second'));
        $this->persistNoSubmissionRecoveryScope();
        $this->isolation->stopRun($run['run_id'], $this->now->modify('+2 seconds'));
        app(DatabaseManager::class)->connection(self::CONNECTION)->statement(
            "CREATE TRIGGER reject_authorization BEFORE INSERT ON sl_tp_no_submission_recovery_audit_events "
            . "WHEN NEW.event_type = 'release_authorized' BEGIN SELECT RAISE(ABORT, 'audit refused'); END"
        );
        $this->assertNoSubmissionRecoveryRejected($run['run_id'], 9, 901);
        $this->assertSame(0, $this->table('sl_tp_no_submission_recovery_audit_events')->count());
    }

    /** The durable audit must remain when the cache is cleared after recovery. */
    public function test_durable_recovery_audit_survives_cache_record_deletion_and_encrypts_evidence(): void
    {
        $run = $this->startRun();
        $this->claimOpenPosition($run['run_id'], 9, 901, $this->now->modify('+1 second'));
        $this->persistNoSubmissionRecoveryScope();
        $this->isolation->stopRun($run['run_id'], $this->now->modify('+2 seconds'));
        $result = $this->isolation->recoverNoSubmissionClaim(
            $run['run_id'], 9, 901,
            $this->noSubmissionOperatorConfirmation(), $this->now->modify('+3 seconds')
        );
        $events = $this->table('sl_tp_no_submission_recovery_audit_events')
            ->orderBy('id')->get();
        $this->assertCount(2, $events);
        $this->assertSame($result['recovery_id'], $events[0]->recovery_id);
        $this->assertSame($result['recovery_id'], $events[1]->recovery_id);
        $this->assertStringNotContainsString('phase13-test-operator', $events[0]->evidence_ciphertext);
        $plaintext = app(Encrypter::class)->decrypt($events[0]->evidence_ciphertext, false);
        $decoded = json_decode($plaintext, true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('phase13-test-operator', $decoded['operator_evidence']['operator']);
        $this->table('cache')->where('key', 'like', '%sltp-isolation-no-submission-recovery%')->delete();
        $this->assertSame(2, $this->table('sl_tp_no_submission_recovery_audit_events')->count());
        Http::assertNothingSent();
    }

    /** Post-release audit failures leave durable evidence of an ambiguous outcome. */
    public function test_durable_recovery_audit_completion_failure_preserves_authorization_evidence(): void
    {
        $run = $this->startRun();
        $this->claimOpenPosition($run['run_id'], 9, 901, $this->now->modify('+1 second'));
        $this->persistNoSubmissionRecoveryScope();
        $this->isolation->stopRun($run['run_id'], $this->now->modify('+2 seconds'));
        app(DatabaseManager::class)->connection(self::CONNECTION)->statement(
            "CREATE TRIGGER reject_completion BEFORE INSERT ON sl_tp_no_submission_recovery_audit_events "
            . "WHEN NEW.event_type = 'claim_released' BEGIN SELECT RAISE(ABORT, 'audit refused'); END"
        );
        $this->assertRejected(fn () => $this->isolation->recoverNoSubmissionClaim(
            $run['run_id'], 9, 901,
            $this->noSubmissionOperatorConfirmation(), $this->now->modify('+3 seconds')
        ));
        $this->assertNull($this->cacheStore()->get($this->claimCacheKey(9, 901)));
        $this->assertSame(['release_authorized'],
            $this->table('sl_tp_no_submission_recovery_audit_events')->pluck('event_type')->all());
        $this->assertRejected(fn () => $this->isolation->recoverNoSubmissionClaim(
            $run['run_id'], 9, 901,
            $this->noSubmissionOperatorConfirmation(), $this->now->modify('+4 seconds')
        ));
        Http::assertNothingSent();
    }

    /** Persist the exact target/account/position behind the cache claim. */
    private function persistNoSubmissionRecoveryScope(): void
    {
        $this->table('bots')->insert([
            'id' => 7, 'symbol' => 'BTCUSDT', 'is_live' => false,
            'status' => true, 'is_child_bot' => false,
        ]);
        $this->table('exchanges')->insert([
            'id' => 1, 'driver' => Exchange::DRIVER_BINANCE_FUTURES,
            'market_type' => Exchange::MARKET_TYPE_FUTURES,
        ]);
        $this->table('exchange_api_keys')->insert([
            'id' => 9, 'exchange_id' => 1, 'is_live' => false,
        ]);
        $this->table('bot_execution_targets')->insert([
            'id' => 9, 'bot_id' => 7, 'exchange_api_key_id' => 9,
            'enabled' => true,
        ]);
        $this->table('bot_positions')->insert([
            'id' => 901, 'bot_id' => 7, 'bot_execution_target_id' => 9,
        ]);
    }

    private function noSubmissionOperatorConfirmation(): array
    {
        return [
            'operator' => 'phase13-test-operator',
            'reason' => 'Manually verified: no isolated SL/TP close was submitted',
            'workers_stopped' => true,
            'exchange_position_verified_open' => true,
            'exchange_no_close_submission_verified' => true,
        ];
    }

    private function assertNoSubmissionRecoveryRejected(
        string $runId, int $targetId, int $positionId,
        ?DateTimeImmutable $now = null
    ): void {
        $this->assertTrue(
            method_exists($this->isolation, 'recoverNoSubmissionClaim'),
            'The explicit no-submission recovery API is missing (intentional test-first failure).'
        );
        $this->assertRejected(fn () => $this->isolation->recoverNoSubmissionClaim(
            $runId, $targetId, $positionId,
            $this->noSubmissionOperatorConfirmation(),
            $now ?? $this->now->modify('+3 seconds')
        ));
        $this->assertNotNull($this->cacheStore()->get($this->claimCacheKey($targetId, $positionId)));
    }

    private function startRun(?DateTimeImmutable $now = null): array
    {
        return $this->isolation->startRun($now ?? $this->now);
    }

    private function issueEvaluationEnvelope(string $runId, DateTimeImmutable $now): array
    {
        $this->claimOpenPosition($runId, 9, 901, $now);

        return $this->isolation->issueRunEnvelope(
            $runId,
            ProcessSymbolBotsJob::class,
            [9 => 901],
            [9 => $this->marketIdentity(9)],
            $now
        );
    }

    private function recordClose(
        string $runId,
        int $targetId,
        ?DateTimeImmutable $now = null
    ): array {
        [, , , , $position] = $this->context($targetId, true);

        return $this->recordCloseWithContext($runId, $targetId, $position, $now ?? $this->now->modify('+1 second'));
    }

    private function recordCloseWithContext(
        string $runId,
        int $targetId,
        BotPosition $position,
        DateTimeImmutable $now
    ): array {
        [$bot, $target, $account, $exchange] = $this->context($targetId, true);
        $this->claimOpenPosition(
            $runId,
            $targetId,
            (int) $position->getKey(),
            $now
        );

        return $this->isolation->recordSubmittedClose(
            $runId,
            $bot,
            $target,
            $account,
            $exchange,
            $position,
            $this->marketIdentity($targetId),
            $now
        );
    }

    private function claimOpenPosition(
        string $runId,
        int $targetId,
        int $positionId,
        DateTimeImmutable $now
    ): array {
        [$bot, $target, $account, $exchange, $position] = $this->context($targetId);
        $position->id = $positionId;

        return $this->isolation->claimPosition(
            $runId,
            $bot,
            $target,
            $account,
            $exchange,
            $position,
            $this->marketIdentity($targetId),
            $now
        );
    }

    private function claimCacheKey(int $targetId, int $positionId): string
    {
        return 'sltp-isolation-position-claim:7:' . $targetId . ':' . $positionId;
    }

    private function storedClaim(int $targetId, int $positionId): array
    {
        $encrypted = $this->cacheStore()->get($this->claimCacheKey($targetId, $positionId));

        return json_decode(
            app(Encrypter::class)->decrypt($encrypted, false),
            true,
            512,
            JSON_THROW_ON_ERROR
        );
    }

    private function mutateStoredClaim(int $targetId, int $positionId, callable $mutation): void
    {
        $claim = $mutation($this->storedClaim($targetId, $positionId));
        $encrypted = app(Encrypter::class)->encrypt(
            json_encode($claim, JSON_THROW_ON_ERROR),
            false
        );

        $this->cacheStore()->forever($this->claimCacheKey($targetId, $positionId), $encrypted);
    }

    private function cacheStore()
    {
        return app(CacheManager::class)->store('database');
    }

    private function assertLockIsAvailable(string $key): void
    {
        $lock = $this->cacheStore()->lock($key, 1);

        $this->assertTrue($lock->get());
        $lock->release();
    }

    private function context(int $targetId, bool $submittedClose = false): array
    {
        $accountId = $targetId === 9 ? 9 : 6;
        $exchange = new Exchange();
        $exchange->forceFill([
            'id' => $targetId === 9 ? 1 : 2,
            'driver' => $targetId === 9
                ? Exchange::DRIVER_BINANCE_FUTURES
                : Exchange::DRIVER_BITGET_FUTURES,
            'market_type' => Exchange::MARKET_TYPE_FUTURES,
        ]);

        $bot = new Bot();
        $bot->forceFill([
            'id' => 7,
            'symbol' => 'BTCUSDT',
            'is_live' => false,
            'status' => true,
            'is_child_bot' => false,
            'parent_bot_id' => null,
            'share_id' => null,
        ]);

        $target = new BotExecutionTarget();
        $target->forceFill([
            'id' => $targetId,
            'bot_id' => 7,
            'exchange_api_key_id' => $accountId,
            'enabled' => true,
        ]);

        $account = new ExchangeApiKey();
        $account->forceFill([
            'id' => $accountId,
            'exchange_id' => $exchange->id,
            'is_live' => false,
        ]);

        $position = new BotPosition();
        $position->forceFill([
            'id' => $targetId === 9 ? 901 : 1001,
            'bot_id' => 7,
            'bot_execution_target_id' => $targetId,
            'price_exit' => null,
            'close_source' => $submittedClose ? BotPosition::CLOSE_SOURCE_BOT_SIGNAL : null,
            'close_status' => $submittedClose ? BotPosition::CLOSE_STATUS_PENDING_SYNC : null,
            'close_client_order_id' => $submittedClose ? 'sltp-isolated-close-' . ($targetId === 9 ? 901 : 1001) : null,
            'close_exchange_order_id' => null,
            'close_requested_at' => $submittedClose ? $this->now->format('Y-m-d H:i:s') : null,
            'native_protection' => null,
            'pnl' => '0.00000000',
            'closing_data' => json_encode([]),
        ]);

        return [$bot, $target, $account, $exchange, $position];
    }

    private function marketIdentity(int $targetId): array
    {
        return [
            'exchange' => $targetId === 9
                ? Exchange::DRIVER_BINANCE_FUTURES
                : Exchange::DRIVER_BITGET_FUTURES,
            'symbol' => 'BTCUSDT',
            'market_type' => Exchange::MARKET_TYPE_FUTURES,
            'mode' => 'testnet',
        ];
    }

    private function insertJob(
        string $queue,
        string $jobClass,
        int $attempts = 0,
        ?int $availableAt = null,
        ?int $reservedAt = null,
        ?array $isolation = null
    ): int {
        $timestamp = $this->now->getTimestamp();

        return (int) $this->table('jobs')->insertGetId([
            'queue' => $queue,
            'payload' => $this->queuePayload($jobClass, $isolation),
            'attempts' => $attempts,
            'reserved_at' => $reservedAt,
            'available_at' => $availableAt ?? $timestamp,
            'created_at' => $timestamp,
        ]);
    }

    private function queuePayload(string $jobClass, ?array $isolation = null): string
    {
        $job = match ($jobClass) {
            ProcessSymbolBotsJob::class => new ProcessSymbolBotsJob(
                Exchange::DRIVER_BINANCE_FUTURES,
                'BTCUSDT',
                [7],
                [9]
            ),
            SyncClosedBotPosition::class => new SyncClosedBotPosition(901),
            RetryBotSlTpProtectionCleanup::class => new RetryBotSlTpProtectionCleanup(901),
            default => new stdClass(),
        };

        try {
            $data = [
                'commandName' => $jobClass,
                'command' => serialize($job),
            ];

            if ($isolation !== null) {
                $data['isolation'] = $isolation;
                // The current worker requires a seal over these exact bytes.
                $data['isolation_command_seal'] = $this->isolation
                    ->sealReservedSerializedCommand($data['command'], $isolation);
            }

            return json_encode([
                'uuid' => (string) Str::uuid(),
                'displayName' => $jobClass,
                'job' => 'Illuminate\\Queue\\CallQueuedHandler@call',
                'data' => $data,
            ], JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            $this->fail($exception->getMessage());
        }
    }

    private function queueAuthorization(
        array $run,
        string $jobClass,
        DateTimeImmutable $now
    ): array {
        if ($jobClass === ProcessSymbolBotsJob::class) {
            $this->claimOpenPosition($run['run_id'], 9, 901, $now);
        }

        $issued = $this->isolation->issueRunEnvelope(
            $run['run_id'],
            $jobClass,
            [9 => 901],
            [9 => $this->marketIdentity(9)],
            $now
        );

        return [
            'envelope' => $issued['envelope'],
            'expected_position_ids' => [9 => 901],
            'job_class' => $jobClass,
            'queue' => $issued['queue'],
            'run_id' => $issued['run_id'],
        ];
    }

    private function table(string $table)
    {
        return app(DatabaseManager::class)->connection(self::CONNECTION)->table($table);
    }

    private function assertRejected(callable $callback): void
    {
        try {
            $callback();
            $this->fail('An unsafe isolated SL/TP lifecycle operation was accepted.');
        } catch (DomainException) {
            $this->addToAssertionCount(1);
        }
    }
}
