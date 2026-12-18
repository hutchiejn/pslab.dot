<?php

namespace Tests\Unit;

use App\Models\Plan;
use App\Models\Settings;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\UsesMinimalBillingSchema;
use Tests\TestCase;

class PlanButtonTest extends TestCase
{
    use UsesMinimalBillingSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootMinimalBillingSchema();
        Schema::create('settings', static function (Blueprint $table): void {
            $table->id();
            $table->string('key')->unique();
            $table->text('value');
        });
        (new \ReflectionProperty(Settings::class, 'settingsTableExists'))->setValue(null, null);
        Settings::flushCache();
    }

    public function test_it_shows_current_plan_for_active_same_plan_subscription(): void
    {
        [$user, $plan] = $this->createUserWithPlan([
            'status' => Subscription::STATUS_ACTIVE,
            'expiry_at' => now()->addDays(10),
        ]);

        $this->actingAs($user);

        $button = planButton($plan->fresh());

        $this->assertStringContainsString('Current Plan', $button);
        $this->assertStringContainsString('disabled', $button);
        $this->assertStringNotContainsString('Renew', $button);
    }

    public function test_it_shows_resume_plan_for_cancel_scheduled_same_plan(): void
    {
        [$user, $plan] = $this->createUserWithPlan([
            'status' => Subscription::STATUS_ACTIVE,
            'stripe_status' => 'active',
            'stripe_subscription_id' => 'sub_resume_' . uniqid(),
            'cancel_at_period_end' => true,
            'current_period_end_at' => now()->addDays(5),
            'expiry_at' => now()->addDays(5),
        ]);

        $this->actingAs($user);

        $button = planButton($plan->fresh());

        $this->assertStringContainsString('Resume Plan', $button);
        $this->assertStringContainsString('href="' . route('user.settings.billing') . '"', $button);
        $this->assertStringNotContainsString('Subscribe Again', $button);
    }

    public function test_it_keeps_subscribe_again_for_same_plan_after_access_has_ended(): void
    {
        [$user, $plan] = $this->createUserWithPlan([
            'status' => Subscription::STATUS_CANCELLED,
            'stripe_status' => 'canceled',
            'stripe_subscription_id' => 'sub_ended_' . uniqid(),
            'cancel_at_period_end' => true,
            'current_period_end_at' => now()->subDay(),
            'ended_at' => now()->subDay(),
            'expiry_at' => now()->subDay(),
        ]);

        $this->actingAs($user);

        $button = planButton($plan->fresh());

        $this->assertStringContainsString('Subscribe Again', $button);
        $this->assertStringContainsString('action="' . route('subscribe', [$plan->id, 'subscribe']) . '"', $button);
        $this->assertStringContainsString('plan-action-confirm', $button);
        $this->assertStringContainsString('data-bs-target="#planActionConfirmModal"', $button);
        $this->assertDoesNotMatchRegularExpression('/\saction-confirm(?:\s|\")/', $button);
        $this->assertStringNotContainsString('Resume Plan', $button);
    }

    public function test_it_uses_the_custom_confirmation_modal_for_an_upgrade(): void
    {
        [$user] = $this->createUserWithPlan();
        $upgradePlan = Plan::factory()->create([
            'name' => 'Premium Plan',
            'price' => 59,
            'stripe_price_id' => 'price_premium_' . uniqid(),
        ]);

        $this->actingAs($user);

        $button = planButton($upgradePlan->fresh());

        $this->assertStringContainsString('>Upgrade</button>', $button);
        $this->assertStringContainsString('action="' . route('subscribe', [$upgradePlan->id, 'upgrade']) . '"', $button);
        $this->assertStringContainsString('type="button"', $button);
        $this->assertStringContainsString('plan-action-confirm', $button);
        $this->assertStringContainsString('data-bs-target="#planActionConfirmModal"', $button);
        $this->assertStringContainsString('data-plan-name="Premium Plan"', $button);
        $this->assertDoesNotMatchRegularExpression('/\saction-confirm(?:\s|\")/', $button);
    }

    protected function createUserWithPlan(array $subscriptionOverrides = []): array
    {
        $plan = Plan::factory()->create([
            'name' => 'Standard Plan',
            'price' => 29,
            'stripe_price_id' => 'price_standard_' . uniqid(),
        ]);

        $user = User::factory()->create();

        Subscription::withoutEvents(function () use ($user, $plan, $subscriptionOverrides) {
            Subscription::factory()->create(array_merge([
                'user_id' => $user->id,
                'plan_id' => $plan->id,
                'status' => Subscription::STATUS_ACTIVE,
                'expiry_at' => now()->addMonth(),
            ], $subscriptionOverrides));
        });

        return [$user->fresh(), $plan->fresh()];
    }
}
