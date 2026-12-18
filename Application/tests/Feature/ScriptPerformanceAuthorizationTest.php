<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Models\Script;
use App\Models\ScriptCategory;
use App\Models\Subscription;
use App\Models\TradingviewUsername;
use App\Models\User;
use App\Models\UserPlanPinescriptAccess;
use App\Services\Trading\ScriptMetricsUpdater;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ScriptPerformanceAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        putenv('FILESYSTEM_DRIVER=local');
        $_ENV['FILESYSTEM_DRIVER'] = 'local';
        $_SERVER['FILESYSTEM_DRIVER'] = 'local';
        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';

        DB::table('settings')->updateOrInsert(
            ['key' => 'maintenance'],
            ['value' => json_encode(['status' => false])]
        );

        DB::table('settings')->updateOrInsert(
            ['key' => 'actions'],
            ['value' => json_encode([
                'email_verification_status' => false,
                'contact_page' => false,
                'gdpr_cookie_status' => false,
                'language_type' => false,
                'language_menu_status' => false,
                'registration_status' => true,
            ])]
        );

        DB::table('settings')->updateOrInsert(
            ['key' => 'colors'],
            ['value' => json_encode([
                'primary_color' => '#6f42c1',
                'secondary_color' => '#8b5cf6',
            ])]
        );

        DB::table('settings')->updateOrInsert(
            ['key' => 'theme'],
            ['value' => json_encode([
                'mode_default' => 'dark',
            ])]
        );

        DB::table('settings')->updateOrInsert(
            ['key' => 'general'],
            ['value' => json_encode([
                'site_name' => 'PinescriptLab',
                'terms_of_service_link' => '',
            ])]
        );

        DB::table('settings')->updateOrInsert(
            ['key' => 'media'],
            ['value' => json_encode([
                'favicon' => 'images/favicon.ico',
                'dark_logo' => 'images/logo-dark.png',
                'light_logo' => 'images/logo-light.png',
                'social_image' => 'images/social.png',
            ])]
        );

        DB::table('settings')->updateOrInsert(
            ['key' => 'popup'],
            ['value' => json_encode([
                'status' => false,
                'body' => '',
            ])]
        );

        foreach (['google_analytics', 'tawk_to', 'trustip', 'meta_pixel'] as $alias) {
            DB::table('extensions')->updateOrInsert(
                ['alias' => $alias],
                [
                    'name' => $alias,
                    'logo' => $alias . '.png',
                    'credentials' => json_encode(new \stdClass()),
                    'status' => 0,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]
            );
        }
    }

    public function test_guest_cannot_submit_retired_script_performance_calculation(): void
    {
        $script = $this->createScriptWithTradingFile();

        $response = $this->postJson(route('scripts.calculate-performance', $script->slug), [
            'order_size' => 100,
            'leverage' => 2,
        ]);

        $response->assertNotFound();
    }

    public function test_user_without_entitlement_cannot_submit_retired_script_performance_calculation(): void
    {
        $user = User::factory()->create();
        $script = $this->createScriptWithTradingFile();

        $this->mock(ScriptMetricsUpdater::class, function ($mock) {
            $mock->shouldNotReceive('calculateMetricsOnly');
        });

        $response = $this->actingAs($user)
            ->postJson(route('scripts.calculate-performance', $script->slug), [
                'order_size' => 100,
                'leverage' => 2,
            ]);

        $response->assertNotFound();
    }

    public function test_user_with_entitlement_cannot_submit_retired_script_performance_calculation(): void
    {
        $script = $this->createScriptWithTradingFile();
        $user = User::factory()->create();

        $plan = Plan::factory()->create([
            'scripts' => [$script->id],
        ]);

        Subscription::factory()->create([
            'user_id' => $user->id,
            'plan_id' => $plan->id,
            'status' => Subscription::STATUS_ACTIVE,
            'expiry_at' => now()->addDays(30),
        ]);

        $username = TradingviewUsername::create([
            'user_id' => $user->id,
            'username' => 'authorized_user',
            'status' => TradingviewUsername::STATUS_APPROVED,
        ]);

        UserPlanPinescriptAccess::create([
            'user_id' => $user->id,
            'tradingview_username_id' => $username->id,
            'script_id' => $script->id,
            'status' => UserPlanPinescriptAccess::STATUS_GRANTED,
        ]);

        $this->mock(ScriptMetricsUpdater::class, function ($mock) {
            $mock->shouldNotReceive('calculateMetricsOnly');
        });

        $response = $this->actingAs($user)
            ->postJson(route('scripts.calculate-performance', $script->slug), [
                'order_size' => 100,
                'leverage' => 2,
            ]);

        $response->assertNotFound();
    }

    public function test_guest_script_page_exposes_public_tradingview_links(): void
    {
        $script = $this->createScriptWithTradingFile([
            'chart_url' => 'https://www.tradingview.com/chart/guest-secret/',
            'tradingview_script_url' => 'https://www.tradingview.com/script/guest-secret/',
        ]);

        $response = $this->get(route('scripts.show', $script->slug));

        $response->assertOk();
        $response->assertSee('Sign in to continue');
        $response->assertSee('https://www.tradingview.com/chart/guest-secret/?aff_id=164521', false);
        $response->assertSee('https://www.tradingview.com/script/guest-secret/?aff_id=164521', false);
        $response->assertSee('View Live Chart on TradingView');
    }

    public function test_guest_script_index_cards_expose_public_chart_url_but_not_protected_script_url(): void
    {
        $this->createScriptWithTradingFile([
            'chart_url' => 'https://www.tradingview.com/chart/guest-card-secret/',
            'tradingview_script_url' => 'https://www.tradingview.com/script/guest-card-secret/',
        ]);

        $response = $this->get(route('scripts.index'));

        $response->assertOk();
        $response->assertSee('https://www.tradingview.com/chart/guest-card-secret/?aff_id=164521', false);
        $response->assertDontSee('https://www.tradingview.com/script/guest-card-secret/', false);
        $response->assertSee('View Chart');
    }

    public function test_user_with_granted_script_access_can_see_script_index_chart_link(): void
    {
        $script = $this->createScriptWithTradingFile([
            'chart_url' => 'https://www.tradingview.com/chart/granted-card-chart/',
            'tradingview_script_url' => 'https://www.tradingview.com/script/granted-card-script/',
        ]);
        $user = User::factory()->create();

        $plan = Plan::factory()->create([
            'scripts' => [$script->id],
        ]);

        Subscription::factory()->create([
            'user_id' => $user->id,
            'plan_id' => $plan->id,
            'status' => Subscription::STATUS_ACTIVE,
            'expiry_at' => now()->addDays(30),
        ]);

        $username = TradingviewUsername::create([
            'user_id' => $user->id,
            'username' => 'authorized_card_user',
            'status' => TradingviewUsername::STATUS_APPROVED,
        ]);

        UserPlanPinescriptAccess::create([
            'user_id' => $user->id,
            'tradingview_username_id' => $username->id,
            'script_id' => $script->id,
            'status' => UserPlanPinescriptAccess::STATUS_GRANTED,
        ]);

        $response = $this->actingAs($user)->get(route('scripts.index'));

        $response->assertOk();
        $response->assertSee('https://www.tradingview.com/chart/granted-card-chart/', false);
        $response->assertSee('View Chart');
    }

    public function test_guest_homepage_strategy_cards_expose_public_chart_url_but_not_protected_script_url(): void
    {
        $this->createScriptWithTradingFile([
            'chart_url' => 'https://www.tradingview.com/chart/guest-home-card-secret/',
            'tradingview_script_url' => 'https://www.tradingview.com/script/guest-home-card-secret/',
        ]);

        $response = $this->get(route('home'));

        $response->assertOk();
        $response->assertSee('https://www.tradingview.com/chart/guest-home-card-secret/?aff_id=164521', false);
        $response->assertDontSee('https://www.tradingview.com/script/guest-home-card-secret/', false);
        $response->assertSee('View Chart');
    }

    public function test_user_without_subscription_can_see_public_chart_url_on_script_page(): void
    {
        $script = $this->createScriptWithTradingFile([
            'chart_url' => 'https://www.tradingview.com/chart/no-subscription-secret/',
            'tradingview_script_url' => 'https://www.tradingview.com/script/no-subscription-secret/',
        ]);

        $user = User::factory()->create();

        $response = $this->actingAs($user)->get(route('scripts.show', $script->slug));

        $response->assertOk();
        $response->assertSee('Upgrade');
        $response->assertSee('https://www.tradingview.com/chart/no-subscription-secret/?aff_id=164521', false);
        $response->assertSee('https://www.tradingview.com/script/no-subscription-secret/?aff_id=164521', false);
        $response->assertSee('View Live Chart on TradingView');
    }

    public function test_user_with_granted_script_access_can_see_homepage_strategy_card_chart_link(): void
    {
        $script = $this->createScriptWithTradingFile([
            'chart_url' => 'https://www.tradingview.com/chart/granted-home-card-chart/',
            'tradingview_script_url' => 'https://www.tradingview.com/script/granted-home-card-script/',
        ]);
        $user = User::factory()->create();

        $plan = Plan::factory()->create([
            'scripts' => [$script->id],
        ]);

        Subscription::factory()->create([
            'user_id' => $user->id,
            'plan_id' => $plan->id,
            'status' => Subscription::STATUS_ACTIVE,
            'expiry_at' => now()->addDays(30),
        ]);

        $username = TradingviewUsername::create([
            'user_id' => $user->id,
            'username' => 'authorized_home_card_user',
            'status' => TradingviewUsername::STATUS_APPROVED,
        ]);

        UserPlanPinescriptAccess::create([
            'user_id' => $user->id,
            'tradingview_username_id' => $username->id,
            'script_id' => $script->id,
            'status' => UserPlanPinescriptAccess::STATUS_GRANTED,
        ]);

        $response = $this->actingAs($user)->get(route('home'));

        $response->assertOk();
        $response->assertSee('https://www.tradingview.com/chart/granted-home-card-chart/', false);
        $response->assertSee('View Chart');
    }

    public function test_script_page_sanitizes_description_html_before_rendering(): void
    {
        $script = $this->createScriptWithTradingFile([
            'description' => '<p>Safe <strong>copy</strong></p><img src="https://example.com/x.png" onerror="alert(1)"><script>alert(1)</script><a href="javascript:alert(1)">bad</a>',
        ]);

        $response = $this->get(route('scripts.show', $script->slug));

        $response->assertOk();
        $response->assertSee('<p>Safe <strong>copy</strong></p>', false);
        $response->assertSee('<img src="https://example.com/x.png" alt="">', false);
        $response->assertDontSee('<script>alert(1)</script>', false);
        $response->assertDontSee('onerror=', false);
        $response->assertDontSee('javascript:alert(1)', false);
    }

    private function createScriptWithTradingFile(array $scriptOverrides = []): Script
    {
        Storage::fake(env('FILESYSTEM_DRIVER', 'local'));

        DB::table('storage_providers')->updateOrInsert(
            ['alias' => env('FILESYSTEM_DRIVER', 'local')],
            [
                'name' => 'Local',
                'handler' => 'local',
                'logo' => 'local.png',
                'credentials' => json_encode(['root' => storage_path('app')]),
                'status' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );

        $category = ScriptCategory::create([
            'name' => 'Performance Security Category',
            'description' => 'Performance authorization tests',
        ]);

        $script = Script::factory()->create(array_merge([
            'category_id' => $category->id,
            'slug' => 'secure-performance-script',
            'upload_path' => 'scripts/excel/private.xlsx',
            'is_enabled' => 1,
        ], $scriptOverrides));

        Storage::disk(env('FILESYSTEM_DRIVER', 'local'))->put(
            $script->upload_path,
            'test file contents'
        );

        return $script;
    }
}
