<?php

namespace Tests\Unit\Services;

use App\Models\Plan;
use App\Models\Script;
use App\Models\Subscription;
use App\Models\User;
use App\Notifications\Plans\PlanScriptsAddedNotification;
use App\Services\PendingFeatureChangeService;
use App\Services\PlanScriptChangeService;
use App\Services\ScriptAccessService;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\Queue;
use Mockery;
use Tests\Concerns\UsesMinimalPlanScriptSchema;
use Tests\TestCase;

class PlanScriptChangeServiceTest extends TestCase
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

    public function test_it_queues_one_notification_per_active_subscriber_when_a_plan_gains_new_scripts(): void
    {
        Queue::fake();

        [$plan, $user] = $this->createPlanSubscriptionContext();
        $script = $this->createScript();

        $scriptAccessService = Mockery::mock(ScriptAccessService::class);
        $scriptAccessService->shouldReceive('synchronizeWithSubscription')
            ->once()
            ->with((int) $user->id);

        $pendingFeatureChangeService = Mockery::mock(PendingFeatureChangeService::class);
        $service = new PlanScriptChangeService($scriptAccessService, $pendingFeatureChangeService);

        $service->handle($plan, [], [$script->id]);

        Queue::assertPushed(SendQueuedNotifications::class, 1);
        Queue::assertPushed(SendQueuedNotifications::class, function ($job) use ($user, $plan, $script) {
            return $job->notification instanceof PlanScriptsAddedNotification
                && collect($job->notifiables)->pluck('id')->contains((int) $user->id)
                && (int) $job->notification->plan->id === (int) $plan->id
                && $job->notification->scripts->pluck('id')->all() === [(int) $script->id];
        });
    }

    public function test_it_resynchronizes_access_without_queueing_notifications_for_removed_scripts(): void
    {
        Queue::fake();

        [$plan, $user] = $this->createPlanSubscriptionContext();
        $script = $this->createScript();

        $scriptAccessService = Mockery::mock(ScriptAccessService::class);
        $scriptAccessService->shouldReceive('synchronizeWithSubscription')
            ->never();

        $pendingFeatureChangeService = Mockery::mock(PendingFeatureChangeService::class);
        $pendingFeatureChangeService->shouldReceive('scheduleForPlanChange')
            ->once()
            ->with($plan, Mockery::on(fn ($changes) => isset($changes['scripts'])));

        $service = new PlanScriptChangeService($scriptAccessService, $pendingFeatureChangeService);

        $service->handle($plan, [$script->id], []);

        Queue::assertNothingPushed();
    }

    public function test_it_skips_notifications_for_disabled_added_scripts(): void
    {
        Queue::fake();

        [$plan, $user] = $this->createPlanSubscriptionContext();
        $script = $this->createScript(false);

        $scriptAccessService = Mockery::mock(ScriptAccessService::class);
        $scriptAccessService->shouldReceive('synchronizeWithSubscription')
            ->once()
            ->with((int) $user->id);

        $pendingFeatureChangeService = Mockery::mock(PendingFeatureChangeService::class);
        $service = new PlanScriptChangeService($scriptAccessService, $pendingFeatureChangeService);

        $service->handle($plan, [], [$script->id]);

        Queue::assertNothingPushed();
    }

    public function test_it_skips_notifications_for_added_scripts_without_public_slugs(): void
    {
        Queue::fake();

        [$plan, $user] = $this->createPlanSubscriptionContext();
        $script = $this->createScript(true, '');

        $scriptAccessService = Mockery::mock(ScriptAccessService::class);
        $scriptAccessService->shouldReceive('synchronizeWithSubscription')
            ->once()
            ->with((int) $user->id);

        $pendingFeatureChangeService = Mockery::mock(PendingFeatureChangeService::class);
        $service = new PlanScriptChangeService($scriptAccessService, $pendingFeatureChangeService);

        $service->handle($plan, [], [$script->id]);

        Queue::assertNothingPushed();
    }

    public function test_it_schedules_grandfathered_removals_for_custom_features_without_script_changes(): void
    {
        Queue::fake();

        [$plan, $user] = $this->createPlanSubscriptionContext();
        $script = $this->createScript();

        $scriptAccessService = Mockery::mock(ScriptAccessService::class);
        $scriptAccessService->shouldReceive('synchronizeWithSubscription')
            ->never();

        $pendingFeatureChangeService = Mockery::mock(PendingFeatureChangeService::class);
        $pendingFeatureChangeService->shouldReceive('scheduleForPlanChange')
            ->once()
            ->with($plan, Mockery::on(function ($changes) {
                return !isset($changes['scripts'])
                    && isset($changes['custom_features'])
                    && $changes['custom_features']['was'] === ['Priority Support']
                    && $changes['custom_features']['now'] === [];
            }));

        $service = new PlanScriptChangeService($scriptAccessService, $pendingFeatureChangeService);

        $service->handle($plan, [$script->id], [$script->id], ['custom_features' => ['Priority Support']]);

        Queue::assertNothingPushed();
    }

    protected function createPlanSubscriptionContext(): array
    {
        $user = User::factory()->create();
        $plan = Plan::factory()->create([
            'scripts' => [],
        ]);

        Subscription::withoutEvents(function () use ($user, $plan) {
            Subscription::factory()->create([
                'user_id' => $user->id,
                'plan_id' => $plan->id,
                'status' => Subscription::STATUS_ACTIVE,
                'expiry_at' => now()->addMonth(),
            ]);
        });

        return [$plan->fresh(), $user->fresh()];
    }

    protected function createScript(bool $isEnabled = true, ?string $slug = null): Script
    {
        $script = Script::query()->create([
            'name' => 'Test Script ' . uniqid(),
            'slug' => ($slug === '') ? 'temp-script-' . uniqid() : ($slug ?? 'test-script-' . uniqid()),
            'type' => 'indicator',
            'short_description' => 'Short description',
            'description' => 'Long description',
            'instrument' => 'BTCUSDT',
            'is_enabled' => $isEnabled ? 1 : 0,
        ]);

        if ($slug === '') {
            Script::query()
                ->whereKey($script->id)
                ->update(['slug' => '']);

            return $script->fresh();
        }

        return $script;
    }
}
