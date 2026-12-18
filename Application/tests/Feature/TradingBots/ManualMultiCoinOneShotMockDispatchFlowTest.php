<?php

namespace Tests\Feature\TradingBots;

use App\Models\BotExecutionTarget;
use App\Models\BotManualCoinDispatchFence;
use App\Models\BotManualCoinOrderObservation;
use App\Models\BotPosition;
use App\Services\Exchanges\ExchangeManager;
use App\Services\TradingBots\BotManualCoinDemoAttemptService;
use App\Services\TradingBots\BotManualCoinDispatchFenceService;
use App\Services\TradingBots\BotManualCoinOneShotMockDispatchFlow;
use App\Services\TradingBots\BotManualCoinTargetService;
use App\Services\TradingBots\BotManualCoinTradeIntentService;
use DomainException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Response;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use LogicException;
use Mockery;
use Psr\Http\Message\RequestInterface;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

final class ManualMultiCoinOneShotMockDispatchFlowTest extends TestCase
{
    use UsesMinimalTradingBotSchema;

    private const HOSTS = [
        'binance' => 'https://testnet.binancefuture.com',
        'bybit' => 'https://api-testnet.bybit.com',
        'bitget' => 'https://api.bitget.com',
        'okx' => 'https://openapi.okx.com',
        'kucoin' => 'https://api-sandbox-futures.kucoin.com',
    ];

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

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldNotReceive('forAccount');
        $this->app->instance(ExchangeManager::class, $manager);
    }

    private function prepared(string $venue = 'binance'): array
    {
        $owner = $this->createSubscribedUser();
        $exchange = $this->createExchange([
            'name' => ucfirst($venue).' Futures', 'vendor' => $venue,
            'driver' => $venue.'_futures', 'market_type' => 'futures',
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
        return [$account, $attempt, $fence];
    }

    private function worksheet($attempt, string $venue): array
    {
        return [
            'offline_preview_computable' => true,
            'exchange_evidence_verified' => false,
            'submission_enabled' => false,
            'attempt_id' => (int) $attempt->id,
            'account_id' => (int) $attempt->exchange_api_key_id,
            'symbol' => (string) $attempt->symbol,
            'client_order_id' => (string) $attempt->client_order_id,
            'order_side' => (string) $attempt->order_side,
            'reduce_only' => (bool) $attempt->reduce_only,
            'venue' => $venue,
            'base_quantity' => '0.002',
            'contract_quantity_for_audit' => match ($venue) {
                'okx' => '0.1', 'kucoin' => '2', default => null,
            },
            'evidence_digest' => str_repeat('c', 64),
        ];
    }

    private function rehearse($attempt, array $worksheet, MockHandler $mock, string $venue, ?string $url = null): array
    {
        return app(BotManualCoinOneShotMockDispatchFlow::class)->rehearse(
            $attempt, $worksheet, $mock, $url ?? self::HOSTS[$venue],
            'mock-key', 'mock-secret', 'mock-passphrase',
            '1700000000000', '2023-11-14T22:13:20.000Z'
        );
    }

    public function test_all_five_venues_commit_uncertain_before_single_mock_http_attempt(): void
    {
        foreach (array_keys(self::HOSTS) as $venue) {
            [, $attempt, $fence] = $this->prepared($venue);
            $calls = 0;
            $mock = new MockHandler([
                function (RequestInterface $request) use ($fence, &$calls): Response {
                    $calls++;
                    $this->assertSame('POST', $request->getMethod());
                    $this->assertSame(BotManualCoinDispatchFence::STATUS_SEND_UNCERTAIN, $fence->fresh()->status);
                    return new Response(200, [], '{"success":true,"secret":"not retained"}');
                },
                new Response(201),
            ]);
            $result = $this->rehearse($attempt, $this->worksheet($attempt, $venue), $mock, $venue);
            $this->assertSame(1, $calls);
            $this->assertSame(1, $mock->count(), 'One response must remain unused; no second POST allowed.');
            $this->assertSame('send_uncertain', $result['dispatch_state']);
            $this->assertSame('delivery_uncertain', $result['outcome']);
            $this->assertFalse($result['acknowledged']);
            $this->assertSame(200, $result['http_status']);
            $this->assertFalse($result['retry_allowed']);
            $this->assertFalse($result['submission_enabled']);
            $this->assertFalse($result['position_accounted']);
            $this->assertArrayNotHasKey('headers', $result);
            $this->assertArrayNotHasKey('body', $result);
            $this->assertSame('reserved_unsubmitted', $attempt->fresh()->status);
        }
        $this->assertSame(0, BotPosition::query()->count());
        $this->assertSame(0, BotManualCoinOrderObservation::query()->count());
    }

    public function test_transport_exception_never_retries_or_rearms_dispatch(): void
    {
        [, $attempt, $fence] = $this->prepared();
        $worksheet = $this->worksheet($attempt, 'binance');
        $mock = new MockHandler([new \RuntimeException('API_SECRET_must_not_escape'), new Response(200)]);
        $result = $this->rehearse($attempt, $worksheet, $mock, 'binance');
        $this->assertSame('delivery_uncertain', $result['outcome']);
        $this->assertNull($result['http_status']);
        $this->assertSame(1, $mock->count());
        $this->assertSame(BotManualCoinDispatchFence::STATUS_SEND_UNCERTAIN, $fence->fresh()->status);
        $this->expectException(ValidationException::class);
        try { $this->rehearse($attempt, $worksheet, $mock, 'binance'); }
        finally {
            $this->assertSame(1, $mock->count());
            $this->assertSame(0, BotPosition::query()->count());
        }
    }

    public function test_wrong_host_fails_before_fence_transition_and_http(): void
    {
        [, $attempt, $fence] = $this->prepared();
        $mock = new MockHandler([new Response(200)]);
        $this->expectException(DomainException::class);
        try {
            $this->rehearse($attempt, $this->worksheet($attempt, 'binance'), $mock, 'binance', 'https://fapi.binance.com');
        } finally {
            $this->assertSame(BotManualCoinDispatchFence::STATUS_PREPARED, $fence->fresh()->status);
            $this->assertSame(1, $mock->count());
        }
    }

    public function test_live_account_switch_fails_before_fence_transition_and_http(): void
    {
        [$account, $attempt, $fence] = $this->prepared('bybit');
        $account->update(['is_live' => true]);
        $mock = new MockHandler([new Response(200)]);
        $this->expectException(ValidationException::class);
        try { $this->rehearse($attempt, $this->worksheet($attempt, 'bybit'), $mock, 'bybit'); }
        finally {
            $this->assertSame(BotManualCoinDispatchFence::STATUS_PREPARED, $fence->fresh()->status);
            $this->assertSame(1, $mock->count());
        }
    }

    public function test_tampered_worksheet_fails_before_fence_transition_and_http(): void
    {
        [, $attempt, $fence] = $this->prepared('okx');
        $worksheet = $this->worksheet($attempt, 'okx');
        $worksheet['client_order_id'] = 'tampered';
        $mock = new MockHandler([new Response(200)]);
        $this->expectException(ValidationException::class);
        try { $this->rehearse($attempt, $worksheet, $mock, 'okx'); }
        finally {
            $this->assertSame(BotManualCoinDispatchFence::STATUS_PREPARED, $fence->fresh()->status);
            $this->assertSame(1, $mock->count());
        }
    }

    public function test_real_submission_entry_point_stays_blocked(): void
    {
        $this->expectException(LogicException::class);
        app(BotManualCoinOneShotMockDispatchFlow::class)->submit(new \App\Models\BotManualCoinExecutionAttempt());
    }
}
