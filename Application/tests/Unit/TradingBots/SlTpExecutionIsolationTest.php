<?php

namespace Tests\Unit\TradingBots;

use App\Jobs\ProcessSymbolBotsJob;
use App\Jobs\RetryBotSlTpProtectionCleanup;
use App\Jobs\SyncClosedBotPosition;
use App\Models\Bot;
use App\Models\BotExecutionTarget;
use App\Models\BotPosition;
use App\Models\Exchange;
use App\Models\ExchangeApiKey;
use App\Services\TradingBots\SlTpExecutionIsolation;
use DateTimeImmutable;
use DomainException;
use Illuminate\Cache\CacheManager;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Contracts\Encryption\Encrypter as EncrypterContract;
use Illuminate\Database\DatabaseManager;
use Illuminate\Encryption\Encrypter;
use JsonException;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

class SlTpExecutionIsolationTest extends TestCase
{
    private Encrypter $encrypter;
    private SlTpExecutionIsolation $isolation;
    private DateTimeImmutable $now;

    protected function setUp(): void
    {
        $this->encrypter = new Encrypter(random_bytes(32), 'AES-256-CBC');
        $this->isolation = new SlTpExecutionIsolation($this->encrypter);
        $this->now = new DateTimeImmutable('2026-10-09T00:00:00+00:00');
    }

    public function test_correct_fixed_scope_is_accepted_for_both_targets(): void
    {
        [$issued, $opened] = $this->issuedAndOpenedEnvelope();
        $bot = $this->bot();

        $this->isolation->assertBot($bot);

        foreach ([9, 10] as $targetId) {
            [$target, $account, $exchange, $position] = $this->executionContext($targetId);

            $this->isolation->assertTarget($target);
            $this->isolation->assertAccount($targetId, $account, $exchange);
            $this->isolation->assertPosition(
                $targetId,
                $position,
                $opened['expected_position_ids'][$targetId]
            );
            $this->isolation->assertMarketIdentity(
                $targetId,
                $opened['market_identities'][$targetId],
                $this->marketIdentities()[$targetId]
            );
        }

        $this->assertSame(SlTpExecutionIsolation::BOT_ID, $opened['bot_id']);
        $this->assertSame($issued['queue'], $opened['queue']);
        $this->assertSame($this->isolation->approvedTargets(), $opened['approved_targets']);
    }

    public function test_wrong_bot_id_is_rejected(): void
    {
        $this->expectException(DomainException::class);

        $this->isolation->assertBot($this->bot(['id' => 8]));
    }

    public function test_unapproved_target_ids_are_rejected(): void
    {
        $target = new BotExecutionTarget();
        $target->forceFill([
            'id' => 11,
            'bot_id' => 7,
            'exchange_api_key_id' => 9,
            'enabled' => true,
        ]);

        $this->expectException(DomainException::class);

        $this->isolation->assertTarget($target);
    }

    public function test_target_and_account_mismatches_are_rejected(): void
    {
        [$target] = $this->executionContext(9);
        $target->exchange_api_key_id = 6;

        try {
            $this->isolation->assertTarget($target);
            $this->fail('A target/account mismatch was accepted.');
        } catch (DomainException) {
            $this->addToAssertionCount(1);
        }

        [, $wrongAccount, $wrongExchange] = $this->executionContext(10);

        $this->expectException(DomainException::class);

        $this->isolation->assertAccount(9, $wrongAccount, $wrongExchange);
    }

    public function test_wrong_exchange_driver_is_rejected(): void
    {
        [, $account, $exchange] = $this->executionContext(9);
        $exchange->driver = Exchange::DRIVER_BITGET_FUTURES;

        $this->expectException(DomainException::class);

        $this->isolation->assertAccount(9, $account, $exchange);
    }

    public function test_live_accounts_are_rejected(): void
    {
        [, $account, $exchange] = $this->executionContext(9);
        $account->is_live = true;

        $this->expectException(DomainException::class);

        $this->isolation->assertAccount(9, $account, $exchange);
    }

    public function test_child_and_copier_contexts_are_rejected(): void
    {
        foreach ([
            ['is_child_bot' => true],
            ['parent_bot_id' => 3],
            ['share_id' => 4],
        ] as $changes) {
            try {
                $this->isolation->assertBot($this->bot($changes));
                $this->fail('A child or copier bot context was accepted.');
            } catch (DomainException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_wrong_or_replacement_position_ids_are_rejected(): void
    {
        [, , , $position] = $this->executionContext(9);
        $position->id = 902;

        $this->expectException(DomainException::class);

        $this->isolation->assertPosition(9, $position, 901);
    }

    public function test_tampered_encrypted_envelopes_are_rejected(): void
    {
        [$issued] = $this->issuedAndOpenedEnvelope();
        $tampered = $issued['envelope'];
        $offset = intdiv(strlen($tampered), 2);
        $tampered[$offset] = $tampered[$offset] === 'A' ? 'B' : 'A';

        $this->expectException(DomainException::class);

        $this->isolation->openEnvelope($tampered, $issued['queue'], $this->now);
    }

    public function test_expired_envelopes_are_rejected(): void
    {
        [$issued] = $this->issuedAndOpenedEnvelope();

        $this->expectException(DomainException::class);

        $this->isolation->openEnvelope(
            $issued['envelope'],
            $issued['queue'],
            $this->now->modify('+' . SlTpExecutionIsolation::ENVELOPE_TTL_SECONDS . ' seconds')
        );
    }

    public function test_wrong_queue_identity_or_purpose_is_rejected(): void
    {
        [$issued] = $this->issuedAndOpenedEnvelope();

        try {
            $this->isolation->openEnvelope($issued['envelope'], 'default', $this->now);
            $this->fail('A wrong queue identity was accepted.');
        } catch (DomainException) {
            $this->addToAssertionCount(1);
        }

        $payload = $this->rawPayload($issued['envelope']);
        $payload['purpose'] = 'unrelated-purpose';

        $this->expectException(DomainException::class);

        $this->isolation->openEnvelope(
            $this->encryptPayload($payload),
            $issued['queue'],
            $this->now
        );
    }

    public function test_correct_deterministic_queue_names_are_generated(): void
    {
        $firstRunId = $this->isolation->newRunId();
        $secondRunId = $this->isolation->newRunId();

        $this->assertNotSame($firstRunId, $secondRunId);
        $this->assertMatchesRegularExpression(
            '/^sltp-isolated-testnet-[0-9a-f-]{36}$/',
            $this->isolation->queueName($firstRunId)
        );
        $this->assertSame(
            SlTpExecutionIsolation::QUEUE_PREFIX . $firstRunId,
            $this->isolation->queueName($firstRunId)
        );
    }

    public function test_same_run_uses_one_queue_across_multiple_envelopes(): void
    {
        $runId = $this->isolation->newRunId();
        [$first] = $this->issuedAndOpenedEnvelope($runId, ProcessSymbolBotsJob::class, [9]);
        [$second] = $this->issuedAndOpenedEnvelope($runId, ProcessSymbolBotsJob::class, [10]);
        [$differentRun] = $this->issuedAndOpenedEnvelope(null, ProcessSymbolBotsJob::class, [9]);

        $this->assertSame($runId, $first['run_id']);
        $this->assertSame($first['queue'], $second['queue']);
        $this->assertNotSame($first['envelope'], $second['envelope']);
        $this->assertNotSame($first['queue'], $differentRun['queue']);
    }

    public function test_envelopes_accept_each_nonempty_approved_target_subset(): void
    {
        foreach ([[9], [10], [9, 10]] as $targetIds) {
            [, $opened] = $this->issuedAndOpenedEnvelope(
                null,
                ProcessSymbolBotsJob::class,
                $targetIds
            );

            $this->assertSame($targetIds, array_keys($opened['expected_position_ids']));
            $this->assertSame($targetIds, array_keys($opened['market_identities']));
        }
    }

    public function test_envelopes_reject_empty_unapproved_invalid_or_mismatched_target_snapshots(): void
    {
        $runId = $this->isolation->newRunId();

        $this->assertRejected(fn () => $this->isolation->issueEnvelope(
            $runId,
            ProcessSymbolBotsJob::class,
            [],
            [],
            $this->now
        ));
        $this->assertRejected(fn () => $this->isolation->issueEnvelope(
            $runId,
            ProcessSymbolBotsJob::class,
            [11 => 1101],
            [11 => $this->marketIdentities()[9]],
            $this->now
        ));
        $this->assertRejected(fn () => $this->isolation->issueEnvelope(
            $runId,
            ProcessSymbolBotsJob::class,
            [9 => 0],
            [9 => $this->marketIdentities()[9]],
            $this->now
        ));
        $this->assertRejected(fn () => $this->isolation->issueEnvelope(
            $runId,
            ProcessSymbolBotsJob::class,
            [9 => 901],
            [10 => $this->marketIdentities()[10]],
            $this->now
        ));
    }

    public function test_execution_rejects_a_target_absent_from_the_position_snapshot(): void
    {
        [$issued] = $this->issuedAndOpenedEnvelope(null, ProcessSymbolBotsJob::class, [9]);
        [$target, $account, $exchange, $position] = $this->executionContext(10);

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('absent from the isolated SL/TP execution snapshot');

        $this->isolation->assertExecution(
            $issued['envelope'],
            $issued['queue'],
            ProcessSymbolBotsJob::class,
            $this->bot(),
            $target,
            $account,
            $exchange,
            $position,
            $this->marketIdentities()[10],
            $this->now->modify('+1 second')
        );
    }

    public function test_market_identity_must_remain_exact_and_testnet(): void
    {
        $identities = $this->marketIdentities();
        $current = $identities[9];
        $current['mode'] = 'live';

        $this->expectException(DomainException::class);

        $this->isolation->assertMarketIdentity(9, $identities[9], $current);
    }

    public function test_only_the_fixed_job_class_allowlist_is_accepted(): void
    {
        foreach ([
            ProcessSymbolBotsJob::class,
            SyncClosedBotPosition::class,
            RetryBotSlTpProtectionCleanup::class,
        ] as $jobClass) {
            $this->isolation->assertAllowedJobClass($jobClass);
            $this->addToAssertionCount(1);
        }

        $this->expectException(DomainException::class);

        $this->isolation->assertAllowedJobClass('App\\Jobs\\UnrelatedJob');
    }

    public function test_inactive_bot_is_rejected(): void
    {
        $this->expectException(DomainException::class);

        $this->isolation->assertBot($this->bot(['status' => false]));
    }

    public function test_evaluation_rejects_a_position_after_close_submission(): void
    {
        $this->expectException(DomainException::class);

        $this->isolation->assertPosition(9, $this->postClosePosition(9), 901);
    }

    public function test_job_specific_follow_up_validation_accepts_only_the_snapshotted_position(): void
    {
        $syncPosition = $this->postClosePosition(9);
        $retrySyncPosition = $this->postClosePosition(9, BotPosition::CLOSE_STATUS_SYNC_FAILED);
        $incompleteSyncedPosition = $this->postClosePosition(9, BotPosition::CLOSE_STATUS_SYNCED);
        $incompleteSyncedPosition->closing_data = [
            'local_close_estimate' => ['price_exit' => 50000],
        ];
        $cleanupPosition = $this->postClosePosition(
            10,
            BotPosition::CLOSE_STATUS_SYNCED,
            ['stop_order_id' => 'tracked-stop-10']
        );
        $cleanupPosition->price_exit = '50000.00000000';

        $this->isolation->assertPositionForJob(
            SyncClosedBotPosition::class,
            9,
            $syncPosition,
            901
        );
        $this->isolation->assertPositionForJob(
            SyncClosedBotPosition::class,
            9,
            $retrySyncPosition,
            901
        );
        $this->isolation->assertPositionForJob(
            SyncClosedBotPosition::class,
            9,
            $incompleteSyncedPosition,
            901
        );
        $this->isolation->assertPositionForJob(
            RetryBotSlTpProtectionCleanup::class,
            10,
            $cleanupPosition,
            1001
        );

        $this->addToAssertionCount(4);
    }

    public function test_synchronization_rejects_a_position_without_a_submitted_close(): void
    {
        [, , , $openPosition] = $this->executionContext(9);

        $this->expectException(DomainException::class);

        $this->isolation->assertPositionForJob(
            SyncClosedBotPosition::class,
            9,
            $openPosition,
            901
        );
    }

    public function test_follow_up_validation_rejects_replacement_or_mismatched_positions(): void
    {
        $replacement = $this->postClosePosition(9);
        $replacement->id = 902;
        $wrongBot = $this->postClosePosition(9);
        $wrongBot->bot_id = 8;
        $wrongTarget = $this->postClosePosition(9);
        $wrongTarget->bot_execution_target_id = 10;

        foreach ([$replacement, $wrongBot, $wrongTarget] as $position) {
            $this->assertRejected(fn () => $this->isolation->assertPositionForJob(
                SyncClosedBotPosition::class,
                9,
                $position,
                901
            ));
        }
    }

    public function test_follow_up_validation_requires_submitted_close_identity_and_cleanup_protection(): void
    {
        $missingCloseIdentity = $this->postClosePosition(9);
        $missingCloseIdentity->close_client_order_id = null;
        $missingCloseIdentity->close_exchange_order_id = null;
        $missingProtection = $this->postClosePosition(9);

        $this->assertRejected(fn () => $this->isolation->assertPositionForJob(
            SyncClosedBotPosition::class,
            9,
            $missingCloseIdentity,
            901
        ));
        $this->assertRejected(fn () => $this->isolation->assertPositionForJob(
            RetryBotSlTpProtectionCleanup::class,
            9,
            $missingProtection,
            901
        ));
    }

    public function test_follow_up_execution_rejects_an_account_from_another_approved_target(): void
    {
        [$issued] = $this->issuedAndOpenedEnvelope(null, SyncClosedBotPosition::class, [9]);
        [$target] = $this->executionContext(9);
        [, $wrongAccount, $wrongExchange] = $this->executionContext(10);

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('exchange account is outside');

        $this->isolation->assertExecution(
            $issued['envelope'],
            $issued['queue'],
            SyncClosedBotPosition::class,
            $this->bot(),
            $target,
            $wrongAccount,
            $wrongExchange,
            $this->postClosePosition(9),
            $this->marketIdentities()[9],
            $this->now->modify('+1 second')
        );
    }

    public function test_envelope_job_class_cannot_be_reused_for_another_follow_up_job(): void
    {
        [$issued] = $this->issuedAndOpenedEnvelope(null, SyncClosedBotPosition::class, [9]);
        [$target, $account, $exchange] = $this->executionContext(9);

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('absent from the isolated SL/TP execution snapshot');

        $this->isolation->assertExecution(
            $issued['envelope'],
            $issued['queue'],
            RetryBotSlTpProtectionCleanup::class,
            $this->bot(),
            $target,
            $account,
            $exchange,
            $this->postClosePosition(9, BotPosition::CLOSE_STATUS_PENDING_SYNC, ['stop' => 'tracked']),
            $this->marketIdentities()[9],
            $this->now->modify('+1 second')
        );
    }

    public function test_expired_envelope_can_only_be_replaced_by_a_fresh_envelope_for_the_same_run(): void
    {
        $runId = $this->isolation->newRunId();
        [$expired] = $this->issuedAndOpenedEnvelope($runId, ProcessSymbolBotsJob::class, [9]);
        $recoveryTime = $this->now->modify('+121 seconds');

        $this->assertRejected(fn () => $this->isolation->openEnvelope(
            $expired['envelope'],
            $expired['queue'],
            $recoveryTime
        ));

        $fresh = $this->isolation->issueEnvelope(
            $runId,
            SyncClosedBotPosition::class,
            [9 => 901],
            [9 => $this->marketIdentities()[9]],
            $recoveryTime
        );
        $opened = $this->isolation->openEnvelope(
            $fresh['envelope'],
            $fresh['queue'],
            $recoveryTime->modify('+1 second')
        );

        $this->assertSame($expired['queue'], $fresh['queue']);
        $this->assertSame(SyncClosedBotPosition::class, $opened['job_class']);
    }

    public function test_execution_authority_fails_closed_until_durable_active_run_authority_exists(): void
    {
        [$issued] = $this->issuedAndOpenedEnvelope();
        [$target, $account, $exchange, $position] = $this->executionContext(9);

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('durable isolated SL/TP run authority');

        $this->isolation->assertExecution(
            $issued['envelope'],
            $issued['queue'],
            ProcessSymbolBotsJob::class,
            $this->bot(),
            $target,
            $account,
            $exchange,
            $position,
            $this->marketIdentities()[9],
            $this->now->modify('+1 second')
        );
    }

    public function test_contract_performs_no_http_exchange_queue_or_database_operations(): void
    {
        [$issued, $opened] = $this->issuedAndOpenedEnvelope();
        [$target, $account, $exchange, $position] = $this->executionContext(9);

        $this->isolation->assertBot($this->bot());
        $this->isolation->assertTarget($target);
        $this->isolation->assertAccount(9, $account, $exchange);
        $this->isolation->assertPosition(9, $position, $opened['expected_position_ids'][9]);
        $this->isolation->assertMarketIdentity(
            9,
            $opened['market_identities'][9],
            $this->marketIdentities()[9]
        );

        $this->assertFalse($target->exists);
        $this->assertFalse($account->exists);
        $this->assertFalse($exchange->exists);
        $this->assertFalse($position->exists);
        $this->assertSame($issued['run_id'], $opened['run_id']);

        $constructor = (new ReflectionClass(SlTpExecutionIsolation::class))->getConstructor();
        $dependencies = array_map(
            fn ($parameter) => $parameter->getType()?->getName(),
            $constructor?->getParameters() ?? []
        );

        $this->assertSame([
            EncrypterContract::class,
            CacheManager::class,
            DatabaseManager::class,
            ConfigRepository::class,
        ], $dependencies);

        $source = file_get_contents((new ReflectionClass($this->isolation))->getFileName());

        foreach ([
            'Facades\\DB',
            'Facades\\Http',
            'Facades\\Queue',
            'ExchangeManager',
            'ExchangeAdapter',
            'ExchangeDriver',
        ] as $externalDependency) {
            $this->assertStringNotContainsString($externalDependency, $source);
        }
    }

    private function issuedAndOpenedEnvelope(
        ?string $runId = null,
        string $jobClass = ProcessSymbolBotsJob::class,
        array $targetIds = [9, 10]
    ): array {
        $runId ??= $this->isolation->newRunId();
        $issued = $this->isolation->issueEnvelope(
            $runId,
            $jobClass,
            array_intersect_key($this->positionIds(), array_flip($targetIds)),
            array_intersect_key($this->marketIdentities(), array_flip($targetIds)),
            $this->now
        );
        $opened = $this->isolation->openEnvelope(
            $issued['envelope'],
            $issued['queue'],
            $this->now->modify('+1 second')
        );

        return [$issued, $opened];
    }

    private function positionIds(): array
    {
        return [9 => 901, 10 => 1001];
    }

    private function marketIdentities(): array
    {
        return [
            9 => [
                'exchange' => Exchange::DRIVER_BINANCE_FUTURES,
                'symbol' => 'BTCUSDT',
                'market_type' => Exchange::MARKET_TYPE_FUTURES,
                'mode' => 'testnet',
            ],
            10 => [
                'exchange' => Exchange::DRIVER_BITGET_FUTURES,
                'symbol' => 'BTCUSDT',
                'market_type' => Exchange::MARKET_TYPE_FUTURES,
                'mode' => 'testnet',
            ],
        ];
    }

    private function bot(array $changes = []): Bot
    {
        $bot = new Bot();
        $bot->forceFill(array_merge([
            'id' => 7,
            'is_live' => false,
            'status' => true,
            'is_child_bot' => false,
            'parent_bot_id' => null,
            'share_id' => null,
        ], $changes));

        return $bot;
    }

    private function executionContext(int $targetId): array
    {
        $accountId = $targetId === 9 ? 9 : 6;
        $exchange = $this->exchangeForTarget($targetId);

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
            'id' => $this->positionIds()[$targetId],
            'bot_id' => 7,
            'bot_execution_target_id' => $targetId,
            'price_exit' => null,
            'close_source' => null,
        ]);

        return [$target, $account, $exchange, $position];
    }

    private function postClosePosition(
        int $targetId,
        string $closeStatus = BotPosition::CLOSE_STATUS_PENDING_SYNC,
        mixed $nativeProtection = null
    ): BotPosition {
        [, , , $position] = $this->executionContext($targetId);
        $position->setRawAttributes(array_merge($position->getAttributes(), [
            'close_source' => BotPosition::CLOSE_SOURCE_BOT_SIGNAL,
            'close_status' => $closeStatus,
            'close_client_order_id' => 'sltp-isolated-close-' . $position->id,
            'close_exchange_order_id' => null,
            'close_requested_at' => '2026-10-09 00:00:01',
            'native_protection' => $nativeProtection,
            'pnl' => '0.00000000',
            'closing_data' => json_encode([]),
        ]));

        return $position;
    }

    private function exchangeForTarget(int $targetId): Exchange
    {
        $exchange = new Exchange();
        $exchange->forceFill([
            'id' => $targetId === 9 ? 1 : 2,
            'driver' => $targetId === 9
                ? Exchange::DRIVER_BINANCE_FUTURES
                : Exchange::DRIVER_BITGET_FUTURES,
            'market_type' => Exchange::MARKET_TYPE_FUTURES,
        ]);

        return $exchange;
    }

    private function rawPayload(string $envelope): array
    {
        try {
            return json_decode(
                $this->encrypter->decrypt($envelope, false),
                true,
                512,
                JSON_THROW_ON_ERROR
            );
        } catch (JsonException $exception) {
            $this->fail($exception->getMessage());
        }
    }

    private function encryptPayload(array $payload): string
    {
        try {
            return $this->encrypter->encrypt(
                json_encode($payload, JSON_THROW_ON_ERROR),
                false
            );
        } catch (JsonException $exception) {
            $this->fail($exception->getMessage());
        }
    }

    private function assertRejected(callable $callback): void
    {
        try {
            $callback();
            $this->fail('An invalid isolated SL/TP execution context was accepted.');
        } catch (DomainException) {
            $this->addToAssertionCount(1);
        }
    }
}
