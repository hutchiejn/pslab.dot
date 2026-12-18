<?php

namespace Tests\Unit;

use App\Models\Plan;
use App\Models\Script;
use App\Models\ScriptCategory;
use App\Services\PlanDisplayService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Test suite for PlanDisplayService
 * Ensures SOLID compliance and accurate plan availability indicators
 */
class PlanDisplayServiceTest extends TestCase
{
    use RefreshDatabase;

    private PlanDisplayService $planDisplayService;
    private ScriptCategory $category;

    protected function setUp(): void
    {
        parent::setUp();
        $this->planDisplayService = new PlanDisplayService();
        $this->category = ScriptCategory::create(['name' => 'Plan fixture']);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function it_returns_not_available_when_script_has_no_plans()
    {
        $script = Script::factory()->create(['category_id' => $this->category->id]);
        
        $result = $this->planDisplayService->getScriptPlanAvailability($script);
        
        $this->assertFalse($result['available']);
        $this->assertEquals('Not available in any plan', $result['display_text']);
        $this->assertEquals('plan-badge-unavailable', $result['badge_class']);
        $this->assertEquals('fas fa-lock', $result['icon']);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function it_returns_correct_info_for_single_plan()
    {
        $script = Script::factory()->create(['category_id' => $this->category->id]);
        $plan = Plan::factory()->create([
            'name' => 'Basic',
            'is_free' => true,
            'scripts' => [$script->id]
        ]);
        
        $result = $this->planDisplayService->getScriptPlanAvailability($script);
        
        $this->assertTrue($result['available']);
        $this->assertEquals('Basic Plan', $result['display_text']);
        $this->assertEquals('plan-badge-free', $result['badge_class']);
        $this->assertEquals('fas fa-gift', $result['icon']);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function it_handles_multiple_plans_correctly()
    {
        $script = Script::factory()->create(['category_id' => $this->category->id]);
        
        Plan::factory()->create([
            'name' => 'Basic',
            'is_free' => true,
            'scripts' => [$script->id]
        ]);
        
        Plan::factory()->create([
            'name' => 'Premium',
            'is_free' => false,
            'scripts' => [$script->id]
        ]);
        
        $result = $this->planDisplayService->getScriptPlanAvailability($script);
        
        $this->assertTrue($result['available']);
        $this->assertStringContainsString('Plans', $result['display_text']);
        $this->assertEquals('plan-badge-mixed', $result['badge_class']); // Mixed free and paid
        $this->assertEquals('fas fa-layer-group', $result['icon']);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function it_formats_plan_display_text_correctly_for_many_plans()
    {
        $script = Script::factory()->create(['category_id' => $this->category->id]);
        
        $planNames = ['Basic', 'Standard', 'Premium', 'Enterprise'];
        foreach ($planNames as $name) {
            Plan::factory()->create([
                'name' => $name,
                'is_free' => false,
                'scripts' => [$script->id]
            ]);
        }
        
        $result = $this->planDisplayService->getScriptPlanAvailability($script);
        
        $this->assertTrue($result['available']);
        $this->assertStringContainsString('+2 more', $result['display_text']);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function it_returns_detailed_plan_info()
    {
        $script = Script::factory()->create(['category_id' => $this->category->id]);
        $plan = Plan::factory()->create([
            'name' => 'Premium',
            'is_free' => false,
            'price' => 29.99,
            'interval' => 1, // Monthly
            'scripts' => [$script->id]
        ]);
        
        $result = $this->planDisplayService->getDetailedPlanInfo($script);
        
        $this->assertCount(1, $result);
        $this->assertEquals('Premium', $result[0]['name']);
        $this->assertSame(0, $result[0]['is_free']);
        $this->assertEquals(29.99, $result[0]['price']);
        $this->assertEquals('Monthly', $result[0]['interval_text']);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function it_checks_user_script_access_correctly()
    {
        $script = Script::factory()->create(['category_id' => $this->category->id]);
        $plan = Plan::factory()->create([
            'scripts' => [$script->id]
        ]);
        
        // Test without user
        $result = $this->planDisplayService->getUserScriptAccess($script, null);
        $this->assertFalse($result['has_access']);
        $this->assertEquals('No active subscription', $result['reason']);
        
        // Test with user but script not in plan
        $user = \App\Models\User::factory()->create();
        $subscription = \App\Models\Subscription::factory()->create([
            'user_id' => $user->id,
            'plan_id' => $plan->id,
            'expiry_at' => now()->addMonth(),
        ]);
        $user->refresh();
        
        $otherScript = Script::factory()->create(['category_id' => $this->category->id]);
        $result = $this->planDisplayService->getUserScriptAccess($otherScript, $user);
        $this->assertFalse($result['has_access']);
        $this->assertEquals('Script not included in current plan', $result['reason']);
        
        // Test with user and script in plan
        $result = $this->planDisplayService->getUserScriptAccess($script, $user);
        $this->assertTrue($result['has_access']);
        $this->assertEquals('Included in current plan', $result['reason']);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function it_provides_upgrade_suggestions()
    {
        $script = Script::factory()->create(['category_id' => $this->category->id]);
        
        $basicPlan = Plan::factory()->create([
            'name' => 'Basic',
            'price' => 9.99,
            'scripts' => [$script->id]
        ]);
        
        $premiumPlan = Plan::factory()->create([
            'name' => 'Premium',
            'price' => 29.99,
            'scripts' => [$script->id]
        ]);
        
        $user = \App\Models\User::factory()->create();
        $subscription = \App\Models\Subscription::factory()->create([
            'user_id' => $user->id,
            'plan_id' => $basicPlan->id,
            'expiry_at' => now()->addMonth(),
        ]);
        $user->refresh();
        
        $result = $this->planDisplayService->getPlanUpgradeSuggestions($script, $user);
        
        $this->assertCount(1, $result['suggestions']);
        $this->assertEquals('Premium', $result['suggestions'][0]['name']);
        $this->assertEquals('Basic', $result['current_plan']['name']);
    }

    public function test_it_preserves_legacy_script_id_types_and_plan_visibility(): void
    {
        $script = Script::factory()->create(['category_id' => $this->category->id]);
        $text = Plan::factory()->create(['name' => 'Text ID', 'scripts' => [(string) $script->id]]);
        $number = Plan::factory()->create(['name' => 'Numeric ID', 'scripts' => [(int) $script->id]]);
        $hidden = Plan::factory()->create(['name' => 'Hidden', 'scripts' => [(int) $script->id], 'is_visible' => false]);

        $this->assertEqualsCanonicalizing([$text->id, $number->id, $hidden->id], $script->getAllIncludedPlans()->modelKeys());
        $this->assertEqualsCanonicalizing([$text->id, $number->id], $script->getIncludedPlans()->modelKeys());
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function it_handles_edge_cases_gracefully()
    {
        $script = Script::factory()->create(['category_id' => $this->category->id]);
        
        // Test with empty plans collection
        $result = $this->planDisplayService->getScriptPlanAvailability($script);
        $this->assertFalse($result['available']);
        
        // Test with null user
        $result = $this->planDisplayService->getUserScriptAccess($script, null);
        $this->assertFalse($result['has_access']);
        
        // Test detailed info with no plans
        $result = $this->planDisplayService->getDetailedPlanInfo($script);
        $this->assertEmpty($result);
    }
}