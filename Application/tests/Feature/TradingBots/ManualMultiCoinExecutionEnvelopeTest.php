<?php

namespace Tests\Feature\TradingBots;

use App\Models\BotExecutionTarget;
use App\Models\BotManualCoinTradeIntent;
use App\Models\BotOrderExecution;
use App\Models\BotPosition;
use App\Services\TradingBots\BotManualCoinExecutionEnvelopeService;
use App\Services\TradingBots\BotManualCoinFillEvidenceService;
use App\Services\TradingBots\BotManualCoinTargetService;
use App\Services\TradingBots\BotManualCoinTradeIntentService;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use LogicException;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

class ManualMultiCoinExecutionEnvelopeTest extends TestCase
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
        $accountA = $this->createExchangeApiKey($owner, $exchange, ['allowed_symbols' => 'BTCUSDT,ETHUSDT']);
        $accountB = $this->createExchangeApiKey($owner, $exchange, ['allowed_symbols' => 'BTCUSDT,ETHUSDT']);
        $bot = $this->createBot($owner, $accountA)->fresh();
        foreach ([$accountA, $accountB] as $account) {
            BotExecutionTarget::query()->create([
                'bot_id' => $bot->id, 'exchange_api_key_id' => $account->id,
                'investment_type' => 'Fixed', 'order_size' => 100, 'leverage' => 5, 'enabled' => true,
            ]);
        }
        $targets = app(BotManualCoinTargetService::class);
        $btcA = $targets->create($bot, ['exchange_api_key_id' => $accountA->id,
            'symbol' => 'BTCUSDT', 'margin_amount' => 25, 'leverage' => 5]);
        $ethA = $targets->create($bot, ['exchange_api_key_id' => $accountA->id,
            'symbol' => 'ETHUSDT', 'margin_amount' => 30, 'leverage' => 3]);
        $btcB = $targets->create($bot, ['exchange_api_key_id' => $accountB->id,
            'symbol' => 'BTCUSDT', 'margin_amount' => 40, 'leverage' => 2]);
        return [$bot, $btcA, $ethA, $btcB];
    }

    private function stage($bot, $allocation, string $action = 'open_long', ?int $positionId = null): BotManualCoinTradeIntent
    {
        return app(BotManualCoinTradeIntentService::class)
            ->stage($bot, $allocation, $action, (string) Str::uuid(), $positionId);
    }

    private function position($bot, $allocation): BotPosition
    {
        return BotPosition::query()->create([
            'bot_id' => $bot->id,
            'manual_coin_target_id' => $allocation->id,
            'execution_exchange_api_key_id' => $allocation->exchange_api_key_id,
            'execution_symbol' => $allocation->symbol,
            'side' => 'buy', 'type' => 'long',
            'price_entry' => 100, 'contracts' => 2, 'pnl' => 0,
        ]);
    }

    public function test_prepared_open_gets_stable_client_reference_without_submission_or_database_writes(): void
    {
        [$bot, $btc] = $this->fixture();
        $intent = $this->stage($bot, $btc);
        $service = app(BotManualCoinExecutionEnvelopeService::class);
        $a = $service->inspect($intent);
        $b = $service->inspect($intent);
        $this->assertSame($a, $b);
        $this->assertTrue($a['pre_submission_checks_passed']);
        $this->assertFalse($a['submission_enabled']);
        $this->assertFalse($a['quantity_resolved']);
        $this->assertFalse($a['exchange_checked']);
        $this->assertFalse($a['order_submitted']);
        $this->assertSame('BTCUSDT', $a['symbol']);
        $this->assertSame($btc->exchange_api_key_id, $a['exchange_api_key_id']);
        $this->assertMatchesRegularExpression('/^mc-[a-z0-9]+-[a-f0-9]{14}$/', $a['client_order_id']);
        $this->assertLessThanOrEqual(32, strlen($a['client_order_id']));
        $this->assertSame(0, BotOrderExecution::query()->count());
        $this->assertSame(0, BotPosition::query()->count());
        $this->assertSame('prepared', $intent->fresh()->status);
    }

    public function test_same_symbol_different_account_gets_distinct_reference_after_cancellation(): void
    {
        [$bot, $btcA, , $btcB] = $this->fixture();
        $intents = app(BotManualCoinTradeIntentService::class);
        $first = $this->stage($bot, $btcA);
        $intents->cancel($bot, $first);
        $second = $this->stage($bot, $btcB);
        $service = app(BotManualCoinExecutionEnvelopeService::class);
        $a = $service->inspect($first);
        $b = $service->inspect($second);
        $this->assertFalse($a['pre_submission_checks_passed']);
        $this->assertTrue($b['pre_submission_checks_passed']);
        $this->assertNotSame($a['client_order_id'], $b['client_order_id']);
        $this->assertNotSame($a['exchange_api_key_id'], $b['exchange_api_key_id']);
    }

    public function test_disabled_allocation_fails_closed_after_staging(): void
    {
        [$bot, $btc] = $this->fixture();
        $intent = $this->stage($bot, $btc);
        $btc->update(['enabled' => false]);
        $result = app(BotManualCoinExecutionEnvelopeService::class)->inspect($intent);
        $this->assertFalse($result['pre_submission_checks_passed']);
        $this->assertStringContainsString('disabled', implode(' ', $result['blockers']));
    }

    public function test_snapshot_margin_and_leverage_drift_fail_closed(): void
    {
        [$bot, $btc] = $this->fixture();
        $intent = $this->stage($bot, $btc);
        $btc->update(['margin_amount' => 26, 'leverage' => 6]); // bypass API intentionally to simulate DB drift
        $result = app(BotManualCoinExecutionEnvelopeService::class)->inspect($intent);
        $this->assertFalse($result['pre_submission_checks_passed']);
        $this->assertStringContainsString('drifted', implode(' ', $result['blockers']));
        $this->assertSame('25.00000000', $result['margin_amount']);
        $this->assertSame(5, $result['leverage']);
    }

    public function test_pending_other_intent_cannot_be_ignored_by_review_exclusion(): void
    {
        [$bot, $btc] = $this->fixture();
        $intent = $this->stage($bot, $btc);
        $second = $intent->replicate();
        $second->idempotency_key = (string) Str::uuid();
        $second->save(); // simulate a corrupt duplicate unresolved row
        $result = app(BotManualCoinExecutionEnvelopeService::class)->inspect($intent);
        $this->assertFalse($result['pre_submission_checks_passed']);
        $this->assertStringContainsString('unresolved', implode(' ', $result['blockers']));
    }

    public function test_scale_in_and_close_require_matching_staged_position_to_remain_open(): void
    {
        [$bot, , $eth] = $this->fixture();
        $position = $this->position($bot, $eth);
        $intent = $this->stage($bot, $eth, 'close', $position->id);
        $service = app(BotManualCoinExecutionEnvelopeService::class);
        $plan = $service->inspect($intent);
        $this->assertTrue($plan['pre_submission_checks_passed']);
        $this->assertTrue($plan['reduce_only_requested']);
        $this->assertSame($position->id, $plan['position_id']);
        $position->update(['price_exit' => 105]);
        $this->assertFalse($service->inspect($intent)['pre_submission_checks_passed']);
    }

    public function test_canceled_intent_and_hard_execution_boundary_remain_blocked(): void
    {
        [$bot, $btc] = $this->fixture();
        $intent = $this->stage($bot, $btc);
        $service = app(BotManualCoinExecutionEnvelopeService::class);
        app(BotManualCoinTradeIntentService::class)->cancel($bot, $intent);
        $this->assertFalse($service->inspect($intent)['pre_submission_checks_passed']);
        $this->expectException(LogicException::class);
        $service->submit($intent);
    }

    public function test_read_only_operator_command_reports_not_executable(): void
    {
        [$bot, $btc] = $this->fixture();
        $intent = $this->stage($bot, $btc);
        $this->artisan('bots:review-manual-coin-intent', ['intent_id' => $intent->id])
            ->assertExitCode(0);
        $this->assertSame('prepared', $intent->fresh()->status);
        $this->assertSame(0, BotOrderExecution::query()->count());
    }

    public function test_fill_proof_requires_explicit_matching_ids_symbol_and_positive_fill(): void
    {
        $service = app(BotManualCoinFillEvidenceService::class);
        $response = [
            'ok' => true, 'data' => [
                'symbol' => 'BTCUSDT',
                'normalized_order' => [
                    'status' => 'FILLED', 'filled_quantity' => 2.5,
                    'average_fill_price' => 100.0,
                    'client_order_id' => 'mc-a-123456789abcde',
                    'exchange_order_id' => 'exchange-123',
                ],
            ],
        ];
        $proof = $service->assess($response, 'mc-a-123456789abcde', 'BTCUSDT');
        $this->assertTrue($proof['evidence_consistent']);
        $this->assertFalse($proof['position_recorded']);
        $this->assertFalse($proof['order_submitted']);
        foreach (['ETHUSDT', 'BTCUSDT'] as $expectedSymbol) {
            $bad = $service->assess($response, 'different-client-order', $expectedSymbol);
            $this->assertFalse($bad['evidence_consistent']);
        }
        $this->assertFalse($service->assess($response, 'mc-a-123456789abcde', 'ETHUSDT')['evidence_consistent']);
    }

    public function test_uncertain_partial_missing_identity_or_malformed_fills_never_mark_consistent(): void
    {
        $service = app(BotManualCoinFillEvidenceService::class);
        $valid = [
            'ok' => true,
            'data' => ['symbol' => 'BTCUSDT', 'normalized_order' => [
                'status' => 'FILLED', 'filled_quantity' => 1.0, 'average_fill_price' => 20.0,
                'client_order_id' => 'client-1', 'exchange_order_id' => 'exchange-1',
            ]],
        ];
        foreach (['NEW', 'PARTIALLY_FILLED', 'CANCELED', 'UNKNOWN', ''] as $status) {
            $modified = $valid;
            $modified['data']['normalized_order']['status'] = $status;
            $this->assertFalse($service->assess($modified, 'client-1', 'BTCUSDT')['evidence_consistent']);
        }
        foreach (['filled_quantity' => 0, 'average_fill_price' => 'NaN', 'exchange_order_id' => null,
            'client_order_id' => '', 'status' => 'PARTIALLY_FILLED'] as $field => $value) {
            $modified = $valid;
            $modified['data']['normalized_order'][$field] = $value;
            $this->assertFalse($service->assess($modified, 'client-1', 'BTCUSDT')['evidence_consistent']);
        }
        $missingSymbol = $valid;
        unset($missingSymbol['data']['symbol']);
        $this->assertFalse($service->assess($missingSymbol, 'client-1', 'BTCUSDT')['evidence_consistent']);
        $bad = $valid;
        $bad['ok'] = false;
        $this->assertFalse($service->assess($bad, 'client-1', 'BTCUSDT')['evidence_consistent']);
    }
}
