<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Settings;
use App\Models\User;
use App\Services\TwoFactorRateLimitService;
use App\Services\TwoFactorTrustedDeviceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Tests\TestCase;

class TwoFactorRateLimitTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';

        DB::table('settings')->updateOrInsert(
            ['key' => 'maintenance'],
            ['value' => json_encode(['status' => false])]
        );

        DB::table('settings')->updateOrInsert(
            ['key' => 'actions'],
            ['value' => json_encode([
                'email_verification_status' => false,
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
            ['key' => 'general'],
            ['value' => json_encode([
                'site_name' => 'PinescriptLab',
                'terms_of_service_link' => '',
                'two_factor_trust_days' => 15,
            ])]
        );

        DB::table('settings')->updateOrInsert(
            ['key' => 'theme'],
            ['value' => json_encode([
                'mode_default' => 'dark',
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

    public function test_user_otp_verification_is_locked_after_repeated_failures(): void
    {
        $google2fa = app('pragmarx.google2fa');
        $secret = $google2fa->generateSecretKey();
        $invalidCode = $google2fa->getCurrentOtp($secret) === '000000' ? '111111' : '000000';

        $user = User::factory()->create([
            'google2fa_status' => true,
            'google2fa_secret' => encrypt($secret),
        ]);

        for ($attempt = 0; $attempt < 4; $attempt++) {
            $response = $this->actingAs($user)->post(route('2fa.verify'), [
                'otp_code' => $invalidCode,
            ]);

            $response->assertStatus(302);
        }

        $response = $this->actingAs($user)->post(route('2fa.verify'), [
            'otp_code' => $invalidCode,
        ]);

        $response->assertStatus(302);
        $this->assertOtpIsLocked('user', $user->id, route('2fa.verify'));

        $response = $this->actingAs($user)->post(route('2fa.verify'), [
            'otp_code' => $invalidCode,
        ]);

        $response->assertStatus(302);
    }

    public function test_user_2fa_verification_page_renders_existing_view(): void
    {
        $google2fa = app('pragmarx.google2fa');
        $user = User::factory()->create([
            'google2fa_status' => true,
            'google2fa_secret' => encrypt($google2fa->generateSecretKey()),
        ]);

        $response = $this->actingAs($user)->get(route('2fa.verify'));

        $response->assertOk();
        $response->assertSee('2FA Verification');
    }

    public function test_user_valid_otp_redirects_to_dashboard_and_sets_2fa_session(): void
    {
        $google2fa = app('pragmarx.google2fa');
        $secret = $google2fa->generateSecretKey();
        $user = User::factory()->create([
            'google2fa_status' => true,
            'google2fa_secret' => encrypt($secret),
        ]);

        $response = $this->actingAs($user)->post(route('2fa.verify'), [
            'otp_code' => $google2fa->getCurrentOtp($secret),
        ]);

        $response->assertRedirect(route('user.dashboard.index'));
        $response->assertSessionHas('2fa', $user->id);
        $response->assertCookie(TwoFactorTrustedDeviceService::COOKIE_NAME);
    }

    public function test_user_with_enabled_2fa_without_trusted_device_redirects_to_verify(): void
    {
        Route::middleware(['web', 'auth', '2fa.verify'])->get('/__2fa-untrusted-test', fn () => 'ok');

        $google2fa = app('pragmarx.google2fa');
        $user = User::factory()->create([
            'google2fa_status' => true,
            'google2fa_secret' => encrypt($google2fa->generateSecretKey()),
        ]);

        $this->actingAs($user)
            ->get('/__2fa-untrusted-test')
            ->assertRedirect(route('2fa.verify'));
    }

    public function test_user_with_enabled_2fa_and_trusted_device_can_skip_verify(): void
    {
        Route::middleware(['web', 'auth', '2fa.verify'])->get('/__2fa-trusted-test', fn () => 'ok');

        $google2fa = app('pragmarx.google2fa');
        $user = User::factory()->create([
            'google2fa_status' => true,
            'google2fa_secret' => encrypt($google2fa->generateSecretKey()),
        ]);
        $trustedDevice = app(TwoFactorTrustedDeviceService::class);

        $this->actingAs($user)
            ->withCookie(TwoFactorTrustedDeviceService::COOKIE_NAME, $trustedDevice->token($user))
            ->get('/__2fa-trusted-test')
            ->assertOk()
            ->assertSee('ok');
    }

    public function test_user_disabling_2fa_expires_trusted_device_cookie(): void
    {
        $google2fa = app('pragmarx.google2fa');
        $secret = $google2fa->generateSecretKey();
        $user = User::factory()->create([
            'google2fa_status' => true,
            'google2fa_secret' => encrypt($secret),
        ]);

        $response = $this->actingAs($user)
            ->withSession(['2fa' => $user->id])
            ->post(route('user.settings.2fa.disable'), [
                'otp_code' => $google2fa->getCurrentOtp($secret),
            ]);

        $response->assertRedirect();
        $response->assertCookieExpired(TwoFactorTrustedDeviceService::COOKIE_NAME);
        $this->assertFalse((bool) $user->fresh()->google2fa_status);
    }

    public function test_login_page_renders_when_general_settings_are_missing(): void
    {
        View::share('settings', (object) [
            'actions' => (object) [
                'language_menu_status' => false,
                'registration_status' => true,
            ],
            'colors' => (object) [
                'primary_color' => '#6f42c1',
            ],
            'media' => (object) [
                'favicon' => 'images/favicon.ico',
                'dark_logo' => 'images/logo-dark.png',
                'light_logo' => 'images/logo-light.png',
                'social_image' => 'images/social.png',
            ],
        ]);

        $response = $this->get(route('login'));

        $response->assertOk();
        $response->assertSee('Sign In');
    }

    public function test_login_page_renders_when_widget_extensions_are_missing(): void
    {
        DB::table('extensions')
            ->whereIn('alias', ['google_analytics', 'tawk_to', 'trustip', 'meta_pixel'])
            ->delete();

        $response = $this->get(route('login'));

        $response->assertOk();
        $response->assertSee('Sign In');
    }

    public function test_user_dashboard_renders_when_shared_settings_media_is_missing(): void
    {
        $user = User::factory()->create([
            'google2fa_status' => false,
        ]);

        View::share('settings', (object) [
            'actions' => (object) [
                'language_menu_status' => false,
                'registration_status' => true,
                'gdpr_cookie_status' => false,
            ],
            'general' => (object) [
                'site_name' => 'PinescriptLab',
                'terms_of_service_link' => '',
            ],
            'colors' => (object) [
                'primary_color' => '#6f42c1',
            ],
        ]);

        $response = $this->actingAs($user)->get(route('user.dashboard.index'));

        $response->assertOk();
        $response->assertSee('Subscription: Inactive');
    }

    public function test_user_dashboard_renders_when_actions_settings_row_is_missing(): void
    {
        $user = User::factory()->create([
            'google2fa_status' => false,
        ]);

        DB::table('settings')->where('key', 'actions')->delete();
        Settings::flushCache();
        View::share('settings', Settings::allAsObject());

        $response = $this->actingAs($user)->get(route('user.dashboard.index'));

        $response->assertOk();
        $response->assertSee('Subscription: Inactive');
    }

    public function test_admin_otp_verification_is_locked_after_repeated_failures(): void
    {
        $google2fa = app('pragmarx.google2fa');
        $secret = $google2fa->generateSecretKey();
        $invalidCode = $google2fa->getCurrentOtp($secret) === '000000' ? '111111' : '000000';

        $admin = Admin::factory()->create([
            'google2fa_status' => true,
            'google2fa_secret' => encrypt($secret),
        ]);

        for ($attempt = 0; $attempt < 4; $attempt++) {
            $response = $this->actingAs($admin, 'admin')->post(route('admin.2fa.verify'), [
                'otp_code' => $invalidCode,
            ]);

            $response->assertStatus(302);
        }

        $response = $this->actingAs($admin, 'admin')->post(route('admin.2fa.verify'), [
            'otp_code' => $invalidCode,
        ]);

        $response->assertStatus(302);
        $this->assertOtpIsLocked('admin', $admin->id, route('admin.2fa.verify'));

        $response = $this->actingAs($admin, 'admin')->post(route('admin.2fa.verify'), [
            'otp_code' => $invalidCode,
        ]);

        $response->assertStatus(302);
    }

    private function assertOtpIsLocked(string $actorType, int $actorId, string $uri): void
    {
        $request = Request::create($uri, 'POST', [], [], [], [
            'REMOTE_ADDR' => '127.0.0.1',
        ]);

        $this->assertGreaterThan(
            0,
            app(TwoFactorRateLimitService::class)->lockoutSeconds($actorType, $actorId, $request)
        );
    }
}
