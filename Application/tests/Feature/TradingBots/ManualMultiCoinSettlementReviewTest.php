<?php

namespace Tests\Feature\TradingBots;

use App\Models\BotExecutionTarget;
use App\Models\BotManualCoinDispatchFence;
use App\Models\BotManualCoinOrderObservation;
use App\Models\BotManualCoinSettlementReview;
use App\Models\BotManualCoinExecutionAttempt;
use App\Services\TradingBots\BotManualCoinSettlementReviewService;
use App\Models\BotManualCoinTradeIntent;
use App\Models\BotPosition;
use App\Services\Exchanges\Contracts\ExchangeAdapter;
use App\Services\Exchanges\Contracts\VerifiesTestnetEndpoint;
use App\Services\Exchanges\ExchangeManager;
use App\Services\TradingBots\BotManualCoinCrossExchangeReconciliationService;
use App\Services\TradingBots\BotManualCoinDemoAttemptService;
use App\Services\TradingBots\BotManualCoinDispatchFenceService;
use App\Services\TradingBots\BotManualCoinDispatchRecoveryService;
use App\Services\TradingBots\BotManualCoinTargetService;
use App\Services\TradingBots\BotManualCoinTradeIntentService;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Mockery;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

final class ManualMultiCoinSettlementReviewTest extends TestCase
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
        (require database_path('migrations/2026_10_29_170000_create_bot_manual_coin_execution_attempts_table.php'))->up();
        (require database_path('migrations/2026_10_30_180000_add_exchange_driver_to_bot_manual_coin_execution_attempts.php'))->up();
        (require database_path('migrations/2026_10_30_190000_create_bot_manual_coin_dispatch_fences_table.php'))->up();
        (require database_path('migrations/2026_10_30_200000_create_bot_manual_coin_order_observations_table.php'))->up();
        (require database_path('migrations/2026_11_02_160000_create_bot_manual_coin_settlement_reviews_table.php'))->up();
    }

    private function prepared(string $venue = 'binance'): array
    {
        $owner = $this->createSubscribedUser();
        $exchange = $this->createExchange([
            'name' => ucfirst($venue) . ' Futures', 'vendor' => $venue,
            'driver' => $venue . '_futures', 'market_type' => 'futures',
        ]);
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
        $intent = app(BotManualCoinTradeIntentService::class)->stage(
            $bot, $allocation, 'open_long', (string) Str::uuid()
        );
        $attempt = app(BotManualCoinDemoAttemptService::class)->reserve($intent);
        $fence = app(BotManualCoinDispatchFenceService::class)->prepare($attempt);
        return [$account, $attempt, $fence, $intent];
    }


    private function bundle(BotManualCoinExecutionAttempt $attempt): array
    {
        return [
            'driver' => (string) $attempt->exchange_driver,
            'symbol' => (string) $attempt->symbol,
            'client_order_id' => (string) $attempt->client_order_id,
            'side' => (string) $attempt->order_side,
            'exchange_order_id' => 'exchange-123',
            'order_status' => 'FILLED', 'instrument_unit' => 'BASE',
            'settlement_currency' => 'USDT', 'market_type' => 'LINEAR_FUTURES',
            'order_filled_quantity_base' => '0.002',
            'prior_position_quantity_base' => '0', 'prior_entry_price_usdt' => '0',
            'allocated_entry_fee_usdt' => '0', 'funding_usdt' => '0',
            'trades' => [
                ['trade_id' => 't1', 'exchange_order_id' => 'exchange-123', 'symbol' => (string) $attempt->symbol, 'side' => (string) $attempt->order_side, 'quantity_base' => '0.001', 'price_usdt' => '50000', 'fee_usdt' => '0.01', 'fee_currency' => 'USDT'],
                ['trade_id' => 't2', 'exchange_order_id' => 'exchange-123', 'symbol' => (string) $attempt->symbol, 'side' => (string) $attempt->order_side, 'quantity_base' => '0.001', 'price_usdt' => '52000', 'fee_usdt' => '0.02', 'fee_currency' => 'USDT'],
            ],
        ];
    }

    public function test_all_five_venues_store_only_immutable_unverified_settlement_review(): void
    {
        foreach (['binance', 'bybit', 'bitget', 'okx', 'kucoin'] as $venue) {
            [, $attempt] = $this->prepared($venue);
            $row = app(BotManualCoinSettlementReviewService::class)->recordUnverified($attempt, $this->bundle($attempt));
            $this->assertSame(BotManualCoinSettlementReview::STATUS_UNVERIFIED, $row->status);
            $this->assertSame('operator_supplied_unverified', $row->source);
            // Database drivers may hydrate DECIMAL as numeric. The model must
            // present every financial amount as an eight-place decimal string.
            $stored = $row->fresh();
            $this->assertSame('0.00200000', $stored->filled_quantity_base);
            $this->assertSame('51000.00000000', $stored->average_price_usdt);
            $this->assertSame('0.03000000', $stored->trade_fees_usdt);
            $this->assertSame('0.00000000', $stored->allocated_entry_fee_usdt);
            $this->assertSame('0.00000000', $stored->funding_usdt);
            $this->assertSame('0.00200000', $stored->projected_position_quantity_base);
            $this->assertSame('51000.00000000', $stored->projected_entry_usdt);
            // OPEN must never claim any realized P&L.
            $this->assertNull($stored->projected_gross_pnl_usdt);
            $this->assertNull($stored->projected_net_pnl_usdt);
            $this->assertSame(2, $stored->trade_count);
            $this->assertSame(64, strlen($row->fill_set_digest));
        }
        $this->assertSame(0, BotPosition::query()->count());
        $this->assertSame(5, BotManualCoinSettlementReview::query()->count());
    }

    public function test_replay_returns_same_row_without_second_write(): void
    {
        [, $attempt] = $this->prepared();
        $service = app(BotManualCoinSettlementReviewService::class);
        $a = $service->recordUnverified($attempt, $this->bundle($attempt));
        $b = $service->recordUnverified($attempt, $this->bundle($attempt));
        $this->assertSame($a->id, $b->id);
        $this->assertSame(1, BotManualCoinSettlementReview::query()->count());
    }

    public function test_conflicting_evidence_cannot_replace_review(): void
    {
        [, $attempt] = $this->prepared();
        $service = app(BotManualCoinSettlementReviewService::class);
        $service->recordUnverified($attempt, $this->bundle($attempt));
        $changed = $this->bundle($attempt);
        $changed['trades'][0]['fee_usdt'] = '0.02';
        $this->expectException(ValidationException::class);
        try { $service->recordUnverified($attempt, $changed); }
        finally { $this->assertSame(1, BotManualCoinSettlementReview::query()->count()); }
    }

    public function test_live_account_switch_rejects_unverified_review(): void
    {
        [$account, $attempt] = $this->prepared();
        $account->update(['is_live' => true]);
        $this->expectException(ValidationException::class);
        try { app(BotManualCoinSettlementReviewService::class)->recordUnverified($attempt, $this->bundle($attempt)); }
        finally { $this->assertSame(0, BotManualCoinSettlementReview::query()->count()); }
    }

    public function test_fence_identity_drift_rejects_review(): void
    {
        [, $attempt, $fence] = $this->prepared();
        $fence->update(['identity_digest' => str_repeat('f', 64)]);
        $this->expectException(ValidationException::class);
        app(BotManualCoinSettlementReviewService::class)->recordUnverified($attempt, $this->bundle($attempt));
    }

    public function test_immutable_row_and_hard_booking_gate(): void
    {
        [, $attempt] = $this->prepared();
        $row = app(BotManualCoinSettlementReviewService::class)->recordUnverified($attempt, $this->bundle($attempt));
        try { $row->update(['status' => 'accounted']); $this->fail('Mutated immutable review.'); }
        catch (\LogicException $e) { $this->assertNotEmpty($e->getMessage()); }
        try { $row->delete(); $this->fail('Deleted immutable review.'); }
        catch (\LogicException $e) { $this->assertNotEmpty($e->getMessage()); }
        try { app(BotManualCoinSettlementReviewService::class)->book($attempt); $this->fail('Booked unauthenticated P&L.'); }
        catch (\LogicException $e) { $this->assertNotEmpty($e->getMessage()); }
        $this->assertSame(0, BotPosition::query()->count());
    }
}
