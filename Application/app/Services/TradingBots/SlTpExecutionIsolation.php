<?php

namespace App\Services\TradingBots;

use App\Jobs\ProcessSymbolBotsJob;
use App\Jobs\RetryBotSlTpProtectionCleanup;
use App\Jobs\SyncClosedBotPosition;
use App\Models\Bot;
use App\Models\BotExecutionTarget;
use App\Models\BotOrderExecution;
use App\Models\BotPosition;
use App\Models\BotScaleInExecution;
use App\Models\SymbolPrice;
use App\Models\Exchange;
use App\Models\ExchangeApiKey;
use DateTimeImmutable;
use DateTimeInterface;
use DomainException;
use Illuminate\Cache\CacheManager;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use JsonException;
use Throwable;

final class SlTpExecutionIsolation
{
    public const BOT_ID = 7;
    public const PURPOSE = 'sltp-isolated-testnet';
    public const VERSION = 1;
    public const DURABLE_CLOSE_BINDING_PURPOSE = 'sltp-isolated-close-execution';
    public const DURABLE_CLOSE_BINDING_VERSION = 1;
    public const QUEUE_PREFIX = 'sltp-isolated-testnet-';
    public const ENVELOPE_TTL_SECONDS = 120;
    public const EVALUATION_WINDOW_SECONDS = 900;
    public const RUN_TTL_SECONDS = 21600;

    public const STATE_ACTIVE = 'active';
    public const STATE_DRAINING = 'draining';
    public const STATE_COMPLETED = 'completed';
    public const STATE_REVOKED = 'revoked';
    public const STATE_FAILED = 'failed';
    public const STATE_RECOVERY_REQUIRED = 'recovery_required';

    public const ALLOWED_JOB_CLASSES = [
        ProcessSymbolBotsJob::class,
        SyncClosedBotPosition::class,
        RetryBotSlTpProtectionCleanup::class,
    ];

    private const APPROVED_TARGETS = [
        9 => [
            'exchange_api_key_id' => 9,
            'driver' => Exchange::DRIVER_BINANCE_FUTURES,
            'market_type' => Exchange::MARKET_TYPE_FUTURES,
            'mode' => 'testnet',
        ],
        10 => [
            'exchange_api_key_id' => 6,
            'driver' => Exchange::DRIVER_BITGET_FUTURES,
            'market_type' => Exchange::MARKET_TYPE_FUTURES,
            'mode' => 'testnet',
        ],
    ];

    private const RUN_CACHE_KEY_PREFIX = 'sltp-isolation-run:';
    private const POSITION_CLAIM_CACHE_KEY_PREFIX = 'sltp-isolation-position-claim:';
    private const COLLECTED_PRICE_CACHE_KEY_PREFIX = 'sltp-isolation-collected-price:';
    private const POSITION_CLAIM_STATE_OWNED = 'owned';
    private const DURABLE_CLOSE_BINDING_FIELD = 'sl_tp_execution_isolation_binding';
    private const RUN_LOCK_SECONDS = 10;
    private const RUN_LOCK_WAIT_SECONDS = 3;
    private const POSITION_MUTATION_LOCK_SECONDS = 300;

    private const ALLOWED_TRANSITIONS = [
        self::STATE_ACTIVE => [
            self::STATE_DRAINING,
            self::STATE_REVOKED,
            self::STATE_FAILED,
        ],
        self::STATE_DRAINING => [
            self::STATE_COMPLETED,
            self::STATE_REVOKED,
            self::STATE_FAILED,
        ],
        self::STATE_COMPLETED => [],
        self::STATE_REVOKED => [],
        self::STATE_FAILED => [],
    ];

    public function __construct(
        private readonly Encrypter $encrypter,
        private readonly ?CacheManager $cache = null,
        private readonly ?DatabaseManager $database = null,
        private readonly ?ConfigRepository $config = null
    ) {
    }

    public function approvedTargets(): array
    {
        return self::APPROVED_TARGETS;
    }

    public function newRunId(): string
    {
        return (string) Str::uuid();
    }

    public function queueName(string $runId): string
    {
        $this->assertRunId($runId);

        return self::QUEUE_PREFIX . $runId;
    }

    public function preflight(): array
    {
        $this->assertLifecycleDependenciesAvailable();
        $cacheConfig = $this->databaseCacheConfig();
        $queueConfig = $this->databaseQueueConfig();
        $cacheTable = $cacheConfig['table'] ?? null;
        $lockTable = $cacheConfig['lock_table'] ?? 'cache_locks';
        $queueTable = $queueConfig['table'] ?? null;

        if (
            !is_string($cacheTable)
            || trim($cacheTable) === ''
            || !is_string($lockTable)
            || trim($lockTable) === ''
            || !is_string($queueTable)
            || trim($queueTable) === ''
        ) {
            throw new DomainException('The isolated SL/TP cache or queue table configuration is invalid.');
        }

        $cacheConnection = $this->database->connection($cacheConfig['connection'] ?? null);
        $lockConnection = $this->database->connection(
            $cacheConfig['lock_connection'] ?? $cacheConfig['connection'] ?? null
        );
        $queueConnection = $this->database->connection($queueConfig['connection'] ?? null);

        if (
            !$cacheConnection->getSchemaBuilder()->hasTable($cacheTable)
            || !$lockConnection->getSchemaBuilder()->hasTable($lockTable)
            || !$queueConnection->getSchemaBuilder()->hasTable($queueTable)
        ) {
            throw new DomainException('The isolated SL/TP cache and queue tables are not ready.');
        }

        return [
            'bot_id' => self::BOT_ID,
            'approved_targets' => self::APPROVED_TARGETS,
            'cache_store' => 'database',
            'cache_table' => $cacheTable,
            'cache_lock_table' => $lockTable,
            'queue_connection' => 'database',
            'queue_table' => $queueTable,
        ];
    }

    public function startRun(?DateTimeInterface $now = null): array
    {
        $this->preflight();
        $nowTimestamp = ($now ?? new DateTimeImmutable())->getTimestamp();
        $runId = $this->newRunId();
        $record = [
            'purpose' => self::PURPOSE,
            'version' => self::VERSION,
            'run_id' => $runId,
            'queue' => $this->queueName($runId),
            'state' => self::STATE_ACTIVE,
            'created_at' => $nowTimestamp,
            'updated_at' => $nowTimestamp,
            'evaluation_expires_at' => $nowTimestamp + self::EVALUATION_WINDOW_SECONDS,
            'expires_at' => $nowTimestamp + self::RUN_TTL_SECONDS,
            'approved_targets' => self::APPROVED_TARGETS,
            'submitted_closes' => [],
        ];

        if (!$this->runStore()->add(
            $this->runCacheKey($runId),
            $this->encryptRunRecord($record),
            self::RUN_TTL_SECONDS
        )) {
            throw new DomainException('The isolated SL/TP run identifier could not be reserved.');
        }

        return $record;
    }

    public function runStatus(string $runId, ?DateTimeInterface $now = null): array
    {
        $nowTimestamp = ($now ?? new DateTimeImmutable())->getTimestamp();

        return $this->readRun($runId, $nowTimestamp);
    }

    /**
     * Resolves temporary run state when available, otherwise returns a
     * recovery-only context from the authenticated durable close binding.
     */
    public function recoveryRunContext(
        string $runId,
        string $queue,
        BotOrderExecution $execution,
        ?DateTimeInterface $now = null
    ): array {
        $this->assertRunId($runId);

        if ($queue !== $this->queueName($runId)) {
            throw new DomainException('The isolated SL/TP recovery queue identity is invalid.');
        }

        $request = $execution->request_payload;
        $encryptedBinding = is_array($request)
            ? ($request[self::DURABLE_CLOSE_BINDING_FIELD] ?? null)
            : null;

        if (!is_string($encryptedBinding) || $encryptedBinding === '') {
            throw new DomainException('The isolated SL/TP durable recovery binding is missing.');
        }

        $binding = $this->openDurableCloseBinding($encryptedBinding);
        if (
            $binding['run_id'] !== $runId
            || $binding['queue'] !== $queue
            || $binding['bot_id'] !== (int) $execution->bot_id
            || $binding['target_id'] !== (int) $execution->bot_execution_target_id
            || $binding['position_id'] !== (int) $execution->bot_position_id
            || $binding['execution_key'] !== (string) $execution->execution_key
            || $binding['client_order_id'] !== (string) $execution->client_order_id
        ) {
            throw new DomainException('The isolated SL/TP durable recovery binding does not match the execution.');
        }

        $nowTimestamp = ($now ?? new DateTimeImmutable())->getTimestamp();
        $store = $this->runStore();

        try {
            $record = $this->readRunFromStore($store, $runId, $nowTimestamp);

            return [
                'run_id' => $record['run_id'],
                'queue' => $record['queue'],
                'state' => $record['state'],
                'recovery_source' => 'run_cache',
            ];
        } catch (DomainException) {
            return [
                'run_id' => $runId,
                'queue' => $queue,
                'state' => self::STATE_RECOVERY_REQUIRED,
                'recovery_source' => 'durable_close_binding',
            ];
        }
    }

    public function stopRun(string $runId, ?DateTimeInterface $now = null): array
    {
        $nowTimestamp = ($now ?? new DateTimeImmutable())->getTimestamp();

        return $this->mutateRun($runId, $nowTimestamp, function (array $record) use ($runId): array {
            if ($record['state'] === self::STATE_DRAINING) {
                return $record;
            }

            if ($record['state'] !== self::STATE_ACTIVE) {
                throw new DomainException('A terminal isolated SL/TP run cannot be stopped again.');
            }

            $hasDurableClose = $this->hasUnresolvedDurableCloseForRun($runId);
            $record['state'] = $record['submitted_closes'] === [] && !$hasDurableClose
                ? self::STATE_REVOKED
                : self::STATE_DRAINING;

            return $record;
        });
    }

    /**
     * Operator-only recovery of a revoked, never-submitted isolated claim.
     *
     * This is deliberately NOT called from stopRun(), expiry handling, or a
     * queue worker. The human confirmation is an attestation, not proof on its
     * own: persisted scope, queue inventory and durable records must agree.
     * A missing/expired run or an uncertain submission always fails closed.
     *
     * The operator must separately verify that isolated workers have stopped
     * and that the exchange contains no close submission for this position.
     */
    public function recoverNoSubmissionClaim(
        string $runId,
        int $targetId,
        int $positionId,
        array $operatorConfirmation,
        ?DateTimeInterface $now = null
    ): array {
        $this->assertRunId($runId);
        if (!isset(self::APPROVED_TARGETS[$targetId]) || $positionId <= 0) {
            throw new DomainException('The recovery target or position is outside isolated SL/TP scope.');
        }

        $operator = $operatorConfirmation['operator'] ?? null;
        $reason = $operatorConfirmation['reason'] ?? null;
        if (
            !is_string($operator) || trim($operator) !== $operator
            || strlen($operator) < 3 || strlen($operator) > 128
            || !is_string($reason) || trim($reason) !== $reason
            || strlen($reason) < 20 || strlen($reason) > 1000
            || ($operatorConfirmation['workers_stopped'] ?? null) !== true
            || ($operatorConfirmation['exchange_position_verified_open'] ?? null) !== true
            || ($operatorConfirmation['exchange_no_close_submission_verified'] ?? null) !== true
        ) {
            throw new DomainException('An explicit, named operator confirmation of stopped workers and independent exchange verification is required.');
        }

        $nowTimestamp = ($now ?? new DateTimeImmutable())->getTimestamp();
        $store = $this->runStore();
        $queueConfig = $this->databaseQueueConfig();

        try {
            return $store->lock($this->runLockKey($runId), self::RUN_LOCK_SECONDS)
                ->block(self::RUN_LOCK_WAIT_SECONDS, function () use (
                    $store, $runId, $targetId, $positionId, $operator,
                    $reason, $nowTimestamp, $queueConfig
                ): array {
                    // Run lock prevents concurrent run transitions; the
                    // longer position lock excludes ordinary position mutations.
                    return $store->lock(
                        $this->positionClaimLockKey($targetId, $positionId),
                        self::POSITION_MUTATION_LOCK_SECONDS
                    )->block(self::RUN_LOCK_WAIT_SECONDS, function () use (
                        $store, $runId, $targetId, $positionId, $operator,
                        $reason, $nowTimestamp, $queueConfig
                    ): array {
                        $run = $this->readRunFromStore($store, $runId, $nowTimestamp);
                        if ($run['state'] !== self::STATE_REVOKED || $run['submitted_closes'] !== []) {
                            throw new DomainException('Only a revoked run with no submitted close may release its claim.');
                        }

                        $key = $this->positionClaimCacheKey($targetId, $positionId);
                        $claim = $this->validatedPositionClaim($store->get($key), $targetId, $positionId);
                        if (
                            $claim['run_id'] !== $runId
                            || $claim['queue'] !== $run['queue']
                            || $claim['owner_run_created_at'] !== $run['created_at']
                            || $claim['owner_evaluation_expires_at'] !== $run['evaluation_expires_at']
                            || $claim['owner_run_expires_at'] !== $run['expires_at']
                            || $claim['claimed_at'] > $run['updated_at']
                        ) {
                            throw new DomainException('The recovery claim is not owned by the exact revoked run.');
                        }

                        // Inspect raw queue count. Do not use inspectQueue():
                        // malformed/expired rows also block safe release.
                        $queued = $this->database
                            ->connection($queueConfig['connection'] ?? null)
                            ->table($queueConfig['table'])
                            ->where('queue', $run['queue'])
                            ->exists();
                        if ($queued) {
                            throw new DomainException('The isolated run still has queued or reserved work.');
                        }

                        // No execution of any status is acceptable here:
                        // PREPARED can be a crash-before-submit ambiguity, and
                        // even a completed record needs separate cleanup flow.
                        if (BotOrderExecution::query()
                            ->where('bot_id', self::BOT_ID)
                            ->where('bot_execution_target_id', $targetId)
                            ->where('bot_position_id', $positionId)
                            ->exists()) {
                            throw new DomainException('A durable close execution prevents no-submission claim recovery.');
                        }
                        // An unbound, unresolved execution on another target
                        // of this isolated bot is also an unsafe ambiguity.
                        if ($this->hasUnresolvedDurableCloseForRun($runId)) {
                            throw new DomainException('The isolated run still has unresolved durable close evidence.');
                        }
                        $this->assertNoUnresolvedScaleInForPosition($targetId, $positionId);

                        // Require current persisted identities. Unsaved test
                        // models and missing database records are not evidence.
                        $bot = Bot::query()->find(self::BOT_ID);
                        $target = BotExecutionTarget::query()
                            ->with('exchangeApiKey.exchange')->find($targetId);
                        $account = $target?->exchangeApiKey;
                        $exchange = $account?->exchange;
                        $position = BotPosition::query()->find($positionId);
                        if (
                            !$bot instanceof Bot || !$target instanceof BotExecutionTarget
                            || !$account instanceof ExchangeApiKey || !$exchange instanceof Exchange
                            || !$position instanceof BotPosition
                        ) {
                            throw new DomainException('The persisted bot, target, account or position could not be verified.');
                        }
                        $this->assertBot($bot);
                        $this->assertTarget($target);
                        $this->assertAccount($targetId, $account, $exchange);
                        $this->assertPosition($targetId, $position, $positionId);
                        $market = $this->validatedMarketIdentity($targetId, [
                            'exchange' => (string) $exchange->driver,
                            'symbol' => (string) $bot->symbol,
                            'market_type' => (string) $exchange->market_type,
                            'mode' => $account->is_live ? 'live' : 'testnet',
                        ]);
                        if (
                            $claim['exchange_api_key_id'] !== (int) $account->getKey()
                            || $claim['market_identity'] !== $market
                            || $position->close_status !== null
                            || $position->close_client_order_id !== null
                            || $position->close_exchange_order_id !== null
                            || $position->close_requested_at !== null
                            || $position->native_protection !== null
                        ) {
                            throw new DomainException('Position state or exchange scope is inconsistent with no-submission recovery.');
                        }

                        // An append-only authorization record MUST commit before
                        // the cache claim can be removed. The cache and application
                        // database may be separate connections, so two durable
                        // events expose any partial failure for operator review.
                        $audit = app(SlTpNoSubmissionRecoveryAudit::class);
                        $audit->assertUnrecorded($runId, self::BOT_ID, $targetId, $positionId);
                        // Respect earlier cache-only audit records during migration.
                        $legacyAuditKey = 'sltp-isolation-no-submission-recovery:'
                            . self::BOT_ID . ':' . $targetId . ':' . $positionId . ':' . $runId;
                        if ($store->get($legacyAuditKey) !== null) {
                            throw new DomainException('A legacy recovery audit already exists for this claim.');
                        }
                        $recoveryId = (string) Str::uuid();
                        $auditEvidence = [
                            'run_id' => $runId,
                            'bot_id' => self::BOT_ID,
                            'target_id' => $targetId,
                            'position_id' => $positionId,
                            'account_id' => (int) $account->getKey(),
                            'claim_sha256' => hash('sha256', (string) $store->get($key)),
                            'operator' => $operator,
                            'reason' => $reason,
                            'workers_stopped_confirmed' => true,
                            'exchange_position_verified_open' => true,
                            'exchange_no_close_submission_verified' => true,
                        ];
                        $authorizationId = $audit->record(
                            SlTpNoSubmissionRecoveryAudit::RELEASE_AUTHORIZED,
                            $recoveryId,
                            $auditEvidence,
                            $nowTimestamp
                        );
                        if (!$store->forget($key)) {
                            throw new DomainException('Claim release is unconfirmed; durable authorization was recorded for manual review.');
                        }
                        // If this second insert fails, the authorization event
                        // persists but the outcome is ambiguous. Inventory must
                        // block deployment until that event is reconciled.
                        $releaseId = $audit->record(
                            SlTpNoSubmissionRecoveryAudit::CLAIM_RELEASED,
                            $recoveryId,
                            $auditEvidence + ['authorization_audit_id' => $authorizationId],
                            $nowTimestamp
                        );

                        return [
                            'status' => 'released',
                            'run_id' => $runId,
                            'target_id' => $targetId,
                            'position_id' => $positionId,
                            'recovery_id' => $recoveryId,
                            'authorization_audit_id' => $authorizationId,
                            'release_audit_id' => $releaseId,
                        ];
                    });
                });
        } catch (LockTimeoutException $exception) {
            throw new DomainException('No-submission claim recovery is busy and remains unchanged.', 0, $exception);
        }
    }

    public function transitionRun(
        string $runId,
        string $state,
        ?DateTimeInterface $now = null
    ): array {
        $nowTimestamp = ($now ?? new DateTimeImmutable())->getTimestamp();

        return $this->mutateRun($runId, $nowTimestamp, function (array $record) use ($runId, $state): array {
            $allowed = self::ALLOWED_TRANSITIONS[$record['state']] ?? [];

            if (!in_array($state, $allowed, true)) {
                throw new DomainException('The isolated SL/TP run state transition is not allowed.');
            }

            if ($state === self::STATE_COMPLETED) {
                throw new DomainException('Run completion remains disabled until isolated close synchronization and protection cleanup are integrated.');
            }

            if (
                $state === self::STATE_DRAINING
                && $record['submitted_closes'] === []
                && !$this->hasUnresolvedDurableCloseForRun($runId)
            ) {
                throw new DomainException('An isolated SL/TP run cannot drain without a submitted close.');
            }

            $record['state'] = $state;

            return $record;
        });
    }

    public function claimPosition(
        string $runId,
        Bot $bot,
        BotExecutionTarget $target,
        ExchangeApiKey $account,
        Exchange $exchange,
        BotPosition $position,
        array $marketIdentity,
        ?DateTimeInterface $now = null
    ): array {
        $nowTimestamp = ($now ?? new DateTimeImmutable())->getTimestamp();
        $targetId = (int) $target->getKey();
        $positionId = (int) $position->getKey();

        $this->assertBot($bot);
        $this->assertTarget($target);
        $this->assertAccount($targetId, $account, $exchange);
        $this->assertPosition($targetId, $position, $positionId);
        $marketIdentity = $this->validatedMarketIdentity($targetId, $marketIdentity);
        $this->assertRunId($runId);
        $store = $this->runStore();

        try {
            return $store->lock(
                $this->runLockKey($runId),
                self::RUN_LOCK_SECONDS
            )->block(
                self::RUN_LOCK_WAIT_SECONDS,
                function () use (
                    $store,
                    $runId,
                    $targetId,
                    $positionId,
                    $bot,
                    $target,
                    $account,
                    $exchange,
                    $position,
                    $marketIdentity,
                    $nowTimestamp
                ): array {
                    $run = $this->readRunFromStore($store, $runId, $nowTimestamp);

                    if (
                        $run['state'] !== self::STATE_ACTIVE
                        || $run['evaluation_expires_at'] <= $nowTimestamp
                    ) {
                        throw new DomainException('Only an active isolated SL/TP run may claim a position.');
                    }

                    $claim = [
                        'purpose' => self::PURPOSE,
                        'version' => self::VERSION,
                        'state' => self::POSITION_CLAIM_STATE_OWNED,
                        'run_id' => $runId,
                        'queue' => $run['queue'],
                        'bot_id' => self::BOT_ID,
                        'target_id' => $targetId,
                        'position_id' => $positionId,
                        'exchange_api_key_id' => (int) $account->getKey(),
                        'market_identity' => $marketIdentity,
                        'claimed_at' => $nowTimestamp,
                        'owner_run_created_at' => $run['created_at'],
                        'owner_evaluation_expires_at' => $run['evaluation_expires_at'],
                        'owner_run_expires_at' => $run['expires_at'],
                    ];

                    return $store->lock(
                        $this->positionClaimLockKey($targetId, $positionId),
                        self::RUN_LOCK_SECONDS
                    )->block(
                        self::RUN_LOCK_WAIT_SECONDS,
                        function () use (
                            $store,
                            $claim,
                            $runId,
                            $targetId,
                            $positionId,
                            $bot,
                            $target,
                            $account,
                            $exchange,
                            $position
                        ): array {
                            $key = $this->positionClaimCacheKey($targetId, $positionId);
                            $encrypted = $store->get($key);

                            if ($encrypted !== null) {
                                $existing = $this->validatedPositionClaim(
                                    $encrypted,
                                    $targetId,
                                    $positionId
                                );

                                if (
                                    $existing['run_id'] !== $runId
                                    || $existing['queue'] !== $claim['queue']
                                    || $existing['exchange_api_key_id'] !== $claim['exchange_api_key_id']
                                    || $existing['market_identity'] !== $claim['market_identity']
                                ) {
                                    throw new DomainException('The isolated SL/TP position is already owned by another run.');
                                }

                                return $existing;
                            }

                            $freshBot = $bot->exists ? $bot->fresh() : $bot;
                            if ($target->exists) {
                                $freshTarget = BotExecutionTarget::query()
                                    ->with('exchangeApiKey.exchange')
                                    ->find($targetId);
                                $freshAccount = $freshTarget?->exchangeApiKey;
                                $freshExchange = $freshAccount?->exchange;
                            } else {
                                $freshTarget = $target;
                                $freshAccount = $account;
                                $freshExchange = $exchange;
                            }
                            $freshPosition = $position->exists ? $position->fresh() : $position;

                            if (
                                !$freshBot instanceof Bot
                                || !$freshTarget instanceof BotExecutionTarget
                                || !$freshAccount instanceof ExchangeApiKey
                                || !$freshExchange instanceof Exchange
                                || !$freshPosition instanceof BotPosition
                            ) {
                                throw new DomainException('The isolated SL/TP position scope no longer exists.');
                            }

                            $this->assertBot($freshBot);
                            $this->assertTarget($freshTarget);
                            $this->assertAccount($targetId, $freshAccount, $freshExchange);
                            $this->assertPosition($targetId, $freshPosition, $positionId);
                            $freshMarketIdentity = $this->validatedMarketIdentity($targetId, [
                                'exchange' => (string) $freshExchange->driver,
                                'symbol' => (string) $freshBot->symbol,
                                'market_type' => (string) $freshExchange->market_type,
                                'mode' => $freshAccount->is_live ? 'live' : 'testnet',
                            ]);

                            if (
                                (int) $freshAccount->getKey() !== $claim['exchange_api_key_id']
                                || $freshMarketIdentity !== $claim['market_identity']
                            ) {
                                throw new DomainException('The isolated SL/TP position scope changed before ownership was recorded.');
                            }

                            $this->assertNoUnresolvedDurableCloseForPosition($targetId, $positionId);
                            $this->assertNoUnresolvedScaleInForPosition($targetId, $positionId);

                            if (!$store->forever($key, $this->encryptPositionClaim($claim))) {
                                throw new DomainException('The isolated SL/TP position claim could not be stored.');
                            }

                            return $claim;
                        }
                    );
                }
            );
        } catch (LockTimeoutException $exception) {
            throw new DomainException('The isolated SL/TP position claim is busy and remains unchanged.', 0, $exception);
        }
    }

    public function assertOrdinaryMutationAllowed(Bot $bot, ?BotPosition $position = null): void
    {
        $targetId = (int) ($bot->executionTargetId() ?? $position?->bot_execution_target_id ?? 0);

        if ((int) $bot->getKey() !== self::BOT_ID || !isset(self::APPROVED_TARGETS[$targetId])) {
            return;
        }

        $claim = null;
        if ($position instanceof BotPosition) {
            $encrypted = $this->runStore()->get(
                $this->positionClaimCacheKey($targetId, (int) $position->getKey())
            );

            if ($encrypted !== null) {
                $claim = $this->validatedPositionClaim(
                    $encrypted,
                    $targetId,
                    (int) $position->getKey()
                );
            }
        }

        $boundExecution = null;
        $binding = null;
        foreach ($this->unresolvedCloseExecutions($targetId) as $candidate) {
            $request = $candidate->request_payload;
            if (!is_array($request) || !array_key_exists(self::DURABLE_CLOSE_BINDING_FIELD, $request)) {
                continue;
            }

            $binding = $this->durableBindingForExecution($candidate);
            $boundExecution = $candidate;
            break;
        }

        if ($claim === null && $binding === null) {
            return;
        }

        $ownedPosition = $boundExecution?->position ?? $position;
        $target = BotExecutionTarget::query()
            ->with('exchangeApiKey.exchange')
            ->find($targetId);
        $account = $target?->exchangeApiKey;
        $exchange = $account?->exchange;

        if (
            !$ownedPosition instanceof BotPosition
            || !$target instanceof BotExecutionTarget
            || !$account instanceof ExchangeApiKey
            || !$exchange instanceof Exchange
            || $bot->executionTargetId() !== $targetId
            || (int) $bot->exchange_api_key_id !== (int) $account->getKey()
        ) {
            throw new DomainException('The isolated SL/TP position ownership scope is no longer valid.');
        }

        $this->assertBot($bot);
        $this->assertTarget($target);
        $this->assertAccount($targetId, $account, $exchange);
        $this->assertPositionIdentity($targetId, $ownedPosition, (int) $ownedPosition->getKey());
        $marketIdentity = $this->validatedMarketIdentity($targetId, [
            'exchange' => (string) $exchange->driver,
            'symbol' => (string) $bot->symbol,
            'market_type' => (string) $exchange->market_type,
            'mode' => $account->is_live ? 'live' : 'testnet',
        ]);

        if (
            ($claim !== null && (
                $claim['exchange_api_key_id'] !== (int) $account->getKey()
                || $claim['market_identity'] !== $marketIdentity
            ))
            || ($binding !== null && (
                $binding['bot_id'] !== (int) $bot->getKey()
                || $binding['target_id'] !== $targetId
                || $binding['exchange_api_key_id'] !== (int) $account->getKey()
                || $binding['position_id'] !== (int) $ownedPosition->getKey()
                || $binding['exchange_driver'] !== $marketIdentity['exchange']
                || $binding['symbol'] !== $marketIdentity['symbol']
                || $binding['market_type'] !== $marketIdentity['market_type']
                || $binding['mode'] !== $marketIdentity['mode']
            ))
        ) {
            throw new DomainException('The isolated SL/TP position ownership no longer matches its execution scope.');
        }

        throw new DomainException('The position is exclusively owned by an isolated SL/TP run.');
    }

    public function withOrdinaryMutationLock(Bot $bot, BotPosition $position, callable $callback): mixed
    {
        $targetId = (int) ($bot->executionTargetId() ?? $position->bot_execution_target_id ?? 0);

        if ((int) $bot->getKey() !== self::BOT_ID || !isset(self::APPROVED_TARGETS[$targetId])) {
            return $callback();
        }

        try {
            return $this->runStore()->lock(
                $this->positionClaimLockKey($targetId, (int) $position->getKey()),
                self::POSITION_MUTATION_LOCK_SECONDS
            )->block(self::RUN_LOCK_WAIT_SECONDS, function () use ($bot, $position, $callback): mixed {
                $freshPosition = $position->fresh();
                if (!$freshPosition instanceof BotPosition) {
                    throw new DomainException('The position no longer exists; no mutation was attempted.');
                }

                $this->assertOrdinaryMutationAllowed($bot, $freshPosition);

                return $callback();
            });
        } catch (LockTimeoutException $exception) {
            throw new DomainException(
                'The isolated SL/TP position ownership is busy; no mutation was attempted.',
                0,
                $exception
            );
        }
    }

    public function recordSubmittedClose(
        string $runId,
        Bot $bot,
        BotExecutionTarget $target,
        ExchangeApiKey $account,
        Exchange $exchange,
        BotPosition $position,
        array $marketIdentity,
        ?DateTimeInterface $now = null
    ): array {
        $nowTimestamp = ($now ?? new DateTimeImmutable())->getTimestamp();
        $targetId = (int) $target->getKey();

        $this->assertBot($bot);
        $this->assertTarget($target);
        $this->assertAccount($targetId, $account, $exchange);
        $this->assertPositionForJob(
            SyncClosedBotPosition::class,
            $targetId,
            $position,
            (int) $position->getKey()
        );
        $marketIdentity = $this->validatedMarketIdentity($targetId, $marketIdentity);
        [$identityType, $identity] = $this->closeExecutionIdentity($position);
        $this->assertPositionClaimOwnership(
            $runId,
            $targetId,
            (int) $position->getKey(),
            (int) $account->getKey(),
            $marketIdentity
        );

        return $this->recordCloseIdentity(
            $runId,
            $nowTimestamp,
            $targetId,
            (int) $account->getKey(),
            (int) $position->getKey(),
            $marketIdentity,
            $identityType,
            $identity
        );
    }

    /**
     * Records the stable durable order identity immediately before submission.
     * A crash after this point leaves the run draining and recoverable without
     * inventing a replacement client order ID.
     */
    public function recordCloseExecutionIntent(
        string $runId,
        Bot $bot,
        BotExecutionTarget $target,
        ExchangeApiKey $account,
        Exchange $exchange,
        BotPosition $position,
        BotOrderExecution $execution,
        array $marketIdentity,
        ?DateTimeInterface $now = null
    ): array {
        $nowTimestamp = ($now ?? new DateTimeImmutable())->getTimestamp();
        $targetId = (int) $target->getKey();
        $request = $execution->request_payload;
        $binding = is_array($request) ? ($request[self::DURABLE_CLOSE_BINDING_FIELD] ?? null) : null;

        $this->assertBot($bot);
        $this->assertTarget($target);
        $this->assertAccount($targetId, $account, $exchange);
        $this->assertPosition($targetId, $position, (int) $position->getKey());
        $marketIdentity = $this->validatedMarketIdentity($targetId, $marketIdentity);

        if (
            $execution->status !== BotOrderExecution::STATUS_SUBMITTED
            || $execution->submitted_at === null
            || !is_string($binding)
            || $binding === ''
        ) {
            throw new DomainException('Only an authentic submitted isolated close may record exchange intent.');
        }

        $this->verifyDurableCloseBinding(
            $binding,
            $runId,
            $this->queueName($runId),
            $execution,
            $bot,
            $target,
            $account,
            $exchange,
            $position,
            $marketIdentity
        );
        $this->assertPositionClaimOwnership(
            $runId,
            $targetId,
            (int) $position->getKey(),
            (int) $account->getKey(),
            $marketIdentity
        );

        return $this->recordCloseIdentity(
            $runId,
            $nowTimestamp,
            $targetId,
            (int) $account->getKey(),
            (int) $position->getKey(),
            $marketIdentity,
            'close_client_order_id',
            (string) $execution->client_order_id
        );
    }

    public function completeRun(string $runId, ?DateTimeInterface $now = null): array
    {
        $nowTimestamp = ($now ?? new DateTimeImmutable())->getTimestamp();

        return $this->mutateRun($runId, $nowTimestamp, function (array $record) use ($runId): array {
            if ($record['state'] === self::STATE_COMPLETED) {
                return $record;
            }

            if ($record['state'] !== self::STATE_DRAINING || $record['submitted_closes'] === []) {
                throw new DomainException('Only a draining isolated SL/TP run with close evidence may complete.');
            }

            $executions = BotOrderExecution::query()
                ->with('position')
                ->where('bot_id', self::BOT_ID)
                ->whereIn('bot_execution_target_id', array_keys($record['submitted_closes']))
                ->orderBy('id')
                ->get();

            foreach ($record['submitted_closes'] as $targetId => $submittedClose) {
                $execution = $executions->first(function (BotOrderExecution $candidate) use (
                    $runId,
                    $targetId,
                    $submittedClose
                ): bool {
                    $binding = $this->durableBindingForExecution($candidate);

                    return $binding !== null
                        && $binding['run_id'] === $runId
                        && (int) $candidate->bot_execution_target_id === $targetId
                        && (int) $candidate->bot_position_id === $submittedClose['position_id']
                        && (string) $candidate->client_order_id === $submittedClose['close_identity'];
                });

                if (!$execution || !$this->durableCloseIsFinalized($execution)) {
                    throw new DomainException('The isolated SL/TP run still has unresolved close or cleanup work.');
                }

                $this->releasePositionClaim(
                    $runId,
                    $targetId,
                    $submittedClose['position_id'],
                    $submittedClose['exchange_api_key_id'],
                    $submittedClose['market_identity']
                );
            }

            $record['state'] = self::STATE_COMPLETED;

            return $record;
        });
    }

    private function recordCloseIdentity(
        string $runId,
        int $nowTimestamp,
        int $targetId,
        int $accountId,
        int $positionId,
        array $marketIdentity,
        string $identityType,
        string $identity
    ): array {
        if (
            !in_array($identityType, ['close_client_order_id', 'close_exchange_order_id'], true)
            || trim($identity) === ''
        ) {
            throw new DomainException('The isolated SL/TP close identity is invalid.');
        }

        return $this->mutateRun(
            $runId,
            $nowTimestamp,
            function (array $record) use (
                $targetId,
                $accountId,
                $positionId,
                $marketIdentity,
                $identityType,
                $identity,
                $nowTimestamp
            ): array {
                if (
                    $record['state'] !== self::STATE_ACTIVE
                    || $record['evaluation_expires_at'] <= $nowTimestamp
                ) {
                    throw new DomainException('A close may begin submission only during active isolated evaluation.');
                }

                $submittedClose = [
                    'target_id' => $targetId,
                    'position_id' => $positionId,
                    'exchange_api_key_id' => $accountId,
                    'close_identity_type' => $identityType,
                    'close_identity' => $identity,
                    'market_identity' => $marketIdentity,
                    'submitted_at' => $nowTimestamp,
                ];
                $existing = $record['submitted_closes'][$targetId] ?? null;

                if ($existing !== null) {
                    $existingIdentity = $existing;
                    $submittedIdentity = $submittedClose;
                    unset($existingIdentity['submitted_at'], $submittedIdentity['submitted_at']);

                    if ($existingIdentity !== $submittedIdentity) {
                        throw new DomainException('The isolated SL/TP submitted-close identity cannot be replaced.');
                    }

                    return $record;
                }

                $record['submitted_closes'][$targetId] = $submittedClose;
                ksort($record['submitted_closes']);

                return $record;
            }
        );
    }

    private function releasePositionClaim(
        string $runId,
        int $targetId,
        int $positionId,
        int $accountId,
        array $marketIdentity
    ): void {
        $store = $this->runStore();

        $store->lock(
            $this->positionClaimLockKey($targetId, $positionId),
            self::RUN_LOCK_SECONDS
        )->block(self::RUN_LOCK_WAIT_SECONDS, function () use (
            $store,
            $runId,
            $targetId,
            $positionId,
            $accountId,
            $marketIdentity
        ): void {
            $key = $this->positionClaimCacheKey($targetId, $positionId);
            $encrypted = $store->get($key);

            if ($encrypted === null) {
                throw new DomainException('The completed isolated SL/TP position claim is missing.');
            }

            $claim = $this->validatedPositionClaim($encrypted, $targetId, $positionId);
            if (
                $claim['run_id'] !== $runId
                || $claim['exchange_api_key_id'] !== $accountId
                || $claim['market_identity'] !== $marketIdentity
            ) {
                throw new DomainException('The completed isolated SL/TP position claim changed ownership.');
            }

            $store->forget($key);
        });
    }

    public function issueRunEnvelope(
        string $runId,
        string $jobClass,
        array $expectedPositionIds,
        array $marketIdentities,
        ?DateTimeInterface $now = null
    ): array {
        $now ??= new DateTimeImmutable();
        $record = $this->readRun($runId, $now->getTimestamp());
        $this->assertRunMayAuthorizeEnvelope(
            $record,
            $jobClass,
            $expectedPositionIds,
            $marketIdentities,
            $now->getTimestamp()
        );
        $this->assertPositionClaims($record, $expectedPositionIds, $marketIdentities);

        return $this->issueEnvelope(
            $runId,
            $jobClass,
            $expectedPositionIds,
            $marketIdentities,
            $now
        );
    }

    /**
     * Bind a refreshed shared-cache price to one run, target and exact position.
     * This is market evidence, never permission to submit an order.
     */
    public function recordCollectedMarketPrice(
        string $runId,
        int $targetId,
        int $positionId,
        array $identity,
        SymbolPrice $price,
        ?DateTimeInterface $now = null
    ): void {
        $nowTimestamp = ($now ?? new DateTimeImmutable())->getTimestamp();
        $this->assertActiveRun($runId, $now);
        $identity = $this->validatedMarketIdentity($targetId, $identity);

        if (
            $positionId <= 0
            || $price->getKey() === null
            || !$price->current_price_updated_at
            || $price->current_price_updated_at->getTimestamp() > $nowTimestamp + 5
            || $price->current_price_updated_at->getTimestamp() < $nowTimestamp - self::ENVELOPE_TTL_SECONDS
            || (float) $price->current_price <= 0
        ) {
            throw new DomainException('The isolated market price evidence is incomplete or stale.');
        }

        foreach ($identity as $key => $value) {
            if ($price->getAttribute($key) !== $value) {
                throw new DomainException('The collected price belongs to a different market identity.');
            }
        }

        $payload = [
            'purpose' => self::PURPOSE,
            'version' => self::VERSION,
            'run_id' => $runId,
            'target_id' => $targetId,
            'position_id' => $positionId,
            'market_identity' => $identity,
            'price_id' => (int) $price->getKey(),
            'price_value' => sprintf('%.8f', (float) $price->current_price),
            'price_updated_at' => $price->current_price_updated_at->getTimestamp(),
            'recorded_at' => $nowTimestamp,
        ];

        $this->runStore()->put(
            $this->collectedPriceCacheKey($runId, $targetId, $positionId),
            $this->encrypter->encrypt(json_encode($payload, JSON_THROW_ON_ERROR), false),
            self::ENVELOPE_TTL_SECONDS
        );
    }

    /** Fail closed if price collection is absent, expired or no longer current. */
    public function assertRecentlyCollectedMarketPrice(
        string $runId,
        int $targetId,
        int $positionId,
        array $identity,
        SymbolPrice $price,
        ?DateTimeInterface $now = null
    ): void {
        $nowTimestamp = ($now ?? new DateTimeImmutable())->getTimestamp();
        $this->assertActiveRun($runId, $now);
        $identity = $this->validatedMarketIdentity($targetId, $identity);
        $encrypted = $this->runStore()->get($this->collectedPriceCacheKey($runId, $targetId, $positionId));

        if (!is_string($encrypted) || $encrypted === '') {
            throw new DomainException('There is no fresh price collection evidence for this isolated position.');
        }

        try {
            $record = json_decode($this->encrypter->decrypt($encrypted, false), true, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable $exception) {
            throw new DomainException('The isolated price collection evidence is invalid.', 0, $exception);
        }

        if (
            !is_array($record)
            || !$this->hasExactKeys($record, [
                'purpose', 'version', 'run_id', 'target_id', 'position_id', 'market_identity',
                'price_id', 'price_value', 'price_updated_at', 'recorded_at',
            ])
            || $record['purpose'] !== self::PURPOSE
            || $record['version'] !== self::VERSION
            || $record['run_id'] !== $runId
            || $record['target_id'] !== $targetId
            || $record['position_id'] !== $positionId
            || $record['market_identity'] !== $identity
            || $record['price_id'] !== (int) $price->getKey()
            || $record['price_value'] !== sprintf('%.8f', (float) $price->current_price)
            || !$price->current_price_updated_at
            || $price->current_price_updated_at->getTimestamp() > $nowTimestamp + 5
            || $price->current_price_updated_at->getTimestamp() < $nowTimestamp - self::ENVELOPE_TTL_SECONDS
            || !is_finite((float) $price->current_price)
            || (float) $price->current_price <= 0
            || $record['price_updated_at'] !== $price->current_price_updated_at->getTimestamp()
            || !is_int($record['recorded_at'])
            || $record['recorded_at'] > $nowTimestamp
            || $record['recorded_at'] <= $nowTimestamp - self::ENVELOPE_TTL_SECONDS
        ) {
            throw new DomainException('The isolated price collection does not match the current cached market.');
        }
    }

    private function collectedPriceCacheKey(string $runId, int $targetId, int $positionId): string
    {
        $this->assertRunId($runId);

        if (!isset(self::APPROVED_TARGETS[$targetId]) || $positionId <= 0) {
            throw new DomainException('The isolated market price target or position is invalid.');
        }

        return self::COLLECTED_PRICE_CACHE_KEY_PREFIX . $runId . ':' . $targetId . ':' . $positionId;
    }

    public function inspectQueue(string $runId, ?DateTimeInterface $now = null): array
    {
        $this->preflight();
        $nowTimestamp = ($now ?? new DateTimeImmutable())->getTimestamp();
        $record = $this->readRun($runId, $nowTimestamp);
        $queueConfig = $this->databaseQueueConfig();
        $table = $queueConfig['table'];
        $rows = $this->database
            ->connection($queueConfig['connection'] ?? null)
            ->table($table)
            ->where('queue', $record['queue'])
            ->orderBy('id')
            ->get(['id', 'payload', 'attempts', 'reserved_at', 'available_at', 'created_at']);

        $jobs = [];

        foreach ($rows as $row) {
            $jobs[] = $this->validatedQueueRow($row, $record, $nowTimestamp);
        }

        return [
            'run_id' => $runId,
            'queue' => $record['queue'],
            'state' => $record['state'],
            'jobs' => $jobs,
            'concurrent_insertion_possible' => true,
        ];
    }

    public function issueEnvelope(
        string $runId,
        string $jobClass,
        array $expectedPositionIds,
        array $marketIdentities,
        ?DateTimeInterface $now = null
    ): array {
        $nowTimestamp = ($now ?? new DateTimeImmutable())->getTimestamp();
        $this->assertRunId($runId);
        $this->assertAllowedJobClass($jobClass);
        $queue = $this->queueName($runId);
        $expiresAt = $nowTimestamp + self::ENVELOPE_TTL_SECONDS;
        $expectedPositionIds = $this->validatedPositionIds($expectedPositionIds);
        $marketIdentities = $this->validatedMarketIdentities($marketIdentities);

        if (array_keys($expectedPositionIds) !== array_keys($marketIdentities)) {
            throw new DomainException('The isolated SL/TP position and market target snapshots must match.');
        }

        $payload = [
            'purpose' => self::PURPOSE,
            'version' => self::VERSION,
            'run_id' => $runId,
            'queue' => $queue,
            'job_class' => $jobClass,
            'issued_at' => $nowTimestamp,
            'expires_at' => $expiresAt,
            'bot_id' => self::BOT_ID,
            'approved_targets' => self::APPROVED_TARGETS,
            'expected_position_ids' => $expectedPositionIds,
            'market_identities' => $marketIdentities,
        ];

        try {
            $encoded = json_encode($payload, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new DomainException('The isolated SL/TP execution envelope could not be encoded.', 0, $exception);
        }

        return [
            'run_id' => $runId,
            'queue' => $queue,
            'expires_at' => $expiresAt,
            'envelope' => $this->encrypter->encrypt($encoded, false),
        ];
    }

    public function openEnvelope(
        string $encryptedEnvelope,
        string $queue,
        ?DateTimeInterface $now = null
    ): array {
        try {
            $encoded = $this->encrypter->decrypt($encryptedEnvelope, false);
            $payload = json_decode($encoded, true, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable $exception) {
            throw new DomainException('The isolated SL/TP execution envelope is invalid.', 0, $exception);
        }

        if (!is_array($payload)) {
            throw new DomainException('The isolated SL/TP execution envelope is invalid.');
        }

        $this->assertEnvelopePayload(
            $payload,
            $queue,
            ($now ?? new DateTimeImmutable())->getTimestamp()
        );

        return $payload;
    }

    public function createDurableCloseBinding(
        string $encryptedEnvelope,
        string $queue,
        Bot $bot,
        BotExecutionTarget $target,
        ExchangeApiKey $account,
        Exchange $exchange,
        BotPosition $position,
        array $currentMarketIdentity,
        string $executionKey,
        string $clientOrderId,
        ?DateTimeInterface $now = null
    ): string {
        $payload = $this->assertExecution(
            $encryptedEnvelope,
            $queue,
            ProcessSymbolBotsJob::class,
            $bot,
            $target,
            $account,
            $exchange,
            $position,
            $currentMarketIdentity,
            $now
        );
        $targetId = (int) $target->getKey();
        $marketIdentity = $this->validatedMarketIdentity($targetId, $currentMarketIdentity);

        $this->assertCloseExecutionIdentity($executionKey, $clientOrderId);

        $binding = [
            'purpose' => self::DURABLE_CLOSE_BINDING_PURPOSE,
            'version' => self::DURABLE_CLOSE_BINDING_VERSION,
            'run_id' => $payload['run_id'],
            'queue' => $payload['queue'],
            'bot_id' => (int) $bot->getKey(),
            'target_id' => $targetId,
            'exchange_api_key_id' => (int) $account->getKey(),
            'position_id' => (int) $position->getKey(),
            'exchange_driver' => $marketIdentity['exchange'],
            'symbol' => $marketIdentity['symbol'],
            'market_type' => $marketIdentity['market_type'],
            'mode' => $marketIdentity['mode'],
            'execution_key' => $executionKey,
            'client_order_id' => $clientOrderId,
        ];

        try {
            return $this->encrypter->encrypt(json_encode($binding, JSON_THROW_ON_ERROR), false);
        } catch (Throwable $exception) {
            throw new DomainException('The isolated SL/TP durable close binding could not be created.', 0, $exception);
        }
    }

    /**
     * Lock order: run cache lock, then the caller's short database transaction.
     * Exchange requests must complete before this lock is acquired.
     */
    public function withActivePreparationLock(
        string $runId,
        callable $callback,
        ?DateTimeInterface $now = null
    ): mixed {
        $nowTimestamp = ($now ?? new DateTimeImmutable())->getTimestamp();
        $this->assertRunId($runId);
        $store = $this->runStore();

        try {
            return $store->lock(
                $this->runLockKey($runId),
                self::RUN_LOCK_SECONDS
            )->block(
                self::RUN_LOCK_WAIT_SECONDS,
                function () use ($store, $runId, $nowTimestamp, $callback): mixed {
                    $record = $this->readRunFromStore($store, $runId, $nowTimestamp);

                    if (
                        $record['state'] !== self::STATE_ACTIVE
                        || $record['evaluation_expires_at'] <= $nowTimestamp
                    ) {
                        throw new DomainException('Only an active isolated SL/TP run may prepare a close.');
                    }

                    return $callback($record);
                }
            );
        } catch (LockTimeoutException $exception) {
            throw new DomainException('The isolated SL/TP run is busy and no close was prepared.', 0, $exception);
        }
    }

    public function verifyDurableCloseBinding(
        string $encryptedBinding,
        string $expectedRunId,
        string $expectedQueue,
        BotOrderExecution $execution,
        Bot $bot,
        BotExecutionTarget $target,
        ExchangeApiKey $account,
        Exchange $exchange,
        BotPosition $position,
        array $currentMarketIdentity
    ): array {
        $binding = $this->openDurableCloseBinding($encryptedBinding);
        $targetId = (int) $target->getKey();
        $positionId = (int) $position->getKey();
        $marketIdentity = $this->validatedMarketIdentity($targetId, $currentMarketIdentity);

        $this->assertBot($bot);
        $this->assertTarget($target);
        $this->assertAccount($targetId, $account, $exchange);
        $this->assertPositionIdentity($targetId, $position, $positionId);
        $this->assertRunId($expectedRunId);
        $this->assertCloseExecutionIdentity(
            (string) $execution->execution_key,
            (string) $execution->client_order_id
        );

        if (
            $expectedQueue !== $this->queueName($expectedRunId)
            || $binding['run_id'] !== $expectedRunId
            || $binding['queue'] !== $expectedQueue
            || $binding['bot_id'] !== (int) $bot->getKey()
            || $binding['target_id'] !== $targetId
            || $binding['exchange_api_key_id'] !== (int) $account->getKey()
            || $binding['position_id'] !== $positionId
            || $binding['exchange_driver'] !== $marketIdentity['exchange']
            || $binding['symbol'] !== $marketIdentity['symbol']
            || $binding['market_type'] !== $marketIdentity['market_type']
            || $binding['mode'] !== $marketIdentity['mode']
            || (int) $execution->bot_id !== (int) $bot->getKey()
            || (int) $execution->bot_execution_target_id !== $targetId
            || (int) $execution->bot_position_id !== $positionId
            || $binding['execution_key'] !== (string) $execution->execution_key
            || $binding['client_order_id'] !== (string) $execution->client_order_id
        ) {
            throw new DomainException('The isolated SL/TP durable close binding does not match the execution.');
        }

        return $binding;
    }

    public function openDurableCloseBinding(string $encryptedBinding): array
    {
        try {
            $encoded = $this->encrypter->decrypt($encryptedBinding, false);
            $binding = json_decode($encoded, true, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable $exception) {
            throw new DomainException('The isolated SL/TP durable close binding is invalid.', 0, $exception);
        }

        $requiredKeys = [
            'purpose',
            'version',
            'run_id',
            'queue',
            'bot_id',
            'target_id',
            'exchange_api_key_id',
            'position_id',
            'exchange_driver',
            'symbol',
            'market_type',
            'mode',
            'execution_key',
            'client_order_id',
        ];

        if (!is_array($binding) || !$this->hasExactKeys($binding, $requiredKeys)) {
            throw new DomainException('The isolated SL/TP durable close binding shape is invalid.');
        }

        $this->assertRunId($binding['run_id'] ?? null);
        $targetId = $binding['target_id'] ?? null;
        $approved = is_int($targetId) ? (self::APPROVED_TARGETS[$targetId] ?? null) : null;

        if (
            $binding['purpose'] !== self::DURABLE_CLOSE_BINDING_PURPOSE
            || $binding['version'] !== self::DURABLE_CLOSE_BINDING_VERSION
            || $binding['queue'] !== $this->queueName($binding['run_id'])
            || $binding['bot_id'] !== self::BOT_ID
            || $approved === null
            || $binding['exchange_api_key_id'] !== $approved['exchange_api_key_id']
            || !is_int($binding['position_id'])
            || $binding['position_id'] <= 0
            || $binding['exchange_driver'] !== $approved['driver']
            || !is_string($binding['symbol'])
            || $binding['symbol'] === ''
            || $binding['symbol'] !== trim($binding['symbol'])
            || $binding['symbol'] !== strtoupper($binding['symbol'])
            || $binding['market_type'] !== $approved['market_type']
            || $binding['mode'] !== $approved['mode']
        ) {
            throw new DomainException('The isolated SL/TP durable close binding is outside its approved scope.');
        }

        $this->assertCloseExecutionIdentity(
            $binding['execution_key'] ?? null,
            $binding['client_order_id'] ?? null
        );

        return $binding;
    }

    public function assertBot(Bot $bot): void
    {
        $this->assertAttributesPresent($bot, [
            'id',
            'is_live',
            'status',
            'is_child_bot',
            'parent_bot_id',
            'share_id',
        ]);

        if (
            (int) $bot->getKey() !== self::BOT_ID
            || $bot->is_live !== false
            || $bot->status !== true
            || $bot->is_child_bot !== false
            || $bot->parent_bot_id !== null
            || $bot->share_id !== null
        ) {
            throw new DomainException('The bot is outside the isolated SL/TP TESTNET scope.');
        }
    }

    public function assertTarget(BotExecutionTarget $target): void
    {
        $this->assertAttributesPresent($target, [
            'id',
            'bot_id',
            'exchange_api_key_id',
            'enabled',
        ]);

        $targetId = (int) $target->getKey();
        $approved = self::APPROVED_TARGETS[$targetId] ?? null;

        if (
            $approved === null
            || (int) $target->bot_id !== self::BOT_ID
            || (int) $target->exchange_api_key_id !== $approved['exchange_api_key_id']
            || $target->enabled !== true
        ) {
            throw new DomainException('The execution target is outside the isolated SL/TP TESTNET scope.');
        }
    }

    public function assertAccount(
        int $targetId,
        ExchangeApiKey $account,
        Exchange $exchange
    ): void {
        $this->assertAttributesPresent($account, ['id', 'exchange_id', 'is_live']);
        $this->assertAttributesPresent($exchange, ['id', 'driver', 'market_type']);

        $approved = self::APPROVED_TARGETS[$targetId] ?? null;

        if (
            $approved === null
            || (int) $account->getKey() !== $approved['exchange_api_key_id']
            || $account->is_live !== false
            || (int) $account->exchange_id !== (int) $exchange->getKey()
            || $exchange->driver !== $approved['driver']
            || $exchange->market_type !== $approved['market_type']
        ) {
            throw new DomainException('The exchange account is outside the isolated SL/TP TESTNET scope.');
        }
    }

    public function assertPosition(
        int $targetId,
        BotPosition $position,
        int $expectedPositionId
    ): void {
        $this->assertPositionIdentity($targetId, $position, $expectedPositionId);
        $this->assertAttributesPresent($position, [
            'price_exit',
            'close_source',
        ]);

        if (
            $position->price_exit !== null
            || $position->close_source !== null
        ) {
            throw new DomainException('The position is outside the isolated SL/TP TESTNET scope.');
        }
    }

    public function assertPositionForJob(
        string $jobClass,
        int $targetId,
        BotPosition $position,
        int $expectedPositionId
    ): void {
        $this->assertAllowedJobClass($jobClass);

        if ($jobClass === ProcessSymbolBotsJob::class) {
            $this->assertPosition($targetId, $position, $expectedPositionId);

            return;
        }

        $this->assertPostClosePosition(
            $targetId,
            $position,
            $expectedPositionId,
            $jobClass === RetryBotSlTpProtectionCleanup::class
        );
    }

    public function assertMarketIdentity(
        int $targetId,
        array $envelopeIdentity,
        array $currentIdentity
    ): void {
        $expected = $this->validatedMarketIdentity($targetId, $envelopeIdentity);
        $current = $this->validatedMarketIdentity($targetId, $currentIdentity);

        if ($current !== $expected) {
            throw new DomainException('The market identity changed after isolated SL/TP dispatch.');
        }
    }

    /**
     * Seal the exact serialized command produced by Laravel's queue serializer.
     * A copied authorization envelope alone must not permit a different PHP
     * object graph to be supplied to Laravel's unserialize() path.
     */
    public function sealReservedSerializedCommand(string $command, array $metadata): string
    {
        try {
            return $this->encrypter->encrypt(
                json_encode($this->serializedCommandSealIdentity($command, $metadata), JSON_THROW_ON_ERROR),
                false
            );
        } catch (Throwable $exception) {
            throw new DomainException('The isolated SL/TP serialized command could not be sealed.', 0, $exception);
        }
    }

    public function assertReservedSerializedCommandSeal(
        string $encryptedSeal,
        string $command,
        array $metadata
    ): void {
        if ($encryptedSeal === '') {
            throw new DomainException('The isolated SL/TP command seal is missing.');
        }

        try {
            $sealed = json_decode(
                $this->encrypter->decrypt($encryptedSeal, false),
                true,
                512,
                JSON_THROW_ON_ERROR
            );
        } catch (Throwable $exception) {
            throw new DomainException('The isolated SL/TP command seal is invalid.', 0, $exception);
        }

        if ($sealed !== $this->serializedCommandSealIdentity($command, $metadata)) {
            throw new DomainException('The isolated SL/TP serialized command has been altered.');
        }
    }

    private function serializedCommandSealIdentity(string $command, array $metadata): array
    {
        if (
            !is_string($metadata['run_id'] ?? null)
            || !is_string($metadata['queue'] ?? null)
            || !is_string($metadata['job_class'] ?? null)
            || !is_string($metadata['envelope'] ?? null)
            || !is_array($metadata['expected_position_ids'] ?? null)
        ) {
            throw new DomainException('The isolated SL/TP command seal identity is malformed.');
        }

        return [
            'purpose' => self::PURPOSE . '-serialized-command',
            'version' => self::VERSION,
            'run_id' => $metadata['run_id'],
            'queue' => $metadata['queue'],
            'job_class' => $metadata['job_class'],
            'expected_position_ids' => $metadata['expected_position_ids'],
            'envelope_sha256' => hash('sha256', $metadata['envelope']),
            'command_sha256' => hash('sha256', $command),
        ];
    }

    /**
     * Worker-time authorization for a previously authenticated queue envelope.
     * Unlike inspectQueue(), this runs for each reserved isolated job before
     * Laravel deserializes its queued command. It never creates authority.
     */
    public function assertWorkerReservationScope(
        string $runId,
        string $queue,
        string $jobClass,
        array $expectedPositionIds,
        array $marketIdentities,
        ?DateTimeInterface $now = null
    ): void {
        $nowTimestamp = ($now ?? new DateTimeImmutable())->getTimestamp();
        $this->assertRunId($runId);
        $this->assertAllowedJobClass($jobClass);

        if ($queue !== $this->queueName($runId)) {
            throw new DomainException('Reserved SL/TP queue does not match its run.');
        }

        // Enforce the same state and exclusive claim checks as queue-check,
        // including submitted-close snapshots for recovery-only classes.
        // Read errors also fail closed: no database/cache availability means
        // that a job cannot acquire worker authorization.
        try {
            $record = $this->readRun($runId, $nowTimestamp);
            $this->assertRunMayAuthorizeEnvelope(
                $record,
                $jobClass,
                $expectedPositionIds,
                $marketIdentities,
                $nowTimestamp
            );
            $this->assertPositionClaims($record, $expectedPositionIds, $marketIdentities);
        } catch (DomainException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            throw new DomainException(
                'The isolated SL/TP run or position-claim authority is unavailable.',
                0,
                $exception
            );
        }
    }

    public function assertAllowedJobClass(string $jobClass): void
    {
        if (!in_array($jobClass, self::ALLOWED_JOB_CLASSES, true)) {
            throw new DomainException('The job class is not approved for isolated SL/TP execution.');
        }
    }

    public function assertExecution(
        string $encryptedEnvelope,
        string $queue,
        string $jobClass,
        Bot $bot,
        BotExecutionTarget $target,
        ExchangeApiKey $account,
        Exchange $exchange,
        BotPosition $position,
        array $currentMarketIdentity,
        ?DateTimeInterface $now = null
    ): array {
        $now ??= new DateTimeImmutable();
        $payload = $this->openEnvelope($encryptedEnvelope, $queue, $now);
        $targetId = (int) $target->getKey();

        $this->assertAllowedJobClass($jobClass);

        if (
            $payload['job_class'] !== $jobClass
            || !array_key_exists($targetId, $payload['expected_position_ids'])
        ) {
            throw new DomainException('The job or target is absent from the isolated SL/TP execution snapshot.');
        }

        $this->assertBot($bot);
        $this->assertTarget($target);
        $this->assertAccount($targetId, $account, $exchange);
        $this->assertPositionForJob(
            $jobClass,
            $targetId,
            $position,
            $payload['expected_position_ids'][$targetId]
        );
        $this->assertMarketIdentity(
            $targetId,
            $payload['market_identities'][$targetId] ?? [],
            $currentMarketIdentity
        );
        $this->assertRunExecutionAuthorization(
            $payload['run_id'],
            $jobClass,
            $targetId,
            $position,
            $payload['market_identities'][$targetId],
            $now->getTimestamp()
        );

        return $payload;
    }

    public function assertActiveRun(
        string $runId,
        ?DateTimeInterface $now = null
    ): void
    {
        $nowTimestamp = ($now ?? new DateTimeImmutable())->getTimestamp();
        $record = $this->readRun($runId, $nowTimestamp);

        if (
            $record['state'] !== self::STATE_ACTIVE
            || $record['evaluation_expires_at'] <= $nowTimestamp
        ) {
            throw new DomainException('The isolated SL/TP run is not active for evaluation.');
        }
    }

    private function assertLifecycleDependenciesAvailable(): void
    {
        if ($this->cache === null || $this->database === null || $this->config === null) {
            throw new DomainException('The durable isolated SL/TP run authority is unavailable.');
        }
    }

    private function databaseCacheConfig(): array
    {
        $this->assertLifecycleDependenciesAvailable();
        $config = $this->config->get('cache.stores.database');

        if (!is_array($config) || ($config['driver'] ?? null) !== 'database') {
            throw new DomainException('The isolated SL/TP run authority requires the database cache store.');
        }

        return $config;
    }

    private function databaseQueueConfig(): array
    {
        $this->assertLifecycleDependenciesAvailable();
        $config = $this->config->get('queue.connections.database');

        if (!is_array($config) || ($config['driver'] ?? null) !== 'database') {
            throw new DomainException('The isolated SL/TP queue inspection requires the database queue connection.');
        }

        return $config;
    }

    private function runStore(): CacheRepository
    {
        $this->databaseCacheConfig();

        return $this->cache->store('database');
    }

    private function readRun(string $runId, int $nowTimestamp): array
    {
        $this->assertRunId($runId);

        return $this->readRunFromStore($this->runStore(), $runId, $nowTimestamp);
    }

    private function readRunFromStore(
        CacheRepository $store,
        string $runId,
        int $nowTimestamp
    ): array {
        $encrypted = $store->get($this->runCacheKey($runId));

        if (!is_string($encrypted) || $encrypted === '') {
            throw new DomainException('The isolated SL/TP run is missing or expired.');
        }

        try {
            $encoded = $this->encrypter->decrypt($encrypted, false);
            $record = json_decode($encoded, true, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable $exception) {
            throw new DomainException('The isolated SL/TP run record is invalid.', 0, $exception);
        }

        if (!is_array($record)) {
            throw new DomainException('The isolated SL/TP run record is invalid.');
        }

        return $this->validatedRunRecord($record, $runId, $nowTimestamp);
    }

    private function mutateRun(
        string $runId,
        int $nowTimestamp,
        callable $mutation
    ): array {
        $this->assertRunId($runId);
        $store = $this->runStore();

        try {
            return $store->lock(
                $this->runLockKey($runId),
                self::RUN_LOCK_SECONDS
            )->block(
                self::RUN_LOCK_WAIT_SECONDS,
                function () use ($store, $runId, $nowTimestamp, $mutation): array {
                    $record = $this->readRunFromStore($store, $runId, $nowTimestamp);
                    $updated = $mutation($record);
                    $updated['updated_at'] = $nowTimestamp;
                    $updated = $this->validatedRunRecord($updated, $runId, $nowTimestamp);
                    $store->put(
                        $this->runCacheKey($runId),
                        $this->encryptRunRecord($updated),
                        max(1, $updated['expires_at'] - $nowTimestamp)
                    );

                    return $updated;
                }
            );
        } catch (LockTimeoutException $exception) {
            throw new DomainException('The isolated SL/TP run is busy and remains unchanged.', 0, $exception);
        }
    }

    private function validatedRunRecord(
        array $record,
        string $runId,
        int $nowTimestamp
    ): array {
        $requiredKeys = [
            'purpose',
            'version',
            'run_id',
            'queue',
            'state',
            'created_at',
            'updated_at',
            'evaluation_expires_at',
            'expires_at',
            'approved_targets',
            'submitted_closes',
        ];

        if (!$this->hasExactKeys($record, $requiredKeys)) {
            throw new DomainException('The isolated SL/TP run record shape is invalid.');
        }

        $this->assertRunId($record['run_id'] ?? null);

        if (
            $record['purpose'] !== self::PURPOSE
            || $record['version'] !== self::VERSION
            || $record['run_id'] !== $runId
            || $record['queue'] !== $this->queueName($runId)
            || !is_string($record['state'])
            || !array_key_exists($record['state'], self::ALLOWED_TRANSITIONS)
            || !is_int($record['created_at'])
            || !is_int($record['updated_at'])
            || !is_int($record['evaluation_expires_at'])
            || !is_int($record['expires_at'])
            || $record['updated_at'] < $record['created_at']
            || $record['evaluation_expires_at'] - $record['created_at'] !== self::EVALUATION_WINDOW_SECONDS
            || $record['expires_at'] - $record['created_at'] !== self::RUN_TTL_SECONDS
            || $record['evaluation_expires_at'] >= $record['expires_at']
            || $record['approved_targets'] !== self::APPROVED_TARGETS
            || !is_array($record['submitted_closes'])
        ) {
            throw new DomainException('The isolated SL/TP run record is outside its approved scope.');
        }

        $this->validateSubmittedCloses(
            $record['submitted_closes'],
            $record['created_at'],
            $record['expires_at']
        );

        if ($record['expires_at'] <= $nowTimestamp) {
            throw new DomainException('The isolated SL/TP run is missing or expired.');
        }

        return $record;
    }

    private function validateSubmittedCloses(
        array $submittedCloses,
        int $createdAt,
        int $expiresAt
    ): void
    {
        foreach ($submittedCloses as $targetId => $submittedClose) {
            $approved = self::APPROVED_TARGETS[$targetId] ?? null;
            $requiredKeys = [
                'target_id',
                'position_id',
                'exchange_api_key_id',
                'close_identity_type',
                'close_identity',
                'market_identity',
                'submitted_at',
            ];

            if (
                $approved === null
                || !is_array($submittedClose)
                || !$this->hasExactKeys($submittedClose, $requiredKeys)
                || $submittedClose['target_id'] !== $targetId
                || !is_int($submittedClose['position_id'])
                || $submittedClose['position_id'] <= 0
                || $submittedClose['exchange_api_key_id'] !== $approved['exchange_api_key_id']
                || !in_array($submittedClose['close_identity_type'], [
                    'close_client_order_id',
                    'close_exchange_order_id',
                ], true)
                || !is_string($submittedClose['close_identity'])
                || trim($submittedClose['close_identity']) === ''
                || !is_int($submittedClose['submitted_at'])
                || $submittedClose['submitted_at'] < $createdAt
                || $submittedClose['submitted_at'] >= $expiresAt
            ) {
                throw new DomainException('The isolated SL/TP submitted-close record is invalid.');
            }

            if (!is_array($submittedClose['market_identity'])) {
                throw new DomainException('The isolated SL/TP submitted-close market identity is invalid.');
            }

            $this->validatedMarketIdentity($targetId, $submittedClose['market_identity']);
        }
    }

    private function assertRunMayAuthorizeEnvelope(
        array $record,
        string $jobClass,
        array $expectedPositionIds,
        array $marketIdentities,
        int $nowTimestamp
    ): void {
        $this->assertAllowedJobClass($jobClass);
        $expectedPositionIds = $this->validatedPositionIds($expectedPositionIds);
        $marketIdentities = $this->validatedMarketIdentities($marketIdentities);

        if (array_keys($expectedPositionIds) !== array_keys($marketIdentities)) {
            throw new DomainException('The isolated SL/TP position and market target snapshots must match.');
        }

        if ($jobClass === ProcessSymbolBotsJob::class) {
            if (
                $record['state'] !== self::STATE_ACTIVE
                || $record['evaluation_expires_at'] <= $nowTimestamp
            ) {
                throw new DomainException('The isolated SL/TP run cannot authorize a new evaluation.');
            }

            return;
        }

        if (!in_array($record['state'], [self::STATE_ACTIVE, self::STATE_DRAINING], true)) {
            throw new DomainException('The isolated SL/TP run cannot authorize close recovery.');
        }

        $this->assertRecoverySnapshot($record, $expectedPositionIds, $marketIdentities);
    }

    private function assertRecoverySnapshot(
        array $record,
        array $expectedPositionIds,
        array $marketIdentities
    ): void {
        foreach ($expectedPositionIds as $targetId => $positionId) {
            $submittedClose = $record['submitted_closes'][$targetId] ?? null;

            if (
                !is_array($submittedClose)
                || $submittedClose['position_id'] !== $positionId
                || $submittedClose['market_identity'] !== $marketIdentities[$targetId]
            ) {
                throw new DomainException('Close recovery is outside the durable submitted-close snapshot.');
            }
        }
    }

    private function assertRunExecutionAuthorization(
        string $runId,
        string $jobClass,
        int $targetId,
        BotPosition $position,
        array $marketIdentity,
        int $nowTimestamp
    ): void {
        $record = $this->readRun($runId, $nowTimestamp);

        if ($jobClass === ProcessSymbolBotsJob::class) {
            if (
                $record['state'] !== self::STATE_ACTIVE
                || $record['evaluation_expires_at'] <= $nowTimestamp
            ) {
                throw new DomainException('The isolated SL/TP run is not active for evaluation.');
            }

            $this->assertPositionClaimOwnership(
                $runId,
                $targetId,
                (int) $position->getKey(),
                self::APPROVED_TARGETS[$targetId]['exchange_api_key_id'],
                $marketIdentity
            );

            return;
        }

        if (!in_array($record['state'], [self::STATE_ACTIVE, self::STATE_DRAINING], true)) {
            throw new DomainException('The isolated SL/TP run cannot authorize close recovery.');
        }

        $submittedClose = $record['submitted_closes'][$targetId] ?? null;

        if (
            !is_array($submittedClose)
            || $submittedClose['position_id'] !== (int) $position->getKey()
            || $submittedClose['market_identity'] !== $marketIdentity
            || $position->getAttribute($submittedClose['close_identity_type']) !== $submittedClose['close_identity']
        ) {
            throw new DomainException('Close recovery does not match the durable submitted-close identity.');
        }

        $this->assertPositionClaimOwnership(
            $runId,
            $targetId,
            (int) $position->getKey(),
            self::APPROVED_TARGETS[$targetId]['exchange_api_key_id'],
            $marketIdentity
        );
    }

    private function closeExecutionIdentity(BotPosition $position): array
    {
        foreach (['close_client_order_id', 'close_exchange_order_id'] as $attribute) {
            $identity = $position->getAttribute($attribute);

            if (is_string($identity) && trim($identity) !== '') {
                return [$attribute, $identity];
            }
        }

        throw new DomainException('Close recovery requires a durable submitted-close identity.');
    }

    private function validatedQueueRow(object $row, array $record, int $nowTimestamp): array
    {
        $id = $this->queueInteger($row->id ?? null, false);
        $attempts = $this->queueInteger($row->attempts ?? null, true);
        $availableAt = $this->queueInteger($row->available_at ?? null, false);
        $createdAt = $this->queueInteger($row->created_at ?? null, false);
        $reservedAt = ($row->reserved_at ?? null) === null
            ? null
            : $this->queueInteger($row->reserved_at, false);
        $payload = $row->payload ?? null;

        if (!is_string($payload)) {
            throw new DomainException('The isolated queue contains a malformed job payload.');
        }

        try {
            $decoded = json_decode($payload, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new DomainException('The isolated queue contains a malformed job payload.', 0, $exception);
        }

        if (
            !is_array($decoded)
            || !is_string($decoded['uuid'] ?? null)
            || !Str::isUuid($decoded['uuid'])
            || !is_string($decoded['displayName'] ?? null)
            || ($decoded['job'] ?? null) !== 'Illuminate\\Queue\\CallQueuedHandler@call'
            || !is_array($decoded['data'] ?? null)
            || !is_string($decoded['data']['commandName'] ?? null)
            || !is_string($decoded['data']['command'] ?? null)
            || !is_array($decoded['data']['isolation'] ?? null)
            || !is_string($decoded['data']['isolation_command_seal'] ?? null)
        ) {
            throw new DomainException('The isolated queue contains a malformed job payload.');
        }

        $jobClass = $decoded['data']['commandName'];
        $serializedClass = $this->serializedJobClass($decoded['data']['command']);

        $this->assertAllowedJobClass($jobClass);

        if ($decoded['displayName'] !== $jobClass || $serializedClass !== $jobClass) {
            throw new DomainException('The isolated queue job identity is inconsistent.');
        }

        $metadata = $decoded['data']['isolation'];

        if (
            !$this->hasExactKeys($metadata, [
                'envelope',
                'expected_position_ids',
                'job_class',
                'queue',
                'run_id',
            ])
            || !is_string($metadata['envelope'])
            || $metadata['envelope'] === ''
            || !is_array($metadata['expected_position_ids'])
            || $metadata['job_class'] !== $jobClass
            || $metadata['run_id'] !== $record['run_id']
            || $metadata['queue'] !== $record['queue']
        ) {
            throw new DomainException('The isolated queue job authorization metadata is invalid.');
        }

        // Match the worker's pre-deserialization command integrity check.
        // Legacy unsigned jobs and jobs altered after sealing must not pass
        // the operator's read-only queue inspection.
        $this->assertReservedSerializedCommandSeal(
            $decoded['data']['isolation_command_seal'],
            $decoded['data']['command'],
            $metadata
        );

        $envelope = $this->openEnvelope($metadata['envelope'], $record['queue'], new DateTimeImmutable('@' . $nowTimestamp));

        if (
            $envelope['run_id'] !== $record['run_id']
            || $envelope['job_class'] !== $jobClass
            || $envelope['expected_position_ids'] !== $metadata['expected_position_ids']
        ) {
            throw new DomainException('The isolated queue job authorization does not match its job identity.');
        }

        $this->assertRunMayAuthorizeEnvelope(
            $record,
            $jobClass,
            $envelope['expected_position_ids'],
            $envelope['market_identities'],
            $nowTimestamp
        );
        $this->assertPositionClaims(
            $record,
            $envelope['expected_position_ids'],
            $envelope['market_identities']
        );

        $reservationState = $reservedAt !== null
            ? 'reserved'
            : ($availableAt <= $nowTimestamp ? 'available' : 'delayed');

        return [
            'id' => $id,
            'uuid' => $decoded['uuid'],
            'job_class' => $jobClass,
            'expected_position_ids' => $envelope['expected_position_ids'],
            'attempts' => $attempts,
            'available_at' => $availableAt,
            'reserved_at' => $reservedAt,
            'reservation_state' => $reservationState,
            'created_at' => $createdAt,
        ];
    }

    private function serializedJobClass(string $serialized): string
    {
        if (preg_match('/^O:(\d+):"([^"]+)":/', $serialized, $matches) !== 1) {
            throw new DomainException('The isolated queue contains an unreadable job identity.');
        }

        $class = $matches[2];

        if (strlen($class) !== (int) $matches[1]) {
            throw new DomainException('The isolated queue contains an unreadable job identity.');
        }

        return $class;
    }

    private function queueInteger(mixed $value, bool $allowZero): int
    {
        if (is_string($value) && ctype_digit($value)) {
            $value = (int) $value;
        }

        if (!is_int($value) || ($allowZero ? $value < 0 : $value <= 0)) {
            throw new DomainException('The isolated queue contains invalid job metadata.');
        }

        return $value;
    }

    private function encryptRunRecord(array $record): string
    {
        try {
            return $this->encrypter->encrypt(
                json_encode($record, JSON_THROW_ON_ERROR),
                false
            );
        } catch (JsonException $exception) {
            throw new DomainException('The isolated SL/TP run record could not be encoded.', 0, $exception);
        }
    }

    private function encryptPositionClaim(array $claim): string
    {
        try {
            return $this->encrypter->encrypt(
                json_encode($claim, JSON_THROW_ON_ERROR),
                false
            );
        } catch (JsonException $exception) {
            throw new DomainException('The isolated SL/TP position claim could not be encoded.', 0, $exception);
        }
    }

    private function runCacheKey(string $runId): string
    {
        return self::RUN_CACHE_KEY_PREFIX . $runId;
    }

    private function runLockKey(string $runId): string
    {
        return $this->runCacheKey($runId) . ':lock';
    }

    private function positionClaimCacheKey(int $targetId, int $positionId): string
    {
        return self::POSITION_CLAIM_CACHE_KEY_PREFIX
            . self::BOT_ID . ':' . $targetId . ':' . $positionId;
    }

    private function positionClaimLockKey(int $targetId, int $positionId): string
    {
        return $this->positionClaimCacheKey($targetId, $positionId) . ':lock';
    }

    private function assertPositionClaims(
        array $run,
        array $expectedPositionIds,
        array $marketIdentities
    ): void {
        foreach ($expectedPositionIds as $targetId => $positionId) {
            $this->assertPositionClaimOwnership(
                $run['run_id'],
                $targetId,
                $positionId,
                self::APPROVED_TARGETS[$targetId]['exchange_api_key_id'],
                $marketIdentities[$targetId]
            );
        }
    }

    private function assertPositionClaimOwnership(
        string $runId,
        int $targetId,
        int $positionId,
        int $accountId,
        array $marketIdentity
    ): void {
        $encrypted = $this->runStore()->get($this->positionClaimCacheKey($targetId, $positionId));

        if ($encrypted === null) {
            throw new DomainException('The isolated SL/TP position is not exclusively claimed.');
        }

        $claim = $this->validatedPositionClaim($encrypted, $targetId, $positionId);

        if (
            $claim['run_id'] !== $runId
            || $claim['queue'] !== $this->queueName($runId)
            || $claim['exchange_api_key_id'] !== $accountId
            || $claim['market_identity'] !== $marketIdentity
        ) {
            throw new DomainException('The isolated SL/TP position claim does not match the execution scope.');
        }
    }

    private function validatedPositionClaim(
        mixed $encrypted,
        int $targetId,
        int $positionId
    ): array {
        if (!is_string($encrypted) || $encrypted === '') {
            throw new DomainException('The isolated SL/TP position claim is invalid.');
        }

        try {
            $encoded = $this->encrypter->decrypt($encrypted, false);
            $claim = json_decode($encoded, true, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable $exception) {
            throw new DomainException('The isolated SL/TP position claim is invalid.', 0, $exception);
        }

        $requiredKeys = [
            'purpose',
            'version',
            'state',
            'run_id',
            'queue',
            'bot_id',
            'target_id',
            'position_id',
            'exchange_api_key_id',
            'market_identity',
            'claimed_at',
            'owner_run_created_at',
            'owner_evaluation_expires_at',
            'owner_run_expires_at',
        ];
        $approved = self::APPROVED_TARGETS[$targetId] ?? null;

        if (
            !is_array($claim)
            || !$this->hasExactKeys($claim, $requiredKeys)
            || $approved === null
            || $claim['purpose'] !== self::PURPOSE
            || $claim['version'] !== self::VERSION
            || $claim['state'] !== self::POSITION_CLAIM_STATE_OWNED
            || $claim['bot_id'] !== self::BOT_ID
            || $claim['target_id'] !== $targetId
            || $claim['position_id'] !== $positionId
            || $claim['exchange_api_key_id'] !== $approved['exchange_api_key_id']
            || !is_array($claim['market_identity'])
            || !is_int($claim['claimed_at'])
            || !is_int($claim['owner_run_created_at'])
            || !is_int($claim['owner_evaluation_expires_at'])
            || !is_int($claim['owner_run_expires_at'])
            || $claim['owner_evaluation_expires_at'] - $claim['owner_run_created_at'] !== self::EVALUATION_WINDOW_SECONDS
            || $claim['owner_run_expires_at'] - $claim['owner_run_created_at'] !== self::RUN_TTL_SECONDS
            || $claim['claimed_at'] < $claim['owner_run_created_at']
            || $claim['claimed_at'] >= $claim['owner_evaluation_expires_at']
        ) {
            throw new DomainException('The isolated SL/TP position claim is invalid.');
        }

        $this->assertRunId($claim['run_id'] ?? null);

        if (
            $claim['queue'] !== $this->queueName($claim['run_id'])
            || $claim['market_identity'] !== $this->validatedMarketIdentity(
                $targetId,
                $claim['market_identity']
            )
        ) {
            throw new DomainException('The isolated SL/TP position claim is outside its approved scope.');
        }

        return $claim;
    }

    private function assertEnvelopePayload(array $payload, string $queue, int $nowTimestamp): void
    {
        $requiredKeys = [
            'purpose',
            'version',
            'run_id',
            'queue',
            'job_class',
            'issued_at',
            'expires_at',
            'bot_id',
            'approved_targets',
            'expected_position_ids',
            'market_identities',
        ];

        if (!$this->hasExactKeys($payload, $requiredKeys)) {
            throw new DomainException('The isolated SL/TP execution envelope shape is invalid.');
        }

        if (
            !is_string($payload['job_class'])
            || !is_array($payload['expected_position_ids'])
            || !is_array($payload['market_identities'])
        ) {
            throw new DomainException('The isolated SL/TP execution envelope types are invalid.');
        }

        $this->assertRunId($payload['run_id']);
        $this->assertAllowedJobClass($payload['job_class']);
        $expectedQueue = $this->queueName($payload['run_id']);

        if (
            $payload['purpose'] !== self::PURPOSE
            || $payload['version'] !== self::VERSION
            || $payload['queue'] !== $expectedQueue
            || $queue !== $expectedQueue
            || $payload['bot_id'] !== self::BOT_ID
            || $payload['approved_targets'] !== self::APPROVED_TARGETS
            || !is_int($payload['issued_at'])
            || !is_int($payload['expires_at'])
            || $payload['issued_at'] > $nowTimestamp
            || $payload['expires_at'] <= $nowTimestamp
            || $payload['expires_at'] - $payload['issued_at'] !== self::ENVELOPE_TTL_SECONDS
        ) {
            throw new DomainException('The isolated SL/TP execution envelope is outside its approved scope.');
        }

        $positionIds = $this->validatedPositionIds($payload['expected_position_ids']);
        $marketIdentities = $this->validatedMarketIdentities($payload['market_identities']);

        if (array_keys($positionIds) !== array_keys($marketIdentities)) {
            throw new DomainException('The isolated SL/TP position and market target snapshots must match.');
        }
    }

    private function validatedPositionIds(array $positionIds): array
    {
        $this->assertApprovedTargetSubset($positionIds);

        foreach ($positionIds as $positionId) {
            if (!is_int($positionId) || $positionId <= 0) {
                throw new DomainException('Every approved target requires an exact positive position ID.');
            }
        }

        ksort($positionIds);

        return $positionIds;
    }

    private function validatedMarketIdentities(array $marketIdentities): array
    {
        $this->assertApprovedTargetSubset($marketIdentities);

        foreach ($marketIdentities as $targetId => $identity) {
            if (!is_array($identity)) {
                throw new DomainException('Every approved target requires a market identity.');
            }

            $marketIdentities[$targetId] = $this->validatedMarketIdentity($targetId, $identity);
        }

        ksort($marketIdentities);

        return $marketIdentities;
    }

    private function validatedMarketIdentity(int $targetId, array $identity): array
    {
        $approved = self::APPROVED_TARGETS[$targetId] ?? null;
        $requiredKeys = ['exchange', 'symbol', 'market_type', 'mode'];

        if (
            $approved === null
            || !$this->hasExactKeys($identity, $requiredKeys)
            || !is_string($identity['symbol'])
            || $identity['symbol'] === ''
            || $identity['symbol'] !== trim($identity['symbol'])
            || $identity['symbol'] !== strtoupper($identity['symbol'])
            || $identity['exchange'] !== $approved['driver']
            || $identity['market_type'] !== $approved['market_type']
            || $identity['mode'] !== $approved['mode']
        ) {
            throw new DomainException('The market identity is outside the isolated SL/TP TESTNET scope.');
        }

        return [
            'exchange' => $identity['exchange'],
            'symbol' => $identity['symbol'],
            'market_type' => $identity['market_type'],
            'mode' => $identity['mode'],
        ];
    }

    private function assertPositionIdentity(
        int $targetId,
        BotPosition $position,
        int $expectedPositionId
    ): void {
        $this->assertAttributesPresent($position, [
            'id',
            'bot_id',
            'bot_execution_target_id',
        ]);

        if (
            !isset(self::APPROVED_TARGETS[$targetId])
            || $expectedPositionId <= 0
            || (int) $position->getKey() !== $expectedPositionId
            || (int) $position->bot_id !== self::BOT_ID
            || (int) $position->bot_execution_target_id !== $targetId
        ) {
            throw new DomainException('The position identity is outside the isolated SL/TP TESTNET scope.');
        }
    }

    private function assertPostClosePosition(
        int $targetId,
        BotPosition $position,
        int $expectedPositionId,
        bool $requiresNativeProtection
    ): void {
        $this->assertPositionIdentity($targetId, $position, $expectedPositionId);
        $this->assertAttributesPresent($position, [
            'close_source',
            'close_status',
            'close_client_order_id',
            'close_exchange_order_id',
            'close_requested_at',
            'native_protection',
            'price_exit',
            'pnl',
            'closing_data',
        ]);

        $statusIsAllowed = $requiresNativeProtection
            ? in_array($position->close_status, [
                BotPosition::CLOSE_STATUS_PENDING_SYNC,
                BotPosition::CLOSE_STATUS_SYNC_FAILED,
                BotPosition::CLOSE_STATUS_SYNCED,
            ], true)
            : in_array($position->close_status, [
                BotPosition::CLOSE_STATUS_PENDING_SYNC,
                BotPosition::CLOSE_STATUS_SYNC_FAILED,
            ], true) || $this->isIncompleteSyncedClose($position);

        if (
            !is_string($position->close_source)
            || trim($position->close_source) === ''
            || !$statusIsAllowed
            || $position->getAttributes()['close_requested_at'] === null
            || !$this->hasCloseExecutionIdentity($position)
            || ($requiresNativeProtection && $position->native_protection === null)
        ) {
            throw new DomainException('The post-close position is outside the isolated SL/TP TESTNET scope.');
        }
    }

    private function isIncompleteSyncedClose(BotPosition $position): bool
    {
        return $position->close_status === BotPosition::CLOSE_STATUS_SYNCED
            && $position->price_exit === null
            && (float) $position->pnl === 0.0
            && is_numeric($position->closing_data['local_close_estimate']['price_exit'] ?? null)
            && (float) $position->closing_data['local_close_estimate']['price_exit'] > 0;
    }

    private function hasCloseExecutionIdentity(BotPosition $position): bool
    {
        foreach ([$position->close_client_order_id, $position->close_exchange_order_id] as $identity) {
            if (is_string($identity) && trim($identity) !== '') {
                return true;
            }
        }

        return false;
    }

    private function hasUnresolvedDurableCloseForRun(string $runId): bool
    {
        foreach ($this->unresolvedCloseExecutions() as $execution) {
            $binding = $this->durableBindingForExecution($execution);

            if ($binding === null) {
                throw new DomainException('An unresolved unbound close prevents the isolated SL/TP run from stopping safely.');
            }

            if ($binding['run_id'] === $runId) {
                return true;
            }
        }

        return false;
    }

    private function assertNoUnresolvedDurableCloseForPosition(int $targetId, int $positionId): void
    {
        foreach ($this->unresolvedCloseExecutions($targetId, $positionId) as $execution) {
            $this->durableBindingForExecution($execution);

            throw new DomainException('An unresolved durable close already exists for this isolated SL/TP position.');
        }
    }

    private function assertNoUnresolvedScaleInForPosition(int $targetId, int $positionId): void
    {
        if (BotScaleInExecution::query()
            ->where('bot_id', self::BOT_ID)
            ->where('bot_execution_target_id', $targetId)
            ->where('bot_position_id', $positionId)
            ->whereIn('status', [
                BotScaleInExecution::STATUS_PREPARED,
                BotScaleInExecution::STATUS_SUBMITTED,
                BotScaleInExecution::STATUS_UNKNOWN,
            ])
            ->exists()
        ) {
            throw new DomainException('An unresolved Scale-In already exists for this isolated SL/TP position.');
        }
    }

    private function unresolvedCloseExecutions(?int $targetId = null, ?int $positionId = null): array
    {
        $query = BotOrderExecution::query()
            ->with('position')
            ->where('bot_id', self::BOT_ID)
            ->whereIn('bot_execution_target_id', array_keys(self::APPROVED_TARGETS));

        if ($targetId !== null) {
            $query->where('bot_execution_target_id', $targetId);
        }

        if ($positionId !== null) {
            $query->where('bot_position_id', $positionId);
        }

        return $query->orderBy('id')->get()
            ->reject(fn (BotOrderExecution $execution): bool => $this->durableCloseIsFinalized($execution))
            ->all();
    }

    private function durableCloseIsFinalized(BotOrderExecution $execution): bool
    {
        // A cleanup-attempt timestamp is not evidence that a native stop or
        // take-profit order was actually removed. Never release ownership or
        // revoke recovery while the position still tracks native protection.
        return $execution->status === BotOrderExecution::STATUS_COMPLETED
            && $execution->position?->close_status === BotPosition::CLOSE_STATUS_SYNCED
            && $execution->position?->native_protection === null
            && $execution->protection_processed_at !== null;
    }

    private function durableBindingForExecution(BotOrderExecution $execution): ?array
    {
        $request = $execution->request_payload;

        if (!is_array($request)) {
            throw new DomainException('An unresolved close has an invalid durable request payload.');
        }

        if (!array_key_exists(self::DURABLE_CLOSE_BINDING_FIELD, $request)) {
            return null;
        }

        if (!is_string($request[self::DURABLE_CLOSE_BINDING_FIELD])) {
            throw new DomainException('An unresolved close has an invalid isolated SL/TP binding.');
        }

        $binding = $this->openDurableCloseBinding($request[self::DURABLE_CLOSE_BINDING_FIELD]);

        if (
            $binding['bot_id'] !== (int) $execution->bot_id
            || $binding['target_id'] !== (int) $execution->bot_execution_target_id
            || $binding['position_id'] !== (int) $execution->bot_position_id
            || $binding['execution_key'] !== (string) $execution->execution_key
            || $binding['client_order_id'] !== (string) $execution->client_order_id
            || ($request['symbol'] ?? null) !== $binding['symbol']
        ) {
            throw new DomainException('An unresolved close has an inconsistent isolated SL/TP binding.');
        }

        return $binding;
    }

    private function assertApprovedTargetSubset(array $values): void
    {
        $targetIds = array_keys($values);
        sort($targetIds);

        if ($targetIds === []) {
            throw new DomainException('The isolated SL/TP target snapshot cannot be empty.');
        }

        foreach ($targetIds as $targetId) {
            if (!is_int($targetId) || !isset(self::APPROVED_TARGETS[$targetId])) {
                throw new DomainException('The isolated SL/TP target snapshot contains an unapproved target.');
            }
        }
    }

    private function assertRunId(mixed $runId): void
    {
        if (
            !is_string($runId)
            || !Str::isUuid($runId)
            || preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $runId) !== 1
        ) {
            throw new DomainException('The isolated SL/TP run identifier is invalid.');
        }
    }

    private function assertCloseExecutionIdentity(mixed $executionKey, mixed $clientOrderId): void
    {
        if (
            !is_string($executionKey)
            || preg_match('/^close:[0-9a-f]{64}$/D', $executionKey) !== 1
            || !is_string($clientOrderId)
            || $clientOrderId !== 'pslcl' . substr(hash('sha256', $executionKey), 0, 27)
        ) {
            throw new DomainException('The isolated SL/TP close execution identity is invalid.');
        }
    }

    private function assertAttributesPresent(Model $model, array $attributes): void
    {
        $present = $model->getAttributes();

        foreach ($attributes as $attribute) {
            if (!array_key_exists($attribute, $present)) {
                throw new DomainException('Required isolated SL/TP execution context is missing.');
            }
        }
    }

    private function hasExactKeys(array $values, array $expectedKeys): bool
    {
        $keys = array_keys($values);
        sort($keys);
        sort($expectedKeys);

        return $keys === $expectedKeys;
    }
}
