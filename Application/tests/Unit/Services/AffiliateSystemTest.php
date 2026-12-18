<?php

namespace Tests\Unit\Services;

use App\Models\AffiliateCommission;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\Transaction;
use App\Models\User;
use App\Services\AffiliateCommissionService;
use App\Services\AffiliateSettingsService;
use App\Services\ReferralTrackingService;
use App\Services\StripeBillingService;
use App\Services\StripeTrustedUrlService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\UsesMinimalAffiliateSchema;
use Tests\TestCase;

class AffiliateSystemTest extends TestCase
{
    use UsesMinimalAffiliateSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bootMinimalAffiliateSchema();
    }

    public function test_user_gets_unique_referral_code(): void
    {
        $first = User::create(['email' => 'first@example.com']);
        $second = User::create(['email' => 'second@example.com']);

        $this->assertNotEmpty($first->fresh()->referral_code);
        $this->assertNotEmpty($second->fresh()->referral_code);
        $this->assertNotSame($first->fresh()->referral_code, $second->fresh()->referral_code);
    }

    public function test_user_who_registers_with_valid_cookie_gets_referrer_id(): void
    {
        $referrer = User::create(['email' => 'affiliate@example.com']);
        $user = User::create(['email' => 'new@example.com']);

        $request = Request::create('/register', 'POST', [], [
            ReferralTrackingService::COOKIE_NAME => $referrer->referral_code,
        ]);

        app(ReferralTrackingService::class)->bindReferrerToUser($user, $request);

        $this->assertSame($referrer->id, $user->fresh()->referrer_id);
        $this->assertNotNull($user->fresh()->referred_at);
    }

    public function test_user_who_registers_without_valid_cookie_does_not_get_referrer_id(): void
    {
        $user = User::create(['email' => 'new@example.com']);
        $request = Request::create('/register', 'POST');

        app(ReferralTrackingService::class)->bindReferrerToUser($user, $request);

        $this->assertNull($user->fresh()->referrer_id);
    }

    public function test_user_registered_under_referrer_still_credits_after_later_subscription(): void
    {
        $affiliate = User::create(['email' => 'affiliate@example.com']);
        $referred = User::create([
            'email' => 'referred@example.com',
            'referrer_id' => $affiliate->id,
            'referred_at' => Carbon::now()->subDays(100),
        ]);
        $plan = $this->createPlan();
        $subscription = Subscription::create([
            'user_id' => $referred->id,
            'plan_id' => $plan->id,
            'status' => 1,
            'expiry_at' => Carbon::now()->addMonth(),
        ]);
        $transaction = $this->createPaidTransaction($referred, $plan, 'pay_late_1', 99.00, now()->subDays(1));

        $commission = app(AffiliateCommissionService::class)->createForTransaction($transaction, $subscription);

        $this->assertNotNull($commission);
        $this->assertSame($affiliate->id, $commission->affiliate_user_id);
    }

    public function test_self_referral_is_blocked(): void
    {
        $user = User::create(['email' => 'same@example.com']);
        $request = Request::create('/register', 'POST', [], [
            ReferralTrackingService::COOKIE_NAME => $user->referral_code,
        ]);

        app(ReferralTrackingService::class)->bindReferrerToUser($user, $request);

        $this->assertNull($user->fresh()->referrer_id);
    }

    public function test_existing_referrer_is_not_overwritten(): void
    {
        $firstReferrer = User::create(['email' => 'first@example.com']);
        $secondReferrer = User::create(['email' => 'second@example.com']);
        $user = User::create([
            'email' => 'referred@example.com',
            'referrer_id' => $firstReferrer->id,
            'referred_at' => now(),
        ]);

        $request = Request::create('/register', 'POST', [], [
            ReferralTrackingService::COOKIE_NAME => $secondReferrer->referral_code,
        ]);

        app(ReferralTrackingService::class)->bindReferrerToUser($user, $request);

        $this->assertSame($firstReferrer->id, $user->fresh()->referrer_id);
    }

    public function test_default_commission_percentage_is_used_when_no_override_exists(): void
    {
        DB::table('settings')->where('key', 'affiliate')->update([
            'value' => json_encode([
                'default_commission_percentage' => '25',
                'commission_duration_model' => 'recurring_forever',
                'referral_cookie_duration_days' => '60',
                'minimum_payout_request_amount' => '50',
                'allowed_payout_methods' => ['paypal'],
            ]),
        ]);

        $affiliate = User::create(['email' => 'affiliate@example.com']);
        $referred = User::create(['email' => 'referred@example.com', 'referrer_id' => $affiliate->id, 'referred_at' => now()]);
        $plan = $this->createPlan();
        $transaction = $this->createPaidTransaction($referred, $plan, 'pay_default_pct', 100.00);

        $commission = app(AffiliateCommissionService::class)->createForTransaction($transaction);

        $this->assertSame('25.00', $commission->commission_percentage);
        $this->assertSame('25.00', $commission->commission_amount);
    }

    public function test_custom_affiliate_commission_percentage_overrides_default(): void
    {
        $affiliate = User::create([
            'email' => 'affiliate@example.com',
            'affiliate_commission_percentage' => 40,
        ]);
        $referred = User::create(['email' => 'referred@example.com', 'referrer_id' => $affiliate->id, 'referred_at' => now()]);
        $plan = $this->createPlan();
        $transaction = $this->createPaidTransaction($referred, $plan, 'pay_custom_pct', 100.00);

        $commission = app(AffiliateCommissionService::class)->createForTransaction($transaction);

        $this->assertSame('40.00', $commission->commission_percentage);
        $this->assertSame('40.00', $commission->commission_amount);
    }

    public function test_first_month_only_only_credits_first_payment(): void
    {
        $this->setCommissionModel('first_month_only');

        [$affiliate, $referred, $plan] = $this->affiliateScenario();
        $first = $this->createPaidTransaction($referred, $plan, 'pay_first_only_1', 100.00, now()->subDays(50));
        $second = $this->createPaidTransaction($referred, $plan, 'pay_first_only_2', 100.00, now()->subDays(10));

        $firstCommission = app(AffiliateCommissionService::class)->createForTransaction($first);
        $secondCommission = app(AffiliateCommissionService::class)->createForTransaction($second);

        $this->assertNotNull($firstCommission);
        $this->assertNull($secondCommission);
    }

    public function test_first_one_week_only_credits_payments_within_first_week(): void
    {
        $this->setCommissionModel('first_1_week');

        [$affiliate, $referred, $plan] = $this->affiliateScenario();
        $first = $this->createPaidTransaction($referred, $plan, 'pay_1w_1', 100.00, now()->subDays(10));
        $eligible = $this->createPaidTransaction($referred, $plan, 'pay_1w_2', 100.00, now()->subDays(4));
        $ineligible = $this->createPaidTransaction($referred, $plan, 'pay_1w_3', 100.00, now());

        app(AffiliateCommissionService::class)->createForTransaction($first);
        $eligibleCommission = app(AffiliateCommissionService::class)->createForTransaction($eligible);
        $ineligibleCommission = app(AffiliateCommissionService::class)->createForTransaction($ineligible);

        $this->assertNotNull($eligibleCommission);
        $this->assertNull($ineligibleCommission);
    }

    public function test_first_three_months_only_credits_eligible_payments(): void
    {
        $this->setCommissionModel('first_3_months');

        [$affiliate, $referred, $plan] = $this->affiliateScenario();
        $first = $this->createPaidTransaction($referred, $plan, 'pay_3m_1', 100.00, now()->subMonths(4));
        $eligible = $this->createPaidTransaction($referred, $plan, 'pay_3m_2', 100.00, now()->subMonths(2));
        $ineligible = $this->createPaidTransaction($referred, $plan, 'pay_3m_3', 100.00, now());

        app(AffiliateCommissionService::class)->createForTransaction($first);
        $eligibleCommission = app(AffiliateCommissionService::class)->createForTransaction($eligible);
        $ineligibleCommission = app(AffiliateCommissionService::class)->createForTransaction($ineligible);

        $this->assertNotNull($eligibleCommission);
        $this->assertNull($ineligibleCommission);
    }

    public function test_first_one_year_only_credits_eligible_payments(): void
    {
        $this->setCommissionModel('first_1_year');

        [$affiliate, $referred, $plan] = $this->affiliateScenario();
        $first = $this->createPaidTransaction($referred, $plan, 'pay_1y_1', 100.00, now()->subMonths(13));
        $ineligible = $this->createPaidTransaction($referred, $plan, 'pay_1y_2', 100.00, now());

        app(AffiliateCommissionService::class)->createForTransaction($first);
        $ineligibleCommission = app(AffiliateCommissionService::class)->createForTransaction($ineligible);

        $this->assertNull($ineligibleCommission);
    }

    public function test_recurring_forever_credits_every_eligible_payment(): void
    {
        $this->setCommissionModel('recurring_forever');

        [$affiliate, $referred, $plan] = $this->affiliateScenario();
        $first = $this->createPaidTransaction($referred, $plan, 'pay_recurring_1', 100.00, now()->subMonths(10));
        $second = $this->createPaidTransaction($referred, $plan, 'pay_recurring_2', 100.00, now());

        $firstCommission = app(AffiliateCommissionService::class)->createForTransaction($first);
        $secondCommission = app(AffiliateCommissionService::class)->createForTransaction($second);

        $this->assertNotNull($firstCommission);
        $this->assertNotNull($secondCommission);
    }

    public function test_renewal_commission_uses_stripe_invoice_time_instead_of_processing_time(): void
    {
        Carbon::setTestNow('2026-07-01 00:00:00');
        $this->setCommissionModel('first_1_week');

        [$affiliate, $referred, $plan] = $this->affiliateScenario();
        $subscription = Subscription::create([
            'user_id' => $referred->id,
            'plan_id' => $plan->id,
            'status' => 1,
            'expiry_at' => now()->addMonth(),
        ]);

        $first = $this->createPaidTransaction($referred, $plan, 'pay_1w_boundary_1', 100.00, now());
        $firstCommission = app(AffiliateCommissionService::class)->createForTransaction($first, $subscription);

        $service = new class(app(StripeTrustedUrlService::class)) extends StripeBillingService {
            public function getGateway(): \App\Models\PaymentGateway
            {
                $gateway = new \App\Models\PaymentGateway();
                $gateway->id = 1;

                return $gateway;
            }

            public function createRenewalTransactionPublic(Subscription $subscription, object $invoice, object $stripeSubscription): void
            {
                $this->createRenewalTransaction($subscription, $invoice, $stripeSubscription);
            }
        };

        $service->createRenewalTransactionPublic(
            $subscription,
            \Stripe\Invoice::constructFrom([
                'id' => 'in_boundary_renewal',
                'payment_intent' => 'pi_boundary_renewal',
                'customer' => 'cus_boundary',
                'customer_email' => $referred->email,
                'created' => Carbon::parse('2026-07-10 00:00:00')->timestamp,
                'status_transitions' => [
                    'paid_at' => Carbon::parse('2026-07-10 00:00:00')->timestamp,
                ],
            ]),
            (object) [
                'customer' => 'cus_boundary',
            ]
        );

        $renewal = Transaction::query()->where('stripe_invoice_id', 'in_boundary_renewal')->firstOrFail();

        $this->assertNotNull($firstCommission);
        $this->assertSame('2026-07-10 00:00:00', $renewal->created_at->format('Y-m-d H:i:s'));
        $this->assertSame(1, AffiliateCommission::count());
    }

    public function test_duplicate_commission_is_not_created_for_same_payment(): void
    {
        [$affiliate, $referred, $plan] = $this->affiliateScenario();
        $transaction = $this->createPaidTransaction($referred, $plan, 'pay_dup_1', 100.00);

        $first = app(AffiliateCommissionService::class)->createForTransaction($transaction);
        $second = app(AffiliateCommissionService::class)->createForTransaction($transaction);

        $this->assertNotNull($first);
        $this->assertNull($second);
        $this->assertSame(1, AffiliateCommission::count());
    }

    protected function affiliateScenario(): array
    {
        $affiliate = User::create(['email' => uniqid('affiliate_', true) . '@example.com']);
        $referred = User::create([
            'email' => uniqid('referred_', true) . '@example.com',
            'referrer_id' => $affiliate->id,
            'referred_at' => now(),
        ]);
        $plan = $this->createPlan();

        return [$affiliate, $referred, $plan];
    }

    protected function createPlan(): Plan
    {
        return Plan::create([
            'name' => 'Affiliate Plan',
            'short_description' => 'Test plan',
            'interval' => 1,
            'price' => 100,
        ]);
    }

    protected function createPaidTransaction(User $user, Plan $plan, string $paymentId, float $total, ?Carbon $createdAt = null): Transaction
    {
        $transaction = Transaction::create([
            'checkout_id' => $paymentId,
            'user_id' => $user->id,
            'plan_id' => $plan->id,
            'price' => $total,
            'tax' => 0,
            'fees' => 0,
            'total' => $total,
            'payment_id' => $paymentId,
            'type' => 1,
            'status' => Transaction::STATUS_PAID,
        ]);

        $transaction->forceFill([
            'created_at' => $createdAt ?? now(),
            'updated_at' => $createdAt ?? now(),
        ])->saveQuietly();

        return $transaction->fresh();
    }

    protected function setCommissionModel(string $model): void
    {
        DB::table('settings')->where('key', 'affiliate')->update([
            'value' => json_encode([
                'default_commission_percentage' => '20',
                'commission_duration_model' => $model,
                'referral_cookie_duration_days' => '60',
                'minimum_payout_request_amount' => '50',
                'allowed_payout_methods' => ['paypal'],
            ]),
        ]);
    }
}
