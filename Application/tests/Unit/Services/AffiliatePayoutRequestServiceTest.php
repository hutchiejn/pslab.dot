<?php

namespace Tests\Unit\Services;

use App\Models\AffiliateCommission;
use App\Models\AffiliatePayoutDetail;
use App\Models\AffiliatePayoutRequest;
use App\Models\Settings;
use App\Models\User;
use App\Services\AffiliatePayoutRequestService;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\Concerns\UsesMinimalAffiliateSchema;
use Tests\TestCase;

class AffiliatePayoutRequestServiceTest extends TestCase
{
    use UsesMinimalAffiliateSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bootMinimalAffiliateSchema();
    }

    public function test_request_creation_batches_all_approved_unpaid_commissions(): void
    {
        $this->setAffiliateSettings(25);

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

        $first = $this->createCommission($affiliate, 20, AffiliateCommission::STATUS_APPROVED);
        $second = $this->createCommission($affiliate, 35, AffiliateCommission::STATUS_APPROVED);
        $this->createCommission($affiliate, 15, AffiliateCommission::STATUS_PENDING);

        $request = app(AffiliatePayoutRequestService::class)->createRequest($affiliate);

        $this->assertSame(AffiliatePayoutRequest::STATUS_PENDING, $request->status);
        $this->assertSame('55.00', $request->total_amount);
        $this->assertSame($request->id, $first->fresh()->affiliate_payout_request_id);
        $this->assertSame($request->id, $second->fresh()->affiliate_payout_request_id);
        $this->assertCount(2, $request->fresh('commissions')->commissions);
    }

    public function test_request_creation_requires_minimum_threshold(): void
    {
        $this->setAffiliateSettings(100);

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

        $this->createCommission($affiliate, 25, AffiliateCommission::STATUS_APPROVED);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('minimum payout amount');

        app(AffiliatePayoutRequestService::class)->createRequest($affiliate);
    }

    public function test_marking_request_paid_marks_linked_commissions_paid(): void
    {
        $this->setAffiliateSettings(10);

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

        $commission = $this->createCommission($affiliate, 25, AffiliateCommission::STATUS_APPROVED);
        $request = app(AffiliatePayoutRequestService::class)->createRequest($affiliate);

        app(AffiliatePayoutRequestService::class)->updateStatus(
            $request,
            AffiliatePayoutRequest::STATUS_PROCESSING,
            'Preparing PayPal transfer',
            null
        );

        app(AffiliatePayoutRequestService::class)->updateStatus(
            $request->fresh(),
            AffiliatePayoutRequest::STATUS_PAID,
            'Paid via PayPal',
            'PAY-REF-1'
        );

        $this->assertSame(AffiliateCommission::STATUS_PAID, $commission->fresh()->status);
        $this->assertNotNull($request->fresh()->paid_at);
    }

    public function test_rejecting_request_releases_linked_commissions_back_to_queue(): void
    {
        $this->setAffiliateSettings(10);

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

        $commission = $this->createCommission($affiliate, 25, AffiliateCommission::STATUS_APPROVED);
        $request = app(AffiliatePayoutRequestService::class)->createRequest($affiliate);

        app(AffiliatePayoutRequestService::class)->updateStatus(
            $request,
            AffiliatePayoutRequest::STATUS_REJECTED,
            'Need updated payout details',
            null
        );

        $this->assertNull($commission->fresh()->affiliate_payout_request_id);
        $this->assertSame(AffiliateCommission::STATUS_APPROVED, $commission->fresh()->status);
        $this->assertSame('25.00', number_format(app(AffiliatePayoutRequestService::class)->availableBalance($affiliate->fresh()), 2, '.', ''));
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

    protected function setAffiliateSettings(float $minimumPayoutAmount): void
    {
        DB::table('settings')->where('key', 'affiliate')->update([
            'value' => json_encode([
                'default_commission_percentage' => '20',
                'commission_duration_model' => 'recurring_forever',
                'referral_cookie_duration_days' => '60',
                'minimum_payout_request_amount' => (string) $minimumPayoutAmount,
                'allowed_payout_methods' => ['paypal'],
            ]),
        ]);

        Settings::flushCache();
    }
}
