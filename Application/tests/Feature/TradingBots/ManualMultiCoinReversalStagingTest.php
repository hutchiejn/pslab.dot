<?php

namespace Tests\Feature\TradingBots;

use App\Models\BotExecutionTarget;
use App\Models\BotManualCoinReversalLeg;
use App\Models\BotManualCoinTradeIntent;
use App\Models\BotPosition;
use App\Services\TradingBots\BotManualCoinExecutionEnvelopeService;
use App\Services\TradingBots\BotManualCoinOrderRehearsalService;
use App\Services\TradingBots\BotManualCoinTargetService;
use App\Services\TradingBots\BotManualCoinTradeIntentService;
use App\Services\TradingBots\BotManualCoinTradePreparationService;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use LogicException;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

class ManualMultiCoinReversalStagingTest extends TestCase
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
        (require database_path('migrations/2026_10_28_170000_create_bot_manual_coin_reversal_legs_table.php'))->up();
    }

    private function fixture(bool $spot = false, string $type = 'long'): array
    {
        $owner = $this->createSubscribedUser();
        $exchange = $this->createExchange(['name' => $spot ? 'Binance Spot' : 'Binance Futures',
            'market_type' => $spot ? 'spot' : 'futures']);
        $this->createSymbol($exchange, 'BTCUSDT');
        $this->createSymbol($exchange, 'ETHUSDT');
        $account = $this->createExchangeApiKey($owner, $exchange, ['allowed_symbols' => 'BTCUSDT,ETHUSDT']);
        $bot = $this->createBot($owner, $account)->fresh();
        BotExecutionTarget::query()->create([
            'bot_id' => $bot->id, 'exchange_api_key_id' => $account->id,
            'investment_type' => 'Fixed', 'order_size' => 100, 'leverage' => $spot ? 1 : 5, 'enabled' => true,
        ]);
        $target = app(BotManualCoinTargetService::class);
        $btc = $target->create($bot, [
            'exchange_api_key_id' => $account->id, 'symbol' => 'BTCUSDT',
            'margin_amount' => 25, 'leverage' => $spot ? 1 : 5,
        ]);
        $eth = $target->create($bot, [
            'exchange_api_key_id' => $account->id, 'symbol' => 'ETHUSDT',
            'margin_amount' => 30, 'leverage' => $spot ? 1 : 3,
        ]);
        $position = BotPosition::query()->create([
            'bot_id' => $bot->id, 'manual_coin_target_id' => $btc->id,
            'execution_exchange_api_key_id' => $btc->exchange_api_key_id,
            'execution_symbol' => $btc->symbol,
            'side' => $type === 'long' ? 'buy' : 'sell', 'type' => $type,
            'price_entry' => 100, 'contracts' => 2, 'pnl' => 0,
        ]);
        return [$owner, $bot, $btc, $eth, $position];
    }

    private function stage($bot, $btc, $position, ?string $key = null): BotManualCoinTradeIntent
    {
        return app(BotManualCoinTradeIntentService::class)->stage(
            $bot, $btc, 'reverse', $key ?? (string) Str::uuid(), (int) $position->id
        );
    }

    private function market(): array
    {
        return ['price' => '100', 'symbol_info' => ['symbol' => 'BTCUSDT', 'filters' => [
            ['filterType' => 'MARKET_LOT_SIZE', 'stepSize' => '0.01', 'minQty' => '0.01', 'maxQty' => '1000'],
            ['filterType' => 'MIN_NOTIONAL', 'minNotional' => '5'],
        ]]];
    }

    public function test_long_reversal_stages_exactly_two_durable_isolated_legs_without_orders(): void
    {
        [, $bot, $btc, , $position] = $this->fixture();
        $review = app(BotManualCoinTradePreparationService::class)->review($bot, $btc);
        $this->assertTrue($review['actions']['reverse']['prerequisites_met']);
        $intent = $this->stage($bot, $btc, $position);
        $this->assertSame('reverse', $intent->action);
        $this->assertSame('long', $intent->position_type);
        $this->assertSame($position->id, $intent->bot_position_id);
        $this->assertSame(2, $intent->reversalLegs()->count());
        $legs = $intent->reversalLegs()->get()->keyBy('leg');
        $this->assertSame('sell', $legs['close']->order_side);
        $this->assertTrue($legs['close']->reduce_only);
        $this->assertSame('prepared', $legs['close']->status);
        $this->assertSame('long', $legs['close']->position_type);
        $this->assertSame('sell', $legs['open']->order_side);
        $this->assertFalse($legs['open']->reduce_only);
        $this->assertSame('short', $legs['open']->position_type);
        $this->assertSame('awaiting_verified_flat', $legs['open']->status);
        $this->assertNotSame($legs['close']->client_order_id, $legs['open']->client_order_id);
        $this->assertLessThanOrEqual(32, strlen($legs['close']->client_order_id));
        $this->assertSame(0, \App\Models\BotOrderExecution::query()->where('bot_id', $bot->id)->count());
        $this->assertSame(1, $bot->positions()->count());
        $this->assertSame('prepared', $intent->fresh()->status);
    }

    public function test_short_reversal_has_buy_reduce_only_then_buy_open_long(): void
    {
        [, $bot, $btc, , $position] = $this->fixture(false, 'short');
        $intent = $this->stage($bot, $btc, $position);
        $legs = $intent->reversalLegs()->get()->keyBy('leg');
        $this->assertSame('buy', $legs['close']->order_side);
        $this->assertSame('buy', $legs['open']->order_side);
        $this->assertSame('long', $legs['open']->position_type);
        $this->assertTrue($legs['close']->reduce_only);
        $this->assertFalse($legs['open']->reduce_only);
    }

    public function test_reversal_rehearsal_uses_position_quantity_for_close_and_holds_opposite_open(): void
    {
        [, $bot, $btc, , $position] = $this->fixture();
        $intent = $this->stage($bot, $btc, $position);
        $result = app(BotManualCoinOrderRehearsalService::class)->rehearse($intent, $this->market());
        $this->assertTrue($result['preview_computable']);
        $this->assertSame('2.00000000', $result['close_leg']['estimated_base_quantity']);
        $this->assertSame('1.25', $result['open_leg']['estimated_base_quantity']);
        $this->assertTrue($result['close_leg']['reduce_only']);
        $this->assertTrue($result['open_leg']['requires_verified_flat_exchange_position']);
        $this->assertFalse($result['open_leg']['opening_leg_authorized']);
        $this->assertFalse($result['exchange_queried']);
        $this->assertFalse($result['execution_enabled']);
        $this->assertFalse($result['order_submitted']);
        $this->assertFalse($result['position_updated']);
        $this->assertNull($position->fresh()->price_exit);
    }

    public function test_same_idempotency_key_returns_same_two_legs_and_cancel_marks_both(): void
    {
        [, $bot, $btc, , $position] = $this->fixture();
        $svc = app(BotManualCoinTradeIntentService::class);
        $key = (string) Str::uuid();
        $first = $this->stage($bot, $btc, $position, $key);
        $again = $this->stage($bot, $btc, $position, $key);
        $this->assertSame($first->id, $again->id);
        $this->assertSame(2, BotManualCoinReversalLeg::query()->count());
        $svc->cancel($bot, $first);
        $this->assertSame('cancelled', $first->fresh()->status);
        $this->assertSame(['cancelled', 'cancelled'], $first->reversalLegs()->orderBy('leg')->pluck('status')->all());
        $this->assertSame('cancelled', $this->stage($bot, $btc, $position, $key)->status);
        $this->assertSame(1, BotManualCoinTradeIntent::query()->count());
        $this->assertSame(2, BotManualCoinReversalLeg::query()->count());
    }

    public function test_spot_disabled_wrong_coin_and_absent_position_are_rejected(): void
    {
        [, $bot, $btc, $eth, $position] = $this->fixture();
        foreach ([[$eth, $position->id], [$btc, $position->id + 4321]] as [$allocation, $id]) {
            try {
                app(BotManualCoinTradeIntentService::class)->stage($bot, $allocation, 'reverse', (string) Str::uuid(), $id);
                $this->fail('Cross-coin or unknown position reversed.');
            } catch (ValidationException $e) {
                $this->assertNotEmpty($e->errors());
            }
        }
        $btc->update(['enabled' => false]);
        try {
            $this->stage($bot, $btc, $position);
            $this->fail('Disabled allocation reversed.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('disabled', $e->getMessage());
        }
        $this->assertSame(0, BotManualCoinTradeIntent::query()->count());
        [, $spotBot, $spotCoin, , $spotPosition] = $this->fixture(true);
        try {
            $this->stage($spotBot, $spotCoin, $spotPosition);
            $this->fail('Spot reverse staged.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('Spot', $e->getMessage());
        }
    }

    public function test_modified_leg_fails_closed_and_prevents_cancellation(): void
    {
        [, $bot, $btc, , $position] = $this->fixture();
        $intent = $this->stage($bot, $btc, $position);
        $open = $intent->reversalLegs()->where('leg', 'open')->firstOrFail();
        $open->update(['status' => 'submitted']);
        $plan = app(BotManualCoinExecutionEnvelopeService::class)->inspect($intent);
        $this->assertFalse($plan['pre_submission_checks_passed']);
        $this->assertStringContainsString('OPEN leg', implode(' ', $plan['blockers']));
        try {
            app(BotManualCoinTradeIntentService::class)->cancel($bot, $intent);
            $this->fail('Submitted or uncertain reversal was cancelled.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('intent', $e->errors());
        }
    }

    public function test_reversal_never_submits_via_intent_or_envelope(): void
    {
        [, $bot, $btc, , $position] = $this->fixture();
        $intent = $this->stage($bot, $btc, $position);
        $this->assertFalse(app(BotManualCoinExecutionEnvelopeService::class)->inspect($intent)['submission_enabled']);
        try {
            app(BotManualCoinExecutionEnvelopeService::class)->submit($intent);
            $this->fail('Unexpected exchange submission.');
        } catch (LogicException $e) {
            $this->assertStringContainsString('disabled', $e->getMessage());
        }
        try {
            app(BotManualCoinTradeIntentService::class)->execute($intent);
            $this->fail('Unexpected trade execution.');
        } catch (LogicException $e) {
            $this->assertStringContainsString('disabled', $e->getMessage());
        }
        $this->assertSame('prepared', $intent->fresh()->status);
    }

    public function test_missing_reversal_migration_fails_before_staging(): void
    {
        [, $bot, $btc, , $position] = $this->fixture();
        Schema::dropIfExists('bot_manual_coin_reversal_legs');
        try {
            $this->stage($bot, $btc, $position);
            $this->fail('Reversal unexpectedly staged without its ledger.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('migration', $e->getMessage());
        }
        $this->assertSame(0, BotManualCoinTradeIntent::query()->count());
    }

    public function test_reversal_http_staging_is_owner_only_and_returns_two_non_executable_legs(): void
    {
        [$owner, $bot, $btc, , $position] = $this->fixture();
        $url = route('user.bots.manual-coin-trade-intents.stage', [$bot, $btc]);
        $payload = [
            'action' => 'reverse', 'idempotency_key' => (string) Str::uuid(),
            'position_id' => $position->id,
        ];
        $this->postJson($url, $payload)->assertUnauthorized();
        $response = $this->actingAs($owner)->postJson($url, $payload);
        $response->assertCreated()->assertJsonPath('action', 'reverse')
            ->assertJsonPath('order_submitted', false)
            ->assertJsonPath('execution_enabled', false)
            ->assertJsonCount(2, 'reversal_legs');
        $this->assertSame(2, BotManualCoinReversalLeg::query()->count());
        $this->assertSame(1, BotPosition::query()->count());
    }

    public function test_same_coin_on_foreign_account_cannot_use_other_accounts_position(): void
    {
        [$owner, $bot, $btc, , $position] = $this->fixture();
        $exchange = $btc->exchangeApiKey->exchange;
        $otherAccount = $this->createExchangeApiKey($owner, $exchange, [
            'allowed_symbols' => 'BTCUSDT,ETHUSDT',
        ]);
        BotExecutionTarget::query()->create([
            'bot_id' => $bot->id, 'exchange_api_key_id' => $otherAccount->id,
            'investment_type' => 'Fixed', 'order_size' => 100, 'leverage' => 5, 'enabled' => true,
        ]);
        $otherBtc = app(BotManualCoinTargetService::class)->create($bot, [
            'exchange_api_key_id' => $otherAccount->id,
            'symbol' => 'BTCUSDT', 'margin_amount' => 50, 'leverage' => 5,
        ]);
        try {
            $this->stage($bot, $otherBtc, $position);
            $this->fail('Reversal selected BTC position from a different exchange account.');
        } catch (ValidationException $e) {
            $this->assertNotEmpty($e->errors());
        }
        $this->assertSame(0, BotManualCoinTradeIntent::query()->count());
    }

}
