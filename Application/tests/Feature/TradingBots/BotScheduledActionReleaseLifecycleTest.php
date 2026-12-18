<?php

namespace Tests\Feature\TradingBots;

use App\Models\Bot;
use App\Models\BotHistory;
use App\Models\BotPosition;
use App\Models\BotScheduledAction;
use App\Models\Exchange;
use App\Services\TradingBots\BotOrderExecutionService;
use App\Services\TradingBots\BotScheduledActionExecutionService;
use App\Services\TradingBots\BotScheduledActionService;
use App\Services\TradingBots\BotScheduledActionTriggerService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Mockery;
use Tests\Concerns\UsesScheduledActionReleaseSchema;
use Tests\TestCase;

class BotScheduledActionReleaseLifecycleTest extends TestCase
{
    use UsesScheduledActionReleaseSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootScheduledActionReleaseSchema();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        Mockery::close();
        parent::tearDown();
    }

    public function test_browser_timezone_datetime_is_stored_in_utc_and_preserves_iana_zone(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-08-17 07:00:00', 'UTC'));
        [$user, $bot] = $this->createParentBot([], ['timezone' => 'America/New_York']);

        $scheduled = app(BotScheduledActionService::class)->scheduleForBot($bot, $user, [
            'action' => 'open',
            'position_type' => 'long',
            'trigger_type' => 'datetime',
            'scheduled_for' => '2026-08-17T15:30',
            'scheduled_timezone' => 'Asia/Manila',
        ]);

        $this->assertSame('Asia/Manila', $scheduled->user_timezone);
        $this->assertSame('2026-08-17 07:30:00', $scheduled->scheduled_at->utc()->format('Y-m-d H:i:s'));
        $this->assertSame(BotScheduledAction::STATUS_PENDING, $scheduled->status);
        $this->assertNull($scheduled->triggered_at);
    }

    public function test_pending_highlights_are_separated_from_schedule_history(): void
    {
        [, $bot] = $this->createParentBot();
        $pending = $this->createDatetimeAction($bot);
        $cancelled = $this->createDatetimeAction($bot, [
            'status' => BotScheduledAction::STATUS_CANCELLED,
            'cancelled_at' => now(),
        ]);
        $executed = $this->createDatetimeAction($bot, [
            'status' => BotScheduledAction::STATUS_EXECUTED,
            'executed_at' => now(),
        ]);

        $service = app(BotScheduledActionService::class);
        $highlights = $service->pendingForBot($bot);
        $history = $service->historyForBot($bot);

        $this->assertSame([$pending->id], $highlights->pluck('id')->all());
        $this->assertEqualsCanonicalizing(
            [$cancelled->id, $executed->id],
            $history->getCollection()->pluck('id')->all()
        );
        $this->assertSame(2, $history->total());
        $this->assertNotContains($pending->id, $history->getCollection()->pluck('id')->all());
    }

    public function test_scheduler_command_executes_due_action_directly_without_database_queue_job(): void
    {
        [, $bot] = $this->createParentBot();
        $scheduled = $this->createDatetimeAction($bot, [
            'scheduled_at' => now()->subMinute(),
        ]);

        $orders = Mockery::mock(BotOrderExecutionService::class);
        $orders->shouldReceive('executeScheduledOpen')
            ->once()
            ->with(
                Mockery::on(fn (Bot $candidate) => $candidate->id === $bot->id),
                'long',
                null,
                $scheduled->id
            )
            ->andReturn(['status' => 'success', 'message' => 'Opened position successfully.']);
        $this->app->instance(BotOrderExecutionService::class, $orders);

        $exitCode = Artisan::call('bots:queue-scheduled-actions');
        $output = Artisan::output();

        $this->assertSame(0, $exitCode);
        $this->assertStringContainsString('Processed 1 scheduled bot action(s): 1 executed', $output);
        $this->assertSame(BotScheduledAction::STATUS_EXECUTED, $scheduled->fresh()->status);
        $this->assertSame(1, $scheduled->fresh()->attempt_count);
        $this->assertNotNull($scheduled->fresh()->triggered_at);
        $this->assertNotNull($scheduled->fresh()->executed_at);
        $this->assertSame(0, DB::table('jobs')->count());
        $this->assertSame(1, BotHistory::query()
            ->where('bot_id', $bot->id)
            ->where('name', 'scheduled_open_triggered')
            ->count());
    }

    public function test_legacy_queued_marker_cannot_strand_a_triggered_pending_action(): void
    {
        [, $bot] = $this->createParentBot();
        $scheduled = $this->createDatetimeAction($bot, [
            'scheduled_at' => now()->subMinute(),
            'triggered_at' => now()->subMinute(),
            'queued_at' => now(),
        ]);

        $ids = app(BotScheduledActionTriggerService::class)->executableActionIds();

        $this->assertContains($scheduled->id, $ids);
        $this->assertSame(BotScheduledAction::STATUS_PENDING, $scheduled->fresh()->status);
    }

    public function test_duplicate_execution_is_idempotent_and_places_only_one_order(): void
    {
        [, $bot] = $this->createParentBot();
        $scheduled = $this->createDatetimeAction($bot, [
            'scheduled_at' => now()->subMinute(),
            'triggered_at' => now(),
        ]);

        $orders = Mockery::mock(BotOrderExecutionService::class);
        $orders->shouldReceive('executeScheduledOpen')
            ->once()
            ->with(
                Mockery::on(fn (Bot $candidate) => $candidate->id === $bot->id),
                'long',
                null,
                $scheduled->id
            )
            ->andReturn(['status' => 'success', 'message' => 'Opened position successfully.']);

        $service = new BotScheduledActionExecutionService($orders);
        $first = $service->execute($scheduled->id);
        $second = $service->execute($scheduled->id);

        $this->assertSame('success', $first['status']);
        $this->assertSame('ignored', $second['status']);
        $this->assertSame(BotScheduledAction::STATUS_EXECUTED, $scheduled->fresh()->status);
        $this->assertSame(1, $scheduled->fresh()->attempt_count);
    }

    public function test_cancelled_triggered_action_cannot_execute_after_cancel_race(): void
    {
        [, $bot] = $this->createParentBot();
        $scheduled = $this->createDatetimeAction($bot, [
            'scheduled_at' => now()->subMinute(),
            'triggered_at' => now(),
        ]);

        app(BotScheduledActionService::class)->cancel($scheduled);

        $orders = Mockery::mock(BotOrderExecutionService::class);
        $orders->shouldNotReceive('executeScheduledOpen');
        $result = (new BotScheduledActionExecutionService($orders))->execute($scheduled->id);

        $this->assertSame('ignored', $result['status']);
        $this->assertSame(BotScheduledAction::STATUS_CANCELLED, $scheduled->fresh()->status);
        $this->assertNotNull($scheduled->fresh()->cancelled_at);
        $this->assertSame(0, $scheduled->fresh()->attempt_count);
        $this->assertDatabaseHas('bot_histories', [
            'bot_id' => $bot->id,
            'name' => 'scheduled_open_cancelled',
            'description' => 'Scheduled open action cancelled.',
        ]);
    }

    public function test_unbound_close_binds_to_the_position_active_when_trigger_fires(): void
    {
        [, $bot] = $this->createParentBot();
        $position = $this->createOpenPosition($bot);
        $bot->unsetRelation('activePosition');

        $scheduled = $this->createDatetimeAction($bot, [
            'action' => BotScheduledAction::ACTION_CLOSE,
            'position_type' => null,
            'bot_position_id' => null,
            'scheduled_at' => now()->subMinute(),
        ]);

        $ids = app(BotScheduledActionTriggerService::class)->executableActionIds();
        $fresh = $scheduled->fresh();

        $this->assertContains($scheduled->id, $ids);
        $this->assertSame($position->id, $fresh->bot_position_id);
        $this->assertNotNull($fresh->triggered_at);
    }

    public function test_unbound_close_is_terminally_skipped_when_bot_is_flat_at_trigger_time(): void
    {
        [, $bot] = $this->createParentBot();
        $scheduled = $this->createDatetimeAction($bot, [
            'action' => BotScheduledAction::ACTION_CLOSE,
            'position_type' => null,
            'bot_position_id' => null,
            'scheduled_at' => now()->subMinute(),
        ]);

        $ids = app(BotScheduledActionTriggerService::class)->executableActionIds();
        $fresh = $scheduled->fresh();

        $this->assertNotContains($scheduled->id, $ids);
        $this->assertSame(BotScheduledAction::STATUS_SKIPPED, $fresh->status);
        $this->assertStringContainsString('No position was open', (string) $fresh->failure_message);
        $this->assertDatabaseHas('bot_histories', [
            'bot_id' => $bot->id,
            'name' => 'scheduled_close_skipped',
            'description' => 'Scheduled close action skipped.',
        ]);
    }

    public function test_bound_close_is_skipped_if_the_original_position_ended_before_trigger(): void
    {
        [, $bot] = $this->createParentBot();
        $position = $this->createOpenPosition($bot);
        $scheduled = $this->createDatetimeAction($bot, [
            'action' => BotScheduledAction::ACTION_CLOSE,
            'position_type' => null,
            'bot_position_id' => $position->id,
            'scheduled_at' => now()->subMinute(),
        ]);

        $position->update([
            'price_exit' => 51000,
            'close_source' => BotPosition::CLOSE_SOURCE_BOT_SIGNAL,
        ]);
        $bot->unsetRelation('activePosition');

        $ids = app(BotScheduledActionTriggerService::class)->executableActionIds();

        $this->assertNotContains($scheduled->id, $ids);
        $this->assertSame(BotScheduledAction::STATUS_SKIPPED, $scheduled->fresh()->status);
    }

    public function test_pending_scheduled_close_reconciliation_survives_local_position_end(): void
    {
        [, $bot] = $this->createParentBot();
        $position = $this->createOpenPosition($bot);

        $scheduled = $this->createDatetimeAction($bot, [
            'action' => BotScheduledAction::ACTION_CLOSE,
            'position_type' => null,
            'bot_position_id' => $position->id,
            'scheduled_at' => now()->subMinute(),
            'triggered_at' => now(),
            'queued_at' => now(),
        ]);

        $position->update([
            'price_exit' => 51000,
            'close_source' => BotPosition::CLOSE_SOURCE_SCHEDULED_ACTION,
        ]);

        $bot->unsetRelation('activePosition');

        $orders = Mockery::mock(BotOrderExecutionService::class);

        $orders->shouldReceive('executeScheduledClose')
            ->once()
            ->with(
                Mockery::on(fn (Bot $candidate) => $candidate->id === $bot->id),
                $position->id,
                $scheduled->id
            )
            ->andReturn([
                'status' => 'pending',
                'message' => 'CLOSE order outcome remains unresolved. No replacement order will be submitted.',
            ]);

        $result = (new BotScheduledActionExecutionService($orders))
            ->execute($scheduled->id);

        $fresh = $scheduled->fresh();

        $this->assertSame('pending', $result['status']);
        $this->assertSame(BotScheduledAction::STATUS_PENDING, $fresh->status);
        $this->assertSame(1, $fresh->attempt_count);
        $this->assertNotNull($fresh->triggered_at);
        $this->assertNull($fresh->queued_at);

        $this->assertContains(
            $scheduled->id,
            app(BotScheduledActionTriggerService::class)->executableActionIds()
        );
    }

    public function test_retryable_busy_result_returns_to_pending_for_next_scheduler_tick(): void
    {
        [, $bot] = $this->createParentBot();
        $scheduled = $this->createDatetimeAction($bot, [
            'scheduled_at' => now()->subMinute(),
            'triggered_at' => now(),
            'queued_at' => now(),
        ]);

        $orders = Mockery::mock(BotOrderExecutionService::class);
        $orders->shouldReceive('executeScheduledOpen')
            ->once()
            ->with(
                Mockery::on(fn (Bot $candidate) => $candidate->id === $bot->id),
                'long',
                null,
                $scheduled->id
            )
            ->andReturn([
                'status' => 'ignored',
                'message' => 'Another order is already being processed for this bot. Retry in a moment.',
            ]);

        $result = (new BotScheduledActionExecutionService($orders))->execute($scheduled->id);
        $fresh = $scheduled->fresh();

        $this->assertSame('ignored', $result['status']);
        $this->assertSame(BotScheduledAction::STATUS_PENDING, $fresh->status);
        $this->assertSame(1, $fresh->attempt_count);
        $this->assertNotNull($fresh->triggered_at);
        $this->assertNull($fresh->queued_at);
        $this->assertContains($scheduled->id, app(BotScheduledActionTriggerService::class)->executableActionIds());
    }

    public function test_non_retryable_execution_failure_is_terminal(): void
    {
        [, $bot] = $this->createParentBot();
        $scheduled = $this->createDatetimeAction($bot, [
            'scheduled_at' => now()->subMinute(),
            'triggered_at' => now(),
        ]);

        $orders = Mockery::mock(BotOrderExecutionService::class);
        $orders->shouldReceive('executeScheduledOpen')
            ->once()
            ->with(
                Mockery::on(fn (Bot $candidate) => $candidate->id === $bot->id),
                'long',
                null,
                $scheduled->id
            )
            ->andReturn(['status' => 'failed', 'message' => 'Exchange rejected the market order.']);

        $result = (new BotScheduledActionExecutionService($orders))->execute($scheduled->id);
        $fresh = $scheduled->fresh();

        $this->assertSame('failed', $result['status']);
        $this->assertSame(BotScheduledAction::STATUS_FAILED, $fresh->status);
        $this->assertSame(1, $fresh->attempt_count);
        $this->assertStringContainsString('Exchange rejected', (string) $fresh->failure_message);
        $this->assertDatabaseHas('bot_histories', [
            'bot_id' => $bot->id,
            'name' => 'scheduled_open_failed',
            'description' => 'Scheduled open action failed.',
        ]);
    }

    private function createDatetimeAction(Bot $bot, array $overrides = []): BotScheduledAction
    {
        return BotScheduledAction::query()->create(array_merge([
            'bot_id' => $bot->id,
            'bot_position_id' => null,
            'action' => BotScheduledAction::ACTION_OPEN,
            'position_type' => 'long',
            'trigger_type' => BotScheduledAction::TRIGGER_DATETIME,
            'scheduled_at' => now()->addMinute(),
            'user_timezone' => 'UTC',
            'status' => BotScheduledAction::STATUS_PENDING,
            'attempt_count' => 0,
            'triggered_at' => null,
            'queued_at' => null,
        ], $overrides));
    }

    private function createOpenPosition(Bot $bot): BotPosition
    {
        return BotPosition::query()->create([
            'bot_id' => $bot->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 50000,
            'contracts' => 0.01,
            'pnl' => 0,
        ]);
    }

    private function createParentBot(array $botOverrides = [], array $userOverrides = []): array
    {
        $exchange = $this->createExchange([
            'name' => 'Binance Futures',
            'driver' => Exchange::DRIVER_BINANCE_FUTURES,
            'vendor' => Exchange::VENDOR_BINANCE,
            'market_type' => Exchange::MARKET_TYPE_FUTURES,
        ]);
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser(array_merge(['timezone' => 'UTC'], $userOverrides));
        $account = $this->createExchangeApiKey($user, $exchange, ['is_live' => false]);
        $bot = $this->createBot($user, $account, $botOverrides);

        return [$user, $bot];
    }
}
