<?php

namespace Tests\Feature\User;

use App\Models\User;
use App\Services\AffiliatePromotionService;
use App\Services\AffiliateSettingsService;
use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

class AffiliatePromotionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['cache.default' => 'array']);
        $this->mock(AffiliateSettingsService::class)
            ->shouldReceive('commissionPercentageForAffiliate')->andReturnUsing(
                fn (User $user) => (float) ($user->affiliate_commission_percentage ?? 20)
            );
    }

    public function test_promotion_is_per_user_and_limited_to_once_in_twenty_four_hours(): void
    {
        $user = new User(['referral_code' => 'personal123', 'affiliate_commission_percentage' => 12.5]);
        $user->id = 101;
        $other = new User(['referral_code' => 'other123']);
        $other->id = 102;
        $service = app(AffiliatePromotionService::class);

        $this->travelTo(now()->startOfDay()->addHours(10));
        $promotion = $service->forDashboard($user);
        $this->assertSame('12.5', $promotion['percentage']);
        $this->assertSame(url('/r/personal123'), $promotion['referral_url']);
        $this->assertNull($service->forDashboard($user));
        $this->assertNotNull($service->forDashboard($other));

        $this->travel(23)->hours();
        $this->assertNull($service->forDashboard($user));
        $this->travel(1)->hours();
        $this->assertNotNull($service->forDashboard($user));
        $this->travelBack();
    }

    public function test_zero_commission_does_not_promote_an_unavailable_reward(): void
    {
        $user = new User(['referral_code' => 'personal123', 'affiliate_commission_percentage' => 0]);
        $user->id = 103;
        $this->assertNull(app(AffiliatePromotionService::class)->forDashboard($user));
    }

    public function test_modal_renders_personal_link_and_existing_program_destinations(): void
    {
        $html = Blade::render("@include('user.gallery.partials.affiliate-promotion') @stack('modals')", [
            'affiliatePromotion' => ['percentage' => '12.5', 'referral_url' => url('/r/personal123')],
        ]);
        $this->assertStringContainsString('Earn 12.5% commission.', $html);
        $this->assertStringContainsString(url('/r/personal123'), $html);
        $this->assertStringContainsString(route('user.settings.affiliate'), $html);
        $this->assertStringContainsString('Maybe later', $html);
    }
}
