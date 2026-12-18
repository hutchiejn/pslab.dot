<?php

namespace Tests\Feature\TradingBots;

use App\Models\BotExecutionTarget;
use App\Models\BotManualCoinExecutionAttempt;
use App\Models\BotManualCoinDispatchFence;
use App\Models\BotManualCoinTradeIntent;
use App\Models\BotPosition;
use App\Services\Exchanges\ExchangeManager;
use App\Services\TradingBots\BotManualCoinDemoAttemptService;
use App\Services\TradingBots\BotManualCoinDispatchFenceService;
use App\Services\TradingBots\BotManualCoinTargetService;
use App\Services\TradingBots\BotManualCoinTradeIntentService;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use LogicException;
use Mockery;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

class ManualMultiCoinDispatchFenceTest extends TestCase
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
        (require database_path('migrations/2026_10_30_190000_create_bot_manual_coin_dispatch_fences_table.php'))->up();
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


    public function test_all_five_venues_prepare_only_one_driver_scoped_fence_without_network(): void
    {
        $this->noExchangeCalls();
        foreach (['binance', 'bybit', 'bitget', 'okx', 'kucoin'] as $venue) {
            [, , , $intent] = $this->fixture('open_long', $venue);
            $attempt = app(BotManualCoinDemoAttemptService::class)->reserve($intent);
            $service = app(BotManualCoinDispatchFenceService::class);
            $review = $service->inspect($attempt);
            $this->assertTrue($review['can_prepare_database_fence'], $venue . ': ' . implode('; ', $review['blockers']));
            $row = $service->prepare($attempt);
            $this->assertSame($attempt->client_order_id, $row->client_order_id);
            $this->assertSame($venue . '_futures', $row->exchange_driver);
            $this->assertSame(BotManualCoinDispatchFence::STATUS_PREPARED, $row->status);
            $this->assertFalse($review['submission_enabled']);
        }
        $this->assertSame(5, BotManualCoinDispatchFence::query()->count());
    }

    public function test_prepare_is_idempotent_and_does_not_change_intent(): void
    {
        [, , , $intent] = $this->fixture();
        $this->noExchangeCalls();
        $attempt = app(BotManualCoinDemoAttemptService::class)->reserve($intent);
        $s = app(BotManualCoinDispatchFenceService::class);
        $one = $s->prepare($attempt);
        $two = $s->prepare($attempt);
        $this->assertSame($one->id, $two->id);
        $this->assertSame(1, BotManualCoinDispatchFence::query()->count());
        $this->assertSame('prepared', $intent->fresh()->status);
        $this->assertSame(0, BotPosition::query()->count());
    }

    public function test_mutated_fence_identity_cannot_be_adopted(): void
    {
        [, , , $intent] = $this->fixture();
        $attempt = app(BotManualCoinDemoAttemptService::class)->reserve($intent);
        $s = app(BotManualCoinDispatchFenceService::class);
        $fence = $s->prepare($attempt);
        $fence->update(['identity_digest' => str_repeat('0', 64)]);
        $this->expectException(ValidationException::class);
        $s->prepare($attempt);
    }

    public function test_unknown_fence_cannot_be_rearmed_or_returned_as_prepared(): void
    {
        [, , , $intent] = $this->fixture();
        $attempt = app(BotManualCoinDemoAttemptService::class)->reserve($intent);
        $s = app(BotManualCoinDispatchFenceService::class);
        $fence = $s->prepare($attempt);
        // Model simulated from a crashed worker. No exchange send is performed in this test.
        $fence->update(['status' => BotManualCoinDispatchFence::STATUS_SEND_UNCERTAIN]);
        try {
            $s->prepare($attempt);
            $this->fail('Unknown state was rearmed.');
        } catch (ValidationException $e) {
            $this->assertNotEmpty($e->errors());
        }
        $this->assertSame(BotManualCoinDispatchFence::STATUS_SEND_UNCERTAIN, $fence->fresh()->status);
    }

    public function test_driver_drift_rejects_fence_reuse(): void
    {
        [, , $account, $intent] = $this->fixture('open_long', 'bybit');
        $attempt = app(BotManualCoinDemoAttemptService::class)->reserve($intent);
        $s = app(BotManualCoinDispatchFenceService::class);
        $row = $s->prepare($attempt);
        $account->exchange->update(['driver' => 'okx_futures', 'vendor' => 'okx']);
        $this->expectException(ValidationException::class);
        try { $s->prepare($attempt); }
        finally { $this->assertSame('bybit_futures', $row->fresh()->exchange_driver); }
    }

    public function test_live_account_fails_before_creating_fence(): void
    {
        [, , $account, $intent] = $this->fixture();
        $attempt = app(BotManualCoinDemoAttemptService::class)->reserve($intent);
        $account->update(['is_live' => true]);
        $this->expectException(ValidationException::class);
        try { app(BotManualCoinDispatchFenceService::class)->prepare($attempt); }
        finally { $this->assertSame(0, BotManualCoinDispatchFence::query()->count()); }
    }

    public function test_cancelled_intent_does_not_create_fence(): void
    {
        [, , , $intent] = $this->fixture();
        $attempt = app(BotManualCoinDemoAttemptService::class)->reserve($intent);
        $intent->update(['status' => BotManualCoinTradeIntent::STATUS_CANCELLED]);
        $this->expectException(ValidationException::class);
        app(BotManualCoinDispatchFenceService::class)->prepare($attempt);
    }

    public function test_reversal_open_remains_blocked(): void
    {
        [, , , $intent] = $this->fixture('reverse');
        $s = app(BotManualCoinDemoAttemptService::class);
        $attempt = $s->reserve($intent, 'close');
        $fence = app(BotManualCoinDispatchFenceService::class)->prepare($attempt);
        $this->assertSame('close', $fence->attempt->leg);
        $this->assertTrue($fence->attempt->reduce_only);
        $this->assertSame(1, BotManualCoinDispatchFence::query()->count());
        $this->assertSame(1, BotManualCoinExecutionAttempt::query()->count());
    }

    public function test_hard_submission_gate_blocks_all_venues(): void
    {
        [, , , $intent] = $this->fixture();
        $attempt = app(BotManualCoinDemoAttemptService::class)->reserve($intent);
        $s = app(BotManualCoinDispatchFenceService::class);
        $fence = $s->prepare($attempt);
        $this->expectException(LogicException::class);
        $s->submit($fence);
    }
}
