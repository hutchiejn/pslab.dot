<?php

namespace Tests\Unit\Services;

use App\Models\Plan;
use App\Models\StripeSetupIntentUsage;
use App\Models\Subscription;
use App\Models\User;
use App\Services\StripeBillingService;
use App\Services\StripeTrustedUrlService;
use Illuminate\Support\Facades\Log;
use Mockery;
use Tests\TestCase;
use Tests\Concerns\UsesMinimalBillingSchema;

class StripeBillingServiceSecurityTest extends TestCase
{
    use UsesMinimalBillingSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootMinimalBillingSchema();
    }

    protected function tearDown(): void
    {
        Mockery::close();

        parent::tearDown();
    }

    public function test_create_setup_intent_requires_an_existing_valid_stripe_customer(): void
    {
        Log::spy();

        [$user] = $this->createBillingContext([
            'stripe_customer_id' => null,
        ]);

        $service = $this->makeBillingServicePartial();

        try {
            $service->createSetupIntent($user);
            $this->fail('Expected createSetupIntent to reject users without a valid Stripe customer.');
        } catch (\RuntimeException $e) {
            $this->assertSame('No valid Stripe billing customer is available for this account.', $e->getMessage());
        }

        Log::shouldHaveReceived('warning')->withArgs(function ($message, $context = []) use ($user) {
            return $message === 'Stripe billing action rejected because the user has no stored Stripe customer.'
                && (int) ($context['user_id'] ?? 0) === (int) $user->id;
        })->once();
    }

    public function test_create_setup_intent_rejects_cross_user_customer_metadata(): void
    {
        Log::spy();

        [$user] = $this->createBillingContext();

        $service = $this->makeBillingServicePartial();
        $service->shouldReceive('retrieveStripeCustomer')->once()->with($user->stripe_customer_id)->andReturn((object) [
            'id' => $user->stripe_customer_id,
            'deleted' => false,
            'metadata' => [
                'user_id' => '9999',
            ],
        ]);
        $service->shouldNotReceive('createStripeSetupIntent');

        try {
            $service->createSetupIntent($user);
            $this->fail('Expected createSetupIntent to reject Stripe customers owned by another user.');
        } catch (\RuntimeException $e) {
            $this->assertSame('This Stripe billing customer does not belong to your account.', $e->getMessage());
        }

        Log::shouldHaveReceived('warning')->withArgs(function ($message, $context = []) use ($user) {
            return $message === 'Stripe billing action rejected because the stored Stripe customer belongs to another user.'
                && (int) ($context['user_id'] ?? 0) === (int) $user->id;
        })->once();
    }

    public function test_tampered_setup_intent_id_is_rejected(): void
    {
        Log::spy();

        [$user] = $this->createBillingContext();

        $service = $this->makeBillingServicePartial();
        $service->shouldReceive('retrieveStripeCustomer')->andReturn($this->validStripeCustomer($user));
        $service->shouldReceive('retrieveStripeSetupIntent')->once()->with('seti_invalid')->andThrow(new \RuntimeException('No such setup intent'));

        try {
            $service->updateDefaultPaymentMethodFromSetupIntent($user, 'seti_invalid');
            $this->fail('Expected tampered setup intent IDs to be rejected.');
        } catch (\RuntimeException $e) {
            $this->assertSame('We could not verify the Stripe payment method setup request.', $e->getMessage());
        }

        Log::shouldHaveReceived('warning')->withArgs(function ($message, $context = []) use ($user) {
            return $message === 'Rejected Stripe setup intent that could not be retrieved for billing update.'
                && (int) ($context['user_id'] ?? 0) === (int) $user->id;
        })->once();
    }

    public function test_setup_intent_with_wrong_customer_is_rejected(): void
    {
        Log::spy();

        [$user] = $this->createBillingContext();

        $service = $this->makeBillingServicePartial();
        $service->shouldReceive('retrieveStripeCustomer')->andReturn($this->validStripeCustomer($user));
        $service->shouldReceive('retrieveStripeSetupIntent')->once()->andReturn($this->mockStripeSetupIntent([
            'id' => 'seti_wrong_customer',
            'customer' => 'cus_other',
            'status' => 'succeeded',
            'payment_method' => 'pm_good',
            'metadata' => [
                'user_id' => (string) $user->id,
            ],
        ]));

        try {
            $service->updateDefaultPaymentMethodFromSetupIntent($user, 'seti_wrong_customer');
            $this->fail('Expected mismatched Stripe customers to be rejected.');
        } catch (\RuntimeException $e) {
            $this->assertSame('This Stripe card setup does not belong to your billing account.', $e->getMessage());
        }

        Log::shouldHaveReceived('warning')->withArgs(function ($message, $context = []) use ($user) {
            return $message === 'Rejected Stripe setup intent with mismatched customer ownership.'
                && (int) ($context['user_id'] ?? 0) === (int) $user->id;
        })->once();
    }

    public function test_setup_intent_without_successful_status_is_rejected(): void
    {
        Log::spy();

        [$user] = $this->createBillingContext();

        $service = $this->makeBillingServicePartial();
        $service->shouldReceive('retrieveStripeCustomer')->andReturn($this->validStripeCustomer($user));
        $service->shouldReceive('retrieveStripeSetupIntent')->once()->andReturn($this->mockStripeSetupIntent([
            'id' => 'seti_processing',
            'customer' => $user->stripe_customer_id,
            'status' => 'processing',
            'payment_method' => 'pm_good',
            'metadata' => [
                'user_id' => (string) $user->id,
            ],
        ]));

        try {
            $service->updateDefaultPaymentMethodFromSetupIntent($user, 'seti_processing');
            $this->fail('Expected incomplete Stripe setup intents to be rejected.');
        } catch (\RuntimeException $e) {
            $this->assertSame('Stripe has not securely finished saving this payment method yet.', $e->getMessage());
        }

        Log::shouldHaveReceived('warning')->withArgs(function ($message, $context = []) use ($user) {
            return $message === 'Rejected Stripe setup intent with invalid status for billing update.'
                && (int) ($context['user_id'] ?? 0) === (int) $user->id;
        })->once();
    }

    public function test_setup_intent_without_payment_method_is_rejected(): void
    {
        Log::spy();

        [$user] = $this->createBillingContext();

        $service = $this->makeBillingServicePartial();
        $service->shouldReceive('retrieveStripeCustomer')->andReturn($this->validStripeCustomer($user));
        $service->shouldReceive('retrieveStripeSetupIntent')->once()->andReturn($this->mockStripeSetupIntent([
            'id' => 'seti_missing_pm',
            'customer' => $user->stripe_customer_id,
            'status' => 'succeeded',
            'payment_method' => null,
            'metadata' => [
                'user_id' => (string) $user->id,
            ],
        ]));

        try {
            $service->updateDefaultPaymentMethodFromSetupIntent($user, 'seti_missing_pm');
            $this->fail('Expected setup intents without payment methods to be rejected.');
        } catch (\RuntimeException $e) {
            $this->assertSame('Stripe did not return a reusable payment method for this setup.', $e->getMessage());
        }

        Log::shouldHaveReceived('warning')->withArgs(function ($message, $context = []) use ($user) {
            return $message === 'Rejected Stripe setup intent without a payment method for billing update.'
                && (int) ($context['user_id'] ?? 0) === (int) $user->id;
        })->once();
    }

    public function test_reused_setup_intent_ids_are_rejected(): void
    {
        Log::spy();

        [$user, $subscription] = $this->createBillingContext();

        StripeSetupIntentUsage::create([
            'user_id' => $user->id,
            'subscription_id' => $subscription->id,
            'setup_intent_id' => 'seti_reused',
            'payment_method_id' => 'pm_existing',
            'processed_at' => now(),
        ]);

        $service = $this->makeBillingServicePartial();
        $service->shouldReceive('retrieveStripeCustomer')->andReturn($this->validStripeCustomer($user));

        try {
            $service->updateDefaultPaymentMethodFromSetupIntent($user, 'seti_reused');
            $this->fail('Expected reused setup intent IDs to be rejected.');
        } catch (\RuntimeException $e) {
            $this->assertSame('This Stripe payment method setup request has already been used.', $e->getMessage());
        }

        Log::shouldHaveReceived('warning')->withArgs(function ($message, $context = []) use ($user) {
            return $message === 'Rejected reused Stripe setup intent for billing update.'
                && (int) ($context['user_id'] ?? 0) === (int) $user->id;
        })->once();
    }

    public function test_sensitive_billing_actions_are_logged(): void
    {
        Log::spy();

        [$user, $subscription] = $this->createBillingContext();

        $service = $this->makeBillingServicePartial();
        $service->shouldReceive('retrieveStripeCustomer')->andReturn($this->validStripeCustomer($user));
        $service->shouldReceive('createStripeSetupIntent')->once()->andReturn($this->mockStripeSetupIntent([
            'id' => 'seti_created',
            'client_secret' => 'secret',
        ]));
        $service->shouldReceive('updateStripeSubscription')->twice()->andReturn((object) [
            'id' => $subscription->stripe_subscription_id,
        ]);
        $service->shouldReceive('syncLocalSubscription')->twice()->andReturn($subscription);

        $createdSetupIntent = $service->createSetupIntent($user);
        $cancelledSubscription = $service->cancelSubscriptionAtPeriodEnd($subscription);
        $resumedSubscription = $service->resumeSubscription($subscription);

        $this->assertSame('seti_created', $createdSetupIntent->id);
        $this->assertSame($subscription->id, $cancelledSubscription->id);
        $this->assertSame($subscription->id, $resumedSubscription->id);

        Log::shouldHaveReceived('info')->withArgs(function ($message, $context = []) use ($user) {
            return $message === 'Stripe billing setup intent created.'
                && (int) ($context['user_id'] ?? 0) === (int) $user->id;
        })->once();

        Log::shouldHaveReceived('info')->withArgs(function ($message, $context = []) use ($user) {
            return $message === 'Stripe billing cancellation scheduled.'
                && (int) ($context['user_id'] ?? 0) === (int) $user->id;
        })->once();

        Log::shouldHaveReceived('info')->withArgs(function ($message, $context = []) use ($user) {
            return $message === 'Stripe billing resume completed.'
                && (int) ($context['user_id'] ?? 0) === (int) $user->id;
        })->once();
    }

    protected function makeBillingServicePartial(): StripeBillingService
    {
        $service = Mockery::mock(StripeBillingService::class, [app(StripeTrustedUrlService::class)])
            ->makePartial()
            ->shouldAllowMockingProtectedMethods();

        $service->shouldReceive('configure')->andReturnNull();

        return $service;
    }

    protected function createBillingContext(array $userOverrides = [], array $subscriptionOverrides = []): array
    {
        $user = User::factory()->create(array_merge([
            'stripe_customer_id' => 'cus_' . uniqid(),
        ], $userOverrides));

        $plan = Plan::factory()->create([
            'price' => 29,
            'stripe_price_id' => 'price_standard_monthly_' . uniqid(),
        ]);

        $subscription = Subscription::withoutEvents(function () use ($user, $plan, $subscriptionOverrides) {
            return Subscription::factory()->create(array_merge([
                'user_id' => $user->id,
                'plan_id' => $plan->id,
                'status' => Subscription::STATUS_ACTIVE,
                'expiry_at' => now()->addMonth(),
                'stripe_subscription_id' => 'sub_' . uniqid(),
                'stripe_status' => 'active',
                'cancel_at_period_end' => false,
            ], $subscriptionOverrides));
        });

        $user->setRelation('subscription', $subscription);

        return [$user, $subscription];
    }

    protected function validStripeCustomer(User $user): object
    {
        return (object) [
            'id' => $user->stripe_customer_id,
            'deleted' => false,
            'metadata' => [
                'user_id' => (string) $user->id,
            ],
        ];
    }

    protected function mockStripeSetupIntent(array $attributes): \Stripe\SetupIntent
    {
        return \Stripe\SetupIntent::constructFrom($attributes);
    }
}
