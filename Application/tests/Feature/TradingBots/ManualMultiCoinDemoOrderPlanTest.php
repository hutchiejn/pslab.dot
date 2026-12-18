<?php

namespace Tests\Feature\TradingBots;

use App\Models\BotExecutionTarget;
use App\Models\BotManualCoinDemoOrderPlan;
use App\Models\BotManualCoinExecutionAttempt;
use App\Models\BotPosition;
use App\Services\Exchanges\ExchangeManager;
use App\Services\TradingBots\BotManualCoinDemoAttemptService;
use App\Services\TradingBots\BotManualCoinDemoOrderPlanService;
use App\Services\TradingBots\BotManualCoinTargetService;
use App\Services\TradingBots\BotManualCoinTradeIntentService;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use LogicException;
use Mockery;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

class ManualMultiCoinDemoOrderPlanTest extends TestCase
{
    use UsesMinimalTradingBotSchema;

    protected function setUp(): void
    {
        parent::setUp();
        Schema::dropIfExists('bot_manual_coin_demo_order_plans');
        // Newer test suites can leave a child observation FK; delete it before its dispatch fence.
        Schema::dropIfExists('bot_manual_coin_settlement_reviews');
        Schema::dropIfExists('bot_manual_coin_order_observations');
        Schema::dropIfExists('bot_manual_coin_dispatch_fences');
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
        (require database_path('migrations/2026_10_29_220000_create_bot_manual_coin_demo_order_plans_table.php'))->up();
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
            'exchange_api_key_id' => $account->id, 'symbol' => 'BTCUSDT', 'margin_amount' => 25, 'leverage' => 5,
        ]);
        $position = null;
        if (in_array($action, ['close', 'scale_in', 'reverse'], true)) {
            $position = BotPosition::query()->create([
                'bot_id' => $bot->id, 'manual_coin_target_id' => $allocation->id,
                'execution_exchange_api_key_id' => $account->id, 'execution_symbol' => 'BTCUSDT',
                'side' => 'buy', 'type' => 'long', 'price_entry' => 100, 'contracts' => 2,
                'pnl' => 0,
            ]);
        }
        $intent = app(BotManualCoinTradeIntentService::class)->stage(
            $bot, $allocation, $action, (string) Str::uuid(), $position?->id
        );
        $attempt = app(BotManualCoinDemoAttemptService::class)->reserve($intent, $action === 'reverse' ? 'close' : 'single');
        return [$attempt, $intent, $allocation, $account, $position];
    }

    private function market(): array
    {
        return [
            'symbol' => 'BTCUSDT', 'status' => 'TRADING', 'contractType' => 'PERPETUAL',
            'quoteAsset' => 'USDT',
            'filters' => [
                ['filterType' => 'MARKET_LOT_SIZE', 'stepSize' => '0.001', 'minQty' => '0.001', 'maxQty' => '1000'],
                ['filterType' => 'MIN_NOTIONAL', 'notional' => '5'],
            ],
        ];
    }

    private function marketFor(string $venue): array
    {
        $market = $this->market();
        if ($venue === 'bybit') {
            $market['status'] = 'Trading';
            $market['contractType'] = 'LinearPerpetual';
            $market['quoteCoin'] = 'USDT';
        } elseif ($venue === 'bitget') {
            $market['status'] = 'online';
            $market['contractType'] = 'perpetual';
        } elseif ($venue === 'okx') {
            $market += [
                'okx_inst_id' => 'BTC-USDT-SWAP', 'okx_ct_val_ccy' => 'BTC',
                'okx_ct_val' => '0.01', 'okx_lot_sz' => '0.1',
                'okx_min_sz' => '0.1', 'okx_max_mkt_sz' => '10000',
            ];
        } elseif ($venue === 'kucoin') {
            $market += [
                'kucoin_contract_symbol' => 'XBTUSDTM',
                'kucoin_contract_multiplier' => '0.001',
                'kucoin_contract_lot_size' => '1',
                'kucoin_max_market_contracts' => '100000',
            ];
            $market['filters'][0]['filterType'] = 'LOT_SIZE';
        }
        return $market;
    }

    private function disallowNetwork(): void
    {
        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldNotReceive('forAccount');
        $this->app->instance(ExchangeManager::class, $manager);
    }

    public function test_five_venues_can_record_idempotent_offline_worksheets_without_submission(): void
    {
        $this->disallowNetwork();
        foreach (['binance', 'bybit', 'bitget', 'okx', 'kucoin'] as $venue) {
            [$attempt, $intent] = $this->fixture('open_long', $venue);
            $service = app(BotManualCoinDemoOrderPlanService::class);
            $report = $service->inspect($attempt, $this->marketFor($venue), '50000', '0');
            $this->assertTrue($report['offline_preview_computable'], $venue . ': ' . implode('; ', $report['blockers']));
            $this->assertSame('0.002', $report['base_quantity']);
            $this->assertSame($venue, $report['venue']);
            $this->assertFalse($report['submission_enabled']);
            $row = $service->recordOffline($attempt, $this->marketFor($venue), '50000', '0');
            $this->assertSame($row->id, $service->recordOffline($attempt, $this->marketFor($venue), '50000', '0')->id);
            $this->assertSame('prepared', $intent->fresh()->status);
        }
        $this->assertSame(5, BotManualCoinDemoOrderPlan::query()->count());
    }

    public function test_cross_exchange_contract_identity_drift_rejects_recording(): void
    {
        [$attempt] = $this->fixture('open_long', 'okx');
        $market = $this->marketFor('okx');
        $market['okx_ct_val_ccy'] = 'ETH';
        $report = app(BotManualCoinDemoOrderPlanService::class)->inspect($attempt, $market, '50000', '0');
        $this->assertFalse($report['offline_preview_computable']);
        $this->assertSame(0, BotManualCoinDemoOrderPlan::query()->count());
    }

    public function test_offline_inspection_has_no_network_writes_or_submit_permission(): void
    {
        [$attempt] = $this->fixture();
        $this->disallowNetwork();
        $report = app(BotManualCoinDemoOrderPlanService::class)->inspect($attempt, $this->market(), '50000', '0');
        $this->assertTrue($report['offline_preview_computable']);
        $this->assertSame('0.002', $report['base_quantity']);
        $this->assertFalse($report['submission_enabled']);
        $this->assertFalse($report['exchange_evidence_verified']);
        $this->assertSame(0, BotManualCoinDemoOrderPlan::query()->count());
        $this->assertSame('reserved_unsubmitted', $attempt->fresh()->status);
    }

    public function test_record_is_idempotent_with_unchanged_operator_snapshot(): void
    {
        [$attempt, $intent] = $this->fixture();
        $this->disallowNetwork();
        $service = app(BotManualCoinDemoOrderPlanService::class);
        $a = $service->recordOffline($attempt, $this->market(), '50000', '0');
        $b = $service->recordOffline($attempt, $this->market(), '50000', '0');
        $this->assertSame($a->id, $b->id);
        $this->assertSame(1, BotManualCoinDemoOrderPlan::query()->count());
        $this->assertSame('offline_plan_unsubmitted', $a->status);
        $this->assertSame('operator_supplied_unverified', $a->source);
        $this->assertSame('prepared', $intent->fresh()->status);
    }

    public function test_changed_market_evidence_cannot_replace_immutable_plan(): void
    {
        [$attempt] = $this->fixture();
        $service = app(BotManualCoinDemoOrderPlanService::class);
        $service->recordOffline($attempt, $this->market(), '50000', '0');
        $this->expectException(ValidationException::class);
        $service->recordOffline($attempt, $this->market(), '49999', '0');
    }

    public function test_altered_attempt_identity_is_rejected(): void
    {
        [$attempt] = $this->fixture();
        $attempt->update(['order_side' => 'sell']);
        $report = app(BotManualCoinDemoOrderPlanService::class)->inspect($attempt, $this->market(), '50000', '0');
        $this->assertFalse($report['offline_preview_computable']);
        $this->assertSame(0, BotManualCoinDemoOrderPlan::query()->count());
    }

    public function test_live_account_is_blocked_and_no_plan_saved(): void
    {
        [$attempt, , , $account] = $this->fixture();
        $account->update(['is_live' => true]);
        $report = app(BotManualCoinDemoOrderPlanService::class)->inspect($attempt, $this->market(), '50000', '0');
        $this->assertFalse($report['offline_preview_computable']);
        $this->assertSame(0, BotManualCoinDemoOrderPlan::query()->count());
    }

    public function test_close_uses_exact_scoped_position_and_verified_quantity_input(): void
    {
        [$attempt] = $this->fixture('close');
        $service = app(BotManualCoinDemoOrderPlanService::class);
        $report = $service->inspect($attempt, $this->market(), '50000', '2');
        $this->assertTrue($report['offline_preview_computable']);
        $this->assertSame('2', $report['base_quantity']);
        $this->assertTrue($report['reduce_only']);
        $this->assertFalse($service->inspect($attempt, $this->market(), '50000', '1')['offline_preview_computable']);
    }

    public function test_reversal_has_close_only_worksheet_and_opposite_open_held(): void
    {
        [$attempt, $intent] = $this->fixture('reverse');
        $report = app(BotManualCoinDemoOrderPlanService::class)->inspect($attempt, $this->market(), '50000', '2');
        $this->assertTrue($report['offline_preview_computable']);
        $this->assertSame('close', $attempt->leg);
        $this->assertSame('awaiting_verified_flat', $intent->reversalLegs()->where('leg', 'open')->first()->status);
    }

    public function test_submission_entry_point_refuses_every_offline_plan(): void
    {
        [$attempt] = $this->fixture();
        $plan = app(BotManualCoinDemoOrderPlanService::class)->recordOffline($attempt, $this->market(), '50000', '0');
        $this->expectException(LogicException::class);
        app(BotManualCoinDemoOrderPlanService::class)->submit($plan);
    }
}
