<?php

namespace Tests\Unit\Services;

use App\Models\PaymentGateway;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\StripeBillingService;
use App\Services\StripeTrustedUrlService;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Mockery;
use Tests\Concerns\UsesMinimalBillingSchema;
use Tests\TestCase;

class StripeBillingLifecycleSyncTest extends TestCase
{
    use UsesMinimalBillingSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootMinimalBillingSchema();
        $this->bootAdminNotificationsTable();
    }

    protected function tearDown(): void
    {
        Mockery::close();
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_is_cancel_scheduled_requires_an_active_local_subscription(): void
    {
        $subscription = $this->createStripeSubscription([
            'status' => Subscription::STATUS_CANCELLED,
            'cancel_at_period_end' => true,
            'ended_at' => now(),
        ]);

        $this->assertFalse($subscription->isCancelScheduled());
    }

    public function test_trial_grants_access_and_updates_to_the_paid_period_after_conversion(): void
    {
        $subscription = $this->createStripeSubscription();
        $service = Mockery::mock(StripeBillingService::class, [app(StripeTrustedUrlService::class)])
            ->makePartial()->shouldAllowMockingProtectedMethods();
        $trialEnd = now()->addDays(7);
        $payload = [
            'id' => $subscription->stripe_subscription_id,
            'status' => 'trialing',
            'trial_end' => $trialEnd->timestamp,
            'items' => ['data' => [[
                'price' => ['id' => $subscription->plan->stripe_price_id],
            ]]],
            'metadata' => [
                'user_id' => (string) $subscription->user_id,
                'plan_id' => (string) $subscription->plan_id,
            ],
        ];

        $trial = $service->syncLocalSubscription($payload);

        $this->assertTrue($trial->isActive());
        $this->assertSame('trialing', $trial->stripe_status);
        $this->assertSame($trialEnd->timestamp, $trial->getEffectiveAccessEndDate()->timestamp);
        $display = app(\App\Services\AccountSubscriptionDisplayService::class)->build($trial, $trial->plan);
        $this->assertSame('Trial ends', $display['date_label']);

        $periodEnd = $trialEnd->copy()->addMonth();
        $payload['status'] = 'active';
        $payload['items']['data'][0]['current_period_start'] = $trialEnd->timestamp;
        $payload['items']['data'][0]['current_period_end'] = $periodEnd->timestamp;
        $service->shouldReceive('retrieveStripeSubscription')->once()->with($trial->stripe_subscription_id)->andReturn($payload);
        $account = (new \App\Services\AccountSubscriptionDisplayService($service))->buildForUser($trial->user);
        $paid = $account['subscription'];

        $this->assertTrue(now()->lt($trialEnd));
        $this->assertSame($trial->id, $paid->id);
        $this->assertTrue($paid->isActive());
        $this->assertSame('active', $paid->stripe_status);
        $this->assertSame($periodEnd->timestamp, $paid->getEffectiveAccessEndDate()->timestamp);
        $this->assertSame('Next bill date', $account['display']['date_label']);
    }

    public function test_trial_cancelled_at_period_end_expires_with_a_trial_notice(): void
    {
        $subscription = $this->createStripeSubscription(['stripe_status' => 'trialing']);
        $service = Mockery::mock(StripeBillingService::class, [app(StripeTrustedUrlService::class)])
            ->makePartial()->shouldAllowMockingProtectedMethods();
        $service->shouldReceive('getGateway')->andReturn(new PaymentGateway(['credentials' => ['secret_key' => 'sk_test_fixture']]));
        $display = app(\App\Services\AccountSubscriptionDisplayService::class);
        $trialEnd = now()->addDays(7);
        $payload = [
            'id' => $subscription->stripe_subscription_id,
            'status' => 'trialing',
            'trial_end' => $trialEnd->timestamp,
            'cancel_at_period_end' => true,
            'metadata' => ['user_id' => (string) $subscription->user_id, 'plan_id' => (string) $subscription->plan_id],
        ];

        $service->shouldReceive('updateStripeSubscription')->once()
            ->with($subscription->stripe_subscription_id, ['cancel_at_period_end' => true])->andReturn($payload);
        $scheduled = $service->cancelSubscriptionAtPeriodEnd($subscription);
        $this->assertTrue($scheduled->isActive());
        $this->assertTrue($scheduled->isCancelScheduled());
        $this->assertSame($trialEnd->timestamp, $scheduled->getEffectiveAccessEndDate()->timestamp);
        $this->assertSame('Trial ends', $display->build($scheduled, $scheduled->plan)['date_label']);

        $service->handleSubscriptionDeleted(array_replace($payload, ['status' => 'canceled', 'ended_at' => $trialEnd->timestamp]));
        $ended = $subscription->fresh('plan');
        $this->assertTrue($ended->isExpired());
        $this->assertFalse($ended->isActive());
        $this->assertSame($trialEnd->timestamp, $ended->expired_at->timestamp);
        $state = $display->build($ended, $ended->plan);
        $this->assertSame('Trial expired', $state['headline']);
        $this->assertSame(route('pricing'), $state['action']['url']);
    }

    public function test_refresh_local_subscription_state_reconciles_cancel_scheduled_subscriptions(): void
    {
        Carbon::setTestNow('2026-04-02 05:00:00');

        $subscription = $this->createStripeSubscription([
            'status' => Subscription::STATUS_ACTIVE,
            'stripe_status' => 'active',
            'cancel_at_period_end' => true,
            'current_period_end_at' => now()->subHour(),
        ]);

        $service = Mockery::mock(StripeBillingService::class, [app(StripeTrustedUrlService::class)])
            ->makePartial()
            ->shouldAllowMockingProtectedMethods();

        $service->shouldReceive('retrieveStripeSubscription')
            ->once()
            ->with($subscription->stripe_subscription_id)
            ->andReturn((object) [
                'id' => $subscription->stripe_subscription_id,
                'status' => 'canceled',
            ]);

        $service->shouldReceive('syncLocalSubscription')
            ->once()
            ->andReturnUsing(function () use ($subscription) {
                $subscription->forceFill([
                    'status' => Subscription::STATUS_CANCELLED,
                    'stripe_status' => 'canceled',
                    'ended_at' => now(),
                ])->save();

                return $subscription->fresh();
            });

        $refreshed = $service->refreshLocalSubscriptionState($subscription);

        $this->assertSame(Subscription::STATUS_CANCELLED, $refreshed->status);
        $this->assertSame('canceled', $refreshed->stripe_status);
        $this->assertFalse($refreshed->isCancelScheduled());
        $this->assertFalse($refreshed->isActive());
    }

    public function test_sync_local_subscription_marks_canceled_stripe_subscriptions_as_expired(): void
    {
        Carbon::setTestNow('2026-04-08 05:00:00');

        $subscription = $this->createStripeSubscription([
            'status' => Subscription::STATUS_ACTIVE,
            'stripe_status' => 'active',
            'expired_at' => null,
            'expired_reason' => null,
            'ended_at' => null,
        ]);

        $service = new StripeBillingService(app(StripeTrustedUrlService::class));

        $endedAt = now()->subMinute();
        $synced = $service->syncLocalSubscription((object) [
            'id' => $subscription->stripe_subscription_id,
            'status' => 'canceled',
            'current_period_start' => optional($subscription->current_period_start_at)->timestamp,
            'current_period_end' => optional($subscription->current_period_end_at ?? $subscription->expiry_at)->timestamp,
            'cancel_at_period_end' => false,
            'cancel_at' => null,
            'canceled_at' => $endedAt->timestamp,
            'ended_at' => $endedAt->timestamp,
            'trial_end' => $endedAt->copy()->subMonth()->timestamp,
            'latest_invoice' => $subscription->latest_invoice_id ?: 'in_' . uniqid(),
            'default_payment_method' => $subscription->default_payment_method_id ?: 'pm_' . uniqid(),
            'items' => (object) [
                'data' => [[
                    'id' => $subscription->stripe_subscription_item_id ?: 'si_' . uniqid(),
                    'price' => [
                        'id' => $subscription->plan->stripe_price_id,
                    ],
                ]],
            ],
            'metadata' => [
                'user_id' => (string) $subscription->user_id,
                'plan_id' => (string) $subscription->plan_id,
            ],
        ], $subscription->user_id);

        $this->assertSame(Subscription::STATUS_CANCELLED, $synced->status);
        $this->assertSame('canceled', $synced->stripe_status);
        $this->assertNotNull($synced->expired_at);
        $this->assertSame(Subscription::EXPIRED_REASON_STRIPE_CANCELED, $synced->expired_reason);
        $this->assertTrue($synced->isExpired());
    }

    public function test_sync_local_subscription_reuses_the_existing_user_row_for_a_new_stripe_subscription(): void
    {
        $subscription = $this->createStripeSubscription([
            'status' => Subscription::STATUS_CANCELLED,
            'stripe_status' => 'canceled',
            'expired_at' => now()->subMinute(),
            'ended_at' => now()->subMinute(),
        ]);

        $service = new StripeBillingService(app(StripeTrustedUrlService::class));

        $synced = $service->syncLocalSubscription((object) [
            'id' => 'sub_restarted_' . uniqid(),
            'status' => 'active',
            'current_period_start' => now()->timestamp,
            'current_period_end' => now()->addDay()->timestamp,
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
                'user_id' => (string) $subscription->user_id,
                'plan_id' => (string) $subscription->plan_id,
            ],
        ], $subscription->user_id);

        $this->assertSame($subscription->id, $synced->id);
        $this->assertSame(1, Subscription::count());
        $this->assertSame(Subscription::STATUS_ACTIVE, $synced->status);
        $this->assertSame('active', $synced->stripe_status);
        $this->assertSame($subscription->plan_id, $synced->plan_id);
        $this->assertStringStartsWith('sub_restarted_', $synced->stripe_subscription_id);
    }

    public function test_sync_local_subscription_keeps_lifecycle_reminder_flags_when_the_billing_window_is_unchanged(): void
    {
        Carbon::setTestNow('2026-04-06 12:00:00');

        $currentPeriodEnd = now()->addDay()->setSecond(0);
        $subscription = $this->createStripeSubscription([
            'about_to_expire_reminder' => true,
            'expired_reminder' => true,
            'cancel_at_period_end' => true,
            'current_period_end_at' => $currentPeriodEnd,
            'expiry_at' => $currentPeriodEnd,
        ]);

        $service = new StripeBillingService(app(StripeTrustedUrlService::class));

        $synced = $service->syncLocalSubscription((object) [
            'id' => $subscription->stripe_subscription_id,
            'status' => 'active',
            'current_period_start' => optional($subscription->current_period_start_at)->timestamp,
            'current_period_end' => $currentPeriodEnd->timestamp,
            'cancel_at_period_end' => true,
            'cancel_at' => optional($subscription->cancel_at)->timestamp,
            'canceled_at' => optional($subscription->canceled_at)->timestamp,
            'ended_at' => optional($subscription->ended_at)->timestamp,
            'latest_invoice' => $subscription->latest_invoice_id ?: 'in_' . uniqid(),
            'default_payment_method' => $subscription->default_payment_method_id ?: 'pm_' . uniqid(),
            'items' => (object) [
                'data' => [[
                    'id' => $subscription->stripe_subscription_item_id ?: 'si_' . uniqid(),
                    'price' => [
                        'id' => $subscription->plan->stripe_price_id,
                    ],
                ]],
            ],
            'metadata' => [
                'user_id' => (string) $subscription->user_id,
                'plan_id' => (string) $subscription->plan_id,
            ],
        ], $subscription->user_id);

        $this->assertSame(1, (int) $synced->about_to_expire_reminder);
        $this->assertSame(1, (int) $synced->expired_reminder);
    }

    public function test_sync_local_subscription_resets_lifecycle_reminder_flags_when_the_billing_window_changes(): void
    {
        Carbon::setTestNow('2026-04-06 12:00:00');

        $currentPeriodEnd = now()->addDay()->setSecond(0);
        $nextPeriodEnd = now()->addDays(31)->setSecond(0);
        $subscription = $this->createStripeSubscription([
            'about_to_expire_reminder' => true,
            'expired_reminder' => true,
            'cancel_at_period_end' => true,
            'current_period_end_at' => $currentPeriodEnd,
            'expiry_at' => $currentPeriodEnd,
        ]);

        $service = new StripeBillingService(app(StripeTrustedUrlService::class));

        $synced = $service->syncLocalSubscription((object) [
            'id' => $subscription->stripe_subscription_id,
            'status' => 'active',
            'current_period_start' => now()->timestamp,
            'current_period_end' => $nextPeriodEnd->timestamp,
            'cancel_at_period_end' => false,
            'cancel_at' => null,
            'canceled_at' => null,
            'ended_at' => null,
            'latest_invoice' => $subscription->latest_invoice_id ?: 'in_' . uniqid(),
            'default_payment_method' => $subscription->default_payment_method_id ?: 'pm_' . uniqid(),
            'items' => (object) [
                'data' => [[
                    'id' => $subscription->stripe_subscription_item_id ?: 'si_' . uniqid(),
                    'price' => [
                        'id' => $subscription->plan->stripe_price_id,
                    ],
                ]],
            ],
            'metadata' => [
                'user_id' => (string) $subscription->user_id,
                'plan_id' => (string) $subscription->plan_id,
            ],
        ], $subscription->user_id);

        $this->assertSame(0, (int) $synced->about_to_expire_reminder);
        $this->assertSame(0, (int) $synced->expired_reminder);
        $this->assertFalse((bool) $synced->cancel_at_period_end);
        $this->assertTrue($synced->current_period_end_at->equalTo($nextPeriodEnd));
    }

    public function test_sync_local_subscription_uses_invoice_line_price_when_subscription_price_is_stale(): void
    {
        $subscription = $this->createStripeSubscription();
        $upgradedPlan = Plan::factory()->create([
            'price' => 79,
            'stripe_price_id' => 'price_upgraded_' . uniqid(),
        ]);

        $service = new StripeBillingService(app(StripeTrustedUrlService::class));
        $invoice = \Stripe\Invoice::constructFrom([
            'id' => 'in_' . uniqid(),
            'lines' => [
                'data' => [[
                    'price' => [
                        'id' => $upgradedPlan->stripe_price_id,
                    ],
                ]],
            ],
        ]);

        $synced = $service->syncLocalSubscription((object) [
            'id' => $subscription->stripe_subscription_id,
            'status' => 'active',
            'current_period_start' => now()->timestamp,
            'current_period_end' => now()->addDay()->timestamp,
            'cancel_at_period_end' => false,
            'cancel_at' => null,
            'canceled_at' => null,
            'ended_at' => null,
            'latest_invoice' => data_get($invoice, 'id'),
            'default_payment_method' => $subscription->default_payment_method_id ?: 'pm_' . uniqid(),
            'items' => (object) [
                'data' => [[
                    'id' => $subscription->stripe_subscription_item_id ?: 'si_' . uniqid(),
                    'price' => [
                        'id' => $subscription->plan->stripe_price_id,
                    ],
                ]],
            ],
            'metadata' => [
                'user_id' => (string) $subscription->user_id,
                'plan_id' => (string) $subscription->plan_id,
            ],
        ], $subscription->user_id, $invoice);

        $this->assertSame($upgradedPlan->id, $synced->plan_id);
        $this->assertSame($upgradedPlan->stripe_price_id, $synced->stripe_price_id);
    }

    public function test_sync_local_subscription_resets_bot_enforcement_flags_when_plan_changes(): void
    {
        $subscription = $this->createStripeSubscription([
            'bot_limits_enforce_after' => now()->addDay(),
            'bot_limits_enforced_at' => now()->subHour(),
            'bot_limits_blocked_due_to_open_positions_at' => now()->subMinutes(30),
        ]);
        $upgradedPlan = Plan::factory()->create([
            'price' => 99,
            'stripe_price_id' => 'price_plan_change_' . uniqid(),
        ]);

        $service = new StripeBillingService(app(StripeTrustedUrlService::class));

        $synced = $service->syncLocalSubscription((object) [
            'id' => $subscription->stripe_subscription_id,
            'status' => 'active',
            'current_period_start' => now()->timestamp,
            'current_period_end' => now()->addDay()->timestamp,
            'cancel_at_period_end' => false,
            'cancel_at' => null,
            'canceled_at' => null,
            'ended_at' => null,
            'latest_invoice' => 'in_' . uniqid(),
            'default_payment_method' => $subscription->default_payment_method_id ?: 'pm_' . uniqid(),
            'items' => (object) [
                'data' => [[
                    'id' => $subscription->stripe_subscription_item_id ?: 'si_' . uniqid(),
                    'price' => [
                        'id' => $upgradedPlan->stripe_price_id,
                    ],
                ]],
            ],
            'metadata' => [
                'user_id' => (string) $subscription->user_id,
                'plan_id' => (string) $upgradedPlan->id,
            ],
        ], $subscription->user_id);

        $this->assertSame($upgradedPlan->id, $synced->plan_id);
        $this->assertNull($synced->bot_limits_enforce_after);
        $this->assertNull($synced->bot_limits_enforced_at);
        $this->assertNull($synced->bot_limits_blocked_due_to_open_positions_at);
    }

    public function test_sync_local_subscription_prefers_exact_stripe_subscription_record_over_old_user_subscription(): void
    {
        $user = User::factory()->create([
            'stripe_customer_id' => 'cus_' . uniqid(),
        ]);

        $oldPlan = Plan::factory()->create([
            'price' => 19,
            'stripe_price_id' => 'price_old_' . uniqid(),
        ]);

        $newPlan = Plan::factory()->create([
            'price' => 59,
            'stripe_price_id' => 'price_new_' . uniqid(),
        ]);

        $oldSubscription = Subscription::withoutEvents(function () use ($user, $oldPlan) {
            return Subscription::factory()->create([
                'user_id' => $user->id,
                'plan_id' => $oldPlan->id,
                'status' => Subscription::STATUS_CANCELLED,
                'expiry_at' => now()->subDay(),
                'stripe_subscription_id' => 'sub_old_' . uniqid(),
                'stripe_status' => 'canceled',
                'current_period_end_at' => now()->subDay(),
                'cancel_at_period_end' => false,
            ]);
        });

        $targetStripeSubscriptionId = 'sub_live_' . uniqid();
        $liveSubscription = Subscription::withoutEvents(function () use ($user, $oldPlan, $targetStripeSubscriptionId) {
            return Subscription::factory()->create([
                'user_id' => $user->id,
                'plan_id' => $oldPlan->id,
                'status' => Subscription::STATUS_ACTIVE,
                'expiry_at' => now()->addDay(),
                'stripe_subscription_id' => $targetStripeSubscriptionId,
                'stripe_status' => 'active',
                'current_period_end_at' => now()->addDay(),
                'cancel_at_period_end' => false,
            ]);
        });

        $service = new StripeBillingService(app(StripeTrustedUrlService::class));

        $synced = $service->syncLocalSubscription((object) [
            'id' => $targetStripeSubscriptionId,
            'status' => 'active',
            'current_period_start' => now()->timestamp,
            'current_period_end' => now()->addDay()->timestamp,
            'cancel_at_period_end' => false,
            'cancel_at' => null,
            'canceled_at' => null,
            'ended_at' => null,
            'latest_invoice' => 'in_' . uniqid(),
            'default_payment_method' => 'pm_' . uniqid(),
            'items' => (object) [
                'data' => [[
                    'id' => $liveSubscription->stripe_subscription_item_id ?: 'si_' . uniqid(),
                    'price' => [
                        'id' => $newPlan->stripe_price_id,
                    ],
                ]],
            ],
            'metadata' => [
                'user_id' => (string) $user->id,
                'plan_id' => (string) $newPlan->id,
            ],
        ], $user->id);

        $this->assertSame($liveSubscription->id, $synced->id);
        $this->assertSame($newPlan->id, $synced->plan_id);
        $this->assertSame($oldSubscription->id, $oldSubscription->fresh()->id);
        $this->assertSame($oldPlan->id, $oldSubscription->fresh()->plan_id);
    }

    public function test_sync_local_subscription_applies_due_pending_feature_changes_on_renewal(): void
    {
        Notification::fake();
        Carbon::setTestNow('2026-08-24 06:38:00');

        $subscription = $this->createStripeSubscription([
            'current_period_end_at' => now(),
            'expiry_at' => now(),
            'pending_feature_changes' => ['scripts' => [123]],
            'pending_feature_changes_apply_at' => now()->subMinute(),
            'pending_feature_changes_applied_at' => null,
        ]);

        $service = new StripeBillingService(app(StripeTrustedUrlService::class));

        $synced = $service->syncLocalSubscription((object) [
            'id' => $subscription->stripe_subscription_id,
            'status' => 'active',
            'current_period_start' => now()->timestamp,
            'current_period_end' => now()->addMonth()->timestamp,
            'cancel_at_period_end' => false,
            'cancel_at' => null,
            'canceled_at' => null,
            'ended_at' => null,
            'latest_invoice' => 'in_' . uniqid(),
            'default_payment_method' => $subscription->default_payment_method_id ?: 'pm_' . uniqid(),
            'items' => (object) [
                'data' => [[
                    'id' => $subscription->stripe_subscription_item_id ?: 'si_' . uniqid(),
                    'price' => [
                        'id' => $subscription->plan->stripe_price_id,
                    ],
                ]],
            ],
            'metadata' => [
                'user_id' => (string) $subscription->user_id,
                'plan_id' => (string) $subscription->plan_id,
            ],
        ], $subscription->user_id);

        \Illuminate\Support\Facades\Notification::assertSentTo(
            $subscription->user,
            \App\Notifications\Subscriptions\PendingFeatureChangesAppliedNotification::class
        );

        $synced = $synced->fresh();
        $this->assertNull($synced->pending_feature_changes);
        $this->assertNull($synced->pending_feature_changes_apply_at);
        $this->assertNotNull($synced->pending_feature_changes_applied_at);
    }

    public function test_sync_local_subscription_keeps_pending_feature_changes_before_renewal_is_due(): void
    {
        Notification::fake();
        Carbon::setTestNow('2026-08-24 06:38:00');

        $subscription = $this->createStripeSubscription([
            'current_period_end_at' => now()->addMonth(),
            'expiry_at' => now()->addMonth(),
            'pending_feature_changes' => ['scripts' => [123]],
            'pending_feature_changes_apply_at' => now()->addMonth(),
            'pending_feature_changes_applied_at' => null,
        ]);

        $service = new StripeBillingService(app(StripeTrustedUrlService::class));

        $synced = $service->syncLocalSubscription((object) [
            'id' => $subscription->stripe_subscription_id,
            'status' => 'active',
            'current_period_start' => now()->timestamp,
            'current_period_end' => now()->addMonth()->timestamp,
            'cancel_at_period_end' => false,
            'cancel_at' => null,
            'canceled_at' => null,
            'ended_at' => null,
            'latest_invoice' => 'in_' . uniqid(),
            'default_payment_method' => $subscription->default_payment_method_id ?: 'pm_' . uniqid(),
            'items' => (object) [
                'data' => [[
                    'id' => $subscription->stripe_subscription_item_id ?: 'si_' . uniqid(),
                    'price' => [
                        'id' => $subscription->plan->stripe_price_id,
                    ],
                ]],
            ],
            'metadata' => [
                'user_id' => (string) $subscription->user_id,
                'plan_id' => (string) $subscription->plan_id,
            ],
        ], $subscription->user_id);

        $synced = $synced->fresh();
        $this->assertNotNull($synced->pending_feature_changes);
        $this->assertNull($synced->pending_feature_changes_applied_at);
    }

    protected function createStripeSubscription(array $overrides = []): Subscription
    {
        $user = User::factory()->create([
            'stripe_customer_id' => 'cus_' . uniqid(),
        ]);

        $plan = Plan::factory()->create([
            'price' => 29,
            'stripe_price_id' => 'price_standard_monthly_' . uniqid(),
        ]);

        return Subscription::withoutEvents(function () use ($user, $plan, $overrides) {
            return Subscription::factory()->create(array_merge([
                'user_id' => $user->id,
                'plan_id' => $plan->id,
                'status' => Subscription::STATUS_ACTIVE,
                'expiry_at' => now()->addDay(),
                'stripe_subscription_id' => 'sub_' . uniqid(),
                'stripe_status' => 'active',
                'current_period_end_at' => now()->addDay(),
                'cancel_at_period_end' => false,
            ], $overrides));
        });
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
