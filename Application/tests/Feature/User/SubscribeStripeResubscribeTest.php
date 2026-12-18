<?php

namespace Tests\Feature\User;

use App\Http\Controllers\Gateways\StripeCheckoutController;
use App\Http\Middleware\EnsureEmailIsVerified;
use App\Http\Middleware\MaintenanceMode;
use App\Http\Middleware\OAuthDataComplete;
use App\Http\Middleware\TowFactorVerify;
use App\Models\Coupon;
use App\Models\Plan;
use App\Models\PaymentGateway;
use App\Models\Settings;
use App\Models\Subscription;
use App\Models\Transaction;
use App\Models\User;
use App\Services\PlanDisplayService;
use App\Services\ScriptAccessService;
use App\Services\StripeBillingService;
use Illuminate\Contracts\View\View as ViewContract;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Mockery;
use Stripe\ApiRequestor;
use Stripe\HttpClient\ClientInterface;
use Tests\Concerns\UsesMinimalBillingSchema;
use Tests\TestCase;

class SubscribeStripeResubscribeTest extends TestCase
{
    use UsesMinimalBillingSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootMinimalBillingSchema();
        $this->bootTransactionsTable();
        $this->bootTaxTables();
        (require database_path('migrations/2026_11_06_000004_add_subscription_trial_days.php'))->up();
        (require database_path('migrations/2026_11_11_000001_add_stripe_trial_dates_to_subscriptions.php'))->up();
        (require database_path('migrations/2026_11_12_000001_add_stripe_trial_claims.php'))->up();
        (require database_path('migrations/2026_11_12_000002_add_browser_tokens_to_stripe_trial_claims.php'))->up();
        (new \ReflectionProperty(Subscription::class, 'columnAvailabilityCache'))->setValue(null, []);
        require_once database_path('migrations/2021_10_07_221832_create_settings_table.php');
        (new \CreateSettingsTable())->up();
        DB::table('settings')->insert(['key' => 'currency', 'value' => json_encode(['code' => 'USD', 'symbol' => '$'])]);
        Settings::flushCache();
        (new \ReflectionProperty(Settings::class, 'settingsTableExists'))->setValue(null, null);

        $this->withoutMiddleware([
            EnsureEmailIsVerified::class,
            MaintenanceMode::class,
            OAuthDataComplete::class,
            TowFactorVerify::class,
        ]);
    }

    public function test_a_hidden_plan_can_still_be_selected_through_a_direct_subscription_link(): void
    {
        $user = User::factory()->create(['address' => ['country' => 'Philippines']]);
        $plan = Plan::factory()->create(['is_visible' => false, 'price' => 29]);
        $billing = Mockery::mock(StripeBillingService::class);
        $billing->shouldReceive('availableTrialDays')->once()->andReturn(0);
        $this->app->instance(StripeBillingService::class, $billing);

        $response = $this->actingAs($user)->post(route('subscribe', ['id' => $plan->id, 'type' => 'subscribe']));

        $transaction = $user->transactions()->sole();
        $this->assertSame($plan->id, $transaction->plan_id);
        $response->assertRedirect(route('checkout.index', $transaction->checkout_id));
    }

    public function test_stripe_plan_changes_redirect_to_the_shared_confirmation_page(): void
    {
        $this->withoutExceptionHandling();
        $user = User::factory()->create();
        $currentPlan = Plan::factory()->create(['price' => 29, 'stripe_price_id' => 'price_current']);
        $targetPlan = Plan::factory()->create(['price' => 49, 'stripe_price_id' => 'price_target']);
        $subscription = Subscription::withoutEvents(fn () => Subscription::factory()->create([
            'user_id' => $user->id, 'plan_id' => $currentPlan->id,
            'status' => Subscription::STATUS_ACTIVE, 'expiry_at' => now()->addMonth(),
            'stripe_subscription_id' => 'sub_active', 'stripe_status' => 'active',
            'current_period_end_at' => now()->addMonth(),
        ]));
        $user->setRelation('subscription', $subscription);
        $billing = Mockery::mock(StripeBillingService::class);
        $billing->shouldReceive('shouldStartFreshCheckout')->twice()->andReturn(false);
        $billing->shouldReceive('changeSubscriptionPlan')->twice()->with(Mockery::type(Transaction::class))->andReturn([]);
        $this->app->instance(StripeBillingService::class, $billing);

        foreach (['upgrade', 'downgrade'] as $type) {
            if ($type === 'downgrade') {
                $targetPlan->update(['price' => 19]);
            }
            $response = $this->actingAs($user)->post(route('subscribe', ['id' => $targetPlan->id, 'type' => $type]));
            $response->assertRedirect(route('user.settings.subscription.success', Transaction::latest('id')->firstOrFail()->checkout_id));
        }
    }

    public function test_expired_stripe_subscription_renew_starts_a_fresh_checkout_transaction(): void
    {
        $user = User::factory()->create([
            'address' => ['country' => 'Philippines'],
            'stripe_customer_id' => 'cus_' . uniqid(),
        ]);

        $plan = Plan::factory()->create([
            'price' => 29,
            'stripe_price_id' => 'price_daily_' . uniqid(),
        ]);

        $subscription = Subscription::withoutEvents(function () use ($user, $plan) {
            return Subscription::factory()->create([
                'user_id' => $user->id,
                'plan_id' => $plan->id,
                'status' => Subscription::STATUS_ACTIVE,
                'expiry_at' => now()->subDay(),
                'expired_at' => now()->subMinute(),
                'ended_at' => now()->subMinute(),
                'stripe_subscription_id' => 'sub_old_' . uniqid(),
                'stripe_status' => 'canceled',
                'current_period_end_at' => now()->subDay(),
                'cancel_at_period_end' => false,
            ]);
        });

        $user->setRelation('subscription', $subscription);

        $stripeBillingService = Mockery::mock(StripeBillingService::class);
        $stripeBillingService->shouldReceive('shouldStartFreshCheckout')
            ->once()
            ->with(Mockery::type(Subscription::class), 2)
            ->andReturn(true);
        $stripeBillingService->shouldNotReceive('changeSubscriptionPlan');
        $this->app->instance(StripeBillingService::class, $stripeBillingService);

        $response = $this->actingAs($user)
            ->post(route('subscribe', ['id' => $plan->id, 'type' => 'renew']));

        $transaction = Transaction::query()->latest('id')->first();

        $this->assertNotNull($transaction);
        $this->assertSame(2, $transaction->type);
        $this->assertSame($user->id, $transaction->user_id);
        $this->assertSame($plan->id, $transaction->plan_id);
        $response->assertRedirect(route('checkout.index', $transaction->checkout_id));
    }

    public function test_checkout_applies_a_pslab_coupon_to_the_stripe_subscription(): void
    {
        $user = User::factory()->create(['address' => null]);
        $plan = Plan::factory()->create(['price' => 29, 'stripe_price_id' => 'price_promo_test']);
        $service = Mockery::mock(StripeBillingService::class, [app(\App\Services\StripeTrustedUrlService::class)])->makePartial();
        $service->shouldReceive('getGateway')->andReturn((new PaymentGateway([
            'fees' => 0, 'credentials' => ['secret_key' => 'sk_test_fixture'],
        ]))->forceFill(['id' => 1]));
        $service->shouldReceive('ensureCustomer')->once()->with(Mockery::type(User::class))->andReturn('cus_promo_test');

        $client = Mockery::mock(ClientInterface::class);
        $client->shouldReceive('request')->once()
            ->withArgs(function ($method, $url, $headers, $params) {
                if ($method !== 'post' || $url !== 'https://api.stripe.com/v1/coupons') {
                    return false;
                }
                $this->assertSame(20.0, $params['percent_off']);
                $this->assertSame('once', $params['duration']);

                return true;
            })->andReturn(['{"object":"coupon","id":"coupon_local_test"}', 200, []]);

        ApiRequestor::setHttpClient($client);
        try {
            $transaction = $user->transactions()->create([
                'checkout_id' => 'local-coupon-checkout',
                'plan_id' => $plan->id, 'type' => 1, 'price' => 29, 'total' => 29,
            ]);
            $transaction->setRelation('coupon', (new Coupon(['code' => 'SAVE20', 'percentage' => 20]))->forceFill(['id' => 1]));
            $sessionId = 'cs_local_coupon_test';
            $client->shouldReceive('request')->once()
                ->withArgs(function ($method, $url, $headers, $params) {
                    if ($method !== 'post' || $url !== 'https://api.stripe.com/v1/checkout/sessions') {
                        return false;
                    }
                    $this->assertSame('subscription', $params['mode']);
                    $this->assertSame([['price' => 'price_promo_test', 'quantity' => 1]], $params['line_items']);
                    $this->assertSame([['coupon' => 'coupon_local_test']], $params['discounts']);
                    $this->assertArrayNotHasKey('allow_promotion_codes', $params);

                    return true;
                })->andReturn([json_encode([
                    'object' => 'checkout.session', 'id' => $sessionId,
                    'url' => 'https://checkout.stripe.com/' . $sessionId,
                ]), 200, []]);

            $this->assertSame($sessionId, $service->createCheckoutSession($transaction)->id);
            $this->assertSame($sessionId, $transaction->fresh()->stripe_checkout_session_id);
        } finally {
            ApiRequestor::setHttpClient(null);
        }
    }

    public function test_first_paid_checkout_collects_a_card_and_can_only_complete_one_trial(): void
    {
        $this->withoutExceptionHandling();

        $user = User::factory()->create([
            'address' => ['country' => 'Philippines'],
            'stripe_customer_id' => 'cus_trial_test',
        ]);
        $plan = Plan::factory()->create([
            'price' => 29,
            'stripe_price_id' => 'price_trial_test',
            'trial_days' => 7,
        ]);
        require_once database_path('migrations/2022_01_08_213840_create_payment_gateways_table.php');
        (new \CreatePaymentGatewaysTable())->up();
        DB::connection()->getPdo()->sqliteCreateFunction('JSON_CONTAINS', fn ($values, $required) => !array_diff(json_decode($required, true), json_decode($values, true)), 2);
        $gateway = DB::table('payment_gateways')->insertGetId([
            'name' => 'Stripe', 'alias' => 'stripe_checkout', 'handler' => StripeCheckoutController::class,
            'logo' => 'stripe.svg', 'fees' => 2, 'min' => 1, 'status' => 1,
            'supported_currencies' => '["USD"]', 'credentials' => '{"secret_key":"sk_test_fixture"}',
        ]);
        $country = DB::table('countries')->insertGetId(['code' => 'PH', 'name' => 'Philippines']);
        $service = app(StripeBillingService::class);

        $guestButton = planButton($plan, 7);
        $this->assertStringContainsString('Start 7-Day Free Trial', $guestButton);
        $this->assertStringContainsString(e(route('login', ['return_to' => route('pricing')])), $guestButton);
        $this->actingAs($user);
        $this->assertStringContainsString('Start 7-Day Free Trial', planButton($plan, 7));

        $startCheckout = function () use ($user, $plan) {
            $response = $this->actingAs($user)->post(route('subscribe', ['id' => $plan->id, 'type' => 'subscribe']));
            $transaction = Transaction::query()->latest('id')->firstOrFail();
            $response->assertRedirect(route('checkout.index', $transaction->checkout_id));

            return $transaction;
        };

        $first = $startCheckout();
        $second = $startCheckout();
        $this->assertSame(7, $first->trial_days);
        $this->assertSame(7, $second->trial_days);

        $client = Mockery::mock(ClientInterface::class);
        $client->shouldReceive('request')->twice()->with('get', 'https://api.stripe.com/v1/customers/cus_trial_test', Mockery::any(), Mockery::any(), false)
            ->andReturn(['{"object":"customer","id":"cus_trial_test"}', 200, []]);
        $sessionResponse = fn ($id, $status) => [json_encode([
            'object' => 'checkout.session', 'id' => $id, 'status' => $status, 'url' => 'https://checkout.stripe.com/' . $id,
        ]), 200, []];
        foreach ([$first, $second] as $index => $transaction) {
            $client->shouldReceive('request')->once()->withArgs(function ($method, $url, $headers, $params) use ($transaction) {
                return $method === 'post' && str_ends_with($url, '/v1/checkout/sessions')
                    && in_array('Idempotency-Key: plan-trial-hosted-' . $transaction->checkout_id, $headers, true)
                    && $params['payment_method_types'] === ['card']
                    && $params['payment_method_collection'] === 'always'
                    && $params['mode'] === 'subscription'
                    && $params['line_items'] === [['price' => 'price_trial_test', 'quantity' => 1]]
                    && $params['subscription_data']['trial_period_days'] === 7
                    && $params['subscription_data']['trial_settings']['end_behavior']['missing_payment_method'] === 'cancel'
                    && $params['metadata']['checkout_purpose'] === 'hosted_subscription_trial'
                    && $params['subscription_data']['metadata'] === $params['metadata'];
            })->andReturn($sessionResponse('cs_trial_' . $index, 'open'));
        }
        $client->shouldReceive('request')->twice()->with('get', 'https://api.stripe.com/v1/checkout/sessions/cs_trial_0', Mockery::any(), Mockery::any(), false)
            ->andReturn($sessionResponse('cs_trial_0', 'open'));
        $client->shouldReceive('request')->once()->with('post', 'https://api.stripe.com/v1/checkout/sessions/cs_trial_0/expire', Mockery::any(), Mockery::any(), false)
            ->andReturn($sessionResponse('cs_trial_0', 'expired'));

        ApiRequestor::setHttpClient($client);
        try {
            $checkout = route('checkout.index', $first->checkout_id, false);
            $submit = route('checkout.proccess', $first->checkout_id, false);
            $browserCookie = StripeBillingService::TRIAL_BROWSER_COOKIE;
            $checkoutView = Mockery::mock(ViewContract::class);
            $checkoutView->shouldReceive('render')->once()->andReturn('Checkout');
            View::partialMock()->shouldReceive('make')->once()->with('user.checkout', Mockery::type('array'), [])->andReturn($checkoutView);
            $response = $this->get('https://pscriptlab.test' . $checkout)->assertOk()->assertCookie($browserCookie);
            $issuedCookie = $response->getCookie($browserCookie);
            $this->assertTrue($issuedCookie->isHttpOnly());
            $this->assertTrue($issuedCookie->isSecure());
            $token = $issuedCookie->getValue();
            $this->assertMatchesRegularExpression('/\A[a-f0-9]{64}\z/', $token);

            $billing = [
                'firstname' => 'Trial', 'lastname' => 'Tester', 'address_1' => 'Example Street',
                'city' => 'Manila', 'state' => 'Metro Manila', 'zip' => '1000',
                'country' => $country, 'payment_method' => $gateway,
            ];
            $fingerprint = str_repeat('a', 32);
            $this->from($checkout)->withUnencryptedCookie($browserCookie, str_repeat('b', 64))
                ->post($submit, $billing + ['trial_browser_fingerprint' => $fingerprint])->assertRedirect($checkout);
            $this->assertNull($first->fresh()->stripe_checkout_session_id);

            $this->withUnencryptedCookie($browserCookie, $response->getCookie($browserCookie, false)->getValue())
                ->post($submit, $billing)->assertRedirect('https://checkout.stripe.com/cs_trial_0');
            $tokenHash = hash_hmac('sha256', 'stripe-trial:browser-token:' . $token, config('app.key'));
            $this->assertSame($tokenHash, $first->fresh()->trial_browser_hash);
            $this->assertSame('cs_trial_0', $service->createCheckoutSession($first, $token, $fingerprint)->id);
            $this->assertSame('cs_trial_1', $service->createCheckoutSession($second, $token, $fingerprint)->id);
            $this->assertTrue($first->fresh()->isCancelled());
            $this->assertEquals(0, $second->fresh()->fees);
            $this->assertSame(hash_hmac('sha256', 'stripe-trial:browser:' . $fingerprint, config('app.key')), $second->fresh()->trial_browser_hash);
            $this->assertSame($tokenHash, $second->fresh()->trial_browser_token_hash);
            $this->assertDatabaseCount('stripe_trial_claims', 0);
            $second->update(['status' => Transaction::STATUS_PAID, 'total' => 0]);
            $this->assertSame(0, $startCheckout()->trial_days);
            $groups = collect([['plans' => collect([$plan])]]);
            $this->assertTrue(app(PlanDisplayService::class)->getPricingTrialDays($groups, $user)->isEmpty());
            $this->assertStringContainsString('Subscribe Now', planButton($plan, 0));
        } finally {
            ApiRequestor::setHttpClient(null);
        }
    }

    public function test_pricing_and_checkout_agree_for_zero_day_and_unavailable_trials(): void
    {
        $user = User::factory()->create(['address' => ['country' => 'Philippines']]);
        $plan = Plan::factory()->create(['price' => 29, 'stripe_price_id' => 'price_fixture', 'trial_days' => 0]);
        $gateway = (new PaymentGateway(['status' => 1, 'credentials' => ['secret_key' => 'sk_test_fixture']]))
            ->forceFill(['supported_currencies' => [settings('currency')->code], 'min' => 1]);
        $service = Mockery::mock(StripeBillingService::class, [app(\App\Services\StripeTrustedUrlService::class)])->makePartial();
        $service->shouldReceive('getGateway')->andReturn($gateway);
        $this->app->instance(StripeBillingService::class, $service);

        foreach ([[0, 1], [7, 50], [7, 1]] as [$days, $minimum]) {
            $plan->update(['trial_days' => $days]);
            $gateway->min = $minimum;
            $expected = $minimum <= 29 ? $days : 0;
            $groups = collect([['plans' => collect([$plan])]]);
            $this->assertSame($expected, app(PlanDisplayService::class)->getPricingTrialDays($groups, $user)->get($plan->id, 0));
            $this->actingAs($user)->post(route('subscribe', ['id' => $plan->id, 'type' => 'subscribe']))->assertRedirect();
            $this->assertSame($expected, $user->transactions()->latest('id')->firstOrFail()->trial_days);
        }

        $trial = $user->transactions()->latest('id')->firstOrFail();
        $plan->update(['trial_days' => 0]);
        $this->get(route('checkout.index', $trial->checkout_id))->assertRedirect(route('pricing'));

        $plan->update(['trial_days' => 7]);
        $this->post(route('subscribe', ['id' => $plan->id, 'type' => 'subscribe']), ['without_trial' => '1'])->assertRedirect();
        $this->assertSame(0, $user->transactions()->latest('id')->firstOrFail()->trial_days);
    }

    public function test_verified_trial_rejects_reused_browser_or_card_before_creating_a_subscription(): void
    {
        $plan = Plan::factory()->create(['price' => 29, 'stripe_price_id' => 'price_verified_trial', 'trial_days' => 7]);
        $webhookSecret = 'whsec_verified_trial_fixture';
        $service = Mockery::mock(StripeBillingService::class, [app(\App\Services\StripeTrustedUrlService::class)])->makePartial();
        $service->shouldReceive('getGateway')->andReturn(new PaymentGateway([
            'credentials' => ['secret_key' => 'sk_test_fixture', 'webhook_secret' => $webhookSecret],
        ]));
        $this->app->instance(StripeBillingService::class, $service);
        $client = Mockery::mock(ClientInterface::class);
        $sessions = [];
        $transactions = [];
        foreach ([
            'first' => ['a', 'same', 'a'],
            'reused_card' => ['b', 'same', 'b'],
            'reused_browser' => ['a', 'other', 'c'],
            'reused_cookie' => ['d', 'different', 'a'],
            'missing_card' => ['e', null, null],
        ] as $key => [$browser, $card, $token]) {
            $customer = 'cus_' . $key;
            $user = User::factory()->create(['stripe_customer_id' => $customer]);
            $transaction = $user->transactions()->create([
                'checkout_id' => 'verified-trial-' . $key, 'plan_id' => $plan->id, 'type' => 1,
                'price' => 29, 'total' => 29, 'trial_days' => 7, 'payer_id' => $customer,
                'stripe_checkout_session_id' => 'cs_' . $key, 'status' => Transaction::STATUS_PENDING,
            ]);
            $transaction->forceFill([
                'trial_browser_hash' => hash_hmac('sha256', 'stripe-trial:browser:' . str_repeat($browser, 32), config('app.key')),
                'trial_browser_token_hash' => $token === null ? null : hash_hmac('sha256', 'stripe-trial:browser-token:' . str_repeat($token, 64), config('app.key')),
            ])->save();
            $transactions[$key] = $transaction;
            $sessions[$key] = [
                'id' => 'cs_' . $key, 'object' => 'checkout.session', 'mode' => 'setup', 'status' => 'complete', 'customer' => $customer,
                'setup_intent' => 'seti_' . $key,
                'metadata' => ['transaction_id' => (string) $transaction->id, 'checkout_purpose' => 'subscription_trial',
                    'trial_price_id' => 'price_verified_trial', 'trial_tax_rate_id' => 'txr_fixture', 'trial_coupon_id' => 'coupon_fixture'],
            ];

            $client->shouldReceive('request')->once()->with('get', 'https://api.stripe.com/v1/setup_intents/seti_' . $key, Mockery::any(), Mockery::any(), false)
                ->andReturn([json_encode(['id' => 'seti_' . $key, 'object' => 'setup_intent', 'status' => 'succeeded',
                    'customer' => $customer, 'payment_method' => 'pm_' . $key]), 200, []]);
            $client->shouldReceive('request')->once()->with('get', 'https://api.stripe.com/v1/payment_methods/pm_' . $key, Mockery::any(), Mockery::any(), false)
                ->andReturn([json_encode(['id' => 'pm_' . $key, 'object' => 'payment_method', 'type' => 'card',
                    'customer' => $customer, 'card' => ['fingerprint' => $card]]), 200, []]);
        }

        $client->shouldReceive('request')->once()->withArgs(function ($method, $url, $headers, $params) {
            return $method === 'post' && str_ends_with($url, '/v1/subscriptions')
                && in_array('Idempotency-Key: plan-trial-subscription-verified-trial-first', $headers, true)
                && $params['customer'] === 'cus_first' && $params['default_payment_method'] === 'pm_first'
                && $params['trial_period_days'] === 7
                && $params['trial_settings']['end_behavior']['missing_payment_method'] === 'cancel'
                && $params['items'] === [['price' => 'price_verified_trial', 'quantity' => 1]]
                && $params['default_tax_rates'] === ['txr_fixture'] && $params['discounts'] === [['coupon' => 'coupon_fixture']];
        })->andReturn(['{"id":"sub_verified","object":"subscription","status":"trialing"}', 200, []]);

        ApiRequestor::setHttpClient($client);
        try {
            $payload = json_encode(['id' => 'evt_verified_trial', 'object' => 'event', 'type' => 'checkout.session.completed',
                'data' => ['object' => $sessions['first']]], JSON_THROW_ON_ERROR);
            $timestamp = time();
            $signature = hash_hmac('sha256', $timestamp . '.' . $payload, $webhookSecret);
            $this->call('POST', route('stripe.webhook'), [], [], [], [
                'CONTENT_TYPE' => 'application/json', 'HTTP_STRIPE_SIGNATURE' => "t={$timestamp},v1={$signature}",
            ], $payload)->assertOk();
            $this->assertSame('sub_verified', $service->handleCheckoutSessionCompleted($sessions['first']));
            $this->assertFalse($service->isEligibleForTrial($transactions['first']->user));
            foreach ([['reused_browser', 'c', 'a'], ['reused_cookie', 'a', 'd']] as [$key, $token, $browser]) {
                try {
                    $service->createCheckoutSession($transactions[$key], str_repeat($token, 64), str_repeat($browser, 32));
                    $this->fail('A second checkout started from a browser that already claimed a trial.');
                } catch (\RuntimeException $exception) {
                    $this->assertStringContainsString('already used a free trial', $exception->getMessage());
                }
            }
            foreach (['reused_card', 'reused_browser', 'reused_cookie', 'missing_card'] as $key) {
                $this->assertNull($service->handleCheckoutSessionCompleted($sessions[$key]));
                $this->assertTrue($transactions[$key]->fresh()->isCancelled());
            }
            $this->assertDatabaseCount('stripe_trial_claims', 1);
            $this->assertDatabaseHas('stripe_trial_claims', [
                'transaction_id' => $transactions['first']->id, 'stripe_subscription_id' => 'sub_verified',
                'browser_token_hash' => $transactions['first']->trial_browser_token_hash,
                'card_hash' => hash_hmac('sha256', 'stripe-trial:card:same', config('app.key')),
            ]);
        } finally {
            ApiRequestor::setHttpClient(null);
        }
    }

    public function test_hosted_trial_gates_access_and_reconciles_out_of_order_stripe_webhooks(): void
    {
        $this->mock(ScriptAccessService::class)->shouldReceive('synchronizeWithSubscription')->with(Mockery::type('int'));
        foreach ([
            '2021_10_03_000000_create_languages_table.php' => \CreateLanguagesTable::class,
            '2021_12_01_100425_create_admin_notifications_table.php' => \CreateAdminNotificationsTable::class,
            '2022_04_03_220038_create_mail_templates_table.php' => \CreateMailTemplatesTable::class,
        ] as $file => $migration) {
            require_once database_path('migrations/' . $file);
            (new $migration)->up();
        }

        $user = User::factory()->create(['address' => ['country' => 'Philippines'], 'stripe_customer_id' => 'cus_trial']);
        $plan = Plan::factory()->create(['price' => 29, 'stripe_price_id' => 'price_trial', 'trial_days' => 7]);
        $webhookSecret = 'whsec_trial_fixture';
        $service = Mockery::mock(StripeBillingService::class, [app(\App\Services\StripeTrustedUrlService::class)])->makePartial();
        $service->shouldReceive('getGateway')->andReturn((new PaymentGateway([
            'credentials' => ['secret_key' => 'sk_test_fixture', 'webhook_secret' => $webhookSecret],
        ]))->forceFill(['status' => 1, 'supported_currencies' => [settings('currency')->code]]));
        $this->app->instance(StripeBillingService::class, $service);
        $this->actingAs($user)->post(route('subscribe', ['id' => $plan->id, 'type' => 'subscribe']))->assertRedirect();
        $transaction = $user->transactions()->sole();
        $this->assertSame(7, $transaction->trial_days);
        $transaction->forceFill([
            'payer_id' => 'cus_trial', 'stripe_checkout_session_id' => 'cs_trial',
            'trial_browser_hash' => str_repeat('a', 64), 'trial_browser_token_hash' => str_repeat('b', 64),
        ])->save();

        $trialStart = now()->startOfSecond();
        $trialEnd = $trialStart->copy()->addDays(7);
        $paidEnd = $trialEnd->copy()->addMonth();
        $stripeSubscription = [
            'object' => 'subscription', 'id' => 'sub_trial', 'customer' => 'cus_trial', 'status' => 'trialing',
            'trial_start' => $trialStart->timestamp, 'trial_end' => $trialEnd->timestamp, 'default_payment_method' => 'pm_trial_card',
            'items' => ['data' => [['id' => 'si_trial', 'price' => ['id' => 'price_trial']]]],
            'metadata' => [
                'user_id' => (string) $user->id, 'transaction_id' => (string) $transaction->id,
                'checkout_id' => $transaction->checkout_id, 'checkout_purpose' => 'hosted_subscription_trial',
            ],
        ];
        $paidSubscription = array_replace($stripeSubscription, [
            'status' => 'active', 'current_period_start' => $trialEnd->timestamp, 'current_period_end' => $paidEnd->timestamp,
        ]);
        $client = Mockery::mock(ClientInterface::class);
        $failedSubscription = array_replace($paidSubscription, ['status' => 'past_due']);
        $client->shouldReceive('request')->times(8)
            ->with('get', 'https://api.stripe.com/v1/subscriptions/sub_trial', Mockery::any(), Mockery::any(), false)
            ->andReturn(
                [json_encode($stripeSubscription), 200, []],
                [json_encode($stripeSubscription), 200, []],
                [json_encode($stripeSubscription), 200, []],
                [json_encode($stripeSubscription), 200, []],
                [json_encode($failedSubscription), 200, []],
                [json_encode($paidSubscription), 200, []]
            );

        $deliver = function (string $type, array $object) use ($webhookSecret): void {
            $payload = json_encode(['id' => 'evt_' . $object['id'], 'object' => 'event', 'type' => $type,
                'data' => ['object' => $object]], JSON_THROW_ON_ERROR);
            $timestamp = time();
            $signature = hash_hmac('sha256', $timestamp . '.' . $payload, $webhookSecret);
            $this->call('POST', route('stripe.webhook'), [], [], [], [
                'CONTENT_TYPE' => 'application/json', 'HTTP_STRIPE_SIGNATURE' => "t={$timestamp},v1={$signature}",
            ], $payload)->assertOk();
        };
        $invoice = [
            'object' => 'invoice', 'customer' => 'cus_trial', 'status' => 'paid',
            'parent' => ['type' => 'subscription_details', 'subscription_details' => ['subscription' => 'sub_trial']],
        ];
        $trialInvoice = $invoice + ['id' => 'in_trial', 'billing_reason' => 'subscription_create', 'subtotal' => 0, 'total' => 0];
        $client->shouldReceive('request')->once()
            ->with('get', 'https://api.stripe.com/v1/payment_methods/pm_trial_card', Mockery::any(), Mockery::any(), false)
            ->andReturn(['{"object":"payment_method","id":"pm_trial_card","type":"card","customer":"cus_trial","card":{"fingerprint":"hosted-trial-card"}}', 200, []]);
        $client->shouldReceive('request')->once()
            ->with('get', 'https://api.stripe.com/v1/invoices/in_trial', Mockery::any(), Mockery::any(), false)
            ->andReturn([json_encode($trialInvoice), 200, []]);

        ApiRequestor::setHttpClient($client);
        try {
            $deliver('customer.subscription.created', $stripeSubscription);
            $deliver('invoice.paid', $trialInvoice);
            $this->assertDatabaseCount('subscriptions', 0);
            $this->assertDatabaseCount('stripe_trial_claims', 0);

            $deliver('checkout.session.completed', ['object' => 'checkout.session', 'id' => 'cs_trial',
                'status' => 'complete', 'mode' => 'subscription', 'payment_status' => 'no_payment_required', 'customer' => 'cus_trial',
                'subscription' => 'sub_trial', 'invoice' => 'in_trial', 'metadata' => $stripeSubscription['metadata']]);
            $this->assertDatabaseHas('stripe_trial_claims', [
                'transaction_id' => $transaction->id, 'stripe_subscription_id' => 'sub_trial',
                'card_hash' => hash_hmac('sha256', 'stripe-trial:card:hosted-trial-card', config('app.key')),
            ]);

            $trial = $user->subscription()->sole();
            $this->assertSame('trialing', $trial->stripe_status);
            $this->assertTrue($trial->isActive());
            $this->assertSame($trialEnd->timestamp, $trial->getEffectiveAccessEndDate()->timestamp);
            $this->assertSame($trialStart->timestamp, $trial->stripe_trial_start_at->timestamp);
            $this->assertSame($trialEnd->timestamp, $trial->stripe_trial_end_at->timestamp);
            $this->assertSame('pm_trial_card', $trial->default_payment_method_id);
            $this->assertTrue($transaction->fresh()->isPaid());
            $this->assertEquals(0, $transaction->fresh()->total);
            $this->assertFalse($service->isEligibleForTrial($user->fresh()));

            $firstCharge = $invoice + ['id' => 'in_first_charge', 'billing_reason' => 'subscription_cycle', 'subtotal' => 2900, 'total' => 2900];
            $failedCharge = array_replace($firstCharge, ['status' => 'open', 'created' => $trialEnd->timestamp]);
            $deliver('invoice.payment_failed', $failedCharge);
            $this->assertTrue($trial->fresh()->isOverdue());
            $this->assertSame(0, $user->transactions()->where('stripe_invoice_id', 'in_first_charge')->count());

            $deliver('invoice.paid', $firstCharge);
            $deliver('invoice.paid', $firstCharge);
            $deliver('customer.subscription.created', $stripeSubscription);
            $deliver('invoice.payment_failed', $failedCharge);

            $paid = $trial->fresh();
            $this->assertSame('active', $paid->stripe_status);
            $this->assertNull($paid->overdue_started_at);
            $this->assertSame($paidEnd->timestamp, $paid->getEffectiveAccessEndDate()->timestamp);
            $this->assertSame($trialEnd->timestamp, $paid->current_period_start_at->timestamp);
            $this->assertSame($trialEnd->timestamp, $paid->stripe_trial_end_at->timestamp);
            $this->assertSame('in_trial', $transaction->fresh()->stripe_invoice_id);
            $renewal = $user->transactions()->where('stripe_invoice_id', 'in_first_charge')->sole();
            $this->assertTrue($renewal->isPaid());
            $this->assertEquals(29, $renewal->total);
        } finally {
            ApiRequestor::setHttpClient(null);
        }
    }

    public function test_hosted_trial_cancels_a_reused_card_without_granting_access(): void
    {
        $first = User::factory()->create();
        $second = User::factory()->create(['stripe_customer_id' => 'cus_rejected']);
        $plan = Plan::factory()->create(['price' => 29, 'stripe_price_id' => 'price_trial', 'trial_days' => 7]);
        $trial = $second->transactions()->create([
            'checkout_id' => 'rejected-hosted-trial', 'plan_id' => $plan->id, 'type' => 1,
            'price' => 29, 'total' => 29, 'trial_days' => 7, 'payer_id' => 'cus_rejected',
            'stripe_checkout_session_id' => 'cs_rejected', 'status' => Transaction::STATUS_PENDING,
        ]);
        $trial->forceFill([
            'trial_browser_hash' => str_repeat('d', 64), 'trial_browser_token_hash' => str_repeat('e', 64),
            'created_at' => now()->subHours(2),
        ])->save();
        DB::table('stripe_trial_claims')->insert([
            'transaction_id' => $trial->id + 1, 'user_id' => $first->id, 'browser_hash' => str_repeat('a', 64),
            'card_hash' => hash_hmac('sha256', 'stripe-trial:card:already-used', config('app.key')),
            'stripe_subscription_id' => 'sub_first', 'created_at' => now(),
        ]);
        $secret = 'whsec_hosted_trial_fixture';
        $service = Mockery::mock(StripeBillingService::class, [app(\App\Services\StripeTrustedUrlService::class)])->makePartial();
        $service->shouldReceive('getGateway')->andReturn(new PaymentGateway([
            'credentials' => ['secret_key' => 'sk_test_fixture', 'webhook_secret' => $secret],
        ]));
        $this->app->instance(StripeBillingService::class, $service);

        $metadata = [
            'checkout_purpose' => 'hosted_subscription_trial', 'checkout_id' => $trial->checkout_id,
            'transaction_id' => (string) $trial->id, 'user_id' => (string) $second->id,
        ];
        $subscription = [
            'id' => 'sub_rejected', 'object' => 'subscription', 'customer' => 'cus_rejected', 'status' => 'trialing',
            'default_payment_method' => 'pm_reused', 'metadata' => $metadata,
        ];
        $session = [
            'id' => 'cs_rejected', 'object' => 'checkout.session', 'status' => 'complete', 'mode' => 'subscription',
            'subscription' => 'sub_rejected', 'customer' => 'cus_rejected', 'metadata' => $metadata,
        ];
        $canceled = [json_encode(array_replace($subscription, ['status' => 'canceled'])), 200, []];
        $client = Mockery::mock(ClientInterface::class);
        $client->shouldReceive('request')->twice()
            ->with('get', 'https://api.stripe.com/v1/checkout/sessions/cs_rejected', Mockery::any(), Mockery::any(), false)
            ->andReturn([json_encode(array_replace($session, ['status' => 'open'])), 200, []], [json_encode($session), 200, []]);
        $client->shouldReceive('request')->times(3)
            ->with('get', 'https://api.stripe.com/v1/subscriptions/sub_rejected', Mockery::any(), Mockery::any(), false)
            ->andReturn([json_encode($subscription), 200, []], [json_encode($subscription), 200, []], $canceled);
        $client->shouldReceive('request')->twice()
            ->with('get', 'https://api.stripe.com/v1/payment_methods/pm_reused', Mockery::any(), Mockery::any(), false)
            ->andReturn(['{"object":"payment_method","id":"pm_reused","type":"card","customer":"cus_rejected","card":{"fingerprint":"already-used"}}', 200, []]);
        $client->shouldReceive('request')->twice()
            ->with('delete', 'https://api.stripe.com/v1/subscriptions/sub_rejected', Mockery::any(), ['invoice_now' => 'false', 'prorate' => 'false'], false)
            ->andReturn(['{"error":{"type":"api_error","message":"Temporary cancellation failure"}}', 500, []], $canceled);

        $payload = json_encode(['id' => 'evt_rejected', 'object' => 'event', 'type' => 'checkout.session.completed',
            'data' => ['object' => $session]], JSON_THROW_ON_ERROR);
        $timestamp = time();
        $signature = hash_hmac('sha256', $timestamp . '.' . $payload, $secret);
        $deliver = fn () => $this->call('POST', route('stripe.webhook'), [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_STRIPE_SIGNATURE' => "t={$timestamp},v1={$signature}",
        ], $payload);
        ApiRequestor::setHttpClient($client);
        try {
            $this->artisan('transactions:unpaid-delete')->assertSuccessful();
            $this->assertTrue($trial->fresh()->isPending());
            $deliver()->assertStatus(500);
            $this->assertTrue($trial->fresh()->isPending());

            $this->artisan('transactions:unpaid-delete')->assertSuccessful();
            $this->assertTrue($trial->fresh()->isCancelled());
            $deliver()->assertOk();
            $this->assertDatabaseMissing('stripe_trial_claims', ['transaction_id' => $trial->id]);
            $this->assertDatabaseCount('subscriptions', 0);
        } finally {
            ApiRequestor::setHttpClient(null);
        }
    }

    protected function bootTransactionsTable(): void
    {
        Schema::dropIfExists('transactions');

        Schema::create('transactions', function (Blueprint $table) {
            $table->id();
            $table->string('checkout_id')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('plan_id')->constrained()->cascadeOnDelete();
            $table->json('details_before_discount')->nullable();
            $table->json('details_after_discount')->nullable();
            $table->decimal('price', 10, 2);
            $table->decimal('tax', 10, 2)->default(0);
            $table->decimal('fees', 10, 2)->default(0);
            $table->decimal('total', 10, 2);
            $table->unsignedBigInteger('payment_gateway_id')->nullable();
            $table->string('payment_id')->nullable();
            $table->string('stripe_checkout_session_id')->nullable();
            $table->string('stripe_invoice_id')->nullable();
            $table->string('stripe_payment_intent_id')->nullable();
            $table->string('payer_id')->nullable();
            $table->string('payer_email')->nullable();
            $table->unsignedTinyInteger('type');
            $table->unsignedTinyInteger('status')->default(Transaction::STATUS_UNPAID);
            $table->boolean('is_viewed')->default(false);
            $table->timestamps();
        });
    }

    protected function bootTaxTables(): void
    {
        Schema::dropIfExists('taxes');
        Schema::dropIfExists('countries');

        Schema::create('countries', function (Blueprint $table) {
            $table->id();
            $table->string('code', 3);
            $table->string('name', 100);
            $table->string('capital', 100)->nullable();
            $table->string('continent', 100)->nullable();
            $table->string('continent_code', 10)->nullable();
            $table->string('phone', 10)->nullable();
            $table->string('currency', 10)->nullable();
            $table->string('symbol', 5)->nullable();
            $table->string('alpha_3', 10)->nullable();
            $table->timestamps();
        });

        Schema::create('taxes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('country_id')->nullable();
            $table->decimal('percentage', 10, 2)->default(0);
            $table->timestamps();
        });

        \DB::table('countries')->insert([
            'code' => 'PH',
            'name' => 'Philippines',
            'capital' => 'Manila',
            'continent' => 'Asia',
            'continent_code' => 'AS',
            'phone' => '63',
            'currency' => 'PHP',
            'symbol' => '₱',
            'alpha_3' => 'PHL',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
