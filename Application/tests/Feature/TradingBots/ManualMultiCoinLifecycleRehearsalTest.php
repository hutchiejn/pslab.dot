<?php

namespace Tests\Feature\TradingBots;

use App\Models\BotExecutionTarget;
use App\Models\BotPosition;
use App\Services\TradingBots\BotManualCoinAutomationBoundaryService;
use App\Services\TradingBots\BotManualCoinCopyRoutePreviewService;
use App\Services\TradingBots\BotManualCoinOrderRehearsalService;
use App\Services\TradingBots\BotManualCoinTargetService;
use App\Services\TradingBots\BotManualCoinTradeIntentService;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

class ManualMultiCoinLifecycleRehearsalTest extends TestCase
{
    use UsesMinimalTradingBotSchema;

    protected function setUp(): void
    {
        parent::setUp();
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
    }

    private function fixture(): array
    {
        $owner = $this->createSubscribedUser();
        $exchange = $this->createExchange(['name' => 'Binance Futures']);
        $this->createSymbol($exchange, 'BTCUSDT');
        $this->createSymbol($exchange, 'ETHUSDT');
        $account = $this->createExchangeApiKey($owner, $exchange, ['allowed_symbols' => 'BTCUSDT,ETHUSDT']);
        $bot = $this->createBot($owner, $account)->fresh();
        BotExecutionTarget::query()->create([
            'bot_id' => $bot->id, 'exchange_api_key_id' => $account->id,
            'investment_type' => 'Fixed', 'order_size' => 100, 'leverage' => 5, 'enabled' => true,
        ]);
        $service = app(BotManualCoinTargetService::class);
        $btc = $service->create($bot, ['exchange_api_key_id' => $account->id,
            'symbol' => 'BTCUSDT', 'margin_amount' => 25, 'leverage' => 5]);
        $eth = $service->create($bot, ['exchange_api_key_id' => $account->id,
            'symbol' => 'ETHUSDT', 'margin_amount' => 30, 'leverage' => 3]);
        return [$bot, $btc, $eth];
    }

    private function market(string $symbol = 'BTCUSDT', string $step = '0.01'): array
    {
        return [
            'price' => '100',
            'symbol_info' => ['symbol' => $symbol, 'filters' => [
                ['filterType' => 'MARKET_LOT_SIZE', 'stepSize' => $step, 'minQty' => '0.01', 'maxQty' => '10000'],
                ['filterType' => 'MIN_NOTIONAL', 'minNotional' => '5'],
            ]],
        ];
    }

    private function stage($bot, $coin, string $action = 'open_long', ?int $positionId = null)
    {
        return app(BotManualCoinTradeIntentService::class)
            ->stage($bot, $coin, $action, (string) Str::uuid(), $positionId);
    }

    public function test_open_estimate_is_scoped_and_cannot_be_submitted(): void
    {
        [$bot, $btc] = $this->fixture();
        $intent = $this->stage($bot, $btc);
        $result = app(BotManualCoinOrderRehearsalService::class)->rehearse($intent, $this->market());
        $this->assertTrue($result['preview_computable']);
        $this->assertSame('1.25', $result['estimated_base_quantity']);
        $this->assertSame('BTCUSDT', $result['symbol']);
        $this->assertSame((int) $btc->exchange_api_key_id, $result['exchange_account_id']);
        $this->assertSame('buy', $result['side']);
        $this->assertFalse($result['execution_enabled']);
        $this->assertFalse($result['order_submitted']);
        $this->assertSame('prepared', $intent->fresh()->status);
        $this->assertSame(0, BotPosition::query()->count());
    }

    public function test_missing_market_rules_and_wrong_coin_never_look_ready(): void
    {
        [$bot, $btc] = $this->fixture();
        $intent = $this->stage($bot, $btc);
        $service = app(BotManualCoinOrderRehearsalService::class);
        $this->assertFalse($service->rehearse($intent)['preview_computable']);
        $wrong = $service->rehearse($intent, $this->market('ETHUSDT'));
        $this->assertFalse($wrong['preview_computable']);
        $this->assertNull($wrong['estimated_base_quantity']);
    }

    public function test_estimate_fails_min_notional_and_min_quantity(): void
    {
        [$bot, $btc] = $this->fixture();
        $intent = $this->stage($bot, $btc);
        $service = app(BotManualCoinOrderRehearsalService::class);
        $market = $this->market();
        $market['symbol_info']['filters'][1]['minNotional'] = '1000';
        $bad = $service->rehearse($intent, $market);
        $this->assertFalse($bad['preview_computable']);
        $this->assertStringContainsString('minimum notional', implode(' ', $bad['blockers']));
    }

    public function test_close_estimate_uses_exact_position_quantity_not_configured_margin(): void
    {
        [$bot, , $eth] = $this->fixture();
        $position = BotPosition::query()->create([
            'bot_id' => $bot->id, 'manual_coin_target_id' => $eth->id,
            'execution_exchange_api_key_id' => $eth->exchange_api_key_id,
            'execution_symbol' => $eth->symbol, 'side' => 'buy', 'type' => 'long',
            'price_entry' => 80, 'contracts' => 2, 'pnl' => 0,
        ]);
        $intent = $this->stage($bot, $eth, 'close', $position->id);
        $result = app(BotManualCoinOrderRehearsalService::class)->rehearse($intent, $this->market('ETHUSDT'));
        $this->assertTrue($result['preview_computable']);
        $this->assertSame('2.00000000', $result['estimated_base_quantity']);
        $this->assertTrue($result['reduce_only']);
        $this->assertSame('sell', $result['side']);
        $this->assertSame($position->id, $result['position_id']);
        $this->assertFalse($result['position_updated']);
    }

    public function test_cancellation_prevents_rehearsal_from_becoming_ready(): void
    {
        [$bot, $btc] = $this->fixture();
        $intent = $this->stage($bot, $btc);
        app(BotManualCoinTradeIntentService::class)->cancel($bot, $intent);
        $result = app(BotManualCoinOrderRehearsalService::class)->rehearse($intent, $this->market());
        $this->assertFalse($result['database_readiness_passed']);
        $this->assertFalse($result['preview_computable']);
    }

    public function test_sltp_and_copy_boundaries_remain_explicitly_disabled(): void
    {
        [, $btc] = $this->fixture();
        $auto = app(BotManualCoinAutomationBoundaryService::class)->inspect($btc, null);
        $copy = app(BotManualCoinCopyRoutePreviewService::class)->inspect($btc);
        $this->assertFalse($auto['sltp_enabled']);
        $this->assertFalse($auto['scheduled_actions_enabled']);
        $this->assertFalse($copy['execution_enabled']);
        $this->assertFalse($copy['jobs_dispatched']);
        $this->assertSame('BTCUSDT', $copy['source_symbol']);
        $this->assertSame(0, $copy['active_copier_count']);
    }

    public function test_operator_command_is_offline_and_does_not_advance_intent(): void
    {
        [$bot, $btc] = $this->fixture();
        $intent = $this->stage($bot, $btc);
        $this->artisan('bots:rehearse-manual-coin-intent', [
            'intent_id' => $intent->id, '--reference-price' => '100',
        ])->assertExitCode(0);
        $this->assertSame('prepared', $intent->fresh()->status);
        $this->assertSame(0, BotPosition::query()->count());
    }
    public function test_verified_linear_close_can_project_gross_but_never_net_pnl_or_write(): void
    {
        [$bot, , $eth] = $this->fixture();
        $position = BotPosition::query()->create([
            'bot_id' => $bot->id, 'manual_coin_target_id' => $eth->id,
            'execution_exchange_api_key_id' => $eth->exchange_api_key_id,
            'execution_symbol' => $eth->symbol, 'side' => 'buy', 'type' => 'long',
            'price_entry' => 80, 'contracts' => 2, 'pnl' => 0,
        ]);
        $intent = $this->stage($bot, $eth, 'close', $position->id);
        $reference = app(\App\Services\TradingBots\BotManualCoinExecutionEnvelopeService::class)->clientOrderId($intent);
        $response = ['ok' => true, 'data' => ['symbol' => 'ETHUSDT',
            'normalized_order' => [
                'status' => 'FILLED', 'filled_quantity' => 2, 'average_fill_price' => 110,
                'exchange_order_id' => 'read-only-evidence-id', 'client_order_id' => $reference,
            ],
        ]];
        $service = app(\App\Services\TradingBots\BotManualCoinAccountingRehearsalService::class);
        $unknown = $service->preview($intent, $response);
        $this->assertFalse($unknown['projection_possible']);
        $proof = $service->preview($intent, $response, 'base', 'USDT');
        $this->assertTrue($proof['projection_possible']);
        $this->assertSame('60.00000000', $proof['projected_gross_pnl_usdt']);
        $this->assertNull($proof['projected_net_pnl_usdt']);
        $this->assertFalse($proof['position_recorded']);
        $response['data']['normalized_order']['filled_quantity'] = 1;
        $this->assertFalse($service->preview($intent, $response, 'base', 'USDT')['projection_possible']);
        $this->assertNull($position->fresh()->price_exit);
        $this->assertSame('prepared', $intent->fresh()->status);
    }

}
