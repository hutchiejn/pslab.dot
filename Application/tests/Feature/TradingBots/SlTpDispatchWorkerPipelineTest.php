<?php

namespace Tests\Feature\TradingBots;

use App\Jobs\ProcessSymbolBotsJob;
use App\Models\Exchange;
use App\Models\SymbolPrice;
use App\Services\Exchanges\Binance\Adapters\BinanceFuturesAdapter;
use App\Services\Exchanges\ExchangeManager;
use App\Services\TradingBots\BotMarketPriceService;
use App\Services\TradingBots\SlTpExecutionIsolation;
use App\Services\TradingBots\SlTpIsolatedEvaluationDispatch;
use App\Services\TradingBots\SlTpIsolatedMarketScope;
use DomainException;
use Illuminate\Cache\CacheManager;
use Illuminate\Contracts\Queue\Factory as QueueFactory;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Mockery;
use Tests\TestCase;

/**
 * Exercises the actual isolated dispatcher, database pushRaw(), persisted
 * Laravel job payload, database reservation and registered worker gate.
 * Deliberately never fires a reserved job or executes a trading handler.
 */
class SlTpDispatchWorkerPipelineTest extends TestCase
{
    private const CONNECTION = 'sltp_dispatch_pipeline_test';

    private SlTpExecutionIsolation $isolation;
    private QueueFactory $queues;
    private SlTpIsolatedEvaluationDispatch $dispatcher;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();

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
        // stopRun() checks for unresolved durable closes before revocation.
        $schema->create('bot_order_executions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('bot_id');
            $table->unsignedBigInteger('bot_execution_target_id')->nullable();
            $table->unsignedBigInteger('bot_position_id')->nullable();
            $table->string('status', 30);
            $table->json('request_payload')->nullable();
            $table->timestamps();
        });
        // Real dispatch claims verify that no unresolved Scale-In belongs to
        // either position. Mirror the minimal test schema already used by
        // SlTpIsolationRunTest; this is an isolated SQLite fixture, not a migration.
        $schema->create('bot_scale_in_executions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('bot_id');
            $table->unsignedBigInteger('bot_execution_target_id')->nullable();
            $table->unsignedBigInteger('bot_position_id')->nullable();
            $table->string('status', 30);
            $table->timestamps();
        });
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
        $schema->create('bot_positions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('bot_id');
            $table->unsignedBigInteger('bot_execution_target_id');
            $table->decimal('price_exit', 24, 8)->nullable();
            $table->string('close_source')->nullable();
        });
        $schema->create('symbol_prices', function (Blueprint $table): void {
            $table->id();
            $table->string('exchange');
            $table->string('symbol');
            $table->string('market_type');
            $table->string('mode');
            $table->decimal('current_price', 24, 8);
            $table->dateTime('current_price_updated_at');
        });

        $database->connection(self::CONNECTION)->table('bots')->insert([
            'id' => 7, 'symbol' => 'BTCUSDT', 'is_live' => false,
            'status' => true, 'is_child_bot' => false,
            'parent_bot_id' => null, 'share_id' => null,
        ]);

        foreach ([
            9 => ['exchange_id' => 1, 'account_id' => 9, 'driver' => Exchange::DRIVER_BINANCE_FUTURES, 'position_id' => 901],
            10 => ['exchange_id' => 2, 'account_id' => 6, 'driver' => Exchange::DRIVER_BITGET_FUTURES, 'position_id' => 1001],
        ] as $targetId => $target) {
            $database->connection(self::CONNECTION)->table('exchanges')->insert([
                'id' => $target['exchange_id'], 'driver' => $target['driver'], 'market_type' => 'futures',
            ]);
            $database->connection(self::CONNECTION)->table('exchange_api_keys')->insert([
                'id' => $target['account_id'], 'exchange_id' => $target['exchange_id'], 'is_live' => false,
            ]);
            $database->connection(self::CONNECTION)->table('bot_execution_targets')->insert([
                'id' => $targetId, 'bot_id' => 7,
                'exchange_api_key_id' => $target['account_id'], 'enabled' => true,
            ]);
            $database->connection(self::CONNECTION)->table('bot_positions')->insert([
                'id' => $target['position_id'], 'bot_id' => 7,
                'bot_execution_target_id' => $targetId,
                'price_exit' => null, 'close_source' => null,
            ]);
            $database->connection(self::CONNECTION)->table('symbol_prices')->insert([
                'id' => $targetId, 'exchange' => $target['driver'], 'symbol' => 'BTCUSDT',
                'market_type' => 'futures', 'mode' => 'testnet',
                'current_price' => '83000.00000000',
                'current_price_updated_at' => now()->format('Y-m-d H:i:s'),
            ]);
        }

        app(CacheManager::class)->forgetDriver('database');
        // Laravel's QueueManager caches driver connections but has no
        // forgetCachedConnections() method. Re-resolve this test-only singleton
        // so the database queue uses the freshly configured SQLite connection.
        app()->forgetInstance('queue');
        $this->queues = app(QueueFactory::class);

        // Only the exchange-endpoint boundary is mocked; the real scope,
        // dispatcher, serializer, database queue and worker gate are exercised.
        $adapter = Mockery::mock(BinanceFuturesAdapter::class);
        $adapter->shouldReceive('assertTestnetEndpoint');
        $exchangeManager = Mockery::mock(ExchangeManager::class);
        $exchangeManager->shouldReceive('forAccount')->andReturn($adapter);

        $this->isolation = app(SlTpExecutionIsolation::class);
        $scope = new SlTpIsolatedMarketScope(
            $this->isolation,
            new BotMarketPriceService($exchangeManager),
            $exchangeManager
        );
        $this->dispatcher = new SlTpIsolatedEvaluationDispatch(
            $this->isolation, $scope, $this->queues
        );
    }

    protected function tearDown(): void
    {
        app(CacheManager::class)->forgetDriver('database');
        // Prevent the next test from inheriting this fixture's queue driver.
        app()->forgetInstance('queue');
        app(DatabaseManager::class)->purge(self::CONNECTION);
        parent::tearDown();
    }

    public function test_real_dispatch_persists_two_authenticated_jobs_and_worker_accepts_exact_scopes(): void
    {
        $run = $this->dispatchRealEvaluation();
        $rows = $this->jobs($run['queue']);

        $this->assertCount(2, $rows);
        $this->assertSame($run['queue'], $rows[0]->queue);
        $this->assertSame($run['queue'], $rows[1]->queue);
        $positions = [];

        foreach ($rows as $row) {
            $payload = json_decode($row->payload, true, 512, JSON_THROW_ON_ERROR);
            $this->assertSame(ProcessSymbolBotsJob::class, $payload['data']['commandName']);
            $this->assertIsString($payload['data']['isolation_command_seal'] ?? null);
            $this->assertNotSame('', $payload['data']['isolation_command_seal']);
            $this->assertSame($run['run_id'], $payload['data']['isolation']['run_id']);
            $this->assertSame($run['queue'], $payload['data']['isolation']['queue']);
            $positions += $payload['data']['isolation']['expected_position_ids'];
        }
        $this->assertEquals([9 => 901, 10 => 1001], $positions);

        $inspection = $this->isolation->inspectQueue($run['run_id']);
        $this->assertCount(2, $inspection['jobs']);

        // Reserve exactly as the Laravel DatabaseQueue does, but do NOT call
        // fire() or run queued handlers (which could initiate trading logic).
        for ($i = 0; $i < 2; $i++) {
            $reserved = $this->queues->connection('database')->pop($run['queue']);
            $this->assertNotNull($reserved);
            Event::dispatch(new JobProcessing('database', $reserved));
        }

        $this->assertSame(SlTpExecutionIsolation::STATE_ACTIVE, $this->isolation->runStatus($run['run_id'])['state']);
        $this->assertSame(2, $this->table('jobs')->where('queue', $run['queue'])->count());
        $this->assertSame(0, $this->table('bot_positions')->whereNotNull('close_source')->count());
        $this->assertSame(0, $this->table('bot_order_executions')->count());
        Http::assertNothingSent();
    }

    public function test_tampered_real_dispatched_command_is_rejected_before_handler_execution(): void
    {
        $run = $this->dispatchRealEvaluation();
        $this->mutateFirstStoredJob($run['queue'], function (array $payload): array {
            $payload['data']['command'] .= 'malicious-tail';
            return $payload;
        });

        $this->assertFirstReservedJobRejected($run['queue']);
    }

    public function test_swapped_real_dispatched_job_metadata_is_rejected_before_handler_execution(): void
    {
        $run = $this->dispatchRealEvaluation();
        $this->mutateFirstStoredJob($run['queue'], function (array $payload): array {
            $payload['data']['isolation']['expected_position_ids'] = [10 => 1001];
            return $payload;
        });

        $this->assertFirstReservedJobRejected($run['queue']);
    }

    public function test_missing_command_seal_in_stored_row_fails_queue_inspection_and_worker(): void
    {
        $run = $this->dispatchRealEvaluation();
        $this->mutateFirstStoredJob($run['queue'], function (array $payload): array {
            unset($payload['data']['isolation_command_seal']);
            return $payload;
        });

        $this->assertRejected(fn () => $this->isolation->inspectQueue($run['run_id']));
        $this->assertFirstReservedJobRejected($run['queue']);
    }

    public function test_revoked_run_blocks_real_dispatched_job_even_with_valid_seal(): void
    {
        $run = $this->dispatchRealEvaluation();
        $this->assertSame(
            SlTpExecutionIsolation::STATE_REVOKED,
            $this->isolation->stopRun($run['run_id'])['state']
        );

        $this->assertFirstReservedJobRejected($run['queue']);
    }

    private function dispatchRealEvaluation(): array
    {
        $run = $this->isolation->startRun();
        foreach ([9 => ['position' => 901, 'exchange' => Exchange::DRIVER_BINANCE_FUTURES],
                  10 => ['position' => 1001, 'exchange' => Exchange::DRIVER_BITGET_FUTURES]] as $id => $market) {
            $identity = [
                'exchange' => $market['exchange'], 'symbol' => 'BTCUSDT',
                'market_type' => 'futures', 'mode' => 'testnet',
            ];
            $price = SymbolPrice::query()->where($identity)->firstOrFail();
            $this->isolation->recordCollectedMarketPrice(
                $run['run_id'], $id, $market['position'], $identity, $price
            );
        }

        $this->assertSame(2, $this->dispatcher->dispatch($run['run_id']));
        return $run;
    }

    private function mutateFirstStoredJob(string $queue, callable $change): void
    {
        $row = $this->table('jobs')->where('queue', $queue)->orderBy('id')->first();
        $this->assertNotNull($row);
        $payload = json_decode($row->payload, true, 512, JSON_THROW_ON_ERROR);
        $payload = $change($payload);
        $this->table('jobs')->where('id', $row->id)->update([
            'payload' => json_encode($payload, JSON_THROW_ON_ERROR),
        ]);
    }

    private function assertFirstReservedJobRejected(string $queue): void
    {
        $reserved = $this->queues->connection('database')->pop($queue);
        $this->assertNotNull($reserved);
        $this->assertRejected(fn () => Event::dispatch(new JobProcessing('database', $reserved)));
        $this->assertSame(0, $this->table('bot_positions')->whereNotNull('close_source')->count());
        $this->assertSame(0, $this->table('bot_order_executions')->count());
        Http::assertNothingSent();
    }

    private function assertRejected(callable $operation): void
    {
        try {
            $operation();
            $this->fail('The isolated queue accepted an unauthorized job.');
        } catch (DomainException) {
            $this->addToAssertionCount(1);
        }
    }

    private function jobs(string $queue): array
    {
        return $this->table('jobs')->where('queue', $queue)->orderBy('id')->get()->all();
    }

    private function table(string $name)
    {
        return app(DatabaseManager::class)->connection(self::CONNECTION)->table($name);
    }
}
