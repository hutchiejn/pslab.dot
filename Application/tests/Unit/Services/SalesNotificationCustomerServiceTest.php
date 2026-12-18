<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Models\Plan;
use App\Models\SalesNotificationCustomer;
use App\Models\SalesNotificationSetting;
use App\Models\Subscription;
use App\Models\User;
use App\Services\SalesNotificationCustomerService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Tests\Concerns\UsesMinimalSalesNotificationSchema;
use Tests\TestCase;

class SalesNotificationCustomerServiceTest extends TestCase
{
    use UsesMinimalSalesNotificationSchema;

    private SalesNotificationCustomerService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bootMinimalSalesNotificationSchema();
        $this->service = new SalesNotificationCustomerService();
    }

    public function test_viewers_without_an_active_subscription_receive_normal_popup_notifications(): void
    {
        $basicPlan = $this->createPlan('Basic', 19.00, Plan::INTERVAL_MONTHLY);
        $premiumPlan = $this->createPlan('Premium', 49.00, Plan::INTERVAL_MONTHLY);

        $this->createCustomer('Alice', $basicPlan);
        $this->createCustomer('Bea', $premiumPlan);

        $viewer = User::factory()->create();
        Subscription::query()->create([
            'user_id' => $viewer->id,
            'plan_id' => $basicPlan->id,
            'generated_images' => 0,
            'status' => Subscription::STATUS_CANCELLED,
            'expiry_at' => Carbon::now()->addMonth(),
            'expired_at' => null,
        ]);

        $notifications = $this->popupNotificationsFor($viewer);

        $this->assertCount(2, $notifications);
        $this->assertSame(['subscribed'], array_values(array_unique($notifications->pluck('activity_past_tense')->all())));
        $this->assertEqualsCanonicalizing(
            ['Basic', 'Premium'],
            $notifications->pluck('product_name')->all()
        );
    }

    public function test_active_subscribers_only_receive_popup_notifications_for_higher_plans(): void
    {
        $currentPlan = $this->createPlan('Basic', 19.00, Plan::INTERVAL_MONTHLY);
        $upgradePlan = $this->createPlan('Premium', 49.00, Plan::INTERVAL_MONTHLY);
        $samePriceLongerIntervalPlan = $this->createPlan('Basic Annual', 19.00, Plan::INTERVAL_YEARLY);
        $samePriceSameIntervalPlan = $this->createPlan('Basic Plus', 19.00, Plan::INTERVAL_MONTHLY);
        $lowerPlan = $this->createPlan('Starter', 9.00, Plan::INTERVAL_YEARLY);

        $this->createCustomer('Alice', $currentPlan);
        $this->createCustomer('Bea', $upgradePlan);
        $this->createCustomer('Cara', $samePriceLongerIntervalPlan);
        $this->createCustomer('Dana', $samePriceSameIntervalPlan);
        $this->createCustomer('Ella', $lowerPlan);

        $viewer = User::factory()->create();
        Subscription::query()->create([
            'user_id' => $viewer->id,
            'plan_id' => $currentPlan->id,
            'generated_images' => 0,
            'status' => Subscription::STATUS_ACTIVE,
            'expiry_at' => Carbon::now()->addMonth(),
            'expired_at' => null,
        ]);

        $notifications = $this->popupNotificationsFor($viewer);

        $this->assertCount(2, $notifications);
        $this->assertSame(['upgraded'], array_values(array_unique($notifications->pluck('activity_past_tense')->all())));
        $this->assertEqualsCanonicalizing(
            ['Premium', 'Basic Annual'],
            $notifications->pluck('product_name')->all()
        );
    }

    public function test_popup_prices_use_current_public_plans_and_omit_legacy_amounts(): void
    {
        $plan = $this->createPlan('Investor', 69.00, Plan::INTERVAL_MONTHLY);
        $linked = $this->createCustomer('Linked', $plan);
        $legacy = $this->createCustomer('Legacy', $plan);
        $legacy->update(['plan_id' => null, 'subscribed_plan' => 'Retired plan']);
        $plan->update(['price' => 59.00]);

        $notifications = $this->popupNotificationsFor()->keyBy('id');

        $this->assertSame('$59.00', $notifications[$linked->id]['price']);
        $this->assertSame('Monthly plans from $59.00', $notifications[$legacy->id]['price']);

        $plan->update(['is_visible' => false]);
        $this->assertSame('', $this->popupNotificationsFor()->firstWhere('id', $linked->id)['price']);
    }

    public function test_transform_settings_returns_null_sound_url_when_no_sound_is_configured(): void
    {
        $settings = $this->service->settings();

        $payload = $this->service->transformSettings($settings);

        $this->assertArrayHasKey('sound_url', $payload);
        $this->assertNull($payload['sound_url']);
    }

    public function test_transform_settings_returns_a_public_sound_url_when_sound_is_configured(): void
    {
        $settings = $this->service->settings();
        $settings->update([
            'sound_path' => 'sales-notifications/sounds/chime.mp3',
        ]);

        $payload = $this->service->transformSettings($settings->fresh());

        $this->assertSame(
            asset('sales-notifications/sounds/chime.mp3'),
            $payload['sound_url']
        );
    }

    public function test_update_settings_stores_popup_sounds_in_a_public_path_for_local_usage(): void
    {
        $originalWorkingDirectory = getcwd();
        $repositoryRoot = dirname(base_path());
        $applicationDirectory = base_path();
        $storedSoundAbsolutePath = null;
        $unexpectedApplicationPath = null;

        chdir($applicationDirectory);

        try {
            $updated = $this->service->updateSettings(
                SalesNotificationSetting::defaultAttributes(),
                UploadedFile::fake()->create('popup.mp3', 128, 'audio/mpeg')
            );

            $settings = $this->service->settings()->fresh();
            $storedSoundAbsolutePath = $repositoryRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, (string) $settings->sound_path);
            $unexpectedApplicationPath = $applicationDirectory . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, (string) $settings->sound_path);

            $this->assertTrue($updated);
            $this->assertNotNull($settings->sound_path);
            $this->assertStringStartsWith('sales-notifications/sounds/', $settings->sound_path);
            $this->assertFileExists($storedSoundAbsolutePath);
            $this->assertFileDoesNotExist($unexpectedApplicationPath);
            $this->assertSame(
                asset($settings->sound_path),
                $this->service->transformSettings($settings)['sound_url']
            );
        } finally {
            if ($storedSoundAbsolutePath && file_exists($storedSoundAbsolutePath)) {
                @unlink($storedSoundAbsolutePath);
            }

            if ($originalWorkingDirectory !== false) {
                chdir($originalWorkingDirectory);
            }
        }
    }

    private function popupNotificationsFor(?User $viewer = null)
    {
        $customers = $this->service->customers();
        $countryNames = $this->service->countryNamesForCustomers($customers);
        $request = Request::create('/api/sales-notifications', 'GET', [], [], [], [
            'REMOTE_ADDR' => '127.0.0.1',
        ]);

        return $this->service->popupNotifications(
            $customers,
            $countryNames,
            SalesNotificationSetting::NAME_FORMAT_FULL,
            $request,
            $viewer
        );
    }

    private function createCustomer(string $firstName, Plan $plan): SalesNotificationCustomer
    {
        return SalesNotificationCustomer::query()->create([
            'first_name' => $firstName,
            'last_name' => 'Tester',
            'country_code' => 'US',
            'plan_id' => $plan->id,
            'subscribed_plan' => $plan->name,
            'subscribed_price' => $plan->price,
            'rating' => SalesNotificationCustomer::DEFAULT_RATING,
        ]);
    }

    private function createPlan(string $name, float $price, int $interval): Plan
    {
        return Plan::query()->create([
            'name' => $name,
            'short_description' => $name . ' plan',
            'interval' => $interval,
            'price' => $price,
            'scripts' => json_encode([]),
            'advertisements' => false,
            'custom_features' => null,
            'login_require' => true,
            'is_free' => false,
            'is_featured' => false,
        ]);
    }
}
