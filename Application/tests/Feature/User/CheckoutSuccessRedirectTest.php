<?php

namespace Tests\Feature\User;

use App\Http\Middleware\EnsureEmailIsVerified;
use App\Http\Middleware\MaintenanceMode;
use App\Http\Middleware\OAuthDataComplete;
use App\Http\Middleware\TowFactorVerify;
use App\Models\Plan;
use App\Models\Settings;
use App\Models\Subscription;
use App\Models\Transaction;
use App\Models\User;
use App\Services\StripeBillingService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Mockery;
use Tests\Concerns\UsesMinimalBillingSchema;
use Tests\TestCase;

class CheckoutSuccessRedirectTest extends TestCase
{
    use UsesMinimalBillingSchema;

    protected function setUp(): void
    {
        // The minimal fixture has no CMS tables; do not reuse another test's provider boot probe.
        (new \ReflectionProperty(Settings::class, 'settingsTableExists'))->setValue(null, false);
        parent::setUp();
        $this->bootMinimalBillingSchema();
        $this->bootTransactionsTable();
        $this->bootPaymentGatewaysTable();
        Schema::create('extensions', function (Blueprint $table) {
            $table->id();
            $table->string('alias');
            $table->boolean('status')->default(false);
            $table->json('credentials')->nullable();
        });
        require_once database_path('migrations/2021_10_07_221832_create_settings_table.php');
        (new \CreateSettingsTable())->up();
        DB::table('settings')->insert(['key' => 'currency', 'value' => json_encode(['code' => 'USD', 'symbol' => '$'])]);
        Settings::flushCache();
        (new \ReflectionProperty(Settings::class, 'settingsTableExists'))->setValue(null, null);
        $this->withoutExceptionHandling();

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
        Settings::flushCache();
        (new \ReflectionProperty(Settings::class, 'settingsTableExists'))->setValue(null, null);
        DB::purge('sqlite');

        parent::tearDown();
    }

    public function test_subscription_success_displays_the_confirmed_purchase(): void
    {
        $user = User::factory()->create();
        $plan = Plan::factory()->create();

        $transaction = Transaction::create([
            'checkout_id' => sha1('checkout-success-' . microtime(true)),
            'user_id' => $user->id,
            'plan_id' => $plan->id,
            'details_before_discount' => [
                'price' => priceFormat(29),
                'tax' => priceFormat(0),
                'total' => priceFormat(29),
            ],
            'price' => 29,
            'tax' => 0,
            'fees' => 0,
            'total' => 29,
            'type' => 1,
            'status' => Transaction::STATUS_PAID,
        ]);

        $response = $this->actingAs($user)
            ->get(route('user.settings.subscription.success', $transaction->checkout_id));

        $response->assertOk()->assertViewIs('user.settings.subscription-success')
            ->assertViewHas('confirmed', true)
            ->assertViewHas('purchase', fn ($purchase) => $purchase['value'] === 29.0);
        preg_match('/<nav aria-label="breadcrumb">(.*?)<\/nav>/s', $response->getContent(), $breadcrumb);
        $this->assertStringNotContainsString($transaction->checkout_id, $breadcrumb[1]);
        $this->assertStringContainsString('Confirmation', $breadcrumb[1]);
    }

    public function test_stripe_subscription_success_syncs_then_displays_the_purchase(): void
    {
        $user = User::factory()->create();
        $plan = Plan::factory()->create([
            'stripe_price_id' => 'price_' . uniqid(),
        ]);

        $gatewayId = DB::table('payment_gateways')->insertGetId([
            'alias' => 'stripe_checkout',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $transaction = Transaction::create([
            'checkout_id' => sha1('stripe-checkout-success-' . microtime(true)),
            'user_id' => $user->id,
            'plan_id' => $plan->id,
            'payment_gateway_id' => $gatewayId,
            'payment_id' => 'cs_test_payment_' . uniqid(),
            'stripe_checkout_session_id' => 'cs_test_session_' . uniqid(),
            'details_before_discount' => [
                'price' => priceFormat(29),
                'tax' => priceFormat(0),
                'total' => priceFormat(29),
            ],
            'price' => 29,
            'tax' => 0,
            'fees' => 0,
            'total' => 29,
            'type' => 1,
            'status' => Transaction::STATUS_PAID,
        ]);

        $stripeBillingService = Mockery::mock(StripeBillingService::class);
        $stripeBillingService->shouldReceive('synchronizeCheckoutSessionById')
            ->once()
            ->with($transaction->stripe_checkout_session_id, $user->id)
            ->andReturnNull();
        $this->app->instance(StripeBillingService::class, $stripeBillingService);

        $response = $this->actingAs($user)
            ->get(route('user.settings.subscription.success', $transaction->checkout_id));

        $response->assertOk()->assertViewIs('user.settings.subscription-success')->assertViewHas('confirmed', true);
    }

    public function test_purchase_payload_uses_confirmed_discounted_amounts_and_no_private_payer_data(): void
    {
        $transaction = $this->purchase(['price' => 20, 'tax' => 2, 'fees' => 1, 'total' => 23,
            'payer_email' => 'private@example.test', 'payment_id' => 'private-payment-id']);
        DB::table('extensions')->insert([
            ['alias' => 'google_analytics', 'status' => true, 'credentials' => '{"measurement_id":"G-TEST"}'],
            ['alias' => 'meta_pixel', 'status' => true, 'credentials' => '{"pixel_id":"12345"}'],
        ]);

        $response = $this->actingAs($transaction->user)
            ->get(route('user.settings.subscription.success', $transaction->checkout_id));

        $response->assertOk()->assertSee('Thank you for your purchase')
            ->assertSee('G-TEST')->assertSee('12345')
            ->assertDontSee('private@example.test')->assertDontSee('private-payment-id');
        $purchase = $response->viewData('purchase');
        $this->assertSame('pslab-' . $transaction->checkout_id, $purchase['transaction_id']);
        $this->assertSame('USD', $purchase['currency']);
        $this->assertSame(20.0, $purchase['value']);
        $this->assertSame(2.0, $purchase['tax']);
        $this->assertSame(23.0, $purchase['total']);
        $this->assertSame(20.0, $purchase['items'][0]['price']);
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
    }

    public function test_pending_payment_has_no_purchase_event_even_if_query_parameters_claim_success(): void
    {
        $transaction = $this->purchase(['status' => Transaction::STATUS_PENDING]);

        $this->actingAs($transaction->user)
            ->get(route('user.settings.subscription.success', $transaction->checkout_id) . '?status=paid&value=999')
            ->assertOk()->assertViewHas('confirmed', false)->assertViewHas('purchase', null)
            ->assertSee('We are confirming your payment')->assertDontSee('Thank you for your purchase');

        $transaction->update(['status' => Transaction::STATUS_PAID]);
        $this->get(route('user.settings.subscription.success', $transaction->checkout_id))
            ->assertOk()->assertViewHas('confirmed', true)
            ->assertViewHas('purchase', fn ($purchase) => $purchase['value'] === 29.0);
    }

    public function test_unpaid_cancelled_unknown_and_other_users_transactions_cannot_show_success(): void
    {
        $this->withExceptionHandling();
        $user = User::factory()->create();
        foreach ([Transaction::STATUS_UNPAID, Transaction::STATUS_CANCELLED] as $status) {
            $transaction = $this->purchase(['user_id' => $user->id, 'status' => $status]);
            $this->actingAs($user)->get(route('user.settings.subscription.success', $transaction->checkout_id))->assertNotFound();
        }
        $transaction = $this->purchase();
        $this->actingAs($user)->get(route('user.settings.subscription.success', $transaction->checkout_id))->assertNotFound();
        $this->get(route('user.settings.subscription.success', 'unknown'))->assertNotFound();
    }

    public function test_guest_must_log_in_to_view_the_purchase(): void
    {
        $this->withExceptionHandling();
        $transaction = $this->purchase();
        $this->get(route('user.settings.subscription.success', $transaction->checkout_id))->assertRedirect(route('login'));
    }

    public function test_zero_value_checkouts_and_trial_setup_do_not_emit_purchase_events(): void
    {
        foreach ([['price' => 0, 'total' => 0], ['trial_days' => 7, 'stripe_invoice_id' => null]] as $attributes) {
            $transaction = $this->purchase($attributes);
            $this->actingAs($transaction->user)
                ->get(route('user.settings.subscription.success', $transaction->checkout_id))
                ->assertOk()->assertViewHas('purchase', null);
        }
        $transaction = $this->purchase(['price' => 0, 'total' => 0, 'trial_days' => 7, 'stripe_invoice_id' => 'in_trial']);
        $this->actingAs($transaction->user)
            ->get(route('user.settings.subscription.success', $transaction->checkout_id))
            ->assertOk()->assertSee('Your free trial is ready')->assertViewHas('purchase', null);
    }

    public function test_pending_stripe_checkout_syncs_even_when_the_user_already_has_an_active_subscription(): void
    {
        $transaction = $this->purchase(['status' => Transaction::STATUS_PENDING, 'stripe_checkout_session_id' => 'cs_pending']);
        $gateway = DB::table('payment_gateways')->insertGetId(['alias' => 'stripe_checkout']);
        $transaction->update(['payment_gateway_id' => $gateway]);
        Subscription::withoutEvents(fn () => Subscription::factory()->create([
            'user_id' => $transaction->user_id, 'plan_id' => $transaction->plan_id,
            'status' => Subscription::STATUS_ACTIVE, 'expiry_at' => now()->addMonth(),
        ]));
        $billing = Mockery::mock(StripeBillingService::class);
        $billing->shouldReceive('synchronizeCheckoutSessionById')->once()->with('cs_pending', $transaction->user_id)
            ->andReturnUsing(function () use ($transaction) {
                $transaction->update(['status' => Transaction::STATUS_PAID]);
                return null;
            });
        $this->app->instance(StripeBillingService::class, $billing);

        $this->actingAs($transaction->user)->get(route('user.settings.subscription.success', $transaction->checkout_id))
            ->assertOk()->assertViewHas('confirmed', true)->assertViewHas('purchase', fn ($purchase) => $purchase !== null);
    }

    public function test_start_trial_payload_requires_the_matching_confirmed_trial_and_never_counts_as_a_purchase(): void
    {
        $transaction = $this->purchase(['price' => 0, 'total' => 0, 'trial_days' => 7, 'stripe_invoice_id' => 'in_trial_confirmed']);
        $subscription = Subscription::withoutEvents(fn () => Subscription::factory()->create([
            'user_id' => $transaction->user_id, 'plan_id' => $transaction->plan_id,
            'status' => Subscription::STATUS_ACTIVE, 'expiry_at' => now()->addDays(7),
            'stripe_status' => 'trialing', 'latest_invoice_id' => 'in_trial_confirmed',
        ]));
        DB::table('extensions')->insert(['alias' => 'meta_pixel', 'status' => true, 'credentials' => '{"pixel_id":"12345"}']);
        $url = route('user.settings.subscription.success', $transaction->checkout_id);
        $this->actingAs($transaction->user)->get($url)
            ->assertOk()->assertViewHas('purchase', null)
            ->assertViewHas('trial', [
                'transaction_id' => 'pslab-trial-' . $transaction->checkout_id,
                'currency' => 'USD', 'value' => 0.0,
            ])->assertSee('"trial":{', false)->assertSee('12345');

        foreach ([['stripe_status' => 'active'], ['stripe_status' => 'canceled'], ['status' => Subscription::STATUS_CANCELLED], ['latest_invoice_id' => 'in_other'], ['plan_id' => Plan::factory()->create()->id]] as $changes) {
            $subscription->update(array_merge(['status' => Subscription::STATUS_ACTIVE, 'plan_id' => $transaction->plan_id, 'stripe_status' => 'trialing', 'latest_invoice_id' => 'in_trial_confirmed'], $changes));
            $this->get($url)->assertOk()->assertViewHas('trial', null);
        }
        $subscription->update(['status' => Subscription::STATUS_ACTIVE, 'plan_id' => $transaction->plan_id, 'stripe_status' => 'trialing', 'latest_invoice_id' => 'in_trial_confirmed']);
        foreach ([['status' => Transaction::STATUS_PENDING], ['trial_days' => 0], ['stripe_invoice_id' => null], ['total' => 29]] as $changes) {
            $transaction->update(array_merge(['status' => Transaction::STATUS_PAID, 'trial_days' => 7, 'stripe_invoice_id' => 'in_trial_confirmed', 'total' => 0], $changes));
            $this->get($url)->assertOk()->assertViewHas('trial', null);
        }
    }

    public function test_stripe_plan_change_waits_for_its_invoice_without_using_a_subscription_id_as_a_checkout_session(): void
    {
        $gateway = DB::table('payment_gateways')->insertGetId(['alias' => 'stripe_checkout']);
        $transaction = $this->purchase(['status' => Transaction::STATUS_PENDING, 'payment_gateway_id' => $gateway,
            'payment_id' => 'sub_plan_change', 'type' => 3]);
        $billing = Mockery::mock(StripeBillingService::class);
        $billing->shouldNotReceive('synchronizeCheckoutSessionById');
        $this->app->instance(StripeBillingService::class, $billing);

        $this->actingAs($transaction->user)->get(route('user.settings.subscription.success', $transaction->checkout_id))
            ->assertOk()->assertViewHas('confirmed', false)->assertViewHas('purchase', null);
    }

    protected function purchase(array $attributes = []): Transaction
    {
        return Transaction::create(array_merge([
            'checkout_id' => sha1(uniqid('purchase', true)),
            'user_id' => User::factory()->create()->id,
            'plan_id' => Plan::factory()->create()->id,
            'price' => 29, 'tax' => 0, 'fees' => 0, 'total' => 29,
            'type' => 1, 'status' => Transaction::STATUS_PAID,
        ], $attributes));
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
            $table->unsignedInteger('trial_days')->default(0);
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

    protected function bootPaymentGatewaysTable(): void
    {
        Schema::dropIfExists('payment_gateways');

        Schema::create('payment_gateways', function (Blueprint $table) {
            $table->id();
            $table->string('alias')->unique();
            $table->timestamps();
        });
    }
}
