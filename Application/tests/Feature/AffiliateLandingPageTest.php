<?php

namespace Tests\Feature;

use App\Http\Controllers\LandingController;
use App\Models\Plan;
use App\Services\AffiliateSettingsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\UsesMinimalAffiliateSchema;
use Tests\TestCase;

class AffiliateLandingPageTest extends TestCase
{
    use UsesMinimalAffiliateSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootMinimalAffiliateSchema();
        (require database_path('migrations/2026_11_21_000001_add_is_visible_to_plans_table.php'))->up();
        (new \ReflectionProperty(\App\Models\Settings::class, 'settingsTableExists'))->setValue(null, null);
        \App\Models\Settings::flushCache();
    }

    public function test_affiliate_landing_is_a_public_route_with_the_existing_affiliate_center_available(): void
    {
        $route = app('router')->getRoutes()->match(Request::create('/affiliates'));

        $this->assertSame('affiliates', $route->getName());
        $this->assertStringEndsWith('LandingController@affiliates', $route->getActionName());
        $this->assertNotContains('auth', $route->gatherMiddleware());
        $this->assertStringEndsWith('/user/settings/affiliate', route('user.settings.affiliate'));
    }

    public function test_public_navigation_includes_one_affiliate_link_without_duplicating_a_cms_link(): void
    {
        $cmsLinks = collect([(object) ['name' => 'Affiliate', 'link' => '/affiliates', 'children' => collect()]]);
        $cases = [
            ['/', collect(), 1],
            ['/pricing', collect(), 1],
            ['/about', collect(), 1],
            ['/pricing', $cmsLinks, 1],
            ['/affiliates', collect(), 0],
        ];

        foreach ($cases as [$path, $links, $expectedCount]) {
            $request = Request::create($path);
            $route = app('router')->getRoutes()->match($request);
            $request->setRouteResolver(fn () => $route);
            $this->app->instance('request', $request);
            $html = \Illuminate\Support\Facades\Blade::render(
                file_get_contents(resource_path('views/includes/navbar.blade.php')),
                ['navbarMenuLinks' => $links, 'settings' => (object) ['actions' => (object) ['registration_status' => true, 'language_menu_status' => false]]]
            );
            $dom = new \DOMDocument();
            @$dom->loadHTML($html);
            $affiliateLinks = (new \DOMXPath($dom))->query('//nav[@aria-label="Primary navigation"]//a[@href="' . route('affiliates') . '" or @href="/affiliates"]');
            $this->assertCount($expectedCount, $affiliateLinks, $path);
        }
    }

    public static function programSettings(): array
    {
        return [
            'current recurring program' => [20, 'recurring_forever', 60, 50],
            'changed program settings' => [37.5, 'first_3_months', 14, 80],
            'first payment only' => [25, 'first_month_only', 30, 100],
        ];
    }

    #[DataProvider('programSettings')]
    public function test_landing_uses_live_public_program_settings_without_changing_them(float $rate, string $duration, int $cookieDays, float $minimum): void
    {
        $settings = [
            'default_commission_percentage' => $rate,
            'commission_duration_model' => $duration,
            'referral_cookie_duration_days' => $cookieDays,
            'minimum_payout_request_amount' => $minimum,
            'allowed_payout_methods' => ['paypal', 'bank_transfer'],
        ];
        $settingsJson = json_encode($settings);
        DB::table('settings')->updateOrInsert(['key' => 'affiliate'], ['value' => $settingsJson]);

        $view = app()->call([app(LandingController::class), 'affiliates']);

        $this->assertSame('landing.pages.affiliates', $view->name());
        $this->assertSame($rate, $view->getData()['affiliateProgram']['default_commission_percentage']);
        $this->assertSame($duration, $view->getData()['affiliateProgram']['commission_duration_model']);
        $this->assertSame($cookieDays, $view->getData()['affiliateProgram']['referral_cookie_duration_days']);
        $this->assertSame($minimum, $view->getData()['affiliateProgram']['minimum_payout_request_amount']);
        $this->assertSame('PayPal', $view->getData()['payoutMethodLabels']['paypal']);
        $this->assertSame($settingsJson, DB::table('settings')->where('key', 'affiliate')->value('value'));

        $html = $this->renderContent($view);
        if ($duration === AffiliateSettingsService::COMMISSION_MODEL_RECURRING) {
            $this->assertStringContainsString('Future eligible renewals', $html);
        } else {
            $this->assertStringContainsString('How a referral qualifies', $html);
            $this->assertStringNotContainsString('Future eligible renewals', $html);
        }
    }

    public function test_estimator_offers_visible_paid_monthly_and_yearly_plans_at_their_billed_prices(): void
    {
        foreach ([
            ['Starter', Plan::INTERVAL_MONTHLY, 29, true, false],
            ['Starter', Plan::INTERVAL_YEARLY, 261, true, false],
            ['Hidden', Plan::INTERVAL_MONTHLY, 19, false, false],
            ['Free', Plan::INTERVAL_MONTHLY, 0, true, true],
            ['Daily', Plan::INTERVAL_DAILY, 5, true, false],
        ] as [$name, $interval, $price, $visible, $free]) {
            DB::table('plans')->insert([
                'name' => $name, 'interval' => $interval, 'price' => $price,
                'is_visible' => $visible, 'is_free' => $free,
            ]);
        }

        $data = app()->call([app(LandingController::class), 'affiliates'])->getData();
        $this->assertSame(['Starter', 'Starter'], $data['estimatorPlans']->pluck('name')->all());
        $this->assertSame([Plan::INTERVAL_MONTHLY, Plan::INTERVAL_YEARLY], $data['estimatorPlans']->pluck('interval')->all());
        $this->assertSame([29.0, 261.0], $data['estimatorPlans']->pluck('price')->map(fn ($price) => (float) $price)->all());

        $html = view('landing.partials.affiliate-estimator', $data)->render();
        $this->assertStringContainsString('>Monthly</option>', $html);
        $this->assertStringContainsString('>Yearly</option>', $html);
        $this->assertStringContainsString('data-price="261', $html);
    }

    public function test_landing_reuses_the_shared_public_layout_and_styles(): void
    {
        $template = file_get_contents(resource_path('views/landing/pages/affiliates.blade.php'));

        $this->assertStringContainsString("@extends('layouts.single')", $template);
        $this->assertStringContainsString("asset('assets/landing/css/home.css')", $template);
        $this->assertStringContainsString('tl-feature-card af-commission', $template);
        $this->assertStringContainsString('accordion tl-faq', $template);
        foreach (['css/affiliate-program.css', 'js/affiliate-program.js'] as $path) {
            $this->assertSame(hash_file('sha256', base_path('../assets/landing/' . $path)), hash_file('sha256', public_path('assets/landing/' . $path)));
        }
        $this->assertStringContainsString('data-copy-target="affiliate-disclosure-text"', $template);
        foreach (['affiliates.css', 'affiliates.js', 'fontshare', 'gsap', '<style', '<script>'] as $customAsset) {
            $this->assertStringNotContainsString($customAsset, $template);
        }
    }

    public function test_public_pages_render_the_connected_experience_without_inventing_program_values(): void
    {
        $controller = app(LandingController::class);
        $service = app(AffiliateSettingsService::class);
        $html = $this->renderContent(app()->call([$controller, 'affiliates']));
        $this->assertStringContainsString('Refer once.', $html);
        $this->assertStringContainsString('eligible renewal.', $html);
        $this->assertSame(1, substr_count($html, 'class="affiliate-demo__label"'));
        $this->assertStringContainsString('Become an Affiliate', $html);
        $this->assertStringContainsString('Which payout methods are available?', $html);
        $this->assertStringContainsString(route('affiliates.terms'), $html);
        $this->assertStringNotContainsString('40% recurring', $html);
        $this->assertStringContainsString('Current program settings', $this->renderContent($controller->affiliateTerms($service)));
    }

    private function renderContent(\Illuminate\View\View $view): string
    {
        // Render the page content with real includes, without unrelated CMS shell tables.
        return \Illuminate\Support\Facades\Blade::render(
            str_replace("@extends('layouts.single')", '', file_get_contents($view->getPath())) . '@yield("content")',
            $view->getData() + ['settings' => \App\Models\Settings::allAsObject()]
        );
    }

    public function test_guests_get_the_example_url_in_the_preview(): void
    {
        $data = app()->call([app(LandingController::class), 'affiliates'])->getData();
        $this->assertSame(url('/r/example'), $data['referralUrl']);
        $html = view('landing.partials.affiliate-dashboard-preview', $data + ['previewId' => 'test-referral-link'])->render();
        $this->assertStringContainsString('<code id="test-referral-link">' . url('/r/example') . '</code>', $html);
        $this->assertStringContainsString('aria-label="Copy example referral link"', $html);
        $this->assertStringContainsString('Example link does not attribute referrals.', $html);
    }

    public function test_signed_in_users_get_their_own_url_and_copy_target_in_the_preview(): void
    {
        foreach (['affiliate-one', 'affiliate-two'] as $code) {
            $user = \App\Models\User::create(['email' => $code . '@example.test', 'referral_code' => $code, 'status' => true]);
            $this->actingAs($user);
            $data = app()->call([app(LandingController::class), 'affiliates'])->getData();
            $this->assertSame(url('/r/' . $code), $data['referralUrl']);
            $this->assertSame($code, $user->fresh()->referral_code);
            $html = view('landing.partials.affiliate-dashboard-preview', $data + ['previewId' => 'test-referral-link'])->render();
            $this->assertStringContainsString('<code id="test-referral-link">' . url('/r/' . $code) . '</code>', $html);
            $this->assertStringContainsString('data-copy-target="test-referral-link" aria-label="Copy your referral link"', $html);
            $this->assertStringContainsString('Your referral link is real and ready to share.', $html);
            $this->assertStringNotContainsString('/r/example', $html);
        }
    }

    public function test_existing_accounts_without_a_referral_code_receive_one_from_the_shared_service(): void
    {
        $user = \App\Models\User::create(['email' => 'legacy-affiliate@example.test', 'status' => true]);
        DB::table('users')->where('id', $user->id)->update(['referral_code' => null]);
        $this->actingAs($user->fresh());
        $data = app()->call([app(LandingController::class), 'affiliates'])->getData();
        $this->assertNotEmpty($user->fresh()->referral_code);
        $this->assertSame(url('/r/' . $user->fresh()->referral_code), $data['referralUrl']);
    }
}
