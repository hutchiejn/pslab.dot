<?php

namespace Tests\Feature\TradingBots;

use App\Models\Bot;
use App\Models\BotCopier;
use App\Models\BotShare;
use App\Services\TradingBots\BotActivationService;
use App\Services\TradingBots\BotCopierLifecycleService;
use App\Services\TradingBots\BotCopyTradeExecutionService;
use App\Services\TradingBots\BotResumeService;
use App\Services\TradingBots\BotStatusHistoryService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Mockery;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

class CopierSubscriptionEnforcementTest extends TestCase
{
    use UsesMinimalTradingBotSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bootMinimalTradingBotSchema();
    }

    public function test_runtime_subscription_suspension_uses_inactive_not_manual_paused_state(): void
    {
        [$parent, $share, $copier, $child] = $this->relationship();

        app(BotCopyTradeExecutionService::class)->pauseChildBot(
            $child,
            'Subscription expired for test.'
        );

        $copier = $copier->fresh();

        $this->assertSame('inactive', $copier->status);
        $this->assertSame(0, (int) $child->fresh()->status);
        $this->assertNull($copier->stopped_at);
        $this->assertSame(1, (int) $parent->fresh()->copier_count);
        $this->assertSame(0, $share->activeCopiers()->count());
    }

    public function test_command_suspends_expired_active_copier_without_changing_relationship_count(): void
    {
        [$parent, , $copier, $child, $copierUser] = $this->relationship();

        $this->expireSubscription($copierUser);

        $this->artisan('bots:enforce-copier-subscriptions')
            ->assertExitCode(0);

        $this->assertSame('inactive', $copier->fresh()->status);
        $this->assertSame(0, (int) $child->fresh()->status);
        $this->assertSame(1, (int) $parent->fresh()->copier_count);
    }

    public function test_command_recovers_inactive_copier_after_subscription_eligibility_returns(): void
    {
        [$parent, , $copier, $child] = $this->relationship(
            relationshipStatus: 'inactive',
            childStatus: 0
        );

        $activation = Mockery::mock(BotActivationService::class);
        $activation->shouldReceive('activate')
            ->once()
            ->withArgs(fn (Bot $candidate): bool => (int) $candidate->id === (int) $child->id)
            ->andReturnUsing(function (Bot $candidate): Bot {
                $candidate->update(['status' => 1]);

                return $candidate->fresh();
            });

        $this->app->instance(BotActivationService::class, $activation);

        $this->artisan('bots:enforce-copier-subscriptions')
            ->assertExitCode(0);

        $copier = $copier->fresh();

        $this->assertSame('active', $copier->status);
        $this->assertNull($copier->parent_paused_at);
        $this->assertNull($copier->stopped_at);
        $this->assertSame(1, (int) $child->fresh()->status);
        $this->assertSame(1, (int) $parent->fresh()->copier_count);
    }

    public function test_command_never_auto_recovers_manual_paused_copier(): void
    {
        [, , $copier, $child] = $this->relationship(
            relationshipStatus: 'paused',
            childStatus: 0
        );

        $activation = Mockery::mock(BotActivationService::class);
        $activation->shouldNotReceive('activate');
        $this->app->instance(BotActivationService::class, $activation);

        $this->artisan('bots:enforce-copier-subscriptions')
            ->assertExitCode(0);

        $this->assertSame('paused', $copier->fresh()->status);
        $this->assertSame(0, (int) $child->fresh()->status);
    }

    public function test_subscription_recovery_waits_while_parent_is_inactive(): void
    {
        [, , $copier, $child] = $this->relationship(
            relationshipStatus: 'inactive',
            childStatus: 0,
            parentStatus: 0
        );

        $activation = Mockery::mock(BotActivationService::class);
        $activation->shouldNotReceive('activate');
        $this->app->instance(BotActivationService::class, $activation);

        $this->artisan('bots:enforce-copier-subscriptions')
            ->assertExitCode(0);

        $this->assertSame('inactive', $copier->fresh()->status);
        $this->assertSame(0, (int) $child->fresh()->status);
    }

    public function test_subscription_recovery_respects_share_capacity(): void
    {
        [$parent, $share, $copier, $child, , $exchange] = $this->relationship(
            relationshipStatus: 'inactive',
            childStatus: 0,
            maxCopiers: 1
        );

        $this->addActiveCopier($parent, $share, $exchange);

        $activation = Mockery::mock(BotActivationService::class);
        $activation->shouldNotReceive('activate');
        $this->app->instance(BotActivationService::class, $activation);

        $this->artisan('bots:enforce-copier-subscriptions')
            ->assertExitCode(0);

        $this->assertSame('inactive', $copier->fresh()->status);
        $this->assertSame(0, (int) $child->fresh()->status);
        $this->assertSame(1, $share->activeCopiers()->count());
    }

    public function test_parent_stop_converts_inactive_subscription_suspension_to_stopped(): void
    {
        [$parent, , $copier, $child] = $this->relationship(
            relationshipStatus: 'inactive',
            childStatus: 0
        );

        app(BotCopyTradeExecutionService::class)
            ->stopChildBotsForParent($parent);

        $copier = $copier->fresh();

        $this->assertSame('stopped', $copier->status);
        $this->assertNotNull($copier->stopped_at);
        $this->assertSame(0, (int) $child->fresh()->status);
    }

    public function test_manual_reenable_rejects_expired_copier_subscription(): void
    {
        [$parent, , $copier, $child, $copierUser] = $this->relationship(
            relationshipStatus: 'paused',
            childStatus: 0
        );

        $this->expireSubscription($copierUser);

        $activation = Mockery::mock(BotActivationService::class);
        $activation->shouldNotReceive('activate');

        try {
            (new BotCopierLifecycleService($activation))
                ->toggle($parent, $copier);

            $this->fail('Expected an expired copier subscription to block manual re-enable.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('subscription', $e->errors());
        }

        $this->assertSame('paused', $copier->fresh()->status);
        $this->assertSame(0, (int) $child->fresh()->status);
    }

    public function test_parent_resume_suspends_parent_paused_copier_when_subscription_expired(): void
    {
        [$parent, , $copier, $child, $copierUser] = $this->relationship(
            childStatus: 0,
            parentStatus: 0
        );

        $copier->update([
            'parent_paused_at' => now()->subMinute(),
        ]);

        $this->expireSubscription($copierUser);

        $activation = Mockery::mock(BotActivationService::class);
        $activation->shouldReceive('activate')
            ->once()
            ->withArgs(fn (Bot $candidate): bool => (int) $candidate->id === (int) $parent->id)
            ->andReturnUsing(function (Bot $candidate): Bot {
                $candidate->update(['status' => 1]);

                return $candidate->fresh();
            });

        $history = Mockery::mock(BotStatusHistoryService::class);
        $history->shouldReceive('recordResumed')
            ->once()
            ->withArgs(fn (Bot $candidate): bool => (int) $candidate->id === (int) $parent->id);

        $result = (new BotResumeService($activation, $history))
            ->resume($parent);

        $copier = $copier->fresh();

        $this->assertSame('partial', $result['status']);
        $this->assertSame(1, (int) $parent->fresh()->status);
        $this->assertSame(0, (int) $child->fresh()->status);
        $this->assertSame('inactive', $copier->status);
        $this->assertNull($copier->parent_paused_at);
        $this->assertSame(1, (int) $parent->fresh()->copier_count);
    }

    public function test_direct_child_resume_suspends_copier_when_subscription_expired(): void
    {
        [, , $copier, $child, $copierUser] = $this->relationship(
            childStatus: 0,
            parentStatus: 1
        );

        $this->expireSubscription($copierUser);

        $activation = Mockery::mock(BotActivationService::class);
        $activation->shouldNotReceive('activate');

        $history = Mockery::mock(BotStatusHistoryService::class);
        $history->shouldNotReceive('recordResumed');

        $result = (new BotResumeService($activation, $history))
            ->resume($child);

        $copier = $copier->fresh();

        $this->assertSame('failed', $result['status']);
        $this->assertStringContainsString(
            'active copier subscription',
            $result['message']
        );
        $this->assertSame(0, (int) $child->fresh()->status);
        $this->assertSame('inactive', $copier->status);
        $this->assertNull($copier->parent_paused_at);
    }
    private function relationship(
        string $relationshipStatus = 'active',
        int $childStatus = 1,
        int $parentStatus = 1,
        ?int $maxCopiers = null
    ): array {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');

        $parentUser = $this->createSubscribedUser();
        $parentAccount = $this->createExchangeApiKey($parentUser, $exchange);
        $parent = $this->createBot($parentUser, $parentAccount, [
            'status' => $parentStatus,
            'symbol' => 'BTCUSDT',
        ]);

        $copierUser = $this->createSubscribedUser();
        $this->setPlanBotCapacity($copierUser->id, 10);

        $childAccount = $this->createExchangeApiKey($copierUser, $exchange);
        $child = $this->createBot($copierUser, $childAccount, [
            'parent_bot_id' => $parent->id,
            'is_child_bot' => true,
            'status' => $childStatus,
            'symbol' => 'BTCUSDT',
        ]);

        $share = BotShare::query()->create([
            'parent_bot_id' => $parent->id,
            'owner_user_id' => $parentUser->id,
            'share_code' => 'phase6-' . strtolower(\Illuminate\Support\Str::random(10)),
            'status' => 'active',
            'max_copiers' => $maxCopiers,
        ]);

        $copier = BotCopier::query()->create([
            'share_id' => $share->id,
            'parent_bot_id' => $parent->id,
            'child_bot_id' => $child->id,
            'copier_user_id' => $copierUser->id,
            'status' => $relationshipStatus,
            'initial_margin' => 100,
            'started_at' => now()->subDay(),
        ]);

        $parent->update(['copier_count' => 1]);

        return [
            $parent,
            $share,
            $copier,
            $child,
            $copierUser,
            $exchange,
        ];
    }

    private function addActiveCopier(Bot $parent, BotShare $share, $exchange): BotCopier
    {
        $user = $this->createSubscribedUser();
        $this->setPlanBotCapacity($user->id, 10);

        $account = $this->createExchangeApiKey($user, $exchange);
        $child = $this->createBot($user, $account, [
            'name' => 'Capacity Child',
            'parent_bot_id' => $parent->id,
            'is_child_bot' => true,
            'status' => 1,
            'symbol' => 'BTCUSDT',
        ]);

        $copier = BotCopier::query()->create([
            'share_id' => $share->id,
            'parent_bot_id' => $parent->id,
            'child_bot_id' => $child->id,
            'copier_user_id' => $user->id,
            'status' => 'active',
            'initial_margin' => 100,
            'started_at' => now(),
        ]);

        $parent->update([
            'copier_count' => BotCopier::query()
                ->where('parent_bot_id', $parent->id)
                ->count(),
        ]);

        return $copier;
    }

    private function expireSubscription($user): void
    {
        DB::table('subscriptions')
            ->where('user_id', $user->id)
            ->update([
                'expiry_at' => now()->subDay(),
            ]);

        $user->unsetRelation('subscription');
    }

    private function setPlanBotCapacity(int $userId, int $max): void
    {
        $planId = DB::table('subscriptions')
            ->where('user_id', $userId)
            ->value('plan_id');

        DB::table('plans')
            ->where('id', $planId)
            ->update([
                'max_active_bots' => $max,
            ]);
    }
}