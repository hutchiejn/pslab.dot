<?php

namespace Tests\Feature\TradingBots;

use App\Models\BotExecutionTarget;
use App\Models\BotManualCoinDispatchFence;
use App\Services\Exchanges\ExchangeManager;
use App\Services\TradingBots\BotManualCoinDemoAttemptService;
use App\Services\TradingBots\BotManualCoinDemoOrderPlanService;
use App\Services\TradingBots\BotManualCoinDispatchFenceService;
use App\Services\TradingBots\BotManualCoinNativeOrderDraftService;
use App\Services\TradingBots\BotManualCoinTargetService;
use App\Services\TradingBots\BotManualCoinTradeIntentService;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use LogicException;
use Mockery;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

class ManualMultiCoinNativeOrderDraftTest extends TestCase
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

    private function fixture(): array
    {
        $owner = $this->createSubscribedUser();
        $exchange = $this->createExchange(['name' => 'Binance Futures', 'vendor' => 'binance', 'driver' => 'binance_futures', 'market_type' => 'futures']);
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
        app(BotManualCoinDispatchFenceService::class)->prepare($attempt);
        return [$attempt, $account, $allocation];
    }

    private function market(): array
    {
        return [
            'symbol' => 'BTCUSDT', 'status' => 'TRADING', 'contractType' => 'PERPETUAL', 'quoteAsset' => 'USDT',
            'filters' => [
                ['filterType' => 'MARKET_LOT_SIZE', 'stepSize' => '0.001', 'minQty' => '0.001', 'maxQty' => '1000'],
                ['filterType' => 'MIN_NOTIONAL', 'notional' => '5'],
            ],
        ];
    }

    public function test_prepared_fence_and_offline_worksheet_compile_without_network_or_database_writes(): void
    {
        $adapter = Mockery::mock(ExchangeManager::class);
        $adapter->shouldNotReceive('forAccount');
        $this->app->instance(ExchangeManager::class, $adapter);
        [$attempt] = $this->fixture();
        $worksheet = app(BotManualCoinDemoOrderPlanService::class)->inspect($attempt, $this->market(), '50000', '0');
        $draft = app(BotManualCoinNativeOrderDraftService::class)->preview($attempt, $worksheet);
        $this->assertSame('0.002', $draft['body']['quantity']);
        $this->assertSame($attempt->client_order_id, $draft['body']['newClientOrderId']);
        $this->assertFalse($draft['submission_enabled']);
        $this->assertFalse($draft['quantity_source_verified']);
        $this->assertSame('prepared_no_send', $attempt->dispatchFence->fresh()->status);
    }

    public function test_changed_worksheet_client_identity_is_rejected(): void
    {
        [$attempt] = $this->fixture();
        $worksheet = app(BotManualCoinDemoOrderPlanService::class)->inspect($attempt, $this->market(), '50000', '0');
        $worksheet['client_order_id'] = 'other';
        $this->expectException(ValidationException::class);
        app(BotManualCoinNativeOrderDraftService::class)->preview($attempt, $worksheet);
    }

    public function test_uncertain_dispatch_cannot_generate_new_draft(): void
    {
        [$attempt] = $this->fixture();
        $worksheet = app(BotManualCoinDemoOrderPlanService::class)->inspect($attempt, $this->market(), '50000', '0');
        $attempt->dispatchFence->update(['status' => BotManualCoinDispatchFence::STATUS_SEND_UNCERTAIN]);
        $this->expectException(ValidationException::class);
        app(BotManualCoinNativeOrderDraftService::class)->preview($attempt, $worksheet);
    }

    public function test_live_account_change_rejects_draft(): void
    {
        [$attempt, $account] = $this->fixture();
        $worksheet = app(BotManualCoinDemoOrderPlanService::class)->inspect($attempt, $this->market(), '50000', '0');
        $account->update(['is_live' => true]);
        $this->expectException(ValidationException::class);
        app(BotManualCoinNativeOrderDraftService::class)->preview($attempt, $worksheet);
    }

    public function test_submit_remains_hard_disabled(): void
    {
        $this->expectException(LogicException::class);
        app(BotManualCoinNativeOrderDraftService::class)->submit([]);
    }
}
