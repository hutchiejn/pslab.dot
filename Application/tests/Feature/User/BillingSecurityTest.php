<?php

namespace Tests\Feature\User;

use App\Http\Middleware\EnsureEmailIsVerified;
use App\Http\Middleware\MaintenanceMode;
use App\Http\Middleware\OAuthDataComplete;
use App\Http\Middleware\TowFactorVerify;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\StripeBillingService;
use Mockery;
use Tests\TestCase;
use Tests\Concerns\UsesMinimalBillingSchema;

class BillingSecurityTest extends TestCase
{
    use UsesMinimalBillingSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootMinimalBillingSchema();

        $this->withoutMiddleware([
            EnsureEmailIsVerified::class,
            MaintenanceMode::class,
            OAuthDataComplete::class,
            TowFactorVerify::class,
        ]);
    }

    protected function tearDown(): void
    {
        Mockery::close();

        parent::tearDown();
    }

    public function test_unauthenticated_users_cannot_access_billing_endpoints(): void
    {
        $routes = [
            route('user.settings.billing.setup-intent'),
            route('user.settings.billing.payment-method'),
            route('user.settings.billing.cancel'),
            route('user.settings.billing.resume'),
        ];

        foreach ($routes as $route) {
            $this->post($route)->assertRedirect(route('login'));
        }
    }

    public function test_setup_intent_endpoint_rejects_customer_identifiers_from_the_request(): void
    {
        $user = User::factory()->create();
        $this->createStripeManagedSubscription($user);

        $service = Mockery::mock(StripeBillingService::class);
        $service->shouldNotReceive('createSetupIntent');
        $this->app->instance(StripeBillingService::class, $service);

        $response = $this->actingAs($user)
            ->withHeader('Accept', 'application/json')
            ->postJson(route('user.settings.billing.setup-intent'), [
                'customer_id' => 'cus_other_user',
            ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['customer_id']);
    }

    public function test_cancel_endpoint_uses_the_authenticated_users_subscription_only(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();

        $subscription = $this->createStripeManagedSubscription($user);
        $otherSubscription = $this->createStripeManagedSubscription($otherUser);

        $service = Mockery::mock(StripeBillingService::class);
        $service->shouldReceive('cancelSubscriptionAtPeriodEnd')
            ->once()
            ->with(Mockery::on(fn ($passed) => (int) $passed->id === (int) $subscription->id && (int) $passed->id !== (int) $otherSubscription->id))
            ->andReturn($subscription);
        $this->app->instance(StripeBillingService::class, $service);

        $response = $this->actingAs($user)->from(route('user.settings.billing'))
            ->post(route('user.settings.billing.cancel'));

        $response->assertRedirect(route('user.settings.billing'));
    }

    public function test_resume_endpoint_uses_the_authenticated_users_subscription_only(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();

        $subscription = $this->createStripeManagedSubscription($user, [
            'cancel_at_period_end' => true,
        ]);
        $otherSubscription = $this->createStripeManagedSubscription($otherUser, [
            'cancel_at_period_end' => true,
        ]);

        $service = Mockery::mock(StripeBillingService::class);
        $service->shouldReceive('resumeSubscription')
            ->once()
            ->with(Mockery::on(fn ($passed) => (int) $passed->id === (int) $subscription->id && (int) $passed->id !== (int) $otherSubscription->id))
            ->andReturn($subscription);
        $this->app->instance(StripeBillingService::class, $service);

        $response = $this->actingAs($user)->from(route('user.settings.billing'))
            ->post(route('user.settings.billing.resume'));

        $response->assertRedirect(route('user.settings.billing'));
    }

    public function test_subscription_ids_are_rejected_on_cancel_and_resume_requests(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();

        $this->createStripeManagedSubscription($user, [
            'cancel_at_period_end' => true,
        ]);
        $otherSubscription = $this->createStripeManagedSubscription($otherUser, [
            'cancel_at_period_end' => true,
        ]);

        $service = Mockery::mock(StripeBillingService::class);
        $service->shouldNotReceive('cancelSubscriptionAtPeriodEnd');
        $service->shouldNotReceive('resumeSubscription');
        $this->app->instance(StripeBillingService::class, $service);

        $cancelResponse = $this->actingAs($user)
            ->withHeader('Accept', 'application/json')
            ->postJson(route('user.settings.billing.cancel'), [
                'subscription_id' => $otherSubscription->id,
            ]);

        $resumeResponse = $this->actingAs($user)
            ->withHeader('Accept', 'application/json')
            ->postJson(route('user.settings.billing.resume'), [
                'subscription_id' => $otherSubscription->id,
            ]);

        $cancelResponse->assertStatus(422)->assertJsonValidationErrors(['subscription_id']);
        $resumeResponse->assertStatus(422)->assertJsonValidationErrors(['subscription_id']);
    }

    public function test_rate_limiting_is_enforced_for_setup_intent_endpoint(): void
    {
        $user = User::factory()->create();
        $this->createStripeManagedSubscription($user);

        $service = Mockery::mock(StripeBillingService::class);
        $service->shouldReceive('createSetupIntent')->times(5)->andReturn($this->mockStripeSetupIntent([
            'client_secret' => 'seti_client_secret',
        ]));
        $this->app->instance(StripeBillingService::class, $service);

        for ($attempt = 1; $attempt <= 6; $attempt++) {
            $response = $this->actingAs($user)
                ->withHeader('Accept', 'application/json')
                ->postJson(route('user.settings.billing.setup-intent'));

            if ($attempt <= 5) {
                $response->assertOk();
            } else {
                $response->assertStatus(429);
            }
        }
    }

    public function test_rate_limiting_is_enforced_for_payment_method_endpoint(): void
    {
        $user = User::factory()->create();
        $this->createStripeManagedSubscription($user);

        $service = Mockery::mock(StripeBillingService::class);
        $service->shouldReceive('updateDefaultPaymentMethodFromSetupIntent')->times(5)->andReturnNull();
        $this->app->instance(StripeBillingService::class, $service);

        for ($attempt = 1; $attempt <= 6; $attempt++) {
            $response = $this->actingAs($user)->from(route('user.settings.billing'))
                ->post(route('user.settings.billing.payment-method'), [
                    'setup_intent_id' => 'seti_valid' . $attempt,
                ]);

            if ($attempt <= 5) {
                $response->assertRedirect(route('user.settings.billing'));
            } else {
                $response->assertStatus(429);
            }
        }
    }

    public function test_rate_limiting_is_enforced_for_cancel_endpoint(): void
    {
        $user = User::factory()->create();
        $this->createStripeManagedSubscription($user);

        $service = Mockery::mock(StripeBillingService::class);
        $service->shouldReceive('cancelSubscriptionAtPeriodEnd')->times(3)->andReturnUsing(fn ($subscription) => $subscription);
        $this->app->instance(StripeBillingService::class, $service);

        for ($attempt = 1; $attempt <= 4; $attempt++) {
            $response = $this->actingAs($user)->from(route('user.settings.billing'))
                ->post(route('user.settings.billing.cancel'));

            if ($attempt <= 3) {
                $response->assertRedirect(route('user.settings.billing'));
            } else {
                $response->assertStatus(429);
            }
        }
    }

    public function test_rate_limiting_is_enforced_for_resume_endpoint(): void
    {
        $user = User::factory()->create();
        $this->createStripeManagedSubscription($user, [
            'cancel_at_period_end' => true,
        ]);

        $service = Mockery::mock(StripeBillingService::class);
        $service->shouldReceive('resumeSubscription')->times(3)->andReturnUsing(fn ($subscription) => $subscription);
        $this->app->instance(StripeBillingService::class, $service);

        for ($attempt = 1; $attempt <= 4; $attempt++) {
            $response = $this->actingAs($user)->from(route('user.settings.billing'))
                ->post(route('user.settings.billing.resume'));

            if ($attempt <= 3) {
                $response->assertRedirect(route('user.settings.billing'));
            } else {
                $response->assertStatus(429);
            }
        }
    }

    protected function createStripeManagedSubscription(User $user, array $overrides = []): Subscription
    {
        $plan = Plan::factory()->create([
            'price' => 29,
            'stripe_price_id' => 'price_standard_monthly_' . uniqid(),
        ]);

        return Subscription::withoutEvents(function () use ($user, $plan, $overrides) {
            return Subscription::factory()->create(array_merge([
                'user_id' => $user->id,
                'plan_id' => $plan->id,
                'status' => Subscription::STATUS_ACTIVE,
                'expiry_at' => now()->addMonth(),
                'stripe_subscription_id' => 'sub_' . uniqid(),
                'stripe_status' => 'active',
                'cancel_at_period_end' => false,
            ], $overrides));
        });
    }

    protected function mockStripeSetupIntent(array $attributes): \Stripe\SetupIntent
    {
        return \Stripe\SetupIntent::constructFrom($attributes);
    }
}
