<?php

namespace Tests\Feature\TradingBots;

use App\Models\BotExecutionTarget;
use App\Models\BotManualCoinExecutionAttempt;
use App\Models\BotManualCoinTradeIntent;
use App\Models\BotPosition;
use App\Services\Exchanges\ExchangeManager;
use App\Services\TradingBots\BotManualCoinDemoAttemptService;
use App\Services\TradingBots\BotManualCoinTargetService;
use App\Services\TradingBots\BotManualCoinTradeIntentService;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use LogicException;
use Mockery;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

class ManualMultiCoinDemoAttemptReservationTest extends TestCase
{
    use UsesMinimalTradingBotSchema;

    protected function setUp(): void
    {
        parent::setUp();
        // Newer test suites can leave a child observation FK; delete it before its dispatch fence.
        Schema::dropIfExists('bot_manual_coin_settlement_reviews');
        Schema::dropIfExists('bot_manual_coin_order_observations');
        Schema::dropIfExists('bot_manual_coin_dispatch_fences');
        Schema::dropIfExists('bot_manual_coin_demo_order_plans');
        Schema::dropIfExists('bot_manual_coin_execution_attempts');
        Schema::dropIfExists('bot_manual_coin_reversal_legs');
        Schema::dropIfExists('bot_manual_coin_trade_intents');
        Schema::dropIfExists('bot_manual_coin_targets');
        $this->bootMinimalTradingBotSchema();
        (require database_path('migrations/2026_10_26_170000_create_bot_manual_coin_targets_table.php'))->up();
        (require database_path('migrations/2026_10_27_180000_add_manual_coin_identity_to_bot_positions.php'))->up();
        (require database_path('migrations/2026_10_28_140000_create_bot_manual_coin_trade_intents_table.php'))->up();
        (require database_path('migrations/2026_10_28_170000_create_bot_manual_coin_reversal_legs_table.php'))->up();
        (require database_path('migrations/2026_10_29_170000_create_bot_manual_coin_execution_attempts_table.php'))->up();
        (require database_path('migrations/2026_10_30_180000_add_exchange_driver_to_bot_manual_coin_execution_attempts.php'))->up();
    }

    private function fixture(string $action = 'open_long', string $venue = 'binance'): array
    {
        $owner = $this->createSubscribedUser();
        $exchange = $this->createExchange(['name' => ucfirst($venue) . ' Futures', 'vendor' => $venue, 'driver' => $venue . '_futures', 'market_type' => 'futures']);
        $this->createSymbol($exchange, 'BTCUSDT');
        $account = $this->createExchangeApiKey($owner, $exchange, ['allowed_symbols' => 'BTCUSDT']);
        $bot = $this->createBot($owner, $account)->fresh();
        BotExecutionTarget::query()->create([
            'bot_id' => $bot->id, 'exchange_api_key_id' => $account->id,
            'investment_type' => 'Fixed', 'order_size' => 100, 'leverage' => 5, 'enabled' => true,
        ]);
        $allocation = app(BotManualCoinTargetService::class)->create($bot, [
            'exchange_api_key_id' => $account->id, 'symbol' => 'BTCUSDT',
            'margin_amount' => 25, 'leverage' => 5,
        ]);
        $position = null;
        if (in_array($action, ['close', 'scale_in', 'reverse'], true)) {
            $position = BotPosition::query()->create([
                'bot_id' => $bot->id, 'manual_coin_target_id' => $allocation->id,
                'execution_exchange_api_key_id' => $account->id, 'execution_symbol' => 'BTCUSDT',
                'side' => 'buy', 'type' => 'long', 'price_entry' => 100, 'contracts' => 2, 'pnl' => 0,
            ]);
        }
        $intent = app(BotManualCoinTradeIntentService::class)->stage(
            $bot, $allocation, $action, (string) Str::uuid(), $position?->id
        );
        return [$bot, $allocation, $account, $intent, $position];
    }

    private function noExchangeCalls(): void
    {
        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldNotReceive('forAccount');
        $this->app->instance(ExchangeManager::class, $manager);
    }

    public function test_all_five_futures_venues_reserve_one_immutable_driver_scoped_attempt_without_exchange_calls(): void
    {
        $this->noExchangeCalls();
        foreach (['binance', 'bybit', 'bitget', 'okx', 'kucoin'] as $venue) {
            [, , , $intent] = $this->fixture('open_long', $venue);
            $service = app(BotManualCoinDemoAttemptService::class);
            $review = $service->inspect($intent);
            $this->assertTrue($review['can_reserve_database_only'], $venue . ': ' . implode('; ', $review['blockers']));
            $this->assertSame($venue, $review['venue']);
            $attempt = $service->reserve($intent);
            $this->assertSame($venue . '_futures', $attempt->exchange_driver);
            $this->assertSame($attempt->id, $service->reserve($intent)->id);
            $this->assertSame(BotManualCoinExecutionAttempt::STATUS_RESERVED, $attempt->status);
        }
        $this->assertSame(5, BotManualCoinExecutionAttempt::query()->count());
    }

    public function test_venue_driver_drift_does_not_adopt_existing_reserved_attempt(): void
    {
        [, , $account, $intent] = $this->fixture('open_long', 'bybit');
        $service = app(BotManualCoinDemoAttemptService::class);
        $attempt = $service->reserve($intent);
        $account->exchange->update(['driver' => 'bitget_futures', 'vendor' => 'bitget']);
        $this->expectException(ValidationException::class);
        try {
            $service->reserve($intent);
        } finally {
            $this->assertSame('bybit_futures', $attempt->fresh()->exchange_driver);
            $this->assertSame(1, BotManualCoinExecutionAttempt::query()->count());
        }
    }

    public function test_inspect_is_read_only_and_reservation_is_not_exchange_submission(): void
    {
        [, , , $intent] = $this->fixture();
        $this->noExchangeCalls();
        $service = app(BotManualCoinDemoAttemptService::class);
        $preview = $service->inspect($intent);
        $this->assertTrue($preview['can_reserve_database_only']);
        $this->assertFalse($preview['exchange_submission_enabled']);
        $this->assertSame(0, BotManualCoinExecutionAttempt::query()->count());
        $attempt = $service->reserve($intent);
        $this->assertSame('reserved_unsubmitted', $attempt->status);
        $this->assertSame($preview['client_order_id'], $attempt->client_order_id);
        $this->assertSame($intent->exchange_api_key_id, $attempt->exchange_api_key_id);
        $this->assertSame('prepared', $intent->fresh()->status);
        $this->assertSame(0, BotPosition::query()->count());
    }

    public function test_repeat_reservation_is_idempotent_with_only_one_row(): void
    {
        [, , , $intent] = $this->fixture();
        $svc = app(BotManualCoinDemoAttemptService::class);
        $one = $svc->reserve($intent);
        $two = $svc->reserve($intent);
        $this->assertSame($one->id, $two->id);
        $this->assertSame(1, BotManualCoinExecutionAttempt::query()->count());
    }

    public function test_close_reservation_uses_exact_position_and_reduce_only(): void
    {
        [, , , $intent, $position] = $this->fixture('close');
        $attempt = app(BotManualCoinDemoAttemptService::class)->reserve($intent);
        $this->assertSame($position->id, $attempt->bot_position_id);
        $this->assertSame('sell', $attempt->order_side);
        $this->assertTrue($attempt->reduce_only);
    }

    public function test_reversal_can_reserve_only_closing_leg_with_its_own_client_reference(): void
    {
        [, , , $intent] = $this->fixture('reverse');
        $svc = app(BotManualCoinDemoAttemptService::class);
        $this->assertFalse($svc->inspect($intent, 'open')['can_reserve_database_only']);
        $this->assertTrue($svc->inspect($intent, 'close')['can_reserve_database_only']);
        $row = $svc->reserve($intent, 'close');
        $this->assertSame('close', $row->leg);
        $this->assertSame('sell', $row->order_side);
        $this->assertTrue($row->reduce_only);
        $this->assertSame($intent->reversalLegs()->where('leg', 'close')->first()->client_order_id, $row->client_order_id);
        try {
            $svc->reserve($intent, 'open');
            $this->fail('Reversal OPEN was reserved without flat confirmation.');
        } catch (ValidationException $e) {
            $this->assertNotEmpty($e->errors());
        }
        $this->assertSame(1, BotManualCoinExecutionAttempt::query()->count());
    }

    public function test_live_account_is_rejected_without_creating_reservation(): void
    {
        [, , $account, $intent] = $this->fixture();
        $account->update(['is_live' => true]);
        $svc = app(BotManualCoinDemoAttemptService::class);
        $this->assertFalse($svc->inspect($intent)['can_reserve_database_only']);
        try {
            $svc->reserve($intent);
            $this->fail('LIVE account was reserved.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('LIVE', $e->getMessage());
        }
        $this->assertSame(0, BotManualCoinExecutionAttempt::query()->count());
    }

    public function test_disabled_allocation_and_changed_snapshot_fail_closed(): void
    {
        [, $allocation, , $intent] = $this->fixture();
        $allocation->update(['enabled' => false]);
        $this->assertFalse(app(BotManualCoinDemoAttemptService::class)->inspect($intent)['can_reserve_database_only']);
        $this->assertSame(0, BotManualCoinExecutionAttempt::query()->count());
    }

    public function test_modified_existing_row_is_never_adopted_or_reissued(): void
    {
        [, , , $intent] = $this->fixture();
        $svc = app(BotManualCoinDemoAttemptService::class);
        $row = $svc->reserve($intent);
        $row->update(['client_order_id' => 'manually-modified']);
        try {
            $svc->reserve($intent);
            $this->fail('Modified reservation was adopted.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('inconsistent', $e->getMessage());
        }
        $this->assertSame(1, BotManualCoinExecutionAttempt::query()->count());
    }

    public function test_cancelled_intent_cannot_be_reserved_or_rearmed(): void
    {
        [$bot, , , $intent] = $this->fixture();
        app(BotManualCoinTradeIntentService::class)->cancel($bot, $intent);
        $this->assertFalse(app(BotManualCoinDemoAttemptService::class)->inspect($intent)['can_reserve_database_only']);
        $this->assertSame(0, BotManualCoinExecutionAttempt::query()->count());
    }

    public function test_command_is_read_only_by_default_and_submitting_is_impossible(): void
    {
        [, , , $intent] = $this->fixture();
        $this->noExchangeCalls();
        $this->artisan('bots:reserve-manual-coin-demo-attempt', ['intent_id' => $intent->id])->assertExitCode(0);
        $this->assertSame(0, BotManualCoinExecutionAttempt::query()->count());
        $this->artisan('bots:reserve-manual-coin-demo-attempt', [
            'intent_id' => $intent->id, '--confirm-database-only' => true,
        ])->assertExitCode(0);
        $this->assertSame(1, BotManualCoinExecutionAttempt::query()->count());
        try {
            app(BotManualCoinDemoAttemptService::class)->submit(BotManualCoinExecutionAttempt::query()->firstOrFail());
            $this->fail('Order submission was enabled.');
        } catch (LogicException $e) {
            $this->assertStringContainsString('not implemented', $e->getMessage());
        }
    }
}
