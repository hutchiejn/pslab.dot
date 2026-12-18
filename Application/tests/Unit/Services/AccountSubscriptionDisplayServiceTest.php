<?php

namespace Tests\Unit\Services;

use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\AccountSubscriptionDisplayService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class AccountSubscriptionDisplayServiceTest extends TestCase
{
    use DatabaseTransactions;

    protected AccountSubscriptionDisplayService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = app(AccountSubscriptionDisplayService::class);
    }

    public function test_cancel_scheduled_subscription_before_period_end_stays_active_and_uses_resume_plan_action(): void
    {
        $subscription = $this->createStripeSubscription([
            'status' => Subscription::STATUS_ACTIVE,
            'stripe_status' => 'active',
            'cancel_at_period_end' => true,
            'current_period_end_at' => now()->addDay()->setSecond(0),
            'expiry_at' => now()->addDays(2)->setSecond(0),
        ]);

        $display = $this->service->build($subscription->fresh('plan'), $subscription->plan);

        $this->assertSame('cancel-scheduled', $display['state']);
        $this->assertSame('cancelled', $display['reason']);
        $this->assertSame('Standard Plan', $display['plan_name']);
        $this->assertSame('Resume Plan', data_get($display, 'action.label'));
        $this->assertSame('link', data_get($display, 'action.type'));
        $this->assertSame('GET', data_get($display, 'action.method'));
        $this->assertSame(route('user.settings.billing'), data_get($display, 'action.url'));
        $this->assertStringContainsString('Resume your plan', data_get($display, 'notice.message', ''));
    }

    public function test_cancelled_subscription_after_period_end_switches_to_resubscribe_state(): void
    {
        $endedAt = now()->subDay()->setSecond(0);

        $subscription = $this->createStripeSubscription([
            'status' => Subscription::STATUS_CANCELLED,
            'stripe_status' => 'canceled',
            'cancel_at_period_end' => true,
            'current_period_end_at' => $endedAt,
            'ended_at' => $endedAt,
            'expiry_at' => $endedAt,
        ]);

        $display = $this->service->build($subscription->fresh('plan'), $subscription->plan);

        $this->assertSame('inactive', $display['state']);
        $this->assertSame('Resubscribe', data_get($display, 'action.label'));
        $this->assertSame('link', data_get($display, 'action.type'));
        $this->assertSame(route('pricing'), data_get($display, 'action.url'));
        $this->assertStringContainsString('ended', data_get($display, 'notice.message', ''));
    }

    public function test_expired_subscription_without_pending_stripe_verification_uses_restore_billing_action(): void
    {
        $expiredAt = now()->subDay()->setSecond(0);

        $subscription = $this->createStripeSubscription([
            'status' => Subscription::STATUS_CANCELLED,
            'stripe_status' => 'canceled',
            'expired_at' => $expiredAt,
            'expired_reason' => Subscription::EXPIRED_REASON_PAYMENT_GRACE,
            'ended_at' => $expiredAt,
            'expiry_at' => $expiredAt,
        ]);

        $display = $this->service->build($subscription->fresh('plan'), $subscription->plan);

        $this->assertSame('expired', $display['state']);
        $this->assertSame('Restore billing', data_get($display, 'action.label'));
        $this->assertSame(route('user.settings.billing'), data_get($display, 'action.url'));
        $this->assertStringContainsString('Restore billing', data_get($display, 'notice.message', ''));
    }

    protected function createStripeSubscription(array $overrides = []): Subscription
    {
        $plan = Plan::factory()->create([
            'name' => 'Standard Plan',
            'price' => 29,
            'stripe_price_id' => 'price_standard_' . uniqid(),
        ]);

        $user = User::factory()->create();

        return Subscription::withoutEvents(function () use ($user, $plan, $overrides) {
            return Subscription::factory()->create(array_merge([
                'user_id' => $user->id,
                'plan_id' => $plan->id,
                'status' => Subscription::STATUS_ACTIVE,
                'expiry_at' => now()->addMonth(),
                'stripe_subscription_id' => 'sub_' . uniqid(),
                'stripe_status' => 'active',
            ], $overrides));
        });
    }
}
