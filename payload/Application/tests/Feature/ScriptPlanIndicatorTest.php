<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Models\Script;
use App\Models\ScriptCategory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Feature test for script plan indicators in the UI
 * Ensures plan availability is displayed accurately to users
 */
class ScriptPlanIndicatorTest extends TestCase
{
    use RefreshDatabase;

    #[\PHPUnit\Framework\Attributes\Test]
    public function script_cards_display_plan_availability_indicators()
    {
        $category = ScriptCategory::factory()->create(['name' => 'Technical Analysis']);
        
        // Create a script with plans
        $script = Script::factory()->create([
            'name' => 'RSI Indicator',
            'category_id' => $category->id,
            'is_enabled' => true
        ]);
        
        $plan = Plan::factory()->create([
            'name' => 'Basic',
            'is_free' => true,
            'scripts' => [$script->id]
        ]);
        
        $response = $this->get(route('scripts.index'));
        
        $response->assertStatus(200);
        $response->assertSee('RSI Indicator');
        $response->assertSee('Basic Plan');
        $response->assertSee('plan-badge-free'); // Free plan badge class
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function script_cards_show_multiple_plans_correctly()
    {
        $script = Script::factory()->create([
            'name' => 'MACD Strategy',
            'is_enabled' => true
        ]);
        
        Plan::factory()->create([
            'name' => 'Basic',
            'is_free' => true,
            'scripts' => [$script->id]
        ]);
        
        Plan::factory()->create([
            'name' => 'Premium',
            'is_free' => false,
            'price' => 29.99,
            'scripts' => [$script->id]
        ]);
        
        $response = $this->get(route('scripts.index'));
        
        $response->assertStatus(200);
        $response->assertSee('MACD Strategy');
        $response->assertSee('Plans'); // Should show "Plans" for multiple
        $response->assertSee('plan-badge-mixed'); // Mixed plan badge class
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function script_cards_show_not_available_for_scripts_without_plans()
    {
        $script = Script::factory()->create([
            'name' => 'Orphaned Script',
            'is_enabled' => true
        ]);
        
        // Don't create any plans for this script
        
        $response = $this->get(route('scripts.index'));
        
        $response->assertStatus(200);
        $response->assertSee('Orphaned Script');
        $response->assertSee('Not available in any plan');
        $response->assertSee('plan-badge-unavailable'); // Unavailable badge class
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function plan_indicators_work_on_homepage()
    {
        $script = Script::factory()->create([
            'name' => 'Featured Script',
            'is_enabled' => true
        ]);
        
        Plan::factory()->create([
            'name' => 'Premium',
            'is_free' => false,
            'scripts' => [$script->id]
        ]);
        
        $response = $this->get(route('home'));
        
        $response->assertStatus(200);
        $response->assertSee('Featured Script');
        $response->assertSee('Premium Plan');
        $response->assertSee('fas fa-crown'); // Premium plan icon
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function plan_indicators_include_tooltips_with_detailed_info()
    {
        $script = Script::factory()->create([
            'name' => 'Tooltip Test Script',
            'is_enabled' => true
        ]);
        
        Plan::factory()->create([
            'name' => 'Standard',
            'is_free' => false,
            'price' => 19.99,
            'interval' => 1, // Monthly
            'scripts' => [$script->id]
        ]);
        
        $response = $this->get(route('scripts.index'));
        
        $response->assertStatus(200);
        $response->assertSee('data-bs-toggle="tooltip"');
        $response->assertSee('Available in:');
        $response->assertSee('Standard');
        $response->assertSee('$19.99');
        $response->assertSee('month');
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function script_view_page_shows_plan_information()
    {
        $script = Script::factory()->create([
            'name' => 'Detailed Script',
            'slug' => 'detailed-script',
            'is_enabled' => true
        ]);
        
        Plan::factory()->create([
            'name' => 'Enterprise',
            'is_free' => false,
            'price' => 99.99,
            'interval' => 2, // Yearly
            'scripts' => [$script->id]
        ]);
        
        $response = $this->get(route('scripts.show', $script->slug));
        
        $response->assertStatus(200);
        $response->assertSee('Detailed Script');
        // The script view page should also show plan information
        $response->assertSee('Enterprise Plan');
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function plan_indicators_handle_performance_efficiently()
    {
        // Create multiple scripts with plans to test N+1 query prevention
        $scripts = Script::factory()->count(20)->create(['is_enabled' => true]);
        
        $plan = Plan::factory()->create([
            'name' => 'Bulk Test Plan',
            'is_free' => true,
            'scripts' => $scripts->pluck('id')->toArray()
        ]);
        
        // Enable query logging to verify efficient queries
        \DB::enableQueryLog();
        
        $response = $this->get(route('scripts.index'));
        
        $queries = \DB::getQueryLog();
        \DB::disableQueryLog();
        
        $response->assertStatus(200);
        
        // Should not have excessive queries (N+1 problem)
        // With proper eager loading, should be minimal queries regardless of script count
        $this->assertLessThan(10, count($queries), 'Too many database queries detected. Check for N+1 query problem.');
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function component_renders_with_different_sizes()
    {
        $script = Script::factory()->create([
            'name' => 'Size Test Script',
            'is_enabled' => true
        ]);
        
        Plan::factory()->create([
            'name' => 'Test Plan',
            'is_free' => true,
            'scripts' => [$script->id]
        ]);
        
        // Test that the component can be rendered with different sizes
        $component = new \App\View\Components\ScriptPlanIndicator($script, 'lg', true, true);
        
        $this->assertEquals('badge-lg px-4 py-2', $component->getSizeClasses());
        $this->assertEquals('0.95rem', $component->getFontSize());
        
        $smallComponent = new \App\View\Components\ScriptPlanIndicator($script, 'xs');
        $this->assertEquals('badge-xs px-1 py-0', $smallComponent->getSizeClasses());
        $this->assertEquals('0.65rem', $smallComponent->getFontSize());
    }
}