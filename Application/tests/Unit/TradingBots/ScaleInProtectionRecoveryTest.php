<?php

namespace Tests\Unit\TradingBots;

use App\Jobs\ReconcilePendingScaleIn;
use App\Jobs\ReconcileScaleInProtection;
use App\Models\BotHistory;
use App\Models\BotPosition;
use App\Models\BotScaleInExecution;
use App\Services\Exchanges\ExchangeManager;
use App\Services\TradingBots\BotOrderExecutionService;
use App\Services\TradingBots\BotSettingsService;
use App\Services\TradingBots\BotSlTpService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Mockery;
use ReflectionMethod;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

class ScaleInProtectionRecoveryTest extends TestCase
{
    use UsesMinimalTradingBotSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bootMinimalTradingBotSchema();
    }

    public function test_degraded_protection_locks_scale_in_without_disabling_server_owned_setting(): void
    {
        [$bot, $position, $execution] = $this->fixture(true, null);

        $slTp = Mockery::mock(BotSlTpService::class);
        $slTp->shouldReceive('hasEffectiveConfiguration')->once()->andReturnTrue();
        $slTp->shouldReceive('reconcileAfterPositionScale')->once()->andReturn([
            'status' => 'degraded',
            'message' => 'Binance -1003: Way too many requests (HTTP 418)',
        ]);
        $manager = Mockery::mock(ExchangeManager::class);
        $service = new BotOrderExecutionService(
            $manager,
            app(BotSettingsService::class),
            slTpService: $slTp
        );

        $this->assertFalse($service->reconcileScaleInProtection($execution->id));
        $this->assertTrue($bot->fresh()->scale_in_enabled);
        $this->assertTrue($service->hasDegradedScaleInProtection($bot->fresh(), $position->fresh()));
        $this->assertSame(
            'Binance -1003: Way too many requests (HTTP 418)',
            data_get($execution->fresh()->request_payload, 'protection_message')
        );

        $blocked = $service->executeManualScaleIn($bot->fresh(), 'new-request-after-degraded', 10);

        $this->assertSame('ignored', $blocked['status']);
        $this->assertStringContainsString('temporarily locked', $blocked['message']);
        $this->assertTrue(BotHistory::query()->where('name', 'scale_in_protection_degraded')->exists());
    }

    public function test_successful_reconciliation_recovers_legacy_disabled_bot(): void
    {
        [$bot, $position, $execution] = $this->fixture(
            false,
            BotScaleInExecution::PROTECTION_DEGRADED
        );

        $slTp = Mockery::mock(BotSlTpService::class);
        $slTp->shouldReceive('hasEffectiveConfiguration')->once()->andReturnTrue();
        $slTp->shouldReceive('reconcileAfterPositionScale')->once()->andReturn([
            'status' => 'ok',
            'message' => 'Native SL/TP orders were replaced for the scaled position size.',
        ]);
        $manager = Mockery::mock(ExchangeManager::class);
        $service = new BotOrderExecutionService(
            $manager,
            app(BotSettingsService::class),
            slTpService: $slTp
        );

        $this->assertTrue($service->reconcileScaleInProtection($execution->id));
        $this->assertTrue($service->reconcileScaleInProtection($execution->id));
        $this->assertTrue($bot->fresh()->scale_in_enabled);
        $this->assertSame(BotScaleInExecution::PROTECTION_OK, $execution->fresh()->protection_status);
        $this->assertFalse($service->hasDegradedScaleInProtection($bot->fresh(), $position->fresh()));
    }

    public function test_reconciliation_skips_exchange_mutations_after_position_was_replaced(): void
    {
        [$bot, $position, $execution] = $this->fixture(
            true,
            BotScaleInExecution::PROTECTION_DEGRADED
        );
        $position->forceFill([
            'price_exit' => 51000,
            'close_source' => BotPosition::CLOSE_SOURCE_MANUAL_UI,
        ])->save();
        BotPosition::query()->create([
            'bot_id' => $bot->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 52000,
            'contracts' => 0.02,
            'pnl' => 0,
        ]);

        $slTp = Mockery::mock(BotSlTpService::class);
        $slTp->shouldNotReceive('hasEffectiveConfiguration');
        $slTp->shouldNotReceive('reconcileAfterPositionScale');
        $manager = Mockery::mock(ExchangeManager::class);
        $service = new BotOrderExecutionService(
            $manager,
            app(BotSettingsService::class),
            slTpService: $slTp
        );

        $this->assertTrue($service->reconcileScaleInProtection($execution->id));

        $execution->refresh();
        $this->assertSame(BotScaleInExecution::PROTECTION_OK, $execution->protection_status);
        $this->assertSame(
            'Position is no longer active; SL/TP reconciliation was skipped.',
            data_get($execution->request_payload, 'protection_message')
        );
    }

    public function test_binance_rate_limit_retry_waits_for_ban_expiry(): void
    {
        Carbon::setTestNow('2026-09-01 12:00:00');

        try {
            $banUntil = now()->copy()->addMinutes(10)->timestamp * 1000;
            $job = new ReconcileScaleInProtection(1);
            $this->assertLessThan((int) config('queue.connections.database.retry_after'), $job->timeout);
            $method = new ReflectionMethod($job, 'rateLimitDelaySeconds');

            $this->assertSame(
                615,
                $method->invoke(
                    $job,
                    'Binance -1003: Way too many requests; IP banned until ' . $banUntil . '. (HTTP 418)'
                )
            );
            $this->assertSame(120, $method->invoke($job, 'Binance -1003: Way too many requests (HTTP 429)'));
            $this->assertNull($method->invoke($job, 'Temporary exchange failure.'));
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_scheduler_command_requeues_unresolved_orders_and_degraded_protection(): void
    {
        Queue::fake();
        [, , $execution] = $this->fixture(
            true,
            BotScaleInExecution::PROTECTION_DEGRADED
        );
        $pendingExecution = BotScaleInExecution::query()->create([
            'bot_id' => $execution->bot_id,
            'bot_position_id' => $execution->bot_position_id,
            'execution_key' => 'scale:pending-order-recovery',
            'client_order_id' => 'pslsi-pending-order-recovery',
            'source' => BotPosition::CLOSE_SOURCE_MANUAL_UI,
            'position_type' => 'long',
            'status' => BotScaleInExecution::STATUS_UNKNOWN,
            'requested_margin' => 10,
            'requested_quantity' => 0.001,
            'contracts_before' => 0.01,
            'entry_price_before' => 50000,
            'request_payload' => ['market_type' => 'spot', 'side' => 'BUY'],
        ]);

        $this->artisan('bots:queue-scale-in-protection')
            ->expectsOutput('Selected 1 unresolved Scale-In order(s) and 1 degraded protection execution(s) for unique reconciliation.')
            ->assertSuccessful();

        Queue::assertPushed(
            ReconcilePendingScaleIn::class,
            fn (ReconcilePendingScaleIn $job): bool => $job->executionId === $pendingExecution->id
                && $job->uniqueId() === (string) $pendingExecution->id
                && $job->connection === 'database'
                && $job->queue === 'bot-webhooks'
        );

        Queue::assertPushed(
            ReconcileScaleInProtection::class,
            fn (ReconcileScaleInProtection $job): bool => $job->executionId === $execution->id
                && $job->uniqueId() === (string) $execution->id
                && $job->connection === 'database'
                && $job->queue === 'bot-webhooks'
        );
    }

    public function test_fresh_prepared_recovery_waits_for_original_execution_window(): void
    {
        [, , $execution] = $this->fixture(true, null);
        $execution->forceFill([
            'status' => BotScaleInExecution::STATUS_PREPARED,
            'created_at' => now(),
        ])->save();

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldNotReceive('forAccount');
        $service = new BotOrderExecutionService($manager, app(BotSettingsService::class));

        $this->assertFalse($service->reconcilePendingScaleIn($execution->id));
        $this->assertSame(BotScaleInExecution::STATUS_PREPARED, $execution->fresh()->status);
    }

    public function test_stale_prepared_recovery_requires_bot_lock_before_expiring(): void
    {
        [$bot, , $execution] = $this->fixture(true, null);
        $execution->forceFill([
            'status' => BotScaleInExecution::STATUS_PREPARED,
            'created_at' => now()->subMinutes(3),
        ])->save();

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldNotReceive('forAccount');
        $service = new BotOrderExecutionService($manager, app(BotSettingsService::class));
        $lock = Cache::lock('bot_execution_' . $bot->id, 60);
        $this->assertTrue($lock->get());

        try {
            $this->assertFalse($service->reconcilePendingScaleIn($execution->id));
            $this->assertSame(BotScaleInExecution::STATUS_PREPARED, $execution->fresh()->status);
        } finally {
            $lock->release();
        }

        $this->assertTrue($service->reconcilePendingScaleIn($execution->id));
        $this->assertSame(BotScaleInExecution::STATUS_FAILED, $execution->fresh()->status);
        $this->assertSame(
            'Prepared Scale-In expired before submission; no exchange order was sent.',
            $execution->fresh()->status_message
        );
    }

    public function test_scheduler_runs_scale_in_recovery_every_minute_with_single_server_overlap_guard(): void
    {
        $kernel = file_get_contents(app_path('Console/Kernel.php'));

        $this->assertStringContainsString(
            '$schedule->command(\'bots:queue-scale-in-protection\')->everyMinute()->withoutOverlapping(120)->onOneServer();',
            $kernel
        );
    }

    public function test_bot_detail_keeps_locked_scale_in_action_visible_but_disabled(): void
    {
        $show = file_get_contents(resource_path('views/user/bots/show.blade.php'));

        $this->assertStringContainsString('@if ($showScaleInAction ?? $canScaleIn)', $show);
        $this->assertStringContainsString('$scaleInProtectionLocked ?? false', $show);
        $this->assertStringContainsString(
            'Scale-In is temporarily locked while SL/TP protection is being reconciled.',
            $show
        );
        $this->assertStringContainsString('aria-disabled="true">Scale In</button>', $show);
    }

    protected function fixture(bool $scaleInEnabled, ?string $protectionStatus): array
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'symbol' => 'BTCUSDT',
            'scale_in_enabled' => $scaleInEnabled,
            'scale_in_mode' => 'percentage',
            'scale_in_value' => 10,
            'max_scale_ins' => 3,
            'max_position_margin' => 500,
        ]);
        $position = BotPosition::query()->create([
            'bot_id' => $bot->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 50000,
            'contracts' => 0.01,
            'pnl' => 0,
        ]);
        $execution = BotScaleInExecution::query()->create([
            'bot_id' => $bot->id,
            'bot_position_id' => $position->id,
            'execution_key' => 'scale:protection-recovery-' . ($scaleInEnabled ? 'degrade' : 'recover'),
            'client_order_id' => 'pslsi-protection-recovery',
            'source' => BotPosition::CLOSE_SOURCE_MANUAL_UI,
            'position_type' => 'long',
            'status' => BotScaleInExecution::STATUS_FILLED,
            'protection_status' => $protectionStatus,
            'requested_margin' => 10,
            'contracts_before' => 0.01,
            'entry_price_before' => 50000,
            'request_payload' => [
                'activity_source' => 'manual',
                'protection_status' => $protectionStatus,
                'protection_message' => $protectionStatus ? 'Temporary exchange failure.' : null,
            ],
        ]);

        return [$bot, $position, $execution];
    }
}
