<?php

namespace Tests\Unit;

use App\Models\Settings;
use App\Models\User;
use App\Models\TradingviewUsername;
use App\Models\UserPlanPinescriptAccess;
use App\Models\Plan;
use App\Models\Script;
use App\Models\ScriptCategory;
use App\Models\Subscription;
use App\Services\ScriptAccessService;
use App\Services\StripeBillingService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Mockery;
use Tests\TestCase;

class ScriptAccessServiceTest extends TestCase
{
    use RefreshDatabase;

    protected $service;
    protected $user;
    protected $plan;
    protected $subscription;
    protected $tradingviewUsername;
    protected $script;
    protected $secondScript;
    protected $scriptCategory;

    protected function setUp(): void
    {
        parent::setUp();
        
        $this->service = new ScriptAccessService();
        $this->seedSubscriptionSettings();
        
        // Create test data
        $this->scriptCategory = ScriptCategory::create([
            'name' => 'Test Category',
            'slug' => 'test-category',
            'description' => 'Test category',
        ]);
        $this->script = Script::factory()->create([
            'category_id' => $this->scriptCategory->id,
            'is_enabled' => true,
        ]);
        $this->secondScript = Script::factory()->create([
            'category_id' => $this->scriptCategory->id,
            'is_enabled' => true,
        ]);
        $this->plan = Plan::factory()->create([
            'scripts' => [$this->script->id]
        ]);
        $this->user = User::factory()->create();
        $this->subscription = Subscription::factory()->create([
            'user_id' => $this->user->id,
            'plan_id' => $this->plan->id,
            'status' => 1,
            'expiry_at' => now()->addMonth(),
        ]);
        $this->tradingviewUsername = TradingviewUsername::create([
            'user_id' => $this->user->id,
            'username' => 'testuser',
            'status' => TradingviewUsername::STATUS_PENDING,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        Settings::flushCache();
        Mockery::close();

        parent::tearDown();
    }

    public function test_creates_pending_access_records()
    {
        $this->service->createPendingAccessRecords($this->tradingviewUsername);

        $this->assertDatabaseHas('user_plan_pinescript_access', [
            'user_id' => $this->user->id,
            'tradingview_username_id' => $this->tradingviewUsername->id,
            'script_id' => $this->script->id,
            'status' => UserPlanPinescriptAccess::STATUS_PENDING,
        ]);
    }

    public function test_throws_exception_when_user_has_no_subscription()
    {
        $userWithoutSubscription = User::factory()->create();
        $tradingviewUsername = TradingviewUsername::create([
            'user_id' => $userWithoutSubscription->id,
            'username' => 'testuser2',
            'status' => TradingviewUsername::STATUS_PENDING,
        ]);

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('User must have an active subscription with a plan.');

        $this->service->createPendingAccessRecords($tradingviewUsername);
    }

    public function test_updates_script_access_permissions()
    {
        // First create pending records
        $this->service->createPendingAccessRecords($this->tradingviewUsername);

        // Update access
        $scriptAccess = [
            $this->script->id => 'granted'
        ];

        $this->service->updateScriptAccess($this->tradingviewUsername, $scriptAccess);

        $this->assertDatabaseHas('user_plan_pinescript_access', [
            'user_id' => $this->user->id,
            'tradingview_username_id' => $this->tradingviewUsername->id,
            'script_id' => $this->script->id,
            'status' => UserPlanPinescriptAccess::STATUS_GRANTED,
        ]);
    }

    public function test_validates_script_is_in_user_plan()
    {
        $otherScript = Script::factory()->create([
            'category_id' => $this->scriptCategory->id,
            'is_enabled' => true,
        ]);

        $scriptAccess = [
            $otherScript->id => 'granted'
        ];

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage("Script ID {$otherScript->id} is not included in user's subscription plan.");

        $this->service->updateScriptAccess($this->tradingviewUsername, $scriptAccess);
    }

    public function test_can_approve_returns_true_when_scripts_granted()
    {
        // Create granted access record
        UserPlanPinescriptAccess::create([
            'user_id' => $this->user->id,
            'tradingview_username_id' => $this->tradingviewUsername->id,
            'script_id' => $this->script->id,
            'status' => UserPlanPinescriptAccess::STATUS_GRANTED,
        ]);

        $result = $this->service->canApprove($this->tradingviewUsername);

        $this->assertTrue($result);
    }

    public function test_can_approve_returns_false_when_no_scripts_granted()
    {
        // Create pending access record
        UserPlanPinescriptAccess::create([
            'user_id' => $this->user->id,
            'tradingview_username_id' => $this->tradingviewUsername->id,
            'script_id' => $this->script->id,
            'status' => UserPlanPinescriptAccess::STATUS_PENDING,
        ]);

        $result = $this->service->canApprove($this->tradingviewUsername);

        $this->assertFalse($result);
    }

    public function test_get_access_summary_returns_correct_counts()
    {
        // Create various access records
        UserPlanPinescriptAccess::create([
            'user_id' => $this->user->id,
            'tradingview_username_id' => $this->tradingviewUsername->id,
            'script_id' => $this->script->id,
            'status' => UserPlanPinescriptAccess::STATUS_GRANTED,
        ]);

        $summary = $this->service->getAccessSummary($this->tradingviewUsername);

        $this->assertEquals(1, $summary['total']);
        $this->assertEquals(1, $summary['granted']);
        $this->assertEquals(0, $summary['declined']);
        $this->assertEquals(0, $summary['pending']);
        $this->assertEquals(0, $summary['removed']);
    }

    public function test_remove_all_access_updates_status_to_removed()
    {
        // Create access record
        UserPlanPinescriptAccess::create([
            'user_id' => $this->user->id,
            'tradingview_username_id' => $this->tradingviewUsername->id,
            'script_id' => $this->script->id,
            'status' => UserPlanPinescriptAccess::STATUS_GRANTED,
        ]);

        $this->service->removeAllAccess($this->tradingviewUsername);

        $this->assertDatabaseHas('user_plan_pinescript_access', [
            'user_id' => $this->user->id,
            'tradingview_username_id' => $this->tradingviewUsername->id,
            'script_id' => $this->script->id,
            'status' => UserPlanPinescriptAccess::STATUS_REMOVED,
        ]);
    }

    public function test_validate_access_record_validates_script_in_plan()
    {
        $result = $this->service->validateAccessRecord($this->tradingviewUsername, $this->script->id);
        $this->assertTrue($result);
    }

    public function test_validate_access_record_throws_exception_for_invalid_script()
    {
        $otherScript = Script::factory()->create([
            'category_id' => $this->scriptCategory->id,
            'is_enabled' => true,
        ]);

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage("Script ID {$otherScript->id} is not included in user's subscription plan.");

        $this->service->validateAccessRecord($this->tradingviewUsername, $otherScript->id);
    }

    public function test_has_duplicate_record_detects_existing_records()
    {
        UserPlanPinescriptAccess::create([
            'user_id' => $this->user->id,
            'tradingview_username_id' => $this->tradingviewUsername->id,
            'script_id' => $this->script->id,
            'status' => UserPlanPinescriptAccess::STATUS_PENDING,
        ]);

        $result = $this->service->hasDuplicateRecord(
            $this->user->id,
            $this->tradingviewUsername->id,
            $this->script->id
        );

        $this->assertTrue($result);
    }

    public function test_grant_all_plan_scripts_creates_granted_records()
    {
        $this->service->grantAllPlanScripts($this->tradingviewUsername);

        $this->assertDatabaseHas('user_plan_pinescript_access', [
            'user_id' => $this->user->id,
            'tradingview_username_id' => $this->tradingviewUsername->id,
            'script_id' => $this->script->id,
            'status' => UserPlanPinescriptAccess::STATUS_GRANTED,
        ]);
    }

    public function test_check_and_update_for_new_scripts_changes_approved_to_partial()
    {
        // Set username to approved
        $this->tradingviewUsername->update(['status' => TradingviewUsername::STATUS_APPROVED]);
        
        // Create one granted access record
        UserPlanPinescriptAccess::create([
            'user_id' => $this->user->id,
            'tradingview_username_id' => $this->tradingviewUsername->id,
            'script_id' => $this->script->id,
            'status' => UserPlanPinescriptAccess::STATUS_GRANTED,
        ]);
        
        // Add a new script to the plan (reuse existing script to avoid factory issues)
        $this->plan->update(['scripts' => [$this->script->id, $this->secondScript->id]]);
        
        // Create pending access record for new script
        UserPlanPinescriptAccess::create([
            'user_id' => $this->user->id,
            'tradingview_username_id' => $this->tradingviewUsername->id,
            'script_id' => $this->secondScript->id,
            'status' => UserPlanPinescriptAccess::STATUS_PENDING,
        ]);
        
        // Call the method
        $result = $this->service->checkAndUpdateForNewScripts($this->tradingviewUsername);
        
        // Assert status changed to partial
        $this->assertTrue($result);
        $this->tradingviewUsername->refresh();
        $this->assertEquals(TradingviewUsername::STATUS_PARTIAL, $this->tradingviewUsername->status);
    }
    
    public function test_check_and_update_for_new_scripts_does_not_change_if_no_pending()
    {
        // Set username to approved
        $this->tradingviewUsername->update(['status' => TradingviewUsername::STATUS_APPROVED]);
        
        // Create granted access record
        UserPlanPinescriptAccess::create([
            'user_id' => $this->user->id,
            'tradingview_username_id' => $this->tradingviewUsername->id,
            'script_id' => $this->script->id,
            'status' => UserPlanPinescriptAccess::STATUS_GRANTED,
        ]);
        
        // Call the method
        $result = $this->service->checkAndUpdateForNewScripts($this->tradingviewUsername);
        
        // Assert status did not change
        $this->assertFalse($result);
        $this->tradingviewUsername->refresh();
        $this->assertEquals(TradingviewUsername::STATUS_APPROVED, $this->tradingviewUsername->status);
    }
    
    public function test_check_and_update_for_new_scripts_ignores_non_approved_usernames()
    {
        // Keep username as pending
        $this->tradingviewUsername->update(['status' => TradingviewUsername::STATUS_PENDING]);
        
        // Create pending access record
        UserPlanPinescriptAccess::create([
            'user_id' => $this->user->id,
            'tradingview_username_id' => $this->tradingviewUsername->id,
            'script_id' => $this->script->id,
            'status' => UserPlanPinescriptAccess::STATUS_PENDING,
        ]);
        
        // Call the method
        $result = $this->service->checkAndUpdateForNewScripts($this->tradingviewUsername);
        
        // Assert status did not change
        $this->assertFalse($result);
        $this->tradingviewUsername->refresh();
        $this->assertEquals(TradingviewUsername::STATUS_PENDING, $this->tradingviewUsername->status);
    }

    public function test_handle_subscription_expiration_marks_approved_usernames_as_expired_immediately()
    {
        Carbon::setTestNow('2026-04-08 10:00:00');

        $this->subscription->update([
            'expiry_at' => now()->subDay(),
        ]);
        $this->tradingviewUsername->update([
            'status' => TradingviewUsername::STATUS_APPROVED,
        ]);
        $this->createAccessRecord(UserPlanPinescriptAccess::STATUS_GRANTED);

        $expiredCount = $this->service->handleSubscriptionExpiration($this->user->id);

        $this->assertSame(1, $expiredCount);
        $this->assertEquals(TradingviewUsername::STATUS_EXPIRED, $this->tradingviewUsername->fresh()->status);
    }

    public function test_handle_subscription_expiration_marks_approved_usernames_as_expired_even_when_access_rows_are_already_removed()
    {
        Carbon::setTestNow('2026-04-08 10:00:00');

        $this->subscription->update([
            'expiry_at' => now()->subDay(),
        ]);
        $this->tradingviewUsername->update([
            'status' => TradingviewUsername::STATUS_APPROVED,
        ]);
        $this->createAccessRecord(UserPlanPinescriptAccess::STATUS_REMOVED);

        $expiredCount = $this->service->handleSubscriptionExpiration($this->user->id);

        $this->assertSame(1, $expiredCount);
        $this->assertEquals(TradingviewUsername::STATUS_EXPIRED, $this->tradingviewUsername->fresh()->status);
    }

    public function test_subscription_expiration_marks_pending_usernames_as_expired()
    {
        Carbon::setTestNow('2026-04-08 10:00:00');

        $this->tradingviewUsername->update([
            'status' => TradingviewUsername::STATUS_PENDING,
        ]);
        $this->createAccessRecord(UserPlanPinescriptAccess::STATUS_PENDING);

        $this->subscription->update([
            'expiry_at' => now()->subDay(),
        ]);

        $this->assertSame(TradingviewUsername::STATUS_EXPIRED, $this->tradingviewUsername->fresh()->status);
    }

    public function test_sync_expired_tradingview_usernames_respects_the_configured_delay()
    {
        Carbon::setTestNow('2026-04-08 10:00:00');

        $this->seedSubscriptionSettings([
            'tradingview_expired_delay_days' => 7,
        ]);
        $this->subscription->update([
            'expiry_at' => now()->subDays(3),
        ]);
        $this->tradingviewUsername->update([
            'status' => TradingviewUsername::STATUS_APPROVED,
        ]);
        $this->createAccessRecord(UserPlanPinescriptAccess::STATUS_GRANTED);

        $this->assertSame(0, $this->service->syncExpiredTradingviewUsernames(now()));
        $this->assertEquals(TradingviewUsername::STATUS_APPROVED, $this->tradingviewUsername->fresh()->status);

        Carbon::setTestNow('2026-04-15 10:00:00');

        $this->assertSame(1, $this->service->syncExpiredTradingviewUsernames(now()));
        $this->assertEquals(TradingviewUsername::STATUS_EXPIRED, $this->tradingviewUsername->fresh()->status);
    }

    public function test_delayed_expired_visibility_helper_only_includes_usernames_while_the_delay_window_is_still_open()
    {
        Carbon::setTestNow('2026-04-08 10:00:00');

        $this->seedSubscriptionSettings([
            'tradingview_expired_delay_days' => 7,
        ]);
        $this->subscription->update([
            'expiry_at' => now()->subDays(3),
        ]);

        $this->assertSame([$this->user->id], $this->service->getDelayedExpiredTradingviewUserIds(now()));
        $this->assertTrue($this->service->isAwaitingTradingviewExpiryDelay($this->subscription->fresh(), now()));

        Carbon::setTestNow('2026-04-16 10:00:00');

        $this->assertSame([], $this->service->getDelayedExpiredTradingviewUserIds(now()));
        $this->assertFalse($this->service->isAwaitingTradingviewExpiryDelay($this->subscription->fresh(), now()));
    }

    public function test_sync_expired_tradingview_usernames_uses_the_stripe_test_clock_for_delay_windows()
    {
        Carbon::setTestNow('2026-04-08 10:00:00');

        $this->seedSubscriptionSettings([
            'tradingview_expired_delay_days' => 7,
        ]);
        $this->subscription->update([
            'stripe_subscription_id' => 'sub_test_clock_delay',
            'stripe_status' => 'canceled',
            'expiry_at' => Carbon::parse('2026-05-01 10:00:00'),
            'expired_at' => Carbon::parse('2026-05-01 10:00:00'),
            'expired_reason' => Subscription::EXPIRED_REASON_STRIPE_CANCELED,
        ]);
        $this->tradingviewUsername->update([
            'status' => TradingviewUsername::STATUS_APPROVED,
        ]);
        $this->createAccessRecord(UserPlanPinescriptAccess::STATUS_GRANTED);

        $stripeBillingService = Mockery::mock(StripeBillingService::class);
        $stripeBillingService->shouldReceive('resolveLifecycleNowForSubscription')
            ->atLeast()
            ->once()
            ->andReturn(Carbon::parse('2026-05-10 10:00:00'));

        $this->app->instance(StripeBillingService::class, $stripeBillingService);

        $this->assertSame([], $this->service->getDelayedExpiredTradingviewUserIds());
        $this->assertSame(1, $this->service->syncExpiredTradingviewUsernames(now()));
        $this->assertEquals(TradingviewUsername::STATUS_EXPIRED, $this->tradingviewUsername->fresh()->status);
    }

    public function test_deleting_an_expired_subscription_keeps_the_username_in_expired_status()
    {
        Carbon::setTestNow('2026-04-08 10:00:00');

        $this->subscription->update([
            'expiry_at' => now()->subDay(),
        ]);
        $this->tradingviewUsername->update([
            'status' => TradingviewUsername::STATUS_APPROVED,
        ]);
        $this->createAccessRecord(UserPlanPinescriptAccess::STATUS_GRANTED);

        $this->service->handleSubscriptionExpiration($this->user->id);
        $this->subscription->delete();

        $this->assertEquals(TradingviewUsername::STATUS_EXPIRED, $this->tradingviewUsername->fresh()->status);
        $this->assertDatabaseHas('user_plan_pinescript_access', [
            'user_id' => $this->user->id,
            'tradingview_username_id' => $this->tradingviewUsername->id,
            'script_id' => $this->script->id,
            'status' => UserPlanPinescriptAccess::STATUS_GRANTED,
        ]);
    }

    public function test_deleting_an_expired_subscription_directly_still_keeps_the_username_in_expired_status()
    {
        Carbon::setTestNow('2026-04-08 10:00:00');

        $this->subscription->update([
            'expiry_at' => now()->subDay(),
        ]);
        $this->tradingviewUsername->update([
            'status' => TradingviewUsername::STATUS_APPROVED,
        ]);
        $this->createAccessRecord(UserPlanPinescriptAccess::STATUS_GRANTED);

        $this->subscription->delete();

        $this->assertEquals(TradingviewUsername::STATUS_EXPIRED, $this->tradingviewUsername->fresh()->status);
        $this->assertDatabaseHas('user_plan_pinescript_access', [
            'user_id' => $this->user->id,
            'tradingview_username_id' => $this->tradingviewUsername->id,
            'script_id' => $this->script->id,
            'status' => UserPlanPinescriptAccess::STATUS_GRANTED,
        ]);
    }

    public function test_handle_subscription_renewal_restores_expired_usernames()
    {
        Carbon::setTestNow('2026-04-08 10:00:00');

        $this->subscription->update([
            'expiry_at' => now()->subDay(),
        ]);
        $this->tradingviewUsername->update([
            'status' => TradingviewUsername::STATUS_APPROVED,
        ]);
        $this->createAccessRecord(UserPlanPinescriptAccess::STATUS_GRANTED);

        $this->service->handleSubscriptionExpiration($this->user->id);

        $this->subscription->update([
            'expiry_at' => now()->addMonth(),
        ]);

        $this->service->handleSubscriptionRenewal($this->user->id);

        $this->assertEquals(TradingviewUsername::STATUS_PENDING, $this->tradingviewUsername->fresh()->status);
        $this->assertDatabaseHas('user_plan_pinescript_access', [
            'user_id' => $this->user->id,
            'tradingview_username_id' => $this->tradingviewUsername->id,
            'script_id' => $this->script->id,
            'status' => UserPlanPinescriptAccess::STATUS_PENDING,
        ]);
    }

    public function test_renewing_an_already_expired_subscription_requeues_approved_usernames_for_pending_review()
    {
        Carbon::setTestNow('2026-04-08 10:00:00');

        $this->subscription->update([
            'expiry_at' => now()->subDay(),
        ]);
        $this->tradingviewUsername->update([
            'status' => TradingviewUsername::STATUS_APPROVED,
        ]);
        $this->createAccessRecord(UserPlanPinescriptAccess::STATUS_GRANTED);

        $this->subscription->update([
            'expiry_at' => now()->addMonth(),
        ]);

        $this->assertEquals(TradingviewUsername::STATUS_PENDING, $this->tradingviewUsername->fresh()->status);
        $this->assertDatabaseHas('user_plan_pinescript_access', [
            'user_id' => $this->user->id,
            'tradingview_username_id' => $this->tradingviewUsername->id,
            'script_id' => $this->script->id,
            'status' => UserPlanPinescriptAccess::STATUS_PENDING,
        ]);
    }

    public function test_resubscribing_after_subscription_cleanup_restores_the_username_to_pending_review()
    {
        Carbon::setTestNow('2026-04-08 10:00:00');

        $this->subscription->update([
            'expiry_at' => now()->subDay(),
        ]);
        $this->tradingviewUsername->update([
            'status' => TradingviewUsername::STATUS_APPROVED,
        ]);
        $this->createAccessRecord(UserPlanPinescriptAccess::STATUS_GRANTED);

        $this->service->handleSubscriptionExpiration($this->user->id);
        $this->subscription->delete();

        $this->assertEquals(TradingviewUsername::STATUS_EXPIRED, $this->tradingviewUsername->fresh()->status);
        $this->assertDatabaseHas('user_plan_pinescript_access', [
            'user_id' => $this->user->id,
            'tradingview_username_id' => $this->tradingviewUsername->id,
            'script_id' => $this->script->id,
            'status' => UserPlanPinescriptAccess::STATUS_GRANTED,
        ]);

        $newSubscription = Subscription::factory()->create([
            'user_id' => $this->user->id,
            'plan_id' => $this->plan->id,
            'status' => Subscription::STATUS_ACTIVE,
            'expiry_at' => now()->addMonth(),
        ]);

        $this->assertNotNull($newSubscription);
        $this->assertEquals(TradingviewUsername::STATUS_PENDING, $this->tradingviewUsername->fresh()->status);
        $this->assertDatabaseHas('user_plan_pinescript_access', [
            'user_id' => $this->user->id,
            'tradingview_username_id' => $this->tradingviewUsername->id,
            'script_id' => $this->script->id,
            'status' => UserPlanPinescriptAccess::STATUS_PENDING,
        ]);
    }

    protected function createAccessRecord(int $status): UserPlanPinescriptAccess
    {
        return UserPlanPinescriptAccess::create([
            'user_id' => $this->user->id,
            'tradingview_username_id' => $this->tradingviewUsername->id,
            'script_id' => $this->script->id,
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

        $this->resetSettingsCache();
    }
}
