<?php

namespace Tests\Feature\TradingBots;

use App\Models\BotExecutionTarget;
use App\Models\BotManualCoinDispatchFence;
use App\Models\BotManualCoinExecutionAttempt;
use App\Services\Exchanges\ExchangeManager;
use App\Services\TradingBots\BotManualCoinCrossExchangeReconciliationService;
use App\Services\TradingBots\BotManualCoinDemoAttemptService;
use App\Services\TradingBots\BotManualCoinDispatchFenceService;
use App\Services\TradingBots\BotManualCoinTargetService;
use App\Services\TradingBots\BotManualCoinTradeIntentService;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use LogicException;
use Mockery;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

final class ManualMultiCoinCrossExchangeReconciliationTest extends TestCase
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

    private function prepared(string $venue = 'binance'): array
    {
        $owner = $this->createSubscribedUser();
        $exchange = $this->createExchange([
            'name' => ucfirst($venue) . ' Futures', 'vendor' => $venue,
            'driver' => $venue . '_futures', 'market_type' => 'futures',
        ]);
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
        $intent = app(BotManualCoinTradeIntentService::class)->stage(
            $bot, $allocation, 'open_long', (string) Str::uuid()
        );
        $attempt = app(BotManualCoinDemoAttemptService::class)->reserve($intent);
        $fence = app(BotManualCoinDispatchFenceService::class)->prepare($attempt);
        return [$account, $attempt, $fence];
    }

    private function assertNoNetwork(): void
    {
        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldNotReceive('forAccount');
        $this->app->instance(ExchangeManager::class, $manager);
    }

    public function test_all_five_venues_default_to_zero_network_and_zero_writes(): void
    {
        $this->assertNoNetwork();
        foreach (['binance', 'bybit', 'bitget', 'okx', 'kucoin'] as $venue) {
            [, $attempt, $fence] = $this->prepared($venue);
            $result = app(BotManualCoinCrossExchangeReconciliationService::class)->inspect($attempt);
            $this->assertFalse($result['network_queried']);
            $this->assertFalse($result['submission_enabled']);
            $this->assertFalse($result['position_accounted']);
            $this->assertFalse($result['can_retry_order']);
            $this->assertSame(BotManualCoinDispatchFence::STATUS_PREPARED, $fence->fresh()->status);
        }
        $this->assertSame(5, BotManualCoinDispatchFence::query()->count());
    }

    public function test_live_account_refuses_adapter_before_signed_query(): void
    {
        [$account, $attempt] = $this->prepared('bybit');
        $account->update(['is_live' => true]);
        $this->assertNoNetwork();
        $result = app(BotManualCoinCrossExchangeReconciliationService::class)->inspect($attempt, true);
        $this->assertFalse($result['network_queried']);
        $this->assertNotEmpty($result['blockers']);
    }

    public function test_changed_fence_identity_refuses_adapter_resolution(): void
    {
        [, $attempt, $fence] = $this->prepared('okx');
        $fence->update(['identity_digest' => str_repeat('f', 64)]);
        $this->assertNoNetwork();
        $result = app(BotManualCoinCrossExchangeReconciliationService::class)->inspect($attempt, true);
        $this->assertFalse($result['network_queried']);
        $this->assertNotEmpty($result['blockers']);
    }

    public function test_submission_hard_gate_throws(): void
    {
        [, $attempt] = $this->prepared();
        $this->expectException(LogicException::class);
        app(BotManualCoinCrossExchangeReconciliationService::class)->submit($attempt);
    }
}
