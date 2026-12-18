<?php

namespace Tests\Unit\TradingBots;

use App\Models\Bot;
use App\Models\BotHistory;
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

    public function test_scale_in_protection_reports_application_only_when_native_orders_are_unsupported(): void
    {
        [$bot, $position] = $this->scaleInProtectionFixture();
        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->shouldReceive('supportsNativeProtectionOrders')->once()->andReturnFalse();
        $adapter->shouldNotReceive('symbolInfo');
        $adapter->shouldNotReceive('cancelOpenOrders');
        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldReceive('forAccount')->once()->andReturn($adapter);

        $result = (new BotSlTpService($manager))->reconcileAfterPositionScale($bot, $position);

        $this->assertSame('application_only', $result['status']);
        $this->assertStringContainsString('price evaluation remains active', $result['message']);
    }

    public function test_every_registered_adapter_without_native_orders_keeps_application_protection_active(): void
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
            [$bot, $position] = $this->scaleInProtectionFixture($marketType, $driver, $vendor);

            $result = $service->reconcileAfterPositionScale($bot, $position);

            $this->assertSame('application_only', $result['status'], $driver);
            $this->assertStringContainsString('price evaluation remains active', $result['message'], $driver);
        }
    }

    public function test_scale_in_protection_surfaces_native_cancel_failure_for_retry(): void
    {
        [$bot, $position] = $this->scaleInProtectionFixture();
        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->shouldReceive('supportsNativeProtectionOrders')->once()->andReturnTrue();
        $adapter->shouldReceive('symbolInfo')->once()->with('BTCUSDT', 'testnet')->andReturn($this->symbolRules());
        $adapter->shouldReceive('cancelOpenOrders')->once()->andReturn([
            'ok' => false,
            'message' => 'Temporary exchange failure.',
        ]);
        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldReceive('forAccount')->once()->andReturn($adapter);

        $result = (new BotSlTpService($manager))->reconcileAfterPositionScale($bot, $position);

        $this->assertSame('degraded', $result['status']);
        $this->assertSame('Temporary exchange failure.', $result['message']);
    }

    public function test_native_protection_keeps_existing_orders_when_symbol_rules_are_unavailable(): void
    {
        [$bot, $position] = $this->scaleInProtectionFixture();
        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->shouldReceive('supportsNativeProtectionOrders')->once()->andReturnTrue();
        $adapter->shouldReceive('symbolInfo')->once()->with('BTCUSDT', 'testnet')->andReturn([]);
        $adapter->shouldNotReceive('cancelOpenOrders');
        $adapter->shouldNotReceive('placeStopLossOrder');
        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldReceive('forAccount')->once()->andReturn($adapter);

        $result = (new BotSlTpService($manager))->reconcileAfterPositionScale($bot, $position);

        $this->assertSame('degraded', $result['status']);
        $this->assertStringContainsString('quantity and price rules', $result['message']);
    }


    public function test_scale_in_protection_uses_tracked_native_sync_when_adapter_supports_it(): void
    {
        [$bot, $position] = $this->scaleInProtectionFixture();
        $adapter = Mockery::mock(BinanceFuturesAdapter::class);
        $adapter->shouldReceive('supportsNativeProtectionOrders')->once()->andReturnTrue();
        $adapter->shouldReceive('symbolInfo')->once()->with('BTCUSDT', 'testnet')->andReturn($this->symbolRules());
        $adapter->shouldReceive('syncProtectionOrders')
            ->once()
            ->withArgs(function ($account, $payload) use ($bot, $position) {
                $this->assertSame((int) $bot->exchange_api_key_id, (int) $account->id);
                $this->assertSame('BTCUSDT', $payload['symbol']);
                $this->assertTrue($payload['force_replace']);
                $this->assertSame('SELL', $payload['stop_loss']['side']);
                $this->assertSame('1.5', (string) $payload['stop_loss']['quantity']);
                $this->assertSame('49000.1', (string) $payload['stop_loss']['stopPrice']);
                $this->assertSame([], $payload['existing']);
                $this->assertStringStartsWith('pslp-', $payload['owner_key']);

                return true;
            })
            ->andReturn([
                'ok' => true,
                'status' => 'fulfilled',
                'message' => 'Binance Algo SL/TP protection is synchronized with the current position.',
                'data' => [
                    'protection' => [
                        'provider' => 'binance_futures_algo',
                        'owner_key' => 'pslp-test',
                        'fingerprint' => 'fingerprint-1',
                        'status' => 'ok',
                        'stop_loss' => [
                            'algo_id' => 9001,
                            'client_algo_id' => 'pslp-test-sl',
                        ],
                        'take_profit' => null,
                    ],
                ],
            ]);
        $adapter->shouldNotReceive('cancelOpenOrders');

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldReceive('forAccount')->once()->andReturn($adapter);

        $result = (new BotSlTpService($manager))->reconcileAfterPositionScale($bot, $position);

        $this->assertSame('ok', $result['status']);
        $stored = json_decode((string) $position->fresh()->getAttribute('native_protection'), true);
        $this->assertSame('binance_futures_algo', $stored['provider']);
        $this->assertSame(9001, $stored['stop_loss']['algo_id']);
    }

    public function test_native_protection_success_is_logged_once_and_duplicate_maintenance_is_not_relogged(): void
    {
        [$bot, $position] = $this->scaleInProtectionFixture();
        $state = [
            'provider' => 'binance_futures_algo',
            'release' => BinanceFuturesAdapter::NATIVE_PROTECTION_RELEASE,
            'owner_key' => 'pslp-test',
            'fingerprint' => 'fingerprint-logged',
            'generation' => 1,
            'status' => 'ok',
            'stop_loss' => [
                'algo_id' => 9010,
                'client_algo_id' => 'pslp-test-sl',
            ],
            'take_profit' => null,
        ];

        $adapter = Mockery::mock(BinanceFuturesAdapter::class);
        $adapter->shouldReceive('supportsNativeProtectionOrders')->twice()->andReturnTrue();
        $adapter->shouldReceive('symbolInfo')
            ->twice()
            ->with('BTCUSDT', 'testnet')
            ->andReturn($this->symbolRules());
        $adapter->shouldReceive('syncProtectionOrders')
            ->twice()
            ->andReturn(
                [
                    'ok' => true,
                    'status' => 'fulfilled',
                    'message' => 'Native protection synchronized.',
                    'data' => [
                        'protection' => $state,
                        'responses' => [
                            'stop_loss' => [
                                'ok' => true,
                                'status' => 'fulfilled',
                                'http_status' => 200,
                            ],
                        ],
                    ],
                ],
                [
                    'ok' => true,
                    'status' => 'fulfilled',
                    'message' => 'Native protection already matches.',
                    'data' => [
                        'protection' => $state,
                        'responses' => [],
                    ],
                ]
            );

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldReceive('forAccount')->twice()->andReturn($adapter);

        $service = new BotSlTpService($manager);
        $service->placeSlTpOrders($bot, $position);
        $service->placeSlTpOrders($bot, $position->fresh());

        $history = BotHistory::query()
            ->where('bot_id', $bot->id)
            ->where('bot_position_id', $position->id)
            ->where('name', 'sl_tp_native_protection_synchronized')
            ->get();

        $this->assertCount(1, $history);
        $this->assertStringContainsString(
            'Native Stop Loss protection synchronized successfully.',
            $history->first()->description
        );
        $this->assertStringContainsString('HTTP 200', $history->first()->description);
    }

    public function test_spot_native_protection_uses_the_same_shared_precision_preflight(): void
    {
        [$bot, $position] = $this->scaleInProtectionFixture('spot');
        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->shouldReceive('supportsNativeProtectionOrders')->once()->andReturnTrue();
        $adapter->shouldReceive('symbolInfo')->once()->with('BTCUSDT', 'testnet')->andReturn($this->symbolRules());
        $adapter->shouldReceive('cancelOpenOrders')->once()->andReturn(['ok' => true]);
        $adapter->shouldReceive('placeStopLossOrder')
            ->once()
            ->withArgs(function ($account, array $order): bool {
                $this->assertSame('BTCUSDT', $order['symbol']);
                $this->assertSame('SELL', $order['side']);
                $this->assertSame('1.5', $order['quantity']);
                $this->assertSame('49000.1', $order['stopPrice']);

                return true;
            })
            ->andReturn(['ok' => true]);
        $adapter->shouldNotReceive('placeTakeProfitOrder');
        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldReceive('forAccount')->once()->andReturn($adapter);

        $result = (new BotSlTpService($manager))->reconcileAfterPositionScale($bot, $position);

        $this->assertSame('ok', $result['status']);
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
        $protection = [
            'provider' => 'binance_futures_algo',
            'owner_key' => 'pslp-test',
            'fingerprint' => 'fingerprint-1',
            'status' => 'ok',
            'stop_loss' => [
                'algo_id' => 9101,
                'client_algo_id' => 'pslp-test-sl',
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

        $activeProtection = [
            'provider' => 'binance_futures_algo',
            'owner_key' => 'pslp-phase10-active',
            'fingerprint' => 'phase10-active',
            'status' => 'ok',
            'stop_loss' => [
                'algo_id' => 9301,
                'client_algo_id' => 'pslp-phase10-active-sl',
            ],
            'take_profit' => null,
        ];

        $closedProtection = [
            'provider' => 'binance_futures_algo',
            'owner_key' => 'pslp-phase10-closed',
            'fingerprint' => 'phase10-closed',
            'status' => 'ok',
            'stop_loss' => [
                'algo_id' => 9302,
                'client_algo_id' => 'pslp-phase10-closed-sl',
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
