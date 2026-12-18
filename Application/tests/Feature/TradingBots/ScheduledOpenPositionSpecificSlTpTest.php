<?php

namespace Tests\Feature\TradingBots;

use App\Models\Bot;
use App\Models\BotPosition;
use App\Models\BotScheduledAction;
use App\Models\Exchange;
use App\Services\Exchanges\Contracts\ExchangeAdapter;
use App\Services\Exchanges\ExchangeManager;
use App\Services\TradingBots\BotCopyTradeExecutionService;
use App\Services\TradingBots\BotOrderExecutionService;
use App\Services\TradingBots\BotScheduledActionExecutionService;
use App\Services\TradingBots\BotScheduledActionService;
use App\Services\TradingBots\BotSettingsService;
use App\Services\TradingBots\BotSlTpService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Mockery;
use Tests\Concerns\UsesScheduledActionReleaseSchema;
use Tests\TestCase;

class ScheduledOpenPositionSpecificSlTpTest extends TestCase
{
    use UsesScheduledActionReleaseSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootScheduledActionReleaseSchema();
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    public function test_open_schedule_persists_sl_and_tp_percentages(): void
    {
        [$user, $bot] = $this->createParentBot();

        $scheduled = app(BotScheduledActionService::class)->scheduleForBot($bot, $user, $this->scheduleData([
            'sl_tp_enabled' => true,
            'stop_loss_percentage' => 5,
            'take_profit_percentage' => 10,
        ]));

        $this->assertSame('scheduled_action', $scheduled->sl_tp_config['source']);
        $this->assertSame('percentage', $scheduled->sl_tp_config['stop_loss']['type']);
        $this->assertSame(5.0, (float) $scheduled->sl_tp_config['stop_loss']['value']);
        $this->assertSame(10.0, (float) $scheduled->sl_tp_config['take_profit']['value']);
    }

    public function test_open_schedule_allows_sl_only_without_inheriting_tp(): void
    {
        [$user, $bot] = $this->createParentBot([
            'sl_tp_active' => true,
            'stop_loss_type' => 'percentage',
            'stop_loss_value' => 2,
            'take_profit_type' => 'percentage',
            'take_profit_value' => 4,
        ]);

        $scheduled = app(BotScheduledActionService::class)->scheduleForBot($bot, $user, $this->scheduleData([
            'sl_tp_enabled' => true,
            'stop_loss_percentage' => 5,
        ]));

        $this->assertSame(5.0, (float) $scheduled->sl_tp_config['stop_loss']['value']);
        $this->assertNull($scheduled->sl_tp_config['take_profit']);
    }

    public function test_open_schedule_allows_tp_only_without_inheriting_sl(): void
    {
        [$user, $bot] = $this->createParentBot([
            'sl_tp_active' => true,
            'stop_loss_type' => 'percentage',
            'stop_loss_value' => 2,
            'take_profit_type' => 'percentage',
            'take_profit_value' => 4,
        ]);

        $scheduled = app(BotScheduledActionService::class)->scheduleForBot($bot, $user, $this->scheduleData([
            'sl_tp_enabled' => true,
            'take_profit_percentage' => 10,
        ]));

        $this->assertNull($scheduled->sl_tp_config['stop_loss']);
        $this->assertSame(10.0, (float) $scheduled->sl_tp_config['take_profit']['value']);
    }

    public function test_close_submission_cannot_persist_custom_protection(): void
    {
        [$user, $bot] = $this->createParentBot();
        $position = $this->position($bot, 'long', null);

        $scheduled = app(BotScheduledActionService::class)->scheduleForBot($bot, $user, [
            'action' => 'close',
            'trigger_type' => 'datetime',
            'scheduled_for' => now()->addHour()->format('Y-m-d\TH:i'),
            'scheduled_timezone' => 'UTC',
            'sl_tp_enabled' => true,
            'stop_loss_percentage' => 5,
            'take_profit_percentage' => 10,
        ]);

        $this->assertSame($position->id, $scheduled->bot_position_id);
        $this->assertNull($scheduled->sl_tp_config);
    }

    public function test_old_schedule_without_override_remains_null(): void
    {
        [$user, $bot] = $this->createParentBot();

        $scheduled = app(BotScheduledActionService::class)->scheduleForBot(
            $bot,
            $user,
            $this->scheduleData()
        );

        $this->assertNull($scheduled->sl_tp_config);
    }

    public function test_enabled_protection_requires_at_least_one_target(): void
    {
        [$user, $bot] = $this->createParentBot();

        $this->expectException(ValidationException::class);

        app(BotScheduledActionService::class)->scheduleForBot($bot, $user, $this->scheduleData([
            'sl_tp_enabled' => true,
        ]));
    }

    public function test_zero_negative_and_non_numeric_percentages_are_rejected(): void
    {
        foreach ([0, -1, 'not-a-number'] as $invalid) {
            [$user, $bot] = $this->createParentBot();

            try {
                app(BotScheduledActionService::class)->scheduleForBot($bot, $user, $this->scheduleData([
                    'sl_tp_enabled' => true,
                    'stop_loss_percentage' => $invalid,
                ]));

                $this->fail('Invalid scheduled Stop-Loss percentage was accepted: ' . (string) $invalid);
            } catch (ValidationException $e) {
                $this->assertNotEmpty($e->errors());
            }
        }
    }

    public function test_invalid_stop_loss_percentage_is_rejected(): void
    {
        [$user, $bot] = $this->createParentBot();

        $this->expectException(ValidationException::class);

        app(BotScheduledActionService::class)->scheduleForBot($bot, $user, $this->scheduleData([
            'sl_tp_enabled' => true,
            'stop_loss_percentage' => 100,
        ]));
    }

    public function test_order_execution_snapshots_override_on_the_actual_created_position(): void
    {
        [, $bot] = $this->createParentBot([
            'sl_tp_active' => false,
            'order_size' => 1000,
            'leverage' => 10,
            'bot_closed' => now()->subMinute(),
        ]);

        $adapter = Mockery::mock(ExchangeAdapter::class);
        // Scheduled position-specific SL/TP is application-managed, not newly
        // placed exchange-native protection. Any native placement is a regression.
        $adapter->shouldNotReceive('supportsNativeProtectionOrders');
        $adapter->shouldReceive('position')->once()->andReturn(['data' => ['positionAmt' => 0]]);
        $adapter->shouldReceive('changeLeverage')->once()->andReturn(['ok' => true]);
        $adapter->shouldReceive('latestPrice')->once()->andReturn('100');
        $adapter->shouldReceive('symbolInfo')->once()->andReturn([
            'filters' => [
                [
                    'filterType' => 'PRICE_FILTER',
                    'minPrice' => '0.1',
                    'maxPrice' => '1000000',
                    'tickSize' => '0.1',
                ],
                [
                    'filterType' => 'MARKET_LOT_SIZE',
                    'minQty' => '0.001',
                    'maxQty' => '1000000',
                    'stepSize' => '0.001',
                ],
                [
                    'filterType' => 'MIN_NOTIONAL',
                    'notional' => '5',
                ],
            ],
        ]);
        $adapter->shouldReceive('placeMarketOrder')->once()->andReturn([
            'ok' => true,
            'data' => [
                'avgPrice' => '100',
                'executedQty' => '100',
            ],
        ]);
        $adapter->shouldNotReceive('placeStopLossOrder');
        $adapter->shouldNotReceive('placeTakeProfitOrder');

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldReceive('forAccount')->atLeast()->once()->andReturn($adapter);

        $slTpService = new BotSlTpService($manager);
        $orders = new BotOrderExecutionService(
            $manager,
            app(BotSettingsService::class),
            slTpService: $slTpService
        );

        $result = $orders->executeScheduledOpen($bot, 'long', $this->config(5, 10));

        $this->assertSame('success', $result['status']);
        $this->assertNotEmpty($result['bot_position_id']);

        $position = BotPosition::query()->findOrFail($result['bot_position_id']);
        $this->assertSame('scheduled_action', $position->sl_tp_config['source']);
        $this->assertSame(5.0, (float) $position->sl_tp_config['stop_loss']['value']);
        $this->assertSame(10.0, (float) $position->sl_tp_config['take_profit']['value']);
        $this->assertFalse((bool) $bot->fresh()->sl_tp_active);
    }

    public function test_successful_scheduled_open_passes_snapshot_and_binds_returned_position(): void
    {
        [, $bot] = $this->createParentBot();

        $scheduled = BotScheduledAction::query()->create([
            'bot_id' => $bot->id,
            'action' => 'open',
            'position_type' => 'long',
            'trigger_type' => 'datetime',
            'scheduled_at' => now()->subMinute(),
            'user_timezone' => 'UTC',
            'sl_tp_config' => $this->config(5, 10),
            'status' => BotScheduledAction::STATUS_PENDING,
            'attempt_count' => 0,
            'triggered_at' => now(),
        ]);

        $orders = Mockery::mock(BotOrderExecutionService::class);
        $orders->shouldReceive('executeScheduledOpen')
            ->once()
            ->with(
                Mockery::on(fn (Bot $candidate) => $candidate->id === $bot->id),
                'long',
                $scheduled->sl_tp_config,
                $scheduled->id
            )
            ->andReturnUsing(fn () => [
                'status' => 'success',
                'message' => 'Opened position successfully.',
                'bot_position_id' => $this->position($bot, 'long', $scheduled->sl_tp_config)->id,
            ]);

        (new BotScheduledActionExecutionService($orders))->execute($scheduled->id);

        $position = $bot->positions()->sole();
        $this->assertSame(BotScheduledAction::STATUS_EXECUTED, $scheduled->fresh()->status);
        $this->assertSame($position->id, (int) $scheduled->fresh()->bot_position_id);
    }

    public function test_position_override_wins_over_global_and_global_values_remain_unchanged(): void
    {
        [, $bot] = $this->createParentBot([
            'sl_tp_active' => true,
            'stop_loss_type' => 'percentage',
            'stop_loss_value' => 2,
            'take_profit_type' => 'percentage',
            'take_profit_value' => 4,
        ]);
        $position = $this->position($bot, 'long', $this->config(5, 10));
        $service = app(BotSlTpService::class);

        $this->assertSame(95.0, $service->calculateSlTriggerPrice($bot, $position));
        $this->assertSame(110.0, $service->calculateTpTriggerPrice($bot, $position));

        $bot->refresh();
        $this->assertSame(2.0, (float) $bot->stop_loss_value);
        $this->assertSame(4.0, (float) $bot->take_profit_value);
    }

    public function test_short_position_override_uses_directional_formulas(): void
    {
        [, $bot] = $this->createParentBot(['sl_tp_active' => false]);
        $position = $this->position($bot, 'short', $this->config(5, 10));
        $service = app(BotSlTpService::class);

        $this->assertSame(105.0, $service->calculateSlTriggerPrice($bot, $position));
        $this->assertSame(90.0, $service->calculateTpTriggerPrice($bot, $position));
    }

    public function test_tp_only_override_does_not_inherit_global_stop_loss(): void
    {
        [, $bot] = $this->createParentBot([
            'sl_tp_active' => true,
            'stop_loss_type' => 'percentage',
            'stop_loss_value' => 2,
            'take_profit_type' => 'percentage',
            'take_profit_value' => 4,
        ]);
        $position = $this->position($bot, 'long', $this->config(null, 10));
        $service = app(BotSlTpService::class);

        $this->assertNull($service->calculateSlTriggerPrice($bot, $position));
        $this->assertSame(110.0, $service->calculateTpTriggerPrice($bot, $position));
    }

    public function test_sl_only_override_does_not_inherit_global_take_profit(): void
    {
        [, $bot] = $this->createParentBot([
            'sl_tp_active' => true,
            'stop_loss_type' => 'percentage',
            'stop_loss_value' => 2,
            'take_profit_type' => 'percentage',
            'take_profit_value' => 4,
        ]);
        $position = $this->position($bot, 'long', $this->config(5, null));
        $service = app(BotSlTpService::class);

        $this->assertSame(95.0, $service->calculateSlTriggerPrice($bot, $position));
        $this->assertNull($service->calculateTpTriggerPrice($bot, $position));
    }

    public function test_no_override_falls_back_to_global_configuration(): void
    {
        [, $bot] = $this->createParentBot([
            'sl_tp_active' => true,
            'stop_loss_type' => 'percentage',
            'stop_loss_value' => 2,
            'take_profit_type' => 'percentage',
            'take_profit_value' => 4,
        ]);
        $position = $this->position($bot, 'long', null);
        $service = app(BotSlTpService::class);

        $this->assertSame(98.0, $service->calculateSlTriggerPrice($bot, $position));
        $this->assertSame(104.0, $service->calculateTpTriggerPrice($bot, $position));
    }

    public function test_global_change_after_schedule_does_not_change_schedule_snapshot(): void
    {
        [$user, $bot] = $this->createParentBot([
            'sl_tp_active' => true,
            'stop_loss_type' => 'percentage',
            'stop_loss_value' => 2,
            'take_profit_type' => 'percentage',
            'take_profit_value' => 4,
        ]);

        $scheduled = app(BotScheduledActionService::class)->scheduleForBot(
            $bot,
            $user,
            $this->scheduleData([
                'sl_tp_enabled' => true,
                'stop_loss_percentage' => 5,
                'take_profit_percentage' => 10,
            ])
        );

        $bot->update([
            'stop_loss_value' => 1,
            'take_profit_value' => 2,
        ]);

        $scheduled->forceFill([
            'scheduled_at' => now()->subMinute(),
            'triggered_at' => now(),
        ])->save();

        $orders = Mockery::mock(BotOrderExecutionService::class);
        $orders->shouldReceive('executeScheduledOpen')
            ->once()
            ->with(
                Mockery::on(fn (Bot $candidate) => $candidate->id === $bot->id),
                'long',
                $this->config(5, 10),
                $scheduled->id
            )
            ->andReturnUsing(fn () => [
                'status' => 'success',
                'message' => 'Opened position successfully.',
                'bot_position_id' => $this->position($bot, 'long', $scheduled->sl_tp_config)->id,
            ]);

        (new BotScheduledActionExecutionService($orders))->execute($scheduled->id);

        $position = $bot->positions()->sole();
        $this->assertSame(BotScheduledAction::STATUS_EXECUTED, $scheduled->fresh()->status);
        $this->assertSame($position->id, (int) $scheduled->fresh()->bot_position_id);
        $this->assertSame(95.0, app(BotSlTpService::class)->calculateSlTriggerPrice($bot->fresh(), $position->fresh()));
        $this->assertSame(110.0, app(BotSlTpService::class)->calculateTpTriggerPrice($bot->fresh(), $position->fresh()));
        $this->assertSame(1.0, (float) $bot->fresh()->stop_loss_value);
        $this->assertSame(2.0, (float) $bot->fresh()->take_profit_value);
    }

    public function test_later_price_evaluation_uses_position_override_when_global_is_off(): void
    {
        [, $bot] = $this->createParentBot(['sl_tp_active' => false]);
        $position = $this->position($bot, 'long', $this->config(5, 10));
        $bot->setRelation('activePosition', $position);

        $orders = Mockery::mock(BotOrderExecutionService::class);
        $orders->shouldReceive('execute')
            ->once()
            ->with(
                Mockery::on(fn (Bot $candidate) => $candidate->id === $bot->id),
                Mockery::on(fn (object $event) => $event->action === 'close'
                    && $event->close_reason === 'take_profit')
            )
            ->andReturn(['status' => 'success']);

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldNotReceive('forAccount');
        $manager->shouldNotReceive('driverForExchangeName');

        $triggered = (new BotSlTpService($manager, $orders))
            ->evaluateSlTpWithPrice($bot, 110);

        $this->assertTrue($triggered);
    }

    public function test_global_sl_tp_off_with_position_override_is_selected_for_monitoring(): void
    {
        [, $bot] = $this->createParentBot(['sl_tp_active' => false]);
        $this->position($bot, 'long', $this->config(5, 10));

        $ids = Bot::query()
            ->where('status', true)
            ->where('is_child_bot', false)
            ->needsSlTpEvaluation()
            ->pluck('id')
            ->all();

        $this->assertContains($bot->id, $ids);
    }

    public function test_global_sl_tp_off_without_position_override_stays_excluded(): void
    {
        [, $bot] = $this->createParentBot(['sl_tp_active' => false]);
        $this->position($bot, 'long', null);

        $ids = Bot::query()
            ->where('status', true)
            ->where('is_child_bot', false)
            ->needsSlTpEvaluation()
            ->pluck('id')
            ->all();

        $this->assertNotContains($bot->id, $ids);
    }

    public function test_copy_trading_execution_context_retains_scheduled_percentages(): void
    {
        [, $parent] = $this->createParentBot();
        $childUser = $this->createSubscribedUser(['timezone' => 'UTC']);
        $childAccount = $this->createExchangeApiKey(
            $childUser,
            $parent->exchangeApiKey->exchange,
            ['is_live' => false]
        );
        $child = $this->createBot($childUser, $childAccount, [
            'parent_bot_id' => $parent->id,
            'is_child_bot' => true,
            'symbol' => $parent->symbol,
            'status' => true,
        ]);

        $config = $this->config(5, 10);
        $orders = Mockery::mock(BotOrderExecutionService::class);
        $orders->shouldReceive('execute')
            ->once()
            ->with(
                Mockery::on(fn (Bot $candidate) => $candidate->id === $child->id),
                Mockery::on(function (object $event) use ($config): bool {
                    return $event->action === 'open'
                        && $event->position_type === 'long'
                        && $event->sl_tp_config === $config
                        && $event->propagation === true;
                })
            )
            ->andReturn(['status' => 'success']);

        $this->app->instance(BotOrderExecutionService::class, $orders);

        $service = new BotCopyTradeExecutionService(
            app(ExchangeManager::class),
            $this->app
        );

        $result = $service->executeForChild($child, 'open', [
            'side' => 'BUY',
            'position_type' => 'long',
            'sl_tp_config' => $config,
        ]);

        $this->assertSame('success', $result['status']);
    }

    public function test_position_override_remains_effective_when_global_sl_tp_is_off(): void
    {
        [, $bot] = $this->createParentBot(['sl_tp_active' => false]);
        $position = $this->position($bot, 'long', $this->config(5, 10));

        $effective = app(BotSlTpService::class)->resolveEffectiveConfiguration($bot, $position);

        $this->assertSame('scheduled_action', $effective['source']);
        $this->assertSame(5.0, (float) $effective['stop_loss_value']);
        $this->assertSame(10.0, (float) $effective['take_profit_value']);
    }

    public function test_position_override_close_does_not_disarm_unrelated_global_one_time_target(): void
    {
        [, $bot] = $this->createParentBot([
            'sl_tp_active' => true,
            'stop_loss_type' => 'target_price',
            'stop_loss_value' => 95,
            'take_profit_type' => 'target_price',
            'take_profit_value' => 110,
        ]);
        $position = $this->position($bot, 'long', $this->config(5, 10));

        $disarmed = app(BotSlTpService::class)
            ->disarmOneTimeTargetPrice($bot, 'stop_loss', $position);

        $this->assertFalse($disarmed);
        $this->assertTrue((bool) $bot->fresh()->sl_tp_active);
    }

    public function test_release_schema_contains_both_override_columns(): void
    {
        $this->assertTrue(DB::getSchemaBuilder()->hasColumn('bot_scheduled_actions', 'sl_tp_config'));
        $this->assertTrue(DB::getSchemaBuilder()->hasColumn('bot_positions', 'sl_tp_config'));
    }

    private function scheduleData(array $overrides = []): array
    {
        return array_merge([
            'action' => 'open',
            'position_type' => 'long',
            'trigger_type' => 'datetime',
            'scheduled_for' => now()->addHour()->format('Y-m-d\TH:i'),
            'scheduled_timezone' => 'UTC',
        ], $overrides);
    }

    private function config(?float $sl, ?float $tp): array
    {
        return [
            'source' => 'scheduled_action',
            'stop_loss' => $sl === null ? null : ['type' => 'percentage', 'value' => $sl],
            'take_profit' => $tp === null ? null : ['type' => 'percentage', 'value' => $tp],
        ];
    }

    private function position(Bot $bot, string $type, ?array $config): BotPosition
    {
        return BotPosition::query()->create([
            'bot_id' => $bot->id,
            'side' => $type === 'short' ? 'sell' : 'buy',
            'type' => $type,
            'price_entry' => 100,
            'contracts' => 1,
            'pnl' => 0,
            'sl_tp_config' => $config,
        ]);
    }

    private function createParentBot(array $botOverrides = []): array
    {
        $exchange = $this->createExchange([
            'name' => 'Binance Futures',
            'driver' => Exchange::DRIVER_BINANCE_FUTURES,
            'vendor' => Exchange::VENDOR_BINANCE,
            'market_type' => Exchange::MARKET_TYPE_FUTURES,
        ]);
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser(['timezone' => 'UTC']);
        $account = $this->createExchangeApiKey($user, $exchange, ['is_live' => false]);
        $bot = $this->createBot($user, $account, $botOverrides);

        return [$user, $bot];
    }
}
