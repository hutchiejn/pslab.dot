<?php

namespace Tests\Feature\TradingBots;

use App\Models\BotExecutionTarget;
use App\Models\BotManualCoinTradeIntent;
use App\Models\BotOrderExecution;
use App\Models\BotPosition;
use App\Services\TradingBots\BotManualCoinTargetService;
use App\Services\TradingBots\BotManualCoinTradeIntentService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use LogicException;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

class ManualMultiCoinDurableIntentStagingTest extends TestCase
{
    use UsesMinimalTradingBotSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootMinimalTradingBotSchema();
        Http::preventStrayRequests();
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
        $bot = $this->createBot($owner, $accountA);
        foreach ([$accountA, $accountB] as $account) {
            BotExecutionTarget::query()->create([
                'bot_id' => $bot->id,
                'exchange_api_key_id' => $account->id,
                'investment_type' => 'Fixed', 'order_size' => 100, 'leverage' => 5, 'enabled' => true,
            ]);
        }
        $svc = app(BotManualCoinTargetService::class);
        $btcA = $svc->create($bot, ['exchange_api_key_id' => $accountA->id,
            'symbol' => 'BTCUSDT', 'margin_amount' => 25, 'leverage' => 5]);
        $ethA = $svc->create($bot, ['exchange_api_key_id' => $accountA->id,
            'symbol' => 'ETHUSDT', 'margin_amount' => 35, 'leverage' => 3]);
        $btcB = $svc->create($bot, ['exchange_api_key_id' => $accountB->id,
            'symbol' => 'BTCUSDT', 'margin_amount' => 45, 'leverage' => 2]);

        return [$owner, $bot, $btcA, $ethA, $btcB];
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

    public function test_staged_open_has_immutable_account_coin_margin_and_leverage_snapshot_without_orders(): void
    {
        [, $bot, $btc] = $this->fixture();
        $key = (string) Str::uuid();
        $intent = app(BotManualCoinTradeIntentService::class)->stage($bot, $btc, 'open_long', $key);
        $this->assertSame('prepared', $intent->status);
        $this->assertSame($btc->id, $intent->manual_coin_target_id);
        $this->assertSame($btc->exchange_api_key_id, $intent->exchange_api_key_id);
        $this->assertSame('BTCUSDT', $intent->symbol);
        $this->assertSame('25.00000000', $intent->margin_amount);
        $this->assertSame(5, $intent->leverage);
        $this->assertSame('long', $intent->position_type);
        $this->assertNull($intent->bot_position_id);
        $this->assertSame($key, $intent->idempotency_key);
        $this->assertSame(0, BotOrderExecution::query()->where('bot_id', $bot->id)->count());
        $this->assertSame(0, $bot->positions()->count());
        $this->assertSame(0, $bot->webhookEvents()->count());
    }

    public function test_retry_returns_same_intent_and_never_stages_second_one(): void
    {
        [, $bot, $btc] = $this->fixture();
        $service = app(BotManualCoinTradeIntentService::class);
        $key = (string) Str::uuid();
        $first = $service->stage($bot, $btc, 'open_short', $key);
        $second = $service->stage($bot, $btc, 'open_short', $key);
        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, BotManualCoinTradeIntent::query()->count());
        $this->assertSame('short', $second->position_type);
    }

    public function test_key_reuse_on_other_coin_account_or_action_is_rejected(): void
    {
        [, $bot, $btc, $eth, $btcOther] = $this->fixture();
        $svc = app(BotManualCoinTradeIntentService::class);
        $key = (string) Str::uuid();
        $svc->stage($bot, $btc, 'open_long', $key);
        foreach ([[$eth, 'open_long'], [$btcOther, 'open_long'], [$btc, 'open_short']] as [$allocation, $action]) {
            try {
                $svc->stage($bot, $allocation, $action, $key);
                $this->fail('Idempotency key was reused for another order.');
            } catch (ValidationException $expected) {
                $this->assertArrayHasKey('idempotency_key', $expected->errors());
            }
        }
        $this->assertSame(1, BotManualCoinTradeIntent::query()->count());
    }

    public function test_unresolved_intent_blocks_other_coin_and_readiness_then_cancel_unblocks(): void
    {
        [, $bot, $btc, $eth] = $this->fixture();
        $svc = app(BotManualCoinTradeIntentService::class);
        $intent = $svc->stage($bot, $btc, 'open_long', (string) Str::uuid());
        try {
            $svc->stage($bot, $eth, 'open_long', (string) Str::uuid());
            $this->fail('A second unresolved bot-wide intent was staged.');
        } catch (ValidationException $expected) {
            $this->assertArrayHasKey('action', $expected->errors());
        }
        $this->assertFalse(app(\App\Services\TradingBots\BotManualCoinTradePreparationService::class)
            ->review($bot, $eth)['actions']['open_long']['prerequisites_met']);
        $cancelled = $svc->cancel($bot, $intent);
        $this->assertSame('cancelled', $cancelled->status);
        $this->assertNotNull($cancelled->cancelled_at);
        $this->assertSame('prepared', $svc->stage($bot, $eth, 'open_long', (string) Str::uuid())->status);
        $this->assertSame(2, BotManualCoinTradeIntent::query()->count());
    }

    public function test_cancelled_request_cannot_be_rearmed_by_retry(): void
    {
        [, $bot, $btc] = $this->fixture();
        $svc = app(BotManualCoinTradeIntentService::class);
        $key = (string) Str::uuid();
        $intent = $svc->stage($bot, $btc, 'open_long', $key);
        $svc->cancel($bot, $intent);
        $retry = $svc->stage($bot, $btc, 'open_long', $key);
        $this->assertSame($intent->id, $retry->id);
        $this->assertSame('cancelled', $retry->status);
        $this->assertSame(1, BotManualCoinTradeIntent::query()->count());
    }

    public function test_disabled_and_legacy_open_positions_fail_before_intent_insert(): void
    {
        [, $bot, $btc] = $this->fixture();
        $svc = app(BotManualCoinTradeIntentService::class);
        $btc->update(['enabled' => false]);
        try {
            $svc->stage($bot, $btc, 'open_long', (string) Str::uuid());
            $this->fail('Disabled allocation staged an intent.');
        } catch (ValidationException $expected) {
            $this->assertStringContainsString('disabled', $expected->getMessage());
        }
        $btc->update(['enabled' => true]);
        BotPosition::query()->create(['bot_id' => $bot->id, 'side' => 'buy', 'type' => 'long',
            'price_entry' => 100, 'contracts' => 2, 'pnl' => 0]);
        try {
            $svc->stage($bot, $btc, 'open_long', (string) Str::uuid());
            $this->fail('Unattributed legacy position did not block staging.');
        } catch (ValidationException $expected) {
            $this->assertStringContainsString('ownership review', $expected->getMessage());
        }
        $this->assertSame(0, BotManualCoinTradeIntent::query()->count());
    }

    public function test_close_and_scale_in_require_exact_position_id_and_ownership(): void
    {
        [, $bot, $btc, $eth] = $this->fixture();
        $position = $this->position($bot, $eth);
        $svc = app(BotManualCoinTradeIntentService::class);
        try {
            $svc->stage($bot, $eth, 'close', (string) Str::uuid(), $position->id + 111);
            $this->fail('Incorrect close position was accepted.');
        } catch (ValidationException $expected) {
            $this->assertArrayHasKey('position_id', $expected->errors());
        }
        $intent = $svc->stage($bot, $eth, 'scale_in', (string) Str::uuid(), $position->id);
        $this->assertSame($position->id, $intent->bot_position_id);
        $this->assertSame('ETHUSDT', $intent->symbol);
        $this->assertSame('long', $intent->position_type);
        $this->assertSame(0, BotOrderExecution::query()->count());
        // Cannot stage CLOSE for BTC on another coin's position.
        $svc->cancel($bot, $intent);
        try {
            $svc->stage($bot, $btc, 'close', (string) Str::uuid(), $position->id);
            $this->fail('Cross-coin position mutation was staged.');
        } catch (ValidationException $expected) {
            $this->assertTrue(isset($expected->errors()['action']) || isset($expected->errors()['position_id']));
        }
    }

    public function test_same_btc_symbol_on_different_exchange_accounts_never_cross_matches(): void
    {
        [, $bot, $btcA, , $btcB] = $this->fixture();
        $position = $this->position($bot, $btcB);
        $svc = app(BotManualCoinTradeIntentService::class);
        try {
            $svc->stage($bot, $btcA, 'close', (string) Str::uuid(), $position->id);
            $this->fail('BTC on another account was selected.');
        } catch (ValidationException $expected) {
            $this->assertTrue(isset($expected->errors()['action']) || isset($expected->errors()['position_id']));
        }
        $intent = $svc->stage($bot, $btcB, 'close', (string) Str::uuid(), $position->id);
        $this->assertSame($btcB->exchange_api_key_id, $intent->exchange_api_key_id);
        $this->assertSame($btcB->id, $intent->manual_coin_target_id);
        $this->assertSame($position->id, $intent->bot_position_id);
        $this->assertSame(1, BotManualCoinTradeIntent::query()->count());
    }

    public function test_bot_scale_in_setting_blocks_staging_but_does_not_block_close(): void
    {
        [, $bot, $btc] = $this->fixture();
        $position = $this->position($bot, $btc);
        $bot->update(['scale_in_enabled' => false]);
        $svc = app(BotManualCoinTradeIntentService::class);
        try {
            $svc->stage($bot, $btc, 'scale_in', (string) Str::uuid(), $position->id);
            $this->fail('Scale-In was staged while disabled on the bot.');
        } catch (ValidationException $expected) {
            $this->assertStringContainsString('Scale-In is disabled', $expected->getMessage());
        }
        $this->assertSame(0, BotManualCoinTradeIntent::query()->count());
        $intent = $svc->stage($bot, $btc, 'close', (string) Str::uuid(), $position->id);
        $this->assertSame('close', $intent->action);
    }

    public function test_pending_intent_freezes_allocation_edits_and_prevents_history_deletion(): void
    {
        [, $bot, $btc] = $this->fixture();
        $intent = app(BotManualCoinTradeIntentService::class)->stage($bot, $btc, 'open_long', (string) Str::uuid());
        $settings = app(BotManualCoinTargetService::class);
        try {
            $settings->update($bot, $btc, ['margin_amount' => 50, 'leverage' => 5, 'enabled' => true]);
            $this->fail('Margin edit was allowed during unresolved intent.');
        } catch (ValidationException $expected) {
            $this->assertArrayHasKey('allocation', $expected->errors());
        }
        $settings->update($bot, $btc->fresh(), ['margin_amount' => 25, 'leverage' => 5, 'enabled' => false]);
        $this->assertFalse($btc->fresh()->enabled);
        app(BotManualCoinTradeIntentService::class)->cancel($bot, $intent);
        try {
            $settings->delete($bot, $btc);
            $this->fail('Historical allocation was deleted.');
        } catch (ValidationException $expected) {
            $this->assertArrayHasKey('allocation', $expected->errors());
        }
    }

    public function test_submitted_unknown_and_completed_intents_cannot_be_cancelled(): void
    {
        [, $bot, $btc] = $this->fixture();
        $svc = app(BotManualCoinTradeIntentService::class);
        foreach (['submitted', 'unknown', 'completed'] as $status) {
            $intent = $svc->stage($bot, $btc, 'open_long', (string) Str::uuid());
            $intent->update(['status' => $status]);
            try {
                $svc->cancel($bot, $intent);
                $this->fail('Cancelling a non-prepared intent was permitted.');
            } catch (ValidationException $expected) {
                $this->assertArrayHasKey('intent', $expected->errors());
            }
            $this->assertSame($status, $intent->fresh()->status);
            // Test-only reset of hypothetical unresolved lifecycle, no executor exists.
            $intent->update(['status' => 'completed']);
        }
    }

    public function test_stage_and_cancel_http_endpoints_are_authenticated_and_never_execute(): void
    {
        [$owner, $bot, $btc] = $this->fixture();
        config(['manual_coin_execution.demo_enabled' => true, 'manual_coin_execution.operator_ids' => [(int) $owner->id],
            'manual_coin_execution.account_ids' => [(int) $btc->exchange_api_key_id]]);
        Http::fake([
            'https://demo-fapi.binance.com/fapi/v2/account?*' => Http::response(['canTrade' => true]),
            'https://demo-fapi.binance.com/fapi/v1/positionSide/dual?*' => Http::response(['dualSidePosition' => false]),
            'https://demo-fapi.binance.com/fapi/v1/multiAssetsMargin?*' => Http::response(['multiAssetsMargin' => false]),
            'https://demo-fapi.binance.com/fapi/v1/symbolConfig?*' => Http::response([['symbol' => 'BTCUSDT', 'marginType' => 'ISOLATED', 'leverage' => 5]]),
        ]);
        $key = (string) Str::uuid();
        $stageRoute = route('user.bots.manual-coin-trade-intents.stage', [$bot, $btc]);
        $this->postJson($stageRoute, ['action' => 'open_long', 'idempotency_key' => $key])
            ->assertUnauthorized();
        $response = $this->actingAs($owner)->postJson($stageRoute, [
            'action' => 'open_long', 'idempotency_key' => $key,
        ]);
        $response->assertCreated()->assertJsonPath('execution_enabled', false)
            ->assertJsonPath('order_submitted', false)
            ->assertJsonPath('symbol', 'BTCUSDT');
        $id = (int) $response->json('intent_id');
        $this->postJson($stageRoute, ['action' => 'open_long', 'idempotency_key' => $key])
            ->assertOk()->assertJsonPath('intent_id', $id);
        $this->getJson(route('user.bots.manual-coin-trade-intents.index', $bot))
            ->assertOk()->assertJsonCount(1, 'intents');
        $this->deleteJson(route('user.bots.manual-coin-trade-intents.cancel', [$bot, $id]))
            ->assertOk()->assertJsonPath('status', 'cancelled');
        $this->assertSame(0, $bot->positions()->count());
        $this->assertSame(0, BotOrderExecution::query()->count());
        Http::assertSentCount(4);
        Http::assertNotSent(fn ($request) => $request->method() !== 'GET');
    }

    public function test_foreign_owner_cannot_stage_intent_and_invalid_payload_fails_validation(): void
    {
        [, $bot, $btc] = $this->fixture();
        $otherOwner = $this->createSubscribedUser();
        $route = route('user.bots.manual-coin-trade-intents.stage', [$bot, $btc]);
        $this->actingAs($otherOwner)->postJson($route, [
            'action' => 'open_long', 'idempotency_key' => (string) Str::uuid(),
        ])->assertNotFound();
        $owner = $bot->user;
        $this->actingAs($owner)->postJson($route, [
            'action' => 'open_long', 'idempotency_key' => 'not-a-uuid',
        ])->assertUnprocessable();
        $this->postJson($route, [
            'action' => 'open_long', 'idempotency_key' => (string) Str::uuid(),
            'position_id' => 25,
        ])->assertUnprocessable();
        $this->assertSame(0, BotManualCoinTradeIntent::query()->count());
    }

    public function test_unresolved_existing_exchange_order_blocks_staging(): void
    {
        [, $bot, $btc] = $this->fixture();
        BotOrderExecution::query()->create([
            'bot_id' => $bot->id, 'execution_key' => 'intent-test-unresolved-1',
            'client_order_id' => 'intent-test-unresolved-1',
            'source' => 'manual', 'position_type' => 'long',
            'side' => 'BUY', 'status' => BotOrderExecution::STATUS_UNKNOWN,
        ]);
        try {
            app(BotManualCoinTradeIntentService::class)->stage($bot, $btc, 'open_long', (string) Str::uuid());
            $this->fail('Uncertain legacy exchange order did not block staging.');
        } catch (ValidationException $expected) {
            $this->assertArrayHasKey('action', $expected->errors());
        }
        $this->assertSame(0, BotManualCoinTradeIntent::query()->count());
    }

    public function test_exchange_submission_gate_is_not_implemented(): void
    {
        [, $bot, $btc] = $this->fixture();
        $intent = app(BotManualCoinTradeIntentService::class)->stage($bot, $btc, 'open_long', (string) Str::uuid());
        $this->expectException(LogicException::class);
        app(BotManualCoinTradeIntentService::class)->execute($intent);
    }
}
