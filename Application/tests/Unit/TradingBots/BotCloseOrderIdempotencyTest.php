<?php

namespace Tests\Unit\TradingBots;

use App\Jobs\RetryBotSlTpProtectionCleanup;
use App\Jobs\SyncClosedBotPosition;
use App\Models\Bot;
use App\Models\BotHistory;
use App\Models\BotOrderExecution;
use App\Models\BotPosition;
use App\Models\BotWebhookEvent;
use App\Services\Exchanges\Contracts\ExchangeAdapter;
use App\Services\Exchanges\ExchangeManager;
use App\Services\TradingBots\BotCopyTradeExecutionService;
use App\Services\TradingBots\BotOrderExecutionService;
use App\Services\TradingBots\BotSettingsService;
use App\Services\TradingBots\BotSlTpService;
use Illuminate\Support\Facades\Queue;
use Mockery;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

class BotCloseOrderIdempotencyTest extends TestCase
{
    use UsesMinimalTradingBotSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootMinimalTradingBotSchema();
        Queue::fake();
    }

    public function test_webhook_close_creates_durable_execution_with_stable_client_order_id(): void
    {
        [$bot, $position, $event] = $this->webhookCloseBotPositionAndEvent('phase9b-stable-close');
        $clientOrderId = null;

        $adapter = $this->freshCloseAdapter(function (array $order) use (&$clientOrderId): array {
            $clientOrderId = (string) $order['client_order_id'];

            return [
                'ok' => true,
                'status' => 'fulfilled',
                'data' => [
                    'status' => 'FILLED',
                    'executedQty' => '0.02',
                    'avgPrice' => '50100',
                    'orderId' => 'phase9b-close-1',
                    'clientOrderId' => $clientOrderId,
                ],
            ];
        });

        $copy = Mockery::mock(BotCopyTradeExecutionService::class);
        $copy->shouldReceive('propagateToChildren')
            ->once()
            ->with(
                Mockery::type(Bot::class),
                'close',
                Mockery::on(fn (array $context): bool => !empty($context['close_execution_key']))
            );

        $slTp = $this->closeSlTpMock($bot, $position);
        $result = $this->serviceForAdapter($adapter, $copy, $slTp)->execute($bot, $this->eventObject($event));
        $execution = BotOrderExecution::query()->sole();
        $expectedKey = 'close:' . hash('sha256', 'webhook:' . $event->id . ':bot:' . $bot->id . ':leg:close');

        $this->assertSame('success', $result['status']);
        $this->assertSame($expectedKey, $execution->execution_key);
        $this->assertSame($clientOrderId, $execution->client_order_id);
        $this->assertSame('pslcl' . substr(hash('sha256', $expectedKey), 0, 27), $execution->client_order_id);
        $this->assertSame(BotOrderExecution::STATUS_COMPLETED, $execution->status);
        $this->assertSame($position->id, $execution->bot_position_id);
        $this->assertSame(BotPosition::CLOSE_STATUS_PENDING_SYNC, $position->fresh()->close_status);
        $this->assertSame($execution->client_order_id, $position->fresh()->close_client_order_id);
        $this->assertSame(1, BotHistory::query()->where('name', 'close_success')->count());
        Queue::assertPushed(SyncClosedBotPosition::class, 1);
    }

    public function test_submitted_close_retry_queries_same_client_id_and_finalizes_without_second_market_order(): void
    {
        [$bot, $position, $event] = $this->webhookCloseBotPositionAndEvent('phase9b-close-recovery');
        $execution = $this->seedCloseExecution($bot, $position, $event, BotOrderExecution::STATUS_SUBMITTED);

        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->shouldNotReceive('placeMarketOrder');
        $adapter->shouldReceive('queryOrder')
            ->once()
            ->with($bot->exchangeApiKey, $bot->symbol, $execution->client_order_id)
            ->andReturn([
                'ok' => true,
                'data' => [
                    'status' => 'FILLED',
                    'executedQty' => '0.02',
                    'avgPrice' => '50100',
                    'orderId' => 'phase9b-recovered-close',
                    'clientOrderId' => $execution->client_order_id,
                ],
            ]);

        $copy = Mockery::mock(BotCopyTradeExecutionService::class);
        $copy->shouldReceive('propagateToChildren')->once();
        $slTp = $this->closeSlTpMock($bot, $position);

        $result = $this->serviceForAdapter($adapter, $copy, $slTp)->execute($bot, $this->eventObject($event));

        $this->assertSame('success', $result['status']);
        $this->assertSame(BotOrderExecution::STATUS_COMPLETED, $execution->fresh()->status);
        $this->assertSame('phase9b-recovered-close', $execution->fresh()->exchange_order_id);
        $this->assertSame(BotPosition::CLOSE_STATUS_PENDING_SYNC, $position->fresh()->close_status);
        $this->assertSame(1, BotHistory::query()->where('name', 'close_success')->count());
        Queue::assertPushed(SyncClosedBotPosition::class, 1);
    }

    public function test_unknown_close_retry_remains_pending_and_never_submits_replacement_order(): void
    {
        [$bot, $position, $event] = $this->webhookCloseBotPositionAndEvent('phase9b-unknown-close');
        $execution = $this->seedCloseExecution($bot, $position, $event, BotOrderExecution::STATUS_UNKNOWN);
        $expectedAccountId = (int) $bot->exchangeApiKey->getKey();

        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->shouldNotReceive('placeMarketOrder');
        $adapter->shouldReceive('queryOrder')
            ->twice()
            ->withArgs(function ($account, string $symbol, string $clientOrderId) use (
                $expectedAccountId,
                $bot,
                $execution
            ): bool {
                return $account instanceof \App\Models\ExchangeApiKey
                    && (int) $account->getKey() === $expectedAccountId
                    && $symbol === $bot->symbol
                    && $clientOrderId === $execution->client_order_id;
            })
            ->andReturn([
                'ok' => true,
                'data' => [
                    'status' => 'NEW',
                    'executedQty' => '0',
                    'avgPrice' => '0',
                    'clientOrderId' => $execution->client_order_id,
                ],
            ]);

        $service = $this->serviceForAdapter($adapter);
        $first = $service->execute($bot, $this->eventObject($event));
        $second = $service->execute($bot->fresh(), $this->eventObject($event));

        $this->assertSame('pending', $first['status']);
        $this->assertSame('pending', $second['status']);
        $this->assertSame(BotOrderExecution::STATUS_UNKNOWN, $execution->fresh()->status);
        $this->assertSame(2, (int) $execution->fresh()->reconcile_attempts);
        $this->assertNull($position->fresh()->close_source);
        $this->assertSame(0, BotHistory::query()->where('name', 'close_success')->count());
        Queue::assertNothingPushed();
    }

    public function test_terminal_partial_close_stays_pending_and_never_submits_replacement_order(): void
    {
        [$bot, $position, $event] = $this->webhookCloseBotPositionAndEvent('phase9b-partial-close');
        $execution = $this->seedCloseExecution($bot, $position, $event, BotOrderExecution::STATUS_UNKNOWN);

        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->shouldNotReceive('placeMarketOrder');
        $adapter->shouldReceive('queryOrder')
            ->once()
            ->andReturn([
                'ok' => true,
                'data' => [
                    'status' => 'CANCELED',
                    'executedQty' => '0.01',
                    'avgPrice' => '50100',
                    'orderId' => 'phase9b-partial-close',
                    'clientOrderId' => $execution->client_order_id,
                ],
            ]);

        $result = $this->serviceForAdapter($adapter)->execute($bot, $this->eventObject($event));

        $this->assertSame('pending', $result['status']);
        $this->assertSame(BotOrderExecution::STATUS_UNKNOWN, $execution->fresh()->status);
        $this->assertStringContainsString('partial fill', strtolower((string) $execution->fresh()->status_message));
        $this->assertNull($position->fresh()->close_source);
        $this->assertSame(0, BotHistory::query()->where('name', 'close_success')->count());
        Queue::assertNothingPushed();
    }

    public function test_completed_webhook_close_retry_has_no_duplicate_local_or_downstream_side_effects(): void
    {
        [$bot, $position, $event] = $this->webhookCloseBotPositionAndEvent('phase9b-completed-close');

        $adapter = $this->freshCloseAdapter(fn (array $order): array => [
            'ok' => true,
            'status' => 'fulfilled',
            'data' => [
                'status' => 'FILLED',
                'executedQty' => '0.02',
                'avgPrice' => '50100',
                'orderId' => 'phase9b-complete-close',
                'clientOrderId' => $order['client_order_id'],
            ],
        ]);

        $copy = Mockery::mock(BotCopyTradeExecutionService::class);
        $copy->shouldReceive('propagateToChildren')->once();

        $slTp = $this->closeSlTpMock($bot, $position);
        $service = $this->serviceForAdapter($adapter, $copy, $slTp);

        $first = $service->execute($bot, $this->eventObject($event));
        $second = $service->execute($bot->fresh(), $this->eventObject($event));

        $this->assertSame('success', $first['status']);
        $this->assertSame('success', $second['status']);
        $this->assertSame(1, BotOrderExecution::query()->count());
        $this->assertSame(1, BotHistory::query()->where('name', 'close_success')->count());
        $this->assertSame(BotPosition::CLOSE_STATUS_PENDING_SYNC, $position->fresh()->close_status);
        Queue::assertPushed(SyncClosedBotPosition::class, 1);
    }

    public function test_close_cleanup_failure_queues_unique_recovery_without_duplicate_close(): void
    {
        [$bot, $position, $event] = $this->webhookCloseBotPositionAndEvent('phase13-sltp-cleanup-recovery');
        $position->setAttribute('native_protection', [
            'provider' => 'binance_futures_algo',
            'stop_loss' => ['algo_id' => 9901],
            'take_profit' => null,
        ]);
        $position->save();
        $marketOrders = 0;
        $adapter = $this->freshCloseAdapter(function (array $order) use (&$marketOrders): array {
            $marketOrders++;

            return [
                'ok' => true,
                'status' => 'fulfilled',
                'data' => [
                    'status' => 'FILLED',
                    'executedQty' => '0.02',
                    'avgPrice' => '50100',
                    'orderId' => 'phase13-cleanup-close',
                    'clientOrderId' => $order['client_order_id'],
                ],
            ];
        });
        $copy = Mockery::mock(BotCopyTradeExecutionService::class);
        $copy->shouldReceive('propagateToChildren')->once();
        $slTp = Mockery::mock(BotSlTpService::class);
        $slTp->shouldReceive('disarmOneTimeTargetPrice')->once();
        $slTp->shouldReceive('cancelSlTpOrders')->once()->andReturn([
            'ok' => false,
            'status' => 'failed',
            'message' => 'forced cleanup failure',
        ]);
        $service = $this->serviceForAdapter($adapter, $copy, $slTp);

        $first = $service->execute($bot, $this->eventObject($event));
        $second = $service->execute($bot->fresh(), $this->eventObject($event));

        $this->assertSame('success', $first['status']);
        $this->assertSame('success', $second['status']);
        $this->assertSame(1, $marketOrders);
        $this->assertSame(BotPosition::CLOSE_STATUS_PENDING_SYNC, $position->fresh()->close_status);
        $this->assertNotNull($position->fresh()->native_protection);
        Queue::assertPushed(RetryBotSlTpProtectionCleanup::class, 1);
    }

    public function test_copy_child_close_uses_parent_execution_identity_and_retry_does_not_resubmit(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $parentUser = $this->createSubscribedUser();
        $parentAccount = $this->createExchangeApiKey($parentUser, $exchange);
        $parent = $this->createBot($parentUser, $parentAccount);
        $childUser = $this->createSubscribedUser();
        $childAccount = $this->createExchangeApiKey($childUser, $exchange);
        $child = $this->createBot($childUser, $childAccount, [
            'parent_bot_id' => $parent->id,
            'is_child_bot' => true,
            'status' => true,
            'bot_opened' => now(),
        ]);
        $position = $this->createOpenPosition($child);
        $parentExecutionKey = 'close:' . str_repeat('b', 64);
        $clientOrderId = null;

        $adapter = $this->freshCloseAdapter(function (array $order) use (&$clientOrderId): array {
            $clientOrderId = (string) $order['client_order_id'];

            return [
                'ok' => true,
                'status' => 'fulfilled',
                'data' => [
                    'status' => 'FILLED',
                    'executedQty' => '0.02',
                    'avgPrice' => '50100',
                    'orderId' => 'phase9b-child-close',
                    'clientOrderId' => $clientOrderId,
                ],
            ];
        });

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldReceive('forAccount')->atLeast()->once()->andReturn($adapter);
        $childCopySink = Mockery::mock(BotCopyTradeExecutionService::class);
        $slTp = Mockery::mock(BotSlTpService::class);
        $slTp->shouldReceive('disarmOneTimeTargetPrice')->once();
        $orderService = new BotOrderExecutionService(
            $manager,
            app(BotSettingsService::class),
            null,
            null,
            null,
            null,
            $childCopySink,
            $slTp
        );
        $this->app->instance(BotOrderExecutionService::class, $orderService);

        $copyService = new BotCopyTradeExecutionService($manager, $this->app);
        $context = [
            'side' => null,
            'position_type' => 'long',
            'close_execution_key' => $parentExecutionKey,
        ];

        $first = $copyService->executeForChild($child, 'close', $context);
        $second = $copyService->executeForChild($child->fresh(), 'close', $context);
        $execution = BotOrderExecution::query()->sole();
        $expectedKey = 'close:' . hash('sha256', 'copy:' . $parentExecutionKey . ':bot:' . $child->id . ':leg:close');

        $this->assertSame('success', $first['status']);
        $this->assertSame('success', $second['status']);
        $this->assertSame($expectedKey, $execution->execution_key);
        $this->assertSame('pslcl' . substr(hash('sha256', $expectedKey), 0, 27), $clientOrderId);
        $this->assertSame($position->id, $execution->bot_position_id);
        $this->assertSame(BotPosition::CLOSE_SOURCE_COPY_TRADING, $position->fresh()->close_source);
        Queue::assertPushed(SyncClosedBotPosition::class, 1);
    }

    public function test_reversal_retry_after_durable_close_completion_opens_opposite_side_exactly_once(): void
    {
        [$bot, $position, $event] = $this->webhookCloseBotPositionAndEvent('phase9b-reversal-recovery', [
            'bot_type' => 'reversal',
            'bot_opened' => null,
            'bot_closed' => now()->subSeconds(10),
        ]);
        $event->forceFill(['action' => 'close', 'side' => 'sell', 'position_type' => 'long'])->save();

        $closeExecution = $this->seedCloseExecution(
            $bot,
            $position,
            $event,
            BotOrderExecution::STATUS_COMPLETED,
            [
                'exchange_order_id' => 'phase9b-close-before-crash',
                'response_payload' => [
                    'authoritative' => [
                        'ok' => true,
                        'data' => [
                            'status' => 'FILLED',
                            'executedQty' => '0.02',
                            'avgPrice' => '50100',
                            'orderId' => 'phase9b-close-before-crash',
                        ],
                    ],
                ],
                'exchange_fulfilled_at' => now()->subSeconds(10),
                'completed_at' => now()->subSeconds(10),
                'copy_dispatched_at' => now()->subSeconds(10),
                'protection_processed_at' => now()->subSeconds(10),
            ]
        );
        $position->forceFill([
            'closing_data' => ['status' => 'FILLED'],
            'close_source' => BotPosition::CLOSE_SOURCE_BOT_SIGNAL,
            'close_status' => BotPosition::CLOSE_STATUS_PENDING_SYNC,
            'close_client_order_id' => $closeExecution->client_order_id,
            'close_exchange_order_id' => $closeExecution->exchange_order_id,
            'close_requested_at' => now()->subSeconds(10),
        ])->save();

        $openClientOrderId = null;
        $adapter = $this->reversalOpenAdapter(function (array $order) use (&$openClientOrderId): array {
            $openClientOrderId = (string) $order['client_order_id'];

            return [
                'ok' => true,
                'data' => [
                    'status' => 'FILLED',
                    'executedQty' => '0.02',
                    'avgPrice' => '49000',
                    'orderId' => 'phase9b-reversal-open',
                    'clientOrderId' => $openClientOrderId,
                ],
            ];
        });

        $copy = Mockery::mock(BotCopyTradeExecutionService::class);
        $copy->shouldReceive('propagateToChildren')
            ->once()
            ->with(
                Mockery::type(Bot::class),
                'open',
                Mockery::on(fn (array $context): bool => !empty($context['open_execution_key']))
            );

        $slTp = Mockery::mock(BotSlTpService::class);
        $slTp->shouldReceive('retryTrackedProtectionCleanup')->once()->andReturn(['ok' => true]);
        $slTp->shouldReceive('hasEffectiveConfiguration')->once()->andReturn(false);

        $service = $this->serviceForAdapter($adapter, $copy, $slTp);
        $first = $service->execute($bot->fresh(), $this->eventObject($event));
        $second = $service->execute($bot->fresh(), $this->eventObject($event));

        $executions = BotOrderExecution::query()->orderBy('id')->get();
        $openExecution = $executions->last();
        $expectedOpenKey = 'open:' . hash(
            'sha256',
            'reversal:' . $closeExecution->execution_key . ':bot:' . $bot->id . ':leg:open'
        );

        $this->assertSame('success', $first['status']);
        $this->assertSame('success', $second['status']);
        $this->assertCount(2, $executions);
        $this->assertSame($expectedOpenKey, $openExecution->execution_key);
        $this->assertSame('pslop' . substr(hash('sha256', $expectedOpenKey), 0, 27), $openClientOrderId);
        $this->assertSame(BotOrderExecution::STATUS_COMPLETED, $openExecution->status);
        $this->assertSame(1, BotHistory::query()->where('name', 'reversal_open_success')->count());
        $this->assertSame(2, BotPosition::query()->where('bot_id', $bot->id)->count());
        $this->assertSame('short', BotPosition::query()->latest('id')->value('type'));
    }

    public function test_child_system_sltp_close_uses_stable_durable_execution_and_retry_does_not_resubmit(): void
    {
        [$bot, $position] = $this->webhookCloseBotPositionAndEvent(
            'system-sltp-stable-close'
        );

        $bot->forceFill(['is_child_bot' => true])->save();

        $reference = 'system-sltp:position:' . $position->id . ':take_profit';
        $clientOrderId = null;

        $adapter = $this->freshCloseAdapter(
            function (array $order) use (&$clientOrderId): array {
                $clientOrderId = (string) $order['client_order_id'];

                return [
                    'ok' => true,
                    'status' => 'fulfilled',
                    'data' => [
                        'status' => 'FILLED',
                        'executedQty' => '0.02',
                        'avgPrice' => '50100',
                        'orderId' => 'system-sltp-close-1',
                        'clientOrderId' => $clientOrderId,
                    ],
                ];
            }
        );

        $copy = Mockery::mock(BotCopyTradeExecutionService::class);
        $copy->shouldNotReceive('propagateToChildren');

        $slTp = Mockery::mock(BotSlTpService::class);
        $slTp->shouldReceive('disarmOneTimeTargetPrice')->once();
        $slTp->shouldNotReceive('cancelSlTpOrders');

        $service = $this->serviceForAdapter(
            $adapter,
            $copy,
            $slTp
        );

        $event = (object) [
            'action' => 'close',
            'side' => null,
            'position_type' => 'long',
            'source' => BotPosition::CLOSE_SOURCE_BOT_SIGNAL,
            'activity_source' => BotHistory::SOURCE_PINESCRIPTLAB,
            'close_reason' => 'take_profit',
            'expected_position_id' => $position->id,
            'order_execution_reference' => $reference,
            'propagate_to_children' => false,
        ];

        $first = $service->execute($bot, $event);
        $second = $service->execute($bot->fresh(), $event);

        $execution = BotOrderExecution::query()->sole();

        $expectedKey = 'close:' . hash(
            'sha256',
            'reference:' . $reference . ':bot:' . $bot->id . ':leg:close'
        );

        $this->assertSame('success', $first['status']);
        $this->assertSame('success', $second['status']);
        $this->assertSame($expectedKey, $execution->execution_key);
        $this->assertSame(
            'pslcl' . substr(hash('sha256', $expectedKey), 0, 27),
            $clientOrderId
        );
        $this->assertSame(
            (int) $position->id,
            (int) $execution->bot_position_id
        );
        $this->assertSame(
            'take_profit',
            data_get($execution->request_payload, 'close_reason')
        );
        $this->assertSame(
            BotOrderExecution::STATUS_COMPLETED,
            $execution->status
        );
        $this->assertSame(1, BotOrderExecution::query()->count());
        $this->assertSame(
            1,
            BotHistory::query()
                ->where('bot_id', $bot->id)
                ->where('name', 'close_success')
                ->count()
        );
    }

    public function test_system_sltp_expected_position_guard_cannot_close_replacement_position(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);

        $bot = $this->createBot($user, $account, [
            'symbol' => 'BTCUSDT',
            'order_size' => 1000,
            'leverage' => 10,
            'bot_opened' => now(),
        ]);

        $oldPosition = $this->createOpenPosition($bot);

        $oldPosition->forceFill([
            'price_exit' => 50100,
            'close_source' => BotPosition::CLOSE_SOURCE_EXCHANGE_AUTO_CLOSED,
        ])->save();

        $newPosition = $this->createOpenPosition($bot);

        $reference = 'system-sltp:position:'
            . $oldPosition->id
            . ':stop_loss';

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldNotReceive('forAccount');

        $service = new BotOrderExecutionService(
            exchangeManager: $manager,
            settings: app(BotSettingsService::class)
        );

        $result = $service->execute($bot->fresh(), (object) [
            'action' => 'close',
            'side' => null,
            'position_type' => 'long',
            'source' => BotPosition::CLOSE_SOURCE_BOT_SIGNAL,
            'activity_source' => BotHistory::SOURCE_PINESCRIPTLAB,
            'close_reason' => 'stop_loss',
            'expected_position_id' => $oldPosition->id,
            'order_execution_reference' => $reference,
            'propagate_to_children' => false,
        ]);

        $newPosition->refresh();

        $this->assertSame('ignored', $result['status']);
        $this->assertStringContainsString(
            'position changed before execution',
            $result['message']
        );
        $this->assertNull($newPosition->price_exit);
        $this->assertNull($newPosition->close_source);
        $this->assertSame(
            (int) $newPosition->id,
            (int) $bot->fresh()->activePosition()->value('id')
        );
        $this->assertSame(0, BotOrderExecution::query()->count());
    }

    public function test_system_sltp_close_does_not_auto_reopen_reversal_bot(): void
    {
        [$bot, $position] = $this->webhookCloseBotPositionAndEvent(
            'system-sltp-reversal-no-reopen',
            [
                'bot_type' => 'reversal',
                'bot_opened' => now(),
            ]
        );

        $reference = 'system-sltp:position:'
            . $position->id
            . ':take_profit';

        $adapter = $this->freshCloseAdapter(
            function (array $order): array {
                return [
                    'ok' => true,
                    'status' => 'fulfilled',
                    'data' => [
                        'status' => 'FILLED',
                        'executedQty' => '0.02',
                        'avgPrice' => '50100',
                        'orderId' => 'system-sltp-reversal-close',
                        'clientOrderId' => $order['client_order_id'],
                    ],
                ];
            }
        );

        $adapter->shouldNotReceive('changeLeverage');
        $adapter->shouldNotReceive('latestPrice');

        $copy = Mockery::mock(BotCopyTradeExecutionService::class);
        $copy->shouldNotReceive('propagateToChildren');

        $slTp = $this->closeSlTpMock($bot, $position);

        $service = $this->serviceForAdapter(
            $adapter,
            $copy,
            $slTp
        );

        $result = $service->execute($bot, (object) [
            'action' => 'close',
            'side' => null,
            'position_type' => 'long',
            'source' => BotPosition::CLOSE_SOURCE_BOT_SIGNAL,
            'activity_source' => BotHistory::SOURCE_PINESCRIPTLAB,
            'close_reason' => 'take_profit',
            'expected_position_id' => $position->id,
            'order_execution_reference' => $reference,
            'propagate_to_children' => false,
        ]);

        $this->assertSame('success', $result['status']);
        $this->assertSame(
            1,
            BotPosition::query()
                ->where('bot_id', $bot->id)
                ->count()
        );
        $this->assertSame(
            0,
            BotHistory::query()
                ->where('bot_id', $bot->id)
                ->where('name', 'reversal_open_success')
                ->count()
        );
        $this->assertSame(
            1,
            BotOrderExecution::query()
                ->where('bot_id', $bot->id)
                ->count()
        );
    }

    public function test_manual_close_keeps_existing_non_durable_behavior(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, ['bot_opened' => now()]);
        $position = $this->createOpenPosition($bot);

        $adapter = $this->freshCloseAdapter(fn (array $order): array => [
            'ok' => true,
            'status' => 'fulfilled',
            'data' => [
                'status' => 'FILLED',
                'executedQty' => '0.02',
                'avgPrice' => '50100',
                'orderId' => 'phase9b-manual-close',
                'clientOrderId' => $order['client_order_id'],
            ],
        ]);

        $slTp = Mockery::mock(BotSlTpService::class);
        $slTp->shouldReceive('disarmOneTimeTargetPrice')->once();
        $slTp->shouldReceive('cancelSlTpOrders')->once();

        $closeSync = Mockery::mock(\App\Services\TradingBots\BotPositionCloseSyncService::class);
        $closeSync->shouldReceive('sync')->once()->andReturn('synced');

        $result = $this->serviceForAdapter($adapter, null, $slTp, $closeSync)->executeManualClose($bot);

        $this->assertSame('success', $result['status']);
        $this->assertSame(0, BotOrderExecution::query()->count());
        $this->assertSame(BotPosition::CLOSE_SOURCE_MANUAL_UI, $position->fresh()->close_source);
    }

    public function test_refreshed_manual_close_finds_prior_nonterminal_execution_for_same_position(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, ['bot_opened' => now()]);
        $position = $this->createOpenPosition($bot);

        $oldReference = 'manual-ui:eeeeeeee-eeee-4eee-8eee-eeeeeeeeeeee';
        $oldKey = 'close:' . hash(
            'sha256',
            'reference:' . $oldReference . ':bot:' . $bot->id . ':leg:close'
        );

        $execution = BotOrderExecution::query()->create([
            'bot_id' => $bot->id,
            'bot_position_id' => $position->id,
            'execution_key' => $oldKey,
            'client_order_id' => 'pslclrefreshclose000000000001',
            'source' => BotPosition::CLOSE_SOURCE_MANUAL_UI,
            'position_type' => 'long',
            'side' => 'SELL',
            'status' => BotOrderExecution::STATUS_UNKNOWN,
            'requested_quantity' => '0.020000000000',
            'status_message' => 'CLOSE order outcome remains unresolved.',
        ]);

        $service = (new \ReflectionClass(BotOrderExecutionService::class))
            ->newInstanceWithoutConstructor();

        $method = new \ReflectionMethod(
            BotOrderExecutionService::class,
            'existingCloseExecution'
        );

        $found = $method->invoke($service, $bot, (object) [
            'action' => 'close',
            'source' => BotPosition::CLOSE_SOURCE_MANUAL_UI,
            'order_execution_reference' => 'manual-ui:ffffffff-ffff-4fff-8fff-ffffffffffff',
        ]);

        $this->assertNotNull($found);
        $this->assertSame($execution->id, $found->id);
        $this->assertSame($position->id, (int) $found->bot_position_id);
        $this->assertSame(BotOrderExecution::STATUS_UNKNOWN, $found->status);
    }

    public function test_refreshed_manual_close_does_not_cross_to_another_position(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, ['bot_opened' => now()]);
        $oldPosition = $this->createOpenPosition($bot);

        $oldReference = 'manual-ui:11111111-aaaa-4111-8111-aaaaaaaaaaaa';
        $oldKey = 'close:' . hash(
            'sha256',
            'reference:' . $oldReference . ':bot:' . $bot->id . ':leg:close'
        );

        BotOrderExecution::query()->create([
            'bot_id' => $bot->id,
            'bot_position_id' => $oldPosition->id,
            'execution_key' => $oldKey,
            'client_order_id' => 'pslcloldposition0000000000001',
            'source' => BotPosition::CLOSE_SOURCE_MANUAL_UI,
            'position_type' => 'long',
            'side' => 'SELL',
            'status' => BotOrderExecution::STATUS_UNKNOWN,
            'requested_quantity' => '0.020000000000',
            'status_message' => 'Old CLOSE outcome remains unresolved.',
        ]);

        $oldPosition->forceFill([
            'price_exit' => 50100,
            'close_source' => BotPosition::CLOSE_SOURCE_MANUAL_UI,
        ])->save();

        $newPosition = $this->createOpenPosition($bot);

        $service = (new \ReflectionClass(BotOrderExecutionService::class))
            ->newInstanceWithoutConstructor();

        $method = new \ReflectionMethod(
            BotOrderExecutionService::class,
            'existingCloseExecution'
        );

        $found = $method->invoke($service, $bot, (object) [
            'action' => 'close',
            'source' => BotPosition::CLOSE_SOURCE_MANUAL_UI,
            'order_execution_reference' => 'manual-ui:22222222-bbbb-4222-8222-bbbbbbbbbbbb',
        ]);

        $this->assertNull($found);
        $this->assertNotSame($oldPosition->id, $newPosition->id);
    }

    public function test_scheduled_close_retry_resumes_existing_durable_execution_after_position_is_no_longer_active(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, ['bot_opened' => now()]);
        $position = $this->createOpenPosition($bot);

        $scheduledActionId = 987654;
        $reference = 'scheduled-action:' . $scheduledActionId;

        $executionKey = 'close:' . hash(
            'sha256',
            'reference:' . $reference . ':bot:' . $bot->id . ':leg:close'
        );

        BotOrderExecution::query()->create([
            'bot_id' => $bot->id,
            'bot_position_id' => $position->id,
            'execution_key' => $executionKey,
            'client_order_id' => 'pslcl' . substr(hash('sha256', $executionKey), 0, 27),
            'source' => BotPosition::CLOSE_SOURCE_SCHEDULED_ACTION,
            'position_type' => 'long',
            'side' => 'SELL',
            'status' => BotOrderExecution::STATUS_FAILED,
            'requested_quantity' => '0.020000000000',
            'status_message' => 'Definitive scheduled CLOSE failure.',
        ]);

        $position->forceFill([
            'price_exit' => 50100,
            'close_source' => BotPosition::CLOSE_SOURCE_SCHEDULED_ACTION,
        ])->save();

        $bot->unsetRelation('activePosition');

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldNotReceive('forAccount');

        $service = new BotOrderExecutionService(
            exchangeManager: $manager,
            settings: app(BotSettingsService::class)
        );

        $result = $service->executeScheduledClose(
            $bot->fresh(),
            $position->id,
            $scheduledActionId
        );

        $this->assertSame('failed', $result['status']);
        $this->assertSame(
            'Definitive scheduled CLOSE failure.',
            $result['message']
        );
        $this->assertSame(1, BotOrderExecution::query()->count());
    }

    private function webhookCloseBotPositionAndEvent(string $alertId, array $botOverrides = []): array
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, array_merge([
            'symbol' => 'BTCUSDT',
            'order_size' => 1000,
            'leverage' => 10,
            'bot_opened' => now(),
        ], $botOverrides));
        $position = $this->createOpenPosition($bot);
        $event = BotWebhookEvent::query()->create([
            'bot_id' => $bot->id,
            'alert_id' => $alertId,
            'webhook_token' => 'phase9b-test-token',
            'webhook_id' => $bot->webhook_id,
            'symbol' => $bot->symbol,
            'action' => 'close',
            'side' => 'sell',
            'position_type' => 'long',
            'status' => 'processing',
        ]);

        return [$bot, $position, $event];
    }

    private function createOpenPosition(Bot $bot): BotPosition
    {
        return BotPosition::query()->create([
            'bot_id' => $bot->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 50000,
            'price_exit' => null,
            'contracts' => 0.02,
            'pnl' => 0,
            'opening_data' => ['status' => 'open'],
            'closing_data' => null,
            'is_manual_close' => false,
            'close_source' => null,
        ]);
    }

    private function eventObject(BotWebhookEvent $event): object
    {
        return (object) [
            'action' => $event->action,
            'side' => $event->side,
            'position_type' => $event->position_type,
            'source' => BotPosition::CLOSE_SOURCE_BOT_SIGNAL,
            'activity_source' => BotHistory::SOURCE_TRADINGVIEW,
            'bot_webhook_event_id' => $event->id,
        ];
    }

    private function seedCloseExecution(
        Bot $bot,
        BotPosition $position,
        BotWebhookEvent $event,
        string $status,
        array $overrides = []
    ): BotOrderExecution {
        $executionKey = 'close:' . hash('sha256', 'webhook:' . $event->id . ':bot:' . $bot->id . ':leg:close');

        return BotOrderExecution::query()->create(array_merge([
            'bot_id' => $bot->id,
            'bot_position_id' => $position->id,
            'bot_webhook_event_id' => $event->id,
            'execution_key' => $executionKey,
            'client_order_id' => 'pslcl' . substr(hash('sha256', $executionKey), 0, 27),
            'source' => BotPosition::CLOSE_SOURCE_BOT_SIGNAL,
            'position_type' => 'long',
            'side' => 'SELL',
            'status' => $status,
            'requested_quantity' => '0.02',
            'request_payload' => [
                'side' => 'SELL',
                'quantity' => '0.02',
                'leverage' => 10,
                'margin_mode' => $bot->normalizedMarginMode(),
                'reduce_only' => true,
                'symbol' => $bot->symbol,
                'close_reason' => null,
                'activity_source' => BotHistory::SOURCE_TRADINGVIEW,
                'propagate_to_children' => true,
                'position_response' => ['ok' => true, 'data' => ['positionAmt' => 0.02]],
            ],
            'submitted_at' => now(),
        ], $overrides));
    }

    private function freshCloseAdapter(callable $marketOrderResponse): ExchangeAdapter
    {
        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->shouldReceive('position')->once()->andReturn([
            'ok' => true,
            'data' => ['positionAmt' => 0.02],
        ]);
        $adapter->shouldReceive('symbolInfo')->once()->andReturn([
            'filters' => [
                ['filterType' => 'MARKET_LOT_SIZE', 'minQty' => '0.001', 'maxQty' => '1000', 'stepSize' => '0.001'],
            ],
        ]);
        $adapter->shouldReceive('placeMarketOrder')
            ->once()
            ->andReturnUsing(fn ($account, array $order): array => $marketOrderResponse($order));

        return $adapter;
    }

    private function reversalOpenAdapter(callable $marketOrderResponse): ExchangeAdapter
    {
        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->shouldReceive('position')->once()->andReturn(['ok' => true, 'data' => ['positionAmt' => 0]]);
        $adapter->shouldReceive('changeLeverage')->once()->andReturn(['ok' => true]);
        $adapter->shouldReceive('latestPrice')->once()->andReturn('49000');
        $adapter->shouldReceive('symbolInfo')->once()->andReturn([
            'filters' => [
                ['filterType' => 'MARKET_LOT_SIZE', 'minQty' => '0.001', 'maxQty' => '1000', 'stepSize' => '0.001'],
                ['filterType' => 'MIN_NOTIONAL', 'notional' => '5'],
            ],
        ]);
        $adapter->shouldReceive('placeMarketOrder')
            ->once()
            ->andReturnUsing(fn ($account, array $order): array => $marketOrderResponse($order));

        return $adapter;
    }

    private function closeSlTpMock(Bot $bot, BotPosition $position): BotSlTpService
    {
        $slTp = Mockery::mock(BotSlTpService::class);
        $slTp->shouldReceive('disarmOneTimeTargetPrice')->once();
        $slTp->shouldReceive('cancelSlTpOrders')
            ->once()
            ->with(
                Mockery::on(fn ($candidate): bool => (int) $candidate->id === (int) $bot->id),
                Mockery::on(fn ($candidate): bool => (int) $candidate?->id === (int) $position->id)
            );

        return $slTp;
    }

    private function serviceForAdapter(
        ExchangeAdapter $adapter,
        ?BotCopyTradeExecutionService $copy = null,
        ?BotSlTpService $slTp = null,
        ?\App\Services\TradingBots\BotPositionCloseSyncService $closeSync = null
    ): BotOrderExecutionService {
        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldReceive('forAccount')->atLeast()->once()->andReturn($adapter);

        return new BotOrderExecutionService(
            exchangeManager: $manager,
            settings: app(BotSettingsService::class),
            copyService: $copy,
            slTpService: $slTp,
            positionCloseSync: $closeSync
        );
    }
}
