<?php

namespace Tests\Unit\Services;

use App\Models\Plan;
use App\Models\Script;
use App\Models\Subscription;
use App\Models\User;
use App\Notifications\Subscriptions\PendingFeatureChangesAppliedNotification;
use App\Notifications\Subscriptions\PendingFeatureChangesScheduledNotification;
use App\Services\PendingFeatureChangeService;
use App\Services\ScriptAccessService;
use Illuminate\Support\Facades\Notification;
use Mockery;
use Tests\Concerns\UsesMinimalPlanScriptSchema;
use Tests\TestCase;

class PendingFeatureChangeServiceTest extends TestCase
{
    use UsesMinimalPlanScriptSchema;

    protected ScriptAccessService $scriptAccessService;
    protected PendingFeatureChangeService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bootMinimalPlanScriptSchema();

        Notification::fake();

        $this->scriptAccessService = Mockery::mock(ScriptAccessService::class);
        $this->service = new PendingFeatureChangeService($this->scriptAccessService);
    }

    protected function tearDown(): void
    {
        Mockery::close();

        parent::tearDown();
    }

    public function test_it_schedules_removals_for_active_subscribers(): void
    {
        [$plan, $user, $subscription] = $this->createActiveSubscription();

        $this->scriptAccessService->shouldReceive('synchronizeWithSubscription')
            ->never();

        $this->service->scheduleForPlanChange($plan, [
            'scripts' => [
                'was' => [1, 2, 3],
                'now' => [1, 2],
            ],
        ]);

        $subscription->refresh();

        $this->assertNotNull($subscription->pending_feature_changes);
        $this->assertContains(3, $subscription->pending_feature_changes['scripts']);
        $this->assertNotNull($subscription->pending_feature_changes_apply_at);
        $this->assertNull($subscription->pending_feature_changes_applied_at);

        Notification::assertSentTo($user, PendingFeatureChangesScheduledNotification::class);
    }

    public function test_it_does_not_schedule_when_no_removals_detected(): void
    {
        [$plan, $user, $subscription] = $this->createActiveSubscription();

        $this->service->scheduleForPlanChange($plan, [
            'scripts' => [
                'was' => [1, 2],
                'now' => [1, 2, 3],
            ],
        ]);

        $subscription->refresh();

        $this->assertNull($subscription->pending_feature_changes);
    }

    public function test_it_does_not_schedule_for_inactive_subscriptions(): void
    {
        [$plan, $user, $subscription] = $this->createActiveSubscription([
            'status' => Subscription::STATUS_CANCELLED,
        ]);

        $this->service->scheduleForPlanChange($plan, [
            'scripts' => [
                'was' => [1, 2, 3],
                'now' => [1, 2],
            ],
        ]);

        $subscription->refresh();

        $this->assertNull($subscription->pending_feature_changes);
    }

    public function test_it_resolves_apply_at_from_current_period_end_at(): void
    {
        $periodEnd = now()->addWeek()->setSecond(0);

        [$plan, $user, $subscription] = $this->createActiveSubscription([
            'current_period_end_at' => $periodEnd,
        ]);

        $this->service->scheduleForPlanChange($plan, [
            'scripts' => [
                'was' => [1, 2, 3],
                'now' => [1, 2],
            ],
        ]);

        $subscription->refresh();

        $this->assertSame(
            $periodEnd->timestamp,
            $subscription->pending_feature_changes_apply_at->timestamp,
            'apply_at should match current_period_end_at'
        );
    }

    public function test_it_falls_back_to_expiry_at_when_no_period_end(): void
    {
        $expiry = now()->addDays(14)->setSecond(0);

        [$plan, $user, $subscription] = $this->createActiveSubscription([
            'current_period_end_at' => null,
            'expiry_at' => $expiry,
        ]);

        $this->service->scheduleForPlanChange($plan, [
            'scripts' => [
                'was' => [1, 2, 3],
                'now' => [1, 2],
            ],
        ]);

        $subscription->refresh();

        $this->assertSame(
            $expiry->timestamp,
            $subscription->pending_feature_changes_apply_at->timestamp,
            'apply_at should fall back to expiry_at'
        );
    }

    public function test_it_merges_with_existing_pending_changes(): void
    {
        [$plan, $user, $subscription] = $this->createActiveSubscription([
            'pending_feature_changes' => ['scripts' => [5]],
            'pending_feature_changes_apply_at' => now()->addMonth(),
        ]);

        $this->service->scheduleForPlanChange($plan, [
            'scripts' => [
                'was' => [1, 2, 3],
                'now' => [1, 2],
            ],
        ]);

        $subscription->refresh();

        $this->assertContains(5, $subscription->pending_feature_changes['scripts']);
        $this->assertContains(3, $subscription->pending_feature_changes['scripts']);
    }

    public function test_apply_due_changes_enforces_and_clears_pending_data(): void
    {
        [$plan, $user, $subscription] = $this->createActiveSubscription([
            'pending_feature_changes' => ['scripts' => [3]],
            'pending_feature_changes_apply_at' => now()->subMinute(),
        ]);

        $this->scriptAccessService->shouldReceive('synchronizeWithSubscription')
            ->once()
            ->with((int) $user->id);

        $processed = $this->service->applyDueChanges();

        $this->assertSame(1, $processed);

        $subscription->refresh();

        $this->assertNull($subscription->pending_feature_changes);
        $this->assertNull($subscription->pending_feature_changes_apply_at);
        $this->assertNotNull($subscription->pending_feature_changes_applied_at);
    }

    public function test_apply_due_changes_skips_subscriptions_not_yet_due(): void
    {
        [$plan, $user, $subscription] = $this->createActiveSubscription([
            'pending_feature_changes' => ['scripts' => [3]],
            'pending_feature_changes_apply_at' => now()->addWeek(),
        ]);

        $this->scriptAccessService->shouldReceive('synchronizeWithSubscription')
            ->never();

        $processed = $this->service->applyDueChanges();

        $this->assertSame(0, $processed);

        $subscription->refresh();

        $this->assertNotNull($subscription->pending_feature_changes);
    }

    public function test_apply_for_subscription_notifies_user_on_success(): void
    {
        [$plan, $user, $subscription] = $this->createActiveSubscription([
            'pending_feature_changes' => ['scripts' => [3]],
            'pending_feature_changes_apply_at' => now()->subMinute(),
        ]);

        $this->scriptAccessService->shouldReceive('synchronizeWithSubscription')
            ->once()
            ->with((int) $user->id);

        $this->service->applyForSubscription($subscription->fresh());

        Notification::assertSentTo($user, PendingFeatureChangesAppliedNotification::class);
    }

    public function test_it_handles_non_script_feature_keys(): void
    {
        [$plan, $user, $subscription] = $this->createActiveSubscription();

        $this->service->scheduleForPlanChange($plan, [
            'custom_features' => [
                'was' => ['Priority Support', 'Early Access'],
                'now' => ['Priority Support'],
            ],
        ]);

        $subscription->refresh();

        $this->assertContains('Early Access', $subscription->pending_feature_changes['custom_features']);
    }

    public function test_build_changes_from_snapshot_compares_plan_vs_old_values(): void
    {
        $plan = Plan::factory()->create([
            'scripts' => [1, 2],
            'custom_features' => ['A'],
        ]);

        $changes = $this->service->buildChangesFromSnapshot($plan, [
            'scripts' => [1, 3],
            'custom_features' => ['A', 'B'],
        ]);

        $this->assertContains(3, $changes['scripts']['was']);
        $this->assertContains(1, $changes['scripts']['now']);
        $this->assertContains(2, $changes['scripts']['now']);
        $this->assertContains('B', $changes['custom_features']['was']);
        $this->assertContains('A', $changes['custom_features']['now']);
    }

    protected function createActiveSubscription(array $overrides = []): array
    {
        $plan = Plan::factory()->create([
            'scripts' => [1, 2],
        ]);

        $user = User::factory()->create();

        $subscription = Subscription::withoutEvents(function () use ($user, $plan, $overrides) {
            return Subscription::factory()->create(array_merge([
                'user_id' => $user->id,
                'plan_id' => $plan->id,
                'status' => Subscription::STATUS_ACTIVE,
                'expiry_at' => now()->addMonth(),
            ], $overrides));
        });

        return [$plan->fresh(), $user->fresh(), $subscription->fresh()];
    }
}
