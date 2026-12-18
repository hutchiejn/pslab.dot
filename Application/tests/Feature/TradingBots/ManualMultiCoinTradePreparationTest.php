<?php

namespace Tests\Feature\TradingBots;

use App\Models\BotExecutionTarget;
use App\Models\BotOrderExecution;
use App\Services\TradingBots\BotOrderExecutionService;
use App\Models\BotPosition;
use App\Services\TradingBots\BotManualCoinPositionScopeService;
use App\Services\TradingBots\BotManualCoinTargetService;
use App\Services\TradingBots\BotManualCoinTradePreparationService;
use Illuminate\Support\Facades\Schema;
use LogicException;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

class ManualMultiCoinTradePreparationTest extends TestCase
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
        Schema::dropIfExists('bot_manual_coin_targets');
        $this->bootMinimalTradingBotSchema();
        (require database_path('migrations/2026_10_26_170000_create_bot_manual_coin_targets_table.php'))->up();
        (require database_path('migrations/2026_10_27_180000_add_manual_coin_identity_to_bot_positions.php'))->up();
    }

    private function setupAllocations(): array
    {
        $owner = $this->createSubscribedUser();
        $exchange = $this->createExchange(['name' => 'Binance Futures']);
        foreach (['BTCUSDT', 'ETHUSDT'] as $symbol) {
            $this->createSymbol($exchange, $symbol);
        }
        $accountA = $this->createExchangeApiKey($owner, $exchange, ['allowed_symbols' => 'BTCUSDT,ETHUSDT']);
        $accountB = $this->createExchangeApiKey($owner, $exchange, ['allowed_symbols' => 'BTCUSDT,ETHUSDT']);
        // Load database defaults (including scale_in_enabled=true) before readiness review.
        // Eloquent::create() does not hydrate DB-defaulted columns until refreshed.
        $bot = $this->createBot($owner, $accountA)->fresh();
        foreach ([$accountA, $accountB] as $account) {
            BotExecutionTarget::query()->create([
                'bot_id' => $bot->id, 'exchange_api_key_id' => $account->id,
                'investment_type' => 'Fixed', 'order_size' => 100, 'leverage' => 5, 'enabled' => true,
            ]);
        }
        $service = app(BotManualCoinTargetService::class);
        $btc = $service->create($bot, ['exchange_api_key_id' => $accountA->id, 'symbol' => 'BTCUSDT', 'margin_amount' => 25, 'leverage' => 5]);
        $eth = $service->create($bot, ['exchange_api_key_id' => $accountA->id, 'symbol' => 'ETHUSDT', 'margin_amount' => 35, 'leverage' => 3]);
        $btcB = $service->create($bot, ['exchange_api_key_id' => $accountB->id, 'symbol' => 'BTCUSDT', 'margin_amount' => 45, 'leverage' => 2]);

        return [$owner, $bot, $btc, $eth, $btcB];
    }

    private function position($bot, array $identity = []): BotPosition
    {
        return BotPosition::query()->create([
            'bot_id' => $bot->id, 'side' => 'buy', 'type' => 'long',
            'price_entry' => 100, 'contracts' => 2, 'pnl' => 0,
            ...$identity,
        ]);
    }

    public function test_clean_allocation_is_preparable_but_never_executable(): void
    {
        [, $bot, $btc] = $this->setupAllocations();
        $plan = app(BotManualCoinTradePreparationService::class)->review($bot, $btc);
        $this->assertFalse($plan['execution_enabled']);
        $this->assertTrue($plan['review_only']);
        $this->assertFalse($plan['exchange_checked']);
        $this->assertSame('BTCUSDT', $plan['symbol']);
        $this->assertSame('25.00000000', $plan['margin_amount']);
        $this->assertTrue($plan['actions']['open_long']['prerequisites_met']);
        $this->assertFalse($plan['actions']['open_long']['submission_enabled']);
        $this->assertFalse($plan['actions']['close']['prerequisites_met']);
        $this->assertFalse($plan['actions']['scale_in']['prerequisites_met']);
        $this->assertSame(0, $bot->positions()->count());
        $this->assertSame(0, BotOrderExecution::query()->where('bot_id', $bot->id)->count());
    }

    public function test_scoped_positions_do_not_cross_coin_or_exchange_and_legacy_mutation_rejects_them(): void
    {
        [, $bot, $btc, $eth, $btcB] = $this->setupAllocations();
        $position = $this->position($bot, [
            'manual_coin_target_id' => $eth->id,
            'execution_exchange_api_key_id' => $eth->exchange_api_key_id,
            'execution_symbol' => 'ETHUSDT',
        ]);
        $review = app(BotManualCoinTradePreparationService::class);
        $btcPlan = $review->review($bot, $btc);
        $ethPlan = $review->review($bot, $eth);
        $this->assertTrue($btcPlan['actions']['open_long']['prerequisites_met']);
        $this->assertTrue($review->review($bot, $btcB)['actions']['open_long']['prerequisites_met']);
        $this->assertFalse($ethPlan['actions']['open_long']['prerequisites_met']);
        $this->assertTrue($ethPlan['actions']['close']['prerequisites_met']);
        $this->assertTrue($ethPlan['actions']['scale_in']['prerequisites_met']);
        $this->assertSame($position->id, $ethPlan['matching_position_id']);
        // The legacy relation can still select a newest row, but its ordinary
        // mutation gate must fail closed before touching exchange adapters.
        $this->assertSame($position->id, $bot->activePosition()->first()->id);
        $gate = new \ReflectionMethod(BotOrderExecutionService::class, 'ordinaryMutationRejection');
        $rejection = $gate->invoke(app(BotOrderExecutionService::class), $bot, $position);
        $this->assertSame('failed', $rejection['status']);
        $this->assertStringContainsString('cannot mutate', $rejection['message']);
        $this->assertSame($position->id, app(BotManualCoinPositionScopeService::class)->openPositionsFor($eth)->first()->id);
    }

    public function test_legacy_or_mismatched_open_position_blocks_all_manual_action_preparation(): void
    {
        [, $bot, $btc] = $this->setupAllocations();
        $legacy = $this->position($bot);
        $plan = app(BotManualCoinTradePreparationService::class)->review($bot, $btc);
        $this->assertFalse($plan['actions']['open_long']['prerequisites_met']);
        $this->assertStringContainsString('ownership review', implode(' ', $plan['actions']['open_long']['blockers']));
        $this->assertSame($legacy->id, $bot->activePosition()->first()->id);
    }

    public function test_disabled_allocation_and_revoked_account_symbol_are_blocked(): void
    {
        [, $bot, $btc] = $this->setupAllocations();
        $btc->update(['enabled' => false]);
        $plan = app(BotManualCoinTradePreparationService::class)->review($bot, $btc->fresh());
        $this->assertFalse($plan['actions']['open_long']['prerequisites_met']);
        $this->assertStringContainsString('disabled', implode(' ', $plan['actions']['open_long']['blockers']));
        $btc->update(['enabled' => true]);
        $btc->exchangeApiKey->update(['allowed_symbols' => 'ETHUSDT']);
        $plan = app(BotManualCoinTradePreparationService::class)->review($bot, $btc->fresh());
        $this->assertFalse($plan['actions']['open_long']['prerequisites_met']);
        $this->assertStringContainsString('not explicitly allowed', implode(' ', $plan['actions']['open_long']['blockers']));
    }

    public function test_unresolved_durable_order_blocks_preparation(): void
    {
        [, $bot, $btc] = $this->setupAllocations();
        BotOrderExecution::query()->create([
            'bot_id' => $bot->id,
            'execution_key' => 'manual-preflight-test-order-1',
            'client_order_id' => 'manual-preflight-test-1',
            'source' => 'manual', 'position_type' => 'long', 'side' => 'BUY',
            'status' => BotOrderExecution::STATUS_UNKNOWN,
        ]);
        $plan = app(BotManualCoinTradePreparationService::class)->review($bot, $btc);
        $this->assertFalse($plan['actions']['open_long']['prerequisites_met']);
        $this->assertStringContainsString('uncertain order', implode(' ', $plan['actions']['open_long']['blockers']));
    }

    public function test_allocations_with_historical_positions_cannot_be_deleted_or_orphaned(): void
    {
        [, $bot, $btc] = $this->setupAllocations();
        $position = $this->position($bot, [
            'manual_coin_target_id' => $btc->id,
            'execution_symbol' => 'BTCUSDT',
            'execution_exchange_api_key_id' => $btc->exchange_api_key_id,
            'price_exit' => 110,
        ]);
        try {
            app(BotManualCoinTargetService::class)->delete($bot, $btc);
            $this->fail('A used allocation could be deleted.');
        } catch (ValidationException $expected) {
            $this->assertArrayHasKey('allocation', $expected->errors());
        }
        $this->assertSame($btc->id, $position->fresh()->manual_coin_target_id);
        $this->assertNotNull($btc->fresh());
    }

    public function test_open_allocation_cannot_have_margin_or_leverage_rewritten(): void
    {
        [, $bot, $btc] = $this->setupAllocations();
        $this->position($bot, [
            'manual_coin_target_id' => $btc->id,
            'execution_symbol' => 'BTCUSDT',
            'execution_exchange_api_key_id' => $btc->exchange_api_key_id,
        ]);
        $svc = app(BotManualCoinTargetService::class);
        try {
            $svc->update($bot, $btc, ['margin_amount' => 50, 'leverage' => 5, 'enabled' => true]);
            $this->fail('Open position margin could be rewritten.');
        } catch (ValidationException $expected) {
            $this->assertArrayHasKey('allocation', $expected->errors());
        }
        $svc->update($bot, $btc->fresh(), ['margin_amount' => 25, 'leverage' => 5, 'enabled' => false]);
        $this->assertFalse($btc->fresh()->enabled);
    }

    public function test_foreign_allocation_is_404_and_execution_gate_cannot_be_overridden(): void
    {
        [, $bot] = $this->setupAllocations();
        $otherOwner = $this->createSubscribedUser();
        $exchange = $this->createExchange(['name' => 'Other Binance Futures']);
        $this->createSymbol($exchange, 'BTCUSDT');
        $account = $this->createExchangeApiKey($otherOwner, $exchange, ['allowed_symbols' => 'BTCUSDT']);
        $otherBot = $this->createBot($otherOwner, $account);
        $foreign = app(BotManualCoinTargetService::class)->create($otherBot, [
            'exchange_api_key_id' => $account->id, 'symbol' => 'BTCUSDT', 'margin_amount' => 25, 'leverage' => 3,
        ]);
        try {
            app(BotManualCoinTradePreparationService::class)->review($bot, $foreign);
            $this->fail('Foreign allocation was accepted.');
        } catch (HttpException $expected) {
            $this->assertSame(404, $expected->getStatusCode());
        }
        $this->expectException(LogicException::class);
        app(BotManualCoinTradePreparationService::class)->assertExecutionEnabled();
    }

    public function test_readiness_route_is_only_read_only_and_not_a_trading_endpoint(): void
    {
        [$owner, $bot, $btc] = $this->setupAllocations();
        // Service review must not create positions, executions, webhooks, or queues.
        $route = route('user.bots.manual-coin-targets.trade-readiness', [$bot, $btc]);
        $response = $this->actingAs($owner)->getJson($route);
        $response->assertOk()->assertJsonPath('review_only', true)
            ->assertJsonPath('execution_enabled', false)
            ->assertJsonPath('actions.open_long.submission_enabled', false);
        $this->assertSame(0, $bot->positions()->count());
        $this->assertSame(0, BotOrderExecution::query()->where('bot_id', $bot->id)->count());
        $this->assertSame(0, $bot->webhookEvents()->count());
        $routes = file_get_contents(base_path('routes/web.php'));
        $this->assertStringContainsString('BotManualCoinTargetController@tradeReadiness', $routes);
        $this->assertStringNotContainsString('manual-coin-targets.execute', $routes);
    }
}
