<?php

namespace Tests\Unit\TradingBots;

use App\Jobs\EvaluateChildBotSlTp;
use App\Models\Bot;
use App\Models\BotExecutionTarget;
use App\Models\BotPosition;
use App\Services\Exchanges\ExchangeManager;
use App\Services\TradingBots\BotMarketPriceService;
use App\Services\TradingBots\BotOrderExecutionService;
use App\Services\TradingBots\BotSlTpService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Bus;
use Mockery;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

class BotChildSlTpAuthoritativeReconciliationTest extends TestCase
{
    use UsesMinimalTradingBotSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bootMinimalTradingBotSchema();
    }

    public function test_queue_schedules_open_child_when_sl_tp_is_disabled(): void
    {
        [, $child] = $this->openChildBotWithoutSlTp();

        Bus::fake();

        $exitCode = Artisan::call('bots:queue-sl-tp');

        $this->assertSame(0, $exitCode);
        $this->assertStringContainsString(
            'Dispatched 1 child reconciliation jobs.',
            Artisan::output()
        );
        Bus::assertDispatched(
            EvaluateChildBotSlTp::class,
            fn (EvaluateChildBotSlTp $job): bool => $job->botId === (int) $child->id
                && $job->connection === 'database'
                && $job->queue === 'bot-copy'
        );
    }

    public function test_child_job_reconciles_before_sl_tp_evaluation(): void
    {
        [$parent, $child, $position] = $this->openChildBotWithoutSlTp();

        $orderExecution = Mockery::mock(BotOrderExecutionService::class);
        $orderExecution->shouldReceive('reconcileAuthoritativeOpenPosition')
            ->once()
            ->ordered()
            ->with(Mockery::on(
                fn (Bot $candidate): bool => (int) $candidate->id === (int) $child->id
            ), (int) $position->id)
            ->andReturn(['status' => 'open']);

        $slTp = Mockery::mock(BotSlTpService::class);
        $slTp->shouldReceive('hasEffectiveConfiguration')
            ->once()
            ->ordered()
            ->with(
                Mockery::on(
                    fn (Bot $candidate): bool => (int) $candidate->id === (int) $parent->id
                ),
                Mockery::on(
                    fn (BotPosition $candidate): bool => (int) $candidate->id === (int) $position->id
                )
            )
            ->andReturn(true);
        $slTp->shouldReceive('evaluateSlTp')
            ->once()
            ->ordered()
            ->with(Mockery::on(
                fn (Bot $candidate): bool => (int) $candidate->id === (int) $child->id
            ))
            ->andReturn(false);

        (new EvaluateChildBotSlTp((int) $child->id))->handle($slTp, $orderExecution);

        $this->assertTrue(true);
    }

    public function test_child_fixed_usdt_reconciles_before_evaluation(): void
    {
        [$parent, $child, $position] = $this->openChildBotWithoutSlTp();
        $parent->update([
            'sl_tp_active' => true,
            'take_profit_type' => 'fixed_usdt',
            'take_profit_value' => 100,
        ]);

        $orderExecution = Mockery::mock(BotOrderExecutionService::class);
        $orderExecution->shouldReceive('reconcileAuthoritativeOpenPosition')
            ->once()
            ->ordered()
            ->with(Mockery::type(Bot::class), (int) $position->id)
            ->andReturn(['status' => 'open']);

        $slTp = Mockery::mock(BotSlTpService::class);
        $slTp->shouldReceive('hasEffectiveConfiguration')
            ->once()
            ->ordered()
            ->with(Mockery::on(
                fn (Bot $candidate): bool => (int) $candidate->id === (int) $parent->id
                    && $candidate->sl_tp_active
                    && $candidate->take_profit_type === 'fixed_usdt'
            ), Mockery::type(BotPosition::class))
            ->andReturn(true);
        $slTp->shouldReceive('evaluateSlTp')
            ->once()
            ->ordered()
            ->with(Mockery::type(Bot::class))
            ->andReturn(false);

        (new EvaluateChildBotSlTp((int) $child->id))->handle($slTp, $orderExecution);

        $this->assertTrue(true);
    }

    public function test_reconciled_child_stops_before_sl_tp_evaluation(): void
    {
        [, $child] = $this->openChildBotWithoutSlTp();

        $orderExecution = Mockery::mock(BotOrderExecutionService::class);
        $orderExecution->shouldReceive('reconcileAuthoritativeOpenPosition')
            ->once()
            ->with(Mockery::on(
                fn (Bot $candidate): bool => (int) $candidate->id === (int) $child->id
            ), Mockery::type('int'))
            ->andReturn(['status' => 'reconciled_closed']);

        $slTp = Mockery::mock(BotSlTpService::class);
        $slTp->shouldNotReceive('hasEffectiveConfiguration');
        $slTp->shouldNotReceive('evaluateSlTp');

        (new EvaluateChildBotSlTp((int) $child->id))->handle($slTp, $orderExecution);

        $this->assertTrue(true);
    }

    public function test_open_child_without_effective_configuration_stops_after_reconciliation(): void
    {
        [$parent, $child, $position] = $this->openChildBotWithoutSlTp();

        $orderExecution = Mockery::mock(BotOrderExecutionService::class);
        $orderExecution->shouldReceive('reconcileAuthoritativeOpenPosition')
            ->once()
            ->with(Mockery::on(
                fn (Bot $candidate): bool => (int) $candidate->id === (int) $child->id
            ), (int) $position->id)
            ->andReturn(['status' => 'open']);

        $slTp = Mockery::mock(BotSlTpService::class);
        $slTp->shouldReceive('hasEffectiveConfiguration')
            ->once()
            ->with(
                Mockery::on(
                    fn (Bot $candidate): bool => (int) $candidate->id === (int) $parent->id
                ),
                Mockery::on(
                    fn (BotPosition $candidate): bool => (int) $candidate->id === (int) $position->id
                )
            )
            ->andReturn(false);
        $slTp->shouldNotReceive('evaluateSlTp');

        (new EvaluateChildBotSlTp((int) $child->id))->handle($slTp, $orderExecution);

        $this->assertTrue(true);
    }

    public function test_child_percentage_take_profit_uses_cached_target_price_context(): void
    {
        $this->assertChildPriceTrigger([
            'take_profit_type' => 'percentage',
            'take_profit_value' => 10,
        ], 55000, 'take_profit');
    }

    public function test_child_target_price_stop_loss_uses_cached_target_price_context(): void
    {
        $this->assertChildPriceTrigger([
            'stop_loss_type' => 'target_price',
            'stop_loss_value' => 45000,
        ], 44000, 'stop_loss');
    }

    private function assertChildPriceTrigger(array $configuration, float $price, string $reason): void
    {
        [$parent, $child, $position] = $this->openChildBotWithoutSlTp();
        $parent->forceFill(array_merge(['sl_tp_active' => true], $configuration))->save();
        $target = BotExecutionTarget::query()->create([
            'bot_id' => $child->id,
            'exchange_api_key_id' => $child->exchange_api_key_id,
            'order_size' => 1000,
            'leverage' => 10,
            'enabled' => true,
            'position_sync_state' => Bot::POSITION_SYNC_READY,
        ]);
        $position->forceFill(['bot_execution_target_id' => $target->id])->save();

        $reconciliation = Mockery::mock(BotOrderExecutionService::class);
        $reconciliation->shouldReceive('reconcileAuthoritativeOpenPosition')
            ->once()
            ->with(
                Mockery::on(fn (Bot $candidate): bool => $candidate->executionTargetId() === (int) $target->id),
                (int) $position->id
            )
            ->andReturn(['status' => 'open']);
        $closeExecution = Mockery::mock(BotOrderExecutionService::class);
        $closeExecution->shouldReceive('execute')
            ->once()
            ->withArgs(fn (Bot $candidate, object $event): bool => $candidate->executionTargetId() === (int) $target->id
                && (int) $event->expected_position_id === (int) $position->id
                && $event->close_reason === $reason)
            ->andReturn(['status' => 'success']);
        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldNotReceive('forAccount');
        $manager->shouldNotReceive('driverForExchangeName');
        $priceService = Mockery::mock(BotMarketPriceService::class);
        $priceService->shouldReceive('cachedPriceForBot')
            ->once()
            ->with(Mockery::on(fn (Bot $candidate): bool => $candidate->executionTargetId() === (int) $target->id
                && (int) $candidate->exchange_api_key_id === (int) $child->exchange_api_key_id))
            ->andReturn($price);

        (new EvaluateChildBotSlTp((int) $child->id, (int) $target->id))->handle(
            new BotSlTpService($manager, $closeExecution),
            $reconciliation,
            $priceService
        );

        $this->assertNull($position->fresh()->close_source);
    }

    private function openChildBotWithoutSlTp(): array
    {
        $exchange = $this->createExchange([
            'name' => 'Binance Futures',
            'description' => 'Binance USD-M Futures',
        ]);

        $this->createSymbol($exchange, 'BTCUSDT');

        $parentUser = $this->createSubscribedUser();
        $parentAccount = $this->createExchangeApiKey($parentUser, $exchange);
        $parent = $this->createBot($parentUser, $parentAccount, [
            'status' => true,
            'is_child_bot' => false,
            'symbol' => 'BTCUSDT',
            'sl_tp_active' => false,
            'stop_loss_type' => null,
            'stop_loss_value' => null,
            'take_profit_type' => null,
            'take_profit_value' => null,
        ]);

        $childUser = $this->createSubscribedUser();
        $childAccount = $this->createExchangeApiKey($childUser, $exchange);
        $child = $this->createBot($childUser, $childAccount, [
            'status' => true,
            'is_child_bot' => true,
            'parent_bot_id' => $parent->id,
            'symbol' => 'BTCUSDT',
            'bot_opened' => now(),
            'sl_tp_active' => false,
        ]);

        $position = BotPosition::query()->create([
            'bot_id' => $child->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 50000,
            'price_exit' => null,
            'contracts' => 0.02,
            'pnl' => 0,
            'opening_data' => ['status' => 'open'],
            'closing_data' => null,
            'sl_tp_config' => null,
            'is_manual_close' => false,
            'close_source' => null,
        ]);

        return [$parent, $child, $position];
    }
}
