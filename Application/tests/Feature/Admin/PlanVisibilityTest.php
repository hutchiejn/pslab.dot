<?php

namespace Tests\Feature\Admin;

use App\Http\Controllers\Admin\PlanController;
use App\Http\Controllers\GlobalController;
use App\Http\Controllers\LandingController;
use App\Models\Plan;
use App\Models\Script;
use App\Models\Subscription;
use App\Models\User;
use App\Services\FaqContentService;
use App\Services\PlanDisplayService;
use App\Services\TradingBots\MarketplaceAvailabilityService;
use App\Services\UserActivationService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Mockery;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

class PlanVisibilityTest extends TestCase
{
    use UsesMinimalTradingBotSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootMinimalTradingBotSchema();
        Schema::table('plans', function (Blueprint $table) {
            $table->unsignedInteger('max_tradingview_usernames')->nullable();
            $table->unsignedSmallInteger('trial_days')->default(0);
        });
        Schema::table('scripts', function (Blueprint $table) {
            $table->boolean('is_enabled')->default(true);
        });
    }

    public function test_admin_can_create_a_hidden_plan_then_show_it_without_changing_subscriptions(): void
    {
        $scriptId = DB::table('scripts')->insertGetId(['title' => 'Example']);
        $payload = [
            'name' => 'Private plan', 'short_description' => 'Private plan for testing',
            'interval' => Plan::INTERVAL_MONTHLY, 'is_free' => 1, 'price' => '0.00',
            'scripts' => [$scriptId], 'is_visible' => '0',
        ];
        $this->actingAs($this->createAdmin(), 'admin')
            ->post(route('admin.plans.store'), $payload)
            ->assertRedirect(route('admin.plans.index'));

        $plan = Plan::where('name', 'Private plan')->sole();
        $this->assertFalse($plan->is_visible);
        $user = User::factory()->create();
        $subscription = Subscription::withoutEvents(fn () => Subscription::create([
            'user_id' => $user->id, 'plan_id' => $plan->id, 'expiry_at' => now()->addMonth(),
        ]));
        $before = $subscription->fresh()->getAttributes();

        foreach (['1', '0', '1'] as $visibility) {
            $this->put(route('admin.plans.update', $plan), array_replace($payload, ['is_visible' => $visibility]))
                ->assertRedirect();
            $this->assertSame($visibility === '1', $plan->fresh()->is_visible);
            $this->assertSame($before, $subscription->fresh()->getAttributes());
            $this->assertSame($plan->id, $subscription->fresh()->plan->id);
        }

        $plan->refresh()->update(['is_visible' => false]);
        unset($payload['is_visible']);
        $this->put(route('admin.plans.update', $plan), $payload)->assertRedirect();
        $this->assertFalse($plan->fresh()->is_visible);
    }

    public function test_new_plans_are_visible_when_no_visibility_value_is_supplied(): void
    {
        $scriptId = DB::table('scripts')->insertGetId(['title' => 'Example']);
        $this->actingAs($this->createAdmin(), 'admin')->post(route('admin.plans.store'), [
            'name' => 'Public plan', 'short_description' => 'Public plan for testing',
            'interval' => Plan::INTERVAL_MONTHLY, 'is_free' => 1, 'price' => '0.00',
            'scripts' => [$scriptId],
        ])->assertRedirect(route('admin.plans.index'));

        $this->assertTrue(Plan::where('name', 'Public plan')->sole()->is_visible);
    }

    public function test_visibility_requires_admin_authentication_and_a_boolean_value(): void
    {
        $plan = Plan::factory()->free()->create();
        $this->put(route('admin.plans.update', $plan), ['is_visible' => '0'])
            ->assertRedirect(route('admin.login'));
        $this->assertTrue($plan->fresh()->is_visible);

        $this->actingAs($this->createAdmin(), 'admin')->put(route('admin.plans.update', $plan), [
            'name' => $plan->name, 'short_description' => $plan->short_description,
            'scripts' => [1], 'is_visible' => 'invalid',
        ])->assertRedirect();
        $this->assertTrue($plan->fresh()->is_visible);
    }

    public function test_public_pricing_excludes_hidden_plans_but_admin_lists_keep_them(): void
    {
        foreach ([Plan::INTERVAL_DAILY, Plan::INTERVAL_MONTHLY, Plan::INTERVAL_YEARLY] as $interval) {
            Plan::factory()->create(['interval' => $interval, 'is_visible' => true]);
            Plan::factory()->create(['interval' => $interval, 'is_visible' => false]);
        }
        $public = app(GlobalController::class)->pricing(app(PlanDisplayService::class))->getData();
        $admin = app(PlanController::class)->index()->getData();
        foreach (['dailyPlans', 'monthlyPlans', 'yearlyPlans'] as $key) {
            $this->assertCount(1, $public[$key]);
            $this->assertTrue($public[$key]->sole()->is_visible);
            $this->assertCount(2, $admin[$key]);
        }
    }

    public function test_homepage_excludes_hidden_plans(): void
    {
        $visible = Plan::factory()->create();
        Plan::factory()->create(['is_visible' => false]);
        $activation = Mockery::mock(UserActivationService::class);
        $activation->shouldReceive('appendScriptAccessStates')->once();
        $activation->shouldReceive('buildApprovalTimeline')->once()->andReturn([]);
        $marketplace = Mockery::mock(MarketplaceAvailabilityService::class);
        $marketplace->shouldReceive('isEnabledByAdmin')->once()->andReturn(false);

        $view = app(LandingController::class)->index(
            Request::create('/'), app(FaqContentService::class), $activation,
            $marketplace, app(PlanDisplayService::class)
        );

        $this->assertSame([$visible->id], $view->getData()['plans']->modelKeys());
    }

    public function test_script_plan_lists_filter_before_grouping_and_preserve_admin_assignments(): void
    {
        DB::connection()->getPdo()->sqliteCreateFunction('JSON_CONTAINS', fn ($json, $value) =>
            (int) in_array(json_decode($value, true), json_decode($json, true) ?? [], true), 2);
        $script = Script::findOrFail(DB::table('scripts')->insertGetId(['title' => 'Example']));
        $hidden = Plan::factory()->create(['name' => 'Same tier', 'scripts' => [$script->id], 'is_visible' => false]);
        $visible = Plan::factory()->create(['name' => 'Same tier', 'scripts' => [$script->id], 'interval' => Plan::INTERVAL_YEARLY]);

        $this->assertSame([$visible->id], $script->getIncludedPlans()->modelKeys());
        $this->assertSame([$hidden->id, $visible->id], $script->getAllIncludedPlans()->modelKeys());
        $scripts = Script::withIncludedPlans(Script::all());
        $this->assertSame([$visible->id], $scripts->sole()->getIncludedPlans()->modelKeys());
        $this->assertCount(2, $scripts->sole()->getAllIncludedPlans());
    }

    public function test_migration_keeps_existing_plans_visible_and_rolls_back_only_the_flag(): void
    {
        Schema::table('plans', fn (Blueprint $table) => $table->dropColumn('is_visible'));
        $plan = Plan::factory()->create();
        $migration = require database_path('migrations/2026_11_21_000001_add_is_visible_to_plans_table.php');
        $migration->up();
        $this->assertTrue($plan->fresh()->is_visible);
        $migration->down();
        $this->assertFalse(Schema::hasColumn('plans', 'is_visible'));
        $this->assertNotNull(Plan::find($plan->id));
    }
}
