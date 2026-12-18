<?php

namespace Tests\Unit;

use App\Models\Plan;
use App\Models\Script;
use App\Models\ScriptCategory;
use App\Models\Subscription;
use App\Models\TradingviewUsername;
use App\Models\User;
use App\Models\UserPlanPinescriptAccess;
use App\Services\UserActivationService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class UserActivationServiceTest extends TestCase
{
    use DatabaseTransactions;

    protected UserActivationService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(UserActivationService::class);
    }

    public function test_it_requests_tradingview_username_when_script_is_in_plan_but_username_is_missing()
    {
        [$user, $script] = $this->createSubscribedUserWithScript();

        $result = $this->service->getScriptAccessState($script, $user);

        $this->assertEquals('username', $result['state']);
        $this->assertEquals('Add TradingView Username', $result['label']);
        $this->assertEquals(route('user.settings.access'), $result['url']);
    }

    public function test_it_shows_pending_approval_when_access_request_exists()
    {
        [$user, $script] = $this->createSubscribedUserWithScript();

        $username = TradingviewUsername::create([
            'user_id' => $user->id,
            'username' => 'pending_user',
            'status' => TradingviewUsername::STATUS_PENDING,
        ]);

        UserPlanPinescriptAccess::create([
            'user_id' => $user->id,
            'tradingview_username_id' => $username->id,
            'script_id' => $script->id,
            'status' => UserPlanPinescriptAccess::STATUS_PENDING,
        ]);

        $result = $this->service->getScriptAccessState($script, $user);

        $this->assertEquals('pending', $result['state']);
        $this->assertEquals('Pending Approval', $result['label']);
    }

    public function test_it_exposes_chart_url_for_guests_without_exposing_script_url(): void
    {
        [, $script] = $this->createSubscribedUserWithScript([
            'chart_url' => 'https://www.tradingview.com/chart/guest-demo',
            'tradingview_script_url' => 'https://www.tradingview.com/script/guest-demo',
        ]);

        $result = $this->service->getScriptAccessState($script, null);

        $this->assertEquals('guest', $result['state']);
        $this->assertSame(
            'https://www.tradingview.com/chart/guest-demo/?aff_id=164521',
            $result['additional_urls']['chart_url']
        );
        $this->assertSame(
            'https://www.tradingview.com/script/guest-demo?aff_id=164521',
            $result['additional_urls']['tradingview_script_url']
        );
    }

    public function test_it_exposes_chart_url_for_users_without_subscription(): void
    {
        $category = ScriptCategory::create([
            'name' => 'Public Chart Category ' . uniqid(),
            'description' => 'Testing public chart access',
        ]);

        $script = Script::factory()->create([
            'category_id' => $category->id,
            'is_enabled' => true,
            'chart_url' => 'https://www.tradingview.com/chart/no-subscription-demo',
            'tradingview_script_url' => 'https://www.tradingview.com/script/no-subscription-demo',
        ]);

        $user = User::factory()->create();

        $result = $this->service->getScriptAccessState($script, $user);

        $this->assertEquals('upgrade', $result['state']);
        $this->assertSame(
            'https://www.tradingview.com/chart/no-subscription-demo/?aff_id=164521',
            $result['additional_urls']['chart_url']
        );
        $this->assertSame(
            'https://www.tradingview.com/script/no-subscription-demo?aff_id=164521',
            $result['additional_urls']['tradingview_script_url']
        );
    }

    public function test_it_opens_tradingview_when_access_is_granted()
    {
        [$user, $script] = $this->createSubscribedUserWithScript([
            'chart_url' => 'https://www.tradingview.com/chart/demo',
            'tradingview_script_url' => 'https://www.tradingview.com/script/demo',
        ]);

        $username = TradingviewUsername::create([
            'user_id' => $user->id,
            'username' => 'approved_user',
            'status' => TradingviewUsername::STATUS_APPROVED,
        ]);

        UserPlanPinescriptAccess::create([
            'user_id' => $user->id,
            'tradingview_username_id' => $username->id,
            'script_id' => $script->id,
            'status' => UserPlanPinescriptAccess::STATUS_GRANTED,
        ]);

        $result = $this->service->getScriptAccessState($script, $user);

        $this->assertEquals('open', $result['state']);
        $this->assertStringContainsString('TradingView', $result['label']);
        $this->assertStringContainsString('https://www.tradingview.com/script/demo', $result['url']);
        $this->assertSame(
            'https://www.tradingview.com/chart/demo/?aff_id=164521',
            $result['additional_urls']['chart_url']
        );
        $this->assertSame(
            'https://www.tradingview.com/script/demo?aff_id=164521',
            $result['additional_urls']['tradingview_script_url']
        );
    }

    public function test_dashboard_data_includes_all_tradingview_usernames_in_checklist()
    {
        [$user] = $this->createSubscribedUserWithScript();

        TradingviewUsername::create([
            'user_id' => $user->id,
            'username' => 'alpha_user',
            'status' => TradingviewUsername::STATUS_APPROVED,
        ]);

        TradingviewUsername::create([
            'user_id' => $user->id,
            'username' => 'beta_user',
            'status' => TradingviewUsername::STATUS_PENDING,
        ]);

        $result = $this->service->getDashboardData($user->fresh());
        $usernameItem = collect($result['checklist'])->firstWhere('title', 'TradingView usernames');

        $this->assertNotNull($usernameItem);
        $this->assertEquals('2 usernames linked', $usernameItem['headline']);
        $this->assertEquals('View linked usernames', $usernameItem['action']['label']);
        $this->assertEquals('activationUsernamesModal', $usernameItem['action']['modal_id']);
        $this->assertCount(2, $result['username_details']);
        $this->assertSame(['beta_user', 'alpha_user'], array_column($result['username_details'], 'name'));
        $this->assertSame(['Pending', 'Approved'], array_column($result['username_details'], 'status_label'));
    }

    public function test_dashboard_data_marks_access_request_complete_when_username_is_saved(): void
    {
        [$user] = $this->createSubscribedUserWithScript();

        TradingviewUsername::create([
            'user_id' => $user->id,
            'username' => 'approved_dashboard_user',
            'status' => TradingviewUsername::STATUS_APPROVED,
        ]);

        $result = $this->service->getDashboardData($user->fresh());
        $accessRequestItem = collect($result['checklist'])->firstWhere('title', 'Access request');

        $this->assertNotNull($accessRequestItem);
        $this->assertSame('complete', $accessRequestItem['status']);
        $this->assertSame('Username saved', $accessRequestItem['headline']);
    }

    public function test_activation_dashboard_renders_access_request_as_complete_when_username_is_saved(): void
    {
        [$user] = $this->createSubscribedUserWithScript();

        TradingviewUsername::create([
            'user_id' => $user->id,
            'username' => 'approved_render_user',
            'status' => TradingviewUsername::STATUS_APPROVED,
        ]);

        $activationData = $this->service->getDashboardData($user->fresh());
        $html = view('user.gallery.partials.activation-dashboard', [
            'activationData' => $activationData,
        ])->render();

        $this->assertSame(
            1,
            preg_match('/Access request.*?badge-soft badge-ok.*?>\s*Complete\s*<.*?Username saved/s', $html)
        );
    }

    public function test_dashboard_data_uses_access_end_date_for_cancel_scheduled_subscriptions()
    {
        [$user] = $this->createSubscribedUserWithScript();

        $accessEndsAt = now()->addDays(17)->setSecond(0);

        Subscription::where('user_id', $user->id)->firstOrFail()->update([
            'stripe_subscription_id' => 'sub_test_cancelled_dashboard',
            'stripe_status' => 'active',
            'cancel_at_period_end' => true,
            'current_period_end_at' => $accessEndsAt,
            'expiry_at' => $accessEndsAt->copy()->addDay(),
        ]);

        $result = $this->service->getDashboardData($user->fresh());
        $subscriptionDisplay = $result['subscription_display'];
        $planName = Subscription::where('user_id', $user->id)->firstOrFail()->plan->name;

        $this->assertSame('cancelled', $subscriptionDisplay['reason']);
        $this->assertSame('cancel-scheduled', $subscriptionDisplay['state']);
        $this->assertSame($planName, $subscriptionDisplay['plan_name']);
        $this->assertSame('Cancels on', $subscriptionDisplay['date_label']);
        $this->assertSame('action', $subscriptionDisplay['date_status']);
        $this->assertSame('Resume Plan', data_get($subscriptionDisplay, 'action.label'));
        $this->assertSame('link', data_get($subscriptionDisplay, 'action.type'));
        $this->assertSame('GET', data_get($subscriptionDisplay, 'action.method'));
        $this->assertSame(route('user.settings.billing'), data_get($subscriptionDisplay, 'action.url'));
        $this->assertSame(
            $accessEndsAt->format('Y-m-d H:i:s'),
            optional($subscriptionDisplay['date'])->format('Y-m-d H:i:s')
        );
    }

    protected function createSubscribedUserWithScript(array $scriptOverrides = []): array
    {
        $category = ScriptCategory::create([
            'name' => 'Test Category ' . uniqid(),
            'description' => 'Testing category',
        ]);

        $script = Script::factory()->create(array_merge([
            'category_id' => $category->id,
            'is_enabled' => true,
        ], $scriptOverrides));

        $plan = Plan::factory()->create([
            'scripts' => [$script->id],
        ]);

        $user = User::factory()->create();

        Subscription::factory()->create([
            'user_id' => $user->id,
            'plan_id' => $plan->id,
            'status' => Subscription::STATUS_ACTIVE,
            'expiry_at' => now()->addDays(30),
        ]);

        return [$user->fresh(), $script->fresh()];
    }
}
