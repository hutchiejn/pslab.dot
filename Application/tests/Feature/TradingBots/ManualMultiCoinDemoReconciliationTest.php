<?php

namespace Tests\Feature\TradingBots;

use App\Models\BotExecutionTarget;
use App\Models\BotManualCoinExecutionAttempt;
use App\Models\BotPosition;
use App\Services\Exchanges\Contracts\ExchangeAdapter;
use App\Services\Exchanges\Contracts\VerifiesTestnetEndpoint;
use App\Services\Exchanges\ExchangeManager;
use App\Services\TradingBots\BotManualCoinDemoAttemptService;
use App\Services\TradingBots\BotManualCoinDemoReconciliationService;
use App\Services\TradingBots\BotManualCoinTargetService;
use App\Services\TradingBots\BotManualCoinTradeIntentService;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Mockery;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

class ManualMultiCoinDemoReconciliationTest extends TestCase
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

    private function fixture(string $action = 'open_long'): array
    {
        $owner = $this->createSubscribedUser();
        $exchange = $this->createExchange(['name' => 'Binance Futures', 'market_type' => 'futures']);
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
        if (in_array($action, ['close', 'reverse'], true)) {
            $position = BotPosition::query()->create([
                'bot_id' => $bot->id, 'manual_coin_target_id' => $allocation->id,
                'execution_exchange_api_key_id' => $account->id, 'execution_symbol' => 'BTCUSDT',
                'side' => 'buy', 'type' => 'long', 'price_entry' => 100, 'contracts' => 2, 'pnl' => 0,
            ]);
        }
        $intent = app(BotManualCoinTradeIntentService::class)->stage(
            $bot, $allocation, $action, (string) Str::uuid(), $position?->id
        );
        $leg = $action === 'reverse' ? 'close' : 'single';
        $attempt = app(BotManualCoinDemoAttemptService::class)->reserve($intent, $leg);
        return [$attempt, $intent, $account];
    }

    private function preventNetwork(): void
    {
        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldNotReceive('forAccount');
        $this->app->instance(ExchangeManager::class, $manager);
    }

    private function bindReadOnlyAdapter(array $order, array $position): void
    {
        $adapter = Mockery::mock(ExchangeAdapter::class . ', ' . VerifiesTestnetEndpoint::class);
        $adapter->shouldReceive('assertTestnetEndpoint')->once()->andReturnNull();
        $adapter->shouldReceive('queryOrder')->once()->andReturn($order);
        $adapter->shouldReceive('position')->once()->andReturn($position);
        foreach (['placeMarketOrder', 'changeLeverage', 'addPositionMargin',
            'cancelOpenOrders', 'placeStopLossOrder', 'placeTakeProfitOrder'] as $method) {
            $adapter->shouldNotReceive($method);
        }
        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldReceive('forAccount')->once()->andReturn($adapter);
        $this->app->instance(ExchangeManager::class, $manager);
    }

    private function filled(BotManualCoinExecutionAttempt $attempt, array $change = []): array
    {
        return [
            'ok' => true,
            'data' => [
                'symbol' => 'BTCUSDT',
                'side' => $attempt->order_side, 'type' => 'MARKET',
                'reduceOnly' => $attempt->reduce_only, 'positionSide' => 'BOTH',
                'normalized_order' => array_merge([
                    'status' => 'FILLED',
                    'client_order_id' => $attempt->client_order_id,
                    'exchange_order_id' => '123456',
                    'filled_quantity' => '2',
                    'average_fill_price' => '100',
                ], $change),
            ],
        ];
    }

    private function position(float $quantity): array
    {
        return ['ok' => true, 'data' => ['symbol' => 'BTCUSDT', 'positionSide' => 'BOTH', 'normalized_position' => ['quantity' => $quantity]]];
    }

    public function test_default_inspection_makes_no_network_requests_or_writes(): void
    {
        [$attempt, $intent] = $this->fixture();
        $this->preventNetwork();
        $report = app(BotManualCoinDemoReconciliationService::class)->inspect($attempt);
        $this->assertFalse($report['network_queried']);
        $this->assertFalse($report['safe_to_retry_or_submit']);
        $this->assertSame('NOT_QUERIED', $report['classification']);
        $this->assertSame('reserved_unsubmitted', $attempt->fresh()->status);
        $this->assertSame('prepared', $intent->fresh()->status);
    }

    public function test_live_account_is_rejected_before_adapter_resolution(): void
    {
        [$attempt, , $account] = $this->fixture();
        $account->update(['is_live' => true]);
        $this->preventNetwork();
        $report = app(BotManualCoinDemoReconciliationService::class)->inspect($attempt, true);
        $this->assertFalse($report['network_queried']);
        $this->assertStringContainsString('LIVE', implode(' ', $report['blockers']));
    }

    public function test_verified_open_fill_is_unaccounted_and_never_releases_submission(): void
    {
        [$attempt, $intent] = $this->fixture();
        $this->bindReadOnlyAdapter($this->filled($attempt), $this->position(2));
        $report = app(BotManualCoinDemoReconciliationService::class)->inspect($attempt, true);
        $this->assertTrue($report['consistent_fill_evidence']);
        $this->assertSame('FILLED_BUT_UNACCOUNTED', $report['classification']);
        $this->assertFalse($report['safe_to_retry_or_submit']);
        $this->assertFalse($report['database_mutated']);
        $this->assertSame('reserved_unsubmitted', $attempt->fresh()->status);
        $this->assertSame('prepared', $intent->fresh()->status);
        $this->assertSame(0, BotPosition::query()->count());
    }

    public function test_missing_exchange_order_never_becomes_proof_of_nonexistence(): void
    {
        [$attempt] = $this->fixture();
        $this->bindReadOnlyAdapter(['ok' => false, 'message' => 'not found'], $this->position(0));
        $report = app(BotManualCoinDemoReconciliationService::class)->inspect($attempt, true);
        $this->assertSame('RECONCILIATION_REQUIRED', $report['classification']);
        $this->assertSame('UNKNOWN', $report['order_state']);
        $this->assertFalse($report['safe_to_retry_or_submit']);
    }

    public function test_mismatched_id_is_not_a_verified_fill(): void
    {
        [$attempt] = $this->fixture();
        $this->bindReadOnlyAdapter($this->filled($attempt, ['client_order_id' => 'foreign-order']), $this->position(2));
        $report = app(BotManualCoinDemoReconciliationService::class)->inspect($attempt, true);
        $this->assertFalse($report['consistent_fill_evidence']);
        $this->assertSame('RECONCILIATION_REQUIRED', $report['classification']);
    }

    public function test_reduce_only_close_requires_exchange_flat_state(): void
    {
        [$attempt] = $this->fixture('close');
        $this->bindReadOnlyAdapter($this->filled($attempt), $this->position(1));
        $report = app(BotManualCoinDemoReconciliationService::class)->inspect($attempt, true);
        $this->assertSame('RECONCILIATION_REQUIRED', $report['classification']);
        $this->assertStringContainsString('exposure', implode(' ', $report['blockers']));
    }

    public function test_reversal_close_can_only_report_unaccounted_verified_flat(): void
    {
        [$attempt, $intent] = $this->fixture('reverse');
        $this->bindReadOnlyAdapter($this->filled($attempt), $this->position(0));
        $report = app(BotManualCoinDemoReconciliationService::class)->inspect($attempt, true);
        $this->assertSame('FILLED_BUT_UNACCOUNTED', $report['classification']);
        $this->assertFalse($report['safe_to_retry_or_submit']);
        $this->assertSame('awaiting_verified_flat', $intent->reversalLegs()->where('leg', 'open')->first()->status);
    }

    public function test_hedge_mode_position_data_cannot_confirm_fill(): void
    {
        [$attempt] = $this->fixture();
        $position = ['ok' => true, 'data' => ['symbol' => 'BTCUSDT', 'positionSide' => 'LONG', 'normalized_position' => ['quantity' => 2]]];
        $this->bindReadOnlyAdapter($this->filled($attempt), $position);
        $report = app(BotManualCoinDemoReconciliationService::class)->inspect($attempt, true);
        $this->assertSame('RECONCILIATION_REQUIRED', $report['classification']);
        $this->assertStringContainsString('hedge mode', implode(' ', $report['blockers']));
    }

    public function test_wrong_order_side_cannot_confirm_fill(): void
    {
        [$attempt] = $this->fixture();
        $order = $this->filled($attempt);
        $order['data']['side'] = 'SELL';
        $this->bindReadOnlyAdapter($order, $this->position(2));
        $report = app(BotManualCoinDemoReconciliationService::class)->inspect($attempt, true);
        $this->assertSame('RECONCILIATION_REQUIRED', $report['classification']);
        $this->assertStringContainsString('order side', implode(' ', $report['blockers']));
    }

    public function test_mutated_attempt_identity_stops_before_any_exchange_query(): void
    {
        [$attempt] = $this->fixture();
        $attempt->update(['client_order_id' => 'not-our-order']);
        $this->preventNetwork();
        $report = app(BotManualCoinDemoReconciliationService::class)->inspect($attempt, true);
        $this->assertFalse($report['network_queried']);
        $this->assertNotEmpty($report['blockers']);
    }

    public function test_operator_command_without_network_flag_cannot_contact_exchange(): void
    {
        [$attempt] = $this->fixture();
        $this->preventNetwork();
        $this->artisan('bots:reconcile-manual-coin-demo-attempt', [
            'attempt_id' => $attempt->id,
        ])->assertExitCode(1);
        $this->assertSame('reserved_unsubmitted', $attempt->fresh()->status);
    }
}
