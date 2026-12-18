<?php

namespace Tests\Feature\TradingBots;

use App\Models\Bot;
use App\Models\BotCopier;
use App\Models\BotExecutionTarget;
use App\Models\BotManualCoinTradeIntent;
use App\Models\BotPosition;
use App\Models\BotShare;
use App\Services\TradingBots\BotManualCoinPhase4CopyIsolationReviewService;
use App\Services\TradingBots\BotManualCoinTargetService;
use App\Services\TradingBots\BotManualCoinTradeIntentService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use LogicException;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

final class ManualMultiCoinPhase4CopyIsolationReviewTest extends TestCase
{
    use UsesMinimalTradingBotSchema;

    protected function setUp(): void
    {
        parent::setUp();
        foreach ([
            'bot_manual_coin_settlement_reviews', 'bot_manual_coin_order_observations',
            'bot_manual_coin_dispatch_fences', 'bot_manual_coin_demo_order_plans',
            'bot_manual_coin_execution_attempts', 'bot_manual_coin_reversal_legs',
            'bot_manual_coin_trade_intents', 'bot_manual_coin_targets',
        ] as $table) {
            Schema::dropIfExists($table);
        }
        $this->bootMinimalTradingBotSchema();
        (require database_path('migrations/2026_10_26_170000_create_bot_manual_coin_targets_table.php'))->up();
        (require database_path('migrations/2026_10_27_180000_add_manual_coin_identity_to_bot_positions.php'))->up();
        (require database_path('migrations/2026_10_28_140000_create_bot_manual_coin_trade_intents_table.php'))->up();
        (require database_path('migrations/2026_10_28_170000_create_bot_manual_coin_reversal_legs_table.php'))->up();
    }

    private function fixture(bool $multiExchange = true): array
    {
        $owner = $this->createSubscribedUser();
        $exchange = $this->createExchange([
            'name' => 'Binance Futures', 'vendor' => 'binance',
            'driver' => 'binance_futures', 'market_type' => 'futures',
        ]);
        $this->createSymbol($exchange, 'BTCUSDT');
        $account = $this->createExchangeApiKey($owner, $exchange, ['allowed_symbols' => 'BTCUSDT']);
        $parent = $this->createBot($owner, $account, ['allow_copier_multi_exchange' => $multiExchange])->fresh();
        BotExecutionTarget::query()->create([
            'bot_id' => $parent->id, 'exchange_api_key_id' => $account->id,
            'investment_type' => 'Fixed', 'order_size' => 100, 'leverage' => 5, 'enabled' => true,
        ]);
        $target = app(BotManualCoinTargetService::class)->create($parent, [
            'exchange_api_key_id' => $account->id, 'symbol' => 'BTCUSDT',
            'margin_amount' => 25, 'leverage' => 5,
        ]);
        $intent = app(BotManualCoinTradeIntentService::class)->stage(
            $parent, $target, 'open_long', (string) Str::uuid()
        );
        $share = BotShare::query()->create([
            'parent_bot_id' => $parent->id, 'owner_user_id' => $owner->id,
            'share_code' => Str::upper(Str::random(12)), 'status' => 'active',
        ]);
        return [$parent, $intent, $share];
    }

    private function addCopier(Bot $parent, BotShare $share, string $driver = 'bybit_futures', string $symbol = 'BTCUSDT'): array
    {
        $user = $this->createSubscribedUser();
        $exchange = $this->createExchange([
            'name' => $driver . ' Futures', 'vendor' => explode('_', $driver)[0],
            'driver' => $driver, 'market_type' => 'futures',
        ]);
        $this->createSymbol($exchange, $symbol);
        $account = $this->createExchangeApiKey($user, $exchange, ['allowed_symbols' => $symbol]);
        $child = $this->createBot($user, $account, [
            'symbol' => $symbol, 'is_child_bot' => true,
            'parent_bot_id' => $parent->id, 'share_id' => $share->id,
        ])->fresh();
        $copier = BotCopier::query()->create([
            'share_id' => $share->id, 'parent_bot_id' => $parent->id,
            'child_bot_id' => $child->id, 'copier_user_id' => $user->id,
            'status' => 'active', 'initial_margin' => '50.00000000',
        ]);
        return [$copier, $child, $account];
    }

    public function test_all_five_futures_venues_produce_scoped_deterministic_non_executable_routes(): void
    {
        [$parent, $intent, $share] = $this->fixture();
        foreach (['binance_futures','bybit_futures','bitget_futures','okx_futures','kucoin_futures'] as $driver) {
            $this->addCopier($parent, $share, $driver);
        }
        $service = app(BotManualCoinPhase4CopyIsolationReviewService::class);
        $a = $service->inspect($intent);
        $b = $service->inspect($intent);
        $this->assertSame(5, $a['route_count']);
        $this->assertSame(5, $a['structurally_matched_count'], json_encode($a['routes']));
        $this->assertSame(array_column($a['routes'], 'route_digest'), array_column($b['routes'], 'route_digest'));
        $this->assertCount(5, array_unique(array_column($a['routes'], 'route_digest')));
        foreach ($a['routes'] as $row) {
            $this->assertSame('BTCUSDT', $row['source_symbol']);
            $this->assertTrue($row['structurally_matched']);
            $this->assertFalse($row['copy_execution_authorized']);
            $this->assertFalse($row['parent_fill_authenticated']);
            $this->assertFalse($row['child_intent_created']);
            $this->assertSame(64, strlen($row['route_digest']));
        }
        $this->assertFalse($a['jobs_dispatched']);
        $this->assertSame(0, DB::table('jobs')->count());
        $this->assertSame(1, BotManualCoinTradeIntent::query()->count());
        $this->assertSame(0, BotPosition::query()->count());
    }

    public function test_cross_exchange_requires_explicit_parent_permission(): void
    {
        [$parent, $intent, $share] = $this->fixture(false);
        $this->addCopier($parent, $share, 'bybit_futures');
        $result = app(BotManualCoinPhase4CopyIsolationReviewService::class)->inspect($intent);
        $this->assertFalse($result['routes'][0]['structurally_matched']);
        $this->assertNotEmpty($result['routes'][0]['blockers']);
        $parent->update(['allow_copier_multi_exchange' => true]);
        $this->assertTrue(app(BotManualCoinPhase4CopyIsolationReviewService::class)->inspect($intent)['routes'][0]['structurally_matched']);
    }

    public function test_same_exchange_does_not_require_cross_exchange_switch(): void
    {
        [$parent, $intent, $share] = $this->fixture(false);
        $this->addCopier($parent, $share, 'binance_futures');
        $result = app(BotManualCoinPhase4CopyIsolationReviewService::class)->inspect($intent);
        $this->assertTrue($result['routes'][0]['structurally_matched']);
        $this->assertFalse($result['routes'][0]['copy_execution_authorized']);
    }

    public function test_disabled_source_allocation_blocks_even_matched_child(): void
    {
        [$parent, $intent, $share] = $this->fixture();
        $this->addCopier($parent, $share, 'binance_futures');
        $intent->allocation->update(['enabled' => false]);
        $result = app(BotManualCoinPhase4CopyIsolationReviewService::class)->inspect($intent);
        $this->assertFalse($result['routes'][0]['structurally_matched']);
        $this->assertFalse($result['routes'][0]['copy_execution_authorized']);
    }

    public function test_wrong_coin_and_unallowed_child_coin_fail_closed(): void
    {
        [$parent, $intent, $share] = $this->fixture();
        [, $child, $account] = $this->addCopier($parent, $share);
        $child->update(['symbol' => 'ETHUSDT']);
        $service = app(BotManualCoinPhase4CopyIsolationReviewService::class);
        $this->assertFalse($service->inspect($intent)['routes'][0]['structurally_matched']);
        $child->update(['symbol' => 'BTCUSDT']);
        $account->update(['allowed_symbols' => 'ETHUSDT']);
        $this->assertFalse($service->inspect($intent)['routes'][0]['structurally_matched']);
    }

    public function test_paused_subscription_or_live_child_account_cannot_be_copied(): void
    {
        [$parent, $intent, $share] = $this->fixture();
        [$copier, , $account] = $this->addCopier($parent, $share);
        $copier->update(['parent_paused_at' => now()]);
        $service = app(BotManualCoinPhase4CopyIsolationReviewService::class);
        $this->assertFalse($service->inspect($intent)['routes'][0]['structurally_matched']);
        $copier->update(['parent_paused_at' => null]);
        $account->update(['is_live' => true]);
        $this->assertFalse($service->inspect($intent)['routes'][0]['structurally_matched']);
    }

    public function test_open_position_and_duplicate_child_subscriptions_block(): void
    {
        [$parent, $intent, $share] = $this->fixture();
        [$copier, $child] = $this->addCopier($parent, $share);
        $position = BotPosition::query()->create([
            'bot_id' => $child->id, 'side' => 'buy', 'type' => 'long',
            'price_entry' => '50000', 'contracts' => '0.002', 'pnl' => '0',
        ]);
        $service = app(BotManualCoinPhase4CopyIsolationReviewService::class);
        $this->assertFalse($service->inspect($intent)['routes'][0]['structurally_matched']);
        $position->delete();
        BotCopier::query()->create([
            'share_id' => $share->id, 'parent_bot_id' => $parent->id,
            'child_bot_id' => $child->id, 'copier_user_id' => $child->user_id,
            'status' => 'active', 'initial_margin' => 50,
        ]);
        $result = $service->inspect($intent);
        $this->assertSame(2, $result['route_count']);
        $this->assertSame(0, $result['structurally_matched_count']);
    }

    public function test_close_and_reversal_never_reuse_open_route(): void
    {
        [$parent, $intent, $share] = $this->fixture();
        $this->addCopier($parent, $share);
        $intent->update(['action' => 'reverse']);
        $result = app(BotManualCoinPhase4CopyIsolationReviewService::class)->inspect($intent);
        $this->assertFalse($result['routes'][0]['structurally_matched']);
        $this->assertFalse($result['routes'][0]['copy_execution_authorized']);
        $intent->update(['action' => 'close']);
        $this->assertFalse(app(BotManualCoinPhase4CopyIsolationReviewService::class)->inspect($intent)['routes'][0]['structurally_matched']);
    }

    public function test_production_copy_submit_is_hard_blocked(): void
    {
        $this->expectException(LogicException::class);
        app(BotManualCoinPhase4CopyIsolationReviewService::class)->submit();
    }
}
