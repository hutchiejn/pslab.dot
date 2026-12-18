<?php

namespace Tests\Feature\TradingBots;

use App\Jobs\ProcessSymbolBotsJob;
use App\Models\Bot;
use App\Models\BotExecutionTarget;
use App\Models\BotOrderExecution;
use App\Models\BotPosition;
use App\Models\BotScaleInExecution;
use App\Models\Exchange;
use App\Models\ExchangeApiKey;
use App\Models\SymbolPrice;
use App\Services\Exchanges\Contracts\ExchangeAdapter;
use App\Services\Exchanges\Contracts\VerifiesTestnetEndpoint;
use App\Services\Exchanges\ExchangeManager;
use App\Services\TradingBots\BotOrderExecutionService;
use App\Services\TradingBots\BotPositionCloseSyncService;
use App\Services\TradingBots\BotSettingsService;
use App\Services\TradingBots\BotSlTpService;
use App\Services\TradingBots\SlTpIsolatedClosePreparation;
use App\Services\TradingBots\SlTpIsolatedCloseRecoveryAssessment;
use App\Services\TradingBots\SlTpIsolatedCloseExecutionAuthority;
use App\Services\TradingBots\SlTpIsolatedRecoveryAttestation;
use App\Services\TradingBots\BotMarketPriceService;
use App\Services\TradingBots\SlTpExecutionIsolation;
use DateTimeImmutable;
use DomainException;
use Illuminate\Cache\CacheManager;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

class SlTpDurableCloseBindingTest extends TestCase
{
    use UsesMinimalTradingBotSchema;

    private const CONNECTION = 'sltp_durable_binding_test';

    private SlTpExecutionIsolation $isolation;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        Queue::fake();

        config([
            'database.connections.' . self::CONNECTION => [
                'driver' => 'sqlite',
                'database' => ':memory:',
                'prefix' => '',
                'foreign_key_constraints' => true,
            ],
            'cache.default' => 'array',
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

        app(DatabaseManager::class)->purge(self::CONNECTION);
        $this->bootMinimalTradingBotSchema();

        $tradingSchema = app(DatabaseManager::class)->connection()->getSchemaBuilder();
        $tradingSchema->create('symbol_prices', function (Blueprint $table): void {
            $table->id();
            $table->string('exchange');
            $table->string('symbol');
            $table->string('market_type');
            $table->string('mode');
            $table->decimal('current_price', 24, 8);
            $table->timestamp('current_price_updated_at');
            $table->timestamps();

            $table->unique(
                ['exchange', 'symbol', 'market_type', 'mode'],
                'symbol_prices_market_identity_unique'
            );
        });

        $schema = app(DatabaseManager::class)->connection(self::CONNECTION)->getSchemaBuilder();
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

        foreach (['cache', 'cache_locks', 'jobs'] as $requiredTable) {
            if (!$schema->hasTable($requiredTable)) {
                throw new \RuntimeException('Missing in-memory table: ' . $requiredTable);
            }
        }

        app(CacheManager::class)->forgetDriver('database');
        $this->isolation = app(SlTpExecutionIsolation::class);
    }

    protected function tearDown(): void
    {
        app(CacheManager::class)->forgetDriver('database');
        app(DatabaseManager::class)->purge(self::CONNECTION);

        parent::tearDown();
    }

    public function test_isolated_close_is_durably_bound_before_submission_and_remains_prepared(): void
    {
        $scope = $this->scope();
        $service = $this->service($scope['adapter']);

        $result = $service->execute($scope['bot'], $scope['event']);
        $execution = BotOrderExecution::query()->sole();
        $request = $execution->request_payload;
        $binding = $this->isolation->openDurableCloseBinding(
            $request['sl_tp_execution_isolation_binding']
        );

        $this->assertSame('pending', $result['status']);
        $this->assertSame(BotOrderExecution::STATUS_PREPARED, $execution->status);
        $this->assertNull($execution->submitted_at);
        $this->assertSame($scope['execution_key'], $execution->execution_key);
        $this->assertSame($scope['client_order_id'], $execution->client_order_id);
        $this->assertSame('SELL', $request['side']);
        $this->assertSame('0.02', $request['quantity']);
        $this->assertSame('BTCUSDT', $request['symbol']);
        $this->assertSame('take_profit', $request['close_reason']);
        $this->assertFalse($request['propagate_to_children']);
        $this->assertSame($scope['run']['run_id'], $binding['run_id']);
        $this->assertSame($scope['run']['queue'], $binding['queue']);
        $this->assertSame(7, $binding['bot_id']);
        $this->assertSame(9, $binding['target_id']);
        $this->assertSame(9, $binding['exchange_api_key_id']);
        $this->assertSame(901, $binding['position_id']);
        $this->assertSame(Exchange::DRIVER_BINANCE_FUTURES, $binding['exchange_driver']);
        $this->assertSame(Exchange::MARKET_TYPE_FUTURES, $binding['market_type']);
        $this->assertSame('testnet', $binding['mode']);
        $this->assertSame($scope['execution_key'], $binding['execution_key']);
        $this->assertSame($scope['client_order_id'], $binding['client_order_id']);
        Queue::assertNothingPushed();
    }

    public function test_duplicate_preparation_is_idempotent_and_invalid_replay_cannot_overwrite_binding(): void
    {
        $scope = $this->scope();
        $service = $this->service($scope['adapter']);

        $first = $service->execute($scope['bot'], $scope['event']);
        $execution = BotOrderExecution::query()->sole();
        $originalRequest = $execution->request_payload;
        $second = $service->execute($scope['bot'], $scope['event']);

        $this->assertSame('pending', $first['status']);
        $this->assertSame('pending', $second['status']);
        $this->assertSame(1, BotOrderExecution::query()->count());
        $this->assertSame($originalRequest, $execution->fresh()->request_payload);

        $scope['event']->sl_tp_execution_isolation['queue'] .= '-wrong';

        $this->assertRejected(fn () => $service->execute($scope['bot'], $scope['event']));
        $this->assertSame($originalRequest, $execution->fresh()->request_payload);
    }

    public function test_tampered_binding_and_changed_execution_scope_are_rejected(): void
    {
        $scope = $this->scope();
        $this->service($scope['adapter'])->execute($scope['bot'], $scope['event']);
        $execution = BotOrderExecution::query()->sole();
        $request = $execution->request_payload;
        $binding = $request['sl_tp_execution_isolation_binding'];
        $payload = $this->isolation->openEnvelope(
            $scope['envelope']['envelope'],
            $scope['envelope']['queue']
        );

        $this->assertRejected(fn () => $this->isolation->openDurableCloseBinding(
            substr($binding, 0, -1) . ($binding[-1] === 'a' ? 'b' : 'a')
        ));

        $wrongBot = clone $scope['bot'];
        $wrongBot->id = 8;
        $wrongAccount = clone $scope['account'];
        $wrongAccount->is_live = true;
        $wrongTarget = clone $scope['target'];
        $wrongTarget->exchange_api_key_id = 6;
        $wrongPosition = clone $scope['position'];
        $wrongPosition->id = 902;
        $wrongExchange = clone $scope['exchange'];
        $wrongExchange->driver = Exchange::DRIVER_BITGET_FUTURES;

        foreach ([
            [$wrongBot, $scope['target'], $scope['account'], $scope['exchange'], $scope['position']],
            [$scope['bot'], $wrongTarget, $scope['account'], $scope['exchange'], $scope['position']],
            [$scope['bot'], $scope['target'], $wrongAccount, $scope['exchange'], $scope['position']],
            [$scope['bot'], $scope['target'], $scope['account'], $wrongExchange, $scope['position']],
            [$scope['bot'], $scope['target'], $scope['account'], $scope['exchange'], $wrongPosition],
        ] as [$bot, $target, $account, $exchange, $position]) {
            $this->assertRejected(fn () => $this->isolation->verifyDurableCloseBinding(
                $binding,
                $payload['run_id'],
                $payload['queue'],
                $execution,
                $bot,
                $target,
                $account,
                $exchange,
                $position,
                $scope['market_identity']
            ));
        }
    }

    public function test_existing_conflicting_binding_is_rejected_without_overwrite(): void
    {
        $scope = $this->scope();
        $service = $this->service($scope['adapter']);
        $service->execute($scope['bot'], $scope['event']);
        $execution = BotOrderExecution::query()->sole();
        $request = $execution->request_payload;
        $conflictingPayload = $this->isolation->openDurableCloseBinding(
            $request['sl_tp_execution_isolation_binding']
        );
        $conflictingPayload['position_id'] = 902;
        $conflictingBinding = app(Encrypter::class)->encrypt(
            json_encode($conflictingPayload, JSON_THROW_ON_ERROR),
            false
        );
        $request['sl_tp_execution_isolation_binding'] = $conflictingBinding;
        $execution->forceFill(['request_payload' => $request])->save();

        $this->assertRejected(fn () => $service->execute($scope['bot'], $scope['event']));
        $this->assertSame(
            $conflictingBinding,
            $execution->fresh()->request_payload['sl_tp_execution_isolation_binding']
        );
        $this->assertRejected(fn () => $this->isolation->stopRun($scope['run']['run_id']));
    }

    public function test_partial_or_invalid_isolation_marker_fails_before_exchange_access(): void
    {
        $scope = $this->scope(false);
        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldNotReceive('forAccount');
        $service = new BotOrderExecutionService(
            exchangeManager: $manager,
            settings: app(BotSettingsService::class),
            slTpExecutionIsolation: $this->isolation
        );

        foreach ([
            null,
            [],
            ['envelope' => $scope['envelope']['envelope']],
            ['queue' => $scope['envelope']['queue']],
            ['envelope' => $scope['envelope']['envelope'], 'queue' => $scope['envelope']['queue'], 'trusted' => true],
            ['envelope' => $scope['envelope']['envelope'], 'queue' => $scope['envelope']['queue'] . '-wrong'],
        ] as $context) {
            $event = clone $scope['event'];
            $event->sl_tp_execution_isolation = $context;
            $this->assertRejected(fn () => $service->execute($scope['bot'], $event));
        }

        $this->assertSame(0, BotOrderExecution::query()->count());
    }

    public function test_flat_exchange_position_causes_no_local_or_queue_side_effects(): void
    {
        $scope = $this->scope(false);
        $this->databaseTable('bot_positions')->where('id', 901)->update([
            'native_protection' => json_encode(['stop_loss' => ['order_id' => 'protected-1']]),
        ]);
        $adapter = $this->isolatedAdapter($scope['account']);
        $adapter->shouldReceive('position')->once()->andReturn([
            'ok' => true,
            'data' => ['positionAmt' => 0],
        ]);
        $adapter->shouldNotReceive('symbolInfo');
        $adapter->shouldNotReceive('placeMarketOrder');
        $adapter->shouldNotReceive('cancelProtectionOrders');

        $this->assertRejected(fn () => $this->service($adapter)->execute($scope['bot'], $scope['event']));

        $position = $scope['position']->fresh();
        $this->assertNull($position->price_exit);
        $this->assertNull($position->close_source);
        $this->assertSame(
            'protected-1',
            json_decode($position->getRawOriginal('native_protection'), true)['stop_loss']['order_id']
        );
        $this->assertSame(0, $this->databaseTable('bot_histories')->count());
        $this->assertSame(0, BotOrderExecution::query()->count());
        $this->assertSame(0, $this->queueTable()->count());
        Queue::assertNothingPushed();
    }

    public function test_failed_signed_position_query_creates_no_history_or_execution(): void
    {
        $scope = $this->scope(false);
        $adapter = $this->isolatedAdapter($scope['account']);
        $adapter->shouldReceive('position')->once()->andReturn([
            'ok' => false,
            'message' => 'mock signed query failure',
        ]);
        $adapter->shouldNotReceive('symbolInfo');
        $adapter->shouldNotReceive('placeMarketOrder');

        $this->assertRejected(fn () => $this->service($adapter)->execute($scope['bot'], $scope['event']));

        $this->assertSame(0, $this->databaseTable('bot_histories')->count());
        $this->assertSame(0, BotOrderExecution::query()->count());
        Queue::assertNothingPushed();
    }

    public function test_endpoint_rejection_occurs_before_any_exchange_request(): void
    {
        $scope = $this->scope(false);
        $adapter = Mockery::mock(ExchangeAdapter::class . ', ' . VerifiesTestnetEndpoint::class);
        $adapter->shouldReceive('assertTestnetEndpoint')->once()->andThrow(
            new DomainException('Unsafe mocked endpoint.')
        );
        $adapter->shouldNotReceive('position');
        $adapter->shouldNotReceive('symbolInfo');
        $adapter->shouldNotReceive('placeMarketOrder');

        $this->assertRejected(fn () => $this->service($adapter)->execute($scope['bot'], $scope['event']));
        $this->assertSame(0, BotOrderExecution::query()->count());
    }

    #[DataProvider('currentDatabaseScopeChanges')]
    public function test_current_database_scope_changes_fail_before_exchange_access(string $change): void
    {
        $scope = $this->scope(false);

        if ($change === 'live_account') {
            ExchangeApiKey::query()->whereKey(9)->update(['is_live' => true]);
        } elseif ($change === 'changed_account') {
            $replacementAccount = $scope['account']->replicate();
            $replacementAccount->id = 6;
            $replacementAccount->name = 'Replacement account';
            $replacementAccount->save();
            BotExecutionTarget::query()->whereKey(9)->update(['exchange_api_key_id' => 6]);
        } elseif ($change === 'changed_driver') {
            Exchange::query()->whereKey($scope['exchange']->id)->update([
                'driver' => Exchange::DRIVER_BITGET_FUTURES,
            ]);
        } else {
            BotPosition::query()->whereKey(901)->update([
                'close_source' => BotPosition::CLOSE_SOURCE_BOT_SIGNAL,
            ]);
        }

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldNotReceive('forAccount');
        $service = new BotOrderExecutionService(
            exchangeManager: $manager,
            settings: app(BotSettingsService::class),
            slTpExecutionIsolation: $this->isolation
        );

        $this->assertRejected(fn () => $service->execute($scope['bot'], $scope['event']));
        $this->assertSame(0, BotOrderExecution::query()->count());
    }

    public static function currentDatabaseScopeChanges(): array
    {
        return [
            'LIVE flag' => ['live_account'],
            'account assignment' => ['changed_account'],
            'exchange driver' => ['changed_driver'],
            'replacement position' => ['replacement_position'],
        ];
    }

    public function test_competing_take_profit_and_stop_loss_cannot_prepare_two_closes(): void
    {
        $scope = $this->scope(false);
        $adapter = $this->isolatedAdapter($scope['account'], 2);
        $adapter->shouldReceive('position')->twice()->andReturn([
            'ok' => true,
            'data' => ['positionAmt' => 0.02],
        ]);
        $adapter->shouldReceive('symbolInfo')->twice()->andReturn([
            'filters' => [
                ['filterType' => 'MARKET_LOT_SIZE', 'minQty' => '0.001', 'maxQty' => '1000', 'stepSize' => '0.001'],
            ],
        ]);
        $adapter->shouldNotReceive('placeMarketOrder');
        $service = $this->service($adapter, 2);

        $service->execute($scope['bot'], $scope['event']);
        $original = BotOrderExecution::query()->sole();
        $stopLoss = clone $scope['event'];
        $stopLoss->close_reason = 'stop_loss';
        $stopLoss->order_execution_reference = 'system-sltp:position:901:stop_loss';

        $this->assertRejected(fn () => $service->execute($scope['bot'], $stopLoss));
        $this->assertSame(1, BotOrderExecution::query()->count());
        $this->assertSame($scope['execution_key'], $original->fresh()->execution_key);
        $this->assertSame($scope['client_order_id'], $original->fresh()->client_order_id);
    }

    public function test_prepared_close_forces_draining_and_missing_claim_cannot_be_reclaimed(): void
    {
        $scope = $this->scope();
        $this->service($scope['adapter'])->execute($scope['bot'], $scope['event']);

        $stopped = $this->isolation->stopRun($scope['run']['run_id']);
        $this->assertSame(SlTpExecutionIsolation::STATE_DRAINING, $stopped['state']);

        app(CacheManager::class)->store('database')->forget(
            'sltp-isolation-position-claim:7:9:901'
        );
        $nextRun = $this->isolation->startRun();

        $this->assertRejected(fn () => $this->isolation->claimPosition(
            $nextRun['run_id'],
            $scope['bot'],
            $scope['target'],
            $scope['account'],
            $scope['exchange'],
            $scope['position'],
            $scope['market_identity']
        ));
    }

    public function test_stopped_run_cannot_prepare_or_resume_a_close(): void
    {
        $scope = $this->scope(false);
        $stopped = $this->isolation->stopRun($scope['run']['run_id']);
        $this->assertSame(SlTpExecutionIsolation::STATE_REVOKED, $stopped['state']);

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldNotReceive('forAccount');
        $service = new BotOrderExecutionService(
            exchangeManager: $manager,
            settings: app(BotSettingsService::class),
            slTpExecutionIsolation: $this->isolation
        );

        $this->assertRejected(fn () => $service->execute($scope['bot'], $scope['event']));
        $this->assertSame(0, BotOrderExecution::query()->count());
    }

    public function test_unbound_unresolved_close_prevents_unsafe_stop_or_reclaim(): void
    {
        $scope = $this->scope(false);
        BotOrderExecution::query()->create([
            'bot_id' => 7,
            'bot_execution_target_id' => 9,
            'bot_position_id' => 901,
            'execution_key' => 'close:' . str_repeat('a', 64),
            'client_order_id' => 'pslcl' . str_repeat('b', 27),
            'source' => BotPosition::CLOSE_SOURCE_BOT_SIGNAL,
            'position_type' => 'long',
            'side' => 'SELL',
            'status' => BotOrderExecution::STATUS_PREPARED,
            'requested_quantity' => '0.02',
            'request_payload' => ['symbol' => 'BTCUSDT'],
        ]);

        $this->assertRejected(fn () => $this->isolation->stopRun($scope['run']['run_id']));
        app(CacheManager::class)->store('database')->forget('sltp-isolation-position-claim:7:9:901');
        $nextRun = $this->isolation->startRun();
        $this->assertRejected(fn () => $this->isolation->claimPosition(
            $nextRun['run_id'],
            $scope['bot'],
            $scope['target'],
            $scope['account'],
            $scope['exchange'],
            $scope['position'],
            $scope['market_identity']
        ));
    }

    public function test_unresolved_scale_in_prevents_a_later_isolation_claim(): void
    {
        $scope = $this->scope(false);
        app(CacheManager::class)->store('database')->forget('sltp-isolation-position-claim:7:9:901');
        BotScaleInExecution::query()->create([
            'bot_id' => 7,
            'bot_execution_target_id' => 9,
            'bot_position_id' => 901,
            'execution_key' => 'scale:' . str_repeat('a', 64),
            'client_order_id' => 'pslsi' . str_repeat('b', 27),
            'source' => BotPosition::CLOSE_SOURCE_MANUAL_UI,
            'position_type' => 'long',
            'status' => BotScaleInExecution::STATUS_PREPARED,
            'requested_margin' => 10,
            'requested_quantity' => '0.002',
            'contracts_before' => '0.02',
            'entry_price_before' => '50000',
        ]);
        $nextRun = $this->isolation->startRun();

        $this->assertRejected(fn () => $this->isolation->claimPosition(
            $nextRun['run_id'],
            $scope['bot'],
            $scope['target'],
            $scope['account'],
            $scope['exchange'],
            $scope['position'],
            $scope['market_identity']
        ));
    }

    #[DataProvider('incompleteCompletionStates')]
    public function test_completion_rejects_every_incomplete_durable_close_state(string $state): void
    {
        $scope = $this->scope();
        $this->service($scope['adapter'])->execute($scope['bot'], $scope['event']);
        $execution = BotOrderExecution::query()->sole();

        if ($state !== 'prepared') {
            $execution->forceFill([
                'status' => BotOrderExecution::STATUS_COMPLETED,
                'completed_at' => now(),
                'protection_processed_at' => $state === 'failed_sync' ? now() : null,
            ])->save();
            $scope['position']->forceFill([
                'close_source' => BotPosition::CLOSE_SOURCE_BOT_SIGNAL,
                'close_status' => $state === 'failed_sync'
                    ? BotPosition::CLOSE_STATUS_SYNC_FAILED
                    : BotPosition::CLOSE_STATUS_SYNCED,
            ])->save();
        }

        $stopped = $this->isolation->stopRun($scope['run']['run_id']);
        $this->assertSame(SlTpExecutionIsolation::STATE_DRAINING, $stopped['state']);
        $this->assertRejected(fn () => $this->isolation->transitionRun(
            $scope['run']['run_id'],
            SlTpExecutionIsolation::STATE_COMPLETED
        ));
    }

    public static function incompleteCompletionStates(): array
    {
        return [
            'unresolved prepared close' => ['prepared'],
            'failed synchronization' => ['failed_sync'],
            'pending protection cleanup' => ['pending_cleanup'],
        ];
    }

    public function test_authenticated_isolated_price_trigger_creates_only_a_durable_prepared_close(): void
    {
        $scope = $this->scope();
        $this->configureIsolatedTakeProfit($scope);
        [$price, $metadata] = $this->isolatedCollectedPrice($scope, 60000);
        $preparation = $this->isolatedPreparation($scope);

        $result = $preparation->prepare(
            $this->isolatedMarket($scope), $price, $metadata, $scope['run']['queue']
        );

        $execution = BotOrderExecution::query()->sole();
        $this->assertSame('prepared', $result['status']);
        $this->assertSame('take_profit', $result['close_reason']);
        $this->assertSame($scope['execution_key'], $result['execution_key']);
        $this->assertSame($scope['client_order_id'], $result['client_order_id']);
        $this->assertSame(BotOrderExecution::STATUS_PREPARED, $execution->status);
        $this->assertNull($execution->submitted_at);
        $this->assertNotEmpty($execution->request_payload['sl_tp_execution_isolation_binding'] ?? null);
        $this->assertNull($scope['position']->fresh()->price_exit);
        Queue::assertNothingPushed();
        Http::assertNothingSent();
    }

    public function test_non_triggering_isolated_price_performs_no_exchange_reads_or_database_close(): void
    {
        $scope = $this->scope(false);
        $this->configureIsolatedTakeProfit($scope);
        [$price, $metadata] = $this->isolatedCollectedPrice($scope, 50000);
        $preparation = $this->isolatedPreparation($scope, false);

        $result = $preparation->prepare(
            $this->isolatedMarket($scope), $price, $metadata, $scope['run']['queue']
        );

        $this->assertSame(['status' => 'no_trigger'], $result);
        $this->assertSame(0, BotOrderExecution::query()->count());
        $this->assertNull($scope['position']->fresh()->price_exit);
        Queue::assertNothingPushed();
        Http::assertNothingSent();
    }

    public function test_isolated_price_trigger_with_native_protection_fails_without_exchange_mutation(): void
    {
        $scope = $this->scope(false);
        $this->configureIsolatedTakeProfit($scope);
        $scope['position']->setAttribute('native_protection', json_encode([
            'provider' => 'binance', 'order_ids' => ['tracked-123'],
        ]));
        $scope['position']->save();
        [$price, $metadata] = $this->isolatedCollectedPrice($scope, 60000);
        $preparation = $this->isolatedPreparation($scope, false);

        $this->assertRejected(fn () => $preparation->prepare(
            $this->isolatedMarket($scope), $price, $metadata, $scope['run']['queue']
        ));

        $this->assertSame(0, BotOrderExecution::query()->count());
        $this->assertNotNull($scope['position']->fresh()->native_protection);
        Queue::assertNothingPushed();
        Http::assertNothingSent();
    }

    public function test_isolated_close_preparation_rejects_queue_mismatch_before_adapter_access(): void
    {
        $scope = $this->scope(false);
        $this->configureIsolatedTakeProfit($scope);
        [$price, $metadata] = $this->isolatedCollectedPrice($scope, 60000);
        $preparation = $this->isolatedPreparation($scope, false);

        $this->assertRejected(fn () => $preparation->prepare(
            $this->isolatedMarket($scope), $price, $metadata, 'default'
        ));

        $this->assertSame(0, BotOrderExecution::query()->count());
        Queue::assertNothingPushed();
        Http::assertNothingSent();
    }

    public function test_isolated_close_preparation_rejects_replaced_collected_price(): void
    {
        $scope = $this->scope(false);
        $this->configureIsolatedTakeProfit($scope);
        [$price, $metadata] = $this->isolatedCollectedPrice($scope, 60000);
        $price->update(['current_price' => 60100]);
        $preparation = $this->isolatedPreparation($scope, false);

        $this->assertRejected(fn () => $preparation->prepare(
            $this->isolatedMarket($scope), $price, $metadata, $scope['run']['queue']
        ));

        $this->assertSame(0, BotOrderExecution::query()->count());
        Queue::assertNothingPushed();
        Http::assertNothingSent();
    }

    public function test_recovery_assessment_of_prepared_close_is_read_only_and_never_authorizes_submission(): void
    {
        $scope = $this->scope();
        $this->service($scope['adapter'])->execute($scope['bot'], $scope['event']);
        $execution = BotOrderExecution::query()->sole();
        $assessment = $this->recoveryAssessment();

        $result = $assessment->inspect($scope['run']['run_id'], (int) $execution->getKey());

        $this->assertSame(BotOrderExecution::STATUS_PREPARED, $result['execution_status']);
        $this->assertSame('review_prepared_intent_no_submission', $result['next_action_for_review']);
        $this->assertFalse($result['automatic_recovery_authorized']);
        $this->assertFalse($result['exchange_request_performed']);
        $this->assertSame($scope['client_order_id'], $result['client_order_id']);
        $this->assertSame(BotOrderExecution::STATUS_PREPARED, $execution->fresh()->status);
        $this->assertNull($execution->fresh()->submitted_at);
        Queue::assertNothingPushed();
        Http::assertNothingSent();
    }

    public function test_recovery_assessment_of_draining_close_preserves_original_client_identity(): void
    {
        $scope = $this->scope();
        $this->service($scope['adapter'])->execute($scope['bot'], $scope['event']);
        $execution = BotOrderExecution::query()->sole();
        $this->isolation->stopRun($scope['run']['run_id']);
        $execution->forceFill([
            'status' => BotOrderExecution::STATUS_SUBMITTED,
            'submitted_at' => now(),
        ])->save();

        $result = $this->recoveryAssessment()->inspect($scope['run']['run_id'], (int) $execution->getKey());

        $this->assertSame(SlTpExecutionIsolation::STATE_DRAINING, $result['run_state']);
        $this->assertSame('query_original_client_order_id_only', $result['next_action_for_review']);
        $this->assertSame($scope['client_order_id'], $result['client_order_id']);
        $this->assertFalse($result['automatic_recovery_authorized']);
        $this->assertSame(BotOrderExecution::STATUS_SUBMITTED, $execution->fresh()->status);
        Queue::assertNothingPushed();
        Http::assertNothingSent();
    }

    public function test_recovery_assessment_rejects_wrong_run_and_changed_account_scope(): void
    {
        $scope = $this->scope();
        $this->service($scope['adapter'])->execute($scope['bot'], $scope['event']);
        $execution = BotOrderExecution::query()->sole();
        $secondRun = $this->isolation->startRun();
        $assessment = $this->recoveryAssessment(0);

        $this->assertRejected(fn () => $assessment->inspect($secondRun['run_id'], (int) $execution->getKey()));

        $scope['account']->forceFill(['is_live' => true])->save();
        $this->assertRejected(fn () => $assessment->inspect($scope['run']['run_id'], (int) $execution->getKey()));
        Queue::assertNothingPushed();
        Http::assertNothingSent();
    }

    #[DataProvider('recoveryAssessmentStates')]
    public function test_recovery_assessment_identifies_next_review_without_mutation(
        string $state,
        string $expectedReview
    ): void {
        $scope = $this->scope();
        $this->service($scope['adapter'])->execute($scope['bot'], $scope['event']);
        $execution = BotOrderExecution::query()->sole();
        $execution->forceFill(['status' => $state])->save();

        $report = $this->recoveryAssessment()->inspect($scope['run']['run_id'], (int) $execution->getKey());
        $this->assertSame($expectedReview, $report['next_action_for_review']);
        $this->assertFalse($report['automatic_recovery_authorized']);
        $this->assertSame($state, $execution->fresh()->status);
        Queue::assertNothingPushed();
        Http::assertNothingSent();
    }

    public static function recoveryAssessmentStates(): array
    {
        return [
            'unresolved submission' => [BotOrderExecution::STATUS_UNKNOWN, 'query_original_client_order_id_only'],
            'exchange fill recorded' => [BotOrderExecution::STATUS_EXCHANGE_FULFILLED, 'review_local_finalization_without_new_order'],
            'failed execution' => [BotOrderExecution::STATUS_FAILED, 'manual_failure_review_no_order'],
        ];
    }

    public function test_recovery_assessment_rejects_corrupted_durable_binding(): void
    {
        $scope = $this->scope();
        $this->service($scope['adapter'])->execute($scope['bot'], $scope['event']);
        $execution = BotOrderExecution::query()->sole();
        $request = $execution->request_payload;
        $request['sl_tp_execution_isolation_binding'] = 'corrupted-binding';
        $execution->forceFill(['request_payload' => $request])->save();

        $this->assertRejected(fn () => $this->recoveryAssessment(0)->inspect(
            $scope['run']['run_id'], (int) $execution->getKey()
        ));
        Queue::assertNothingPushed();
        Http::assertNothingSent();
    }

    public function test_cleanup_attempt_timestamp_does_not_hide_tracked_native_protection(): void
    {
        $scope = $this->scope();
        $this->service($scope['adapter'])->execute($scope['bot'], $scope['event']);
        $execution = BotOrderExecution::query()->sole();
        $scope['position']->forceFill([
            'close_status' => BotPosition::CLOSE_STATUS_SYNCED,
            'close_source' => BotPosition::CLOSE_SOURCE_BOT_SIGNAL,
            'close_client_order_id' => $scope['client_order_id'],
            'native_protection' => json_encode(['provider' => 'binance', 'order_ids' => ['still-active']]),
        ])->save();
        $execution->forceFill([
            'status' => BotOrderExecution::STATUS_COMPLETED,
            'completed_at' => now(),
            'protection_processed_at' => now(),
        ])->save();

        // If the timestamp alone proved cleanup, this run would be incorrectly
        // revoked instead of preserving its durable unresolved-close evidence.
        $stopped = $this->isolation->stopRun($scope['run']['run_id']);
        $this->assertSame(SlTpExecutionIsolation::STATE_DRAINING, $stopped['state']);

        $result = $this->recoveryAssessment()->inspect($scope['run']['run_id'], (int) $execution->getKey());
        $this->assertSame('review_native_protection_cleanup', $result['next_action_for_review']);
        $this->assertFalse($result['automatic_recovery_authorized']);
        Queue::assertNothingPushed();
        Http::assertNothingSent();
    }

    public function test_expired_missing_and_corrupted_run_cache_use_durable_recovery_only_context(): void
    {
        $scope = $this->scope();
        $this->service($scope['adapter'])->execute($scope['bot'], $scope['event']);
        $execution = BotOrderExecution::query()->sole();
        $execution->forceFill([
            'status' => BotOrderExecution::STATUS_SUBMITTED,
            'submitted_at' => now(),
        ])->save();
        $assessment = $this->recoveryAssessment(3);
        $runKey = 'sltp-isolation-run:' . $scope['run']['run_id'];
        $expiredAt = (new DateTimeImmutable())->setTimestamp($scope['run']['expires_at'] + 1);

        $expired = $assessment->inspect(
            $scope['run']['run_id'],
            (int) $execution->getKey(),
            $expiredAt
        );
        app(CacheManager::class)->store('database')->put($runKey, 'corrupted-run-record', 60);
        $corrupted = $assessment->inspect($scope['run']['run_id'], (int) $execution->getKey());
        app(CacheManager::class)->store('database')->forget($runKey);
        $missing = $assessment->inspect($scope['run']['run_id'], (int) $execution->getKey());

        foreach ([$expired, $corrupted, $missing] as $recovery) {
            $this->assertSame(SlTpExecutionIsolation::STATE_RECOVERY_REQUIRED, $recovery['run_state']);
            $this->assertSame('durable_close_binding', $recovery['recovery_source']);
            $this->assertSame('query_original_client_order_id_only', $recovery['next_action_for_review']);
            $this->assertSame($scope['run']['queue'], $recovery['queue']);
            $this->assertSame($scope['client_order_id'], $recovery['client_order_id']);
        }

        $this->assertSame(BotOrderExecution::STATUS_SUBMITTED, $execution->fresh()->status);
        $this->assertSame(1, BotOrderExecution::query()->count());
        Queue::assertNothingPushed();
        Http::assertNothingSent();
    }

    public function test_missing_run_cache_recovers_unknown_close_only_by_original_client_order_id(): void
    {
        $scope = $this->scope();
        $this->service($scope['adapter'])->execute($scope['bot'], $scope['event']);
        $execution = BotOrderExecution::query()->sole();
        $this->assertSame([], $this->isolation->runStatus($scope['run']['run_id'])['submitted_closes']);
        $execution->forceFill([
            'status' => BotOrderExecution::STATUS_UNKNOWN,
            'submitted_at' => now(),
            'status_message' => 'Mocked crash after atomic submission ownership.',
        ])->save();
        app(CacheManager::class)->store('database')->forget(
            'sltp-isolation-run:' . $scope['run']['run_id']
        );

        $authority = Mockery::mock(SlTpIsolatedCloseExecutionAuthority::class);
        $authority->shouldReceive('assertAuthorized')->times(3);
        $adapter = Mockery::mock(ExchangeAdapter::class . ', ' . VerifiesTestnetEndpoint::class);
        $adapter->shouldReceive('assertTestnetEndpoint')->once();
        $adapter->shouldNotReceive('placeMarketOrder');
        $adapter->shouldReceive('queryOrder')->once()->withArgs(fn (
            ExchangeApiKey $account,
            string $symbol,
            string $clientOrderId
        ): bool => (int) $account->getKey() === (int) $scope['account']->getKey()
            && $symbol === 'BTCUSDT'
            && $clientOrderId === $scope['client_order_id'])->andReturn([
                'ok' => false,
                'status' => 'unknown',
                'message' => 'Mocked delayed order details.',
                'data' => null,
            ]);
        $attestation = $this->recoveryAttestation(3);
        $service = $this->continuationService($adapter, $authority, $attestation);
        $recovery = $attestation->issue($scope['run']['run_id'], (int) $execution->getKey());

        $result = $service->continueIsolatedClose(
            $scope['run']['run_id'],
            $scope['run']['queue'],
            (int) $execution->getKey(),
            SlTpIsolatedCloseExecutionAuthority::OPERATION_RECOVER,
            $recovery['attestation']
        );

        $this->assertSame('pending', $result['status']);
        $this->assertSame(BotOrderExecution::STATUS_UNKNOWN, $execution->fresh()->status);
        $this->assertSame($scope['client_order_id'], $execution->fresh()->client_order_id);
        $this->assertSame(1, $execution->fresh()->reconcile_attempts);
        $this->assertSame(1, BotOrderExecution::query()->count());
        $this->assertRejected(fn () => $service->continueIsolatedClose(
            $scope['run']['run_id'],
            $scope['run']['queue'],
            (int) $execution->getKey(),
            SlTpIsolatedCloseExecutionAuthority::OPERATION_RECOVER,
            $recovery['attestation']
        ));

        $submittedOrders = [];
        $ordinary = $this->mutationProbeService($submittedOrders)->executeManualClose(
            $scope['bot'],
            false,
            'manual-ui:orphaned-close'
        );
        $this->assertSame('failed', $ordinary['status']);
        $this->assertSame([], $submittedOrders);
        Queue::assertNothingPushed();
        Http::assertNothingSent();
    }

    public function test_stopped_prepared_close_with_missing_run_cache_remains_operator_review_only(): void
    {
        $scope = $this->scope();
        $this->service($scope['adapter'])->execute($scope['bot'], $scope['event']);
        $execution = BotOrderExecution::query()->sole();
        $this->assertSame(
            SlTpExecutionIsolation::STATE_DRAINING,
            $this->isolation->stopRun($scope['run']['run_id'])['state']
        );
        app(CacheManager::class)->store('database')->forget(
            'sltp-isolation-run:' . $scope['run']['run_id']
        );

        $review = $this->recoveryAssessment()->inspect(
            $scope['run']['run_id'],
            (int) $execution->getKey()
        );
        $this->assertSame(SlTpExecutionIsolation::STATE_RECOVERY_REQUIRED, $review['run_state']);
        $this->assertSame('review_prepared_intent_no_submission', $review['next_action_for_review']);
        $this->assertRejected(fn () => $this->recoveryAttestation()->issue(
            $scope['run']['run_id'],
            (int) $execution->getKey()
        ));

        $adapter = Mockery::mock(ExchangeAdapter::class . ', ' . VerifiesTestnetEndpoint::class);
        $adapter->shouldNotReceive('assertTestnetEndpoint');
        $adapter->shouldNotReceive('position');
        $adapter->shouldNotReceive('placeMarketOrder');
        $this->assertRejected(fn () => $this->continuationService($adapter)->continueIsolatedClose(
            $scope['run']['run_id'],
            $scope['run']['queue'],
            (int) $execution->getKey(),
            SlTpIsolatedCloseExecutionAuthority::OPERATION_SUBMIT
        ));

        $this->assertSame(BotOrderExecution::STATUS_PREPARED, $execution->fresh()->status);
        $this->assertNull($execution->fresh()->submitted_at);
        $this->assertNotNull(app(CacheManager::class)->store('database')->get(
            'sltp-isolation-position-claim:7:9:901'
        ));
        Queue::assertNothingPushed();
        Http::assertNothingSent();
    }

    public function test_resolved_orphan_cannot_complete_or_release_its_claim_without_run_lifecycle_evidence(): void
    {
        $scope = $this->scope();
        $this->service($scope['adapter'])->execute($scope['bot'], $scope['event']);
        $execution = BotOrderExecution::query()->sole();
        $scope['position']->forceFill([
            'close_status' => BotPosition::CLOSE_STATUS_SYNCED,
            'close_source' => BotPosition::CLOSE_SOURCE_BOT_SIGNAL,
            'close_client_order_id' => $scope['client_order_id'],
            'native_protection' => null,
        ])->save();
        $execution->forceFill([
            'status' => BotOrderExecution::STATUS_COMPLETED,
            'submitted_at' => now(),
            'completed_at' => now(),
            'protection_processed_at' => now(),
        ])->save();
        app(CacheManager::class)->store('database')->forget(
            'sltp-isolation-run:' . $scope['run']['run_id']
        );

        $adapter = Mockery::mock(ExchangeAdapter::class . ', ' . VerifiesTestnetEndpoint::class);
        $adapter->shouldNotReceive('assertTestnetEndpoint');
        $adapter->shouldNotReceive('placeMarketOrder');
        $this->assertRejected(fn () => $this->continuationService($adapter)->continueIsolatedClose(
            $scope['run']['run_id'],
            $scope['run']['queue'],
            (int) $execution->getKey(),
            SlTpIsolatedCloseExecutionAuthority::OPERATION_COMPLETE
        ));

        $this->assertNotNull(app(CacheManager::class)->store('database')->get(
            'sltp-isolation-position-claim:7:9:901'
        ));
        $this->assertSame(BotOrderExecution::STATUS_COMPLETED, $execution->fresh()->status);
        Queue::assertNothingPushed();
        Http::assertNothingSent();
    }

    public function test_missing_run_cache_allows_one_verified_sync_and_blocks_duplicate_compounding(): void
    {
        $scope = $this->scope();
        $this->service($scope['adapter'])->execute($scope['bot'], $scope['event']);
        $execution = BotOrderExecution::query()->sole();
        $scope['position']->forceFill([
            'close_status' => BotPosition::CLOSE_STATUS_PENDING_SYNC,
            'close_source' => BotPosition::CLOSE_SOURCE_BOT_SIGNAL,
            'close_client_order_id' => $scope['client_order_id'],
        ])->save();
        $execution->forceFill([
            'status' => BotOrderExecution::STATUS_COMPLETED,
            'submitted_at' => now(),
            'completed_at' => now(),
        ])->save();
        app(CacheManager::class)->store('database')->forget(
            'sltp-isolation-run:' . $scope['run']['run_id']
        );

        $authority = Mockery::mock(SlTpIsolatedCloseExecutionAuthority::class);
        $authority->shouldReceive('assertAuthorized')->twice();
        $adapter = Mockery::mock(ExchangeAdapter::class . ', ' . VerifiesTestnetEndpoint::class);
        $adapter->shouldReceive('assertTestnetEndpoint')->once();
        $adapter->shouldNotReceive('placeMarketOrder');
        $adapter->shouldNotReceive('queryOrder');
        $sync = Mockery::mock(BotPositionCloseSyncService::class);
        $sync->shouldReceive('sync')->once()->andReturnUsing(function (BotPosition $position) use ($scope): string {
            $position->forceFill(['close_status' => BotPosition::CLOSE_STATUS_SYNCED])->save();
            $scope['target']->forceFill(['order_size' => 1005])->save();

            return 'synced';
        });
        $attestation = $this->recoveryAttestation(2);
        $service = $this->continuationService($adapter, $authority, $attestation, null, $sync);
        $authorization = $attestation->issue($scope['run']['run_id'], (int) $execution->getKey());

        $result = $service->continueIsolatedClose(
            $scope['run']['run_id'],
            $scope['run']['queue'],
            (int) $execution->getKey(),
            SlTpIsolatedCloseExecutionAuthority::OPERATION_SYNCHRONIZE,
            $authorization['attestation']
        );

        $this->assertSame('success', $result['status']);
        $this->assertSame(BotPosition::CLOSE_STATUS_SYNCED, $scope['position']->fresh()->close_status);
        $this->assertSame('1005.00000000', number_format((float) $scope['target']->fresh()->order_size, 8, '.', ''));
        $this->assertRejected(fn () => $service->continueIsolatedClose(
            $scope['run']['run_id'],
            $scope['run']['queue'],
            (int) $execution->getKey(),
            SlTpIsolatedCloseExecutionAuthority::OPERATION_SYNCHRONIZE,
            $authorization['attestation']
        ));
        $this->assertSame('1005.00000000', number_format((float) $scope['target']->fresh()->order_size, 8, '.', ''));
        $this->assertNotNull(app(CacheManager::class)->store('database')->get(
            'sltp-isolation-position-claim:7:9:901'
        ));
        Queue::assertNothingPushed();
        Http::assertNothingSent();
    }

    public function test_recovery_attestation_is_short_lived_and_only_records_exact_submitted_close_evidence(): void
    {
        $scope = $this->scope();
        $this->service($scope['adapter'])->execute($scope['bot'], $scope['event']);
        $execution = BotOrderExecution::query()->sole();
        $execution->forceFill([
            'status' => BotOrderExecution::STATUS_SUBMITTED,
            'submitted_at' => now(),
        ])->save();

        $attestation = $this->recoveryAttestation(2);
        $issued = $attestation->issue($scope['run']['run_id'], (int) $execution->getKey());
        $checked = $attestation->verify(
            $issued['attestation'], $scope['run']['run_id'], (int) $execution->getKey()
        );

        $this->assertFalse($issued['automatic_recovery_authorized']);
        $this->assertSame('query_original_client_order_id_only', $checked['next_action_for_review']);
        $this->assertSame($scope['execution_key'], $checked['execution_key']);
        $this->assertSame($scope['client_order_id'], $checked['client_order_id']);
        $this->assertSame(901, $checked['position_id']);
        $this->assertSame(9, $checked['exchange_api_key_id']);
        $this->assertSame(BotOrderExecution::STATUS_SUBMITTED, $execution->fresh()->status);
        Queue::assertNothingPushed();
        Http::assertNothingSent();
    }

    public function test_recovery_attestation_refuses_prepared_execution_without_submission(): void
    {
        $scope = $this->scope();
        $this->service($scope['adapter'])->execute($scope['bot'], $scope['event']);
        $execution = BotOrderExecution::query()->sole();

        $this->assertRejected(fn () => $this->recoveryAttestation()->issue(
            $scope['run']['run_id'], (int) $execution->getKey()
        ));
        $this->assertSame(BotOrderExecution::STATUS_PREPARED, $execution->fresh()->status);
        Queue::assertNothingPushed();
        Http::assertNothingSent();
    }

    public function test_recovery_attestation_rejects_tampering_wrong_scope_and_expiry(): void
    {
        $scope = $this->scope();
        $this->service($scope['adapter'])->execute($scope['bot'], $scope['event']);
        $execution = BotOrderExecution::query()->sole();
        $execution->forceFill(['status' => BotOrderExecution::STATUS_UNKNOWN])->save();
        $attestation = $this->recoveryAttestation(1);
        $now = new DateTimeImmutable();
        $issued = $attestation->issue($scope['run']['run_id'], (int) $execution->getKey(), $now);

        $this->assertRejected(fn () => $attestation->verify(
            $issued['attestation'] . '-tampered', $scope['run']['run_id'], (int) $execution->getKey(), $now
        ));
        $this->assertRejected(fn () => $attestation->verify(
            $issued['attestation'], $scope['run']['run_id'], (int) $execution->getKey() + 1, $now
        ));
        $this->assertRejected(fn () => $attestation->verify(
            $issued['attestation'], $scope['run']['run_id'], (int) $execution->getKey(), $now->modify('+121 seconds')
        ));
        Queue::assertNothingPushed();
        Http::assertNothingSent();
    }

    public function test_recovery_attestation_invalidates_if_durable_state_changes_after_issue(): void
    {
        $scope = $this->scope();
        $this->service($scope['adapter'])->execute($scope['bot'], $scope['event']);
        $execution = BotOrderExecution::query()->sole();
        $execution->forceFill(['status' => BotOrderExecution::STATUS_SUBMITTED])->save();
        $attestation = $this->recoveryAttestation(2);
        $issued = $attestation->issue($scope['run']['run_id'], (int) $execution->getKey());

        $execution->forceFill(['status' => BotOrderExecution::STATUS_UNKNOWN])->save();
        $this->assertRejected(fn () => $attestation->verify(
            $issued['attestation'], $scope['run']['run_id'], (int) $execution->getKey()
        ));
        Queue::assertNothingPushed();
        Http::assertNothingSent();
    }

    public function test_recovery_attestation_invalidates_when_run_transitions_to_draining(): void
    {
        $scope = $this->scope();
        $this->service($scope['adapter'])->execute($scope['bot'], $scope['event']);
        $execution = BotOrderExecution::query()->sole();
        $execution->forceFill(['status' => BotOrderExecution::STATUS_SUBMITTED])->save();
        $attestation = $this->recoveryAttestation(2);
        $issued = $attestation->issue($scope['run']['run_id'], (int) $execution->getKey());
        $this->isolation->stopRun($scope['run']['run_id']);

        $this->assertRejected(fn () => $attestation->verify(
            $issued['attestation'], $scope['run']['run_id'], (int) $execution->getKey()
        ));
        $this->assertSame(SlTpExecutionIsolation::STATE_DRAINING,
            $this->isolation->runStatus($scope['run']['run_id'])['state']);
        Queue::assertNothingPushed();
        Http::assertNothingSent();
    }

    public function test_recovery_attestation_rejects_changed_testnet_account_during_verification(): void
    {
        $scope = $this->scope();
        $this->service($scope['adapter'])->execute($scope['bot'], $scope['event']);
        $execution = BotOrderExecution::query()->sole();
        $execution->forceFill(['status' => BotOrderExecution::STATUS_SUBMITTED])->save();
        $attestation = $this->recoveryAttestation(1);
        $issued = $attestation->issue($scope['run']['run_id'], (int) $execution->getKey());
        $scope['account']->forceFill(['is_live' => true])->save();

        $this->assertRejected(fn () => $attestation->verify(
            $issued['attestation'], $scope['run']['run_id'], (int) $execution->getKey()
        ));
        Queue::assertNothingPushed();
        Http::assertNothingSent();
    }

    #[DataProvider('isolatedCloseTargets')]
    public function test_mock_authority_completes_isolated_close_recovery_sync_cleanup_and_compounding(
        int $targetId
    ): void {
        $scope = $this->scope(true, $targetId);
        $this->service($scope['adapter'])->execute($scope['bot'], $scope['event']);
        $execution = BotOrderExecution::query()->sole();
        $authorizedOperations = [];
        $authority = Mockery::mock(SlTpIsolatedCloseExecutionAuthority::class);
        $authority->shouldReceive('assertAuthorized')
            ->times(10)
            ->andReturnUsing(function (string $operation, array $authorizedScope) use (
                &$authorizedOperations,
                $scope,
                $execution
            ): void {
                $this->assertSame($scope['run']['run_id'], $authorizedScope['run_id']);
                $this->assertSame($scope['run']['queue'], $authorizedScope['queue']);
                $this->assertSame((int) $execution->getKey(), $authorizedScope['execution_id']);
                $this->assertSame($scope['target']->id, $authorizedScope['target_id']);
                $this->assertSame($scope['account']->id, $authorizedScope['exchange_api_key_id']);
                $this->assertSame($scope['position']->id, $authorizedScope['position_id']);
                $this->assertSame('testnet', $authorizedScope['mode']);
                $authorizedOperations[] = $operation;
            });
        $adapter = Mockery::mock(ExchangeAdapter::class . ', ' . VerifiesTestnetEndpoint::class);
        $adapter->shouldReceive('assertTestnetEndpoint')->times(4)->with(
            Mockery::on(fn (ExchangeApiKey $candidate): bool =>
                (int) $candidate->getKey() === (int) $scope['account']->getKey() && !$candidate->is_live)
        );
        $adapter->shouldReceive('position')->once()->andReturn([
            'ok' => true,
            'data' => ['positionAmt' => $scope['expected_close_side'] === 'SELL'
                ? $scope['expected_quantity']
                : -$scope['expected_quantity']],
        ]);
        $adapter->shouldReceive('placeMarketOrder')->once()->withArgs(function (
            ExchangeApiKey $account,
            array $order
        ) use ($scope, $execution): bool {
            return (int) $account->getKey() === (int) $scope['account']->getKey()
                && $order['side'] === $scope['expected_close_side']
                && abs((float) $order['quantity'] - $scope['expected_quantity']) < 0.000000000001
                && $order['reduce_only'] === true
                && $order['client_order_id'] === $execution->client_order_id;
        })->andReturn([
            'ok' => false,
            'status' => 'unknown',
            'message' => 'Mocked timeout after request transmission.',
            'data' => null,
        ]);
        $adapter->shouldReceive('queryOrder')->once()->withArgs(fn (
            ExchangeApiKey $account,
            string $symbol,
            string $clientOrderId
        ): bool => (int) $account->getKey() === (int) $scope['account']->getKey()
            && $symbol === 'BTCUSDT'
            && $clientOrderId === $execution->client_order_id)->andReturn([
                'ok' => true,
                'status' => 'fulfilled',
                'data' => [
                    'normalized_order' => [
                        'status' => 'FILLED',
                        'filled_quantity' => $scope['expected_quantity'],
                        'average_fill_price' => 50500.0,
                        'executed_quote_quantity' => 50500.0 * $scope['expected_quantity'],
                        'exchange_order_id' => 'mock-close-' . $targetId,
                        'client_order_id' => $execution->client_order_id,
                        'fees' => [],
                    ],
                ],
            ]);
        $adapter->shouldReceive('closeOrderDetails')->once()->andReturn([
            'ok' => true,
            'status' => 'success',
            'data' => [
                'price_exit' => 50500.0,
                'net_pnl' => 10.0,
                'fee_total' => 0.25,
                'fee_asset' => 'USDT',
                'order_status' => 'FILLED',
                'executed_qty' => $scope['expected_quantity'],
                'exchange_order_id' => 'mock-close-' . $targetId,
                'client_order_id' => $execution->client_order_id,
            ],
        ]);
        $slTp = Mockery::mock(BotSlTpService::class);
        $slTp->shouldReceive('disarmOneTimeTargetPrice')->once()->andReturn(false);
        $slTp->shouldNotReceive('cancelSlTpOrders');
        $attestation = $this->recoveryAttestation(6);
        $service = $this->continuationService($adapter, $authority, $attestation, $slTp);

        $submitted = $service->continueIsolatedClose(
            $scope['run']['run_id'],
            $scope['run']['queue'],
            (int) $execution->getKey(),
            SlTpIsolatedCloseExecutionAuthority::OPERATION_SUBMIT
        );

        $this->assertSame('pending', $submitted['status']);
        $this->assertSame(BotOrderExecution::STATUS_UNKNOWN, $execution->fresh()->status);
        $this->assertSame($scope['client_order_id'], $execution->fresh()->client_order_id);
        $this->assertSame(
            SlTpExecutionIsolation::STATE_DRAINING,
            $this->isolation->stopRun($scope['run']['run_id'])['state']
        );

        $recovery = $attestation->issue($scope['run']['run_id'], (int) $execution->getKey());
        $recovered = $service->continueIsolatedClose(
            $scope['run']['run_id'],
            $scope['run']['queue'],
            (int) $execution->getKey(),
            SlTpIsolatedCloseExecutionAuthority::OPERATION_RECOVER,
            $recovery['attestation']
        );

        $this->assertSame('pending', $recovered['status']);
        $this->assertSame(BotOrderExecution::STATUS_COMPLETED, $execution->fresh()->status);
        $this->assertSame(BotPosition::CLOSE_STATUS_PENDING_SYNC, $scope['position']->fresh()->close_status);
        $this->assertRejected(fn () => $service->continueIsolatedClose(
            $scope['run']['run_id'],
            $scope['run']['queue'],
            (int) $execution->getKey(),
            SlTpIsolatedCloseExecutionAuthority::OPERATION_COMPLETE
        ));

        $synchronization = $attestation->issue($scope['run']['run_id'], (int) $execution->getKey());
        $synchronized = $service->continueIsolatedClose(
            $scope['run']['run_id'],
            $scope['run']['queue'],
            (int) $execution->getKey(),
            SlTpIsolatedCloseExecutionAuthority::OPERATION_SYNCHRONIZE,
            $synchronization['attestation']
        );

        $this->assertSame('success', $synchronized['status']);
        $this->assertSame(BotPosition::CLOSE_STATUS_SYNCED, $scope['position']->fresh()->close_status);
        $this->assertSame('10.00000000', number_format((float) $scope['position']->fresh()->pnl, 8, '.', ''));
        $this->assertSame(
            number_format($scope['expected_order_size'], 8, '.', ''),
            number_format((float) $scope['target']->fresh()->order_size, 8, '.', '')
        );

        $cleanup = $attestation->issue($scope['run']['run_id'], (int) $execution->getKey());
        $cleaned = $service->continueIsolatedClose(
            $scope['run']['run_id'],
            $scope['run']['queue'],
            (int) $execution->getKey(),
            SlTpIsolatedCloseExecutionAuthority::OPERATION_CLEANUP,
            $cleanup['attestation']
        );
        $duplicateCleanup = $service->continueIsolatedClose(
            $scope['run']['run_id'],
            $scope['run']['queue'],
            (int) $execution->getKey(),
            SlTpIsolatedCloseExecutionAuthority::OPERATION_CLEANUP
        );
        $completed = $service->continueIsolatedClose(
            $scope['run']['run_id'],
            $scope['run']['queue'],
            (int) $execution->getKey(),
            SlTpIsolatedCloseExecutionAuthority::OPERATION_COMPLETE
        );

        $this->assertSame('success', $cleaned['status']);
        $this->assertSame('success', $duplicateCleanup['status']);
        $this->assertNotNull($execution->fresh()->protection_processed_at);
        $this->assertSame('success', $completed['status']);
        $this->assertSame(SlTpExecutionIsolation::STATE_COMPLETED, $completed['run_state']);
        $this->assertSame([
            'submit', 'submit',
            'recover', 'recover',
            'synchronize', 'synchronize',
            'cleanup', 'cleanup', 'cleanup',
            'complete',
        ], $authorizedOperations);
        Queue::assertNothingPushed();
        Http::assertNothingSent();
    }

    public function test_unscoped_queue_sync_cannot_bypass_isolated_financial_verification(): void
    {
        $scope = $this->scope();
        $this->service($scope['adapter'])->execute($scope['bot'], $scope['event']);
        $execution = BotOrderExecution::query()->sole();
        $execution->forceFill([
            'status' => BotOrderExecution::STATUS_COMPLETED,
            'submitted_at' => now(),
            'completed_at' => now(),
            'exchange_order_id' => 'isolated-confirmed-close',
        ])->save();
        $scope['position']->forceFill([
            'close_status' => BotPosition::CLOSE_STATUS_PENDING_SYNC,
            'close_source' => BotPosition::CLOSE_SOURCE_BOT_SIGNAL,
            'close_client_order_id' => $execution->client_order_id,
            'close_exchange_order_id' => 'isolated-confirmed-close',
            'closing_data' => [
                'local_close_estimate' => [
                    'price_exit' => 50500.0,
                    'net_pnl' => 10.0,
                ],
            ],
        ])->save();

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldNotReceive('forAccount');
        $result = (new BotPositionCloseSyncService($manager))->sync($scope['position'], true);

        $this->assertSame('pending', $result);
        $this->assertSame(BotPosition::CLOSE_STATUS_PENDING_SYNC, $scope['position']->fresh()->close_status);
        $this->assertNull($scope['position']->fresh()->price_exit);
        $this->assertEqualsWithDelta(0.0, (float) $scope['position']->fresh()->pnl, 0.00000001);
        $this->assertSame('1000.00000000', number_format((float) $scope['target']->fresh()->order_size, 8, '.', ''));
        $this->assertSame('1000.00000000', number_format((float) $scope['bot']->fresh()->order_size, 8, '.', ''));
        Queue::assertNothingPushed();
        Http::assertNothingSent();
    }

    /**
     * Test-first regression for the isolated SL/TP synchronization boundary.
     * These scenarios are intentionally RED against the current source because
     * shared close synchronization does not require complete exchange evidence.
     * Do not weaken the assertions or alter ordinary close fallback behavior.
     */
    #[DataProvider('unsafeIsolatedCloseSummaries')]
    public function test_isolated_sync_does_not_finalize_unverified_close_details(
        int $targetId,
        string $scenario
    ): void {
        $scope = $this->scope(true, $targetId);
        $this->service($scope['adapter'])->execute($scope['bot'], $scope['event']);
        $execution = BotOrderExecution::query()->sole();
        $orderId = 'mock-close-' . $targetId;

        $execution->forceFill([
            'status' => BotOrderExecution::STATUS_COMPLETED,
            'submitted_at' => now(),
            'completed_at' => now(),
            'exchange_order_id' => $orderId,
        ])->save();
        $scope['position']->forceFill([
            'close_status' => BotPosition::CLOSE_STATUS_PENDING_SYNC,
            'close_source' => BotPosition::CLOSE_SOURCE_BOT_SIGNAL,
            'close_client_order_id' => $execution->client_order_id,
            'close_exchange_order_id' => $orderId,
            'close_requested_at' => now(),
            'closing_data' => [
                'data' => ['status' => 'NEW'],
                'local_close_estimate' => [
                    'price_exit' => 50500.0,
                    'net_pnl' => 10.0,
                    'source' => 'pre_close_position_snapshot',
                ],
            ],
        ])->save();

        $quantity = (float) $scope['expected_quantity'];
        $data = [
            'order_status' => 'FILLED',
            'executed_qty' => $quantity,
            'price_exit' => 50500.0,
            'net_pnl' => 10.0,
            'exchange_order_id' => $orderId,
            'client_order_id' => $execution->client_order_id,
        ];
        switch ($scenario) {
            case 'partial_status':
                $data['order_status'] = 'PARTIALLY_FILLED';
                $data['executed_qty'] = $quantity / 2;
                break;
            case 'short_fill':
                $data['executed_qty'] = $quantity / 2;
                break;
            case 'wrong_client_id':
                $data['client_order_id'] = 'unrelated-close-client';
                break;
            case 'wrong_exchange_order_id':
                $data['exchange_order_id'] = 'unrelated-close-order';
                break;
            case 'missing_fill_quantity':
                unset($data['executed_qty']);
                break;
            case 'missing_terminal_status':
                unset($data['order_status']);
                break;
            case 'missing_authoritative_net_pnl':
                $data['net_pnl'] = null;
                break;
            case 'exchange_lookup_failed':
                break;
            default:
                throw new \LogicException('Unknown financial integrity scenario.');
        }

        $reply = $scenario === 'exchange_lookup_failed'
            ? ['ok' => false, 'status' => 'failed', 'message' => 'Mocked delayed close details.', 'data' => null]
            : ['ok' => true, 'status' => 'success', 'data' => $data];
        $authority = Mockery::mock(SlTpIsolatedCloseExecutionAuthority::class);
        $authority->shouldReceive('assertAuthorized')->twice();
        $adapter = Mockery::mock(ExchangeAdapter::class . ', ' . VerifiesTestnetEndpoint::class);
        $adapter->shouldReceive('assertTestnetEndpoint')->once();
        $adapter->shouldNotReceive('placeMarketOrder');
        $adapter->shouldReceive('closeOrderDetails')->once()->withArgs(fn (
            ExchangeApiKey $account,
            string $symbol,
            ?string $clientId,
            ?string $exchangeId
        ): bool => (int) $account->getKey() === (int) $scope['account']->getKey()
            && $symbol === 'BTCUSDT'
            && $clientId === $execution->client_order_id
            && $exchangeId === $orderId)->andReturn($reply);

        $attestation = $this->recoveryAttestation(2);
        $service = $this->continuationService($adapter, $authority, $attestation);
        $ticket = $attestation->issue($scope['run']['run_id'], (int) $execution->getKey());

        try {
            $result = $service->continueIsolatedClose(
                $scope['run']['run_id'],
                $scope['run']['queue'],
                (int) $execution->getKey(),
                SlTpIsolatedCloseExecutionAuthority::OPERATION_SYNCHRONIZE,
                $ticket['attestation']
            );
            $this->assertSame('pending', $result['status']);
        } catch (DomainException) {
            // A fail-closed exception is also acceptable for invalid evidence.
        }

        $position = $scope['position']->fresh();
        $this->assertContains($position->close_status, [
            BotPosition::CLOSE_STATUS_PENDING_SYNC,
            BotPosition::CLOSE_STATUS_SYNC_FAILED,
        ]);
        $this->assertNull($position->price_exit);
        $this->assertEqualsWithDelta(0.0, (float) $position->pnl, 0.00000001);
        $this->assertSame($execution->client_order_id, $position->close_client_order_id);
        $this->assertSame($orderId, $position->close_exchange_order_id);
        $this->assertSame('1000.00000000', number_format((float) $scope['target']->fresh()->order_size, 8, '.', ''));
        $this->assertSame('1000.00000000', number_format((float) $scope['bot']->fresh()->order_size, 8, '.', ''));
        $this->assertEqualsWithDelta(0.0, (float) $scope['bot']->fresh()->cumulative_pnl, 0.00000001);
        $this->assertSame(BotOrderExecution::STATUS_COMPLETED, $execution->fresh()->status);
        Queue::assertNothingPushed();
        Http::assertNothingSent();
    }

    public static function unsafeIsolatedCloseSummaries(): array
    {
        $scenarios = [
            'partial_status',
            'short_fill',
            'wrong_client_id',
            'wrong_exchange_order_id',
            'missing_fill_quantity',
            'missing_terminal_status',
            'missing_authoritative_net_pnl',
            'exchange_lookup_failed',
        ];
        $cases = [];
        foreach (['Binance' => 9, 'Bitget' => 10] as $exchange => $targetId) {
            foreach ($scenarios as $scenario) {
                $cases[$exchange . ' ' . $scenario] = [$targetId, $scenario];
            }
        }

        return $cases;
    }

    public function test_default_authority_denies_submission_even_when_configuration_looks_enabled(): void
    {
        config(['trading.sltp_isolated_submission_enabled' => true]);
        $scope = $this->scope();
        $this->service($scope['adapter'])->execute($scope['bot'], $scope['event']);
        $execution = BotOrderExecution::query()->sole();
        $adapter = Mockery::mock(ExchangeAdapter::class . ', ' . VerifiesTestnetEndpoint::class);
        $adapter->shouldNotReceive('assertTestnetEndpoint');
        $adapter->shouldNotReceive('position');
        $adapter->shouldNotReceive('placeMarketOrder');

        $this->assertRejected(fn () => $this->continuationService($adapter)->continueIsolatedClose(
            $scope['run']['run_id'],
            $scope['run']['queue'],
            (int) $execution->getKey(),
            SlTpIsolatedCloseExecutionAuthority::OPERATION_SUBMIT
        ));

        $this->assertSame(BotOrderExecution::STATUS_PREPARED, $execution->fresh()->status);
        $this->assertNull($execution->fresh()->submitted_at);
        Queue::assertNothingPushed();
        Http::assertNothingSent();
    }

    public function test_manual_close_cannot_submit_for_a_position_owned_by_an_active_isolation_run(): void
    {
        $scope = $this->scope(false);
        $submittedOrders = [];
        $service = $this->mutationProbeService($submittedOrders);

        $service->executeManualClose(
            $scope['bot'],
            false,
            'manual-ui:close:' . Str::uuid()
        );

        Queue::assertNothingPushed();
        Http::assertNothingSent();
        $this->assertSame([], $submittedOrders, 'An unscoped manual CLOSE reached the mocked exchange adapter.');
        $this->assertSame(0, BotOrderExecution::query()->count());
    }

    public function test_normal_automatic_sl_tp_cannot_submit_for_a_position_owned_by_an_active_isolation_run(): void
    {
        $scope = $this->scope(false);
        $scope['position']->forceFill([
            'sl_tp_config' => [
                'source' => 'scheduled_action',
                'stop_loss' => ['type' => null, 'value' => null],
                'take_profit' => ['type' => 'target_price', 'value' => 51000],
            ],
        ])->save();
        $submittedOrders = [];
        $orders = $this->mutationProbeService($submittedOrders);
        $slTp = new BotSlTpService(Mockery::mock(ExchangeManager::class), $orders);

        // A trigger that cannot CLOSE because of isolation ownership is not
        // an executed SL/TP close, even though the market threshold matched.
        $this->assertFalse($slTp->evaluateSlTpWithPrice($scope['bot'], 51000));
        $this->assertSame('close_failed', $slTp->lastCloseOutcome()['status'] ?? null);
        Queue::assertNothingPushed();
        Http::assertNothingSent();
        $this->assertSame([], $submittedOrders, 'An unscoped automatic TP CLOSE reached the mocked exchange adapter.');
        $this->assertSame(0, BotOrderExecution::query()->count());
    }

    public function test_differently_keyed_close_cannot_bypass_an_existing_isolated_prepared_close(): void
    {
        $scope = $this->scope();
        $this->service($scope['adapter'])->execute($scope['bot'], $scope['event']);
        $isolatedExecution = BotOrderExecution::query()->sole();
        $submittedOrders = [];
        $service = $this->mutationProbeService($submittedOrders);

        $service->execute($scope['bot'], (object) [
            'action' => 'close',
            'side' => null,
            'position_type' => $scope['position']->type,
            'source' => BotPosition::CLOSE_SOURCE_BOT_SIGNAL,
            'close_reason' => 'stop_loss',
            'expected_position_id' => (int) $scope['position']->getKey(),
            'propagate_to_children' => false,
            'order_execution_reference' => 'system-sltp:position:901:stop_loss',
        ]);

        $this->assertSame(BotOrderExecution::STATUS_PREPARED, $isolatedExecution->fresh()->status);
        Queue::assertNothingPushed();
        Http::assertNothingSent();
        $this->assertSame([], $submittedOrders, 'A differently keyed unscoped CLOSE reached the mocked exchange adapter.');
        $this->assertSame(1, BotOrderExecution::query()->count());
    }

    public function test_webhook_reversal_cannot_close_a_position_owned_by_an_active_isolation_run(): void
    {
        $scope = $this->scope(false);
        $webhookEvent = \App\Models\BotWebhookEvent::query()->create([
            'bot_id' => $scope['bot']->id,
            'alert_id' => 'claimed-position-reversal',
            'webhook_token' => 'test-token',
            'webhook_id' => $scope['bot']->webhook_id,
            'symbol' => $scope['bot']->symbol,
            'action' => 'reverse',
            'side' => 'sell',
            'position_type' => 'short',
            'status' => 'processing',
        ]);
        $submittedOrders = [];
        $service = $this->mutationProbeService($submittedOrders);

        $service->execute($scope['bot'], (object) [
            'action' => 'reverse',
            'side' => 'sell',
            'position_type' => 'short',
            'source' => BotPosition::CLOSE_SOURCE_BOT_SIGNAL,
            'propagate_to_children' => false,
            'bot_webhook_event_id' => $webhookEvent->id,
        ]);

        Queue::assertNothingPushed();
        Http::assertNothingSent();
        $this->assertSame([], $submittedOrders, 'An unscoped webhook reversal reached the mocked exchange adapter.');
        $this->assertSame(0, BotOrderExecution::query()->count());
    }

    public function test_manual_scale_in_cannot_mutate_a_position_owned_by_an_active_isolation_run(): void
    {
        $scope = $this->scope(false);
        $scope['bot']->forceFill([
            'scale_in_enabled' => true,
            'scale_in_mode' => 'fixed',
            'scale_in_value' => 20,
            'max_scale_ins' => 3,
            'max_position_margin' => 200,
        ])->save();
        $submittedOrders = [];
        $service = $this->mutationProbeService($submittedOrders);

        $service->executeManualScaleIn($scope['bot'], (string) Str::uuid(), 10);

        Queue::assertNothingPushed();
        Http::assertNothingSent();
        $this->assertSame([], $submittedOrders, 'An unscoped manual Scale-In reached the mocked exchange adapter.');
    }

    public function test_unclaimed_position_still_reaches_normal_order_execution_while_an_isolation_run_is_active(): void
    {
        $this->scope(false);
        $exchange = $this->createExchange([
            'name' => 'Unclaimed Binance Futures',
            'driver' => Exchange::DRIVER_BINANCE_FUTURES,
            'vendor' => Exchange::VENDOR_BINANCE,
            'market_type' => Exchange::MARKET_TYPE_FUTURES,
        ]);
        $this->createSymbol($exchange, 'ETHUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'symbol' => 'ETHUSDT',
            'order_size' => 500,
            'leverage' => 10,
        ]);
        BotPosition::query()->create([
            'bot_id' => $bot->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 2500,
            'contracts' => 0.2,
            'pnl' => 0,
            'opening_data' => ['status' => 'open'],
        ]);
        $submittedOrders = [];
        $service = $this->mutationProbeService($submittedOrders, 0.2);

        $result = $service->executeManualClose(
            $bot,
            false,
            'manual-ui:close:' . Str::uuid()
        );

        $this->assertSame('failed', $result['status']);
        $this->assertCount(1, $submittedOrders);
        $this->assertSame('ETHUSDT', $submittedOrders[0]['symbol']);
        $this->assertSame('SELL', $submittedOrders[0]['side']);
        $this->assertSame(1, BotOrderExecution::query()->count());
        Queue::assertNothingPushed();
        Http::assertNothingSent();
    }

    public function test_claim_acquired_after_the_early_check_still_blocks_ordinary_close_preparation(): void
    {
        $scope = $this->scope(false);
        app(CacheManager::class)->store('database')->forget('sltp-isolation-position-claim:7:9:901');
        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->shouldReceive('position')->once()->andReturn([
            'ok' => true,
            'data' => ['positionAmt' => 0.02, 'entryPrice' => '50000'],
        ]);
        $adapter->shouldReceive('symbolInfo')->once()->andReturn([
            'filters' => [
                ['filterType' => 'MARKET_LOT_SIZE', 'minQty' => '0.001', 'maxQty' => '1000', 'stepSize' => '0.001'],
            ],
        ]);
        $adapter->shouldNotReceive('placeMarketOrder');
        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldReceive('forAccount')->once()->andReturn($adapter);
        $service = new class(
            exchangeManager: $manager,
            settings: app(BotSettingsService::class),
            slTpExecutionIsolation: $this->isolation
        ) extends BotOrderExecutionService {
            public ?\Closure $beforePreparation = null;

            protected function prepareCloseExecution(
                Bot $bot,
                object $event,
                string $executionKey,
                ?BotPosition $localPosition,
                array $order,
                string $closeSource,
                string $positionType,
                array $positionResponse,
                bool $propagateToChildren,
                ?string $closeReason,
                ?string $activitySource
            ): array {
                ($this->beforePreparation)();

                return parent::prepareCloseExecution(
                    $bot,
                    $event,
                    $executionKey,
                    $localPosition,
                    $order,
                    $closeSource,
                    $positionType,
                    $positionResponse,
                    $propagateToChildren,
                    $closeReason,
                    $activitySource
                );
            }
        };
        $service->beforePreparation = function () use ($scope): void {
            $this->isolation->claimPosition(
                $scope['run']['run_id'],
                $scope['bot'],
                $scope['target'],
                $scope['account'],
                $scope['exchange'],
                $scope['position'],
                $scope['market_identity']
            );
        };

        $result = $service->executeManualClose(
            $scope['bot'],
            false,
            'manual-ui:close:' . Str::uuid()
        );

        $this->assertSame('failed', $result['status']);
        $this->assertStringContainsString('exclusively owned', $result['message']);
        $this->assertSame(0, BotOrderExecution::query()->count());
        Queue::assertNothingPushed();
        Http::assertNothingSent();
    }

    public function test_expired_submission_lock_cannot_allow_two_contenders_to_submit_the_same_prepared_close(): void
    {
        $scope = $this->scope();
        $this->service($scope['adapter'])->execute($scope['bot'], $scope['event']);
        $execution = BotOrderExecution::query()->sole();
        $submittedClientOrderIds = [];
        $authority = Mockery::mock(SlTpIsolatedCloseExecutionAuthority::class);
        $authority->shouldReceive('assertAuthorized')->times(4);
        $adapter = Mockery::mock(ExchangeAdapter::class . ', ' . VerifiesTestnetEndpoint::class);
        $adapter->shouldReceive('assertTestnetEndpoint')->twice();
        $adapter->shouldReceive('position')->twice()->andReturn([
            'ok' => true,
            'data' => ['positionAmt' => 0.02],
        ]);
        $adapter->shouldReceive('placeMarketOrder')
            ->zeroOrMoreTimes()
            ->andReturnUsing(function (ExchangeApiKey $account, array $order) use (&$submittedClientOrderIds): array {
                $submittedClientOrderIds[] = $order['client_order_id'];

                return [
                    'ok' => false,
                    'status' => 'unknown',
                    'message' => 'Mocked ambiguous submission response.',
                    'data' => null,
                ];
            });
        $manager = Mockery::mock(ExchangeManager::class);
        $manager->allows('forAccount')->andReturn($adapter);
        $service = new class(
            exchangeManager: $manager,
            settings: app(BotSettingsService::class),
            slTpExecutionIsolation: $this->isolation,
            slTpIsolatedCloseAuthority: $authority
        ) extends BotOrderExecutionService {
            public ?\Closure $interleave = null;
            public ?array $contenderResult = null;
            private bool $interleaved = false;

            protected function submitCloseExecution(
                Bot $bot,
                object $event,
                BotOrderExecution $execution,
                ExchangeAdapter $adapter,
                bool $isolated = false,
                ?callable $beforeExchangeMutation = null
            ): array {
                if (!$this->interleaved) {
                    $this->interleaved = true;
                    ($this->interleave)();
                }

                return parent::submitCloseExecution(
                    $bot,
                    $event,
                    $execution,
                    $adapter,
                    $isolated,
                    $beforeExchangeMutation
                );
            }
        };
        $service->interleave = function () use ($service, $scope, $execution): void {
            app(DatabaseManager::class)
                ->connection(self::CONNECTION)
                ->table('cache_locks')
                ->delete();
            $service->contenderResult = $service->continueIsolatedClose(
                $scope['run']['run_id'],
                $scope['run']['queue'],
                (int) $execution->getKey(),
                SlTpIsolatedCloseExecutionAuthority::OPERATION_SUBMIT
            );
        };

        $ownerResult = $service->continueIsolatedClose(
            $scope['run']['run_id'],
            $scope['run']['queue'],
            (int) $execution->getKey(),
            SlTpIsolatedCloseExecutionAuthority::OPERATION_SUBMIT
        );

        $this->assertSame('pending', $ownerResult['status']);
        $this->assertSame('pending', $service->contenderResult['status'] ?? null);
        $this->assertSame(1, BotOrderExecution::query()->count());
        foreach ($submittedClientOrderIds as $clientOrderId) {
            $this->assertSame($execution->client_order_id, $clientOrderId);
        }
        Queue::assertNothingPushed();
        Http::assertNothingSent();
        $this->assertCount(
            1,
            $submittedClientOrderIds,
            'Both contenders submitted the same durable close after the first cache-lock lease was removed.'
        );
    }

    public function test_unknown_recovery_never_resubmits_and_consumed_attestation_cannot_replay(): void
    {
        $scope = $this->scope();
        $this->service($scope['adapter'])->execute($scope['bot'], $scope['event']);
        $execution = BotOrderExecution::query()->sole();
        $authority = Mockery::mock(SlTpIsolatedCloseExecutionAuthority::class);
        $authority->shouldReceive('assertAuthorized')->times(5);
        $adapter = Mockery::mock(ExchangeAdapter::class . ', ' . VerifiesTestnetEndpoint::class);
        $adapter->shouldReceive('assertTestnetEndpoint')->twice();
        $adapter->shouldReceive('position')->once()->andReturn([
            'ok' => true,
            'data' => ['positionAmt' => 0.02],
        ]);
        $adapter->shouldReceive('placeMarketOrder')->once()->andReturn([
            'ok' => false,
            'status' => 'unknown',
            'message' => 'Mocked timeout.',
            'data' => null,
        ]);
        $adapter->shouldReceive('queryOrder')->once()->andReturn([
            'ok' => false,
            'status' => 'unknown',
            'message' => 'Mocked lookup remains inconclusive.',
            'data' => null,
        ]);
        $attestation = $this->recoveryAttestation(3);
        $service = $this->continuationService($adapter, $authority, $attestation);

        $service->continueIsolatedClose(
            $scope['run']['run_id'],
            $scope['run']['queue'],
            (int) $execution->getKey(),
            SlTpIsolatedCloseExecutionAuthority::OPERATION_SUBMIT
        );
        $this->assertRejected(fn () => $service->continueIsolatedClose(
            $scope['run']['run_id'],
            $scope['run']['queue'],
            (int) $execution->getKey(),
            SlTpIsolatedCloseExecutionAuthority::OPERATION_SUBMIT
        ));
        $this->isolation->stopRun($scope['run']['run_id']);
        $recovery = $attestation->issue($scope['run']['run_id'], (int) $execution->getKey());
        $first = $service->continueIsolatedClose(
            $scope['run']['run_id'],
            $scope['run']['queue'],
            (int) $execution->getKey(),
            SlTpIsolatedCloseExecutionAuthority::OPERATION_RECOVER,
            $recovery['attestation']
        );

        $this->assertSame('pending', $first['status']);
        $this->assertSame(BotOrderExecution::STATUS_UNKNOWN, $execution->fresh()->status);
        $this->assertRejected(fn () => $service->continueIsolatedClose(
            $scope['run']['run_id'],
            $scope['run']['queue'],
            (int) $execution->getKey(),
            SlTpIsolatedCloseExecutionAuthority::OPERATION_RECOVER,
            $recovery['attestation']
        ));
        $this->assertSame(1, $execution->fresh()->reconcile_attempts);
        Queue::assertNothingPushed();
        Http::assertNothingSent();
    }

    public static function isolatedCloseTargets(): array
    {
        return [
            'Binance Futures TESTNET' => [9],
            'Bitget Futures TESTNET' => [10],
        ];
    }

    private function recoveryAttestation(int $endpointChecks = 1): SlTpIsolatedRecoveryAttestation
    {
        return new SlTpIsolatedRecoveryAttestation(
            $this->recoveryAssessment($endpointChecks),
            app(Encrypter::class),
            app(CacheManager::class)
        );
    }

    private function recoveryAssessment(int $endpointChecks = 1): SlTpIsolatedCloseRecoveryAssessment
    {
        $manager = Mockery::mock(ExchangeManager::class);
        $adapter = Mockery::mock(ExchangeAdapter::class . ', ' . VerifiesTestnetEndpoint::class);
        if ($endpointChecks > 0) {
            $adapter->shouldReceive('assertTestnetEndpoint')->times($endpointChecks);
            $manager->shouldReceive('forAccount')->times($endpointChecks)->andReturn($adapter);
        } else {
            $adapter->shouldNotReceive('assertTestnetEndpoint');
            $manager->shouldNotReceive('forAccount');
        }

        return new SlTpIsolatedCloseRecoveryAssessment(
            $this->isolation,
            new BotMarketPriceService($manager),
            $manager
        );
    }

    private function configureIsolatedTakeProfit(array $scope): void
    {
        $scope['position']->sl_tp_config = [
            'source' => 'scheduled_action',
            'take_profit' => ['type' => 'percentage', 'value' => 20],
            'stop_loss' => ['type' => null, 'value' => null],
        ];
        $scope['position']->save();
    }

    private function isolatedCollectedPrice(array $scope, float $value): array
    {
        $price = SymbolPrice::query()->create(array_merge($scope['market_identity'], [
            'current_price' => $value,
            'current_price_updated_at' => now(),
        ]));
        $this->isolation->recordCollectedMarketPrice(
            $scope['run']['run_id'], 9, 901, $scope['market_identity'], $price
        );
        return [$price, [
            'run_id' => $scope['run']['run_id'],
            'queue' => $scope['run']['queue'],
            'job_class' => ProcessSymbolBotsJob::class,
            'expected_position_ids' => [9 => 901],
            'envelope' => $scope['envelope']['envelope'],
        ]];
    }

    private function isolatedMarket(array $scope): array
    {
        return [
            'bot' => $scope['bot'],
            'target' => $scope['target'],
            'position' => $scope['position'],
            'market_identity' => $scope['market_identity'],
        ];
    }

    private function isolatedPreparation(array $scope, bool $expectExecution = true): SlTpIsolatedClosePreparation
    {
        $slTp = new BotSlTpService(Mockery::mock(ExchangeManager::class));
        $orders = $expectExecution ? $this->service($scope['adapter']) : Mockery::mock(BotOrderExecutionService::class);
        if (!$expectExecution) {
            $orders->shouldNotReceive('execute');
        }
        return new SlTpIsolatedClosePreparation($this->isolation, $slTp, $orders);
    }

    private function scope(bool $expectReadRequests = true, int $targetId = 9): array
    {
        $definition = match ($targetId) {
            9 => [
                'account_id' => 9,
                'position_id' => 901,
                'exchange_name' => 'Binance Futures',
                'driver' => Exchange::DRIVER_BINANCE_FUTURES,
                'vendor' => Exchange::VENDOR_BINANCE,
                'position_amount' => 0.02,
                'side' => 'buy',
                'type' => 'long',
                'contracts' => 0.02,
                'compounding_percentage' => 50,
                'expected_order_size' => 1050.0,
            ],
            10 => [
                'account_id' => 6,
                'position_id' => 1001,
                'exchange_name' => 'Bitget Futures',
                'driver' => Exchange::DRIVER_BITGET_FUTURES,
                'vendor' => Exchange::VENDOR_BITGET,
                'position_amount' => -0.3,
                'side' => 'sell',
                'type' => 'short',
                'contracts' => 0.3,
                'compounding_percentage' => 25,
                'expected_order_size' => 1025.0,
            ],
            default => throw new \InvalidArgumentException('Unsupported isolated test target.'),
        };
        $exchange = $this->createExchange([
            'name' => $definition['exchange_name'],
            'driver' => $definition['driver'],
            'vendor' => $definition['vendor'],
            'market_type' => Exchange::MARKET_TYPE_FUTURES,
        ]);
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();

        $account = new ExchangeApiKey();
        $account->forceFill([
            'id' => $definition['account_id'],
            'user_id' => $user->id,
            'exchange_id' => $exchange->id,
            'name' => 'Isolated ' . $definition['exchange_name'] . ' TESTNET',
            'description' => 'In-memory test account',
            'is_live' => false,
            'key' => 'mock-key',
            'secret' => 'mock-secret',
        ])->save();

        $bot = new Bot();
        $bot->forceFill([
            'id' => 7,
            'user_id' => $user->id,
            'exchange_api_key_id' => $definition['account_id'],
            'parent_bot_id' => null,
            'is_child_bot' => false,
            'share_id' => null,
            'hash' => Str::random(15),
            'name' => 'Isolated SL/TP Bot',
            'symbol' => 'BTCUSDT',
            'order_size' => 1000,
            'cumulative_pnl' => 0,
            'leverage' => 10,
            'margin_mode' => Bot::MARGIN_MODE_ISOLATED,
            'is_live' => false,
            'status' => true,
            'bot_type' => 'oneway',
            'investment_type' => 'Compounding',
            'compounding_percentage' => $definition['compounding_percentage'],
            'total_trades' => 0,
            'total_wins' => 0,
            'total_losses' => 0,
            'position_sync_state' => Bot::POSITION_SYNC_READY,
        ])->save();

        $target = new BotExecutionTarget();
        $target->forceFill([
            'id' => $targetId,
            'bot_id' => 7,
            'exchange_api_key_id' => $definition['account_id'],
            'investment_type' => 'Compounding',
            'compounding_percentage' => $definition['compounding_percentage'],
            'order_size' => 1000,
            'leverage' => 10,
            'enabled' => true,
        ])->save();

        $position = new BotPosition();
        $position->forceFill([
            'id' => $definition['position_id'],
            'bot_id' => 7,
            'bot_execution_target_id' => $targetId,
            'side' => $definition['side'],
            'type' => $definition['type'],
            'price_entry' => 50000,
            'price_exit' => null,
            'contracts' => $definition['contracts'],
            'pnl' => 0,
            'opening_data' => ['status' => 'open'],
            'closing_data' => null,
            'is_manual_close' => false,
            'close_source' => null,
        ])->save();

        $target->load('exchangeApiKey.exchange');
        $bot = $bot->forExecutionTarget($target);
        $account = $bot->exchangeApiKey;
        $exchange = $account->exchange;
        $marketIdentity = [
            'exchange' => $definition['driver'],
            'symbol' => 'BTCUSDT',
            'market_type' => Exchange::MARKET_TYPE_FUTURES,
            'mode' => 'testnet',
        ];
        $now = new DateTimeImmutable('-3 seconds');
        $run = $this->isolation->startRun($now);
        $this->isolation->claimPosition(
            $run['run_id'],
            $bot,
            $target,
            $account,
            $exchange,
            $position,
            $marketIdentity,
            $now->modify('+1 second')
        );
        $envelope = $this->isolation->issueRunEnvelope(
            $run['run_id'],
            ProcessSymbolBotsJob::class,
            [$targetId => $definition['position_id']],
            [$targetId => $marketIdentity],
            $now->modify('+2 seconds')
        );
        $reference = 'system-sltp:position:' . $definition['position_id'] . ':take_profit';
        $executionKey = 'close:' . hash('sha256', 'reference:' . $reference . ':bot:7:leg:close');
        $clientOrderId = 'pslcl' . substr(hash('sha256', $executionKey), 0, 27);
        $event = (object) [
            'action' => 'close',
            'position_type' => 'long',
            'source' => BotPosition::CLOSE_SOURCE_BOT_SIGNAL,
            'close_reason' => 'take_profit',
            'expected_position_id' => $definition['position_id'],
            'order_execution_reference' => $reference,
            'propagate_to_children' => false,
            'sl_tp_execution_isolation' => [
                'envelope' => $envelope['envelope'],
                'queue' => $envelope['queue'],
            ],
        ];

        $adapter = Mockery::mock(ExchangeAdapter::class . ', ' . VerifiesTestnetEndpoint::class);
        if ($expectReadRequests) {
            $adapter->shouldReceive('assertTestnetEndpoint')->once()->with(
                Mockery::on(fn (ExchangeApiKey $candidate): bool =>
                    (int) $candidate->getKey() === $definition['account_id'] && !$candidate->is_live)
            );
            $adapter->shouldReceive('position')->once()->andReturn([
                'ok' => true,
                'data' => ['positionAmt' => $definition['position_amount']],
            ]);
            $adapter->shouldReceive('symbolInfo')->once()->andReturn([
                'filters' => [
                    ['filterType' => 'MARKET_LOT_SIZE', 'minQty' => '0.001', 'maxQty' => '1000', 'stepSize' => '0.001'],
                ],
            ]);
        }
        $adapter->shouldNotReceive('placeMarketOrder');

        return [
            'adapter' => $adapter,
            'account' => $account,
            'bot' => $bot,
            'client_order_id' => $clientOrderId,
            'envelope' => $envelope,
            'event' => $event,
            'exchange' => $exchange,
            'execution_key' => $executionKey,
            'market_identity' => $marketIdentity,
            'position' => $position,
            'run' => $run,
            'target' => $target,
            'expected_close_side' => $definition['position_amount'] > 0 ? 'SELL' : 'BUY',
            'expected_quantity' => $definition['contracts'],
            'expected_order_size' => $definition['expected_order_size'],
        ];
    }

    private function isolatedAdapter(ExchangeApiKey $account, int $calls = 1): ExchangeAdapter
    {
        $adapter = Mockery::mock(ExchangeAdapter::class . ', ' . VerifiesTestnetEndpoint::class);
        $expectation = $adapter->shouldReceive('assertTestnetEndpoint')->with(
            Mockery::on(fn (ExchangeApiKey $candidate): bool =>
                (int) $candidate->getKey() === (int) $account->getKey() && !$candidate->is_live)
        );
        $calls === 1 ? $expectation->once() : $expectation->times($calls);

        return $adapter;
    }

    private function service(ExchangeAdapter $adapter, int $calls = 1): BotOrderExecutionService
    {
        $manager = Mockery::mock(ExchangeManager::class);
        $expectation = $manager->shouldReceive('forAccount')->andReturn($adapter);
        $calls === 1 ? $expectation->once() : $expectation->times($calls);

        return new BotOrderExecutionService(
            exchangeManager: $manager,
            settings: app(BotSettingsService::class),
            slTpExecutionIsolation: $this->isolation
        );
    }

    private function continuationService(
        ExchangeAdapter $adapter,
        ?SlTpIsolatedCloseExecutionAuthority $authority = null,
        ?SlTpIsolatedRecoveryAttestation $attestation = null,
        ?BotSlTpService $slTp = null,
        ?BotPositionCloseSyncService $positionCloseSync = null
    ): BotOrderExecutionService {
        $manager = Mockery::mock(ExchangeManager::class);
        $manager->allows('forAccount')->andReturn($adapter);

        return new BotOrderExecutionService(
            exchangeManager: $manager,
            settings: app(BotSettingsService::class),
            slTpService: $slTp,
            positionCloseSync: $positionCloseSync,
            slTpExecutionIsolation: $this->isolation,
            slTpIsolatedCloseAuthority: $authority,
            slTpIsolatedRecoveryAttestation: $attestation
        );
    }

    private function mutationProbeService(array &$submittedOrders, float $positionAmount = 0.02): BotOrderExecutionService
    {
        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->allows('position')->andReturn([
            'ok' => true,
            'data' => ['positionAmt' => $positionAmount, 'entryPrice' => '50000'],
        ]);
        $adapter->allows('latestPrice')->andReturn('50000');
        $adapter->allows('symbolInfo')->andReturn([
            'filters' => [
                ['filterType' => 'MARKET_LOT_SIZE', 'minQty' => '0.001', 'maxQty' => '1000', 'stepSize' => '0.001'],
                ['filterType' => 'MIN_NOTIONAL', 'notional' => '5'],
            ],
        ]);
        $adapter->allows('placeMarketOrder')->andReturnUsing(
            function (ExchangeApiKey $account, array $order) use (&$submittedOrders): array {
                $submittedOrders[] = $order;

                return [
                    'ok' => false,
                    'status' => 'rejected',
                    'http_status' => 400,
                    'message' => 'Mocked rejection after observing attempted submission.',
                    'data' => null,
                ];
            }
        );

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->allows('forAccount')->andReturn($adapter);

        return new BotOrderExecutionService(
            exchangeManager: $manager,
            settings: app(BotSettingsService::class),
            slTpExecutionIsolation: $this->isolation
        );
    }

    private function databaseTable(string $table)
    {
        return app(DatabaseManager::class)->connection()->table($table);
    }

    private function queueTable()
    {
        return app(DatabaseManager::class)->connection(self::CONNECTION)->table('jobs');
    }

    private function assertRejected(callable $callback): void
    {
        try {
            $callback();
            $this->fail('Expected the isolated SL/TP close context to fail closed.');
        } catch (DomainException) {
            $this->addToAssertionCount(1);
        }
    }
}
