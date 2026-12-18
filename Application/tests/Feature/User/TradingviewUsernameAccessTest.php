<?php

namespace Tests\Feature\User;

use App\Http\Middleware\EnsureEmailIsVerified;
use App\Http\Middleware\MaintenanceMode;
use App\Http\Middleware\OAuthDataComplete;
use App\Http\Middleware\TowFactorVerify;
use App\Models\Plan;
use App\Models\Script;
use App\Models\ScriptCategory;
use App\Models\Subscription;
use App\Models\TradingviewUsername;
use App\Models\User;
use App\Models\UserPlanPinescriptAccess;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class TradingviewUsernameAccessTest extends TestCase
{
    use DatabaseTransactions;

    public function test_adding_a_tradingview_username_creates_pending_script_access_records()
    {
        $this->withoutMiddleware([
            EnsureEmailIsVerified::class,
            MaintenanceMode::class,
            OAuthDataComplete::class,
            TowFactorVerify::class,
        ]);

        $category = ScriptCategory::create([
            'name' => 'Feature Test Category ' . uniqid(),
            'description' => 'Testing category',
        ]);

        $script = Script::factory()->create([
            'category_id' => $category->id,
            'is_enabled' => true,
        ]);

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

        $response = $this->actingAs($user)->post(route('user.settings.set-tradingview-username'), [
            'tradingview_username' => 'demo_user_123',
        ]);

        $response->assertRedirect(route('user.settings.access'));

        $username = TradingviewUsername::where('user_id', $user->id)
            ->where('username', 'demo_user_123')
            ->first();

        $this->assertNotNull($username);
        $this->assertEquals(TradingviewUsername::STATUS_PENDING, $username->status);

        $this->assertDatabaseHas('user_plan_pinescript_access', [
            'user_id' => $user->id,
            'tradingview_username_id' => $username->id,
            'script_id' => $script->id,
            'status' => UserPlanPinescriptAccess::STATUS_PENDING,
        ]);
    }
}
