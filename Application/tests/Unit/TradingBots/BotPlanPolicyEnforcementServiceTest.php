<?php

namespace Tests\Unit\TradingBots;

use App\Models\Bot;
use App\Models\BotPosition;
use App\Models\Subscription;
use App\Notifications\Subscriptions\BotPlanLimitsScheduledNotification;
use App\Services\TradingBots\BotPlanPolicyEnforcementService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

class BotPlanPolicyEnforcementServiceTest extends TestCase
{
    use UsesMinimalTradingBotSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bootMinimalTradingBotSchema();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_removing_bot_sharing_grandfathers_current_subscribers_until_period_end(): void
    {
        Notification::fake();
        $periodEnd = now()->addMonth();
        $user = $this->createSubscribedUser([], [
            'current_period_start_at' => now(),
            'current_period_end_at' => $periodEnd,
        ]);
        $plan = $user->subscription->plan;
        $plan->forceFill(['allow_bot_sharing' => false])->save();

        app(BotPlanPolicyEnforcementService::class)->scheduleForPlanPolicyChange(
            $plan,
            ['allow_bot_sharing' => true],
            ['allow_bot_sharing' => false]
        );

        $this->assertSame(
            $periodEnd->format('Y-m-d H:i:s'),
            $user->subscription->fresh()->bot_sharing_grandfathered_until->format('Y-m-d H:i:s')
        );
        Notification::assertSentTo($user, BotPlanLimitsScheduledNotification::class);
    }

    public function test_restoring_bot_sharing_clears_the_pending_removal(): void
    {
        $user = $this->createSubscribedUser([], [
            'bot_sharing_grandfathered_until' => now()->addMonth(),
        ]);
        $plan = $user->subscription->plan;
        $plan->forceFill(['allow_bot_sharing' => true])->save();

        app(BotPlanPolicyEnforcementService::class)->scheduleForPlanPolicyChange(
            $plan,
            ['allow_bot_sharing' => false],
            ['allow_bot_sharing' => true]
        );

        $this->assertNull($user->subscription->fresh()->bot_sharing_grandfathered_until);
    }

    public function test_enforcement_pauses_flat_bots_first_and_keeps_open_positions_running(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $this->createSymbol($exchange, 'ETHUSDT');
        $this->createSymbol($exchange, 'SOLUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);

        $openPositionBot = $this->createBot($user, $account, [
            'name' => 'Open Position Bot',
            'symbol' => 'BTCUSDT',
            'status' => 1,
        ]);
        BotPosition::query()->create([
            'bot_id' => $openPositionBot->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 50000,
            'price_exit' => null,
            'contracts' => 0.1,
            'pnl' => 0,
            'opening_data' => ['status' => 'open'],
            'closing_data' => null,
            'is_manual_close' => false,
            'close_source' => null,
        ]);

        $flatBotA = $this->createBot($user, $account, [
            'name' => 'Flat Bot A',
            'symbol' => 'ETHUSDT',
            'status' => 1,
        ]);
        $flatBotB = $this->createBot($user, $account, [
            'name' => 'Flat Bot B',
            'symbol' => 'SOLUSDT',
            'status' => 1,
        ]);

        $subscription = $user->subscription;
        $subscription->forceFill([
            'bot_limits_enforce_after' => now()->subMinute(),
            'bot_limits_enforced_at' => null,
        ])->save();

        $plan = $subscription->plan;
        $plan->forceFill(['max_active_bots' => 1])->save();

        app(BotPlanPolicyEnforcementService::class)->enforceForSubscription($subscription->fresh(['plan', 'user']));

        $this->assertSame(1, (int) $openPositionBot->fresh()->status);
        $this->assertSame(0, (int) $flatBotA->fresh()->status);
        $this->assertSame(0, (int) $flatBotB->fresh()->status);

        $freshSubscription = $subscription->fresh();
        $this->assertNotNull($freshSubscription->bot_limits_enforced_at);
        $this->assertNull($freshSubscription->bot_limits_blocked_due_to_open_positions_at);

        $this->assertSame(
            2,
            \App\Models\BotHistory::query()
                ->where('name', 'bot_auto_paused_plan_enforcement')
                ->count()
        );
    }

    public function test_enforcement_pauses_flat_bot_on_disallowed_exchange(): void
    {
        $allowedExchange = $this->createExchange([
            'name' => 'Binance Futures',
            'description' => 'Binance USD-M Futures',
        ]);
        $blockedExchange = $this->createExchange([
            'name' => 'Bybit Futures',
            'description' => 'Bybit USDT Perpetual',
            'driver' => 'bybit_futures',
            'vendor' => 'bybit',
            'market_type' => 'futures',
        ]);
        $this->createSymbol($allowedExchange, 'BTCUSDT');
        $this->createSymbol($blockedExchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $allowedAccount = $this->createExchangeApiKey($user, $allowedExchange);
        $blockedAccount = $this->createExchangeApiKey($user, $blockedExchange);

        $allowedBot = $this->createBot($user, $allowedAccount, [
            'name' => 'Allowed Bot',
            'symbol' => 'BTCUSDT',
            'status' => 1,
        ]);
        $blockedBot = $this->createBot($user, $blockedAccount, [
            'name' => 'Blocked Bot',
            'symbol' => 'BTCUSDT',
            'status' => 1,
        ]);

        $subscription = $user->subscription;
        $subscription->forceFill([
            'bot_limits_enforce_after' => now()->subMinute(),
            'bot_limits_enforced_at' => null,
        ])->save();

        $plan = $subscription->plan;
        $plan->forceFill([
            'max_active_bots' => 0,
            'allowed_exchange_ids' => [(int) $allowedExchange->id],
        ])->save();

        app(BotPlanPolicyEnforcementService::class)->enforceForSubscription($subscription->fresh(['plan', 'user']));

        $this->assertSame(1, (int) $allowedBot->fresh()->status);
        $this->assertSame(0, (int) $blockedBot->fresh()->status);

        $freshSubscription = $subscription->fresh();
        $this->assertNotNull($freshSubscription->bot_limits_enforced_at);
        $this->assertNull($freshSubscription->bot_limits_blocked_due_to_open_positions_at);
    }

    public function test_enforcement_marks_subscription_blocked_when_open_positions_keep_user_over_limit(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $this->createSymbol($exchange, 'ETHUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);

        $openBotA = $this->createBot($user, $account, [
            'name' => 'Open Bot A',
            'symbol' => 'BTCUSDT',
            'status' => 1,
        ]);
        $openBotB = $this->createBot($user, $account, [
            'name' => 'Open Bot B',
            'symbol' => 'ETHUSDT',
            'status' => 1,
        ]);

        foreach ([$openBotA, $openBotB] as $bot) {
            BotPosition::query()->create([
                'bot_id' => $bot->id,
                'side' => 'buy',
                'type' => 'long',
                'price_entry' => 50000,
                'price_exit' => null,
                'contracts' => 0.1,
                'pnl' => 0,
                'opening_data' => ['status' => 'open'],
                'closing_data' => null,
                'is_manual_close' => false,
                'close_source' => null,
            ]);
        }

        $subscription = $user->subscription;
        $subscription->forceFill([
            'bot_limits_enforce_after' => now()->subMinute(),
            'bot_limits_enforced_at' => null,
        ])->save();

        $plan = $subscription->plan;
        $plan->forceFill(['max_active_bots' => 1])->save();

        app(BotPlanPolicyEnforcementService::class)->enforceForSubscription($subscription->fresh(['plan', 'user']));

        $this->assertSame(1, (int) $openBotA->fresh()->status);
        $this->assertSame(1, (int) $openBotB->fresh()->status);
        $this->assertNotNull($subscription->fresh()->bot_limits_blocked_due_to_open_positions_at);
    }
}
