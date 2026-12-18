<?php

namespace Tests\Feature\TradingBots;

use App\Models\Bot;
use App\Models\BotHistory;
use App\Models\BotPosition;
use App\Models\BotWebhookEvent;
use App\Services\TradingBots\BotPositionCloseSyncService;
use App\Services\Exchanges\Contracts\ExchangeAdapter;
use App\Services\Exchanges\ExchangeManager;
use App\Services\TradingBots\BotWebhookService;
use App\Services\TradingBots\BotOrderExecutionService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Mockery\MockInterface;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

class TradingViewBotWebhookControllerTest extends TestCase
{
    use UsesMinimalTradingBotSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bootMinimalTradingBotSchema();
    }

    protected function webhookPayload(array $overrides = []): array
    {
        return array_merge([
            'timestamp' => now()->toISOString(),
        ], $overrides);
    }

    /**
     * A successful submission is not necessarily a confirmed fill. These
     * lifecycle fixtures must provide authoritative quantity/price evidence,
     * or the durable order pipeline correctly holds the OPEN for reconciliation.
     *
     * @param array<int, int|float|string> $fillPrices
     */
    protected function expectConfirmedMarketFills(ExchangeAdapter $adapter, array $fillPrices): void
    {
        $submitted = 0;

        $adapter->shouldReceive('placeMarketOrder')
            ->times(count($fillPrices))
            ->andReturnUsing(function ($account, array $order) use (&$submitted, $fillPrices): array {
                $price = (string) $fillPrices[$submitted];
                ++$submitted;

                return [
                    'ok' => true,
                    'status' => 'success',
                    'data' => [
                        'status' => 'FILLED',
                        'executedQty' => (string) ($order['quantity'] ?? '0'),
                        'avgPrice' => $price,
                        'orderId' => 'mock-confirmed-market-fill-' . $submitted,
                        'clientOrderId' => (string) ($order['client_order_id'] ?? ''),
                    ],
                ];
            });
    }

    protected function processWebhookEventFromResponse($response): BotWebhookEvent
    {
        $eventId = (int) (unhashid((string) $response->json('event_id'))[0] ?? 0);
        app(BotWebhookService::class)->processQueuedEvent($eventId);
        BotPosition::query()
            ->where('close_status', BotPosition::CLOSE_STATUS_PENDING_SYNC)
            ->get()
            ->each(fn (BotPosition $position) => app(BotPositionCloseSyncService::class)->sync($position));

        return BotWebhookEvent::query()->findOrFail($eventId);
    }

    public function test_primary_webhook_route_normalizes_tradingview_symbol_and_records_alert_history(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'symbol' => 'BTCUSDT',
            'webhook_url' => 'primary-token-1234567890abcdef',
            'webhook_id' => 'PRIMARY001',
        ]);

        $this->mock(BotOrderExecutionService::class, function (MockInterface $mock) {
            $mock->shouldReceive('execute')
                ->once()
                ->andReturn([
                    'status' => 'success',
                    'message' => 'Opened position successfully.',
                ]);
        });

        $response = $this
            ->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->postJson(route('tradingview-bots.webhook', $bot->webhook_url), $this->webhookPayload([
                'alert_id' => 'primary-open-001',
                'symbol' => 'BINANCE:BTCUSDT.P',
                'message' => 'Action: Long Entry',
                'side' => 'buy',
                'webhook_id' => $bot->webhook_id,
            ]));

        $response->assertStatus(202)
            ->assertJson([
                'success' => true,
                'status' => 'pending',
                'message' => 'Webhook accepted and queued for processing.',
            ]);

        $this->processWebhookEventFromResponse($response);
        $event = BotWebhookEvent::query()->sole();

        $this->assertSame($bot->id, $event->bot_id);
        $this->assertSame($bot->webhook_url, $event->webhook_token);
        $this->assertSame('BTCUSDT', $event->symbol);
        $this->assertSame('open', $event->action);
        $this->assertSame('buy', $event->side);
        $this->assertSame(BotWebhookEvent::STATUS_SUCCESS, $event->status);
        $this->assertNotNull($event->processed_at);
        $this->assertTrue(BotHistory::query()->where('bot_id', $bot->id)->where('type', 'alert')->where('name', 'alert_pending')->exists());
        $this->assertTrue(BotHistory::query()->where('bot_id', $bot->id)->where('type', 'alert')->where('name', 'alert_success')->exists());
    }

    public function test_connection_test_webhook_marks_bot_as_verified_without_executing_orders(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'status' => 0,
            'webhook_connection_status' => Bot::WEBHOOK_CONNECTION_PENDING,
            'webhook_verified_at' => null,
            'admin_activated_at' => null,
            'webhook_url' => 'connection-test-token-1234567890abcdef',
            'webhook_id' => 'CONTEST1',
        ]);

        $this->mock(BotOrderExecutionService::class, function (MockInterface $mock) {
            $mock->shouldNotReceive('execute');
        });

        $response = $this
            ->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->postJson(route('tradingview-bots.webhook', $bot->webhook_url), $this->webhookPayload([
                'alert_id' => 'connection-test-001',
                'symbol' => 'BTCUSDT',
                'message' => 'Action: Connection Test',
                'side' => 'buy',
                'webhook_id' => $bot->webhook_id,
            ]));

        $response->assertOk()
            ->assertJson([
                'success' => true,
                'status' => 'success',
                'message' => 'Connection test received. Enable the bot when you are ready to receive trading alerts.',
            ]);

        $bot->refresh();
        $event = BotWebhookEvent::query()->sole();

        $this->assertSame(Bot::WEBHOOK_CONNECTION_VERIFIED, $bot->webhook_connection_status);
        $this->assertNotNull($bot->webhook_verified_at);
        $this->assertSame(0, (int) $bot->status);
        $this->assertNull($bot->admin_activated_at);
        $this->assertSame('test', $event->action);
        $this->assertSame('buy', $event->side);
        $this->assertSame(BotWebhookEvent::STATUS_SUCCESS, $event->status);
    }

    public function test_active_multi_target_connection_test_updates_primary_target_and_legacy_snapshot_only(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $primaryAccount = $this->createExchangeApiKey($user, $exchange);
        $secondaryAccount = $this->createExchangeApiKey($user, $exchange, ['name' => 'Secondary Binance']);
        $awaitingFlat = [
            'bot_opened' => '2026-10-07 11:10:00',
            'bot_closed' => null,
            'position_sync_state' => Bot::POSITION_SYNC_AWAITING_FLAT,
            'inherited_position_type' => 'long',
        ];
        $bot = $this->createBot($user, $primaryAccount, array_merge([
            'status' => 1,
            'webhook_connection_status' => Bot::WEBHOOK_CONNECTION_PENDING,
            'webhook_verified_at' => null,
            'webhook_url' => 'multi-target-connection-test-token',
            'webhook_id' => 'MULTITEST1',
        ], $awaitingFlat));
        $primaryTarget = $bot->executionTargets()->create(array_merge([
            'exchange_api_key_id' => $primaryAccount->id,
            'investment_type' => $bot->investment_type,
            'compounding_percentage' => $bot->compounding_percentage,
            'order_size' => $bot->order_size,
            'leverage' => $bot->leverage,
            'enabled' => true,
        ], $awaitingFlat));
        $secondaryTarget = $bot->executionTargets()->create([
            'exchange_api_key_id' => $secondaryAccount->id,
            'investment_type' => $bot->investment_type,
            'compounding_percentage' => $bot->compounding_percentage,
            'order_size' => $bot->order_size,
            'leverage' => $bot->leverage,
            'enabled' => true,
            'bot_opened' => '2026-10-07 11:12:00',
            'bot_closed' => null,
            'position_sync_state' => Bot::POSITION_SYNC_AWAITING_FLAT,
            'inherited_position_type' => 'short',
        ]);
        $runtimeState = static fn ($model): array => [
            'bot_opened' => $model->fresh()->getRawOriginal('bot_opened'),
            'bot_closed' => $model->fresh()->getRawOriginal('bot_closed'),
            'position_sync_state' => $model->fresh()->getRawOriginal('position_sync_state'),
            'inherited_position_type' => $model->fresh()->getRawOriginal('inherited_position_type'),
        ];
        $secondarySnapshot = $runtimeState($secondaryTarget);
        $secondaryUpdatedAt = $secondaryTarget->fresh()->getRawOriginal('updated_at');
        $adapter = \Mockery::mock(ExchangeAdapter::class);
        $adapter->shouldReceive('position')->once()->andReturn([
            'ok' => true,
            'data' => ['positionAmt' => 0],
        ]);
        $manager = \Mockery::mock(ExchangeManager::class);
        $manager->shouldReceive('forAccount')
            ->once()
            ->withArgs(fn ($account) => (int) $account->id === (int) $primaryAccount->id)
            ->andReturn($adapter);
        $this->app->instance(ExchangeManager::class, $manager);
        $this->mock(BotOrderExecutionService::class, function (MockInterface $mock) {
            $mock->shouldNotReceive('execute');
        });

        Carbon::setTestNow('2026-10-07 11:15:00');
        try {
            $response = $this
                ->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
                ->postJson(route('tradingview-bots.webhook', $bot->webhook_url), $this->webhookPayload([
                    'alert_id' => 'multi-target-connection-test-001',
                    'symbol' => 'BTCUSDT',
                    'message' => 'Action: Connection Test',
                    'side' => 'buy',
                    'webhook_id' => $bot->webhook_id,
                ]));
        } finally {
            Carbon::setTestNow();
        }

        $response->assertOk()->assertJson([
            'success' => true,
            'status' => 'success',
            'message' => 'Connection test received. Bot is ready to receive trading alerts.',
        ]);
        $expected = [
            'bot_opened' => null,
            'bot_closed' => '2026-10-07 11:15:00',
            'position_sync_state' => Bot::POSITION_SYNC_READY,
            'inherited_position_type' => null,
        ];
        $this->assertSame($expected, $runtimeState($primaryTarget));
        $this->assertSame($expected, $runtimeState($bot));
        $this->assertSame($secondarySnapshot, $runtimeState($secondaryTarget));
        $this->assertSame($secondaryUpdatedAt, $secondaryTarget->fresh()->getRawOriginal('updated_at'));
    }

    public function test_bot_can_process_trading_alerts_without_connection_test(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'status' => 1,
            'webhook_connection_status' => Bot::WEBHOOK_CONNECTION_PENDING,
            'webhook_verified_at' => null,
            'admin_activated_at' => now()->subMinute(),
            'webhook_url' => 'pending-connection-token-1234567890',
            'webhook_id' => 'PENDTEST1',
        ]);

        $this->mock(BotOrderExecutionService::class, function (MockInterface $mock) {
            $mock->shouldReceive('execute')
                ->once()
                ->andReturn([
                    'status' => 'success',
                    'message' => 'Opened position successfully.',
                ]);
        });

        $response = $this
            ->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->postJson(route('tradingview-bots.webhook', $bot->webhook_url), $this->webhookPayload([
                'alert_id' => 'pending-open-001',
                'symbol' => 'BTCUSDT',
                'message' => 'Action: Long Entry',
                'side' => 'buy',
                'webhook_id' => $bot->webhook_id,
            ]));

        $response->assertStatus(202)
            ->assertJson([
                'success' => true,
                'status' => 'pending',
                'message' => 'Webhook accepted and queued for processing.',
            ]);

        $this->processWebhookEventFromResponse($response);
        $bot->refresh();
        $event = BotWebhookEvent::query()->sole();

        $this->assertSame(Bot::WEBHOOK_CONNECTION_PENDING, $bot->webhook_connection_status);
        $this->assertSame(1, (int) $bot->status);
        $this->assertSame(BotWebhookEvent::STATUS_SUCCESS, $event->status);
    }

    public function test_webhook_trade_processing_delegates_disabled_mode_failure_to_target_aware_executor(): void
    {
        $exchange = $this->createExchange([
            'name' => 'Binance Futures',
            'description' => 'Binance USD-M Futures',
        ]);
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange, [
            'is_live' => false,
        ]);
        $bot = $this->createBot($user, $account, [
            'status' => 1,
            'webhook_url' => 'disabled-mode-webhook-token-1234567890',
            'webhook_id' => 'MODEOFF01',
        ]);

        DB::table('settings')->updateOrInsert(
            ['key' => 'exchange_' . $exchange->id],
            ['value' => json_encode([
                'enabled' => true,
                'testnet_enabled' => false,
                'live_enabled' => true,
                'testnet_base_url' => 'https://testnet.binancefuture.com',
                'demo_base_url' => 'https://demo-fapi.binance.com',
                'live_base_url' => 'https://fapi.binance.com',
                'ca_bundle_path' => '',
                'ssl_verify' => true,
            ])]
        );

        $this->mock(BotOrderExecutionService::class, function (MockInterface $mock) {
            $mock->shouldReceive('execute')
                ->once()
                ->andReturn([
                    'status' => 'failed',
                    'message' => 'Testnet / demo trading is disabled by admin settings.',
                ]);
        });

        $response = $this
            ->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->postJson(route('tradingview-bots.webhook', $bot->webhook_url), $this->webhookPayload([
                'alert_id' => 'disabled-mode-open-001',
                'symbol' => 'BTCUSDT',
                'message' => 'Action: Long Entry',
                'side' => 'buy',
                'webhook_id' => $bot->webhook_id,
            ]));

        $response->assertStatus(202)
            ->assertJson([
                'success' => true,
                'status' => 'pending',
                'message' => 'Webhook accepted and queued for processing.',
            ]);

        $event = $this->processWebhookEventFromResponse($response);

        $this->assertSame(BotWebhookEvent::STATUS_FAILED, $event->status);
        $this->assertSame(
            'Testnet / demo trading is disabled by admin settings.',
            $event->status_message
        );
    }

    public function test_oneway_bot_can_close_a_long_position_and_later_open_a_short_position(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'status' => 1,
            'bot_type' => 'oneway',
            'webhook_url' => 'oneway-sequence-token-1234567890abcdef',
            'order_size' => 1000,
            'leverage' => 10,
        ]);

        $adapter = \Mockery::mock(ExchangeAdapter::class);
        $adapter->shouldReceive('supportsNativeProtectionOrders')->once()->andReturnFalse();
        $adapter->shouldReceive('position')->times(3)->andReturn(
            ['data' => ['positionAmt' => 0]],
            ['data' => ['positionAmt' => 0.02]],
            ['data' => ['positionAmt' => 0]]
        );
        $adapter->shouldReceive('changeLeverage')->times(2)->andReturn(['ok' => true]);
        $adapter->shouldReceive('latestPrice')->times(2)->andReturn('50000', '49000');
        $adapter->shouldReceive('symbolInfo')->times(3)->andReturn([
            'filters' => [
                [
                    'filterType' => 'MARKET_LOT_SIZE',
                    'minQty' => '0.001',
                    'maxQty' => '1000',
                    'stepSize' => '0.001',
                ],
                [
                    'filterType' => 'MIN_NOTIONAL',
                    'notional' => '5',
                ],
            ],
        ]);
        $this->expectConfirmedMarketFills($adapter, [50000, 50500, 49000]);
        $adapter->shouldReceive('closeOrderDetails')->once()->andReturn([
            'ok' => true,
            'status' => 'success',
            'data' => [
                'price_exit' => 50500.0,
                'net_pnl' => 10.0,
                'fee_total' => 0.0,
                'fee_asset' => 'USDT',
                'exchange_order_id' => 'close-order-oneway-seq-1',
                'client_order_id' => 'close-client-oneway-seq-1',
            ],
        ]);

        $manager = \Mockery::mock(ExchangeManager::class);
        $manager->shouldReceive('forAccount')->atLeast()->once()->andReturn($adapter);
        $this->app->instance(ExchangeManager::class, $manager);

        $openedLong = $this
            ->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->postJson(route('tradingview-bots.webhook', $bot->webhook_url), $this->webhookPayload([
                'alert_id' => 'oneway-sequence-open-long-001',
                'timestamp' => '2026-04-18T12:00:00Z',
                'symbol' => 'BTCUSDT',
                'message' => 'Action: Long Entry',
                'side' => 'buy',
                'webhook_id' => $bot->webhook_id,
            ]));

        $openedLong->assertStatus(202)->assertJson([
            'success' => true,
            'status' => 'pending',
            'message' => 'Webhook accepted and queued for processing.',
        ]);
        $initialOpenEvent = $this->processWebhookEventFromResponse($openedLong);
        $this->assertSame(
            BotWebhookEvent::STATUS_SUCCESS,
            $initialOpenEvent->status,
            (string) $initialOpenEvent->status_message
        );

        $closedLong = $this
            ->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->postJson(route('tradingview-bots.webhook', $bot->webhook_url), $this->webhookPayload([
                'alert_id' => 'oneway-sequence-close-long-001',
                'timestamp' => '2026-04-18T12:00:05Z',
                'symbol' => 'BTCUSDT',
                'message' => 'Action: Long Exit',
                'side' => 'sell',
                'webhook_id' => $bot->webhook_id,
            ]));

        $this->assertSame(202, $closedLong->status(), json_encode($closedLong->json(), JSON_UNESCAPED_SLASHES));

        $closedLong->assertStatus(202)->assertJson([
            'success' => true,
            'status' => 'pending',
            'message' => 'Webhook accepted and queued for processing.',
        ]);
        $this->processWebhookEventFromResponse($closedLong);

        $this->travel(6)->seconds();

        $openedShort = $this
            ->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->postJson(route('tradingview-bots.webhook', $bot->webhook_url), $this->webhookPayload([
                'alert_id' => 'oneway-sequence-open-short-001',
                'timestamp' => '2026-04-18T12:00:10Z',
                'symbol' => 'BTCUSDT',
                'message' => 'Action: Short Entry',
                'side' => 'sell',
                'webhook_id' => $bot->webhook_id,
            ]));

        $openedShort->assertStatus(202)->assertJson([
            'success' => true,
            'status' => 'pending',
            'message' => 'Webhook accepted and queued for processing.',
        ]);
        $this->processWebhookEventFromResponse($openedShort);

        $positions = BotPosition::query()->where('bot_id', $bot->id)->orderBy('id')->get();
        $events = BotWebhookEvent::query()->where('bot_id', $bot->id)->orderBy('id')->get();

        $this->assertCount(2, $positions);
        $this->assertSame('long', $positions[0]->type);
        $this->assertNotNull($positions[0]->price_exit);
        $this->assertSame(BotPosition::CLOSE_SOURCE_BOT_SIGNAL, $positions[0]->close_source);
        $this->assertSame('short', $positions[1]->type);
        $this->assertNull($positions[1]->price_exit);
        $this->assertNull($positions[1]->close_source);
        $this->assertCount(3, $events);
        $this->assertSame(
            ['success', 'success', 'success'],
            $events->pluck('status')->all()
        );
        $this->assertSame(3, BotHistory::query()->where('bot_id', $bot->id)->where('type', 'alert')->where('name', 'alert_success')->count());
    }

    public function test_oneway_bot_enforces_five_second_cooldown_before_reopen(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'status' => 1,
            'bot_type' => 'oneway',
            'webhook_url' => 'oneway-cooldown-token-1234567890abcdef',
            'order_size' => 1000,
            'leverage' => 10,
        ]);

        $adapter = \Mockery::mock(ExchangeAdapter::class);
        // CLOSE cleanup must check capability before touching native protection.
        $adapter->shouldReceive('supportsNativeProtectionOrders')->once()->andReturnFalse();
        $adapter->shouldReceive('position')->times(2)->andReturn(
            ['data' => ['positionAmt' => 0]],
            ['data' => ['positionAmt' => 0.02]]
        );
        $adapter->shouldReceive('changeLeverage')->once()->andReturn(['ok' => true]);
        $adapter->shouldReceive('latestPrice')->once()->andReturn('50000');
        $adapter->shouldReceive('symbolInfo')->times(2)->andReturn([
            'filters' => [
                [
                    'filterType' => 'MARKET_LOT_SIZE',
                    'minQty' => '0.001',
                    'maxQty' => '1000',
                    'stepSize' => '0.001',
                ],
                [
                    'filterType' => 'MIN_NOTIONAL',
                    'notional' => '5',
                ],
            ],
        ]);
        $this->expectConfirmedMarketFills($adapter, [50000, 50500]);
        $adapter->shouldReceive('closeOrderDetails')->once()->andReturn([
            'ok' => true,
            'status' => 'success',
            'data' => [
                'price_exit' => 50500.0,
                'net_pnl' => 10.0,
                'fee_total' => 0.0,
                'fee_asset' => 'USDT',
                'exchange_order_id' => 'close-order-oneway-cooldown-1',
                'client_order_id' => 'close-client-oneway-cooldown-1',
            ],
        ]);

        $manager = \Mockery::mock(ExchangeManager::class);
        $manager->shouldReceive('forAccount')->atLeast()->once()->andReturn($adapter);
        $this->app->instance(ExchangeManager::class, $manager);

        $openedLong = $this
            ->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->postJson(route('tradingview-bots.webhook', $bot->webhook_url), $this->webhookPayload([
                'alert_id' => 'oneway-cooldown-open-long-001',
                'timestamp' => '2026-04-18T12:00:00Z',
                'symbol' => 'BTCUSDT',
                'message' => 'Action: Long Entry',
                'side' => 'buy',
                'webhook_id' => $bot->webhook_id,
            ]));

        $openedLong->assertStatus(202)->assertJson([
            'success' => true,
            'status' => 'pending',
            'message' => 'Webhook accepted and queued for processing.',
        ]);
        $initialOpenEvent = $this->processWebhookEventFromResponse($openedLong);
        $this->assertSame(
            BotWebhookEvent::STATUS_SUCCESS,
            $initialOpenEvent->status,
            (string) $initialOpenEvent->status_message
        );

        $closedLong = $this
            ->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->postJson(route('tradingview-bots.webhook', $bot->webhook_url), $this->webhookPayload([
                'alert_id' => 'oneway-cooldown-close-long-001',
                'timestamp' => '2026-04-18T12:00:05Z',
                'symbol' => 'BTCUSDT',
                'message' => 'Action: Long Exit',
                'side' => 'sell',
                'webhook_id' => $bot->webhook_id,
            ]));

        $this->assertSame(202, $closedLong->status(), json_encode($closedLong->json(), JSON_UNESCAPED_SLASHES));

        $closedLong->assertStatus(202)->assertJson([
            'success' => true,
            'status' => 'pending',
            'message' => 'Webhook accepted and queued for processing.',
        ]);
        $this->processWebhookEventFromResponse($closedLong);

        $openedShortTooSoon = $this
            ->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->postJson(route('tradingview-bots.webhook', $bot->webhook_url), $this->webhookPayload([
                'alert_id' => 'oneway-cooldown-open-short-too-soon-001',
                'timestamp' => '2026-04-18T12:00:06Z',
                'symbol' => 'BTCUSDT',
                'message' => 'Action: Short Entry',
                'side' => 'sell',
                'webhook_id' => $bot->webhook_id,
            ]));

        $openedShortTooSoon->assertStatus(202)
            ->assertJsonPath('status', 'pending')
            ->assertJsonPath('success', true);
        $openedShortEvent = $this->processWebhookEventFromResponse($openedShortTooSoon);
        $this->assertStringContainsString(
            'Cooldown active after close',
            (string) $openedShortEvent->status_message
        );

        $positions = BotPosition::query()->where('bot_id', $bot->id)->orderBy('id')->get();
        $events = BotWebhookEvent::query()->where('bot_id', $bot->id)->orderBy('id')->get();

        $this->assertCount(1, $positions);
        $this->assertSame('long', $positions[0]->type);
        $this->assertNotNull($positions[0]->price_exit);
        $this->assertSame(BotPosition::CLOSE_SOURCE_BOT_SIGNAL, $positions[0]->close_source);
        $this->assertCount(3, $events);
        $this->assertSame(
            ['success', 'success', 'ignored'],
            $events->pluck('status')->all()
        );
    }

    public function test_oneway_bot_rejects_reverse_signal(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'status' => 1,
            'bot_type' => 'oneway',
            'webhook_url' => 'oneway-reverse-reject-token-1234567890',
            'webhook_id' => 'ONEWAYREV01',
        ]);

        $this->mock(BotOrderExecutionService::class, function (MockInterface $mock) {
            $mock->shouldNotReceive('execute');
        });

        $response = $this
            ->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->postJson(route('tradingview-bots.webhook', $bot->webhook_url), $this->webhookPayload([
                'alert_id' => 'oneway-reverse-reject-001',
                'symbol' => 'BTCUSDT',
                'message' => 'Action: Long Reverse',
                'side' => 'sell',
                'webhook_id' => $bot->webhook_id,
            ]));

        $response->assertStatus(422)
            ->assertJson([
                'success' => false,
                'status' => 'failed',
                'message' => 'Webhook Error: Reverse signals are only allowed for reversal bots.',
            ]);
    }

    public function test_reversal_bot_close_signal_auto_reopens_opposite_position(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'status' => 1,
            'bot_type' => 'reversal',
            'webhook_url' => 'reversal-close-only-token-1234567890',
            'order_size' => 1000,
            'leverage' => 10,
        ]);

        $adapter = \Mockery::mock(ExchangeAdapter::class);
        // CLOSE cleanup must check capability before touching native protection.
        $adapter->shouldReceive('supportsNativeProtectionOrders')->once()->andReturnFalse();
        $adapter->shouldReceive('position')->times(3)->andReturn(
            ['data' => ['positionAmt' => 0]],
            ['data' => ['positionAmt' => 0.02]],
            ['data' => ['positionAmt' => 0]]
        );
        $adapter->shouldReceive('changeLeverage')->times(2)->andReturn(['ok' => true]);
        $adapter->shouldReceive('latestPrice')->times(2)->andReturn('50000', '49000');
        $adapter->shouldReceive('symbolInfo')->times(3)->andReturn([
            'filters' => [
                [
                    'filterType' => 'MARKET_LOT_SIZE',
                    'minQty' => '0.001',
                    'maxQty' => '1000',
                    'stepSize' => '0.001',
                ],
                [
                    'filterType' => 'MIN_NOTIONAL',
                    'notional' => '5',
                ],
            ],
        ]);
        $this->expectConfirmedMarketFills($adapter, [50000, 50500, 49000]);
        $adapter->shouldReceive('closeOrderDetails')->once()->andReturn([
            'ok' => true,
            'status' => 'success',
            'data' => [
                'price_exit' => 50500.0,
                'net_pnl' => 10.0,
                'fee_total' => 0.0,
                'fee_asset' => 'USDT',
                'exchange_order_id' => 'close-order-reversal-auto-1',
                'client_order_id' => 'close-client-reversal-auto-1',
            ],
        ]);

        $manager = \Mockery::mock(ExchangeManager::class);
        $manager->shouldReceive('forAccount')->atLeast()->once()->andReturn($adapter);
        $this->app->instance(ExchangeManager::class, $manager);

        $openedLong = $this
            ->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->postJson(route('tradingview-bots.webhook', $bot->webhook_url), $this->webhookPayload([
                'alert_id' => 'reversal-close-only-open-001',
                'timestamp' => '2026-04-18T12:00:00Z',
                'symbol' => 'BTCUSDT',
                'message' => 'Action: Long Entry',
                'side' => 'buy',
                'webhook_id' => $bot->webhook_id,
            ]));

        $openedLong->assertStatus(202)->assertJson([
            'success' => true,
            'status' => 'pending',
            'message' => 'Webhook accepted and queued for processing.',
        ]);
        $initialOpenEvent = $this->processWebhookEventFromResponse($openedLong);
        $this->assertSame(
            BotWebhookEvent::STATUS_SUCCESS,
            $initialOpenEvent->status,
            (string) $initialOpenEvent->status_message
        );

        $closedLong = $this
            ->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->postJson(route('tradingview-bots.webhook', $bot->webhook_url), $this->webhookPayload([
                'alert_id' => 'reversal-close-only-close-001',
                'timestamp' => '2026-04-18T12:00:05Z',
                'symbol' => 'BTCUSDT',
                'message' => 'Action: Long Exit',
                'side' => 'sell',
                'webhook_id' => $bot->webhook_id,
            ]));

        $this->assertSame(202, $closedLong->status(), json_encode($closedLong->json(), JSON_UNESCAPED_SLASHES));

        $closedLong->assertStatus(202)->assertJson([
            'success' => true,
            'status' => 'pending',
            'message' => 'Webhook accepted and queued for processing.',
        ]);
        $this->processWebhookEventFromResponse($closedLong);

        $positions = BotPosition::query()->where('bot_id', $bot->id)->orderBy('id')->get();
        $events = BotWebhookEvent::query()->where('bot_id', $bot->id)->orderBy('id')->get();

        $this->assertCount(2, $positions);
        $this->assertSame('long', $positions[0]->type);
        $this->assertNotNull($positions[0]->price_exit);
        $this->assertSame(BotPosition::CLOSE_SOURCE_BOT_SIGNAL, $positions[0]->close_source);
        $this->assertSame('short', $positions[1]->type);
        $this->assertNull($positions[1]->price_exit);
        $this->assertNull($positions[1]->close_source);
        $this->assertCount(2, $events);
        $this->assertSame(
            ['success', 'success'],
            $events->pluck('status')->all()
        );
    }

    public function test_reversal_bot_close_only_signal_closes_and_stays_flat(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'status' => 1,
            'bot_type' => 'reversal',
            'webhook_url' => 'reversal-close-only-stop-token-1234567890',
            'order_size' => 1000,
            'leverage' => 10,
        ]);

        $adapter = \Mockery::mock(ExchangeAdapter::class);
        // CLOSE cleanup must check capability before touching native protection.
        $adapter->shouldReceive('supportsNativeProtectionOrders')->once()->andReturnFalse();
        $adapter->shouldReceive('position')->times(2)->andReturn(
            ['data' => ['positionAmt' => 0]],
            ['data' => ['positionAmt' => 0.02]]
        );
        $adapter->shouldReceive('changeLeverage')->once()->andReturn(['ok' => true]);
        $adapter->shouldReceive('latestPrice')->once()->andReturn('50000');
        $adapter->shouldReceive('symbolInfo')->times(2)->andReturn([
            'filters' => [
                [
                    'filterType' => 'MARKET_LOT_SIZE',
                    'minQty' => '0.001',
                    'maxQty' => '1000',
                    'stepSize' => '0.001',
                ],
                [
                    'filterType' => 'MIN_NOTIONAL',
                    'notional' => '5',
                ],
            ],
        ]);
        $this->expectConfirmedMarketFills($adapter, [50000, 50500]);
        $adapter->shouldReceive('closeOrderDetails')->once()->andReturn([
            'ok' => true,
            'status' => 'success',
            'data' => [
                'price_exit' => 50500.0,
                'net_pnl' => 10.0,
                'fee_total' => 0.0,
                'fee_asset' => 'USDT',
                'exchange_order_id' => 'close-order-reversal-close-only-1',
                'client_order_id' => 'close-client-reversal-close-only-1',
            ],
        ]);

        $manager = \Mockery::mock(ExchangeManager::class);
        $manager->shouldReceive('forAccount')->atLeast()->once()->andReturn($adapter);
        $this->app->instance(ExchangeManager::class, $manager);

        $openedLong = $this
            ->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->postJson(route('tradingview-bots.webhook', $bot->webhook_url), $this->webhookPayload([
                'alert_id' => 'reversal-close-only-stop-open-001',
                'timestamp' => '2026-04-20T12:00:00Z',
                'symbol' => 'BTCUSDT',
                'message' => 'Action: Long Entry',
                'side' => 'buy',
                'webhook_id' => $bot->webhook_id,
            ]));

        $openedLong->assertStatus(202)->assertJson([
            'success' => true,
            'status' => 'pending',
            'message' => 'Webhook accepted and queued for processing.',
        ]);
        $initialOpenEvent = $this->processWebhookEventFromResponse($openedLong);
        $this->assertSame(
            BotWebhookEvent::STATUS_SUCCESS,
            $initialOpenEvent->status,
            (string) $initialOpenEvent->status_message
        );

        $closedLongOnly = $this
            ->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->postJson(route('tradingview-bots.webhook', $bot->webhook_url), $this->webhookPayload([
                'alert_id' => 'reversal-close-only-stop-close-001',
                'timestamp' => '2026-04-20T12:00:05Z',
                'symbol' => 'BTCUSDT',
                'message' => 'Action: Long Exit Only',
                'side' => 'sell',
                'webhook_id' => $bot->webhook_id,
            ]));

        $this->assertSame(202, $closedLongOnly->status(), json_encode($closedLongOnly->json(), JSON_UNESCAPED_SLASHES));

        $closedLongOnly->assertStatus(202)->assertJson([
            'success' => true,
            'status' => 'pending',
            'message' => 'Webhook accepted and queued for processing.',
        ]);
        $this->processWebhookEventFromResponse($closedLongOnly);

        $positions = BotPosition::query()->where('bot_id', $bot->id)->orderBy('id')->get();
        $events = BotWebhookEvent::query()->where('bot_id', $bot->id)->orderBy('id')->get();
        $bot->refresh();

        $this->assertCount(1, $positions);
        $this->assertSame('long', $positions[0]->type);
        $this->assertNotNull($positions[0]->price_exit);
        $this->assertSame(BotPosition::CLOSE_SOURCE_BOT_SIGNAL, $positions[0]->close_source);
        $this->assertNull($bot->activePosition()->first());
        $this->assertNull($bot->bot_opened);
        $this->assertNotNull($bot->bot_closed);
        $this->assertCount(2, $events);
        $this->assertSame(
            ['success', 'success'],
            $events->pluck('status')->all()
        );
    }

    public function test_oneway_bot_rejects_reversal_close_only_signal(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'status' => 1,
            'bot_type' => 'oneway',
            'webhook_url' => 'oneway-close-only-reject-token-1234567890',
        ]);

        $this->mock(BotOrderExecutionService::class, function (MockInterface $mock) {
            $mock->shouldNotReceive('execute');
        });

        $response = $this
            ->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->postJson(route('tradingview-bots.webhook', $bot->webhook_url), $this->webhookPayload([
                'alert_id' => 'oneway-close-only-reject-001',
                'symbol' => 'BTCUSDT',
                'message' => 'Action: Long Exit Only',
                'side' => 'sell',
                'webhook_id' => $bot->webhook_id,
            ]));

        $response->assertStatus(422)
            ->assertJson([
                'success' => false,
                'status' => 'failed',
                'message' => 'Webhook Error: Reversal close-only signals are only allowed for reversal bots.',
            ]);
    }

    public function test_reversal_bot_rejects_generic_close_position_payload(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'status' => 1,
            'bot_type' => 'reversal',
            'webhook_url' => 'reversal-generic-close-token-1234567890',
        ]);

        $closedLong = $this
            ->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->postJson(route('tradingview-bots.webhook', $bot->webhook_url), $this->webhookPayload([
                'alert_id' => 'reversal-generic-close-001',
                'timestamp' => '2026-04-18T12:00:05Z',
                'symbol' => 'BTCUSDT',
                'message' => 'Action: Close Position',
                'side' => 'sell',
                'webhook_id' => $bot->webhook_id,
            ]));

        $closedLong->assertStatus(422)->assertJson([
            'success' => false,
            'status' => 'failed',
            'message' => 'Webhook Error: Invalid action for given side/state.',
        ]);
    }

    public function test_legacy_hash_webhook_route_is_disabled_by_default(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'hash' => 'legacyhash12345',
            'webhook_id' => 'LEGACY001',
            'bot_opened' => now(),
        ]);

        $this->mock(BotOrderExecutionService::class, function (MockInterface $mock) {
            $mock->shouldNotReceive('execute');
        });

        $response = $this
            ->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->postJson(route('tradingview-bots.webhook.legacy', $bot->hash), $this->webhookPayload([
                'symbol' => 'BTCUSDT',
                'alert_id' => 'legacy-disabled-001',
                'message' => 'Action: Short Exit',
                'side' => 'buy',
                'webhook_id' => $bot->webhook_id,
            ]));

        $response->assertStatus(410)
            ->assertJson([
                'success' => false,
                'status' => 'failed',
                'message' => 'Legacy TradingView webhook route is disabled. Update this bot to the primary webhook URL.',
            ]);

        $this->assertSame(0, BotWebhookEvent::count());
    }

    public function test_legacy_hash_webhook_route_can_be_reenabled_via_config(): void
    {
        config()->set('trading_bots.legacy_hash_webhook_enabled', true);

        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'hash' => 'legacyhash12345',
            'webhook_id' => 'LEGACY001',
            'bot_opened' => now(),
        ]);

        BotPosition::query()->create([
            'bot_id' => $bot->id,
            'side' => 'sell',
            'type' => 'short',
            'price_entry' => 50000,
            'price_exit' => null,
            'contracts' => 0.1,
            'pnl' => 0,
            'opening_data' => ['status' => 'open'],
            'closing_data' => null,
            'is_manual_close' => false,
            'close_source' => null,
        ]);

        $this->mock(BotOrderExecutionService::class, function (MockInterface $mock) {
            $mock->shouldReceive('execute')
                ->once()
                ->andReturn([
                    'status' => 'success',
                    'message' => 'Closed position successfully.',
                ]);
        });

        $response = $this
            ->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->postJson(route('tradingview-bots.webhook.legacy', $bot->hash), $this->webhookPayload([
                'symbol' => 'BTCUSDT',
                'alert_id' => 'legacy-close-001',
                'message' => 'Action: Short Exit',
                'side' => 'buy',
                'webhook_id' => $bot->webhook_id,
            ]));

        $response->assertStatus(202)
            ->assertJson([
                'success' => true,
                'status' => 'pending',
                'message' => 'Webhook accepted and queued for processing.',
            ]);

        $this->processWebhookEventFromResponse($response);
        $event = BotWebhookEvent::query()->sole();

        $this->assertSame($bot->hash, $event->webhook_token);
        $this->assertSame('close', $event->action);
        $this->assertSame('buy', $event->side);
        $this->assertSame(BotWebhookEvent::STATUS_SUCCESS, $event->status);
    }

    public function test_webhook_whitelist_uses_configured_cidr_ranges(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'webhook_url' => 'cidr-token-1234567890abcdef1234567890',
            'webhook_id' => 'CIDR0001',
        ]);

        app(\App\Services\TradingBots\BotSettingsService::class)->update([
            'webhook_ip_whitelist_enabled' => true,
            'tradingview_allowed_cidrs' => '203.0.113.0/24',
        ]);

        $this->mock(BotOrderExecutionService::class, function (MockInterface $mock) {
            $mock->shouldNotReceive('execute');
        });

        $response = $this
            ->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->postJson(route('tradingview-bots.webhook', $bot->webhook_url), $this->webhookPayload([
                'symbol' => 'BTCUSDT',
                'alert_id' => 'cidr-open-001',
                'message' => 'Action: Long Entry',
                'side' => 'buy',
                'webhook_id' => $bot->webhook_id,
            ]));

        $response->assertStatus(403)
            ->assertJson([
                'success' => false,
                'status' => 'failed',
                'message' => 'Unauthorized IP address.',
            ]);

        $this->assertSame(0, BotWebhookEvent::count());
        $this->assertTrue(
            BotHistory::query()
                ->where('bot_id', $bot->id)
                ->where('type', 'alert')
                ->where('name', 'alert_failed')
                ->where('description', 'like', '%Unauthorized IP address%')
                ->where('description', 'like', '%request_ip: 127.0.0.1%')
                ->exists()
        );
    }

    public function test_webhook_whitelist_blocks_unauthorized_ip_in_local_environment(): void
    {
        $this->app['env'] = 'local';

        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'webhook_url' => 'local-cidr-token-1234567890abcdef123',
            'webhook_id' => 'LCIDR001',
        ]);

        app(\App\Services\TradingBots\BotSettingsService::class)->update([
            'webhook_ip_whitelist_enabled' => true,
            'tradingview_allowed_cidrs' => '203.0.113.0/24',
        ]);

        $this->mock(BotOrderExecutionService::class, function (MockInterface $mock) {
            $mock->shouldNotReceive('execute');
        });

        $response = $this
            ->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->postJson(route('tradingview-bots.webhook', $bot->webhook_url), $this->webhookPayload([
                'symbol' => 'BTCUSDT',
                'alert_id' => 'local-cidr-open-001',
                'message' => 'Action: Long Entry',
                'side' => 'buy',
                'webhook_id' => $bot->webhook_id,
            ]));

        $response->assertStatus(403)
            ->assertJson([
                'success' => false,
                'status' => 'failed',
                'message' => 'Unauthorized IP address.',
            ]);

        $this->assertSame(0, BotWebhookEvent::count());
    }

    public function test_webhook_whitelist_skips_ip_check_when_no_cidrs_are_configured(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'webhook_url' => 'cidr-empty-token-1234567890abcdef1234',
        ]);

        app(\App\Services\TradingBots\BotSettingsService::class)->update([
            'webhook_ip_whitelist_enabled' => true,
            'tradingview_allowed_cidrs' => '',
        ]);

        $this->mock(BotOrderExecutionService::class, function (MockInterface $mock) {
            $mock->shouldReceive('execute')
                ->once()
                ->andReturn([
                    'status' => 'success',
                    'message' => 'Opened position successfully.',
                ]);
        });

        $response = $this
            ->withServerVariables(['REMOTE_ADDR' => '198.51.100.12'])
            ->postJson(route('tradingview-bots.webhook', $bot->webhook_url), $this->webhookPayload([
                'symbol' => 'BTCUSDT',
                'alert_id' => 'cidr-empty-open-001',
                'message' => 'Action: Long Entry',
                'side' => 'buy',
                'webhook_id' => $bot->webhook_id,
            ]));

        $response->assertStatus(202)
            ->assertJson([
                'success' => true,
                'status' => 'pending',
                'message' => 'Webhook accepted and queued for processing.',
            ]);

        $this->processWebhookEventFromResponse($response);
    }

    public function test_invalid_webhook_token_records_failed_attempt_for_matching_webhook_id(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'webhook_url' => 'valid-token-for-different-route-123456',
            'webhook_id' => 'TOKN0001',
        ]);

        $this->mock(BotOrderExecutionService::class, function (MockInterface $mock) {
            $mock->shouldNotReceive('execute');
        });

        $response = $this
            ->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->postJson(route('tradingview-bots.webhook', 'invalid-webhook-token-404'), $this->webhookPayload([
                'alert_id' => 'invalid-token-001',
                'symbol' => 'BTCUSDT',
                'message' => 'Action: Long Entry',
                'side' => 'buy',
                'webhook_id' => $bot->webhook_id,
            ]));

        $response->assertStatus(404)
            ->assertJson([
                'success' => false,
                'status' => 'failed',
                'message' => 'Webhook token was not found.',
            ]);

        $this->assertSame(0, BotWebhookEvent::count());
        $this->assertTrue(
            BotHistory::query()
                ->where('bot_id', $bot->id)
                ->where('type', 'alert')
                ->where('name', 'alert_failed')
                ->where('description', 'like', '%Invalid webhook token%')
                ->exists()
        );
    }

    public function test_webhook_whitelist_allows_authorized_ip_addresses(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'webhook_url' => 'cidr-allowed-token-1234567890abcdef123',
        ]);

        app(\App\Services\TradingBots\BotSettingsService::class)->update([
            'webhook_ip_whitelist_enabled' => true,
            'tradingview_allowed_cidrs' => '127.0.0.0/24',
        ]);

        $this->mock(BotOrderExecutionService::class, function (MockInterface $mock) {
            $mock->shouldReceive('execute')
                ->once()
                ->andReturn([
                    'status' => 'success',
                    'message' => 'Opened position successfully.',
                ]);
        });

        $response = $this
            ->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->postJson(route('tradingview-bots.webhook', $bot->webhook_url), $this->webhookPayload([
                'symbol' => 'BTCUSDT',
                'alert_id' => 'cidr-allowed-open-001',
                'message' => 'Action: Long Entry',
                'side' => 'buy',
                'webhook_id' => $bot->webhook_id,
            ]));

        $response->assertStatus(202)
            ->assertJson([
                'success' => true,
                'status' => 'pending',
                'message' => 'Webhook accepted and queued for processing.',
            ]);

        $this->processWebhookEventFromResponse($response);
    }

    public function test_rejects_new_webhook_when_pending_event_exists_without_persisting_duplicate(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'webhook_url' => 'pending-token-1234567890abcdef',
            'webhook_id' => 'PENDING01',
        ]);

        BotWebhookEvent::query()->create([
            'bot_id' => $bot->id,
            'alert_id' => 'pending-existing-001',
            'webhook_token' => $bot->webhook_url,
            'webhook_id' => $bot->webhook_id,
            'symbol' => 'BTCUSDT',
            'action' => 'open',
            'side' => 'buy',
            'payload' => ['symbol' => 'BTCUSDT'],
            'status' => BotWebhookEvent::STATUS_PENDING,
            'received_at' => now(),
        ]);

        $response = $this
            ->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->postJson(route('tradingview-bots.webhook', $bot->webhook_url), $this->webhookPayload([
                'symbol' => 'BTCUSDT',
                'alert_id' => 'pending-incoming-001',
                'message' => 'Action: Long Entry',
                'side' => 'buy',
                'webhook_id' => $bot->webhook_id,
            ]));

        $response->assertStatus(202)
            ->assertJson([
                'success' => true,
                'status' => 'pending',
                'message' => 'Webhook accepted and queued for processing.',
            ]);

        $this->assertSame(2, BotWebhookEvent::count());
    }

    public function test_requires_alert_id_in_webhook_payload(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'webhook_url' => 'missing-alert-id-token',
            'webhook_id' => 'STRICT000',
        ]);

        $this->mock(BotOrderExecutionService::class, function (MockInterface $mock) {
            $mock->shouldNotReceive('execute');
        });

        $response = $this
            ->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->postJson(route('tradingview-bots.webhook', $bot->webhook_url), $this->webhookPayload([
                'symbol' => 'BTCUSDT',
                'message' => 'Action: Long Entry',
                'side' => 'buy',
                'webhook_id' => $bot->webhook_id,
            ]));

        $response->assertStatus(422)
            ->assertJson([
                'success' => false,
                'status' => 'failed',
                'message' => 'Missing field: alert_id',
            ]);

        $this->assertSame(0, BotWebhookEvent::count());
    }

    public function test_requires_timestamp_in_webhook_payload(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'webhook_url' => 'missing-timestamp-token',
        ]);

        $this->mock(BotOrderExecutionService::class, function (MockInterface $mock) {
            $mock->shouldNotReceive('execute');
        });

        $response = $this
            ->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->postJson(route('tradingview-bots.webhook', $bot->webhook_url), [
                'alert_id' => 'missing-timestamp-001',
                'symbol' => 'BTCUSDT',
                'message' => 'Action: Long Entry',
                'side' => 'buy',
                'webhook_id' => $bot->webhook_id,
            ]);

        $response->assertStatus(422)
            ->assertJson([
                'success' => false,
                'status' => 'failed',
                'message' => 'Missing field: timestamp',
            ]);

        $this->assertSame(0, BotWebhookEvent::count());
    }

    public function test_reuses_existing_terminal_event_for_duplicate_alert_id(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'webhook_url' => 'duplicate-alert-token',
            'webhook_id' => 'DUPL0001',
        ]);

        // Keep the real webhook and order services; fake only the exchange.
        $adapter = \Mockery::mock(ExchangeAdapter::class);
        $adapter->shouldReceive('supportsNativeProtectionOrders')->once()->andReturnFalse();
        $adapter->shouldReceive('position')->once()->andReturn(['ok' => true, 'data' => ['positionAmt' => 0]]);
        $adapter->shouldReceive('changeLeverage')->once()->andReturn(['ok' => true]);
        $adapter->shouldReceive('latestPrice')->once()->andReturn('50000');
        $adapter->shouldReceive('symbolInfo')->once()->andReturn([
            'filters' => [
                ['filterType' => 'MARKET_LOT_SIZE', 'minQty' => '0.001', 'maxQty' => '1000', 'stepSize' => '0.001'],
                ['filterType' => 'MIN_NOTIONAL', 'notional' => '5'],
            ],
        ]);
        $adapter->shouldReceive('placeMarketOrder')->once()->andReturnUsing(function ($actualAccount, array $order) use ($account): array {
            $this->assertSame($account->id, $actualAccount->id);
            $this->assertSame('BTCUSDT', $order['symbol']);
            $this->assertSame('BUY', strtoupper($order['side']));
            $this->assertGreaterThan(0, (float) $order['quantity']);
            $this->assertFalse((bool) ($order['reduce_only'] ?? false));
            $this->assertNotEmpty($order['client_order_id']);

            return ['ok' => true, 'status' => 'success', 'data' => [
                'status' => 'FILLED', 'executedQty' => (string) $order['quantity'],
                'avgPrice' => '50000', 'orderId' => 'synthetic-duplicate-open',
                'clientOrderId' => $order['client_order_id'],
            ]];
        });
        $manager = \Mockery::mock(ExchangeManager::class);
        $manager->shouldReceive('forAccount')->atLeast()->once()->andReturn($adapter);
        $this->app->instance(ExchangeManager::class, $manager);

        $payload = $this->webhookPayload([
            'alert_id' => 'duplicate-open-001',
            'symbol' => 'BTCUSDT',
            'message' => 'Action: Long Entry',
            'side' => 'buy',
            'webhook_id' => $bot->webhook_id,
        ]);

        $firstResponse = $this
            ->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->postJson(route('tradingview-bots.webhook', $bot->webhook_url), $payload);

        $secondResponse = $this
            ->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->postJson(route('tradingview-bots.webhook', $bot->webhook_url), $payload);

        $firstResponse->assertStatus(202)
            ->assertJson([
                'success' => true,
                'status' => 'pending',
                'message' => 'Webhook accepted and queued for processing.',
            ]);

        $secondResponse->assertStatus(202)
            ->assertJson([
                'success' => true,
                'status' => 'pending',
                'message' => 'Webhook accepted and queued for processing.',
            ]);

        $this->assertSame(
            $firstResponse->json('event_id'),
            $secondResponse->json('event_id')
        );
        $event = $this->processWebhookEventFromResponse($firstResponse);
        $this->assertSame(BotWebhookEvent::STATUS_SUCCESS, $event->status, (string) $event->status_message);
        $position = BotPosition::query()->where('bot_id', $bot->id)->sole();
        $this->assertSame('long', $position->type);
        $this->assertNull($position->price_exit);
        $this->assertGreaterThan(0, (float) $position->contracts);

        // Replay after processing; it must keep the same event and position.
        $replay = $this->postJson(route('tradingview-bots.webhook', $bot->webhook_url), $payload);
        $replay->assertOk()->assertJsonPath('status', BotWebhookEvent::STATUS_SUCCESS);
        $this->assertSame($firstResponse->json('event_id'), $replay->json('event_id'));
        $this->assertSame(1, BotWebhookEvent::count());
        $this->assertSame($position->id, BotPosition::query()->where('bot_id', $bot->id)->sole()->id);
        $this->assertTrue(
            BotHistory::query()
                ->where('bot_id', $bot->id)
                ->where('type', 'alert')
                ->where('name', 'alert_ignored')
                ->where('description', 'like', '%Duplicate webhook attempt ignored%')
                ->exists()
        );
    }

    public function test_allows_same_alert_id_when_timestamp_is_different(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'webhook_url' => 'same-alert-different-time-token',
            'webhook_id' => 'ALRTTIME1',
        ]);

        $this->mock(BotOrderExecutionService::class, function (MockInterface $mock) {
            $mock->shouldReceive('execute')
                ->twice()
                ->andReturn(
                    ['status' => 'success', 'message' => 'Opened position successfully.'],
                    ['status' => 'success', 'message' => 'Opened position successfully.']
                );
        });

        $firstPayload = $this->webhookPayload([
            'alert_id' => 'short',
            'timestamp' => '2026-04-30T06:00:05Z',
            'symbol' => 'BTCUSDT',
            'message' => 'Action: Long Entry',
            'side' => 'buy',
            'webhook_id' => $bot->webhook_id,
        ]);

        $secondPayload = $this->webhookPayload([
            'alert_id' => 'short',
            'timestamp' => '2026-04-30T06:00:15Z',
            'symbol' => 'BTCUSDT',
            'message' => 'Action: Long Entry',
            'side' => 'buy',
            'webhook_id' => $bot->webhook_id,
        ]);

        $firstResponse = $this
            ->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->postJson(route('tradingview-bots.webhook', $bot->webhook_url), $firstPayload);
        $secondResponse = $this
            ->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->postJson(route('tradingview-bots.webhook', $bot->webhook_url), $secondPayload);

        $firstResponse->assertStatus(202)->assertJson(['success' => true, 'status' => 'pending']);
        $secondResponse->assertStatus(202)->assertJson(['success' => true, 'status' => 'pending']);
        $this->assertNotSame($firstResponse->json('event_id'), $secondResponse->json('event_id'));

        $this->processWebhookEventFromResponse($firstResponse);
        $this->processWebhookEventFromResponse($secondResponse);

        $this->assertSame(2, BotWebhookEvent::count());
        $this->assertFalse(
            BotHistory::query()
                ->where('bot_id', $bot->id)
                ->where('type', 'alert')
                ->where('name', 'alert_ignored')
                ->where('description', 'like', '%Duplicate webhook attempt ignored%')
                ->exists()
        );
    }

    public function test_rejects_expired_webhook_timestamp_when_freshness_window_is_enabled(): void
    {
        app(\App\Services\TradingBots\BotSettingsService::class)->update([
            'webhook_timestamp_max_skew_seconds' => 120,
        ]);

        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'webhook_url' => 'expired-timestamp-token',
            'webhook_id' => 'TIME0001',
        ]);

        $this->mock(BotOrderExecutionService::class, function (MockInterface $mock) {
            $mock->shouldNotReceive('execute');
        });

        $response = $this
            ->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->postJson(route('tradingview-bots.webhook', $bot->webhook_url), $this->webhookPayload([
                'alert_id' => 'expired-ts-001',
                'timestamp' => now()->subMinutes(10)->toISOString(),
                'symbol' => 'BTCUSDT',
                'message' => 'Action: Long Entry',
                'side' => 'buy',
                'webhook_id' => $bot->webhook_id,
            ]));

        $response->assertStatus(422)
            ->assertJson([
                'success' => false,
                'status' => 'failed',
                'message' => 'Webhook Error: Expired webhook timestamp.',
            ]);

        $event = BotWebhookEvent::query()->sole();
        $this->assertSame(BotWebhookEvent::STATUS_FAILED, $event->status);
        $this->assertSame('Webhook Error: Expired webhook timestamp.', $event->status_message);
        $this->assertTrue(
            BotHistory::query()
                ->where('bot_id', $bot->id)
                ->where('type', 'alert')
                ->where('name', 'alert_failed')
                ->where('description', 'like', '%Expired webhook timestamp%')
                ->exists()
        );
    }

    public function test_rejects_open_signal_while_bot_is_awaiting_flat_sync(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'webhook_url' => 'awaiting-flat-open-token',
            'webhook_id' => 'AWAIT001',
            'bot_opened' => now(),
            'position_sync_state' => Bot::POSITION_SYNC_AWAITING_FLAT,
            'inherited_position_type' => 'long',
        ]);

        $adapter = \Mockery::mock(ExchangeAdapter::class);
        $adapter->shouldReceive('position')->once()->andReturn([
            'data' => ['positionAmt' => 0.25],
        ]);

        $manager = \Mockery::mock(ExchangeManager::class);
        $manager->shouldReceive('forAccount')->once()->andReturn($adapter);
        $this->app->instance(ExchangeManager::class, $manager);

        $this->mock(BotOrderExecutionService::class, function (MockInterface $mock) {
            $mock->shouldNotReceive('execute');
        });

        $response = $this
            ->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->postJson(route('tradingview-bots.webhook', $bot->webhook_url), $this->webhookPayload([
                'alert_id' => 'awaiting-flat-open-001',
                'symbol' => 'BTCUSDT',
                'message' => 'Action: Long Entry',
                'side' => 'buy',
                'webhook_id' => $bot->webhook_id,
            ]));

        $response->assertStatus(422)
            ->assertJson([
                'success' => false,
                'status' => 'failed',
                'message' => 'Webhook Error: Open signal received while the bot already has an open position.',
            ]);
    }

    public function test_spot_open_signal_clears_stale_awaiting_flat_state_when_exchange_is_flat(): void
    {
        $exchange = $this->createExchange([
            'name' => 'Binance Spot',
            'description' => 'Binance Spot Trading',
        ]);
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'webhook_url' => 'spot-awaiting-flat-open-token',
            'webhook_id' => 'SPOTAW01',
            'bot_opened' => now(),
            'position_sync_state' => Bot::POSITION_SYNC_AWAITING_FLAT,
            'inherited_position_type' => 'long',
            'leverage' => 1,
        ]);

        $adapter = \Mockery::mock(ExchangeAdapter::class);
        $adapter->shouldReceive('position')->once()->andReturn([
            'data' => [
                'positionAmt' => 0,
                'baseAmount' => 0,
            ],
        ]);

        $manager = \Mockery::mock(ExchangeManager::class);
        $manager->shouldReceive('forAccount')->once()->andReturn($adapter);
        $this->app->instance(ExchangeManager::class, $manager);

        $this->mock(BotOrderExecutionService::class, function (MockInterface $mock) use ($bot) {
            $mock->shouldReceive('execute')
                ->once()
                ->withArgs(function ($passedBot, $event) use ($bot) {
                    return $passedBot->is($bot)
                        && $event->action === 'open'
                        && $event->position_type === 'long'
                        && $event->side === 'buy';
                })
                ->andReturn([
                    'status' => 'success',
                    'message' => 'Opened position successfully.',
                ]);
        });

        $response = $this
            ->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->postJson(route('tradingview-bots.webhook', $bot->webhook_url), $this->webhookPayload([
                'alert_id' => 'spot-awaiting-flat-open-001',
                'symbol' => 'BTCUSDT',
                'message' => 'Action: Long Entry',
                'side' => 'buy',
                'webhook_id' => $bot->webhook_id,
            ]));

        $response->assertStatus(202)
            ->assertJson([
                'success' => true,
                'status' => 'pending',
                'message' => 'Webhook accepted and queued for processing.',
            ]);

        $this->processWebhookEventFromResponse($response);
        $bot->refresh();

        $this->assertSame(Bot::POSITION_SYNC_READY, $bot->position_sync_state);
        $this->assertNull($bot->inherited_position_type);
        $this->assertNull($bot->bot_opened);
    }

    public function test_futures_open_signal_clears_stale_awaiting_flat_state_when_exchange_is_flat(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'webhook_url' => 'futures-awaiting-flat-open-token',
            'webhook_id' => 'FUTAW001',
            'bot_opened' => now(),
            'position_sync_state' => Bot::POSITION_SYNC_AWAITING_FLAT,
            'inherited_position_type' => 'long',
        ]);

        $adapter = \Mockery::mock(ExchangeAdapter::class);
        $adapter->shouldReceive('position')->once()->andReturn([
            'data' => ['positionAmt' => 0],
        ]);

        $manager = \Mockery::mock(ExchangeManager::class);
        $manager->shouldReceive('forAccount')->once()->andReturn($adapter);
        $this->app->instance(ExchangeManager::class, $manager);

        $this->mock(BotOrderExecutionService::class, function (MockInterface $mock) {
            $mock->shouldReceive('execute')
                ->once()
                ->andReturn([
                    'status' => 'success',
                    'message' => 'Opened position successfully.',
                ]);
        });

        $response = $this
            ->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->postJson(route('tradingview-bots.webhook', $bot->webhook_url), $this->webhookPayload([
                'alert_id' => 'futures-awaiting-flat-open-001',
                'symbol' => 'BTCUSDT',
                'message' => 'Action: Long Entry',
                'side' => 'buy',
                'webhook_id' => $bot->webhook_id,
            ]));

        $response->assertStatus(202)
            ->assertJson([
                'success' => true,
                'status' => 'pending',
                'message' => 'Webhook accepted and queued for processing.',
            ]);

        $this->processWebhookEventFromResponse($response);
        $bot->refresh();

        $this->assertSame(Bot::POSITION_SYNC_READY, $bot->position_sync_state);
        $this->assertNull($bot->inherited_position_type);
        $this->assertNull($bot->bot_opened);
    }

    public function test_rejects_wrong_direction_close_signal_for_inherited_long_position(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'webhook_url' => 'awaiting-flat-long-token',
            'webhook_id' => 'AWAIT002',
            'bot_opened' => now(),
            'position_sync_state' => Bot::POSITION_SYNC_AWAITING_FLAT,
            'inherited_position_type' => 'long',
        ]);

        $this->mock(BotOrderExecutionService::class, function (MockInterface $mock) {
            $mock->shouldNotReceive('execute');
        });

        $response = $this
            ->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->postJson(route('tradingview-bots.webhook', $bot->webhook_url), $this->webhookPayload([
                'alert_id' => 'awaiting-flat-wrong-direction-long-001',
                'symbol' => 'BTCUSDT',
                'message' => 'Action: Short Exit',
                'side' => 'buy',
                'webhook_id' => $bot->webhook_id,
            ]));

        $response->assertStatus(422)
            ->assertJson([
                'success' => false,
                'status' => 'failed',
                'message' => 'Webhook Error: Invalid action for given side/state.',
            ]);
    }

    public function test_rejects_wrong_direction_close_signal_for_inherited_short_position(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'webhook_url' => 'awaiting-flat-short-token',
            'webhook_id' => 'AWAIT003',
            'bot_opened' => now(),
            'position_sync_state' => Bot::POSITION_SYNC_AWAITING_FLAT,
            'inherited_position_type' => 'short',
        ]);

        $this->mock(BotOrderExecutionService::class, function (MockInterface $mock) {
            $mock->shouldNotReceive('execute');
        });

        $response = $this
            ->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->postJson(route('tradingview-bots.webhook', $bot->webhook_url), $this->webhookPayload([
                'alert_id' => 'awaiting-flat-wrong-direction-short-001',
                'symbol' => 'BTCUSDT',
                'message' => 'Action: Long Exit',
                'side' => 'sell',
                'webhook_id' => $bot->webhook_id,
            ]));

        $response->assertStatus(422)
            ->assertJson([
                'success' => false,
                'status' => 'failed',
                'message' => 'Webhook Error: Invalid action for given side/state.',
            ]);
    }

    public function test_rejects_wrong_side_for_inherited_position_cleanup(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'webhook_url' => 'awaiting-flat-side-token',
            'webhook_id' => 'AWAIT004',
            'bot_opened' => now(),
            'position_sync_state' => Bot::POSITION_SYNC_AWAITING_FLAT,
            'inherited_position_type' => 'long',
        ]);

        $this->mock(BotOrderExecutionService::class, function (MockInterface $mock) {
            $mock->shouldNotReceive('execute');
        });

        $response = $this
            ->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->postJson(route('tradingview-bots.webhook', $bot->webhook_url), $this->webhookPayload([
                'alert_id' => 'awaiting-flat-wrong-side-001',
                'symbol' => 'BTCUSDT',
                'message' => 'Action: Long Exit',
                'side' => 'buy',
                'webhook_id' => $bot->webhook_id,
            ]));

        $response->assertStatus(422)
            ->assertJson([
                'success' => false,
                'status' => 'failed',
                'message' => 'Webhook Error: Incorrect side value to close position.',
            ]);
    }

    public function test_lazy_resync_populates_inherited_direction_for_backfilled_bot_before_validation(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'webhook_url' => 'awaiting-flat-resync-token',
            'webhook_id' => 'AWAIT005',
            'bot_opened' => now(),
            'position_sync_state' => Bot::POSITION_SYNC_AWAITING_FLAT,
            'inherited_position_type' => null,
        ]);

        $adapter = \Mockery::mock(ExchangeAdapter::class);
        $adapter->shouldReceive('position')->once()->andReturn([
            'data' => ['positionAmt' => -0.25],
        ]);

        $manager = \Mockery::mock(ExchangeManager::class);
        $manager->shouldReceive('forAccount')->once()->andReturn($adapter);
        $this->app->instance(ExchangeManager::class, $manager);

        $this->mock(BotOrderExecutionService::class, function (MockInterface $mock) use ($bot) {
            $mock->shouldReceive('execute')
                ->once()
                ->withArgs(function ($passedBot, $event) use ($bot) {
                    return $passedBot->is($bot)
                        && $event->action === 'close'
                        && $event->position_type === 'short'
                        && $event->side === 'buy';
                })
                ->andReturn([
                    'status' => 'success',
                    'message' => 'Closed position successfully.',
                ]);
        });

        $response = $this
            ->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->postJson(route('tradingview-bots.webhook', $bot->webhook_url), $this->webhookPayload([
                'alert_id' => 'awaiting-flat-resync-001',
                'symbol' => 'BTCUSDT',
                'message' => 'Action: Short Exit',
                'side' => 'buy',
                'webhook_id' => $bot->webhook_id,
            ]));

        $response->assertStatus(202)
            ->assertJson([
                'success' => true,
                'status' => 'pending',
                'message' => 'Webhook accepted and queued for processing.',
            ]);

        $this->processWebhookEventFromResponse($response);
        $bot->refresh();

        $this->assertSame(Bot::POSITION_SYNC_AWAITING_FLAT, $bot->position_sync_state);
        $this->assertSame('short', $bot->inherited_position_type);
    }

    public function test_lazy_resync_fails_closed_when_inherited_direction_cannot_be_recovered(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'webhook_url' => 'awaiting-flat-resync-fail-token',
            'webhook_id' => 'AWAIT006',
            'bot_opened' => now(),
            'position_sync_state' => Bot::POSITION_SYNC_AWAITING_FLAT,
            'inherited_position_type' => null,
        ]);

        $adapter = \Mockery::mock(ExchangeAdapter::class);
        $adapter->shouldReceive('position')->once()->andReturn([
            'ok' => false,
            'message' => 'Exchange unavailable.',
        ]);

        $manager = \Mockery::mock(ExchangeManager::class);
        $manager->shouldReceive('forAccount')->once()->andReturn($adapter);
        $this->app->instance(ExchangeManager::class, $manager);

        $this->mock(BotOrderExecutionService::class, function (MockInterface $mock) {
            $mock->shouldNotReceive('execute');
        });

        $response = $this
            ->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->postJson(route('tradingview-bots.webhook', $bot->webhook_url), $this->webhookPayload([
                'alert_id' => 'awaiting-flat-resync-fail-001',
                'symbol' => 'BTCUSDT',
                'message' => 'Action: Long Exit',
                'side' => 'sell',
                'webhook_id' => $bot->webhook_id,
            ]));

        $response->assertStatus(422)
            ->assertJson([
                'success' => false,
                'status' => 'failed',
                'message' => 'Webhook Error: Bot is awaiting exchange position reconciliation. Unable to determine the inherited position direction.',
            ]);
    }

    public function test_rejects_close_signal_when_no_position_is_open(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'webhook_url' => 'strict-open-state-token',
            'webhook_id' => 'STRICT001',
        ]);

        $this->mock(BotOrderExecutionService::class, function (MockInterface $mock) {
            $mock->shouldNotReceive('execute');
        });

        $response = $this
            ->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->postJson(route('tradingview-bots.webhook', $bot->webhook_url), $this->webhookPayload([
                'symbol' => 'BTCUSDT',
                'alert_id' => 'no-position-close-001',
                'message' => 'Action: Short Exit',
                'side' => 'buy',
                'webhook_id' => $bot->webhook_id,
            ]));

        $response->assertStatus(422)
            ->assertJson([
                'success' => false,
                'status' => 'failed',
                'message' => 'Webhook Error: No open position is available to close.',
            ]);

        $event = BotWebhookEvent::query()->sole();

        $this->assertSame(BotWebhookEvent::STATUS_FAILED, $event->status);
        $this->assertTrue(BotHistory::query()->where('bot_id', $bot->id)->where('type', 'alert')->where('name', 'alert_failed')->exists());
    }

    public function test_rejects_same_direction_open_signal_when_scale_in_is_disabled(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'webhook_url' => 'strict-close-state-token',
            'webhook_id' => 'STRICT002',
            'bot_opened' => now(),
            'scale_in_enabled' => false,
        ]);

        BotPosition::query()->create([
            'bot_id' => $bot->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 50000,
            'price_exit' => null,
            'contracts' => 0.1,
            'pnl' => 0,
            'opening_data' => ['status' => 'open'],
            'closing_data' => null,
            'is_manual_close' => false,
            'close_source' => null,
        ]);

        $this->mock(BotOrderExecutionService::class, function (MockInterface $mock) {
            $mock->shouldNotReceive('execute');
        });

        $response = $this
            ->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->postJson(route('tradingview-bots.webhook', $bot->webhook_url), $this->webhookPayload([
                'symbol' => 'BTCUSDT',
                'alert_id' => 'open-while-open-001',
                'message' => 'Action: Long Entry',
                'side' => 'buy',
                'webhook_id' => $bot->webhook_id,
            ]));

        $response->assertStatus(422)
            ->assertJson([
                'success' => false,
                'status' => 'failed',
                'message' => 'Webhook Error: Open signal received while the bot already has an open position.',
            ]);

        $event = BotWebhookEvent::query()->sole();

        $this->assertSame(BotWebhookEvent::STATUS_FAILED, $event->status);
    }

    public function test_accepts_same_direction_open_signal_for_enabled_scale_in(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'webhook_url' => 'scale-in-state-token',
            'webhook_id' => 'SCALEIN01',
            'bot_opened' => now(),
            'scale_in_enabled' => true,
            'scale_in_mode' => 'fixed',
            'scale_in_value' => 20,
            'max_scale_ins' => 3,
            'max_position_margin' => 110,
        ]);
        BotPosition::query()->create([
            'bot_id' => $bot->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 50000,
            'contracts' => 0.1,
            'pnl' => 0,
            'opening_data' => ['status' => 'open'],
        ]);

        $this->mock(BotOrderExecutionService::class, function (MockInterface $mock) {
            $mock->shouldNotReceive('execute');
        });

        $response = $this
            ->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->postJson(route('tradingview-bots.webhook', $bot->webhook_url), $this->webhookPayload([
                'symbol' => 'BTCUSDT',
                'alert_id' => 'scale-in-open-001',
                'message' => 'Action: Long Entry',
                'side' => 'buy',
                'webhook_id' => $bot->webhook_id,
            ]));

        $response->assertStatus(202)->assertJson([
            'success' => true,
            'status' => BotWebhookEvent::STATUS_PENDING,
        ]);
        $this->assertSame('open', BotWebhookEvent::query()->sole()->action);
    }

    public function test_accepts_same_direction_spot_long_signal_for_enabled_scale_in(): void
    {
        $exchange = $this->createExchange([
            'name' => 'Binance Spot',
            'description' => 'Binance Spot Trading',
        ]);
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'webhook_url' => 'spot-scale-in-state-token',
            'webhook_id' => 'SPOTSCALE01',
            'bot_opened' => now(),
            'leverage' => 1,
            'scale_in_enabled' => true,
            'scale_in_mode' => 'percentage',
            'scale_in_value' => 10,
            'max_scale_ins' => 3,
            'max_position_margin' => 1000,
        ]);
        BotPosition::query()->create([
            'bot_id' => $bot->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 50000,
            'contracts' => 0.01,
            'pnl' => 0,
            'opening_data' => ['status' => 'open'],
        ]);

        $this->mock(BotOrderExecutionService::class, function (MockInterface $mock) {
            $mock->shouldNotReceive('execute');
        });

        $response = $this
            ->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->postJson(route('tradingview-bots.webhook', $bot->webhook_url), $this->webhookPayload([
                'symbol' => 'BTCUSDT',
                'alert_id' => 'spot-scale-in-open-001',
                'message' => 'Action: Long Entry',
                'side' => 'buy',
                'webhook_id' => $bot->webhook_id,
            ]));

        $response->assertStatus(202)->assertJson([
            'success' => true,
            'status' => BotWebhookEvent::STATUS_PENDING,
        ]);
        $this->assertSame('open', BotWebhookEvent::query()->sole()->action);
    }

    public function test_accepts_explicit_spot_close_signal_and_executes_close_flow(): void
    {
        $exchange = $this->createExchange([
            'name' => 'Binance Spot',
            'description' => 'Binance Spot Trading',
        ]);
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'webhook_url' => 'spot-close-token',
            'webhook_id' => 'SPOTCLOSE1',
            'bot_opened' => now(),
            'leverage' => 1,
        ]);

        BotPosition::query()->create([
            'bot_id' => $bot->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 50000,
            'price_exit' => null,
            'contracts' => 0.1,
            'pnl' => 0,
            'opening_data' => ['status' => 'open'],
            'closing_data' => null,
            'is_manual_close' => false,
            'close_source' => null,
        ]);

        $this->mock(BotOrderExecutionService::class, function (MockInterface $mock) use ($bot) {
            $mock->shouldReceive('execute')
                ->once()
                ->withArgs(function ($passedBot, $event) use ($bot) {
                    return $passedBot->is($bot)
                        && $event->action === 'close'
                        && $event->side === 'sell'
                        && $event->position_type === 'long'
                        && $event->source === BotPosition::CLOSE_SOURCE_BOT_SIGNAL;
                })
                ->andReturn([
                    'status' => 'success',
                    'message' => 'Closed position successfully.',
                ]);
        });

        $response = $this
            ->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->postJson(route('tradingview-bots.webhook', $bot->webhook_url), $this->webhookPayload([
                'symbol' => 'BTCUSDT',
                'alert_id' => 'spot-close-001',
                'message' => 'Action: Long Exit',
                'side' => 'sell',
                'webhook_id' => $bot->webhook_id,
            ]));

        $response->assertStatus(202)
            ->assertJson([
                'success' => true,
                'status' => 'pending',
                'message' => 'Webhook accepted and queued for processing.',
            ]);

        $this->processWebhookEventFromResponse($response);
        $event = BotWebhookEvent::query()->sole();

        $this->assertSame('close', $event->action);
        $this->assertSame('sell', $event->side);
        $this->assertSame('long', $event->position_type);
        $this->assertSame(BotWebhookEvent::STATUS_SUCCESS, $event->status);
    }

    public function test_rejects_short_signals_for_spot_bots(): void
    {
        $exchange = $this->createExchange([
            'name' => 'Binance Spot',
            'description' => 'Binance Spot Trading',
        ]);
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'webhook_url' => 'spot-short-token',
            'webhook_id' => 'SPOT001',
        ]);

        $this->mock(BotOrderExecutionService::class, function (MockInterface $mock) {
            $mock->shouldNotReceive('execute');
        });

        $response = $this
            ->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->postJson(route('tradingview-bots.webhook', $bot->webhook_url), $this->webhookPayload([
                'symbol' => 'BTCUSDT',
                'alert_id' => 'spot-short-001',
                'message' => 'Action: Short Entry',
                'side' => 'sell',
                'webhook_id' => $bot->webhook_id,
            ]));

        $response->assertStatus(422)
            ->assertJson([
                'success' => false,
                'status' => 'failed',
                'message' => 'Webhook Error: Spot bots only accept long-entry and long-exit signals.',
            ]);

        $event = BotWebhookEvent::query()->sole();

        $this->assertSame(BotWebhookEvent::STATUS_FAILED, $event->status);
    }

    public function test_rejects_reverse_signals_for_spot_reversal_bots(): void
    {
        $exchange = $this->createExchange([
            'name' => 'Binance Spot',
            'description' => 'Binance Spot Trading',
        ]);
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'webhook_url' => 'spot-reverse-token',
            'webhook_id' => 'SPOTREV001',
            'bot_type' => 'reversal',
            'leverage' => 1,
        ]);

        $this->mock(BotOrderExecutionService::class, function (MockInterface $mock) {
            $mock->shouldNotReceive('execute');
        });

        $response = $this
            ->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->postJson(route('tradingview-bots.webhook', $bot->webhook_url), $this->webhookPayload([
                'symbol' => 'BTCUSDT',
                'alert_id' => 'spot-reverse-001',
                'message' => 'Action: Long Reverse',
                'side' => 'sell',
                'webhook_id' => $bot->webhook_id,
            ]));

        $response->assertStatus(422)
            ->assertJson([
                'success' => false,
                'status' => 'failed',
                'message' => 'Webhook Error: Spot bots only accept long-entry and long-exit signals.',
            ]);

        $event = BotWebhookEvent::query()->sole();

        $this->assertSame(BotWebhookEvent::STATUS_FAILED, $event->status);
    }

    public function test_rejects_spot_close_signal_when_no_long_position_is_open(): void
    {
        $exchange = $this->createExchange([
            'name' => 'Binance Spot',
            'description' => 'Binance Spot Trading',
        ]);
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'webhook_url' => 'spot-close-no-position-token',
            'webhook_id' => 'SPOT002',
            'leverage' => 1,
        ]);

        $this->mock(BotOrderExecutionService::class, function (MockInterface $mock) {
            $mock->shouldNotReceive('execute');
        });

        $response = $this
            ->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->postJson(route('tradingview-bots.webhook', $bot->webhook_url), $this->webhookPayload([
                'symbol' => 'BTCUSDT',
                'alert_id' => 'spot-close-no-position-001',
                'message' => 'Action: Long Exit',
                'side' => 'sell',
                'webhook_id' => $bot->webhook_id,
            ]));

        $response->assertStatus(422)
            ->assertJson([
                'success' => false,
                'status' => 'failed',
                'message' => 'Webhook Error: No open position is available to close.',
            ]);

        $event = BotWebhookEvent::query()->sole();

        $this->assertSame(BotWebhookEvent::STATUS_FAILED, $event->status);
    }

    public function test_rejects_close_signal_with_wrong_side_for_the_active_position(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'webhook_url' => 'strict-side-token',
            'webhook_id' => 'STRICT003',
            'bot_opened' => now(),
        ]);

        BotPosition::query()->create([
            'bot_id' => $bot->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 50000,
            'price_exit' => null,
            'contracts' => 0.1,
            'pnl' => 0,
            'opening_data' => ['status' => 'open'],
            'closing_data' => null,
            'is_manual_close' => false,
            'close_source' => null,
        ]);

        $this->mock(BotOrderExecutionService::class, function (MockInterface $mock) {
            $mock->shouldNotReceive('execute');
        });

        $response = $this
            ->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->postJson(route('tradingview-bots.webhook', $bot->webhook_url), $this->webhookPayload([
                'symbol' => 'BTCUSDT',
                'alert_id' => 'wrong-side-close-001',
                'message' => 'Action: Long SL',
                'side' => 'buy',
                'webhook_id' => $bot->webhook_id,
            ]));

        $response->assertStatus(422)
            ->assertJson([
                'success' => false,
                'status' => 'failed',
                'message' => 'Webhook Error: Incorrect side value to close position.',
            ]);

        $event = BotWebhookEvent::query()->sole();

        $this->assertSame(BotWebhookEvent::STATUS_FAILED, $event->status);
    }

    public function test_rejects_unsupported_tradingview_action_phrase(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'webhook_url' => 'strict-action-token',
            'webhook_id' => 'STRICT004',
        ]);

        $this->mock(BotOrderExecutionService::class, function (MockInterface $mock) {
            $mock->shouldNotReceive('execute');
        });

        $response = $this
            ->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->postJson(route('tradingview-bots.webhook', $bot->webhook_url), $this->webhookPayload([
                'symbol' => 'BTCUSDT',
                'alert_id' => 'unsupported-message-001',
                'message' => 'Action: Momentum Pulse',
                'side' => 'buy',
                'webhook_id' => $bot->webhook_id,
            ]));

        $response->assertStatus(422)
            ->assertJson([
                'success' => false,
                'status' => 'failed',
                'message' => 'Webhook Error: Invalid action for given side/state.',
            ]);

        $event = BotWebhookEvent::query()->sole();

        $this->assertSame(BotWebhookEvent::STATUS_FAILED, $event->status);
    }

    public function test_rejects_unresolved_tradingview_placeholders_for_manual_testing(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'webhook_url' => 'placeholder-token',
            'webhook_id' => 'PLACEH001',
        ]);

        $this->mock(BotOrderExecutionService::class, function (MockInterface $mock) {
            $mock->shouldNotReceive('execute');
        });

        $response = $this
            ->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->postJson(route('tradingview-bots.webhook', $bot->webhook_url), $this->webhookPayload([
                'symbol' => '{{ticker}}',
                'alert_id' => '{{strategy.order.id}}-{{timenow}}',
                'message' => '{{strategy.order.alert_message}}',
                'side' => '{{strategy.order.action}}',
                'webhook_id' => $bot->webhook_id,
            ]));

        $response->assertStatus(422)
            ->assertJson([
                'success' => false,
                'status' => 'failed',
                'message' => 'Webhook Error: TradingView placeholders must be resolved before sending. Use explicit values when testing manually.',
            ]);

        $event = BotWebhookEvent::query()->sole();

        $this->assertSame(BotWebhookEvent::STATUS_FAILED, $event->status);
    }
}
