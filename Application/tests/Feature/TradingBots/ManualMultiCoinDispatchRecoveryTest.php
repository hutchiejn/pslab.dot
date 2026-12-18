<?php

namespace Tests\Feature\TradingBots;

use App\Models\BotExecutionTarget;
use App\Models\BotManualCoinDispatchFence;
use App\Models\BotManualCoinOrderObservation;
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

final class ManualMultiCoinDispatchRecoveryTest extends TestCase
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

    private function noExchangeCalls(): void
    {
        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldNotReceive('forAccount');
        $this->app->instance(ExchangeManager::class, $manager);
    }

    private function signedBinanceRead(string $client, int $times = 1, bool $orderPresent = true): void
    {
        $adapter = Mockery::mock(ExchangeAdapter::class . ', ' . VerifiesTestnetEndpoint::class);
        $adapter->shouldReceive('assertTestnetEndpoint')->times($times)->andReturnNull();
        $payload = $orderPresent ? [
            'ok' => true,
            'data' => [
                'symbol' => 'BTCUSDT', 'clientOrderId' => $client,
                'orderId' => '97997889', 'status' => 'FILLED', 'side' => 'BUY',
                'type' => 'MARKET', 'positionSide' => 'BOTH', 'reduceOnly' => false,
            ],
        ] : ['ok' => false, 'error' => 'unknown'];
        $adapter->shouldReceive('queryOrder')->times($times)->andReturn($payload);
        foreach (['placeMarketOrder', 'changeLeverage', 'addPositionMargin', 'cancelOpenOrders', 'placeStopLossOrder', 'placeTakeProfitOrder'] as $method) {
            $adapter->shouldNotReceive($method);
        }
        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldReceive('forAccount')->times($times)->andReturn($adapter);
        $this->app->instance(ExchangeManager::class, $manager);
    }

    public function test_all_five_venues_commit_uncertain_before_any_network_and_never_rearm(): void
    {
        $this->noExchangeCalls();
        foreach (['binance', 'bybit', 'bitget', 'okx', 'kucoin'] as $venue) {
            [, $attempt, $fence] = $this->prepared($venue);
            $claimed = app(BotManualCoinDispatchRecoveryService::class)->markSendMayHaveOccurred($attempt);
            $this->assertSame($fence->id, $claimed->id);
            $this->assertSame(BotManualCoinDispatchFence::STATUS_SEND_UNCERTAIN, $fence->fresh()->status);
            try {
                app(BotManualCoinDispatchRecoveryService::class)->markSendMayHaveOccurred($attempt);
                $this->fail('Rearmed a possibly sent order for ' . $venue);
            } catch (ValidationException $e) {
                $this->assertNotEmpty($e->errors());
            }
            $this->assertSame('reserved_unsubmitted', $attempt->fresh()->status);
        }
        $this->assertSame(0, BotManualCoinOrderObservation::query()->count());
        $this->assertSame(0, BotPosition::query()->count());
    }

    public function test_live_switch_before_claim_fails_without_changing_fence(): void
    {
        [$account, $attempt, $fence] = $this->prepared();
        $this->noExchangeCalls();
        $account->update(['is_live' => true]);
        try {
            app(BotManualCoinDispatchRecoveryService::class)->markSendMayHaveOccurred($attempt);
            $this->fail('LIVE account claimed');
        } catch (ValidationException $e) {
            $this->assertNotEmpty($e->errors());
        }
        $this->assertSame(BotManualCoinDispatchFence::STATUS_PREPARED, $fence->fresh()->status);
    }

    public function test_cancelled_intent_cannot_cross_uncertainty_boundary(): void
    {
        [, $attempt, $fence, $intent] = $this->prepared();
        $this->noExchangeCalls();
        $intent->update(['status' => BotManualCoinTradeIntent::STATUS_CANCELLED]);
        $this->expectException(ValidationException::class);
        try { app(BotManualCoinDispatchRecoveryService::class)->markSendMayHaveOccurred($attempt); }
        finally { $this->assertSame(BotManualCoinDispatchFence::STATUS_PREPARED, $fence->fresh()->status); }
    }

    public function test_modified_fence_identity_prevents_claim(): void
    {
        [, $attempt, $fence] = $this->prepared('okx');
        $this->noExchangeCalls();
        $fence->update(['identity_digest' => str_repeat('e', 64)]);
        $this->expectException(ValidationException::class);
        app(BotManualCoinDispatchRecoveryService::class)->markSendMayHaveOccurred($attempt);
    }

    public function test_signed_lookup_creates_one_sanitized_unaccounted_observation_without_position_booking(): void
    {
        [, $attempt, $fence] = $this->prepared();
        app(BotManualCoinDispatchRecoveryService::class)->markSendMayHaveOccurred($attempt);
        $this->signedBinanceRead($attempt->client_order_id, 2);
        $service = app(BotManualCoinDispatchRecoveryService::class);
        $a = $service->observeSignedDemoOrder($attempt);
        $b = $service->observeSignedDemoOrder($attempt);
        $this->assertSame($a->id, $b->id);
        $this->assertSame(BotManualCoinOrderObservation::IDENTITY_OBSERVED, $a->classification);
        $this->assertSame($attempt->client_order_id, $a->client_order_id);
        $this->assertSame('signed_demo_order_lookup', $a->source);
        $this->assertSame(64, strlen($a->observation_digest));
        $this->assertSame(1, BotManualCoinOrderObservation::query()->count());
        $this->assertSame(BotManualCoinDispatchFence::STATUS_SEND_UNCERTAIN, $fence->fresh()->status);
        $this->assertSame(0, BotPosition::query()->count());
        $this->assertFalse(app(BotManualCoinCrossExchangeReconciliationService::class)::SUBMISSION_ENABLED);
    }

    public function test_observation_model_rejects_updates_and_deletes(): void
    {
        [, $attempt] = $this->prepared();
        $this->signedBinanceRead($attempt->client_order_id);
        $row = app(BotManualCoinDispatchRecoveryService::class)->observeSignedDemoOrder($attempt);
        try { $row->update(['classification' => BotManualCoinOrderObservation::UNRESOLVED]); $this->fail('Updated immutable evidence'); }
        catch (\LogicException $e) { $this->assertStringContainsString('cannot be updated', $e->getMessage()); }
        try { $row->delete(); $this->fail('Deleted immutable evidence'); }
        catch (\LogicException $e) { $this->assertStringContainsString('cannot be deleted', $e->getMessage()); }
        $this->assertSame(1, BotManualCoinOrderObservation::query()->count());
    }

    public function test_failed_lookup_does_not_prove_absence_or_restore_send_permission(): void
    {
        [, $attempt, $fence] = $this->prepared();
        app(BotManualCoinDispatchRecoveryService::class)->markSendMayHaveOccurred($attempt);
        $this->signedBinanceRead($attempt->client_order_id, 1, false);
        $row = app(BotManualCoinDispatchRecoveryService::class)->observeSignedDemoOrder($attempt);
        $this->assertSame(BotManualCoinOrderObservation::UNRESOLVED, $row->classification);
        $this->assertSame(BotManualCoinDispatchFence::STATUS_SEND_UNCERTAIN, $fence->fresh()->status);
        $this->assertSame(0, BotPosition::query()->count());
    }

    public function test_disabled_allocation_blocks_signed_lookup_before_adapter_resolution(): void
    {
        [, $attempt] = $this->prepared('bitget');
        $attempt->intent->allocation->update(['enabled' => false]);
        $this->noExchangeCalls();
        $this->expectException(ValidationException::class);
        app(BotManualCoinDispatchRecoveryService::class)->observeSignedDemoOrder($attempt);
    }

    public function test_driver_drift_blocks_signed_lookup_without_resolving_adapter(): void
    {
        [$account, $attempt] = $this->prepared('bybit');
        $account->exchange->update(['vendor' => 'okx', 'driver' => 'okx_futures']);
        $this->noExchangeCalls();
        $this->expectException(ValidationException::class);
        app(BotManualCoinDispatchRecoveryService::class)->observeSignedDemoOrder($attempt);
    }
}
