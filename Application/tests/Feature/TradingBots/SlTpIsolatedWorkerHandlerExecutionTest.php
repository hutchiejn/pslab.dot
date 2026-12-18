<?php

namespace Tests\Feature\TradingBots;

use App\Jobs\ProcessSymbolBotsJob;
use App\Models\Exchange;
use App\Models\SymbolPrice;
use App\Services\Exchanges\Binance\Adapters\BinanceFuturesAdapter;
use App\Services\Exchanges\ExchangeManager;
use App\Services\TradingBots\BotMarketPriceService;
use App\Services\TradingBots\BotOrderExecutionService;
use App\Services\TradingBots\BotSlTpService;
use App\Models\Bot;
use App\Models\BotPosition;
use App\Services\TradingBots\SlTpExecutionIsolation;
use App\Services\TradingBots\SlTpIsolatedEvaluationDispatch;
use App\Services\TradingBots\SlTpIsolatedQueuePayloadBuilder;
use App\Services\TradingBots\SlTpIsolatedMarketScope;
use DateTimeImmutable;
use DomainException;
use Illuminate\Cache\CacheManager;
use Illuminate\Contracts\Queue\Factory as QueueFactory;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Queue\Worker;
use Illuminate\Queue\WorkerOptions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Mockery;
use Tests\TestCase;

/**
 * Exercises a real Laravel queued handler after database dispatch and worker
 * authorization. The final order-execution service is mocked to ensure no
 * real exchange order requests or financial mutations are performed.
 */
class SlTpIsolatedWorkerHandlerExecutionTest extends TestCase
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
            $table->boolean('sl_tp_active')->default(false);
            $table->string('stop_loss_type')->nullable();
            $table->decimal('stop_loss_value', 18, 8)->nullable();
            $table->string('take_profit_type')->nullable();
            $table->decimal('take_profit_value', 18, 8)->nullable();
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
            $table->string('type')->nullable();
            $table->string('side')->nullable();
            $table->decimal('contracts', 24, 8)->nullable();
            $table->decimal('price_entry', 24, 8)->nullable();
            $table->json('sl_tp_config')->nullable();
            $table->json('native_protection')->nullable();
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
            'sl_tp_active' => true, 'stop_loss_type' => 'percentage',
            'stop_loss_value' => '0.01000000', 'take_profit_type' => null,
            'take_profit_value' => null,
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
                'type' => 'long', 'side' => 'buy',
                'price_entry' => $targetId === 9 ? '81009.05555556' : '80932.33088235',
                'contracts' => $targetId === 9 ? '0.00450000' : '0.00680000',
                'sl_tp_config' => null, 'native_protection' => null,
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
        $prices = new BotMarketPriceService($exchangeManager);
        app()->instance(BotMarketPriceService::class, $prices);
        $scope = new SlTpIsolatedMarketScope(
            $this->isolation,
            $prices,
            $exchangeManager
        );
        $this->dispatcher = new SlTpIsolatedEvaluationDispatch(
            $this->isolation, $scope, $this->queues
        );
        // The queued handler resolves scope from Laravel's container, unlike
        // direct dispatcher tests. Bind the exact same safe mock endpoint scope.
        app()->instance(SlTpIsolatedMarketScope::class, $scope);
    }

    protected function tearDown(): void
    {
        app(CacheManager::class)->forgetDriver('database');
        // Prevent the next test from inheriting this fixture's queue driver.
        app()->forgetInstance('queue');
        app()->forgetInstance(SlTpIsolatedMarketScope::class);
        app()->forgetInstance(SlTpIsolatedEvaluationDispatch::class);
        app()->forgetInstance(BotMarketPriceService::class);
        app(DatabaseManager::class)->purge(self::CONNECTION);
        parent::tearDown();
    }

    /**
     * The actual production command entry point, database queue, Laravel worker,
     * and multi-target selection are exercised exclusively inside this test's
     * isolated in-memory SQLite database. No scheduler daemon is started, and
     * the price/SLTP/order side-effect boundaries are mocked.
     */
    public function test_normal_sl_tp_command_dispatches_two_independent_target_jobs_for_real_worker_processing(): void
    {
        $this->assertSame('sqlite', app(DatabaseManager::class)->connection()->getDriverName());
        $this->assertSame(0, $this->table('jobs')->count());

        $reconciled = [];
        $orders = Mockery::mock(BotOrderExecutionService::class);
        $orders->shouldReceive('reconcileAuthoritativeOpenPosition')->twice()
            ->andReturnUsing(function (Bot $bot, int $positionId) use (&$reconciled): array {
                $reconciled[$bot->executionTargetId()] = $positionId;
                return ['status' => 'open'];
            });
        $orders->shouldNotReceive('execute');
        app()->instance(BotOrderExecutionService::class, $orders);

        $evaluated = [];
        $slTp = Mockery::mock(BotSlTpService::class);
        $slTp->shouldReceive('hasEffectiveConfiguration')->twice()->andReturn(true);
        $slTp->shouldReceive('evaluateSlTpWithPrice')->twice()
            ->andReturnUsing(function (Bot $bot, float $price) use (&$evaluated): bool {
                $evaluated[$bot->executionTargetId()] = $price;
                return false; // No mock may authorize an exchange CLOSE.
            });
        app()->instance(BotSlTpService::class, $slTp);

        // No Artisan schedule:run, schedule:work or app-wide worker invocation.
        // The command sees ONLY the synthetic two-target SQLite fixture.
        $this->assertSame(0, Artisan::call('bots:queue-sl-tp'));
        $this->assertSame(2, $this->table('jobs')->where('queue', 'default')->count());
        $this->assertSame(0, $this->table('jobs')->where('queue', 'bot-copy')->count());

        $worker = $this->testWorker();
        foreach ([9, 10] as $_) {
            $reserved = $this->queues->connection('database')->pop('default');
            $this->assertNotNull($reserved);
            $worker->process('database', $reserved, $this->retryWorkerOptions());
        }

        $this->assertEqualsCanonicalizing([9 => 901, 10 => 1001], $reconciled);
        $this->assertEqualsCanonicalizing([9 => 83000.0, 10 => 83000.0], $evaluated);
        $this->assertSame(0, $this->table('jobs')->count());
        $this->assertSame(0, $this->table('bot_order_executions')->count());
        $this->assertSame(0, $this->table('bot_positions')->whereNotNull('close_source')->count());
        Http::assertNothingSent();
    }

    /**
     * Uses the ACTUAL BotSlTpService 0.01% price formula and real Laravel
     * normal command -> DB queue -> Worker handler, but mocks the exchange
     * CLOSE service. It never runs against the application database.
     */
    public function test_normal_worker_routes_exact_0_01_percent_stop_loss_for_existing_position_ids_without_trading(): void
    {
        $this->assertSame('sqlite', app(DatabaseManager::class)->connection()->getDriverName());
        $this->table('bot_positions')->where('id', 901)->update(['id' => 97]);
        $this->table('bot_positions')->where('id', 1001)->update(['id' => 98]);
        $this->table('symbol_prices')->where('id', 9)->update(['current_price' => '81000.00000000']);
        $this->table('symbol_prices')->where('id', 10)->update(['current_price' => '83000.00000000']);

        $reconciled = [];
        $events = [];
        $orders = Mockery::mock(BotOrderExecutionService::class);
        $orders->shouldReceive('reconcileAuthoritativeOpenPosition')->twice()
            ->andReturnUsing(function (Bot $bot, int $positionId) use (&$reconciled): array {
                $reconciled[$bot->executionTargetId()] = $positionId;
                return ['status' => 'open'];
            });
        $orders->shouldReceive('execute')->once()
            ->andReturnUsing(function (Bot $bot, object $event) use (&$events): array {
                $events[] = [
                    'bot_id' => (int) $bot->getKey(),
                    'target_id' => (int) $bot->executionTargetId(),
                    'action' => $event->action,
                    'expected_position_id' => $event->expected_position_id,
                    'reason' => $event->close_reason,
                    'propagate_to_children' => $event->propagate_to_children,
                    'reference' => $event->order_execution_reference,
                ];
                // PENDING is not a confirmed exchange CLOSE.
                return ['status' => 'pending'];
            });
        app()->instance(BotOrderExecutionService::class, $orders);
        app()->instance(BotSlTpService::class, new BotSlTpService(app(ExchangeManager::class), $orders));

        $this->assertSame(0, Artisan::call('bots:queue-sl-tp'));
        $this->assertSame(2, $this->table('jobs')->where('queue', 'default')->count());
        $worker = $this->testWorker();
        foreach ([9, 10] as $_) {
            $job = $this->queues->connection('database')->pop('default');
            $this->assertNotNull($job);
            $worker->process('database', $job, $this->retryWorkerOptions());
        }

        $this->assertEqualsCanonicalizing([9 => 97, 10 => 98], $reconciled);
        $this->assertSame([[
            'bot_id' => 7,
            'target_id' => 9,
            'action' => 'close',
            'expected_position_id' => 97,
            'reason' => 'stop_loss',
            'propagate_to_children' => false,
            'reference' => 'system-sltp:position:97:stop_loss',
        ]], $events);
        $this->assertSame(0, $this->table('bot_order_executions')->count());
        $this->assertSame(0, $this->table('bot_positions')->whereNotNull('close_source')->count());
        $this->assertSame(0, $this->table('jobs')->count());
        Http::assertNothingSent();
    }


    /**
     * Verify the production price calculator against both real position entry
     * amounts and the intentionally enabled 10 USDT fixed-profit TP. The
     * position IDs and prices are test SQLite fixtures, never DEMO orders.
     */
    public function test_existing_positions_have_correct_0_01_percent_sl_and_10_usdt_tp_prices(): void
    {
        $this->table('bots')->where('id', 7)->update([
            'take_profit_type' => 'fixed_usdt',
            'take_profit_value' => '10.00000000',
        ]);
        $bot = Bot::findOrFail(7);
        $service = new BotSlTpService(app(ExchangeManager::class));
        $expected = [
            901 => ['sl' => 81000.95465, 'tp' => 83231.27777778],
            1001 => ['sl' => 80924.23764926, 'tp' => 82402.91911764],
        ];
        foreach ($expected as $id => $prices) {
            $position = BotPosition::findOrFail($id);
            $this->assertEqualsWithDelta($prices['sl'], $service->calculateSlTriggerPrice($bot, $position), 0.00000002);
            $this->assertEqualsWithDelta($prices['tp'], $service->calculateTpTriggerPrice($bot, $position), 0.00000002);
        }
        Http::assertNothingSent();
        $this->assertSame(0, $this->table('jobs')->count());
        $this->assertSame(0, $this->table('bot_order_executions')->count());
    }

    /**
     * At the operator's last observed prices, Bitget alone has crossed the
     * fixed 10 USDT TP. Exercise the real normal queue/worker on SQLite with
     * the final exchange CLOSE mocked; no external HTTP or order execution.
     */
    public function test_normal_worker_routes_only_bitget_fixed_10_usdt_tp_without_trading(): void
    {
        $this->assertSame('sqlite', app(DatabaseManager::class)->connection()->getDriverName());
        $this->table('bots')->where('id', 7)->update([
            'take_profit_type' => 'fixed_usdt',
            'take_profit_value' => '10.00000000',
        ]);
        $this->table('bot_positions')->where('id', 901)->update(['id' => 97]);
        $this->table('bot_positions')->where('id', 1001)->update(['id' => 98]);
        $this->table('symbol_prices')->where('id', 9)->update(['current_price' => '82790.30000000']);
        $this->table('symbol_prices')->where('id', 10)->update(['current_price' => '82738.40000000']);

        $reconciled = [];
        $events = [];
        $orders = Mockery::mock(BotOrderExecutionService::class);
        $orders->shouldReceive('reconcileAuthoritativeOpenPosition')->twice()
            ->andReturnUsing(function (Bot $bot, int $positionId) use (&$reconciled): array {
                $reconciled[$bot->executionTargetId()] = $positionId;
                return ['status' => 'open'];
            });
        $orders->shouldReceive('execute')->once()
            ->andReturnUsing(function (Bot $bot, object $event) use (&$events): array {
                $events[] = [
                    'bot_id' => (int) $bot->getKey(),
                    'target_id' => (int) $bot->executionTargetId(),
                    'action' => $event->action,
                    'expected_position_id' => $event->expected_position_id,
                    'reason' => $event->close_reason,
                    'propagate_to_children' => $event->propagate_to_children,
                    'reference' => $event->order_execution_reference,
                ];
                return ['status' => 'pending'];
            });
        app()->instance(BotOrderExecutionService::class, $orders);
        app()->instance(BotSlTpService::class, new BotSlTpService(app(ExchangeManager::class), $orders));

        $this->assertSame(0, Artisan::call('bots:queue-sl-tp'));
        $this->assertSame(2, $this->table('jobs')->where('queue', 'default')->count());
        $worker = $this->testWorker();
        foreach ([9, 10] as $_) {
            $job = $this->queues->connection('database')->pop('default');
            $this->assertNotNull($job);
            $worker->process('database', $job, $this->retryWorkerOptions());
        }

        $this->assertEqualsCanonicalizing([9 => 97, 10 => 98], $reconciled);
        $this->assertSame([[
            'bot_id' => 7,
            'target_id' => 10,
            'action' => 'close',
            'expected_position_id' => 98,
            'reason' => 'take_profit',
            'propagate_to_children' => false,
            'reference' => 'system-sltp:position:98:take_profit',
        ]], $events);
        $this->assertSame(0, $this->table('bot_order_executions')->count());
        $this->assertSame(0, $this->table('bot_positions')->whereNotNull('close_source')->count());
        $this->assertSame(0, $this->table('jobs')->count());
        Http::assertNothingSent();
    }

    /**
     * Safe end-to-end scoped command flow:
     * prices:collect --isolation-run -> bots:queue-sl-tp --isolation-run ->
     * signed database jobs -> Laravel Worker::process -> position-bound
     * PREPARATION intents. The mocked order service never submits a CLOSE.
     * This is NOT proof of a real exchange CLOSE/reconciliation.
     */
    public function test_scoped_price_and_sl_tp_commands_prepare_independent_close_intents_without_exchange_orders(): void
    {
        $this->assertSame('sqlite', app(DatabaseManager::class)->connection()->getDriverName());
        $run = $this->isolation->startRun();

        // The command's network boundary is mocked. The real market scope,
        // collected-price authority and current-position checks still execute.
        $prices = Mockery::mock(BotMarketPriceService::class);
        $prices->shouldReceive('refreshCache')->twice()
            ->andReturnUsing(function (Bot $bot): SymbolPrice {
                $price = SymbolPrice::query()
                    ->whereKey($bot->executionTargetId())
                    ->firstOrFail();
                $price->current_price_updated_at = now();
                $price->save();
                return $price;
            });
        app()->instance(BotMarketPriceService::class, $prices);
        app()->instance(SlTpIsolatedEvaluationDispatch::class, $this->dispatcher);

        $this->assertSame(0, Artisan::call('prices:collect', [
            '--isolation-run' => $run['run_id'],
        ]));
        $this->assertStringContainsString('Collected 2 isolated', Artisan::output());

        $this->assertSame(0, Artisan::call('bots:queue-sl-tp', [
            '--isolation-run' => $run['run_id'],
        ]));
        $this->assertStringContainsString('Dispatched 2 authenticated', Artisan::output());
        $this->assertSame(2, $this->table('jobs')->where('queue', $run['queue'])->count());
        $this->assertSame(0, $this->table('jobs')->where('queue', 'default')->count());

        $reasons = [901 => 'stop_loss', 1001 => 'take_profit'];
        $slTp = Mockery::mock(BotSlTpService::class);
        $slTp->shouldReceive('resolveIsolatedCloseReasonForPrice')->twice()
            ->andReturnUsing(function (Bot $bot, BotPosition $position, float $price) use ($reasons): string {
                $this->assertSame(7, (int) $bot->id);
                $this->assertSame(83000.0, $price);
                $this->assertContains((int) $position->id, [901, 1001]);
                return $reasons[(int) $position->id];
            });
        app()->instance(BotSlTpService::class, $slTp);

        $intents = [];
        $orders = Mockery::mock(BotOrderExecutionService::class);
        $orders->shouldReceive('execute')->twice()
            ->andReturnUsing(function (Bot $bot, object $event) use (&$intents): array {
                $targetId = $bot->executionTargetId();
                $this->assertSame('close', $event->action);
                $this->assertFalse($event->propagate_to_children);
                $this->assertSame(BotPosition::CLOSE_SOURCE_BOT_SIGNAL, $event->source);
                $this->assertNotEmpty($event->sl_tp_execution_isolation['envelope'] ?? null);
                $intents[$targetId] = [
                    'position_id' => $event->expected_position_id,
                    'reason' => $event->close_reason,
                    'reference' => $event->order_execution_reference,
                ];
                // Contract required by preparation: pending, never success.
                return [
                    'status' => 'pending',
                    'execution_key' => 'mock-prepared-' . $event->expected_position_id,
                    'client_order_id' => 'mock-client-' . $event->expected_position_id,
                ];
            });
        app()->instance(BotOrderExecutionService::class, $orders);

        $worker = $this->testWorker();
        foreach ([9, 10] as $_) {
            $reserved = $this->queues->connection('database')->pop($run['queue']);
            $this->assertNotNull($reserved);
            $worker->process('database', $reserved, $this->retryWorkerOptions());
        }

        $this->assertEqualsCanonicalizing([
            9 => [
                'position_id' => 901,
                'reason' => 'stop_loss',
                'reference' => 'system-sltp:position:901:stop_loss',
            ],
            10 => [
                'position_id' => 1001,
                'reason' => 'take_profit',
                'reference' => 'system-sltp:position:1001:take_profit',
            ],
        ], $intents);
        $this->assertSame(0, $this->table('jobs')->count());
        $this->assertSame(0, $this->table('bot_order_executions')->count());
        $this->assertSame(0, $this->table('bot_positions')->whereNotNull('close_source')->count());
        Http::assertNothingSent();
    }

    public function test_authenticated_binance_and_bitget_handlers_execute_without_a_trigger(): void
    {
        $run = $this->dispatchRealEvaluation();
        $slTp = Mockery::mock(BotSlTpService::class);
        $slTp->shouldReceive('resolveIsolatedCloseReasonForPrice')
            ->twice()
            ->withArgs(fn (Bot $bot, BotPosition $position, float $price): bool =>
                (int) $bot->id === 7
                && in_array((int) $position->id, [901, 1001], true)
                && $price === 83000.0)
            ->andReturn(null);
        app()->instance(BotSlTpService::class, $slTp);
        $orders = Mockery::mock(BotOrderExecutionService::class);
        $orders->shouldNotReceive('execute');
        app()->instance(BotOrderExecutionService::class, $orders);

        foreach ([9, 10] as $targetId) {
            $reserved = $this->reserveAuthorized($run['queue']);
            // This is Laravel's real CallQueuedHandler@call path, not an
            // invocation of the handler's method from the test.
            $reserved->fire();
        }

        $this->assertSame(0, $this->table('jobs')->where('queue', $run['queue'])->count());
        $this->assertSame(0, $this->table('bot_order_executions')->count());
        $this->assertSame(0, $this->table('bot_positions')->whereNotNull('close_source')->count());
        $this->assertSame(SlTpExecutionIsolation::STATE_ACTIVE, $this->isolation->runStatus($run['run_id'])['state']);
        Http::assertNothingSent();
    }

    public function test_authenticated_trigger_reaches_preparation_only_order_boundary(): void
    {
        $run = $this->dispatchRealEvaluation();
        $slTp = Mockery::mock(BotSlTpService::class);
        $slTp->shouldReceive('resolveIsolatedCloseReasonForPrice')->once()
            ->withArgs(fn (Bot $bot, BotPosition $position, float $price): bool =>
                (int) $bot->id === 7 && (int) $position->id === 901 && $price === 83000.0)
            ->andReturn('take_profit');
        app()->instance(BotSlTpService::class, $slTp);

        // Mock the last execution boundary, NOT the dispatcher, worker event,
        // serialized job, actual handler, scope checks or preparation service.
        $orders = Mockery::mock(BotOrderExecutionService::class);
        $orders->shouldReceive('execute')->once()
            ->withArgs(function (Bot $bot, object $event): bool {
                $this->assertSame(7, (int) $bot->id);
                $this->assertSame(9, (int) $bot->executionTargetId());
                $this->assertSame('close', $event->action);
                $this->assertSame('take_profit', $event->close_reason);
                $this->assertSame(901, $event->expected_position_id);
                $this->assertFalse($event->propagate_to_children);
                $this->assertIsArray($event->sl_tp_execution_isolation);
                $this->assertNotEmpty($event->sl_tp_execution_isolation['envelope']);
                return true;
            })
            ->andReturn([
                'status' => 'pending',
                'execution_key' => 'mock-prepared-901',
                'client_order_id' => 'mock-client-901',
            ]);
        app()->instance(BotOrderExecutionService::class, $orders);

        $this->reserveAuthorized($run['queue'])->fire();

        $this->assertSame(0, $this->table('bot_order_executions')->count());
        $this->assertSame(0, $this->table('bot_positions')->whereNotNull('close_source')->count());
        Http::assertNothingSent();
    }

    public function test_duplicate_delivery_keeps_identical_position_bound_execution_reference(): void
    {
        $run = $this->dispatchRealEvaluation();
        $firstRow = $this->table('jobs')->where('queue', $run['queue'])->orderBy('id')->first();
        $this->assertNotNull($firstRow);
        // Model a duplicate reservation carrying the exact originally signed
        // command. Guarding this replay is the durable order service's job.
        $this->queues->connection('database')->pushRaw($firstRow->payload, $run['queue']);

        $slTp = Mockery::mock(BotSlTpService::class);
        $slTp->shouldReceive('resolveIsolatedCloseReasonForPrice')->times(3)
            ->andReturnUsing(fn (Bot $bot, BotPosition $position, float $price): ?string =>
                (int) $position->id === 901 ? 'take_profit' : null);
        app()->instance(BotSlTpService::class, $slTp);
        $requests = [];
        $orders = Mockery::mock(BotOrderExecutionService::class);
        $orders->shouldReceive('execute')->twice()
            ->andReturnUsing(function (Bot $bot, object $event) use (&$requests): array {
                $requests[] = [
                    'bot_id' => (int) $bot->id,
                    'target_id' => $bot->executionTargetId(),
                    'position_id' => $event->expected_position_id,
                    'reference' => $event->order_execution_reference,
                    'envelope' => $event->sl_tp_execution_isolation['envelope'] ?? null,
                ];
                return [
                    'status' => 'pending',
                    'execution_key' => 'mock-prepared-901',
                    'client_order_id' => 'mock-client-901',
                ];
            });
        app()->instance(BotOrderExecutionService::class, $orders);

        foreach ([1, 2, 3] as $_) {
            $this->reserveAuthorized($run['queue'])->fire();
        }

        $this->assertCount(2, $requests);
        $this->assertSame($requests[0], $requests[1],
            'A duplicate must preserve its original durable idempotency reference.');
        $this->assertSame(9, $requests[0]['target_id']);
        $this->assertSame(901, $requests[0]['position_id']);
        $this->assertSame('system-sltp:position:901:take_profit', $requests[0]['reference']);
        $this->assertSame(0, $this->table('bot_order_executions')->count());
        Http::assertNothingSent();
    }

    public function test_revoked_run_rejects_reserved_job_before_handler(): void
    {
        $run = $this->dispatchRealEvaluation();
        $slTp = Mockery::mock(BotSlTpService::class);
        $slTp->shouldNotReceive('resolveIsolatedCloseReasonForPrice');
        app()->instance(BotSlTpService::class, $slTp);
        $orders = Mockery::mock(BotOrderExecutionService::class);
        $orders->shouldNotReceive('execute');
        app()->instance(BotOrderExecutionService::class, $orders);

        $this->assertSame(SlTpExecutionIsolation::STATE_REVOKED,
            $this->isolation->stopRun($run['run_id'])['state']);

        $reserved = $this->queues->connection('database')->pop($run['queue']);
        $this->assertNotNull($reserved);
        $this->assertDomainRejected(fn () => Event::dispatch(new JobProcessing('database', $reserved)));
        $this->assertSame(2, $this->table('jobs')->where('queue', $run['queue'])->count());
        $this->assertSame(0, $this->table('bot_order_executions')->count());
        Http::assertNothingSent();
    }

    public function test_revocation_between_worker_gate_and_handler_is_rejected_again(): void
    {
        $run = $this->dispatchRealEvaluation();
        $slTp = Mockery::mock(BotSlTpService::class);
        $slTp->shouldNotReceive('resolveIsolatedCloseReasonForPrice');
        app()->instance(BotSlTpService::class, $slTp);
        $orders = Mockery::mock(BotOrderExecutionService::class);
        $orders->shouldNotReceive('execute');
        app()->instance(BotOrderExecutionService::class, $orders);

        // Authorization was valid when the worker reserved the job.
        $reserved = $this->reserveAuthorized($run['queue']);
        // A concurrent operator stops the run before Laravel calls handle().
        $this->assertSame(SlTpExecutionIsolation::STATE_REVOKED,
            $this->isolation->stopRun($run['run_id'])['state']);

        // Handler must independently recheck live run authority, even though
        // the earlier JobProcessing event already accepted this reservation.
        $this->assertDomainRejected(fn () => $reserved->fire());
        $this->assertSame(2, $this->table('jobs')->where('queue', $run['queue'])->count());
        $this->assertSame(0, $this->table('bot_order_executions')->count());
        Http::assertNothingSent();
    }

    public function test_handler_failure_preserves_claim_and_queued_job_for_worker_retry(): void
    {
        $run = $this->dispatchRealEvaluation();
        $slTp = Mockery::mock(BotSlTpService::class);
        $slTp->shouldReceive('resolveIsolatedCloseReasonForPrice')->once()
            ->andThrow(new DomainException('Synthetic isolated handler failure'));
        app()->instance(BotSlTpService::class, $slTp);
        $orders = Mockery::mock(BotOrderExecutionService::class);
        $orders->shouldNotReceive('execute');
        app()->instance(BotOrderExecutionService::class, $orders);

        $reserved = $this->reserveAuthorized($run['queue']);
        $this->assertDomainRejected(fn () => $reserved->fire());

        // Manually firing a reserved job does not run Laravel's Worker retry
        // timer: this asserts the database job was not deleted and the run and
        // claims have NOT been reset. Retry scheduling is outside this test.
        $this->assertSame(2, $this->table('jobs')->where('queue', $run['queue'])->count());
        $this->assertSame(SlTpExecutionIsolation::STATE_ACTIVE,
            $this->isolation->runStatus($run['run_id'])['state']);
        $this->assertSame(0, $this->table('bot_order_executions')->count());
        $this->assertSame(0, $this->table('bot_positions')->whereNotNull('close_source')->count());
        Http::assertNothingSent();
    }

    /**
     * Laravel Worker::process (not a manually-fired handler) must release a
     * failed evaluation for retry while keeping the exclusive position claim.
     * All exchange and order-execution side effects remain mocked/blocked.
     */
    public function test_worker_retry_exception_requeues_without_releasing_claim(): void
    {
        $run = $this->dispatchRealEvaluation();
        $this->retainOnlyFirstQueuedEvaluation($run['queue']);

        $slTp = Mockery::mock(BotSlTpService::class);
        $slTp->shouldReceive('resolveIsolatedCloseReasonForPrice')->once()
            ->andThrow(new DomainException('Synthetic exception before order preparation'));
        app()->instance(BotSlTpService::class, $slTp);
        $orders = Mockery::mock(BotOrderExecutionService::class);
        $orders->shouldNotReceive('execute');
        app()->instance(BotOrderExecutionService::class, $orders);

        $before = $this->table('jobs')->where('queue', $run['queue'])->first();
        $this->assertNotNull($before);
        $this->assertDomainRejected(fn () => $this->testWorker()->process(
            'database', $this->queues->connection('database')->pop($run['queue']),
            $this->retryWorkerOptions()
        ));

        $after = $this->table('jobs')->where('queue', $run['queue'])->first();
        $this->assertNotNull($after, 'Laravel must retain a retryable job after a handler exception.');
        $this->assertSame($before->payload, $after->payload,
            'A retry must preserve the original signed serialized job bytes.');
        $this->assertSame(1, (int) $after->attempts);
        $this->assertNull($after->reserved_at);
        $this->assertNotNull($this->positionClaim(9, 901));
        $this->assertSame(SlTpExecutionIsolation::STATE_ACTIVE,
            $this->isolation->runStatus($run['run_id'])['state']);
        $this->assertSame(0, $this->table('bot_order_executions')->count());
        $this->assertSame(0, $this->table('bot_positions')->whereNotNull('close_source')->count());
        Http::assertNothingSent();
    }

    /** A retried handler carries the same close intent identity, not a new order. */
    public function test_worker_retry_success_preserves_exact_close_reference(): void
    {
        $run = $this->dispatchRealEvaluation();
        $this->retainOnlyFirstQueuedEvaluation($run['queue']);

        $slTp = Mockery::mock(BotSlTpService::class);
        $slTp->shouldReceive('resolveIsolatedCloseReasonForPrice')->twice()
            ->andReturn('take_profit');
        app()->instance(BotSlTpService::class, $slTp);

        $seen = [];
        $orders = Mockery::mock(BotOrderExecutionService::class);
        $orders->shouldReceive('execute')->twice()->andReturnUsing(
            function (Bot $bot, object $event) use (&$seen): array {
                $seen[] = [
                    'bot_id' => (int) $bot->id,
                    'target_id' => $bot->executionTargetId(),
                    'position_id' => $event->expected_position_id,
                    'reference' => $event->order_execution_reference,
                    'envelope' => $event->sl_tp_execution_isolation['envelope'] ?? null,
                ];
                if (count($seen) === 1) {
                    throw new DomainException('Simulated temporary preparation failure');
                }
                return [
                    'status' => 'pending',
                    'execution_key' => 'mock-prepared-901',
                    'client_order_id' => 'mock-client-901',
                ];
            }
        );
        app()->instance(BotOrderExecutionService::class, $orders);

        $worker = $this->testWorker();
        $options = $this->retryWorkerOptions();
        $this->assertDomainRejected(fn () => $worker->process(
            'database', $this->queues->connection('database')->pop($run['queue']), $options
        ));
        $this->assertNotNull($this->table('jobs')->where('queue', $run['queue'])->first());
        $worker->process('database', $this->queues->connection('database')->pop($run['queue']), $options);

        $this->assertCount(2, $seen);
        $this->assertSame($seen[0], $seen[1]);
        $this->assertSame('system-sltp:position:901:take_profit', $seen[1]['reference']);
        $this->assertSame(0, $this->table('jobs')->where('queue', $run['queue'])->count());
        $this->assertNotNull($this->positionClaim(9, 901));
        $this->assertSame(0, $this->table('bot_positions')->whereNotNull('close_source')->count());
        Http::assertNothingSent();
    }

    /** Simulates a killed process by leaving its database reservation behind. */
    public function test_worker_retry_stale_database_reservation_retains_signed_identity(): void
    {
        $run = $this->dispatchRealEvaluation();
        $this->retainOnlyFirstQueuedEvaluation($run['queue']);
        $connection = $this->queues->connection('database');
        $reserved = $connection->pop($run['queue']);
        $this->assertNotNull($reserved);
        $this->assertSame(1, (int) $reserved->attempts());
        $stored = $this->table('jobs')->where('queue', $run['queue'])->first();
        $this->assertNotNull($stored);
        $this->assertNotNull($stored->reserved_at);
        $this->assertNotNull($this->positionClaim(9, 901));

        // Simulate a stale DB reservation. This does NOT advance real wall
        // time, so it proves database retry mechanics but NOT that a 420s
        // delay can pass a 120s envelope TTL; the next test covers expiry.
        $this->table('jobs')->where('id', $stored->id)
            ->update(['reserved_at' => time() - 421]);

        $slTp = Mockery::mock(BotSlTpService::class);
        $slTp->shouldReceive('resolveIsolatedCloseReasonForPrice')->once()->andReturn(null);
        app()->instance(BotSlTpService::class, $slTp);
        $orders = Mockery::mock(BotOrderExecutionService::class);
        $orders->shouldNotReceive('execute');
        app()->instance(BotOrderExecutionService::class, $orders);

        $retried = $connection->pop($run['queue']);
        $this->assertNotNull($retried);
        $this->assertSame(2, (int) $retried->attempts());
        $this->assertSame($reserved->getRawBody(), $retried->getRawBody());
        $this->testWorker()->process('database', $retried, $this->retryWorkerOptions());

        $this->assertSame(0, $this->table('jobs')->where('queue', $run['queue'])->count());
        $this->assertNotNull($this->positionClaim(9, 901));
        $this->assertSame(0, $this->table('bot_order_executions')->count());
        Http::assertNothingSent();
    }

    /** Signed but time-expired work cannot reach the handler or clear a claim. */
    public function test_worker_retry_expired_envelope_is_rejected_without_trading(): void
    {
        $run = $this->dispatchRealEvaluation();
        $this->table('jobs')->where('queue', $run['queue'])->delete();

        $identity = [
            'exchange' => Exchange::DRIVER_BINANCE_FUTURES,
            'symbol' => 'BTCUSDT', 'market_type' => 'futures', 'mode' => 'testnet',
        ];
        $authority = $this->isolation->issueEnvelope(
            $run['run_id'], ProcessSymbolBotsJob::class,
            [9 => 901], [9 => $identity],
            new DateTimeImmutable('-3 minutes')
        );
        $metadata = [
            'run_id' => $run['run_id'],
            'queue' => $run['queue'],
            'job_class' => ProcessSymbolBotsJob::class,
            'expected_position_ids' => [9 => 901],
            'envelope' => $authority['envelope'],
        ];
        $job = new ProcessSymbolBotsJob(
            Exchange::DRIVER_BINANCE_FUTURES, 'BTCUSDT', [7], [9], $metadata
        );
        $job->onConnection('database')->onQueue($run['queue']);
        $payload = app(SlTpIsolatedQueuePayloadBuilder::class)
            ->buildEvaluationPayload($job, $run['queue'], $metadata);
        $this->queues->connection('database')->pushRaw($payload, $run['queue']);

        $slTp = Mockery::mock(BotSlTpService::class);
        $slTp->shouldNotReceive('resolveIsolatedCloseReasonForPrice');
        app()->instance(BotSlTpService::class, $slTp);
        $orders = Mockery::mock(BotOrderExecutionService::class);
        $orders->shouldNotReceive('execute');
        app()->instance(BotOrderExecutionService::class, $orders);

        $this->assertDomainRejected(fn () => $this->testWorker()->process(
            'database', $this->queues->connection('database')->pop($run['queue']),
            $this->retryWorkerOptions()
        ));
        $this->assertSame(1, $this->table('jobs')->where('queue', $run['queue'])->count());
        $this->assertNotNull($this->positionClaim(9, 901));
        $this->assertSame(0, $this->table('bot_order_executions')->count());
        $this->assertSame(0, $this->table('bot_positions')->whereNotNull('close_source')->count());
        Http::assertNothingSent();
    }

    /** A revoked run stays revoked even when Laravel releases and retries. */
    public function test_worker_retry_revocation_blocks_previously_released_job(): void
    {
        $run = $this->dispatchRealEvaluation();
        $this->retainOnlyFirstQueuedEvaluation($run['queue']);

        $slTp = Mockery::mock(BotSlTpService::class);
        $slTp->shouldReceive('resolveIsolatedCloseReasonForPrice')->once()
            ->andThrow(new DomainException('Temporary handler exception'));
        app()->instance(BotSlTpService::class, $slTp);
        $orders = Mockery::mock(BotOrderExecutionService::class);
        $orders->shouldNotReceive('execute');
        app()->instance(BotOrderExecutionService::class, $orders);

        $worker = $this->testWorker();
        $options = $this->retryWorkerOptions();
        $this->assertDomainRejected(fn () => $worker->process(
            'database', $this->queues->connection('database')->pop($run['queue']), $options
        ));
        $this->assertSame(SlTpExecutionIsolation::STATE_REVOKED,
            $this->isolation->stopRun($run['run_id'])['state']);
        $this->assertDomainRejected(fn () => $worker->process(
            'database', $this->queues->connection('database')->pop($run['queue']), $options
        ));
        $this->assertNotNull($this->positionClaim(9, 901));
        $this->assertSame(0, $this->table('bot_order_executions')->count());
        $this->assertSame(SlTpExecutionIsolation::STATE_REVOKED,
            $this->isolation->runStatus($run['run_id'])['state']);
        Http::assertNothingSent();
    }

    private function retryWorkerOptions(): WorkerOptions
    {
        return new WorkerOptions(backoff: 0, maxTries: 3);
    }

    private function testWorker(): Worker
    {
        // Calls Laravel's real Worker::process(), including JobProcessing and
        // handler exception/release decisions. No daemon or background worker.
        return new Worker(
            $this->queues,
            app('events'),
            app(ExceptionHandler::class),
            static fn (): bool => false
        );
    }

    private function retainOnlyFirstQueuedEvaluation(string $queue): void
    {
        $first = $this->table('jobs')->where('queue', $queue)->orderBy('id')->first();
        $this->assertNotNull($first);
        $this->table('jobs')->where('queue', $queue)->where('id', '<>', $first->id)->delete();
    }

    private function positionClaim(int $targetId, int $positionId): mixed
    {
        return app(CacheManager::class)->store('database')->get(
            'sltp-isolation-position-claim:7:' . $targetId . ':' . $positionId
        );
    }

    /** Authenticated reservation must pass the registered worker event. */
    private function reserveAuthorized(string $queue): \Illuminate\Queue\Jobs\Job
    {
        $reserved = $this->queues->connection('database')->pop($queue);
        $this->assertNotNull($reserved);
        Event::dispatch(new JobProcessing('database', $reserved));
        return $reserved;
    }

    private function assertDomainRejected(callable $callback): void
    {
        try {
            $callback();
            $this->fail('An isolated invalid or failed job unexpectedly succeeded.');
        } catch (DomainException) {
            $this->addToAssertionCount(1);
        }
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

    private function table(string $name)
    {
        return app(DatabaseManager::class)->connection(self::CONNECTION)->table($name);
    }
}
