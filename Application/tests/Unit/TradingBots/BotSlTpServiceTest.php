<?php

namespace Tests\Unit\TradingBots;

use App\Models\Bot;
use App\Models\BotHistory;
use App\Models\BotExecutionTarget;
use App\Models\BotPosition;
use App\Models\Exchange;
use App\Services\Exchanges\Binance\Adapters\BinanceFuturesAdapter;
use App\Services\Exchanges\Contracts\ExchangeAdapter;
use App\Services\Exchanges\ExchangeManager;
use App\Services\Exchanges\ExchangeRegistry;
use App\Services\TradingBots\BotOrderExecutionService;
use App\Services\TradingBots\BotSlTpService;
use Mockery;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

class BotSlTpServiceTest extends TestCase
{
    use UsesMinimalTradingBotSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bootMinimalTradingBotSchema();
    }

    public function test_take_profit_hit_sends_take_profit_close_reason(): void
    {
        $reason = $this->captureCloseReason('take_profit', 'fixed_usdt', 100, 150);

        $this->assertSame('take_profit', $reason);
    }

    public function test_stop_loss_hit_sends_stop_loss_close_reason(): void
    {
        $reason = $this->captureCloseReason('stop_loss', 'fixed_usdt', 100, -150);

        $this->assertSame('stop_loss', $reason);
    }

    public function test_price_match_at_tp_price_returns_take_profit(): void
    {
        $reason = $this->resolveReasonForPrice('buy', [
            'take_profit_type' => 'percentage',
            'take_profit_value' => 20,
        ], 60000);

        $this->assertSame('take_profit', $reason);
    }

    public function test_price_match_at_sl_price_returns_stop_loss(): void
    {
        $reason = $this->resolveReasonForPrice('buy', [
            'stop_loss_type' => 'percentage',
            'stop_loss_value' => 10,
        ], 45000);

        $this->assertSame('stop_loss', $reason);
    }

    public function test_price_match_between_sl_and_tp_returns_null(): void
    {
        $reason = $this->resolveReasonForPrice('buy', [
            'stop_loss_type' => 'percentage',
            'stop_loss_value' => 10,
            'take_profit_type' => 'percentage',
            'take_profit_value' => 20,
        ], 50000);

        $this->assertNull($reason);
    }

    public function test_price_match_at_tp_price_on_short_returns_take_profit(): void
    {
        $reason = $this->resolveReasonForPrice('sell', [
            'take_profit_type' => 'percentage',
            'take_profit_value' => 20,
        ], 40000);

        $this->assertSame('take_profit', $reason);
    }

    public function test_roi_based_long_prices_use_one_percent_move_for_ten_percent_roi_at_ten_x(): void
    {
        $this->assertSame('take_profit', $this->resolveReasonForPrice('buy', [
            'take_profit_type' => 'roi_percentage',
            'take_profit_value' => 10,
        ], 50500));
        $this->assertSame('stop_loss', $this->resolveReasonForPrice('buy', [
            'stop_loss_type' => 'roi_percentage',
            'stop_loss_value' => 10,
        ], 49500));
        $this->assertNull($this->resolveReasonForPrice('buy', [
            'stop_loss_type' => 'roi_percentage',
            'stop_loss_value' => 10,
            'take_profit_type' => 'roi_percentage',
            'take_profit_value' => 10,
        ], 50000));
    }

    public function test_roi_based_short_prices_reverse_direction_at_ten_x(): void
    {
        $this->assertSame('take_profit', $this->resolveReasonForPrice('sell', [
            'take_profit_type' => 'roi_percentage',
            'take_profit_value' => 10,
        ], 49500));
        $this->assertSame('stop_loss', $this->resolveReasonForPrice('sell', [
            'stop_loss_type' => 'roi_percentage',
            'stop_loss_value' => 10,
        ], 50500));
    }

    public function test_roi_threshold_uses_position_exchange_leverage_not_parent_leverage(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $parent = $this->createBot($user, $account, [
            'leverage' => 10,
            'sl_tp_active' => true,
            'take_profit_type' => 'roi_percentage',
            'take_profit_value' => 10,
        ]);
        $child = $this->createBot($user, $account, [
            'leverage' => 5,
            'is_child_bot' => true,
            'parent_bot_id' => $parent->id,
        ]);
        $position = BotPosition::query()->create([
            'bot_id' => $child->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 50000,
            'contracts' => 1,
            'pnl' => 0,
        ]);
        $service = new BotSlTpService(app(ExchangeManager::class));
        $this->assertSame(51000.0, $service->calculateTpTriggerPrice($parent, $position));
    }

    public function test_different_exchange_targets_use_their_own_leverage(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'leverage' => 10,
            'sl_tp_active' => true,
            'take_profit_type' => 'roi_percentage',
            'take_profit_value' => 10,
        ]);
        $target = BotExecutionTarget::query()->create([
            'bot_id' => $bot->id,
            'exchange_api_key_id' => $account->id,
            'investment_type' => 'Fixed',
            'order_size' => 1000,
            'leverage' => 20,
            'enabled' => true,
        ]);
        $position = BotPosition::query()->create([
            'bot_id' => $bot->id,
            'bot_execution_target_id' => $target->id,
            'side' => 'buy', 'type' => 'long',
            'price_entry' => 50000, 'contracts' => 1, 'pnl' => 0,
        ]);
        $service = new BotSlTpService(app(ExchangeManager::class));
        $this->assertSame(20, $service->effectiveLeverage($bot, $position));
        $this->assertSame(50250.0, $service->calculateTpTriggerPrice($bot, $position));
    }

    public function test_fifty_percent_roi_at_ten_x_is_five_percent_market_move_for_both_sides(): void
    {
        $this->assertSame('take_profit', $this->resolveReasonForPrice('buy', [
            'take_profit_type' => 'roi_percentage', 'take_profit_value' => 50,
        ], 52500));
        $this->assertSame('stop_loss', $this->resolveReasonForPrice('buy', [
            'stop_loss_type' => 'roi_percentage', 'stop_loss_value' => 50,
        ], 47500));
        $this->assertSame('take_profit', $this->resolveReasonForPrice('sell', [
            'take_profit_type' => 'roi_percentage', 'take_profit_value' => 50,
        ], 47500));
        $this->assertSame('stop_loss', $this->resolveReasonForPrice('sell', [
            'stop_loss_type' => 'roi_percentage', 'stop_loss_value' => 50,
        ], 52500));
    }

    public function test_position_entry_leverage_snapshot_takes_priority_over_new_target_settings(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'leverage' => 10,
            'sl_tp_active' => true,
            'take_profit_type' => 'roi_percentage',
            'take_profit_value' => 10,
        ]);
        $target = BotExecutionTarget::query()->create([
            'bot_id' => $bot->id, 'exchange_api_key_id' => $account->id,
            'investment_type' => 'Fixed', 'order_size' => 1000,
            'leverage' => 20, 'enabled' => true,
        ]);
        $position = BotPosition::query()->create([
            'bot_id' => $bot->id, 'bot_execution_target_id' => $target->id,
            'side' => 'buy', 'type' => 'long', 'price_entry' => 50000,
            'contracts' => 1, 'pnl' => 0,
            'opening_data' => [
                \App\Services\TradingBots\BotPositionSlTpDisplaySnapshotService::ENTRY_LEVERAGE_KEY => 10,
            ],
        ]);
        $service = new BotSlTpService(app(ExchangeManager::class));
        $this->assertSame(10, $service->effectiveLeverage($bot, $position));
        $this->assertSame(50500.0, $service->calculateTpTriggerPrice($bot, $position));
    }

    public function test_spot_position_ignores_stale_10x_entry_snapshot(): void
    {
        $exchange = $this->createExchange([
            'name' => 'Binance Spot', 'description' => 'Binance Spot',
            'driver' => 'binance_spot', 'market_type' => 'spot',
        ]);
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'leverage' => 1,
            'sl_tp_active' => true,
            'take_profit_type' => 'roi_percentage',
            'take_profit_value' => 10,
        ]);
        $position = BotPosition::query()->create([
            'bot_id' => $bot->id, 'side' => 'buy', 'type' => 'long',
            'price_entry' => 50000, 'contracts' => 1, 'pnl' => 0,
            'opening_data' => [
                \App\Services\TradingBots\BotPositionSlTpDisplaySnapshotService::ENTRY_LEVERAGE_KEY => 10,
            ],
        ]);
        $service = new BotSlTpService(app(ExchangeManager::class));
        $this->assertSame(1, $service->effectiveLeverage($bot, $position));
        $this->assertSame(55000.0, $service->calculateTpTriggerPrice($bot, $position));
    }

    public function test_sltp_scope_check_rejects_cross_bot_cross_target_and_closed_positions(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account);
        $otherBot = $this->createBot($user, $account);
        $otherAccount = $this->createExchangeApiKey($user, $exchange, ['name' => 'Second account']);
        $targets = [];
        foreach ([$account, $otherAccount] as $index => $targetAccount) {
            $targets[] = BotExecutionTarget::query()->create([
                'bot_id' => $bot->id, 'exchange_api_key_id' => $targetAccount->id,
                'investment_type' => 'Fixed', 'order_size' => 1000,
                'leverage' => ($index === 0 ? 10 : 20), 'enabled' => true,
            ]);
        }
        $position = BotPosition::query()->create([
            'bot_id' => $bot->id, 'bot_execution_target_id' => $targets[0]->id,
            'side' => 'buy', 'type' => 'long', 'price_entry' => 50000,
            'contracts' => 1, 'pnl' => 0,
        ]);
        $service = new BotSlTpService(app(ExchangeManager::class));
        $scope = new \ReflectionMethod(BotSlTpService::class, 'positionIsInExecutionScope');
        $this->assertTrue($scope->invoke($service, $bot->forExecutionTarget($targets[0]), $position));
        $this->assertFalse($scope->invoke($service, $bot->forExecutionTarget($targets[1]), $position));
        $this->assertFalse($scope->invoke($service, $otherBot, $position));
        $position->setAttribute('execution_symbol', 'ETHUSDT');
        $this->assertFalse($scope->invoke($service, $bot->forExecutionTarget($targets[0]), $position));
        $position->setAttribute('execution_symbol', 'BTCUSDT');
        $position->setAttribute('execution_exchange_api_key_id', $otherAccount->id);
        $this->assertFalse($scope->invoke($service, $bot->forExecutionTarget($targets[0]), $position));
        $position->setAttribute('execution_exchange_api_key_id', $account->id);
        $this->assertTrue($scope->invoke($service, $bot->forExecutionTarget($targets[0]), $position));
        $position->close_source = BotPosition::CLOSE_SOURCE_BOT_SIGNAL;
        $this->assertFalse($scope->invoke($service, $bot->forExecutionTarget($targets[0]), $position));
    }

    public function test_old_market_price_percentages_remain_price_based(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'take_profit_type' => 'percentage',
            'take_profit_value' => 10,
            'sl_tp_active' => true,
        ]);
        $position = BotPosition::query()->create([
            'bot_id' => $bot->id, 'side' => 'buy', 'type' => 'long',
            'price_entry' => 50000, 'contracts' => 1, 'pnl' => 0,
        ]);
        $this->assertSame(55000.0,
            (new BotSlTpService(app(ExchangeManager::class)))->calculateTpTriggerPrice($bot, $position));
    }

    public function test_market_price_percentage_is_not_divided_by_leverage(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'take_profit_type' => 'percentage',
            'take_profit_value' => 5,
            'stop_loss_type' => 'percentage',
            'stop_loss_value' => 5,
            'sl_tp_active' => true,
        ]);
        $position = BotPosition::query()->create([
            'bot_id' => $bot->id, 'side' => 'buy', 'type' => 'long',
            'price_entry' => 50000, 'contracts' => 1, 'pnl' => 0,
        ]);
        $service = new BotSlTpService(app(ExchangeManager::class));
        foreach ([2, 4, 10] as $leverage) {
            $bot->setAttribute('leverage', $leverage);
            $this->assertSame(52500.0, $service->calculateTpTriggerPrice($bot, $position));
            $this->assertSame(47500.0, $service->calculateSlTriggerPrice($bot, $position));
        }
    }

    public function test_configuration_update_records_once_only_when_values_change(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, ['sl_tp_active' => false]);
        $service = new BotSlTpService(app(ExchangeManager::class));
        $data = [
            'sl_tp_active' => true,
            'stop_loss_type' => 'percentage',
            'stop_loss_value' => 2.5,
            'take_profit_type' => null,
            'take_profit_value' => null,
        ];

        $this->assertTrue($service->updateConfiguration($bot, $data));
        $this->assertFalse($service->updateConfiguration($bot->fresh(), $data));
        $this->assertSame(1, BotHistory::query()
            ->where('bot_id', $bot->id)
            ->where('name', 'sl_tp_configuration_changed')
            ->count());
    }

    public function test_scale_in_protection_reports_application_only_when_no_legacy_native_state_exists(): void
    {
        [$bot, $position] = $this->scaleInProtectionFixture();

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldNotReceive('forAccount');

        $result = (new BotSlTpService($manager))
            ->reconcileAfterPositionScale($bot, $position);

        $this->assertSame('application_only', $result['status']);
        $this->assertStringContainsString(
            'Tradeless-managed SL/TP remains active',
            $result['message']
        );
        $this->assertStringContainsString(
            'No exchange-native TP/SL orders were created',
            $result['message']
        );
    }
    public function test_every_registered_adapter_keeps_tradeless_managed_protection_active(): void
    {
        $drivers = [
            Exchange::DRIVER_BINANCE_SPOT => [Exchange::VENDOR_BINANCE, 'spot'],
            Exchange::DRIVER_BYBIT_FUTURES => [Exchange::VENDOR_BYBIT, 'futures'],
            Exchange::DRIVER_BYBIT_SPOT => [Exchange::VENDOR_BYBIT, 'spot'],
            Exchange::DRIVER_BITGET_FUTURES => [Exchange::VENDOR_BITGET, 'futures'],
            Exchange::DRIVER_BITGET_SPOT => [Exchange::VENDOR_BITGET, 'spot'],
            Exchange::DRIVER_KUCOIN_FUTURES => [Exchange::VENDOR_KUCOIN, 'futures'],
            Exchange::DRIVER_KUCOIN_SPOT => [Exchange::VENDOR_KUCOIN, 'spot'],
            Exchange::DRIVER_OKX_FUTURES => [Exchange::VENDOR_OKX, 'futures'],
            Exchange::DRIVER_OKX_SPOT => [Exchange::VENDOR_OKX, 'spot'],
        ];

        $service = new BotSlTpService(app(ExchangeManager::class));

        foreach ($drivers as $driver => [$vendor, $marketType]) {
            [$bot, $position] = $this->scaleInProtectionFixture(
                $marketType,
                $driver,
                $vendor
            );

            $result = $service->reconcileAfterPositionScale(
                $bot,
                $position
            );

            $this->assertSame(
                'application_only',
                $result['status'],
                $driver
            );

            $this->assertStringContainsString(
                'Tradeless-managed SL/TP remains active',
                $result['message'],
                $driver
            );
        }
    }
    public function test_scale_in_protection_surfaces_tracked_legacy_cancel_failure_for_retry(): void
    {
        [$bot, $position] = $this->scaleInProtectionFixture();

        $ownerKey = 'pslp-' . substr(hash('sha256', $bot->id . ':' . $position->id), 0, 16);
        $tracked = [
            'provider' => 'binance_futures_algo',
            'owner_key' => $ownerKey,
            'generation' => 1,
            'stop_loss' => [
                'algo_id' => 9001,
                'client_algo_id' => $ownerKey . '-sl-1',
            ],
            'take_profit' => null,
        ];

        $position->forceFill([
            'native_protection' => json_encode($tracked),
        ])->save();

        $adapter = Mockery::mock(BinanceFuturesAdapter::class);
        $adapter->shouldReceive('cancelProtectionOrders')
            ->once()
            ->withArgs(function ($account, array $protection) use ($bot, $tracked): bool {
                $this->assertSame(
                    (int) $bot->exchange_api_key_id,
                    (int) $account->id
                );
                $this->assertSame($tracked, $protection);

                return true;
            })
            ->andReturn([
                'ok' => false,
                'status' => 'failed',
                'message' => 'Temporary exchange failure.',
            ]);

        $adapter->shouldNotReceive('cancelOpenOrders');
        $adapter->shouldNotReceive('syncProtectionOrders');
        $adapter->shouldNotReceive('placeStopLossOrder');
        $adapter->shouldNotReceive('placeTakeProfitOrder');

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldReceive('forAccount')
            ->once()
            ->andReturn($adapter);

        $result = (new BotSlTpService($manager))
            ->reconcileAfterPositionScale($bot, $position);

        $this->assertSame('degraded', $result['status']);
        $this->assertStringContainsString(
            'could not be removed safely',
            $result['message']
        );

        $this->assertNotEmpty(
            $position->fresh()->getAttribute('native_protection')
        );
    }
    public function test_untracked_scale_in_protection_does_not_query_symbol_rules_or_create_native_orders(): void
    {
        [$bot, $position] = $this->scaleInProtectionFixture();

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldNotReceive('forAccount');

        $result = (new BotSlTpService($manager))
            ->reconcileAfterPositionScale($bot, $position);

        $this->assertSame('application_only', $result['status']);
        $this->assertStringContainsString(
            'No exchange-native TP/SL orders were created',
            $result['message']
        );
    }
    public function test_scale_in_protection_cleans_tracked_legacy_native_state_without_recreating_orders(): void
    {
        [$bot, $position] = $this->scaleInProtectionFixture();

        $ownerKey = 'pslp-' . substr(hash('sha256', $bot->id . ':' . $position->id), 0, 16);
        $tracked = [
            'provider' => 'binance_futures_algo',
            'owner_key' => $ownerKey,
            'generation' => 1,
            'stop_loss' => [
                'algo_id' => 9001,
                'client_algo_id' => $ownerKey . '-sl-1',
            ],
            'take_profit' => null,
        ];

        $position->forceFill([
            'native_protection' => json_encode($tracked),
        ])->save();

        $adapter = Mockery::mock(BinanceFuturesAdapter::class);
        $adapter->shouldReceive('cancelProtectionOrders')
            ->once()
            ->withArgs(function ($account, array $protection) use ($bot, $tracked): bool {
                $this->assertSame(
                    (int) $bot->exchange_api_key_id,
                    (int) $account->id
                );
                $this->assertSame($tracked, $protection);

                return true;
            })
            ->andReturn([
                'ok' => true,
                'status' => 'fulfilled',
                'message' => 'Tracked legacy protection cancelled.',
            ]);

        $adapter->shouldNotReceive('cancelOpenOrders');
        $adapter->shouldNotReceive('syncProtectionOrders');
        $adapter->shouldNotReceive('placeStopLossOrder');
        $adapter->shouldNotReceive('placeTakeProfitOrder');

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldReceive('forAccount')
            ->once()
            ->andReturn($adapter);

        $service = new BotSlTpService($manager);

        $first = $service->reconcileAfterPositionScale(
            $bot,
            $position
        );

        $second = $service->reconcileAfterPositionScale(
            $bot,
            $position->fresh()
        );

        $this->assertSame('application_only', $first['status']);
        $this->assertSame('application_only', $second['status']);
    }
    public function test_application_owned_protection_does_not_record_native_synchronization_history(): void
    {
        [$bot, $position] = $this->scaleInProtectionFixture();

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldNotReceive('forAccount');

        $service = new BotSlTpService($manager);

        $service->reconcileAfterPositionScale($bot, $position);
        $service->reconcileAfterPositionScale($bot, $position->fresh());

        $history = BotHistory::query()
            ->where('bot_id', $bot->id)
            ->where('bot_position_id', $position->id)
            ->where('name', 'sl_tp_native_protection_synchronized')
            ->get();

        $this->assertCount(0, $history);
    }
    public function test_spot_scale_in_protection_remains_application_only_without_native_orders(): void
    {
        [$bot, $position] = $this->scaleInProtectionFixture('spot');

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldNotReceive('forAccount');

        $result = (new BotSlTpService($manager))
            ->reconcileAfterPositionScale($bot, $position);

        $this->assertSame('application_only', $result['status']);
        $this->assertStringContainsString(
            'No exchange-native TP/SL orders were created',
            $result['message']
        );
    }
    public function test_every_registered_adapter_declares_actual_native_protection_capability(): void
    {
        $expected = [
            Exchange::DRIVER_BINANCE_FUTURES => true,
            Exchange::DRIVER_BINANCE_SPOT => false,
            Exchange::DRIVER_BYBIT_FUTURES => false,
            Exchange::DRIVER_BYBIT_SPOT => false,
            Exchange::DRIVER_BITGET_FUTURES => false,
            Exchange::DRIVER_BITGET_SPOT => false,
            Exchange::DRIVER_KUCOIN_FUTURES => false,
            Exchange::DRIVER_KUCOIN_SPOT => false,
            Exchange::DRIVER_OKX_FUTURES => false,
            Exchange::DRIVER_OKX_SPOT => false,
        ];
        $registry = app(ExchangeRegistry::class);

        $this->assertSame(array_keys($expected), $registry->keys());
        foreach ($expected as $driver => $supported) {
            $this->assertSame(
                $supported,
                $registry->adapter($driver)->supportsNativeProtectionOrders(),
                $driver
            );
        }
    }

    public function test_cancel_sl_tp_uses_tracked_native_order_ids_instead_of_symbol_wide_cancel(): void
    {
        [$bot, $position] = $this->scaleInProtectionFixture();
        $ownerKey = 'pslp-' . substr(hash('sha256', $bot->id . ':' . $position->id), 0, 16);
        $protection = [
            'provider' => 'binance_futures_algo',
            'owner_key' => $ownerKey,
            'fingerprint' => 'fingerprint-1',
            'generation' => 1,
            'status' => 'ok',
            'stop_loss' => [
                'algo_id' => 9101,
                'client_algo_id' => $ownerKey . '-sl-1',
            ],
            'take_profit' => null,
        ];
        $position->setAttribute('native_protection', json_encode($protection));
        $position->price_exit = 50000;
        $position->close_source = BotPosition::CLOSE_SOURCE_MANUAL_UI;
        $position->save();

        $adapter = Mockery::mock(BinanceFuturesAdapter::class);
        $adapter->shouldReceive('supportsNativeProtectionOrders')->once()->andReturnTrue();
        $adapter->shouldReceive('cancelProtectionOrders')
            ->once()
            ->withArgs(function ($account, $tracked) use ($protection) {
                $this->assertSame($protection, $tracked);

                return true;
            })
            ->andReturn([
                'ok' => true,
                'status' => 'fulfilled',
            ]);
        $adapter->shouldNotReceive('cancelOpenOrders');

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldReceive('forAccount')->once()->andReturn($adapter);

        $result = (new BotSlTpService($manager))->retryTrackedProtectionCleanup($bot);

        $this->assertTrue($result['ok']);
        $this->assertNull($position->fresh()->getAttribute('native_protection'));
    }

    public function test_cancel_sl_tp_fallback_skips_newer_semantically_closed_position_with_missing_exit_price(): void
    {
        [$bot, $activePosition] = $this->scaleInProtectionFixture();

        $activeOwnerKey = 'pslp-' . substr(hash('sha256', $bot->id . ':' . $activePosition->id), 0, 16);
        $activeProtection = [
            'provider' => 'binance_futures_algo',
            'owner_key' => $activeOwnerKey,
            'fingerprint' => 'phase10-active',
            'generation' => 1,
            'status' => 'ok',
            'stop_loss' => [
                'algo_id' => 9301,
                'client_algo_id' => $activeOwnerKey . '-sl-1',
            ],
            'take_profit' => null,
        ];

        $activePosition->setAttribute(
            'native_protection',
            json_encode($activeProtection)
        );
        $activePosition->save();

        $closedPosition = BotPosition::query()->create([
            'bot_id' => $bot->id,
            'side' => 'sell',
            'type' => 'short',
            'price_entry' => 51000,
            'price_exit' => null,
            'contracts' => 1,
            'pnl' => 0,
            'opening_data' => ['status' => 'open'],
            'closing_data' => ['status' => 'closed'],
            'is_manual_close' => false,
            'close_source' =>
                BotPosition::CLOSE_SOURCE_EXCHANGE_AUTO_CLOSED,
            'close_status' =>
                BotPosition::CLOSE_STATUS_SYNCED,
            'close_synced_at' => now(),
        ]);

        $closedOwnerKey = 'pslp-' . substr(hash('sha256', $bot->id . ':' . $closedPosition->id), 0, 16);
        $closedProtection = [
            'provider' => 'binance_futures_algo',
            'owner_key' => $closedOwnerKey,
            'fingerprint' => 'phase10-closed',
            'generation' => 1,
            'status' => 'ok',
            'stop_loss' => [
                'algo_id' => 9302,
                'client_algo_id' => $closedOwnerKey . '-sl-1',
            ],
            'take_profit' => null,
        ];
        $closedPosition->setAttribute(
            'native_protection',
            json_encode($closedProtection)
        );
        $closedPosition->save();

        $adapter = Mockery::mock(
            BinanceFuturesAdapter::class
        );

        $adapter
            ->shouldReceive(
                'supportsNativeProtectionOrders'
            )
            ->once()
            ->andReturnTrue();

        $adapter
            ->shouldReceive('cancelProtectionOrders')
            ->once()
            ->withArgs(
                function (
                    $account,
                    $tracked
                ) use ($activeProtection) {
                    $this->assertSame(
                        $activeProtection,
                        $tracked
                    );

                    return true;
                }
            )
            ->andReturn([
                'ok' => true,
                'status' => 'fulfilled',
            ]);

        $adapter->shouldNotReceive(
            'cancelOpenOrders'
        );

        $manager = Mockery::mock(
            ExchangeManager::class
        );

        $manager
            ->shouldReceive('forAccount')
            ->once()
            ->andReturn($adapter);

        $result = (
            new BotSlTpService($manager)
        )->cancelSlTpOrders(
            $bot,
            null
        );

        $this->assertTrue($result['ok']);

        $this->assertNull(
            $activePosition
                ->fresh()
                ->getAttribute('native_protection')
        );

        $this->assertNotNull(
            $closedPosition
                ->fresh()
                ->getAttribute('native_protection')
        );
    }

    protected function resolveReasonForPrice(string $side, array $botOptions, float $exitPrice): ?string
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, array_merge([
            'symbol' => 'BTCUSDT',
            'sl_tp_active' => true,
        ], $botOptions));

        $position = BotPosition::query()->create([
            'bot_id' => $bot->id,
            'side' => $side,
            'type' => $side === 'buy' ? 'long' : 'short',
            'price_entry' => 50000,
            'contracts' => 1,
            'pnl' => 0,
        ]);

        $service = new BotSlTpService(app(ExchangeManager::class));

        return $service->resolveCloseReasonForPrice($bot, $position, $exitPrice);
    }

    protected function captureCloseReason(string $target, string $type, float $value, float $positionPnl): ?string
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'symbol' => 'BTCUSDT',
            'sl_tp_active' => true,
            ($target === 'take_profit' ? 'take_profit_type' : 'stop_loss_type') => $type,
            ($target === 'take_profit' ? 'take_profit_value' : 'stop_loss_value') => $value,
        ]);

        BotPosition::query()->create([
            'bot_id' => $bot->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 50000,
            'contracts' => 1,
            'pnl' => $positionPnl,
        ]);

        $reason = null;
        $execution = Mockery::mock(BotOrderExecutionService::class);
        $execution->shouldReceive('execute')->once()->withArgs(function ($bot, $event) use (&$reason) {
            $reason = $event->close_reason ?? null;

            return true;
        })->andReturn(['status' => 'success']);

        $service = new BotSlTpService(app(ExchangeManager::class), $execution);
        $service->evaluateSlTp($bot);

        return $reason;
    }

    protected function scaleInProtectionFixture(
        string $marketType = 'futures',
        ?string $driver = null,
        ?string $vendor = null
    ): array
    {
        if ($marketType === 'spot') {
            $driver ??= Exchange::DRIVER_BINANCE_SPOT;
            $vendor ??= Exchange::VENDOR_BINANCE;
        } else {
            $driver ??= Exchange::DRIVER_BINANCE_FUTURES;
            $vendor ??= Exchange::VENDOR_BINANCE;
        }

        $marketLabel = $marketType === 'spot' ? 'Spot' : 'Futures';
        $exchange = $this->createExchange([
            'name' => ucfirst($vendor) . ' ' . $marketLabel,
            'description' => ucfirst($vendor) . ' ' . $marketLabel,
            'driver' => $driver,
            'vendor' => $vendor,
            'market_type' => $marketType,
        ]);
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'sl_tp_active' => true,
            'stop_loss_type' => 'percentage',
            'stop_loss_value' => 2,
        ]);
        $position = BotPosition::query()->create([
            'bot_id' => $bot->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 50000.12345678,
            'contracts' => 1.50000009,
            'pnl' => 0,
        ]);

        return [$bot, $position];
    }

    protected function symbolRules(): array
    {
        return [
            'filters' => [
                [
                    'filterType' => 'PRICE_FILTER',
                    'minPrice' => '0.10000000',
                    'maxPrice' => '1000000.00000000',
                    'tickSize' => '0.10000000',
                ],
                [
                    'filterType' => 'MARKET_LOT_SIZE',
                    'minQty' => '0.00100000',
                    'maxQty' => '1000.00000000',
                    'stepSize' => '0.00100000',
                ],
            ],
        ];
    }
}
