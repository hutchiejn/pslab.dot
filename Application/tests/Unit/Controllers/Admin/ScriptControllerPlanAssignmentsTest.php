<?php

namespace Tests\Unit\Controllers\Admin;

use App\Http\Controllers\Admin\Scripts\ScriptController;
use App\Models\Plan;
use App\Models\Script;
use App\Services\PlanScriptChangeService;
use App\Services\RichTextSanitizerService;
use Mockery;
use Tests\Concerns\UsesMinimalPlanScriptSchema;
use Tests\TestCase;

class ScriptControllerPlanAssignmentsTest extends TestCase
{
    use UsesMinimalPlanScriptSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bootMinimalPlanScriptSchema();
    }

    protected function tearDown(): void
    {
        Mockery::close();

        parent::tearDown();
    }

    public function test_update_plan_assignments_delegates_modified_plans_to_the_shared_service(): void
    {
        $script = $this->createScript();
        $planToAdd = Plan::factory()->create(['scripts' => []]);
        $planToRemove = Plan::factory()->create(['scripts' => [$script->id]]);

        $capturedChanges = [];

        $planScriptChangeService = Mockery::mock(PlanScriptChangeService::class);
        $planScriptChangeService->shouldReceive('handle')
            ->twice()
            ->andReturnUsing(function ($plan, $oldScriptIds, $newScriptIds) use (&$capturedChanges) {
                $capturedChanges[] = [
                    'plan_id' => (int) $plan->id,
                    'old' => array_values(array_map('intval', $oldScriptIds)),
                    'new' => array_values(array_map('intval', $newScriptIds)),
                ];
            });

        $controller = new ScriptController(
            $planScriptChangeService,
            app(RichTextSanitizerService::class)
        );

        $invoker = \Closure::bind(function (Script $script, array $selectedPlanIds) {
            $this->updatePlanAssignments($script, $selectedPlanIds);
        }, $controller, ScriptController::class);

        $invoker($script, [$planToAdd->id]);

        $this->assertSame([(int) $script->id], array_map('intval', Plan::find($planToAdd->id)->scripts ?? []));
        $this->assertSame([], array_map('intval', Plan::find($planToRemove->id)->scripts ?? []));

        $changesByPlan = collect($capturedChanges)->keyBy('plan_id');

        $this->assertSame([], $changesByPlan[$planToAdd->id]['old']);
        $this->assertSame([(int) $script->id], $changesByPlan[$planToAdd->id]['new']);
        $this->assertSame([(int) $script->id], $changesByPlan[$planToRemove->id]['old']);
        $this->assertSame([], $changesByPlan[$planToRemove->id]['new']);
    }

    protected function createScript(): Script
    {
        return Script::query()->create([
            'name' => 'Assigned Script ' . uniqid(),
            'slug' => 'assigned-script-' . uniqid(),
            'type' => 'indicator',
            'short_description' => 'Short description',
            'description' => 'Long description',
            'instrument' => 'ETHUSDT',
            'is_enabled' => 1,
        ]);
    }
}
