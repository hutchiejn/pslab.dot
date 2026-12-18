<?php

namespace Tests\Feature\TradingBots;

use App\Models\BotExecutionTarget;
use App\Models\BotPosition;
use App\Models\BotManualCoinTarget;
use App\Models\BotManualCoinTradeIntent;
use App\Services\TradingBots\BotManualCoinPhase3SafetyReviewService;
use App\Services\TradingBots\BotManualCoinTargetService;
use App\Services\TradingBots\BotManualCoinTradeIntentService;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use LogicException;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

final class ManualMultiCoinPhase3SafetyReviewTest extends TestCase
{
    use UsesMinimalTradingBotSchema;

    protected function setUp(): void
    {
        parent::setUp();
        // Parent tables may have newer child tables in a shared test connection.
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
    }

    /** @return array{0:mixed,1:BotManualCoinTarget,2:BotPosition} */
    private function fixture(string $driver = 'binance_futures', bool $live = false, string $type = 'long'): array
    {
        $owner = $this->createSubscribedUser();
        $exchange = $this->createExchange([
            'name' => $driver . ' Futures', 'vendor' => explode('_', $driver)[0],
            'driver' => $driver, 'market_type' => 'futures',
        ]);
        $this->createSymbol($exchange, 'BTCUSDT');
        $account = $this->createExchangeApiKey($owner, $exchange, ['allowed_symbols' => 'BTCUSDT', 'is_live' => false]);
        $bot = $this->createBot($owner, $account)->fresh();
        BotExecutionTarget::query()->create([
            'bot_id' => $bot->id, 'exchange_api_key_id' => $account->id,
            'investment_type' => 'Fixed', 'order_size' => 100, 'leverage' => 5, 'enabled' => true,
        ]);
        $allocation = app(BotManualCoinTargetService::class)->create($bot, [
            'exchange_api_key_id' => $account->id, 'symbol' => 'BTCUSDT',
            'margin_amount' => 25, 'leverage' => 5,
        ]);
        $position = BotPosition::query()->create([
            'bot_id' => $bot->id, 'manual_coin_target_id' => $allocation->id,
            'execution_exchange_api_key_id' => $account->id, 'execution_symbol' => 'BTCUSDT',
            'side' => $type === 'long' ? 'buy' : 'sell', 'type' => $type,
            'price_entry' => '50000', 'contracts' => '0.002', 'pnl' => '0',
        ]);
        if ($live) {
            $account->update(['is_live' => true]);
        }
        return [$bot, $allocation, $position];
    }

    private function protection(): array
    {
        return ['stop_loss_price_usdt' => '49000', 'take_profit_price_usdt' => '52000',
            'reference_mark_price_usdt' => '51000'];
    }

    public function test_five_venues_produce_scoped_read_only_protection_drafts_without_orders(): void
    {
        foreach (['binance_futures','bybit_futures','bitget_futures','okx_futures','kucoin_futures'] as $driver) {
            [$bot, $allocation, $position] = $this->fixture($driver);
            $result = app(BotManualCoinPhase3SafetyReviewService::class)->inspectProtection($allocation, $position, $this->protection());
            $this->assertTrue($result['draft_structurally_valid'], $driver . ': ' . implode(' ', $result['blockers']));
            $this->assertSame($position->id, $result['position_id']);
            $this->assertSame('0.00200000', $result['draft']['base_quantity']);
            $this->assertSame('sell', $result['draft']['exit_side']);
            $this->assertTrue($result['draft']['reduce_only']);
            $this->assertFalse($result['sl_tp_submission_enabled']);
            $this->assertFalse($result['authenticated_position_verified']);
            $this->assertSame(64, strlen($result['draft_digest']));
            $this->assertNull($position->fresh()->sl_tp_config);
        }
    }

    public function test_unattributed_position_is_not_accepted(): void
    {
        [, $allocation, $position] = $this->fixture();
        $position->update(['execution_symbol' => 'ETHUSDT']);
        $result = app(BotManualCoinPhase3SafetyReviewService::class)->inspectProtection($allocation, $position, $this->protection());
        $this->assertFalse($result['draft_structurally_valid']);
        $this->assertNull($result['draft']);
    }

    public function test_multiple_scoped_open_positions_block_protection(): void
    {
        [, $allocation, $position] = $this->fixture();
        $duplicate = $position->replicate();
        $duplicate->save();
        $result = app(BotManualCoinPhase3SafetyReviewService::class)->inspectProtection($allocation, $position, $this->protection());
        $this->assertFalse($result['draft_structurally_valid']);
        $this->assertNull($result['draft']);
    }

    public function test_live_account_cannot_prepare_protection(): void
    {
        [, $allocation, $position] = $this->fixture('binance_futures', true);
        $result = app(BotManualCoinPhase3SafetyReviewService::class)->inspectProtection($allocation, $position, $this->protection());
        $this->assertFalse($result['draft_structurally_valid']);
    }

    public function test_old_bot_sltp_configuration_is_never_reused(): void
    {
        [, $allocation, $position] = $this->fixture();
        $position->update(['sl_tp_config' => ['stop_loss' => '49000']]);
        $result = app(BotManualCoinPhase3SafetyReviewService::class)->inspectProtection($allocation, $position, $this->protection());
        $this->assertFalse($result['draft_structurally_valid']);
        $this->assertFalse($result['legacy_bot_sltp_reused']);
    }

    public function test_unresolved_reversal_blocks_protection_and_opposite_open(): void
    {
        [$bot, $allocation, $position] = $this->fixture();
        $intent = app(BotManualCoinTradeIntentService::class)->stage($bot, $allocation, 'reverse', (string) Str::uuid(), (int) $position->id);
        $service = app(BotManualCoinPhase3SafetyReviewService::class);
        $protect = $service->inspectProtection($allocation, $position, $this->protection());
        $this->assertFalse($protect['draft_structurally_valid']);
        $closeLeg = $intent->reversalLegs()->where('leg', 'close')->firstOrFail();
        $expected = [
            'driver' => 'binance_futures', 'account_id' => (string) $allocation->exchange_api_key_id,
            'symbol' => 'BTCUSDT', 'position_id' => (string) $position->id,
        ];
        $close = $expected + [
            'client_order_id' => $closeLeg->client_order_id, 'side' => 'sell',
            'reduce_only' => true, 'order_type' => 'market', 'status' => 'FILLED',
            'native_order_id' => 'exchange-native-1', 'filled_quantity_base' => '0.002', 'observed_at_ms' => 100,
        ];
        $flat = $expected + [
            'position_quantity_base' => '0', 'position_mode' => 'one_way',
            'margin_mode' => 'isolated', 'observed_at_ms' => 101,
        ];
        $result = $service->inspectReversal($intent, $close, $flat);
        $this->assertTrue($result['operator_evidence_structurally_consistent'], implode(' ', $result['blockers']));
        $this->assertFalse($result['opening_leg_authorized']);
        $this->assertFalse($result['authenticated_close_accounting_completed']);
        $this->assertSame('awaiting_verified_flat', $intent->reversalLegs()->where('leg','open')->firstOrFail()->status);
        $this->assertSame(0, BotPosition::query()->whereNotNull('price_exit')->count());
    }

    public function test_changed_reversal_coin_never_authorizes_open(): void
    {
        [$bot, $allocation, $position] = $this->fixture();
        $intent = app(BotManualCoinTradeIntentService::class)->stage($bot, $allocation, 'reverse', (string) Str::uuid(), (int) $position->id);
        $result = app(BotManualCoinPhase3SafetyReviewService::class)->inspectReversal($intent, ['symbol'=>'ETHUSDT'], []);
        $this->assertFalse($result['opening_leg_authorized']);
        $this->assertFalse($result['operator_evidence_structurally_consistent']);
        $this->assertNotEmpty($result['blockers']);
    }

    public function test_both_execution_entry_points_are_hard_disabled(): void
    {
        $service = app(BotManualCoinPhase3SafetyReviewService::class);
        foreach (['releaseReversalOpen','submitProtection'] as $method) {
            try {
                $service->{$method}();
                $this->fail('Phase 3 unexpectedly submitted an exchange action.');
            } catch (LogicException $exception) {
                $this->assertStringContainsString('disabled', $exception->getMessage());
            }
        }
    }
}
