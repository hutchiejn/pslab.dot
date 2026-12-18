<?php

namespace Tests\Feature\TradingBots;

use App\Jobs\ProcessBotWebhookEvent;
use App\Models\Bot;
use App\Models\BotOrderExecution;
use App\Models\BotPosition;
use App\Models\BotWebhookEvent;
use App\Services\TradingBots\BotOrderExecutionService;
use App\Services\TradingBots\BotWebhookService;
use Mockery\MockInterface;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

class TradingViewNativeWebhookPayloadTest extends TestCase
{
    use UsesMinimalTradingBotSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bootMinimalTradingBotSchema();
    }

    protected function nativePayload(Bot $bot, array $overrides = []): array
    {
        return array_merge([
            'format' => BotWebhookService::TRADINGVIEW_NATIVE_FORMAT,
            'alert_id' => 'native-signal-001',
            'timestamp' => now()->toISOString(),
            'symbol' => 'BTCUSDT',
            'action' => 'open',
            'position_type' => 'long',
            'webhook_id' => $bot->webhook_id,
        ], $overrides);
    }

    protected function adaptivePayload(Bot $bot, array $overrides = []): array
    {
        return array_merge([
            'format' => BotWebhookService::TRADINGVIEW_ADAPTIVE_FORMAT,
            'alert_id' => 'adaptive-order-001',
            'timestamp' => now()->toISOString(),
            'symbol' => 'BTCUSDT',
            'side' => 'buy',
            'contracts' => '1',
            'fill_price' => '78819.17',
            'previous_position' => 'flat',
            'previous_position_size' => '0',
            'current_position' => 'long',
            'current_position_size' => '1',
            'webhook_id' => $bot->webhook_id,
        ], $overrides);
    }

    protected function createActivePosition(Bot $bot, string $type = 'long', float $contracts = 1): BotPosition
    {
        return BotPosition::query()->create([
            'bot_id' => $bot->id,
            'side' => $type === 'short' ? 'sell' : 'buy',
            'type' => $type,
            'price_entry' => 78000,
            'contracts' => $contracts,
            'pnl' => 0,
        ]);
    }

    protected function createNativeBot(array $exchangeOverrides = [], array $botOverrides = []): Bot
    {
        $exchange = $this->createExchange($exchangeOverrides);
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);

        return $this->createBot($user, $account, array_merge([
            'symbol' => 'BTCUSDT',
            'webhook_url' => 'native-token-1234567890abcdef',
            'webhook_id' => 'NATIVE001',
        ], $botOverrides));
    }

    public function test_native_payload_normalizes_into_existing_execution_path_without_message_or_side(): void
    {
        $bot = $this->createNativeBot();

        $this->mock(BotOrderExecutionService::class, function (MockInterface $mock) {
            $mock->shouldReceive('execute')
                ->once()
                ->withArgs(fn (Bot $receivedBot, object $signal) => $signal->action === 'open' && $signal->position_type === 'long')
                ->andReturn([
                    'status' => 'success',
                    'message' => 'Opened position successfully.',
                ]);
        });

        $response = $this
            ->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->postJson(route('tradingview-bots.webhook', $bot->webhook_url), $this->nativePayload($bot, [
                'symbol' => 'BINANCE:BTCUSDT.P',
            ]));

        $response->assertStatus(202);
        $eventId = (int) (unhashid((string) $response->json('event_id'))[0] ?? 0);
        app(BotWebhookService::class)->processQueuedEvent($eventId);

        $event = BotWebhookEvent::query()->findOrFail($eventId);
        $this->assertSame('BTCUSDT', $event->symbol);
        $this->assertSame('open', $event->action);
        $this->assertSame('long', $event->position_type);
        $this->assertSame('buy', $event->side);
        $this->assertSame(BotWebhookEvent::STATUS_SUCCESS, $event->status);
        $this->assertSame(BotWebhookService::TRADINGVIEW_NATIVE_FORMAT, $event->payload['format'] ?? null);
    }

    public function test_native_payload_keeps_existing_oneway_reverse_guard(): void
    {
        $bot = $this->createNativeBot([], ['bot_type' => 'oneway']);

        $response = $this
            ->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->postJson(route('tradingview-bots.webhook', $bot->webhook_url), $this->nativePayload($bot, [
                'action' => 'reverse',
                'position_type' => 'long',
            ]));

        $response->assertStatus(422)->assertJson([
            'success' => false,
            'status' => 'failed',
            'message' => 'Webhook Error: Reverse signals are only allowed for reversal bots.',
        ]);
    }

    public function test_native_payload_derives_side_but_rejects_conflicting_explicit_side(): void
    {
        $bot = $this->createNativeBot();

        $response = $this
            ->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->postJson(route('tradingview-bots.webhook', $bot->webhook_url), $this->nativePayload($bot, [
                'side' => 'sell',
            ]));

        $response->assertStatus(422)->assertJson([
            'success' => false,
            'status' => 'failed',
            'message' => 'Webhook Error: Incorrect side value for signal.',
        ]);
    }

    public function test_native_connection_test_does_not_require_position_type_or_side(): void
    {
        $bot = $this->createNativeBot([], [
            'status' => 0,
            'webhook_connection_status' => Bot::WEBHOOK_CONNECTION_PENDING,
            'webhook_verified_at' => null,
        ]);

        $this->mock(BotOrderExecutionService::class, function (MockInterface $mock) {
            $mock->shouldNotReceive('execute');
        });

        $payload = $this->nativePayload($bot, [
            'alert_id' => 'native-connection-test',
            'action' => 'test',
        ]);
        unset($payload['position_type']);

        $response = $this
            ->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->postJson(route('tradingview-bots.webhook', $bot->webhook_url), $payload);

        $response->assertOk()->assertJson([
            'success' => true,
            'status' => 'success',
            'message' => 'Connection test received. Enable the bot when you are ready to receive trading alerts.',
        ]);

        $event = BotWebhookEvent::query()->sole();
        $this->assertSame('test', $event->action);
        $this->assertNull($event->position_type);
        $this->assertNull($event->side);
    }

    public function test_setup_partial_exposes_native_template_without_replacing_strategy_template(): void
    {
        $template = file_get_contents(resource_path('views/partials/trading-bots/webhook-setup.blade.php'));
        $runtimeJs = file_get_contents(public_path('assets/extra/js/trading-bot-webhook-setup.js'));

        $this->assertStringContainsString('data-tradingview-native-template', $template);
        $this->assertStringContainsString('TradingView Native Template', $template);
        $this->assertStringContainsString('data-native-signal-selector', $template);
        $this->assertStringContainsString('Long Entry — Open Long', $template);
        $this->assertStringContainsString('Long Exit Only — Close and Stay Flat', $template);
        $this->assertStringContainsString('Do not reuse an Entry message for an Exit alert.', $template);
        $this->assertStringContainsString('Copy Selected Native Template', $template);
        $this->assertStringContainsString('TRADINGVIEW_NATIVE_FORMAT', $template);
        $this->assertStringContainsString('Adaptive Strategy Order-Fill', $template);
        $this->assertStringContainsString('TRADINGVIEW_ADAPTIVE_FORMAT', $template);
        $this->assertStringContainsString('{{strategy.prev_market_position}}', $template);
        $this->assertStringContainsString('@{{strategy.order.alert_message}}', $template);
        $this->assertStringContainsString('root.dataset.nativeTemplateFieldId', $runtimeJs);
        $this->assertStringContainsString('root.dataset.nativeSignalFieldId', $runtimeJs);
        $this->assertStringContainsString("payload.action = selection[0]", $runtimeJs);
        $this->assertStringContainsString("payload.position_type = selection[1]", $runtimeJs);
    }

    public function test_native_signal_selector_only_shows_actions_supported_by_the_bot(): void
    {
        $spotBot = $this->createNativeBot([
            'name' => 'Binance Spot',
            'description' => 'Binance Spot Trading',
        ]);
        $spotHtml = view('partials.trading-bots.webhook-setup', [
            'bot' => $spotBot,
            'manualTestPayloadsEnabled' => false,
        ])->render();

        $this->assertStringContainsString('value="open|long"', $spotHtml);
        $this->assertStringContainsString('value="close|long"', $spotHtml);
        $this->assertStringNotContainsString('value="open|short"', $spotHtml);
        $this->assertStringNotContainsString('value="close_only|long"', $spotHtml);

        $reversalBot = $this->createNativeBot([], [
            'bot_type' => 'reversal',
            'webhook_url' => 'native-reversal-token-1234567890',
            'webhook_id' => 'NATIVEREV01',
        ]);
        $reversalHtml = view('partials.trading-bots.webhook-setup', [
            'bot' => $reversalBot,
            'manualTestPayloadsEnabled' => false,
        ])->render();

        $this->assertStringContainsString('value="open|short"', $reversalHtml);
        $this->assertStringContainsString('value="close_only|long"', $reversalHtml);
        $this->assertStringContainsString('value="reverse|short"', $reversalHtml);
        $this->assertStringContainsString('Long Exit — Reverse to Short', $reversalHtml);
    }

    public function test_existing_strategy_payload_without_native_format_remains_supported(): void
    {
        $bot = $this->createNativeBot();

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
            ->postJson(route('tradingview-bots.webhook', $bot->webhook_url), [
                'alert_id' => 'current-format-open-001',
                'timestamp' => now()->toISOString(),
                'symbol' => 'BTCUSDT',
                'message' => 'Action: Long Entry',
                'side' => 'buy',
                'webhook_id' => $bot->webhook_id,
            ]);

        $response->assertStatus(202);
        $eventId = (int) (unhashid((string) $response->json('event_id'))[0] ?? 0);
        app(BotWebhookService::class)->processQueuedEvent($eventId);

        $event = BotWebhookEvent::query()->findOrFail($eventId);
        $this->assertSame('open', $event->action);
        $this->assertSame('buy', $event->side);
        $this->assertSame(BotWebhookEvent::STATUS_SUCCESS, $event->status);
    }

    public function test_adaptive_payload_derives_open_from_tradingview_position_transition(): void
    {
        $bot = $this->createNativeBot();

        $this->mock(BotOrderExecutionService::class, function (MockInterface $mock) {
            $mock->shouldReceive('execute')
                ->once()
                ->withArgs(fn (Bot $receivedBot, object $signal) => $signal->action === 'open'
                    && $signal->position_type === 'long'
                    && $signal->side === 'buy'
                    && $signal->expected_previous_position === 'flat')
                ->andReturn(['status' => 'success', 'message' => 'Opened position successfully.']);
        });

        $response = $this->postJson(
            route('tradingview-bots.webhook', $bot->webhook_url),
            $this->adaptivePayload($bot)
        );

        $response->assertStatus(202);
        $eventId = (int) (unhashid((string) $response->json('event_id'))[0] ?? 0);
        app(BotWebhookService::class)->processQueuedEvent($eventId);

        $event = BotWebhookEvent::query()->findOrFail($eventId);
        $this->assertSame('open', $event->action);
        $this->assertSame('long', $event->position_type);
        $this->assertSame(BotWebhookEvent::STATUS_SUCCESS, $event->status);
        $this->assertStringStartsWith('tv2:', (string) $event->alert_id);
    }

    public function test_adaptive_full_close_uses_close_only_even_for_oneway_bot(): void
    {
        $bot = $this->createNativeBot([], ['bot_type' => 'oneway']);
        $this->createActivePosition($bot);

        $this->mock(BotOrderExecutionService::class, function (MockInterface $mock) {
            $mock->shouldReceive('execute')
                ->once()
                ->withArgs(fn (Bot $receivedBot, object $signal) => $signal->action === 'close_only'
                    && $signal->position_type === 'long'
                    && $signal->side === 'sell')
                ->andReturn(['status' => 'success', 'message' => 'Closed position successfully.']);
        });

        $response = $this->postJson(route('tradingview-bots.webhook', $bot->webhook_url), $this->adaptivePayload($bot, [
            'side' => 'sell',
            'previous_position' => 'long',
            'previous_position_size' => '1',
            'current_position' => 'flat',
            'current_position_size' => '0',
        ]));

        $response->assertStatus(202);
        $eventId = (int) (unhashid((string) $response->json('event_id'))[0] ?? 0);
        app(BotWebhookService::class)->processQueuedEvent($eventId);

        $this->assertSame('close_only', BotWebhookEvent::query()->findOrFail($eventId)->action);
    }

    public function test_adaptive_same_direction_growth_uses_existing_open_to_scale_in_path(): void
    {
        $bot = $this->createNativeBot([], [
            'scale_in_enabled' => true,
            'scale_in_mode' => 'fixed',
            'scale_in_value' => 100,
        ]);
        $this->createActivePosition($bot);

        $this->mock(BotOrderExecutionService::class, function (MockInterface $mock) {
            $mock->shouldReceive('execute')
                ->once()
                ->withArgs(fn (Bot $receivedBot, object $signal) => $signal->action === 'open'
                    && $signal->position_type === 'long'
                    && $signal->expected_previous_position === 'long')
                ->andReturn(['status' => 'success', 'message' => 'Scale-In completed.']);
        });

        $response = $this->postJson(route('tradingview-bots.webhook', $bot->webhook_url), $this->adaptivePayload($bot, [
            'alert_id' => 'adaptive-scale-in',
            'previous_position' => 'long',
            'previous_position_size' => '1',
            'current_position' => 'long',
            'current_position_size' => '2',
        ]));

        $response->assertStatus(202);
        $eventId = (int) (unhashid((string) $response->json('event_id'))[0] ?? 0);
        app(BotWebhookService::class)->processQueuedEvent($eventId);

        $this->assertSame(BotWebhookEvent::STATUS_SUCCESS, BotWebhookEvent::query()->findOrFail($eventId)->status);
    }

    public function test_entry_alerts_are_ignored_at_the_limit_while_the_bot_has_an_open_position(): void
    {
        $bot = $this->createNativeBot([], [
            'entry_execution_limit' => 1, 'entry_execution_tracking_started_at' => now(),
        ]);
        $this->createActivePosition($bot);
        BotOrderExecution::query()->create([
            'bot_id' => $bot->id,
            'execution_key' => 'open:limit-filled', 'entry_batch_key' => 'open:limit-entry',
            'client_order_id' => 'limit-filled', 'source' => BotPosition::CLOSE_SOURCE_BOT_SIGNAL,
            'position_type' => 'long', 'side' => 'BUY', 'requested_quantity' => 1,
            'status' => BotOrderExecution::STATUS_COMPLETED,
        ]);
        $this->mock(BotOrderExecutionService::class, function (MockInterface $mock) {
            $mock->shouldNotReceive('execute');
        });

        $url = route('tradingview-bots.webhook', $bot->webhook_url);
        $this->postJson($url, $this->nativePayload($bot))->assertOk()
            ->assertJsonPath('status', BotWebhookEvent::STATUS_IGNORED)
            ->assertJsonPath('message', Bot::ENTRY_LIMIT_MESSAGE);
        $adaptive = $this->postJson($url, $this->adaptivePayload($bot))->assertStatus(202);
        $eventId = (int) (unhashid((string) $adaptive->json('event_id'))[0] ?? 0);
        app(BotWebhookService::class)->processQueuedEvent($eventId);

        $event = BotWebhookEvent::query()->findOrFail($eventId);
        $this->assertSame(BotWebhookEvent::STATUS_IGNORED, $event->status);
        $this->assertSame(Bot::ENTRY_LIMIT_MESSAGE, $event->status_message);
        $this->assertTrue($bot->fresh()->isActive());
    }

    public function test_adaptive_flat_open_is_not_reinterpreted_as_scale_in_when_psl_is_already_long(): void
    {
        $bot = $this->createNativeBot([], [
            'scale_in_enabled' => true,
            'scale_in_mode' => 'fixed',
            'scale_in_value' => 100,
        ]);
        $this->createActivePosition($bot);

        $this->mock(BotOrderExecutionService::class, function (MockInterface $mock) {
            $mock->shouldNotReceive('execute');
        });

        $response = $this->postJson(
            route('tradingview-bots.webhook', $bot->webhook_url),
            $this->adaptivePayload($bot, ['alert_id' => 'stale-flat-open'])
        );

        $response->assertStatus(202);
        $eventId = (int) (unhashid((string) $response->json('event_id'))[0] ?? 0);
        app(BotWebhookService::class)->processQueuedEvent($eventId);

        $event = BotWebhookEvent::query()->findOrFail($eventId);
        $this->assertSame(BotWebhookEvent::STATUS_FAILED, $event->status);
        $this->assertSame(
            'Webhook Error: Tradeless position state does not match the TradingView previous Flat position.',
            $event->status_message
        );
    }

    public function test_adaptive_reversal_identifies_previous_position_direction(): void
    {
        $bot = $this->createNativeBot([], ['bot_type' => 'reversal']);
        $this->createActivePosition($bot, 'long');

        $this->mock(BotOrderExecutionService::class, function (MockInterface $mock) {
            $mock->shouldReceive('execute')
                ->once()
                ->withArgs(fn (Bot $receivedBot, object $signal) => $signal->action === 'reverse'
                    && $signal->position_type === 'long'
                    && $signal->side === 'sell')
                ->andReturn(['status' => 'success', 'message' => 'Reversed position successfully.']);
        });

        $response = $this->postJson(route('tradingview-bots.webhook', $bot->webhook_url), $this->adaptivePayload($bot, [
            'alert_id' => 'adaptive-reversal',
            'side' => 'sell',
            'previous_position' => 'long',
            'previous_position_size' => '1',
            'current_position' => 'short',
            'current_position_size' => '1',
        ]));

        $response->assertStatus(202);
        $eventId = (int) (unhashid((string) $response->json('event_id'))[0] ?? 0);
        app(BotWebhookService::class)->processQueuedEvent($eventId);

        $this->assertSame(BotWebhookEvent::STATUS_SUCCESS, BotWebhookEvent::query()->findOrFail($eventId)->status);
    }

    public function test_adaptive_short_to_long_reversal_uses_buy_side_and_previous_short_direction(): void
    {
        $bot = $this->createNativeBot([], ['bot_type' => 'reversal']);
        $this->createActivePosition($bot, 'short');

        $this->mock(BotOrderExecutionService::class, function (MockInterface $mock) {
            $mock->shouldReceive('execute')
                ->once()
                ->withArgs(fn (Bot $receivedBot, object $signal) => $signal->action === 'reverse'
                    && $signal->position_type === 'short'
                    && $signal->side === 'buy')
                ->andReturn(['status' => 'success', 'message' => 'Reversed position successfully.']);
        });

        $response = $this->postJson(route('tradingview-bots.webhook', $bot->webhook_url), $this->adaptivePayload($bot, [
            'alert_id' => 'adaptive-short-reversal',
            'side' => 'buy',
            'previous_position' => 'short',
            'previous_position_size' => '1',
            'current_position' => 'long',
            'current_position_size' => '1',
        ]));

        $response->assertStatus(202);
        $eventId = (int) (unhashid((string) $response->json('event_id'))[0] ?? 0);
        app(BotWebhookService::class)->processQueuedEvent($eventId);

        $this->assertSame(BotWebhookEvent::STATUS_SUCCESS, BotWebhookEvent::query()->findOrFail($eventId)->status);
    }

    public function test_adaptive_partial_reduction_is_rejected_without_execution(): void
    {
        $bot = $this->createNativeBot();

        $this->mock(BotOrderExecutionService::class, function (MockInterface $mock) {
            $mock->shouldNotReceive('execute');
        });

        $this->postJson(route('tradingview-bots.webhook', $bot->webhook_url), $this->adaptivePayload($bot, [
            'side' => 'sell',
            'previous_position' => 'long',
            'previous_position_size' => '2',
            'current_position' => 'long',
            'current_position_size' => '1',
        ]))->assertStatus(422)->assertJson([
            'success' => false,
            'message' => 'Webhook Error: Adaptive partial position reductions are not supported. No exchange order was created.',
        ]);
    }

    public function test_adaptive_rejects_malformed_unchanged_and_conflicting_transitions(): void
    {
        $bot = $this->createNativeBot();

        $this->mock(BotOrderExecutionService::class, function (MockInterface $mock) {
            $mock->shouldNotReceive('execute');
        });

        $cases = [
            [
                'overrides' => ['alert_id' => 'invalid-number', 'contracts' => 'not-a-number'],
                'message' => 'Webhook Error: Invalid "contracts" value in adaptive webhook.',
            ],
            [
                'overrides' => [
                    'alert_id' => 'unchanged-position',
                    'previous_position' => 'long',
                    'previous_position_size' => '1',
                    'current_position' => 'long',
                    'current_position_size' => '1',
                ],
                'message' => 'Webhook Error: Adaptive strategy transition did not change the position. No exchange order was created.',
            ],
            [
                'overrides' => ['alert_id' => 'inconsistent-flat', 'previous_position_size' => '1'],
                'message' => 'Webhook Error: Adaptive strategy position and size values are inconsistent.',
            ],
            [
                'overrides' => ['alert_id' => 'wrong-side', 'side' => 'sell'],
                'message' => 'Webhook Error: Incorrect side value for signal.',
            ],
            [
                'overrides' => ['alert_id' => 'placeholder', 'current_position' => '{{strategy.market_position}}'],
                'message' => 'Webhook Error: TradingView placeholders must be resolved before sending. Use explicit values when testing manually.',
            ],
        ];

        foreach ($cases as $case) {
            $this->postJson(
                route('tradingview-bots.webhook', $bot->webhook_url),
                $this->adaptivePayload($bot, $case['overrides'])
            )->assertStatus(422)->assertJson(['message' => $case['message']]);
        }

        $this->assertSame(5, BotWebhookEvent::query()->where('status', BotWebhookEvent::STATUS_FAILED)->count());
    }

    public function test_adaptive_spot_short_transition_is_rejected_during_queued_compliance(): void
    {
        $bot = $this->createNativeBot([
            'name' => 'Binance Spot',
            'description' => 'Binance Spot Trading',
        ], [
            'leverage' => 1,
            'margin_mode' => null,
        ]);

        $this->mock(BotOrderExecutionService::class, function (MockInterface $mock) {
            $mock->shouldNotReceive('execute');
        });

        $response = $this->postJson(route('tradingview-bots.webhook', $bot->webhook_url), $this->adaptivePayload($bot, [
            'alert_id' => 'spot-short',
            'side' => 'sell',
            'current_position' => 'short',
        ]));

        $response->assertStatus(202);
        $eventId = (int) (unhashid((string) $response->json('event_id'))[0] ?? 0);
        app(BotWebhookService::class)->processQueuedEvent($eventId);

        $event = BotWebhookEvent::query()->findOrFail($eventId);
        $this->assertSame(BotWebhookEvent::STATUS_FAILED, $event->status);
        $this->assertSame('Webhook Error: Spot bots only accept long-entry and long-exit signals.', $event->status_message);
    }

    public function test_adaptive_fingerprint_deduplicates_retries_but_keeps_distinct_fills(): void
    {
        $bot = $this->createNativeBot();
        $payload = $this->adaptivePayload($bot);

        $first = $this->postJson(route('tradingview-bots.webhook', $bot->webhook_url), $payload);
        $duplicate = $this->postJson(route('tradingview-bots.webhook', $bot->webhook_url), $payload);
        $distinct = $this->postJson(route('tradingview-bots.webhook', $bot->webhook_url), array_merge($payload, [
            'previous_position' => 'long',
            'previous_position_size' => '1',
            'current_position' => 'long',
            'current_position_size' => '2',
        ]));

        $first->assertStatus(202);
        $duplicate->assertStatus(202);
        $distinct->assertStatus(202);
        $this->assertSame($first->json('event_id'), $duplicate->json('event_id'));
        $this->assertNotSame($first->json('event_id'), $distinct->json('event_id'));
        $this->assertSame(2, BotWebhookEvent::query()->count());
    }

    public function test_newer_adaptive_event_waits_for_earlier_event_to_finish(): void
    {
        $bot = $this->createNativeBot();

        $this->mock(BotOrderExecutionService::class, function (MockInterface $mock) {
            $mock->shouldReceive('execute')
                ->twice()
                ->andReturn(['status' => 'success', 'message' => 'Processed.']);
        });

        $entry = $this->postJson(route('tradingview-bots.webhook', $bot->webhook_url), $this->adaptivePayload($bot, [
            'alert_id' => 'ordered-entry',
        ]));
        $exit = $this->postJson(route('tradingview-bots.webhook', $bot->webhook_url), $this->adaptivePayload($bot, [
            'alert_id' => 'ordered-exit',
            'side' => 'sell',
            'previous_position' => 'long',
            'previous_position_size' => '1',
            'current_position' => 'flat',
            'current_position_size' => '0',
        ]));
        $entryId = (int) (unhashid((string) $entry->json('event_id'))[0] ?? 0);
        $exitId = (int) (unhashid((string) $exit->json('event_id'))[0] ?? 0);

        $this->assertSame('pending', app(BotWebhookService::class)->processQueuedEvent($exitId));
        $this->assertSame(BotWebhookEvent::STATUS_PENDING, BotWebhookEvent::query()->findOrFail($exitId)->status);

        app(BotWebhookService::class)->processQueuedEvent($entryId);
        $this->createActivePosition($bot);
        app(BotWebhookService::class)->processQueuedEvent($exitId);

        $this->assertSame(BotWebhookEvent::STATUS_SUCCESS, BotWebhookEvent::query()->findOrFail($exitId)->status);
    }

    public function test_terminal_queue_failure_marks_event_failed_and_unblocks_newer_event(): void
    {
        $bot = $this->createNativeBot();
        $this->mock(BotOrderExecutionService::class, function (MockInterface $mock) {
            $mock->shouldReceive('execute')
                ->once()
                ->andReturn(['status' => 'success', 'message' => 'Processed after earlier failure.']);
        });
        $older = BotWebhookEvent::query()->create([
            'bot_id' => $bot->id,
            'alert_id' => 'older-pending',
            'webhook_token' => 'secret',
            'webhook_id' => $bot->webhook_id,
            'symbol' => $bot->symbol,
            'status' => BotWebhookEvent::STATUS_PROCESSING,
            'payload' => $this->adaptivePayload($bot, ['alert_id' => 'older-pending']),
            'received_at' => now(),
        ]);

        (new ProcessBotWebhookEvent($older->id))->failed(null);

        $newer = BotWebhookEvent::query()->create([
            'bot_id' => $bot->id,
            'alert_id' => 'newer-pending',
            'webhook_token' => 'secret',
            'webhook_id' => $bot->webhook_id,
            'symbol' => $bot->symbol,
            'action' => 'open',
            'side' => 'buy',
            'position_type' => 'long',
            'status' => BotWebhookEvent::STATUS_PENDING,
            'payload' => $this->adaptivePayload($bot, ['alert_id' => 'newer-pending']),
            'received_at' => now(),
        ]);
        app(BotWebhookService::class)->processQueuedEvent($newer->id);

        $this->assertSame(BotWebhookEvent::STATUS_FAILED, $older->fresh()->status);
        $this->assertSame('Webhook processing failed after all queue retry attempts.', $older->fresh()->status_message);
        $this->assertSame(BotWebhookEvent::STATUS_SUCCESS, $newer->fresh()->status);
    }
}
