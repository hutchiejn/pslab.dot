<?php

namespace Tests\Feature\Admin;

use App\Models\Admin;
use App\Models\Plan;
use App\Models\Settings;
use App\Models\Subscription;
use App\Models\TradingviewUsername;
use App\Models\User;
use Database\Seeders\SettingsTableSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\View;
use Tests\TestCase;

class TradingviewExpiredPageCleanupTest extends TestCase
{
    use RefreshDatabase;

    protected Admin $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware();
        $this->seed(SettingsTableSeeder::class);
        Settings::flushCache();
        $this->admin = Admin::factory()->create([
            'email' => 'expired-page-admin@test.com',
            'password' => bcrypt('password'),
        ]);
        View::share('settings', Settings::allAsObject());
        View::share('unviewedUsersCount', 0);
        View::share('unreadContactsCount', 0);
        View::share('unviewedTransactionsCount', 0);
        View::share('unviewedSubscriptions', 0);
        View::share('unviewedGeneratedImages', 0);
        View::share('commentsNeedsAction', 0);
        View::share('manageTradingviewCount', 0);
        View::share('pendingTradingviewCount', 0);
        View::share('partialTradingviewCount', 0);
        View::share('expiredTradingviewCount', 0);
        View::share('unreadAdminNotifications', 0);
        View::share('unreadAdminNotificationsAll', collect());
        View::share('adminNotifications', collect());
        View::share('settingsMenuActive', false);
        View::share('extraFeaturesMenuActive', false);
        View::share('salesNotificationsMenuActive', false);
        View::share('salesNotificationsListActive', false);
        View::share('salesNotificationsPopupSettingsActive', false);
    }

    public function test_expired_page_lists_usernames_even_after_the_subscription_record_is_deleted(): void
    {
        $this->withoutExceptionHandling();

        $user = User::factory()->create();
        $plan = Plan::factory()->create();
        $subscription = Subscription::factory()->create([
            'user_id' => $user->id,
            'plan_id' => $plan->id,
            'status' => Subscription::STATUS_ACTIVE,
            'expiry_at' => now()->subDay(),
        ]);

        TradingviewUsername::create([
            'user_id' => $user->id,
            'username' => 'expired-cleanup-user',
            'status' => TradingviewUsername::STATUS_EXPIRED,
        ]);

        $subscription->delete();

        $response = $this->actingAs($this->admin, 'admin')
            ->get(route('admin.tradingview.expired'));

        $response->assertStatus(200);
        $response->assertSee('expired-cleanup-user');
        $response->assertSee('No subscription');
    }
}
