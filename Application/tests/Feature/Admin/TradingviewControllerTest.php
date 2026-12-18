<?php

namespace Tests\Feature\Admin;

use App\Models\Admin;
use App\Models\Settings;
use App\Models\User;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\TradingviewUsername;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TradingviewControllerTest extends TestCase
{
    use RefreshDatabase;

    protected $admin;

    protected function setUp(): void
    {
        parent::setUp();
        
        // Create an admin user for authentication
        $this->admin = Admin::factory()->create([
            'email' => 'admin@test.com',
            'password' => bcrypt('password'),
        ]);

        $this->seedSubscriptionSettings();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        Settings::flushCache();

        parent::tearDown();
    }

    public function test_pending_page_loads_successfully()
    {
        $response = $this->actingAs($this->admin, 'admin')
            ->get(route('admin.tradingview.pending'));

        $response->assertStatus(200);
        $response->assertViewIs('admin.tradingview.pending');
    }

    public function test_approved_page_loads_successfully()
    {
        $response = $this->actingAs($this->admin, 'admin')
            ->get(route('admin.tradingview.approved'));

        $response->assertStatus(200);
        $response->assertViewIs('admin.tradingview.approved');
    }

    public function test_expired_page_loads_successfully()
    {
        $response = $this->actingAs($this->admin, 'admin')
            ->get(route('admin.tradingview.expired'));

        $response->assertStatus(200);
        $response->assertViewIs('admin.tradingview.expired');
    }

    public function test_declined_page_loads_successfully()
    {
        $response = $this->actingAs($this->admin, 'admin')
            ->get(route('admin.tradingview.declined'));

        $response->assertStatus(200);
        $response->assertViewIs('admin.tradingview.declined');
    }

    public function test_removed_page_loads_successfully()
    {
        $response = $this->actingAs($this->admin, 'admin')
            ->get(route('admin.tradingview.removed'));

        $response->assertStatus(200);
        $response->assertViewIs('admin.tradingview.removed');
    }

    public function test_can_approve_pending_request()
    {
        // Create user with active subscription
        $user = User::factory()->create();
        $plan = Plan::factory()->create();
        $subscription = Subscription::factory()->create([
            'user_id' => $user->id,
            'plan_id' => $plan->id,
            'status' => 1,
            'expiry_at' => now()->addMonth(),
        ]);

        $tradingviewUsername = TradingviewUsername::create([
            'user_id' => $user->id,
            'username' => 'testuser',
            'status' => TradingviewUsername::STATUS_PENDING,
        ]);

        $response = $this->actingAs($this->admin, 'admin')
            ->post(route('admin.tradingview.approve', $tradingviewUsername));

        $response->assertRedirect();
        $response->assertSessionHas('success');
        
        $this->assertEquals(TradingviewUsername::STATUS_APPROVED, $tradingviewUsername->fresh()->status);
    }

    public function test_can_decline_pending_request()
    {
        $user = User::factory()->create();
        $tradingviewUsername = TradingviewUsername::create([
            'user_id' => $user->id,
            'username' => 'testuser',
            'status' => TradingviewUsername::STATUS_PENDING,
        ]);

        $response = $this->actingAs($this->admin, 'admin')
            ->post(route('admin.tradingview.decline', $tradingviewUsername));

        $response->assertRedirect();
        $response->assertSessionHas('success');
        
        $this->assertEquals(TradingviewUsername::STATUS_DECLINED, $tradingviewUsername->fresh()->status);
    }

    public function test_cannot_approve_without_active_subscription()
    {
        $user = User::factory()->create();
        $tradingviewUsername = TradingviewUsername::create([
            'user_id' => $user->id,
            'username' => 'testuser',
            'status' => TradingviewUsername::STATUS_PENDING,
        ]);

        $response = $this->actingAs($this->admin, 'admin')
            ->post(route('admin.tradingview.approve', $tradingviewUsername));

        $response->assertRedirect();
        $response->assertSessionHas('error');
        
        $this->assertEquals(TradingviewUsername::STATUS_PENDING, $tradingviewUsername->fresh()->status);
    }

    public function test_delayed_expiration_usernames_stay_visible_on_their_current_admin_pages_until_the_delay_elapses(): void
    {
        Carbon::setTestNow('2026-04-08 10:00:00');

        $this->seedSubscriptionSettings([
            'tradingview_expired_delay_days' => 7,
        ]);

        $approvedUsername = $this->createExpiredTradingviewUsername('approved-delay-user', TradingviewUsername::STATUS_APPROVED);
        $pendingUsername = $this->createExpiredTradingviewUsername('pending-delay-user', TradingviewUsername::STATUS_PENDING);
        $partialUsername = $this->createExpiredTradingviewUsername('partial-delay-user', TradingviewUsername::STATUS_PARTIAL);

        $this->actingAs($this->admin, 'admin')
            ->get(route('admin.tradingview.approved'))
            ->assertStatus(200)
            ->assertSee($approvedUsername->username)
            ->assertDontSee($pendingUsername->username)
            ->assertDontSee($partialUsername->username);

        $this->actingAs($this->admin, 'admin')
            ->get(route('admin.tradingview.pending'))
            ->assertStatus(200)
            ->assertSee($pendingUsername->username)
            ->assertDontSee($approvedUsername->username)
            ->assertDontSee($partialUsername->username);

        $this->actingAs($this->admin, 'admin')
            ->get(route('admin.tradingview.partial'))
            ->assertStatus(200)
            ->assertSee($partialUsername->username)
            ->assertDontSee($approvedUsername->username)
            ->assertDontSee($pendingUsername->username);

        $this->actingAs($this->admin, 'admin')
            ->get(route('admin.tradingview.expired'))
            ->assertStatus(200)
            ->assertDontSee($approvedUsername->username)
            ->assertDontSee($pendingUsername->username)
            ->assertDontSee($partialUsername->username);
    }

    protected function createExpiredTradingviewUsername(string $username, int $status): TradingviewUsername
    {
        $user = User::factory()->create();
        $plan = Plan::factory()->create();

        Subscription::factory()->create([
            'user_id' => $user->id,
            'plan_id' => $plan->id,
            'status' => Subscription::STATUS_ACTIVE,
            'expiry_at' => now()->subDay(),
        ]);

        return TradingviewUsername::create([
            'user_id' => $user->id,
            'username' => $username,
            'status' => $status,
        ]);
    }

    protected function seedSubscriptionSettings(array $overrides = []): void
    {
        DB::table('settings')->updateOrInsert(
            ['key' => 'subscription'],
            ['value' => json_encode(array_merge([
                'about_to_expire_reminder' => 3,
                'expired_reminder' => 3,
                'tradingview_expired_delay_days' => 0,
                'delete_expired' => 7,
                'stripe_grace_period' => 7,
                'billing_recovery_reminder_enabled' => 1,
                'billing_recovery_reminder_interval_days' => 7,
            ], $overrides))]
        );

        Settings::flushCache();
    }

}
