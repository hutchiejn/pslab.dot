<?php

namespace Tests\Feature\TradingBots;

use App\Models\BotScheduledAction;
use App\Models\Exchange;
use Illuminate\Support\Facades\Artisan;
use Tests\Concerns\UsesScheduledActionReleaseSchema;
use Tests\TestCase;

class BotScheduledActionReleaseReadinessTest extends TestCase
{
    use UsesScheduledActionReleaseSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootScheduledActionReleaseSchema();
        config(['app.timezone' => 'UTC']);
    }

    public function test_release_gate_passes_on_healthy_phase_six_baseline(): void
    {
        $exitCode = Artisan::call('bots:scheduled-actions-release-check');
        $output = Artisan::output();

        $this->assertSame(0, $exitCode, $output);
        $this->assertStringContainsString('Scheduled Actions Phase 6 release gate: PASS', $output);
        $this->assertStringContainsString('all_registered_exchanges', $output);
        $this->assertStringContainsString('scheduler_only_execution', $output);
        $this->assertStringContainsString('browser_timezone_contract', $output);
    }

    public function test_release_gate_blocks_a_stale_executing_action(): void
    {
        $bot = $this->createReleaseBot();
        BotScheduledAction::query()->create([
            'bot_id' => $bot->id,
            'action' => BotScheduledAction::ACTION_OPEN,
            'position_type' => 'long',
            'trigger_type' => BotScheduledAction::TRIGGER_DATETIME,
            'scheduled_at' => now()->subMinutes(20),
            'user_timezone' => 'UTC',
            'status' => BotScheduledAction::STATUS_EXECUTING,
            'attempt_count' => 1,
            'triggered_at' => now()->subMinutes(20),
            'last_attempt_at' => now()->subMinutes(20),
        ]);

        $exitCode = Artisan::call('bots:scheduled-actions-release-check', ['--stale-minutes' => 10]);
        $output = Artisan::output();

        $this->assertSame(1, $exitCode, $output);
        $this->assertStringContainsString('no_stale_executing', $output);
        $this->assertStringContainsString('BLOCKED', $output);
    }

    public function test_runtime_status_blocks_a_stranded_triggered_pending_action(): void
    {
        $bot = $this->createReleaseBot();
        BotScheduledAction::query()->create([
            'bot_id' => $bot->id,
            'action' => BotScheduledAction::ACTION_OPEN,
            'position_type' => 'long',
            'trigger_type' => BotScheduledAction::TRIGGER_DATETIME,
            'scheduled_at' => now()->subMinutes(20),
            'user_timezone' => 'UTC',
            'status' => BotScheduledAction::STATUS_PENDING,
            'triggered_at' => now()->subMinutes(20),
            'queued_at' => now()->subMinutes(20),
        ]);

        $exitCode = Artisan::call('bots:scheduled-actions-status', ['--stale-minutes' => 10]);
        $output = Artisan::output();

        $this->assertSame(1, $exitCode, $output);
        $this->assertStringContainsString('Triggered pending older than 10 minute(s): 1', $output);
        $this->assertStringContainsString('Legacy queued_at markers are present', $output);
    }

    private function createReleaseBot()
    {
        $exchange = $this->createExchange([
            'name' => 'Binance Futures',
            'driver' => Exchange::DRIVER_BINANCE_FUTURES,
            'vendor' => Exchange::VENDOR_BINANCE,
            'market_type' => Exchange::MARKET_TYPE_FUTURES,
        ]);
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser(['timezone' => 'UTC']);
        $account = $this->createExchangeApiKey($user, $exchange, ['is_live' => false]);

        return $this->createBot($user, $account);
    }
}
