<?php

namespace Tests\Feature\TradingBots;

use App\Models\BotExecutionTarget;
use App\Models\BotPosition;
use App\Services\TradingBots\BotManualCoinPositionScopeService;
use App\Services\TradingBots\BotManualCoinTargetService;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

class ManualMultiCoinPositionIsolationFoundationTest extends TestCase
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

    private function makeSetup(): array
    {
        $owner = $this->createSubscribedUser();
        $exchange = $this->createExchange(['name' => 'Binance Futures']);
        foreach (['BTCUSDT', 'ETHUSDT'] as $coin) {
            $this->createSymbol($exchange, $coin);
        }
        $accountA = $this->createExchangeApiKey($owner, $exchange, ['allowed_symbols' => 'BTCUSDT,ETHUSDT']);
        $accountB = $this->createExchangeApiKey($owner, $exchange, ['allowed_symbols' => 'BTCUSDT,ETHUSDT']);
        $bot = $this->createBot($owner, $accountA);
        foreach ([$accountA, $accountB] as $account) {
            BotExecutionTarget::query()->create([
                'bot_id' => $bot->id, 'exchange_api_key_id' => $account->id,
                'investment_type' => 'Fixed', 'order_size' => 100, 'leverage' => 5, 'enabled' => true,
            ]);
        }
        $svc = app(BotManualCoinTargetService::class);
        $btcA = $svc->create($bot, ['exchange_api_key_id' => $accountA->id, 'symbol' => 'BTCUSDT', 'margin_amount' => 25, 'leverage' => 5]);
        $ethA = $svc->create($bot, ['exchange_api_key_id' => $accountA->id, 'symbol' => 'ETHUSDT', 'margin_amount' => 35, 'leverage' => 3]);
        $btcB = $svc->create($bot, ['exchange_api_key_id' => $accountB->id, 'symbol' => 'BTCUSDT', 'margin_amount' => 50, 'leverage' => 2]);
        return [$bot, $btcA, $ethA, $btcB];
    }

    private function makePosition($bot, array $identity = []): BotPosition
    {
        return BotPosition::query()->create([
            'bot_id' => $bot->id,
            'side' => 'buy', 'type' => 'long',
            'price_entry' => 2500, 'contracts' => 0.1, 'pnl' => 0,
            ...$identity,
        ]);
    }

    public function test_additive_identity_is_nullable_and_does_not_relabel_historical_positions(): void
    {
        [$bot, $btcA] = $this->makeSetup();
        $legacy = $this->makePosition($bot);
        $this->assertNull($legacy->fresh()->manual_coin_target_id);
        $this->assertNull($legacy->fresh()->execution_symbol);
        $this->assertNull($legacy->fresh()->execution_exchange_api_key_id);
        $this->assertSame(0, app(BotManualCoinPositionScopeService::class)->openPositionsFor($btcA)->count());
        $audit = app(BotManualCoinPositionScopeService::class)->audit($bot);
        $this->assertTrue($audit['scope_review_required']);
        $this->assertSame(1, $audit['unscoped_or_mismatched_open_positions']);
        $this->assertFalse($audit['execution_enabled']);
        $this->assertSame(1, BotPosition::query()->where('bot_id', $bot->id)->count());
    }

    public function test_btc_and_eth_across_accounts_are_never_cross_selected(): void
    {
        [$bot, $btcA, $ethA, $btcB] = $this->makeSetup();
        $service = app(BotManualCoinPositionScopeService::class);
        $btcAposition = $this->makePosition($bot, [
            'manual_coin_target_id' => $btcA->id,
            'execution_symbol' => 'BTCUSDT',
            'execution_exchange_api_key_id' => $btcA->exchange_api_key_id,
        ]);
        $this->makePosition($bot, [
            'manual_coin_target_id' => $ethA->id,
            'execution_symbol' => 'ETHUSDT',
            'execution_exchange_api_key_id' => $ethA->exchange_api_key_id,
        ]);
        $this->makePosition($bot, [
            'manual_coin_target_id' => $btcB->id,
            'execution_symbol' => 'BTCUSDT',
            'execution_exchange_api_key_id' => $btcB->exchange_api_key_id,
        ]);
        $this->assertSame([$btcAposition->id], $service->openPositionsFor($btcA)->pluck('id')->all());
        $this->assertSame(1, $service->openPositionsFor($ethA)->count());
        $this->assertSame(1, $service->openPositionsFor($btcB)->count());
        $service->assertPositionBelongsTo($btcA, $btcAposition);
        $this->assertSame(0, $service->audit($bot)['unscoped_or_mismatched_open_positions']);
        $this->assertSame('BTCUSDT', $bot->fresh()->symbol); // Legacy webhook symbol unchanged.
    }

    public function test_wrong_coin_account_and_missing_identity_fail_closed(): void
    {
        [$bot, $btcA, $ethA, $btcB] = $this->makeSetup();
        $service = app(BotManualCoinPositionScopeService::class);
        $eth = $this->makePosition($bot, [
            'manual_coin_target_id' => $ethA->id,
            'execution_symbol' => 'ETHUSDT',
            'execution_exchange_api_key_id' => $ethA->exchange_api_key_id,
        ]);
        foreach ([$btcA, $btcB] as $wrongAllocation) {
            try {
                $service->assertPositionBelongsTo($wrongAllocation, $eth);
                $this->fail('Coin/account cross-selection unexpectedly allowed.');
            } catch (ValidationException $expected) {
                $this->assertArrayHasKey('position', $expected->errors());
            }
        }
        $unknown = $this->makePosition($bot);
        $this->expectException(ValidationException::class);
        $service->assertPositionBelongsTo($ethA, $unknown);
    }

    public function test_mismatched_explicit_identity_is_flagged_not_silently_adopted(): void
    {
        [$bot, $btcA] = $this->makeSetup();
        $this->makePosition($bot, [
            'manual_coin_target_id' => $btcA->id,
            'execution_symbol' => 'ETHUSDT', // deliberately inconsistent
            'execution_exchange_api_key_id' => $btcA->exchange_api_key_id,
        ]);
        $service = app(BotManualCoinPositionScopeService::class);
        $this->assertSame(0, $service->openPositionsFor($btcA)->count());
        $audit = $service->audit($bot);
        $this->assertTrue($audit['scope_review_required']);
        $this->assertSame(1, $audit['unscoped_or_mismatched_open_positions']);
        $this->assertSame(0, $audit['allocations'][0]['exactly_scoped_open_positions']);
    }

    public function test_open_mutation_guard_rejects_closed_position_and_wrong_execution_target_account(): void
    {
        [$bot, $btcA, , $btcB] = $this->makeSetup();
        $service = app(BotManualCoinPositionScopeService::class);
        $accountBExecutionTarget = BotExecutionTarget::query()
            ->where('bot_id', $bot->id)->where('exchange_api_key_id', $btcB->exchange_api_key_id)->firstOrFail();
        $wrongTarget = $this->makePosition($bot, [
            'manual_coin_target_id' => $btcA->id,
            'execution_symbol' => 'BTCUSDT',
            'execution_exchange_api_key_id' => $btcA->exchange_api_key_id,
            'bot_execution_target_id' => $accountBExecutionTarget->id,
        ]);
        $this->assertSame(0, $service->openPositionsFor($btcA)->count());
        try {
            $service->assertOpenPositionBelongsTo($btcA, $wrongTarget);
            $this->fail('Mismatched linked execution account was accepted.');
        } catch (ValidationException $expected) {
            $this->assertArrayHasKey('position', $expected->errors());
        }
        $this->assertSame(1, $service->audit($bot)['unscoped_or_mismatched_open_positions']);
        $closed = $this->makePosition($bot, [
            'manual_coin_target_id' => $btcA->id,
            'execution_symbol' => 'BTCUSDT',
            'execution_exchange_api_key_id' => $btcA->exchange_api_key_id,
            'price_exit' => 2600,
        ]);
        $service->assertPositionBelongsTo($btcA, $closed);
        $this->expectException(ValidationException::class);
        $service->assertOpenPositionBelongsTo($btcA, $closed);
    }

    public function test_read_only_audit_and_legacy_execution_paths_are_separate(): void
    {
        [$bot] = $this->makeSetup();
        $routes = file_get_contents(base_path('routes/web.php'));
        $controller = file_get_contents(app_path('Http/Controllers/User/BotManualCoinTargetController.php'));
        $audit = app(BotManualCoinPositionScopeService::class)->audit($bot);
        $this->assertFalse($audit['execution_enabled']);
        $this->assertSame(0, $audit['open_position_count_examined']);
        $this->assertStringContainsString('BotManualCoinTargetController@scopeAudit', $routes);
        $this->assertStringContainsString("'BotController@openPosition'", $routes);
        $this->assertStringContainsString('public function scopeAudit(', $controller);
        $this->assertSame(0, $bot->webhookEvents()->count());
        $this->assertSame(0, $bot->positions()->count());
    }
}
