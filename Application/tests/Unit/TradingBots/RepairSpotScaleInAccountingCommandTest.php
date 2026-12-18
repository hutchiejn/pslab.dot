<?php

namespace Tests\Unit\TradingBots;

use App\Models\BotPosition;
use App\Models\BotScaleInExecution;
use App\Services\Exchanges\Contracts\ExchangeAdapter;
use App\Services\Exchanges\ExchangeManager;
use Mockery;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

class RepairSpotScaleInAccountingCommandTest extends TestCase
{
    use UsesMinimalTradingBotSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootMinimalTradingBotSchema();
    }

    public function test_command_is_dry_run_by_default_and_apply_is_idempotent(): void
    {
        $exchange = $this->createExchange([
            'name' => 'Binance Spot',
            'description' => 'Binance Spot Trading',
            'driver' => 'binance_spot',
            'vendor' => 'binance',
            'market_type' => 'spot',
        ]);
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'symbol' => 'BTCUSDT',
            'status' => true,
        ]);

        $position = BotPosition::query()->create([
            'bot_id' => $bot->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 77786.48824412,
            'contracts' => 0.00255872,
            'pnl' => -0.16081106,
            'opening_data' => [
                'scale_in_investment_total' => 99.50360320,
                'scale_in_amount_total' => 99.50360320,
                'scale_ins' => [[
                    'number' => 1,
                    'execution_key' => 'scale:repair-test',
                    'amount' => 99.50360320,
                    'contracts_added' => 0.00128,
                    'fill_price' => 77737.19,
                    'position_contracts_after' => 0.00255872,
                    'position_entry_after' => 77786.48824412,
                ]],
            ],
        ]);

        BotScaleInExecution::query()->create([
            'bot_id' => $bot->id,
            'bot_position_id' => $position->id,
            'execution_key' => 'scale:repair-test',
            'client_order_id' => 'repair-client-1',
            'source' => 'manual_ui',
            'position_type' => 'long',
            'status' => BotScaleInExecution::STATUS_FILLED,
            'requested_margin' => 99.50360320,
            'requested_quantity' => 0.00128,
            'contracts_before' => 0.00127872,
            'entry_price_before' => 77835.83583584,
            'filled_quantity' => 0.00128,
            'fill_price' => 77737.19,
            'contracts_after' => 0.00255872,
            'entry_price_after' => 77786.48824412,
            'exchange_order_id' => 'repair-order-1',
            'request_payload' => ['market_type' => 'spot'],
            'response_payload' => [
                'submission' => [
                    'ok' => true,
                    'data' => [
                        'status' => 'FILLED',
                        'executedQty' => '0.00128000',
                        'cummulativeQuoteQty' => '99.50360320',
                        'orderId' => 'repair-order-1',
                        'clientOrderId' => 'repair-client-1',
                    ],
                ],
                'order_lookup' => [
                    'ok' => true,
                    'data' => [
                        'status' => 'FILLED',
                        'executedQty' => '0.00128000',
                        'cummulativeQuoteQty' => '99.50360320',
                        'orderId' => 'repair-order-1',
                        'clientOrderId' => 'repair-client-1',
                    ],
                ],
            ],
            'filled_at' => now(),
        ]);

        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->shouldNotReceive('placeMarketOrder');
        $adapter->shouldNotReceive('cancelOpenOrders');
        $adapter->allows('closeOrderDetails')->andReturn([
            'ok' => true,
            'status' => 'success',
            'data' => [
                'order_status' => 'FILLED',
                'executed_qty' => 0.00128,
                'quote_qty' => 99.50360320,
                'price_exit' => 77737.19,
                'exchange_order_id' => 'repair-order-1',
                'client_order_id' => 'repair-client-1',
                'trades' => [[
                    'price' => 77737.19,
                    'qty' => 0.00128,
                    'commission' => 0.00000128,
                    'commissionAsset' => 'BTC',
                ]],
            ],
        ]);
        $adapter->allows('latestPrice')->andReturn('77723.64');

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->allows('forAccount')->andReturn($adapter);
        $this->app->instance(ExchangeManager::class, $manager);

        $this->artisan('bots:repair-spot-scale-in-accounting', [
            '--position' => (string) $position->id,
        ])->assertExitCode(0);

        $this->assertEqualsWithDelta(0.00255872, (float) $position->fresh()->contracts, 0.000000000001);
        $this->assertEqualsWithDelta(77786.48824412, (float) $position->fresh()->price_entry, 0.00000001);

        $this->artisan('bots:repair-spot-scale-in-accounting', [
            '--position' => (string) $position->id,
            '--apply' => true,
        ])->assertExitCode(0);

        $fresh = $position->fresh();
        $this->assertEqualsWithDelta(0.00255744, (float) $fresh->contracts, 0.000000000001);
        $this->assertEqualsWithDelta(77825.42042042, (float) $fresh->price_entry, 0.00000001);
        $this->assertEqualsWithDelta(0.00127872, (float) data_get($fresh->opening_data, 'scale_ins.0.contracts_added'), 0.000000000001);
        $this->assertEqualsWithDelta(0.00000128, (float) data_get($fresh->opening_data, 'scale_ins.0.base_fee'), 0.000000000001);

        $this->artisan('bots:repair-spot-scale-in-accounting', [
            '--position' => (string) $position->id,
            '--apply' => true,
        ])->assertExitCode(0);

        $again = $position->fresh();
        $this->assertEqualsWithDelta((float) $fresh->contracts, (float) $again->contracts, 0.000000000001);
        $this->assertEqualsWithDelta((float) $fresh->price_entry, (float) $again->price_entry, 0.00000001);
    }
}
