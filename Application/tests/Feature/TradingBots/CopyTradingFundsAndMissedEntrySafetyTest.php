<?php

namespace Tests\Feature\TradingBots;

use App\Jobs\ExecuteChildBotAction;
use App\Models\BotExecutionTarget;
use App\Models\BotHistory;
use App\Models\BotPosition;
use App\Models\BotScaleInExecution;
use App\Services\TradingBots\BotCopyTradeExecutionService;
use App\Services\TradingBots\BotOrderExecutionService;
use App\Services\TradingBots\CopyTradingExecutionOutcomePolicy;
use Mockery;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

class CopyTradingFundsAndMissedEntrySafetyTest extends TestCase
{
    use UsesMinimalTradingBotSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootMinimalTradingBotSchema();
    }

    public function test_funds_errors_are_terminal_skips_without_replaying_after_topup(): void
    {
        $policy = new CopyTradingExecutionOutcomePolicy();
        foreach (['Insufficient USDT balance for BTCUSDT', 'Insufficient available margin', 'Exchange code -2019', 'Bybit 110007'] as $reason) {
            $result = $policy->forCopyAction('open', ['status' => 'failed', 'message' => $reason]);
            $this->assertSame('skipped_insufficient_balance', $result['status']);
            $this->assertSame('insufficient_balance', $result['error_code']);
            $this->assertStringContainsString('will not replay', $result['message']);
            $this->assertStringNotContainsString($reason, $result['message']);
        }
        $this->assertSame('failed', $policy->forCopyAction('open', ['status' => 'failed', 'message' => 'Exchange is offline'])['status']);
        $this->assertSame('failed', $policy->forCopyAction('close', ['status' => 'failed', 'message' => 'Insufficient margin'])['status']);
    }

    public function test_partial_multi_account_outcome_reports_target_coverage(): void
    {
        $policy = new CopyTradingExecutionOutcomePolicy();
        $result = $policy->forCopyAction('open', [
            'status' => 'success',
            'completion_status' => 'partial',
            'target_results' => [
                ['bot_execution_target_id' => 51, 'status' => 'success'],
                ['bot_execution_target_id' => 52, 'status' => 'failed', 'message' => 'insufficient margin'],
                ['bot_execution_target_id' => 53, 'status' => 'success'],
            ],
        ]);
        $this->assertSame('partial', $result['completion_status']);
        $this->assertSame(2, $result['successful_target_count']);
        $this->assertSame(1, $result['unsuccessful_target_count']);
        $this->assertSame('skipped_insufficient_balance', $result['target_results'][1]['status']);
    }

    public function test_failed_copy_entry_records_safe_child_parent_history(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $masterUser = $this->createSubscribedUser();
        $copyUser = $this->createSubscribedUser();
        $master = $this->createBot($masterUser, $this->createExchangeApiKey($masterUser, $exchange));
        $child = $this->createBot($copyUser, $this->createExchangeApiKey($copyUser, $exchange), [
            'parent_bot_id' => $master->id,
            'is_child_bot' => true,
        ]);
        $fake = Mockery::mock(BotCopyTradeExecutionService::class);
        $fake->shouldReceive('executeForChild')->once()->andReturn([
            'status' => 'skipped_insufficient_balance',
            'error_code' => 'insufficient_balance',
            'message' => 'Secret api_key=hidden',
        ]);

        (new ExecuteChildBotAction($child->id, 'open', ['symbol' => 'BTCUSDT']))->handle($fake);

        $childHistory = BotHistory::where('bot_id', $child->id)->where('name', 'copy_open_skipped_insufficient_balance')->sole();
        $parentHistory = BotHistory::where('bot_id', $master->id)->where('name', 'copy_child_open_skipped_insufficient_balance')->sole();
        $this->assertStringContainsString('insufficient balance or margin', $childHistory->description);
        $this->assertStringNotContainsString('api_key', $childHistory->description . $parentHistory->description);
        $this->assertTrue($child->fresh()->isActive());
    }

    public function test_copied_symbol_mismatch_rejects_before_order_submission(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $child = $this->createBot($user, $account, ['is_child_bot' => true]);
        $execution = Mockery::mock(BotOrderExecutionService::class);
        $execution->shouldNotReceive('execute');
        $this->app->instance(BotOrderExecutionService::class, $execution);

        $result = app(BotCopyTradeExecutionService::class)->executeForChild($child, 'open', [
            'symbol' => 'SOLUSDT', 'position_type' => 'long',
        ]);
        $this->assertSame('ignored', $result['status']);
        $this->assertStringContainsString('symbol', $result['message']);
    }

    public function test_flat_multi_account_copier_does_not_open_after_missed_entry_on_scale_in(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $user->subscription->plan->update(['multi_exchange_enabled' => true, 'max_exchanges_per_bot' => 2]);
        $accountOne = $this->createExchangeApiKey($user, $exchange);
        $accountTwo = $this->createExchangeApiKey($user, $exchange, ['name' => 'Second']);
        $child = $this->createBot($user, $accountOne, ['is_child_bot' => true]);
        foreach ([$accountOne, $accountTwo] as $account) {
            BotExecutionTarget::create([
                'bot_id' => $child->id,
                'exchange_api_key_id' => $account->id,
                'investment_type' => 'Fixed',
                'order_size' => 1000,
                'leverage' => 10,
                'compounding_percentage' => 0,
                'enabled' => true,
                'position_sync_state' => \App\Models\Bot::POSITION_SYNC_READY,
            ]);
        }

        // No adapter should be invoked: the account missed the original OPEN.
        $result = app(BotOrderExecutionService::class)->execute($child->fresh(['exchangeApiKey']), (object) [
            'action' => 'scale_in',
            'side' => 'buy',
            'position_type' => 'long',
            'propagation' => true,
            'scale_in_execution_key' => 'parent-previous-open-was-missed',
        ]);

        $this->assertSame('ignored', $result['status']);
        $this->assertCount(2, $result['target_results']);
        $this->assertSame(['ignored', 'ignored'], array_column($result['target_results'], 'status'));
        $this->assertSame(['missed_entry_no_position', 'missed_entry_no_position'], array_column($result['target_results'], 'error_code'));
        $this->assertSame(0, BotPosition::where('bot_id', $child->id)->count());
    }
    public function test_real_parent_scale_in_is_propagated_as_scale_in_even_from_open_webhook(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $parent = $this->createBot($user, $account);
        $position = BotPosition::create([
            'bot_id' => $parent->id,
            'type' => 'long',
            'side' => 'buy',
            'price_entry' => 100,
            'contracts' => 1,
        ]);
        BotScaleInExecution::create([
            'bot_id' => $parent->id,
            'bot_position_id' => $position->id,
            'execution_key' => 'scale:parent-actually-filled',
            'client_order_id' => 'scale-client-one',
            'source' => 'bot_signal',
            'position_type' => 'long',
            'status' => BotScaleInExecution::STATUS_FILLED,
            'requested_margin' => 10,
            'contracts_before' => 1,
            'entry_price_before' => 100,
            'request_payload' => [
                'applied_scale_in_position_ratio' => 0.2,
                'applied_scale_in_margin_ratio' => 0.2,
            ],
        ]);

        $copy = Mockery::mock(BotCopyTradeExecutionService::class);
        $copy->shouldReceive('propagateToChildren')->once()
            ->with(Mockery::on(fn ($bot) => $bot->is($parent)), 'scale_in', Mockery::on(
                fn ($context) => $context['symbol'] === 'BTCUSDT'
                    && $context['scale_in_position_ratio'] === 0.2
            ));
        $service = new BotOrderExecutionService(
            app(\App\Services\Exchanges\ExchangeManager::class),
            app(\App\Services\TradingBots\BotSettingsService::class),
            null, null, null, null, $copy
        );
        $method = new \ReflectionMethod(BotOrderExecutionService::class, 'propagateLogicalActionOnce');
        $method->invoke($service, $parent, (object) ['action' => 'open', 'position_type' => 'long'], [
            ['status' => 'success', 'execution_key' => 'scale:parent-actually-filled', 'position_type' => 'long'],
        ]);

        $this->assertNotNull(BotScaleInExecution::where('execution_key', 'scale:parent-actually-filled')->firstOrFail()->copy_dispatched_at);
    }

}
