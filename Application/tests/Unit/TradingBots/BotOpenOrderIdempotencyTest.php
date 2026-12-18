<?php

namespace Tests\Unit\TradingBots;

use App\Models\Bot;
use App\Models\BotHistory;
use App\Models\BotOrderExecution;
use App\Models\BotPosition;
use App\Models\BotWebhookEvent;
use App\Models\Symbol;
use App\Jobs\ExecuteChildBotAction;
use App\Services\Exchanges\Contracts\ExchangeAdapter;
use App\Services\Exchanges\ExchangeManager;
use App\Services\TradingBots\BotCopyTradeExecutionService;
use App\Services\TradingBots\BotOrderExecutionService;
use App\Services\TradingBots\BotSettingsService;
use App\Services\TradingBots\BotSlTpService;
use Mockery;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

class BotOpenOrderIdempotencyTest extends TestCase
{
    use UsesMinimalTradingBotSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootMinimalTradingBotSchema();
    }

    public function test_webhook_open_creates_durable_execution_with_stable_client_order_id(): void
    {
        [$bot, $event] = $this->webhookBotAndEvent('phase9a-stable-open');
        $clientOrderId = null;

        $adapter = $this->openAdapter(function (array $order) use (&$clientOrderId): array {
            $clientOrderId = (string) $order['client_order_id'];

            return [
                'ok' => true,
                'data' => [
                    'status' => 'FILLED',
                    'executedQty' => '0.02',
                    'avgPrice' => '50000',
                    'orderId' => 'phase9a-open-1',
                    'clientOrderId' => $clientOrderId,
                ],
            ];
        });

        $service = $this->serviceForAdapter($adapter);
        $result = $service->execute($bot, $this->eventObject($event));
        $execution = BotOrderExecution::query()->sole();

        $this->assertSame('success', $result['status']);
        $this->assertSame(BotOrderExecution::STATUS_COMPLETED, $execution->status);
        $this->assertSame($clientOrderId, $execution->client_order_id);
        $this->assertMatchesRegularExpression('/^pslop[a-f0-9]{27}$/', $execution->client_order_id);
        $this->assertSame($execution->execution_key, $result['execution_key']);
        $this->assertSame(1, BotPosition::query()->count());
        $this->assertSame(1, BotHistory::query()->where('name', 'open_success')->count());
    }

    public function test_unconfirmed_entry_reserves_a_slot_and_rejection_releases_it(): void
    {
        [$bot, $event] = $this->webhookBotAndEvent('pending-entry-limit', [
            'entry_execution_limit' => 1, 'entry_execution_tracking_started_at' => now(),
        ]);
        $adapter = $this->openAdapter(fn () => ['ok' => false, 'status' => 'unknown', 'message' => 'Timeout']);
        $adapter->shouldReceive('queryOrder')->twice()->andReturn(
            ['ok' => false, 'status' => 'unknown'],
            ['ok' => true, 'data' => ['status' => 'REJECTED']],
        );
        $service = $this->serviceForAdapter($adapter);
        $this->assertSame('pending', $service->execute($bot, $this->eventObject($event))['status']);
        $this->assertSame(['completed' => 0, 'occupied' => 1], $bot->entryExecutionUsage());
        $blocked = $service->executeManualOpen($bot, 'long', executionReference: 'new-entry-while-pending');
        $this->assertSame(Bot::ENTRY_LIMIT_PENDING_MESSAGE, $blocked['message']);

        $this->assertSame('failed', $service->execute($bot, $this->eventObject($event))['status']);
        $this->assertSame(['completed' => 0, 'occupied' => 0], $bot->entryExecutionUsage());
        $this->assertNull($bot->entryExecutionLimitRestriction());
        $this->assertDatabaseCount('bot_positions', 0);
    }

    public function test_partial_entry_with_incomplete_fill_details_keeps_its_slot(): void
    {
        [$bot, $event] = $this->webhookBotAndEvent('incomplete-entry-fill', [
            'entry_execution_limit' => 1, 'entry_execution_tracking_started_at' => now(),
        ]);
        $adapter = $this->openAdapter(fn () => ['ok' => true, 'data' => ['status' => 'NEW']]);
        $adapter->shouldReceive('queryOrder')->once()->andReturn([
            'ok' => true, 'data' => ['status' => 'PARTIALLY_FILLED_CANCELED', 'executedQty' => '0.01', 'avgPrice' => '0'],
        ]);

        $result = $this->serviceForAdapter($adapter)->execute($bot, $this->eventObject($event));
        $this->assertSame('pending', $result['status']);
        $this->assertSame(['completed' => 0, 'occupied' => 1], $bot->entryExecutionUsage());
    }

    public function test_cutoff_cancels_prepared_open_without_submitting_it(): void
    {
        [$bot, $event] = $this->webhookBotAndEvent('expired-prepared', ['execution_end_date' => '2000-01-01']);
        $execution = $this->seedOpenExecution($bot, $event, BotOrderExecution::STATUS_PREPARED);
        $execution->update(['submitted_at' => null]);
        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldNotReceive('forAccount');
        $service = new BotOrderExecutionService($manager, app(BotSettingsService::class));

        foreach ([1, 2] as $attempt) {
            $result = $service->execute($bot->fresh(), $this->eventObject($event));
            $this->assertSame(Bot::EXECUTION_CUTOFF_MESSAGE, $result['message']);
        }
        $this->assertSame(BotOrderExecution::STATUS_FAILED, $execution->fresh()->status);
        $this->assertDatabaseCount('bot_positions', 0);
    }

    public function test_disabled_symbol_rejects_fresh_webhook_manual_and_scheduled_entries(): void
    {
        [$bot, $event] = $this->webhookBotAndEvent('disabled-symbol');
        $bot->exchangeApiKey->update(['allowed_symbols' => $bot->symbol]);
        Symbol::query()->update(['is_enabled' => false]);
        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldNotReceive('forAccount');
        $orders = new BotOrderExecutionService($manager, app(BotSettingsService::class));

        foreach ([
            $orders->execute($bot, $this->eventObject($event)),
            $orders->executeManualOpen($bot, 'long', executionReference: 'disabled-manual'),
            $orders->executeScheduledOpen($bot, 'long'),
        ] as $result) {
            $this->assertSame('failed', $result['status']);
            $this->assertStringContainsString('disabled by the administrator', $result['message']);
        }
        $this->assertDatabaseCount('bot_order_executions', 0);
        $this->assertDatabaseCount('bot_positions', 0);
    }

    public function test_disabled_symbol_cancels_prepared_open_without_submitting_it(): void
    {
        [$bot, $event] = $this->webhookBotAndEvent('disabled-prepared');
        $execution = $this->seedOpenExecution($bot, $event, BotOrderExecution::STATUS_PREPARED);
        $execution->update(['submitted_at' => null]);
        Symbol::query()->update(['is_enabled' => false]);
        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->shouldNotReceive('placeMarketOrder');

        $result = $this->serviceForAdapter($adapter)->execute($bot, $this->eventObject($event));

        $this->assertSame('failed', $result['status']);
        $this->assertStringContainsString('disabled by the administrator', $result['message']);
        $this->assertSame(BotOrderExecution::STATUS_FAILED, $execution->fresh()->status);
        $this->assertNull($execution->fresh()->submitted_at);
        $this->assertDatabaseCount('bot_positions', 0);
    }

    public function test_queued_copy_entry_rechecks_catalog_after_dispatch(): void
    {
        [$child] = $this->webhookBotAndEvent('disabled-queued-child', ['is_child_bot' => true]);
        $child->exchangeApiKey->update(['allowed_symbols' => $child->symbol]);
        $job = new ExecuteChildBotAction($child->id, 'open', [
            'symbol' => $child->symbol, 'side' => 'buy', 'position_type' => 'long',
            'open_execution_key' => 'queued-copy-entry',
        ]);
        Symbol::query()->update(['is_enabled' => false]);
        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldNotReceive('forAccount');
        $this->app->instance(BotOrderExecutionService::class, new BotOrderExecutionService($manager, app(BotSettingsService::class)));

        $job->handle(app(BotCopyTradeExecutionService::class));

        $this->assertDatabaseHas('bot_histories', ['bot_id' => $child->id, 'name' => 'copy_open_failed']);
        $this->assertDatabaseCount('bot_positions', 0);
    }

    public function test_submitted_open_reconciles_after_the_cutoff_and_symbol_disable_without_a_second_market_order(): void
    {
        [$bot, $event] = $this->webhookBotAndEvent('phase9a-crash-recovery', ['execution_end_date' => '2000-01-01']);
        $execution = $this->seedOpenExecution($bot, $event, BotOrderExecution::STATUS_SUBMITTED);
        Symbol::query()->update(['is_enabled' => false]);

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
                    'avgPrice' => '50000',
                    'orderId' => 'phase9a-recovered-1',
                    'clientOrderId' => $execution->client_order_id,
                ],
            ]);

        $result = $this->serviceForAdapter($adapter)->execute($bot, $this->eventObject($event));

        $this->assertSame('success', $result['status']);
        $this->assertSame(BotOrderExecution::STATUS_COMPLETED, $execution->fresh()->status);
        $this->assertSame(1, BotPosition::query()->count());
        $this->assertSame(1, BotHistory::query()->where('name', 'open_success')->count());
    }

    public function test_unknown_open_retry_remains_pending_and_never_submits_replacement_order(): void
    {
        [$bot, $event] = $this->webhookBotAndEvent('phase9a-unknown-open');
        $capturedClientOrderId = null;

        $adapter = $this->openAdapter(function (array $order) use (&$capturedClientOrderId): array {
            $capturedClientOrderId = (string) $order['client_order_id'];

            return ['ok' => false, 'status' => 'unknown', 'message' => 'timeout', 'data' => null];
        });
        $expectedAccountId = (int) $bot->exchangeApiKey->getKey();
        $adapter->shouldReceive('queryOrder')
            ->twice()
            ->withArgs(function ($account, string $symbol, string $value) use (
                $expectedAccountId,
                $bot,
                &$capturedClientOrderId
            ): bool {
                return $account instanceof \App\Models\ExchangeApiKey
                    && (int) $account->getKey() === $expectedAccountId
                    && $symbol === $bot->symbol
                    && $capturedClientOrderId !== null
                    && $value === $capturedClientOrderId;
            })
            ->andReturn([
                'ok' => true,
                'data' => [
                    'status' => 'NEW',
                    'executedQty' => '0',
                    'avgPrice' => '0',
                    'clientOrderId' => $capturedClientOrderId,
                ],
            ]);

        $service = $this->serviceForAdapter($adapter);
        $first = $service->execute($bot, $this->eventObject($event));
        $second = $service->execute($bot->fresh(), $this->eventObject($event));
        $execution = BotOrderExecution::query()->sole();

        $this->assertSame('pending', $first['status']);
        $this->assertSame('pending', $second['status']);
        $this->assertSame(BotOrderExecution::STATUS_UNKNOWN, $execution->status);
        $this->assertSame($capturedClientOrderId, $execution->client_order_id);
        $this->assertSame(0, BotPosition::query()->count());
        $this->assertSame(0, BotHistory::query()->where('name', 'open_success')->count());
    }

    public function test_completed_webhook_open_retry_has_no_duplicate_local_or_downstream_side_effects(): void
    {
        [$bot, $event] = $this->webhookBotAndEvent('phase9a-completed-retry', [
            'sl_tp_active' => true,
            'stop_loss_type' => 'percentage',
            'stop_loss_value' => 5,
        ]);

        $adapter = $this->openAdapter(fn (array $order): array => [
            'ok' => true,
            'data' => [
                'status' => 'FILLED',
                'executedQty' => '0.02',
                'avgPrice' => '50000',
                'orderId' => 'phase9a-complete-1',
                'clientOrderId' => $order['client_order_id'],
            ],
        ]);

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
        $slTp->shouldReceive('hasEffectiveConfiguration')->once()->andReturn(true);
        $slTp->shouldReceive('placeSlTpOrders')->once();

        $service = $this->serviceForAdapter($adapter, $copy, $slTp);
        $first = $service->execute($bot, $this->eventObject($event));
        $second = $service->execute($bot->fresh(), $this->eventObject($event));

        $this->assertSame('success', $first['status']);
        $this->assertSame('success', $second['status']);
        $this->assertSame(1, BotOrderExecution::query()->count());
        $this->assertSame(1, BotPosition::query()->count());
        $this->assertSame(1, BotHistory::query()->where('name', 'open_success')->count());
    }

    public function test_copy_child_open_uses_parent_execution_identity_and_retry_does_not_resubmit(): void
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
        ]);
        $parentExecutionKey = 'open:' . str_repeat('a', 64);
        $clientOrderId = null;

        $adapter = $this->openAdapter(function (array $order) use (&$clientOrderId): array {
            $clientOrderId = (string) $order['client_order_id'];

            return [
                'ok' => true,
                'data' => [
                    'status' => 'FILLED',
                    'executedQty' => '0.02',
                    'avgPrice' => '50000',
                    'orderId' => 'phase9a-child-1',
                    'clientOrderId' => $clientOrderId,
                ],
            ];
        });

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldReceive('forAccount')->atLeast()->once()->andReturn($adapter);
        $childCopySink = Mockery::mock(BotCopyTradeExecutionService::class);
        $orderService = new BotOrderExecutionService(
            $manager,
            app(BotSettingsService::class),
            null,
            null,
            null,
            null,
            $childCopySink
        );
        $this->app->instance(BotOrderExecutionService::class, $orderService);

        $copyService = new BotCopyTradeExecutionService($manager, $this->app);
        $context = [
            'side' => 'BUY',
            'position_type' => 'long',
            'open_execution_key' => $parentExecutionKey,
        ];

        $first = $copyService->executeForChild($child, 'open', $context);
        $second = $copyService->executeForChild($child->fresh(), 'open', $context);
        $execution = BotOrderExecution::query()->sole();

        $expectedKey = 'open:' . hash('sha256', 'copy:' . $parentExecutionKey . ':bot:' . $child->id . ':leg:open');
        $this->assertSame('success', $first['status']);
        $this->assertSame('success', $second['status']);
        $this->assertSame($expectedKey, $execution->execution_key);
        $this->assertSame('pslop' . substr(hash('sha256', $expectedKey), 0, 27), $clientOrderId);
        $this->assertSame(1, BotPosition::query()->where('bot_id', $child->id)->count());
    }

    public function test_manual_open_keeps_existing_non_durable_behavior(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account);

        $adapter = $this->openAdapter(fn (array $order): array => [
            'ok' => true,
            'data' => ['status' => 'FILLED', 'executedQty' => '0.02', 'avgPrice' => '50000'],
        ]);

        $result = $this->serviceForAdapter($adapter)->executeManualOpen($bot, 'long');

        $this->assertSame('success', $result['status']);
        $this->assertSame(0, BotOrderExecution::query()->count());
        $this->assertSame(1, BotPosition::query()->count());
    }

    public function test_refreshed_manual_open_finds_prior_nonterminal_execution(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account);

        $oldReference = 'manual-ui:aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
        $oldKey = 'open:' . hash(
            'sha256',
            'reference:' . $oldReference . ':bot:' . $bot->id . ':leg:open'
        );

        $execution = BotOrderExecution::query()->create([
            'bot_id' => $bot->id,
            'execution_key' => $oldKey,
            'client_order_id' => 'psloprefreshopen0000000000001',
            'source' => BotPosition::CLOSE_SOURCE_MANUAL_UI,
            'position_type' => 'long',
            'side' => 'BUY',
            'status' => BotOrderExecution::STATUS_UNKNOWN,
            'requested_quantity' => '0.020000000000',
            'status_message' => 'OPEN order outcome remains unresolved.',
        ]);

        $service = (new \ReflectionClass(BotOrderExecutionService::class))
            ->newInstanceWithoutConstructor();

        $method = new \ReflectionMethod(
            BotOrderExecutionService::class,
            'existingOpenExecution'
        );

        $found = $method->invoke($service, $bot, (object) [
            'action' => 'open',
            'source' => BotPosition::CLOSE_SOURCE_MANUAL_UI,
            'order_execution_reference' => 'manual-ui:bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb',
        ]);

        $this->assertNotNull($found);
        $this->assertSame($execution->id, $found->id);
        $this->assertSame(BotOrderExecution::STATUS_UNKNOWN, $found->status);
    }

    public function test_refreshed_manual_open_does_not_reuse_terminal_execution(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account);

        $oldReference = 'manual-ui:cccccccc-cccc-4ccc-8ccc-cccccccccccc';
        $oldKey = 'open:' . hash(
            'sha256',
            'reference:' . $oldReference . ':bot:' . $bot->id . ':leg:open'
        );

        BotOrderExecution::query()->create([
            'bot_id' => $bot->id,
            'execution_key' => $oldKey,
            'client_order_id' => 'pslopterminalopen000000000001',
            'source' => BotPosition::CLOSE_SOURCE_MANUAL_UI,
            'position_type' => 'long',
            'side' => 'BUY',
            'status' => BotOrderExecution::STATUS_FAILED,
            'requested_quantity' => '0.020000000000',
            'status_message' => 'OPEN order was rejected.',
        ]);

        $service = (new \ReflectionClass(BotOrderExecutionService::class))
            ->newInstanceWithoutConstructor();

        $method = new \ReflectionMethod(
            BotOrderExecutionService::class,
            'existingOpenExecution'
        );

        $found = $method->invoke($service, $bot, (object) [
            'action' => 'open',
            'source' => BotPosition::CLOSE_SOURCE_MANUAL_UI,
            'order_execution_reference' => 'manual-ui:dddddddd-dddd-4ddd-8ddd-dddddddddddd',
        ]);

        $this->assertNull($found);
    }

    private function webhookBotAndEvent(string $alertId, array $botOverrides = []): array
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, array_merge([
            'symbol' => 'BTCUSDT',
            'order_size' => 1000,
            'leverage' => 10,
        ], $botOverrides));
        $event = BotWebhookEvent::query()->create([
            'bot_id' => $bot->id,
            'alert_id' => $alertId,
            'webhook_token' => 'phase9a-test-token',
            'webhook_id' => $bot->webhook_id,
            'symbol' => $bot->symbol,
            'action' => 'open',
            'side' => 'buy',
            'position_type' => 'long',
            'status' => 'processing',
        ]);

        return [$bot, $event];
    }

    private function eventObject(BotWebhookEvent $event): object
    {
        return (object) [
            'action' => 'open',
            'side' => 'buy',
            'position_type' => 'long',
            'source' => BotPosition::CLOSE_SOURCE_BOT_SIGNAL,
            'bot_webhook_event_id' => $event->id,
        ];
    }

    private function seedOpenExecution(Bot $bot, BotWebhookEvent $event, string $status): BotOrderExecution
    {
        $executionKey = 'open:' . hash('sha256', 'webhook:' . $event->id . ':bot:' . $bot->id . ':leg:open');

        return BotOrderExecution::query()->create([
            'bot_id' => $bot->id,
            'bot_webhook_event_id' => $event->id,
            'execution_key' => $executionKey,
            'client_order_id' => 'pslop' . substr(hash('sha256', $executionKey), 0, 27),
            'source' => BotPosition::CLOSE_SOURCE_BOT_SIGNAL,
            'position_type' => 'long',
            'side' => 'BUY',
            'status' => $status,
            'requested_quantity' => '0.02',
            'request_payload' => [
                'side' => 'BUY',
                'quantity' => '0.02',
                'leverage' => 10,
                'margin_mode' => $bot->normalizedMarginMode(),
                'reduce_only' => false,
                'symbol' => $bot->symbol,
                'fallback_price' => '50000',
                'activity_source' => BotHistory::SOURCE_TRADINGVIEW,
                'sl_tp_config' => null,
            ],
            'submitted_at' => now(),
        ]);
    }

    private function openAdapter(callable $marketOrderResponse): ExchangeAdapter
    {
        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->shouldReceive('position')->once()->andReturn(['ok' => true, 'data' => ['positionAmt' => 0]]);
        $adapter->shouldReceive('changeLeverage')->once()->andReturn(['ok' => true]);
        $adapter->shouldReceive('latestPrice')->once()->andReturn('50000');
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

    private function serviceForAdapter(
        ExchangeAdapter $adapter,
        ?BotCopyTradeExecutionService $copy = null,
        ?BotSlTpService $slTp = null
    ): BotOrderExecutionService {
        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldReceive('forAccount')->atLeast()->once()->andReturn($adapter);

        return new BotOrderExecutionService(
            $manager,
            app(BotSettingsService::class),
            null,
            null,
            null,
            null,
            $copy,
            $slTp
        );
    }
}
