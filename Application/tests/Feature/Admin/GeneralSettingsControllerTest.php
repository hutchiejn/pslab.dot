<?php

namespace Tests\Feature\Admin;

use App\Models\Admin;
use App\Models\Settings;
use Database\Seeders\SettingsTableSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class GeneralSettingsControllerTest extends TestCase
{
    use RefreshDatabase;

    protected Admin $admin;
    protected string $envFilePath;
    protected string $envFileContents;
    protected bool $envFileExisted = false;
    protected string $colorsFilePath;
    protected bool $colorsFileExisted = false;
    protected ?string $colorsFileContents = null;
    protected bool $colorsDirectoryExisted = false;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware();

        $this->seed(SettingsTableSeeder::class);
        Settings::flushCache();

        $this->admin = Admin::factory()->create([
            'email' => 'settings-admin@test.com',
            'password' => bcrypt('password'),
        ]);

        $this->envFilePath = base_path('.env');
        $this->envFileExisted = file_exists($this->envFilePath);
        $this->envFileContents = $this->envFileExisted
            ? (string) file_get_contents($this->envFilePath)
            : '';

        $this->colorsFilePath = getcwd() . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'extra' . DIRECTORY_SEPARATOR . 'css' . DIRECTORY_SEPARATOR . 'colors.css';
        $this->colorsFileExisted = file_exists($this->colorsFilePath);
        $this->colorsFileContents = $this->colorsFileExisted
            ? (string) file_get_contents($this->colorsFilePath)
            : null;
        $this->colorsDirectoryExisted = is_dir(dirname($this->colorsFilePath));

        if (!$this->colorsDirectoryExisted) {
            mkdir(dirname($this->colorsFilePath), 0777, true);
        }
    }

    protected function tearDown(): void
    {
        if ($this->envFileExisted) {
            file_put_contents($this->envFilePath, $this->envFileContents);
        }

        if ($this->colorsFileExisted) {
            file_put_contents($this->colorsFilePath, $this->colorsFileContents ?? '');
        } elseif (file_exists($this->colorsFilePath)) {
            unlink($this->colorsFilePath);
        }

        if (!$this->colorsDirectoryExisted) {
            $directories = [
                dirname($this->colorsFilePath),
                dirname(dirname($this->colorsFilePath)),
                dirname(dirname(dirname($this->colorsFilePath))),
            ];

            foreach ($directories as $directory) {
                if (is_dir($directory) && count(scandir($directory)) === 2) {
                    rmdir($directory);
                }
            }
        }

        Settings::flushCache();

        parent::tearDown();
    }

    public function test_general_settings_update_persists_tradingview_expired_delay_days(): void
    {
        $response = $this->actingAs($this->admin, 'admin')
            ->post(route('admin.settings.general.update'), $this->validPayload([
                'tradingview_expired_delay_days' => 7,
                'delete_expired' => 14,
            ]));

        $response->assertRedirect();

        $subscriptionSettings = json_decode((string) DB::table('settings')
            ->where('key', 'subscription')
            ->value('value'));

        $this->assertSame(7, (int) $subscriptionSettings->tradingview_expired_delay_days);
    }

    public function test_general_settings_update_persists_two_factor_trust_days(): void
    {
        $response = $this->actingAs($this->admin, 'admin')
            ->post(route('admin.settings.general.update'), $this->validPayload([], [
                'two_factor_trust_days' => 30,
            ]));

        $response->assertRedirect();

        $generalSettings = json_decode((string) DB::table('settings')
            ->where('key', 'general')
            ->value('value'));

        $this->assertSame(30, (int) $generalSettings->two_factor_trust_days);
    }

    public function test_general_settings_rejects_invalid_two_factor_trust_days(): void
    {
        $response = $this->actingAs($this->admin, 'admin')
            ->from(route('admin.settings.general'))
            ->post(route('admin.settings.general.update'), $this->validPayload([], [
                'two_factor_trust_days' => 0,
            ]));

        $response->assertRedirect(route('admin.settings.general'));

        $generalSettings = json_decode((string) DB::table('settings')
            ->where('key', 'general')
            ->value('value'));

        $this->assertSame(15, (int) ($generalSettings->two_factor_trust_days ?? 15));
    }

    public function test_general_settings_rejects_tradingview_expired_delay_longer_than_delete_window(): void
    {
        $response = $this->actingAs($this->admin, 'admin')
            ->post(route('admin.settings.general.update'), $this->validPayload([
                'tradingview_expired_delay_days' => 30,
                'delete_expired' => 7,
            ]));

        $response->assertRedirect();

        $subscriptionSettings = json_decode((string) DB::table('settings')
            ->where('key', 'subscription')
            ->value('value'));

        $this->assertSame(0, (int) ($subscriptionSettings->tradingview_expired_delay_days ?? 0));
    }

    public function test_general_settings_update_persists_marketplace_toggle(): void
    {
        $this->assertTrue((bool) (settings('actions')->marketplace_status ?? false));

        $disable = $this->actingAs($this->admin, 'admin')
            ->post(route('admin.settings.general.update'), $this->validPayload());

        $disable->assertRedirect();

        $actions = json_decode((string) DB::table('settings')->where('key', 'actions')->value('value'));
        $this->assertSame(0, (int) $actions->marketplace_status);

        $payload = $this->validPayload();
        $payload['actions']['marketplace_status'] = '1';

        $enable = $this->actingAs($this->admin, 'admin')
            ->post(route('admin.settings.general.update'), $payload);

        $enable->assertRedirect();

        $actions = json_decode((string) DB::table('settings')->where('key', 'actions')->value('value'));
        $this->assertSame(1, (int) $actions->marketplace_status);
    }

    public function test_general_settings_update_persists_affiliate_settings(): void
    {
        $response = $this->actingAs($this->admin, 'admin')
            ->post(route('admin.settings.general.update'), $this->validPayload([], [], [
                'default_commission_percentage' => 35,
                'commission_duration_model' => 'first_3_months',
                'referral_cookie_duration_days' => 90,
                'allowed_payout_methods' => ['paypal', 'wise'],
            ]));

        $response->assertRedirect();

        $affiliateSettings = json_decode((string) DB::table('settings')
            ->where('key', 'affiliate')
            ->value('value'));

        $this->assertSame(35, (int) $affiliateSettings->default_commission_percentage);
        $this->assertSame('first_3_months', $affiliateSettings->commission_duration_model);
        $this->assertSame(90, (int) $affiliateSettings->referral_cookie_duration_days);
        $this->assertSame(['paypal', 'wise'], $affiliateSettings->allowed_payout_methods);
    }

    protected function validPayload(array $subscriptionOverrides = [], array $generalOverrides = [], array $affiliateOverrides = []): array
    {
        $general = settings('general');
        $limits = settings('limits');
        $theme = settings('theme');
        $currency = settings('currency');
        $colors = settings('colors');
        $affiliate = settings('affiliate');

        return [
            'general' => array_merge([
                'site_name' => $general->site_name ?? 'Pinescript Lab',
                'site_url' => $general->site_url ?? 'http://pscriptlab.test',
                'contact_email' => $general->contact_email ?: 'admin@example.com',
                'terms_of_service_link' => $general->terms_of_service_link ?? '/',
                'date_format' => $general->date_format ?? '10',
                'timezone' => $general->timezone ?? 'America/New_York',
                'two_factor_trust_days' => $general->two_factor_trust_days ?? 15,
            ], $generalOverrides),
            'limits' => [
                'home_page_images' => $limits->home_page_images ?? 12,
                'explore_page_images' => $limits->explore_page_images ?? 12,
            ],
            'theme' => [
                'mode_default' => $theme->mode_default ?? 'auto',
            ],
            'currency' => [
                'code' => $currency->code ?? 'USD',
                'symbol' => $currency->symbol ?? '$',
                'position' => $currency->position ?? 1,
            ],
            'subscription' => array_merge([
                'about_to_expire_reminder' => 3,
                'expired_reminder' => 3,
                'tradingview_expired_delay_days' => 0,
                'delete_expired' => 7,
                'stripe_grace_period' => 7,
                'billing_recovery_reminder_enabled' => 1,
                'billing_recovery_reminder_interval_days' => 7,
            ], $subscriptionOverrides),
            'affiliate' => array_merge([
                'default_commission_percentage' => $affiliate->default_commission_percentage ?? 20,
                'commission_duration_model' => $affiliate->commission_duration_model ?? 'recurring_forever',
                'referral_cookie_duration_days' => $affiliate->referral_cookie_duration_days ?? 60,
                'minimum_payout_request_amount' => $affiliate->minimum_payout_request_amount ?? 50,
                'allowed_payout_methods' => ['paypal', 'gcash'],
            ], $affiliateOverrides),
            'colors' => [
                'primary_color' => $colors->primary_color ?? '#8F37FF',
                'secondary_color' => $colors->secondary_color ?? '#641BC0',
                'third_color' => $colors->third_color ?? '#0F0B1D',
                'background_color' => $colors->background_color ?? '#FAFBFF',
                'dark_mode_primary_color' => $colors->dark_mode_primary_color ?? '#0F0B1D',
                'dark_mode_secondary_color' => $colors->dark_mode_secondary_color ?? '#1E1439',
                'dark_mode_third_color' => $colors->dark_mode_third_color ?? '#2A1B45',
                'dark_mode_background_color' => $colors->dark_mode_background_color ?? '#0F0B1D',
            ],
        ];
    }
}
