<?php

namespace Tests\Unit\Services;

use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\AccountSubscriptionDisplayService;
use Tests\Concerns\UsesMinimalPlanScriptSchema;
use Tests\TestCase;

class SubscriptionFeatureChangeTest extends TestCase
{
    use UsesMinimalPlanScriptSchema;

    protected AccountSubscriptionDisplayService $displayService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bootMinimalPlanScriptSchema();

        $this->displayService = app(AccountSubscriptionDisplayService::class);
    }

    public function test_is_manual_subscription_returns_true_only_for_manual_source(): void
    {
        $manualSub = $this->createSubscription(['subscription_source' => Subscription::SOURCE_MANUAL]);
        $paidSub = $this->createSubscription(['subscription_source' => Subscription::SOURCE_PAID]);

        $this->assertTrue($manualSub->isManualSubscription());
        $this->assertFalse($paidSub->isManualSubscription());
    }

    public function test_is_manual_subscription_defaults_to_paid_when_empty(): void
    {
        $sub = $this->createSubscription(['subscription_source' => '']);

        $this->assertFalse($sub->isManualSubscription());
        $this->assertSame(Subscription::SOURCE_PAID, $sub->getSubscriptionSource());
    }

    public function test_has_pending_feature_changes_returns_false_when_no_data(): void
    {
        $sub = $this->createSubscription();

        $this->assertFalse($sub->hasPendingFeatureChanges());
    }

    public function test_has_pending_feature_changes_returns_false_when_already_applied(): void
    {
        $sub = $this->createSubscription([
            'pending_feature_changes' => ['scripts' => [3]],
            'pending_feature_changes_applied_at' => now(),
        ]);

        $this->assertFalse($sub->hasPendingFeatureChanges());
    }

    public function test_has_pending_feature_changes_returns_true_when_pending(): void
    {
        $sub = $this->createSubscription([
            'pending_feature_changes' => ['scripts' => [3]],
            'pending_feature_changes_apply_at' => now()->addWeek(),
        ]);

        $this->assertTrue($sub->hasPendingFeatureChanges());
    }

    public function test_pending_feature_changes_include_returns_correct_results(): void
    {
        $sub = $this->createSubscription([
            'pending_feature_changes' => ['scripts' => [3]],
            'pending_feature_changes_apply_at' => now()->addWeek(),
        ]);

        $this->assertTrue($sub->pendingFeatureChangesInclude('scripts'));
        $this->assertFalse($sub->pendingFeatureChangesInclude('custom_features'));
    }

    public function test_get_effective_plan_feature_ids_merges_pending_removals(): void
    {
        $plan = Plan::factory()->create([
            'scripts' => [1, 2, 3],
        ]);

        $sub = $this->createSubscription([
            'plan_id' => $plan->id,
            'pending_feature_changes' => ['scripts' => [3]],
            'pending_feature_changes_apply_at' => now()->addWeek(),
        ]);

        $effective = $sub->getEffectivePlanFeatureIds('scripts');

        $this->assertContains(1, $effective);
        $this->assertContains(2, $effective);
        $this->assertContains(3, $effective);
    }

    public function test_get_effective_plan_feature_ids_returns_plan_value_when_no_pending(): void
    {
        $plan = Plan::factory()->create([
            'scripts' => [1, 2],
        ]);

        $sub = $this->createSubscription([
            'plan_id' => $plan->id,
        ]);

        $effective = $sub->getEffectivePlanFeatureIds('scripts');

        $this->assertEquals([1, 2], $effective);
    }

    public function test_clear_pending_feature_changes_sets_applied_at_timestamp(): void
    {
        $sub = $this->createSubscription([
            'pending_feature_changes' => ['scripts' => [3]],
            'pending_feature_changes_apply_at' => now()->addWeek(),
        ]);

        $sub->clearPendingFeatureChanges();
        $sub->refresh();

        $this->assertNull($sub->pending_feature_changes);
        $this->assertNull($sub->pending_feature_changes_apply_at);
        $this->assertNotNull($sub->pending_feature_changes_applied_at);
    }

    public function test_display_service_includes_manual_subscription_flag(): void
    {
        $sub = $this->createSubscription([
            'subscription_source' => Subscription::SOURCE_MANUAL,
        ]);

        $payload = $this->displayService->buildForUser($sub->user->fresh());

        $this->assertTrue($payload['is_manual_subscription']);
    }

    public function test_display_service_includes_pending_feature_changes_notice_when_pending(): void
    {
        $plan = Plan::factory()->create(['name' => 'Test Plan']);

        $sub = $this->createSubscription([
            'plan_id' => $plan->id,
            'pending_feature_changes' => ['scripts' => [3]],
            'pending_feature_changes_apply_at' => now()->addWeek(),
        ]);

        $payload = $this->displayService->buildForUser($sub->user->fresh());

        $this->assertNotNull($payload['pending_feature_changes_notice']);
        $this->assertArrayHasKey('title', $payload['pending_feature_changes_notice']);
    }

    public function test_display_service_returns_null_notice_when_no_pending(): void
    {
        $sub = $this->createSubscription();

        $payload = $this->displayService->buildForUser($sub->user->fresh());

        $this->assertNull($payload['pending_feature_changes_notice']);
    }

    protected function createSubscription(array $overrides = []): Subscription
    {
        $plan = Plan::factory()->create();

        $user = User::factory()->create();

        return Subscription::withoutEvents(function () use ($user, $plan, $overrides) {
            return Subscription::factory()->create(array_merge([
                'user_id' => $user->id,
                'plan_id' => $plan->id,
                'status' => Subscription::STATUS_ACTIVE,
                'expiry_at' => now()->addMonth(),
            ], $overrides));
        });
    }
}
