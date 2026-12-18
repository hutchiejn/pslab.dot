<?php

namespace Tests\Unit\TradingBots;

use App\Models\Bot;
use App\Services\Exchanges\ExchangeSettingsService;
use App\Services\StripeBillingService;
use App\Services\TradingBots\BotPlanAccessService;
use App\Services\TradingBots\BotPlanPolicyEnforcementService;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Mockery;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

class BotPlanAccessServiceTest extends TestCase
{
    use UsesMinimalTradingBotSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bootMinimalTradingBotSchema();
        $this->bootAdminNotificationsTable();
    }

    protected function tearDown(): void
    {
        Mockery::close();
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_active_subscription_auto_enforces_due_limits_and_pauses_excess_flat_bots(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $this->createSymbol($exchange, 'ETHUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);

        $firstBot = $this->createBot($user, $account, [
            'name' => 'First Active Bot',
            'symbol' => 'BTCUSDT',
            'status' => 1,
        ]);
        $secondBot = $this->createBot($user, $account, [
            'name' => 'Second Active Bot',
            'symbol' => 'ETHUSDT',
            'status' => 1,
        ]);

        $subscription = $user->subscription;
        $subscription->plan->forceFill(['max_active_bots' => 1])->save();
        $subscription->forceFill([
            'bot_limits_enforce_after' => null,
            'bot_limits_enforced_at' => null,
            'bot_limits_blocked_due_to_open_positions_at' => null,
        ])->save();

        $resolved = app(BotPlanAccessService::class)->activeSubscriptionForUser($user->fresh());

        $this->assertNotNull($resolved);
        $this->assertSame(1, (int) $firstBot->fresh()->status);
        $this->assertSame(0, (int) $secondBot->fresh()->status);
        $this->assertNotNull($resolved->fresh()->bot_limits_enforced_at);
    }

    public function test_active_subscription_does_not_enforce_while_grace_period_is_active(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $this->createSymbol($exchange, 'ETHUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);

        $firstBot = $this->createBot($user, $account, [
            'name' => 'First Active Bot',
            'symbol' => 'BTCUSDT',
            'status' => 1,
        ]);
        $secondBot = $this->createBot($user, $account, [
            'name' => 'Second Active Bot',
            'symbol' => 'ETHUSDT',
            'status' => 1,
        ]);

        $subscription = $user->subscription;
        $subscription->plan->forceFill(['max_active_bots' => 1])->save();
        $subscription->forceFill([
            'bot_limits_enforce_after' => now()->addDay(),
            'bot_limits_enforced_at' => null,
            'bot_limits_blocked_due_to_open_positions_at' => null,
        ])->save();

        $resolved = app(BotPlanAccessService::class)->activeSubscriptionForUser($user->fresh());

        $this->assertNotNull($resolved);
        $this->assertSame(1, (int) $firstBot->fresh()->status);
        $this->assertSame(1, (int) $secondBot->fresh()->status);
        $this->assertNull($resolved->fresh()->bot_limits_enforced_at);
    }

    public function test_bot_sharing_remains_available_until_the_current_billing_period_ends(): void
    {
        $periodEnd = now()->addMonth();
        $user = $this->createSubscribedUser([], [
            'current_period_start_at' => now(),
            'current_period_end_at' => $periodEnd,
            'bot_sharing_grandfathered_until' => $periodEnd,
        ]);
        $user->subscription->plan->forceFill(['allow_bot_sharing' => false])->save();

        $service = app(BotPlanAccessService::class);

        $this->assertTrue($service->allowsBotSharingForUser($user->fresh()));

        Carbon::setTestNow($periodEnd);

        $this->assertFalse($service->allowsBotSharingForUser($user->fresh()));
    }

    public function test_resume_limit_is_enforced_after_test_clock_enforcement_even_when_real_due_date_is_future(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $this->createSymbol($exchange, 'ETHUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);

        $this->createBot($user, $account, [
            'name' => 'Active Bot',
            'symbol' => 'BTCUSDT',
            'status' => 1,
        ]);
        $this->createBot($user, $account, [
            'name' => 'Paused Bot',
            'symbol' => 'ETHUSDT',
            'status' => 0,
        ]);

        $subscription = $user->subscription;
        $subscription->plan->forceFill(['max_active_bots' => 1])->save();
        $subscription->forceFill([
            'bot_limits_enforce_after' => now()->addMonth(),
            'bot_limits_enforced_at' => now(),
            'bot_limits_blocked_due_to_open_positions_at' => null,
        ])->save();

        $this->expectException(ValidationException::class);

        app(BotPlanAccessService::class)->assertCanRunAdditionalBot($user->fresh());
    }

    public function test_active_subscription_self_heals_when_stripe_period_start_has_crossed_enforcement_date(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $this->createSymbol($exchange, 'ETHUSDT');
        $periodBoundary = now()->addMonth();
        $user = $this->createSubscribedUser([], [
            'current_period_start_at' => $periodBoundary,
            'current_period_end_at' => $periodBoundary->copy()->addMonth(),
            'bot_limits_enforce_after' => $periodBoundary,
            'bot_limits_enforced_at' => null,
            'bot_limits_blocked_due_to_open_positions_at' => null,
        ]);
        $account = $this->createExchangeApiKey($user, $exchange);

        $this->createBot($user, $account, [
            'name' => 'First Active Bot',
            'symbol' => 'BTCUSDT',
            'status' => 1,
            'created_at' => now()->subMinute(),
            'updated_at' => now()->subMinute(),
        ]);
        $this->createBot($user, $account, [
            'name' => 'Second Active Bot',
            'symbol' => 'ETHUSDT',
            'status' => 1,
        ]);

        $subscription = $user->subscription;
        $subscription->plan->forceFill(['max_active_bots' => 1])->save();

        $resolved = app(BotPlanAccessService::class)->activeSubscriptionForUser($user->fresh());

        $this->assertNotNull($resolved);
        $this->assertSame(1, Bot::query()->where('user_id', $user->id)->where('status', 1)->count());
        $this->assertNotNull($resolved->fresh()->bot_limits_enforced_at);
    }

    public function test_active_subscription_refreshes_stripe_state_when_pending_enforcement_exists(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $this->createSymbol($exchange, 'ETHUSDT');
        $periodBoundary = now()->addMonth();
        $user = $this->createSubscribedUser([], [
            'stripe_subscription_id' => 'sub_pending_refresh_' . uniqid(),
            'stripe_status' => 'active',
            'current_period_start_at' => now(),
            'current_period_end_at' => $periodBoundary,
            'bot_limits_enforce_after' => $periodBoundary,
            'bot_limits_enforced_at' => null,
            'bot_limits_blocked_due_to_open_positions_at' => null,
        ]);
        $subscription = $user->subscription;
        $subscription->plan->forceFill([
            'max_active_bots' => 1,
            'stripe_price_id' => 'price_refresh_' . uniqid(),
        ])->save();
        $account = $this->createExchangeApiKey($user, $exchange);

        $this->createBot($user, $account, [
            'name' => 'First Active Bot',
            'symbol' => 'BTCUSDT',
            'status' => 1,
            'created_at' => now()->subMinute(),
            'updated_at' => now()->subMinute(),
        ]);
        $this->createBot($user, $account, [
            'name' => 'Second Active Bot',
            'symbol' => 'ETHUSDT',
            'status' => 1,
        ]);

        $stripeBillingService = Mockery::mock(StripeBillingService::class);
        $stripeBillingService->shouldReceive('refreshLocalSubscriptionState')
            ->once()
            ->with(Mockery::type(\App\Models\Subscription::class), true)
            ->andReturnUsing(function ($subscription) use ($periodBoundary) {
                $subscription->forceFill([
                    'current_period_start_at' => $periodBoundary,
                    'current_period_end_at' => $periodBoundary->copy()->addMonth(),
                ])->save();

                return $subscription->fresh(['plan', 'user']);
            });
        $this->app->instance(StripeBillingService::class, $stripeBillingService);

        $resolved = app(BotPlanAccessService::class)->activeSubscriptionForUser($user->fresh());

        $this->assertNotNull($resolved);
        $this->assertSame(1, Bot::query()->where('user_id', $user->id)->where('status', 1)->count());
        $this->assertNotNull($resolved->fresh()->bot_limits_enforced_at);
    }

    public function test_active_subscription_read_only_lookup_skips_refresh_and_enforcement(): void
    {
        $user = $this->createSubscribedUser([], [
            'stripe_subscription_id' => 'sub_read_only_' . uniqid(),
            'stripe_status' => 'active',
            'current_period_start_at' => now()->subMonth(),
            'current_period_end_at' => now()->addMonth(),
            'bot_limits_enforce_after' => now()->subMinute(),
            'bot_limits_enforced_at' => null,
            'bot_limits_blocked_due_to_open_positions_at' => now()->subHour(),
        ]);
        $subscription = $user->subscription;
        $originalEnforceAfter = $subscription->bot_limits_enforce_after;
        $originalBlockedAt = $subscription->bot_limits_blocked_due_to_open_positions_at;

        $stripeBillingService = Mockery::mock(StripeBillingService::class);
        $stripeBillingService->shouldNotReceive('refreshLocalSubscriptionState');
        $this->app->instance(StripeBillingService::class, $stripeBillingService);

        $policyEnforcement = Mockery::mock(BotPlanPolicyEnforcementService::class);
        $policyEnforcement->shouldNotReceive('enforceForSubscription');
        $this->app->instance(BotPlanPolicyEnforcementService::class, $policyEnforcement);

        $resolved = app(BotPlanAccessService::class)
            ->activeSubscriptionForUser($user->fresh(), false);

        $this->assertNotNull($resolved);
        $this->assertSame((int) $subscription->plan_id, (int) $resolved->plan_id);

        $subscription->refresh();
        $this->assertTrue($subscription->bot_limits_enforce_after->equalTo($originalEnforceAfter));
        $this->assertNull($subscription->bot_limits_enforced_at);
        $this->assertTrue($subscription->bot_limits_blocked_due_to_open_positions_at->equalTo($originalBlockedAt));
    }

    public function test_stripe_sync_enforces_scheduled_limits_using_subscription_period_start_when_clock_is_ahead(): void
    {
        Carbon::setTestNow('2026-05-15 08:00:00');

        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $this->createSymbol($exchange, 'ETHUSDT');
        $periodBoundary = now()->addMonth();
        $user = $this->createSubscribedUser([], [
            'stripe_subscription_id' => 'sub_clock_' . uniqid(),
            'stripe_status' => 'active',
            'current_period_start_at' => now(),
            'current_period_end_at' => $periodBoundary,
            'bot_limits_enforce_after' => $periodBoundary,
            'bot_limits_enforced_at' => null,
            'bot_limits_blocked_due_to_open_positions_at' => null,
        ]);
        $subscription = $user->subscription;
        $subscription->plan->forceFill([
            'max_active_bots' => 1,
            'stripe_price_id' => 'price_standard_' . uniqid(),
        ])->save();
        $account = $this->createExchangeApiKey($user, $exchange);

        $this->createBot($user, $account, [
            'name' => 'First Active Bot',
            'symbol' => 'BTCUSDT',
            'status' => 1,
            'created_at' => now()->subMinute(),
            'updated_at' => now()->subMinute(),
        ]);
        $this->createBot($user, $account, [
            'name' => 'Second Active Bot',
            'symbol' => 'ETHUSDT',
            'status' => 1,
        ]);

        app(StripeBillingService::class)->syncLocalSubscription((object) [
            'id' => $subscription->stripe_subscription_id,
            'status' => 'active',
            'current_period_start' => $periodBoundary->timestamp,
            'current_period_end' => $periodBoundary->copy()->addMonth()->timestamp,
            'cancel_at_period_end' => false,
            'cancel_at' => null,
            'canceled_at' => null,
            'ended_at' => null,
            'latest_invoice' => 'in_' . uniqid(),
            'default_payment_method' => 'pm_' . uniqid(),
            'items' => (object) [
                'data' => [[
                    'id' => 'si_' . uniqid(),
                    'price' => [
                        'id' => $subscription->plan->stripe_price_id,
                    ],
                ]],
            ],
            'metadata' => [
                'user_id' => (string) $user->id,
                'plan_id' => (string) $subscription->plan_id,
            ],
        ], $user->id);

        $this->assertSame(1, Bot::query()->where('user_id', $user->id)->where('status', 1)->count());
        $this->assertNotNull($subscription->fresh()->bot_limits_enforced_at);
    }

    public function test_dev_stage_invited_exchange_is_allowed_even_if_plan_excludes_it(): void
    {
        $primaryExchange = $this->createExchange([
            'name' => 'Binance Futures',
            'driver' => 'binance_futures',
            'vendor' => 'binance',
            'market_type' => 'futures',
        ]);
        $devExchange = $this->createExchange([
            'name' => 'Bybit Futures',
            'driver' => 'bybit_futures',
            'vendor' => 'bybit',
            'market_type' => 'futures',
        ]);
        $user = $this->createSubscribedUser();

        $subscription = $user->subscription->fresh('plan');
        $subscription->plan->forceFill([
            'allowed_exchange_ids' => [$primaryExchange->id],
        ])->save();

        app(ExchangeSettingsService::class)->update($devExchange, [
            'development_stage_enabled' => true,
            'development_stage_user_ids' => [$user->id],
        ]);

        $service = app(BotPlanAccessService::class);
        $allowedExchangeIds = $service->allowedExchangeIdsForUser($user->fresh());

        $this->assertContains((int) $primaryExchange->id, $allowedExchangeIds);
        $this->assertContains((int) $devExchange->id, $allowedExchangeIds);
        $this->assertTrue($service->allowsExchangeForUser($user->fresh(), (int) $devExchange->id));
    }

    public function test_assert_exchange_allowed_accepts_dev_stage_invited_account_when_plan_excludes_exchange(): void
    {
        $planExchange = $this->createExchange([
            'name' => 'Binance Futures',
            'driver' => 'binance_futures',
            'vendor' => 'binance',
            'market_type' => 'futures',
        ]);
        $devExchange = $this->createExchange([
            'name' => 'KuCoin Futures',
            'driver' => 'kucoin_futures',
            'vendor' => 'kucoin',
            'market_type' => 'futures',
        ]);
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $devExchange);

        $subscription = $user->subscription->fresh('plan');
        $subscription->plan->forceFill([
            'allowed_exchange_ids' => [$planExchange->id],
        ])->save();

        app(ExchangeSettingsService::class)->update($devExchange, [
            'development_stage_enabled' => true,
            'development_stage_user_ids' => [$user->id],
        ]);

        $service = app(BotPlanAccessService::class);
        $service->assertExchangeAllowed($user->fresh(), $account->fresh());
        $this->assertTrue($service->allowsExchangeForUser($user->fresh(), (int) $devExchange->id));
    }

    protected function bootAdminNotificationsTable(): void
    {
        Schema::dropIfExists('admin_notifications');

        Schema::create('admin_notifications', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('title')->nullable();
            $table->string('image')->nullable();
            $table->string('link')->nullable();
            $table->boolean('status')->default(false);
            $table->timestamps();
        });
    }
}
