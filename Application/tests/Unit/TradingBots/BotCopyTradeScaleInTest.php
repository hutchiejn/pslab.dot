<?php

namespace Tests\Unit\TradingBots;

use App\Models\Bot;
use App\Models\BotInitialMarginHistory;
use App\Models\BotPosition;
use App\Models\BotScaleInExecution;
use App\Services\Exchanges\Contracts\ExchangeAdapter;
use App\Services\Exchanges\ExchangeManager;
use App\Services\TradingBots\BotCopyTradeExecutionService;
use App\Services\TradingBots\BotOrderExecutionService;
use App\Services\TradingBots\BotSettingsService;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

class BotCopyTradeScaleInTest extends TestCase
{
    use UsesMinimalTradingBotSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootMinimalTradingBotSchema();
    }

    public function test_child_scale_in_receives_the_parent_risk_ratios_for_proportional_execution(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $child = $this->createBot($user, $account, [
            'is_child_bot' => true,
            'status' => true,
            'symbol' => 'BTCUSDT',
        ]);

        $captured = null;
        $execution = Mockery::mock(BotOrderExecutionService::class);
        $execution->shouldReceive('execute')
            ->once()
            ->with(Mockery::on(fn (Bot $bot): bool => $bot->is($child)), Mockery::on(function (object $event) use (&$captured): bool {
                $captured = $event;

                return true;
            }))
            ->andReturn(['status' => 'success', 'message' => 'Scaled in.']);
        $this->app->instance(BotOrderExecutionService::class, $execution);

        $result = app(BotCopyTradeExecutionService::class)->executeForChild($child, 'scale_in', [
            'side' => 'BUY',
            'position_type' => 'long',
            'scale_in_execution_key' => 'scale:parent-execution-key',
            'scale_in_position_ratio' => 0.4,
            'min_distance_percent' => 1.5,
            'cooldown_minutes' => 30,
        ]);

        $this->assertSame('success', $result['status']);
        $this->assertSame('scale_in', $captured->action);
        $this->assertTrue($captured->propagation);
        $this->assertSame('scale:parent-execution-key', $captured->scale_in_execution_key);
        $this->assertSame(0.4, $captured->scale_in_position_ratio);
        $this->assertSame(0.4, $captured->scale_in_margin_ratio);
        $this->assertFalse(property_exists($captured, 'max_position_basis_ratio'));
        $this->assertFalse(property_exists($captured, 'max_position_margin_ratio'));
        $this->assertFalse(property_exists($captured, 'max_scale_ins'));
        $this->assertSame(1.5, $captured->min_distance_percent);
        $this->assertSame(30, $captured->cooldown_minutes);
    }

    #[DataProvider('scaleInCatalogStates')]
    public function test_child_scale_in_uses_a_durable_key_and_rechecks_catalog(string $disabledAt): void
    {
        $exchange = $this->createExchange();
        $symbol = $this->createSymbol($exchange, 'BTCUSDT', $disabledAt !== 'start');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $child = $this->createBot($user, $account, [
            'is_child_bot' => true,
            'status' => true,
            'symbol' => 'BTCUSDT',
            'order_size' => 500,
            'leverage' => 10,
        ]);
        BotInitialMarginHistory::query()->create(['bot_id' => $child->id, 'amount' => 50]);
        $position = BotPosition::query()->create([
            'bot_id' => $child->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 20,
            'contracts' => 25,
            'pnl' => 0,
            'opening_data' => ['status' => 'open'],
        ]);

        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->shouldReceive('position')->times(match ($disabledAt) {'start' => 0, 'before-submit' => 1, default => 2})->andReturn(
            ['ok' => true, 'data' => ['positionAmt' => '25', 'entryPrice' => '20']],
            ['ok' => true, 'data' => ['positionAmt' => '35', 'entryPrice' => '19.71428571']]
        );
        $adapter->shouldReceive('latestPrice')->times((int) ($disabledAt !== 'start'))->andReturn('20');
        $adapter->shouldNotReceive('changeLeverage');
        $adapter->shouldReceive('symbolInfo')->times((int) ($disabledAt !== 'start'))->andReturnUsing(function () use ($disabledAt, $symbol) {
            if ($disabledAt === 'before-submit') {
                $symbol->update(['is_enabled' => false]);
            }

            return ['filters' => [
                ['filterType' => 'MARKET_LOT_SIZE', 'minQty' => '0.001', 'maxQty' => '1000', 'stepSize' => '0.001'],
                ['filterType' => 'MIN_NOTIONAL', 'notional' => '5'],
            ]];
        });
        $adapter->shouldReceive('placeMarketOrder')->times((int) ($disabledAt === 'never'))->andReturn([
            'ok' => true,
            'data' => ['status' => 'FILLED', 'executedQty' => '10', 'avgPrice' => '19', 'orderId' => 'child-scale-1'],
        ]);
        $adapter->shouldReceive('queryOrder')->times((int) ($disabledAt === 'never'))->andReturn([
            'ok' => true,
            'data' => ['status' => 'FILLED', 'executedQty' => '10', 'avgPrice' => '19', 'orderId' => 'child-scale-1'],
        ]);
        $manager = Mockery::mock(ExchangeManager::class);
        $lookup = $manager->shouldReceive('forAccount')->andReturn($adapter);
        if ($disabledAt === 'start') {
            $lookup->never();
        } else {
            $lookup->atLeast()->once();
        }
        $this->app->instance(
            BotOrderExecutionService::class,
            new BotOrderExecutionService($manager, app(BotSettingsService::class))
        );

        $context = [
            'side' => 'BUY',
            'position_type' => 'long',
            'scale_in_execution_key' => 'scale:parent-one',
            'scale_in_margin_ratio' => 0.4,
            'min_distance_percent' => 0,
            'cooldown_minutes' => 0,
        ];
        $service = app(BotCopyTradeExecutionService::class);

        $first = $service->executeForChild($child, 'scale_in', $context);

        if ($disabledAt !== 'never') {
            $this->assertSame('failed', $first['status']);
            $this->assertStringContainsString('disabled by the administrator', $first['message']);
            $this->assertSame('25.00000000', $position->fresh()->contracts);
            if ($disabledAt === 'before-submit') {
                $execution = BotScaleInExecution::query()->sole();
                $this->assertSame(BotScaleInExecution::STATUS_FAILED, $execution->status);
                $this->assertNull($execution->submitted_at);
            } else {
                $this->assertDatabaseCount('bot_scale_in_executions', 0);
            }
            return;
        }

        $second = $service->executeForChild($child->fresh(['exchangeApiKey', 'user.subscription']), 'scale_in', $context);

        $this->assertSame('success', $first['status']);
        $this->assertSame('success', $second['status']);
        $this->assertSame(1, BotScaleInExecution::query()->count());
        $this->assertSame('35.00000000', $position->fresh()->contracts);
        $this->assertCount(1, data_get($position->fresh()->opening_data, 'scale_ins'));
    }

    public static function scaleInCatalogStates(): array
    {
        return [['never'], ['start'], ['before-submit']];
    }

    public function test_spot_long_child_scale_in_uses_parent_position_ratio_against_child_basis(): void
    {
        $exchange = $this->createExchange([
            'name' => 'Binance Spot',
            'market_type' => 'spot',
            'driver' => 'binance_spot',
            'vendor' => 'binance',
        ]);
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $child = $this->createBot($user, $account, [
            'is_child_bot' => true,
            'status' => true,
            'leverage' => 1,
        ]);

        $captured = null;
        $execution = Mockery::mock(BotOrderExecutionService::class);
        $execution->shouldReceive('execute')
            ->once()
            ->with(Mockery::on(fn (Bot $bot): bool => $bot->is($child)), Mockery::on(function (object $event) use (&$captured): bool {
                $captured = $event;

                return true;
            }))
            ->andReturn(['status' => 'success', 'message' => 'Spot position scaled.']);
        $this->app->instance(BotOrderExecutionService::class, $execution);

        $result = app(BotCopyTradeExecutionService::class)->executeForChild($child, 'scale_in', [
            'side' => 'BUY',
            'position_type' => 'long',
            'scale_in_execution_key' => 'scale:parent-spot',
            'scale_in_position_ratio' => 0.25,
        ]);

        $this->assertSame('success', $result['status']);
        $this->assertSame('scale_in', $captured->action);
        $this->assertTrue($captured->propagation);
        $this->assertSame(0.25, $captured->scale_in_position_ratio);
        $this->assertSame(0.25, $captured->scale_in_margin_ratio);
        $this->assertFalse(property_exists($captured, 'max_position_basis_ratio'));
    }

    public function test_spot_child_scale_in_applies_parent_ratio_to_its_own_investment_basis(): void
    {
        $exchange = $this->createExchange([
            'name' => 'Binance Spot',
            'market_type' => 'spot',
            'driver' => 'binance_spot',
            'vendor' => 'binance',
        ]);
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $child = $this->createBot($user, $account, [
            'is_child_bot' => true,
            'status' => true,
            'symbol' => 'BTCUSDT',
            'order_size' => 200,
            'leverage' => 1,
        ]);
        $position = BotPosition::query()->create([
            'bot_id' => $child->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 100,
            'contracts' => 2,
            'pnl' => 0,
            'opening_data' => ['status' => 'open'],
        ]);

        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->shouldReceive('position')->twice()->andReturn(
            ['ok' => true, 'data' => ['baseAmount' => '2']],
            ['ok' => true, 'data' => ['baseAmount' => '2.5']]
        );
        $adapter->shouldReceive('latestPrice')->once()->andReturn('100');
        $adapter->shouldNotReceive('changeLeverage');
        $adapter->shouldReceive('symbolInfo')->once()->andReturn([
            'filters' => [
                ['filterType' => 'MARKET_LOT_SIZE', 'minQty' => '0.001', 'maxQty' => '1000', 'stepSize' => '0.001'],
                ['filterType' => 'MIN_NOTIONAL', 'notional' => '5'],
            ],
        ]);
        $adapter->shouldReceive('placeMarketOrder')
            ->once()
            ->with(Mockery::any(), Mockery::on(fn (array $order): bool => $order['side'] === 'BUY'
                && $order['quantity'] === '0.5'
                && $order['leverage'] === 1
                && $order['margin_mode'] === null
                && $order['reduce_only'] === false))
            ->andReturn([
                'ok' => true,
                'data' => ['status' => 'FILLED', 'executedQty' => '0.5', 'avgPrice' => '100', 'orderId' => 'spot-child-scale-1'],
            ]);
        $adapter->shouldReceive('queryOrder')->once()->andReturn([
            'ok' => true,
            'data' => ['status' => 'FILLED', 'executedQty' => '0.5', 'avgPrice' => '100', 'orderId' => 'spot-child-scale-1'],
        ]);
        $adapter->shouldReceive('closeOrderDetails')->once()->andReturn([
            'ok' => true,
            'status' => 'success',
            'data' => [
                'order_status' => 'FILLED',
                'exchange_order_id' => 'spot-child-scale-1',
                'executed_qty' => 0.5,
                'quote_qty' => 50,
                'price_exit' => 100,
                'trades' => [
                    [
                        'price' => 100,
                        'qty' => 0.5,
                        'commission' => 0,
                        'commissionAsset' => 'BTC',
                    ],
                ],
            ],
        ]);
        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldReceive('forAccount')->atLeast()->once()->andReturn($adapter);
        $this->app->instance(
            BotOrderExecutionService::class,
            new BotOrderExecutionService($manager, app(BotSettingsService::class))
        );

        $result = app(BotCopyTradeExecutionService::class)->executeForChild($child, 'scale_in', [
            'side' => 'BUY',
            'position_type' => 'long',
            'scale_in_execution_key' => 'scale:parent-spot-own-basis',
            'scale_in_position_ratio' => 0.25,
            'min_distance_percent' => 0,
            'cooldown_minutes' => 0,
        ]);

        $this->assertSame('success', $result['status']);
        $this->assertSame('2.50000000', $position->fresh()->contracts);
        $this->assertSame(50.0, (float) data_get($position->fresh()->opening_data, 'scale_in_investment_total'));
        $this->assertSame('50.00000000', BotScaleInExecution::query()->sole()->requested_margin);
    }

    public function test_spot_short_child_scale_in_is_rejected_before_order_execution(): void
    {
        $exchange = $this->createExchange([
            'name' => 'Binance Spot',
            'market_type' => 'spot',
            'driver' => 'binance_spot',
            'vendor' => 'binance',
        ]);
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $child = $this->createBot($user, $account, ['is_child_bot' => true, 'status' => true, 'leverage' => 1]);

        $execution = Mockery::mock(BotOrderExecutionService::class);
        $execution->shouldNotReceive('execute');
        $this->app->instance(BotOrderExecutionService::class, $execution);

        $result = app(BotCopyTradeExecutionService::class)->executeForChild($child, 'scale_in', [
            'position_type' => 'short',
            'scale_in_execution_key' => 'scale:parent-spot-short',
        ]);

        $this->assertSame('ignored', $result['status']);
        $this->assertStringContainsString('Spot children can only mirror long-compatible trades', $result['message']);
    }

}
