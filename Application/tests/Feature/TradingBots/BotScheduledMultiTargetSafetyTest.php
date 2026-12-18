<?php

namespace Tests\Feature\TradingBots;

use App\Models\Bot;
use App\Models\BotExecutionTarget;
use App\Models\BotPosition;
use App\Models\BotScheduledAction;
use App\Models\Exchange;
use App\Services\TradingBots\BotOrderExecutionService;
use App\Services\TradingBots\BotScheduledActionExecutionService;
use App\Services\TradingBots\BotScheduledActionService;
use App\Services\TradingBots\BotScheduledActionTriggerService;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Mockery;
use Tests\Concerns\UsesScheduledActionReleaseSchema;
use Tests\TestCase;

class BotScheduledMultiTargetSafetyTest extends TestCase
{
    use UsesScheduledActionReleaseSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootScheduledActionReleaseSchema();
        Carbon::setTestNow(Carbon::parse('2026-10-21 01:00:00', 'UTC'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        Mockery::close();
        parent::tearDown();
    }

    public function test_all_accounts_freezes_per_target_bindings_with_no_primary_bot_position_id(): void
    {
        [$user, $bot, $targets] = $this->makeMultiBot(3);
        $ids = $targets->pluck('id')->all();
        $positions = $targets->map(fn ($target) => $this->openPosition($bot, $target));
        $bot->unsetRelation('activePosition');

        $action = app(BotScheduledActionService::class)->scheduleForBot($bot, $user, [
            'action' => 'close', 'target_scope' => 'all', 'trigger_type' => 'datetime',
            'scheduled_for' => '2026-10-21T12:00', 'scheduled_timezone' => 'UTC',
        ]);

        $this->assertSame('all', $action->target_scope);
        $this->assertEqualsCanonicalizing($ids, $action->target_ids);
        $this->assertNull($action->bot_position_id);
        foreach ($targets as $i => $target) {
            $this->assertSame($positions[$i]->id, (int) $action->target_position_bindings[(string) $target->id]);
        }
    }

    public function test_new_single_target_bot_uses_the_same_explicit_scoping_path(): void
    {
        [$user, $bot, $targets] = $this->makeMultiBot(1);
        $position = $this->openPosition($bot, $targets[0]);
        $schedule = app(BotScheduledActionService::class)->scheduleForBot($bot, $user, [
            'action' => 'close', 'target_scope' => 'all', 'trigger_type' => 'datetime',
            'scheduled_for' => '2026-10-21T12:00', 'scheduled_timezone' => 'UTC',
        ]);
        $this->assertSame([$targets[0]->id], $schedule->target_ids);
        $this->assertSame($position->id, (int) $schedule->target_position_bindings[(string) $targets[0]->id]);
        $this->assertNull($schedule->bot_position_id);
    }

    public function test_selected_scope_does_not_include_other_enabled_accounts(): void
    {
        [$user, $bot, $targets] = $this->makeMultiBot(3);
        $selected = $targets[1];
        $position = $this->openPosition($bot, $selected);
        $schedule = app(BotScheduledActionService::class)->scheduleForBot($bot, $user, [
            'action' => 'close', 'target_scope' => 'selected', 'target_ids' => [$selected->id],
            'trigger_type' => 'datetime', 'scheduled_for' => '2026-10-21T12:00',
            'scheduled_timezone' => 'UTC',
        ]);
        $this->assertSame('selected', $schedule->target_scope);
        $this->assertSame([$selected->id], $schedule->target_ids);
        $this->assertSame([(string) $selected->id => $position->id], $schedule->target_position_bindings);
    }

    public function test_seven_execution_targets_are_not_capped_to_four(): void
    {
        [$user, $bot, $targets] = $this->makeMultiBot(7);
        $targets->each(fn ($target) => $this->openPosition($bot, $target));
        $scheduled = app(BotScheduledActionService::class)->scheduleForBot($bot, $user, [
            'action' => 'close', 'target_scope' => 'all', 'trigger_type' => 'datetime',
            'scheduled_for' => '2026-10-21T12:00', 'scheduled_timezone' => 'UTC',
        ]);
        $this->assertCount(7, $scheduled->target_ids);
        $this->assertCount(7, $scheduled->target_position_bindings);
        $this->assertSame($targets->pluck('id')->all(), $scheduled->target_ids);
    }

    public function test_selected_accounts_reject_unauthorized_disabled_duplicate_and_empty_selection(): void
    {
        [$user, $bot, $targets] = $this->makeMultiBot(3);
        $targets[2]->update(['enabled' => false]);
        $this->openPosition($bot, $targets[0]);
        $this->openPosition($bot, $targets[1]);
        foreach ([[], [$targets[0]->id, $targets[0]->id], [$targets[2]->id], [999999]] as $invalid) {
            try {
                app(BotScheduledActionService::class)->scheduleForBot($bot, $user, [
                    'action' => 'close', 'target_scope' => 'selected', 'target_ids' => $invalid,
                    'trigger_type' => 'datetime', 'scheduled_for' => '2026-10-21T12:00',
                    'scheduled_timezone' => 'UTC',
                ]);
                $this->fail('Expected selected target validation failure.');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('target_ids', $e->errors());
            }
        }
    }

    public function test_schedule_binds_only_previously_open_positions_and_never_rebinds_replacement(): void
    {
        [$user, $bot, $targets] = $this->makeMultiBot(2);
        $original = $this->openPosition($bot, $targets[0]);
        $action = app(BotScheduledActionService::class)->scheduleForBot($bot, $user, [
            'action' => 'close', 'target_scope' => 'all', 'trigger_type' => 'datetime',
            'scheduled_for' => '2026-10-21T01:10', 'scheduled_timezone' => 'UTC',
        ]);
        $this->assertSame([$targets[0]->id], $action->target_ids);
        $original->update(['price_exit' => 50001, 'close_source' => BotPosition::CLOSE_SOURCE_MANUAL_UI]);
        $replacement = $this->openPosition($bot, $targets[0]);
        $this->openPosition($bot, $targets[1]);
        Carbon::setTestNow(Carbon::parse('2026-10-21 01:11:00', 'UTC'));

        $ids = app(BotScheduledActionTriggerService::class)->executableActionIds();
        $bound = $action->fresh();
        $this->assertContains($action->id, $ids);
        $this->assertSame([$targets[0]->id], $bound->target_ids);
        $this->assertSame($original->id, (int) $bound->target_position_bindings[(string) $targets[0]->id]);
        $this->assertNotEquals($replacement->id, (int) $bound->target_position_bindings[(string) $targets[0]->id]);
        $orders = Mockery::mock(BotOrderExecutionService::class);
        $orders->shouldNotReceive('executeScheduledClose');
        $orders->shouldReceive('recoverScheduledClose')->once()->with(
            Mockery::on(fn (Bot $context) => $context->executionTargetId() === $targets[0]->id),
            $original->id, $action->id
        )->andReturn(['status' => 'failed', 'message' => 'No matching previously submitted scheduled CLOSE is available for recovery. No order placed.']);
        $this->app->instance(BotOrderExecutionService::class, $orders);
        $result = (new BotScheduledActionExecutionService($orders))->execute($action->id);
        $this->assertSame('ignored', $result['status']);
        $this->assertSame(BotScheduledAction::STATUS_SKIPPED, $action->fresh()->status);
    }

    public function test_close_excludes_flat_accounts_and_rejects_a_closed_account_in_selected_scope(): void
    {
        [$user, $bot, $targets] = $this->makeMultiBot(3);
        $open = $this->openPosition($bot, $targets[1]);
        $schedule = app(BotScheduledActionService::class)->scheduleForBot($bot, $user, [
            'action' => 'close', 'target_scope' => 'all', 'trigger_type' => 'datetime',
            'scheduled_for' => '2026-10-21T12:00', 'scheduled_timezone' => 'UTC',
        ]);
        $this->assertSame([$targets[1]->id], $schedule->target_ids);
        $this->assertSame($open->id, $schedule->target_position_bindings[(string) $targets[1]->id]);
        try {
            app(BotScheduledActionService::class)->scheduleForBot($bot, $user, [
                'action' => 'close', 'target_scope' => 'selected', 'target_ids' => [$targets[0]->id],
                'trigger_type' => 'datetime', 'scheduled_for' => '2026-10-21T12:00', 'scheduled_timezone' => 'UTC',
            ]);
            $this->fail('A flat account must not be schedulable for CLOSE.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('target_ids', $e->errors());
        }
    }

    public function test_open_can_select_one_account_only_when_entire_bot_is_flat(): void
    {
        [$user, $bot, $targets] = $this->makeMultiBot(3);
        $state = app(\App\Services\TradingBots\BotScheduledActionEligibilityService::class)->forBot($bot);
        $this->assertTrue($state['can_open']);
        $schedule = app(BotScheduledActionService::class)->scheduleForBot($bot, $user, [
            'action' => 'open', 'position_type' => 'long', 'target_scope' => 'selected',
            'target_ids' => [$targets[1]->id], 'trigger_type' => 'datetime',
            'scheduled_for' => '2026-10-21T12:00', 'scheduled_timezone' => 'UTC',
        ]);
        $this->assertSame([$targets[1]->id], $schedule->target_ids);
        $this->assertSame([], $schedule->target_position_bindings);
    }

    public function test_open_requires_all_exchange_accounts_flat_including_unselected_or_disabled_accounts(): void
    {
        [$user, $bot, $targets] = $this->makeMultiBot(3);
        $this->openPosition($bot, $targets[2]);
        $targets[2]->update(['enabled' => false]);
        try {
            app(BotScheduledActionService::class)->scheduleForBot($bot, $user, [
                'action' => 'open', 'position_type' => 'long', 'target_scope' => 'selected',
                'target_ids' => [$targets[0]->id], 'trigger_type' => 'datetime',
                'scheduled_for' => '2026-10-21T12:00', 'scheduled_timezone' => 'UTC',
            ]);
            $this->fail('OPEN must be blocked by a position anywhere on the bot.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('action', $e->errors());
        }
    }

    public function test_close_excludes_pending_sync_position_and_open_is_blocked_until_reconciled(): void
    {
        [$user, $bot, $targets] = $this->makeMultiBot(2);
        $position = $this->openPosition($bot, $targets[0]);
        $position->update(['close_status' => BotPosition::CLOSE_STATUS_PENDING_SYNC]);
        $state = app(\App\Services\TradingBots\BotScheduledActionEligibilityService::class)->forBot($bot);
        $this->assertSame([], $state['close_target_ids']);
        $this->assertFalse($state['can_open']);
    }

    public function test_scheduled_open_skips_entire_action_if_an_unselected_account_opens_before_trigger(): void
    {
        [, $bot, $targets] = $this->makeMultiBot(3);
        $scheduled = BotScheduledAction::create([
            'bot_id' => $bot->id, 'action' => 'open', 'position_type' => 'long',
            'trigger_type' => 'datetime', 'status' => 'pending', 'triggered_at' => now(),
            'target_scope' => 'selected', 'target_ids' => [$targets[0]->id],
            'target_position_bindings' => [],
        ]);
        $this->openPosition($bot, $targets[2]);
        $orders = Mockery::mock(BotOrderExecutionService::class);
        $orders->shouldNotReceive('executeScheduledOpen');
        $this->app->instance(BotOrderExecutionService::class, $orders);
        $result = (new BotScheduledActionExecutionService($orders))->execute($scheduled->id);
        $this->assertSame('ignored', $result['status']);
        $this->assertSame(BotScheduledAction::STATUS_SKIPPED, $scheduled->fresh()->status);
    }

    public function test_open_retries_its_unfinished_target_after_its_own_first_account_opened(): void
    {
        [, $bot, $targets] = $this->makeMultiBot(2);
        $scheduled = BotScheduledAction::create([
            'bot_id' => $bot->id, 'action' => 'open', 'position_type' => 'long',
            'trigger_type' => 'datetime', 'status' => 'pending', 'triggered_at' => now(),
            'target_scope' => 'selected', 'target_ids' => $targets->pluck('id')->all(),
            'target_position_bindings' => [],
        ]);
        $orders = Mockery::mock(BotOrderExecutionService::class);
        $orders->shouldReceive('executeScheduledOpen')->once()->with(
            Mockery::on(fn (Bot $context) => $context->executionTargetId() === $targets[0]->id),
            'long', null, $scheduled->id, false
        )->andReturnUsing(function () use ($bot, $targets) {
            $this->openPosition($bot, $targets[0]);
            return ['status' => 'success'];
        });
        $orders->shouldReceive('executeScheduledOpen')->twice()->with(
            Mockery::on(fn (Bot $context) => $context->executionTargetId() === $targets[1]->id),
            'long', null, $scheduled->id, false
        )->andReturn(
            ['status' => 'pending', 'message' => 'Waiting for exchange reconciliation.'],
            ['status' => 'success']
        );
        $orders->shouldNotReceive('propagateScheduledTargetsOnce');
        $this->app->instance(BotOrderExecutionService::class, $orders);
        $service = new BotScheduledActionExecutionService($orders);
        $this->assertSame('pending', $service->execute($scheduled->id)['status']);
        $this->assertSame('success', $service->execute($scheduled->id)['status']);
        $this->assertSame(BotScheduledAction::STATUS_EXECUTED, $scheduled->fresh()->status);
    }

    public function test_pending_target_retries_without_reclosing_successful_account(): void
    {
        [, $bot, $targets] = $this->makeMultiBot(2);
        $a = $this->openPosition($bot, $targets[0]);
        $b = $this->openPosition($bot, $targets[1]);
        $scheduled = $this->triggeredClose($bot, $targets, [$a, $b]);

        $orders = Mockery::mock(BotOrderExecutionService::class);
        $orders->shouldReceive('executeScheduledClose')->once()->with(
            Mockery::on(fn (Bot $context) => $context->executionTargetId() === $targets[0]->id),
            $a->id, $scheduled->id, false
        )->andReturn(['status' => 'success', 'execution_key' => 'one']);
        $orders->shouldReceive('executeScheduledClose')->twice()->with(
            Mockery::on(fn (Bot $context) => $context->executionTargetId() === $targets[1]->id),
            $b->id, $scheduled->id, false
        )->andReturn(
            ['status' => 'pending', 'message' => 'Exchange outcome is still being reconciled.'],
            ['status' => 'success', 'execution_key' => 'two']
        );
        $orders->shouldReceive('propagateScheduledTargetsOnce')->once();
        $this->app->instance(BotOrderExecutionService::class, $orders);
        $service = new BotScheduledActionExecutionService($orders);

        $result = $service->execute($scheduled->id);
        $this->assertSame('pending', $result['status']);
        $this->assertSame(BotScheduledAction::STATUS_PENDING, $scheduled->fresh()->status);
        $this->assertSame('success', data_get($scheduled->fresh()->execution_result, 'target_results.' . $targets[0]->id . '.status'));

        $result = $service->execute($scheduled->id);
        $this->assertSame('success', $result['status']);
        $this->assertSame(BotScheduledAction::STATUS_EXECUTED, $scheduled->fresh()->status);
    }

    public function test_success_on_one_account_and_failure_on_another_cannot_mark_schedule_executed(): void
    {
        [, $bot, $targets] = $this->makeMultiBot(2);
        $a = $this->openPosition($bot, $targets[0]);
        $b = $this->openPosition($bot, $targets[1]);
        $scheduled = $this->triggeredClose($bot, $targets, [$a, $b]);
        $orders = Mockery::mock(BotOrderExecutionService::class);
        $orders->shouldReceive('executeScheduledClose')->once()->with(Mockery::type(Bot::class), $a->id, $scheduled->id, false)
            ->andReturn(['status' => 'success']);
        $orders->shouldReceive('executeScheduledClose')->once()->with(Mockery::type(Bot::class), $b->id, $scheduled->id, false)
            ->andReturn(['status' => 'failed', 'message' => 'Exchange rejected CLOSE']);
        $orders->shouldNotReceive('propagateScheduledTargetsOnce');
        $this->app->instance(BotOrderExecutionService::class, $orders);

        $result = (new BotScheduledActionExecutionService($orders))->execute($scheduled->id);
        $this->assertSame('failed', $result['status']);
        $this->assertSame(BotScheduledAction::STATUS_FAILED, $scheduled->fresh()->status);
        $this->assertCount(2, $scheduled->fresh()->execution_result['target_results']);
    }

    public function test_unscoped_old_multi_target_schedule_is_skipped_without_order(): void
    {
        [, $bot, $targets] = $this->makeMultiBot(2);
        $position = $this->openPosition($bot, $targets[1]);
        $scheduled = BotScheduledAction::create([
            'bot_id' => $bot->id,
            'action' => 'close', 'trigger_type' => 'datetime',
            'bot_position_id' => $position->id,
            'status' => 'pending', 'triggered_at' => now(),
        ]);
        $orders = Mockery::mock(BotOrderExecutionService::class);
        $orders->shouldNotReceive('executeScheduledClose');
        $this->app->instance(BotOrderExecutionService::class, $orders);
        (new BotScheduledActionExecutionService($orders))->execute($scheduled->id);
        $this->assertSame(BotScheduledAction::STATUS_SKIPPED, $scheduled->fresh()->status);
    }

    public function test_automatic_flat_reconciliation_must_resume_existing_order_without_resubmitting_close(): void
    {
        [, $bot, $targets] = $this->makeMultiBot(2);
        $first = $this->openPosition($bot, $targets[0]);
        $second = $this->openPosition($bot, $targets[1]);
        $scheduled = $this->triggeredClose($bot, $targets, [$first, $second]);
        $scheduled->update([
            'target_scope' => 'selected',
            'execution_result' => ['target_results' => [
                (string) $targets[0]->id => ['status' => 'success', 'terminal' => true],
                (string) $targets[1]->id => ['status' => 'pending', 'terminal' => false],
            ]],
        ]);
        // Simulate the same premature position-flat fallback seen on Bitget.
        $second->forceFill([
            'close_source' => 'exchange_auto_closed',
            'close_status' => BotPosition::CLOSE_STATUS_SYNCED,
            'pnl' => 0,
            'price_exit' => null,
        ])->save();
        $orders = Mockery::mock(BotOrderExecutionService::class);
        $orders->shouldNotReceive('executeScheduledClose');
        $orders->shouldNotReceive('placeMarketOrder');
        $orders->shouldReceive('recoverScheduledClose')->once()->with(
            Mockery::on(fn (Bot $context) => $context->executionTargetId() === $targets[1]->id),
            $second->id, $scheduled->id
        )->andReturn(['status' => 'success', 'message' => 'Original exchange CLOSE recovered.']);
        $this->app->instance(BotOrderExecutionService::class, $orders);
        $result = (new BotScheduledActionExecutionService($orders))->execute($scheduled->id);
        $this->assertSame('success', $result['status']);
        $this->assertSame('success', data_get($result, 'target_results.' . $targets[1]->id . '.status'));
        $this->assertSame(BotScheduledAction::STATUS_EXECUTED, $scheduled->fresh()->status);
    }

    public function test_unresolved_original_close_does_not_mark_target_ignored_or_resubmit(): void
    {
        [, $bot, $targets] = $this->makeMultiBot(1);
        $position = $this->openPosition($bot, $targets[0]);
        $scheduled = $this->triggeredClose($bot, $targets, [$position]);
        $position->update(['close_status' => BotPosition::CLOSE_STATUS_PENDING_SYNC]);
        $orders = Mockery::mock(BotOrderExecutionService::class);
        $orders->shouldNotReceive('executeScheduledClose');
        $orders->shouldReceive('recoverScheduledClose')->once()->andReturn([
            'status' => 'pending', 'message' => 'Waiting for original CLOSE fill.',
        ]);
        $this->app->instance(BotOrderExecutionService::class, $orders);
        $result = (new BotScheduledActionExecutionService($orders))->execute($scheduled->id);
        $this->assertSame('pending', $result['status']);
        $this->assertSame(BotScheduledAction::STATUS_PENDING, $scheduled->fresh()->status);
        $this->assertSame('pending', data_get($scheduled->fresh()->execution_result, 'target_results.' . $targets[0]->id . '.status'));
    }

    private function makeMultiBot(int $count): array
    {
        $exchange = $this->createExchange([
            'name' => 'Binance Futures', 'driver' => Exchange::DRIVER_BINANCE_FUTURES,
            'vendor' => Exchange::VENDOR_BINANCE, 'market_type' => Exchange::MARKET_TYPE_FUTURES,
        ]);
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser(['timezone' => 'UTC']);
        $first = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $first);
        $targets = collect();
        for ($i = 0; $i < $count; $i++) {
            $account = $i === 0 ? $first : $this->createExchangeApiKey($user, $exchange, ['name' => 'Account ' . $i]);
            $targets->push(BotExecutionTarget::create([
                'bot_id' => $bot->id, 'exchange_api_key_id' => $account->id,
                'enabled' => true, 'investment_type' => 'Fixed',
                'order_size' => 1000, 'leverage' => 10,
            ]));
        }
        return [$user, $bot, $targets];
    }

    private function openPosition(Bot $bot, BotExecutionTarget $target): BotPosition
    {
        return BotPosition::create([
            'bot_id' => $bot->id, 'bot_execution_target_id' => $target->id,
            'side' => 'buy', 'type' => 'long', 'price_entry' => 50000,
            'contracts' => 0.01, 'pnl' => 0,
        ]);
    }

    private function triggeredClose(Bot $bot, $targets, array $positions): BotScheduledAction
    {
        $bindings = [];
        foreach ($targets as $i => $target) $bindings[(string) $target->id] = $positions[$i]->id;
        return BotScheduledAction::create([
            'bot_id' => $bot->id, 'action' => 'close', 'trigger_type' => 'datetime',
            'status' => 'pending', 'triggered_at' => now(),
            'target_scope' => 'all', 'target_ids' => $targets->pluck('id')->all(),
            'target_position_bindings' => $bindings,
        ]);
    }
}
