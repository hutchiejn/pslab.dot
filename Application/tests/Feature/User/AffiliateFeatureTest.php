<?php

namespace Tests\Feature\User;

use App\Http\Controllers\User\AffiliateController;
use App\Models\AffiliateCommission;
use App\Models\AffiliatePayoutDetail;
use App\Models\AffiliatePayoutRequest;
use App\Models\Settings;
use App\Models\User;
use App\Services\AffiliatePayoutRequestService;
use App\Services\AffiliateSettingsService;
use App\Services\ReferralTrackingService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\UsesMinimalAffiliateSchema;
use Tests\TestCase;

class AffiliateFeatureTest extends TestCase
{
    use UsesMinimalAffiliateSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bootMinimalAffiliateSchema();
    }

    public function test_visiting_referral_url_stores_referral_cookie(): void
    {
        $affiliate = User::create(['email' => 'affiliate@example.com']);

        $response = $this->get(route('referral.visit', $affiliate->referral_code));

        $response->assertRedirect(route('register'));
        $response->assertCookie(ReferralTrackingService::COOKIE_NAME, $affiliate->referral_code);
    }

    public function test_referral_cookie_uses_admin_configured_duration(): void
    {
        DB::table('settings')->where('key', 'affiliate')->update([
            'value' => json_encode([
                'default_commission_percentage' => '20',
                'commission_duration_model' => 'recurring_forever',
                'referral_cookie_duration_days' => '45',
                'minimum_payout_request_amount' => '50',
                'allowed_payout_methods' => ['paypal'],
            ]),
        ]);
        Settings::flushCache();

        $affiliate = User::create(['email' => 'affiliate@example.com']);

        $response = $this->get(route('referral.visit', $affiliate->referral_code));
        $cookie = collect($response->headers->getCookies())
            ->first(fn ($queuedCookie) => $queuedCookie->getName() === ReferralTrackingService::COOKIE_NAME);

        $this->assertNotNull($cookie);

        $remainingMinutes = (int) round(($cookie->getExpiresTime() - time()) / 60);

        $this->assertGreaterThanOrEqual((45 * 1440) - 5, $remainingMinutes);
        $this->assertLessThanOrEqual((45 * 1440) + 5, $remainingMinutes);
    }

    public function test_user_cannot_select_payout_method_not_allowed_by_admin(): void
    {
        DB::table('settings')->where('key', 'affiliate')->update([
            'value' => json_encode([
                'default_commission_percentage' => '20',
                'commission_duration_model' => 'recurring_forever',
                'referral_cookie_duration_days' => '60',
                'allowed_payout_methods' => ['paypal'],
            ]),
        ]);
        Settings::flushCache();

        $user = User::create(['email' => 'affiliate@example.com']);

        $this->actingAs($user);

        $request = Request::create('/user/settings/affiliate/payout', 'POST', [
            'payout_method' => 'gcash',
            'payout_details' => [
                'gcash_account_name' => 'Juan Dela Cruz',
                'gcash_mobile_number' => '09171234567',
            ],
        ]);
        $request->headers->set('referer', route('user.settings.affiliate'));
        $request->setLaravelSession($this->app['session']->driver());

        $response = $this->app->make(AffiliateController::class)->updatePayout(
            $request,
            $this->app->make(AffiliateSettingsService::class)
        );

        $this->assertSame(302, $response->getStatusCode());
        $this->assertDatabaseCount('affiliate_payout_details', 0);
        $this->assertNull(AffiliatePayoutDetail::first());
    }

    public function test_user_can_save_allowed_payout_method_with_structured_fields(): void
    {
        DB::table('settings')->where('key', 'affiliate')->update([
            'value' => json_encode([
                'default_commission_percentage' => '20',
                'commission_duration_model' => 'recurring_forever',
                'referral_cookie_duration_days' => '60',
                'minimum_payout_request_amount' => '50',
                'allowed_payout_methods' => ['gcash', 'paypal'],
            ]),
        ]);
        Settings::flushCache();

        $user = User::create(['email' => 'affiliate@example.com']);

        $this->actingAs($user);

        $request = Request::create('/user/settings/affiliate/payout', 'POST', [
            'payout_method' => 'gcash',
            'payout_details' => [
                'gcash_account_name' => 'Juan Dela Cruz',
                'gcash_mobile_number' => '09171234567',
            ],
        ]);
        $request->headers->set('referer', route('user.settings.affiliate'));
        $request->setLaravelSession($this->app['session']->driver());

        $response = $this->app->make(AffiliateController::class)->updatePayout(
            $request,
            $this->app->make(AffiliateSettingsService::class)
        );

        $this->assertSame(302, $response->getStatusCode());
        $this->assertDatabaseHas('affiliate_payout_details', [
            'user_id' => $user->id,
            'payout_method' => 'gcash',
            'is_active' => 1,
        ]);

        $detail = AffiliatePayoutDetail::query()->where('user_id', $user->id)->firstOrFail();

        $this->assertSame('gcash', $detail->payout_method);
        $this->assertSame('Juan Dela Cruz', $detail->payout_details['gcash_account_name']);
        $this->assertSame('09171234567', $detail->payout_details['gcash_mobile_number']);
        $this->assertStringContainsString('Account Name: Juan Dela Cruz', $detail->payout_details['details']);
        $this->assertStringContainsString('GCash Mobile Number: 09171234567', $detail->payout_details['details']);
    }

    public function test_user_can_request_payout_and_link_all_eligible_commissions(): void
    {
        DB::table('settings')->where('key', 'affiliate')->update([
            'value' => json_encode([
                'default_commission_percentage' => '20',
                'commission_duration_model' => 'recurring_forever',
                'referral_cookie_duration_days' => '60',
                'minimum_payout_request_amount' => '50',
                'allowed_payout_methods' => ['paypal'],
            ]),
        ]);
        Settings::flushCache();

        $affiliate = User::create(['email' => 'affiliate@example.com']);

        AffiliatePayoutDetail::create([
            'user_id' => $affiliate->id,
            'payout_method' => 'paypal',
            'payout_details' => [
                'paypal_email' => 'affiliate@example.com',
                'details' => 'PayPal Email: affiliate@example.com',
            ],
            'is_active' => true,
        ]);

        $firstCommission = $this->createCommission($affiliate, 25, AffiliateCommission::STATUS_APPROVED);
        $secondCommission = $this->createCommission($affiliate, 30, AffiliateCommission::STATUS_APPROVED);
        $this->createCommission($affiliate, 15, AffiliateCommission::STATUS_PENDING);

        $this->actingAs($affiliate);

        $response = $this->app->make(AffiliateController::class)->requestPayout(
            $this->app->make(AffiliatePayoutRequestService::class)
        );

        $this->assertSame(302, $response->getStatusCode());
        $this->assertDatabaseCount('affiliate_payout_requests', 1);

        $payoutRequest = AffiliatePayoutRequest::query()->firstOrFail();

        $this->assertSame($affiliate->id, $payoutRequest->affiliate_user_id);
        $this->assertSame('paypal', $payoutRequest->payout_method);
        $this->assertSame('55.00', $payoutRequest->total_amount);
        $this->assertSame('affiliate@example.com', $payoutRequest->payout_details_snapshot['paypal_email']);
        $this->assertNotNull($payoutRequest->requested_at);
        $this->assertSame($payoutRequest->id, $firstCommission->fresh()->affiliate_payout_request_id);
        $this->assertSame($payoutRequest->id, $secondCommission->fresh()->affiliate_payout_request_id);
    }

    public function test_affiliate_center_shows_only_the_owners_latest_referrals_without_email_data(): void
    {
        $affiliate = User::create(['email' => 'owner@example.test', 'status' => true]);
        $this->actingAs($affiliate);
        for ($index = 0; $index < 6; $index++) {
            User::create(['email' => 'referred-' . $index . '@example.test', 'referrer_id' => $affiliate->id, 'referred_at' => now()->subDays($index)]);
        }
        $unrelated = User::create(['email' => 'unrelated@example.test']);
        $view = app(AffiliateController::class)->index(
            app(AffiliateSettingsService::class),
            app(\App\Services\ReferralCodeService::class),
            app(AffiliatePayoutRequestService::class)
        );
        $this->assertCount(5, $view->getData()['referrals']);
        $this->assertSame(6, $view->getData()['stats']['total_referred_users']);
        foreach ($view->getData()['referrals'] as $referral) {
            $this->assertNotSame($unrelated->id, $referral->id);
            $this->assertArrayNotHasKey('email', $referral->getAttributes());
        }
    }

    protected function createCommission(User $affiliate, float $amount, string $status): AffiliateCommission
    {
        $referred = User::create(['email' => uniqid('referred_', true) . '@example.com']);

        return AffiliateCommission::create([
            'affiliate_user_id' => $affiliate->id,
            'referred_user_id' => $referred->id,
            'amount_paid' => $amount * 5,
            'commission_percentage' => 20,
            'commission_amount' => $amount,
            'currency' => 'USD',
            'status' => $status,
            'eligible_period' => 'recurring_forever',
            'source_type' => 'subscription_payment',
        ]);
    }
}
