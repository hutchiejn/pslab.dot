<?php

namespace Tests\Unit\TradingBots;

use App\Models\Bot;
use App\Models\BotHistory;
use App\Models\BotPosition;
use App\Services\Exchanges\Contracts\ExchangeAdapter;
use App\Services\Exchanges\ExchangeManager;
use App\Services\Exchanges\ExchangeSettingsService;
use App\Services\TradingBots\BotActivationService;
use App\Services\TradingBots\BotSymbolReservationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Mockery;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

class BotActivationServiceTest extends TestCase
{
    use UsesMinimalTradingBotSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bootMinimalTradingBotSchema();
    }

    public function test_activation_marks_existing_futures_short_position_as_awaiting_flat(): void
    {
        $exchange = $this->createExchange([
            'name' => 'Binance Futures',
            'description' => 'Binance USD-M Futures',
        ]);
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'status' => 0,
            'admin_activated_at' => null,
            'bot_opened' => null,
            'bot_closed' => null,
        ]);

        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->shouldReceive('position')->once()->andReturn([
            'data' => ['positionAmt' => -0.25],
        ]);

        $service = $this->makeService($adapter);

        $activated = $service->activate($bot, false);

        $this->assertSame(1, (int) $activated->status);
        $this->assertNotNull($activated->admin_activated_at);
        $this->assertNotNull($activated->bot_opened);
        $this->assertNull($activated->bot_closed);
        $this->assertSame(Bot::POSITION_SYNC_AWAITING_FLAT, $activated->position_sync_state);
        $this->assertSame('short', $activated->inherited_position_type);
        $this->assertTrue(BotHistory::query()
            ->where('bot_id', $bot->id)
            ->where('name', 'activation_sync_awaiting_flat')
            ->exists());
    }

    public function test_activation_treats_spot_dust_below_minimum_quantity_as_flat(): void
    {
        $exchange = $this->createExchange([
            'name' => 'Binance Spot',
            'description' => 'Binance Spot Trading',
        ]);
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'status' => 0,
            'admin_activated_at' => null,
            'bot_opened' => null,
            'bot_closed' => null,
            'leverage' => 1,
        ]);

        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->shouldReceive('position')->once()->andReturn([
            'data' => [
                'positionAmt' => 0.00000967,
                'baseAmount' => 0.00000967,
            ],
        ]);
        $adapter->shouldReceive('symbolInfo')->once()->andReturn([
            'filters' => [
                [
                    'filterType' => 'MARKET_LOT_SIZE',
                    'minQty' => '0.00001000',
                    'maxQty' => '1000',
                    'stepSize' => '0.00001000',
                ],
            ],
        ]);

        $service = $this->makeService($adapter);

        $activated = $service->activate($bot, false);

        $this->assertSame(1, (int) $activated->status);
        $this->assertNotNull($activated->admin_activated_at);
        $this->assertNull($activated->bot_opened);
        $this->assertNull($activated->bot_closed);
        $this->assertSame(Bot::POSITION_SYNC_READY, $activated->position_sync_state);
        $this->assertNull($activated->inherited_position_type);
        $this->assertFalse(BotHistory::query()
            ->where('bot_id', $bot->id)
            ->where('name', 'activation_sync_awaiting_flat')
            ->exists());
    }

    public function test_activation_treats_spot_balance_below_minimum_notional_as_flat(): void
    {
        $exchange = $this->createExchange([
            'name' => 'Binance Spot',
            'description' => 'Binance Spot Trading',
        ]);
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);

        $bot = $this->createBot($user, $account, [
            'status' => 0,
            'admin_activated_at' => null,
            'bot_opened' => null,
            'bot_closed' => null,
            'leverage' => 1,
        ]);

        $adapter = Mockery::mock(ExchangeAdapter::class);

        $adapter->shouldReceive('position')->once()->andReturn([
            'data' => [
                'positionAmt' => 0.00001088,
                'baseAmount' => 0.00001088,
            ],
        ]);

        $adapter->shouldReceive('symbolInfo')->once()->andReturn([
            'filters' => [
                [
                    'filterType' => 'MARKET_LOT_SIZE',
                    'minQty' => '0.00001000',
                    'maxQty' => '1000',
                    'stepSize' => '0.00001000',
                ],
                [
                    'filterType' => 'MIN_NOTIONAL',
                    'notional' => '5',
                ],
            ],
        ]);

        $adapter->shouldReceive('latestPrice')
            ->once()
            ->with('BTCUSDT', 'testnet')
            ->andReturn('50000');

        $activated = $this->makeService($adapter)->activate($bot, false);

        $this->assertSame(Bot::POSITION_SYNC_READY, $activated->position_sync_state);
        $this->assertNull($activated->bot_opened);
        $this->assertNull($activated->inherited_position_type);

        $this->assertFalse(
            BotHistory::query()
                ->where('bot_id', $bot->id)
                ->where('name', 'activation_sync_awaiting_flat')
                ->exists()
        );
    }

    public function test_activation_keeps_active_local_position_ready_without_exchange_lookup(): void
    {
        $exchange = $this->createExchange([
            'name' => 'Binance Futures',
            'description' => 'Binance USD-M Futures',
        ]);
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'status' => 0,
            'admin_activated_at' => null,
            'bot_opened' => null,
            'bot_closed' => now(),
            'position_sync_state' => Bot::POSITION_SYNC_AWAITING_FLAT,
            'inherited_position_type' => 'long',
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

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldNotReceive('forAccount');

        $service = new BotActivationService(
            $manager,
            app(BotSymbolReservationService::class),
            app(ExchangeSettingsService::class)
        );

        $activated = $service->activate($bot, false);

        $this->assertSame(1, (int) $activated->status);
        $this->assertNotNull($activated->bot_opened);
        $this->assertNull($activated->bot_closed);
        $this->assertSame(Bot::POSITION_SYNC_READY, $activated->position_sync_state);
        $this->assertNull($activated->inherited_position_type);
    }

    public function test_activation_rejects_paused_bot_when_matching_symbol_is_already_active(): void
    {
        $exchange = $this->createExchange([
            'name' => 'Binance Futures',
            'description' => 'Binance USD-M Futures',
        ]);
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange, [
            'account_scope_hash' => hash('sha256', 'binance-futures-account-1'),
            'account_scope_source' => 'exchange_account',
            'account_scope_label' => 'Binance Futures account 1',
        ]);
        $this->createBot($user, $account, [
            'symbol' => 'BTCUSDT',
            'status' => 1,
        ]);
        $pausedBot = $this->createBot($user, $account, [
            'symbol' => 'BTCUSDT',
            'status' => 0,
            'admin_activated_at' => null,
        ]);

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldNotReceive('forAccount');

        $service = new BotActivationService(
            $manager,
            app(BotSymbolReservationService::class),
            app(ExchangeSettingsService::class)
        );

        try {
            $service->activate($pausedBot);

            $this->fail('Expected active symbol validation exception was not thrown.');
        } catch (ValidationException $exception) {
            $this->assertSame(
                'This Binance account/sub-account already has an enabled bot for BTCUSDT. Pause that bot before enabling another one for the same symbol.',
                $exception->errors()['symbol'][0] ?? null
            );
        }

        $this->assertSame(0, (int) $pausedBot->fresh()->status);
    }

    public function test_activation_rolls_back_when_exchange_position_lookup_fails(): void
    {
        $exchange = $this->createExchange([
            'name' => 'Binance Futures',
            'description' => 'Binance USD-M Futures',
        ]);
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'status' => 0,
            'admin_activated_at' => null,
            'bot_opened' => null,
            'bot_closed' => null,
        ]);

        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->shouldReceive('position')->once()->andReturn([
            'ok' => false,
            'message' => 'Exchange unavailable.',
        ]);

        $service = $this->makeService($adapter);

        try {
            $service->activate($bot, false);

            $this->fail('Expected activation validation exception was not thrown.');
        } catch (ValidationException $exception) {
            $this->assertSame(
                'Unable to verify the current exchange position for BTCUSDT. Exchange unavailable.',
                $exception->errors()['status'][0] ?? null
            );
        }

        $bot->refresh();

        $this->assertSame(0, (int) $bot->status);
        $this->assertNull($bot->admin_activated_at);
        $this->assertNull($bot->bot_opened);
        $this->assertNull($bot->bot_closed);
        $this->assertSame(Bot::POSITION_SYNC_READY, $bot->position_sync_state);
        $this->assertNull($bot->inherited_position_type);
        $failure = BotHistory::query()
            ->where('bot_id', $bot->id)
            ->where('name', 'bot_activation_failed')
            ->sole();
        $this->assertSame('The current exchange position could not be verified.', $failure->description);
        $this->assertStringNotContainsString('Exchange unavailable', $failure->description);
    }

    public function test_activation_rejects_when_plan_active_bot_limit_is_reached(): void
    {
        $exchange = $this->createExchange([
            'name' => 'Binance Futures',
            'description' => 'Binance USD-M Futures',
        ]);
        $this->createSymbol($exchange, 'BTCUSDT');
        $this->createSymbol($exchange, 'ETHUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        DB::table('plans')
            ->where('id', $user->subscription->plan_id)
            ->update(['max_active_bots' => 1]);

        $this->createBot($user, $account, [
            'symbol' => 'BTCUSDT',
            'status' => 1,
        ]);

        $pausedBot = $this->createBot($user, $account, [
            'symbol' => 'ETHUSDT',
            'status' => 0,
            'admin_activated_at' => null,
        ]);

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldNotReceive('forAccount');

        $service = new BotActivationService(
            $manager,
            app(BotSymbolReservationService::class),
            app(ExchangeSettingsService::class)
        );

        try {
            $service->activate($pausedBot);

            $this->fail('Expected plan limit validation exception was not thrown.');
        } catch (ValidationException $exception) {
            $this->assertSame(
                'You have reached your plan bot limit. Upgrade your plan to run more bots.',
                $exception->errors()['subscription'][0] ?? null
            );
        }
    }

    public function test_activation_allows_resume_during_billing_cycle_grace_period(): void
    {
        $exchange = $this->createExchange([
            'name' => 'Binance Futures',
            'description' => 'Binance USD-M Futures',
        ]);
        $this->createSymbol($exchange, 'BTCUSDT');
        $this->createSymbol($exchange, 'ETHUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        DB::table('plans')
            ->where('id', $user->subscription->plan_id)
            ->update(['max_active_bots' => 1]);
        DB::table('subscriptions')
            ->where('id', $user->subscription->id)
            ->update(['bot_limits_enforce_after' => now()->addDay()]);

        $this->createBot($user, $account, [
            'symbol' => 'BTCUSDT',
            'status' => 1,
        ]);
        $pausedBot = $this->createBot($user, $account, [
            'symbol' => 'ETHUSDT',
            'status' => 0,
            'admin_activated_at' => null,
        ]);

        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->shouldReceive('position')->once()->andReturn([
            'data' => ['positionAmt' => 0],
        ]);

        $service = $this->makeService($adapter);
        $activated = $service->activate($pausedBot);

        $this->assertSame(1, (int) $activated->status);
    }

    protected function makeService(ExchangeAdapter $adapter): BotActivationService
    {
        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldReceive('forAccount')->once()->andReturn($adapter);

        return new BotActivationService(
            $manager,
            app(BotSymbolReservationService::class),
            app(ExchangeSettingsService::class)
        );
    }
}
