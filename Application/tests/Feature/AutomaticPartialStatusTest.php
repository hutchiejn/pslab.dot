<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\TradingviewUsername;
use App\Models\UserPlanPinescriptAccess;
use App\Models\Plan;
use App\Models\Script;
use App\Models\Subscription;
use App\Services\ScriptAccessService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Feature test for automatic status change from approved to partial
 * when new scripts are added to a user's plan
 */
class AutomaticPartialStatusTest extends TestCase
{
    use RefreshDatabase;

    protected $scriptAccessService;
    protected $user;
    protected $plan;
    protected $subscription;
    protected $tradingviewUsername;
    protected $script1;
    protected $script2;

    protected function setUp(): void
    {
        parent::setUp();
        
        $this->scriptAccessService = app(ScriptAccessService::class);
        
        // Create test scripts
        $this->script1 = Script::where('is_enabled', 1)->first();
        $this->script2 = Script::where('is_enabled', 1)->where('id', '!=', $this->script1->id)->first();
        
        if (!$this->script1 || !$this->script2) {
            $this->markTestSkipped('Not enough enabled scripts in database for testing');
        }
        
        // Create plan with one script
        $this->plan = Plan::factory()->create([
            'scripts' => [$this->script1->id]
        ]);
        
        // Create user with active subscription
        $this->user = User::factory()->create();
        $this->subscription = Subscription::factory()->create([
            'user_id' => $this->user->id,
            'plan_id' => $this->plan->id,
            'status' => 1,
        ]);
        
        // Create TradingView username with approved status
        $this->tradingviewUsername = TradingviewUsername::create([
            'user_id' => $this->user->id,
            'username' => 'testuser_' . time(),
            'status' => TradingviewUsername::STATUS_APPROVED,
        ]);
        
        // Create granted access for the first script
        UserPlanPinescriptAccess::create([
            'user_id' => $this->user->id,
            'tradingview_username_id' => $this->tradingviewUsername->id,
            'script_id' => $this->script1->id,
            'status' => UserPlanPinescriptAccess::STATUS_GRANTED,
        ]);
    }

    public function test_status_changes_to_partial_when_new_script_added_to_plan()
    {
        // Verify initial status is approved
        $this->assertEquals(TradingviewUsername::STATUS_APPROVED, $this->tradingviewUsername->status);
        
        // Add new script to plan
        $this->plan->update(['scripts' => [$this->script1->id, $this->script2->id]]);
        
        // Trigger synchronization (simulating what happens when admin updates plan)
        $this->scriptAccessService->synchronizeWithSubscription($this->user->id);
        
        // Refresh the model
        $this->tradingviewUsername->refresh();
        
        // Assert status changed to partial
        $this->assertEquals(TradingviewUsername::STATUS_PARTIAL, $this->tradingviewUsername->status);
        
        // Verify pending access record was created for new script
        $this->assertDatabaseHas('user_plan_pinescript_access', [
            'user_id' => $this->user->id,
            'tradingview_username_id' => $this->tradingviewUsername->id,
            'script_id' => $this->script2->id,
            'status' => UserPlanPinescriptAccess::STATUS_PENDING,
        ]);
    }

    public function test_status_remains_approved_when_no_new_scripts_added()
    {
        // Verify initial status is approved
        $this->assertEquals(TradingviewUsername::STATUS_APPROVED, $this->tradingviewUsername->status);
        
        // Trigger synchronization without adding new scripts
        $this->scriptAccessService->synchronizeWithSubscription($this->user->id);
        
        // Refresh the model
        $this->tradingviewUsername->refresh();
        
        // Assert status remains approved
        $this->assertEquals(TradingviewUsername::STATUS_APPROVED, $this->tradingviewUsername->status);
    }

    public function test_status_changes_back_to_approved_when_all_scripts_granted()
    {
        // Add new script to plan and trigger sync to get partial status
        $this->plan->update(['scripts' => [$this->script1->id, $this->script2->id]]);
        $this->scriptAccessService->synchronizeWithSubscription($this->user->id);
        $this->tradingviewUsername->refresh();
        
        // Verify status is partial
        $this->assertEquals(TradingviewUsername::STATUS_PARTIAL, $this->tradingviewUsername->status);
        
        // Grant access to the new script
        UserPlanPinescriptAccess::where('tradingview_username_id', $this->tradingviewUsername->id)
            ->where('script_id', $this->script2->id)
            ->update(['status' => UserPlanPinescriptAccess::STATUS_GRANTED]);
        
        // Manually update status (simulating what admin approval would do)
        $summary = $this->scriptAccessService->getAccessSummary($this->tradingviewUsername);
        if ($summary['granted'] === $summary['total'] && $summary['total'] > 0) {
            $this->tradingviewUsername->update(['status' => TradingviewUsername::STATUS_APPROVED]);
        }
        
        // Refresh the model
        $this->tradingviewUsername->refresh();
        
        // Assert status changed back to approved
        $this->assertEquals(TradingviewUsername::STATUS_APPROVED, $this->tradingviewUsername->status);
    }

    public function test_multiple_usernames_with_mixed_statuses()
    {
        // Create second TradingView username with pending status
        $tradingviewUsername2 = TradingviewUsername::create([
            'user_id' => $this->user->id,
            'username' => 'testuser2_' . time(),
            'status' => TradingviewUsername::STATUS_PENDING,
        ]);
        
        // Create pending access for first script
        UserPlanPinescriptAccess::create([
            'user_id' => $this->user->id,
            'tradingview_username_id' => $tradingviewUsername2->id,
            'script_id' => $this->script1->id,
            'status' => UserPlanPinescriptAccess::STATUS_PENDING,
        ]);
        
        // Add new script to plan
        $this->plan->update(['scripts' => [$this->script1->id, $this->script2->id]]);
        $this->scriptAccessService->synchronizeWithSubscription($this->user->id);
        
        // Refresh models
        $this->tradingviewUsername->refresh();
        $tradingviewUsername2->refresh();
        
        // First username should be partial (was approved, now has pending script)
        $this->assertEquals(TradingviewUsername::STATUS_PARTIAL, $this->tradingviewUsername->status);
        
        // Second username should remain pending (was already pending)
        $this->assertEquals(TradingviewUsername::STATUS_PENDING, $tradingviewUsername2->status);
    }
}
