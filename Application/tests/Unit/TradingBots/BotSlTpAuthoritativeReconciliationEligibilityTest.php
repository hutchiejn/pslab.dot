<?php

namespace Tests\Unit\TradingBots;

use App\Jobs\ProcessSymbolBotsJob;
use App\Models\Bot;
use App\Models\BotPosition;
use App\Services\TradingBots\BotMarketPriceService;
use App\Services\TradingBots\BotOrderExecutionService;
use App\Services\TradingBots\BotSlTpService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Bus;
use Mockery;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

class BotSlTpAuthoritativeReconciliationEligibilityTest extends TestCase
{
    use UsesMinimalTradingBotSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bootMinimalTradingBotSchema();
    }

    public function test_queue_includes_open_parent_bot_even_when_sl_tp_is_disabled(): void
    {
        [$bot] = $this->openParentBotWithoutSlTp();

        Bus::fake();

        $priceService = Mockery::mock(BotMarketPriceService::class);
        $priceService->shouldReceive('identityKey')
            ->once()
            ->with(Mockery::on(
                fn (Bot $candidate): bool => (int) $candidate->id === (int) $bot->id
            ))
            ->andReturn('binance_futures|BTCUSDT');

        $priceService->shouldReceive('identityForBot')
            ->once()
            ->with(Mockery::on(
                fn (Bot $candidate): bool => (int) $candidate->id === (int) $bot->id
            ))
            ->andReturn([
                'exchange' => 'binance_futures',
                'symbol' => 'BTCUSDT',
            ]);

        $this->app->instance(BotMarketPriceService::class, $priceService);

        $exitCode = Artisan::call('bots:queue-sl-tp');

        $this->assertSame(0, $exitCode);
        $this->assertStringContainsString(
            'Dispatched 1 market jobs for 1 eligible bots.',
            Artisan::output()
        );

        Bus::assertDispatched(
            ProcessSymbolBotsJob::class,
            function (ProcessSymbolBotsJob $job) use ($bot): bool {
                return $job->exchange === 'binance_futures'
                    && $job->symbol === 'BTCUSDT'
                    && $job->botIds === [(int) $bot->id];
            }
        );
    }

    public function test_market_job_reconciles_disabled_sl_tp_bot_before_skipping_evaluation(): void
    {
        [$bot, $position] = $this->openParentBotWithoutSlTp();

        $orderExecution = Mockery::mock(BotOrderExecutionService::class);
        $orderExecution->shouldReceive('reconcileAuthoritativeOpenPosition')
            ->once()
            ->with(Mockery::on(
                fn (Bot $candidate): bool => (int) $candidate->id === (int) $bot->id
            ), (int) $position->id)
            ->andReturn(['status' => 'open']);

        $slTp = Mockery::mock(BotSlTpService::class);
        $slTp->shouldReceive('hasEffectiveConfiguration')
            ->once()
            ->with(
                Mockery::on(
                    fn (Bot $candidate): bool => (int) $candidate->id === (int) $bot->id
                ),
                Mockery::on(
                    fn (BotPosition $candidate): bool => (int) $candidate->id === (int) $position->id
                )
            )
            ->andReturn(false);

        $slTp->shouldNotReceive('evaluateSlTpWithPrice');

        $priceService = Mockery::mock(BotMarketPriceService::class);
        $priceService->shouldNotReceive('cachedPriceForBot');

        $job = new ProcessSymbolBotsJob(
            'binance_futures',
            'BTCUSDT',
            [(int) $bot->id]
        );

        $job->handle(
            $slTp,
            $priceService,
            $orderExecution
        );

        $this->assertTrue(true);
    }

    public function test_market_job_reconciles_fixed_usdt_position_before_price_evaluation(): void
    {
        [$bot, $position] = $this->openParentBotWithoutSlTp();
        $bot->update([
            'sl_tp_active' => true,
            'take_profit_type' => 'fixed_usdt',
            'take_profit_value' => 100,
        ]);

        $orderExecution = Mockery::mock(BotOrderExecutionService::class);
        $orderExecution->shouldReceive('reconcileAuthoritativeOpenPosition')
            ->once()
            ->ordered()
            ->with(Mockery::on(
                fn (Bot $candidate): bool => (int) $candidate->id === (int) $bot->id
            ), (int) $position->id)
            ->andReturn(['status' => 'open']);

        $slTp = Mockery::mock(BotSlTpService::class);
        $slTp->shouldReceive('hasEffectiveConfiguration')
            ->once()
            ->ordered()
            ->andReturn(true);
        $slTp->shouldReceive('evaluateSlTpWithPrice')
            ->once()
            ->ordered()
            ->with(Mockery::type(Bot::class), 55000.0)
            ->andReturn(false);

        $priceService = Mockery::mock(BotMarketPriceService::class);
        $priceService->shouldReceive('cachedPriceForBot')
            ->once()
            ->ordered()
            ->andReturn(55000.0);

        (new ProcessSymbolBotsJob('binance_futures', 'BTCUSDT', [(int) $bot->id]))
            ->handle($slTp, $priceService, $orderExecution);

        $this->assertTrue(true);
    }

    public function test_market_job_stops_fixed_usdt_evaluation_after_flat_reconciliation(): void
    {
        [$bot, $position] = $this->openParentBotWithoutSlTp();
        $bot->update([
            'sl_tp_active' => true,
            'stop_loss_type' => 'fixed_usdt',
            'stop_loss_value' => 100,
        ]);

        $orderExecution = Mockery::mock(BotOrderExecutionService::class);
        $orderExecution->shouldReceive('reconcileAuthoritativeOpenPosition')
            ->once()
            ->with(Mockery::type(Bot::class), (int) $position->id)
            ->andReturn(['status' => 'reconciled_closed']);

        $slTp = Mockery::mock(BotSlTpService::class);
        $slTp->shouldNotReceive('hasEffectiveConfiguration');
        $slTp->shouldNotReceive('evaluateSlTpWithPrice');

        $priceService = Mockery::mock(BotMarketPriceService::class);
        $priceService->shouldNotReceive('cachedPriceForBot');

        (new ProcessSymbolBotsJob('binance_futures', 'BTCUSDT', [(int) $bot->id]))
            ->handle($slTp, $priceService, $orderExecution);

        $this->assertTrue(true);
    }

    public function test_direct_evaluator_reconciles_disabled_sl_tp_bot_before_skipping_evaluation(): void
    {
        [$bot, $position] = $this->openParentBotWithoutSlTp();

        $orderExecution = Mockery::mock(BotOrderExecutionService::class);
        $orderExecution->shouldReceive('reconcileAuthoritativeOpenPosition')
            ->once()
            ->with(Mockery::on(
                fn (Bot $candidate): bool => (int) $candidate->id === (int) $bot->id
            ), (int) $position->id)
            ->andReturn(['status' => 'open']);

        $slTp = Mockery::mock(BotSlTpService::class);
        $slTp->shouldReceive('hasEffectiveConfiguration')
            ->once()
            ->with(
                Mockery::on(
                    fn (Bot $candidate): bool => (int) $candidate->id === (int) $bot->id
                ),
                Mockery::on(
                    fn (BotPosition $candidate): bool => (int) $candidate->id === (int) $position->id
                )
            )
            ->andReturn(false);

        $slTp->shouldNotReceive('evaluateSlTp');

        $this->app->instance(
            BotOrderExecutionService::class,
            $orderExecution
        );

        $this->app->instance(
            BotSlTpService::class,
            $slTp
        );

        $exitCode = Artisan::call('bots:evaluate-sl-tp');

        $this->assertSame(0, $exitCode);
        $this->assertStringContainsString(
            'Evaluated SL/TP for 1 parent bots. Triggered: 0.',
            Artisan::output()
        );
    }

    private function openParentBotWithoutSlTp(): array
    {
        $exchange = $this->createExchange([
            'name' => 'Binance Futures',
            'description' => 'Binance USD-M Futures',
        ]);

        $this->createSymbol($exchange, 'BTCUSDT');

        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);

        $bot = $this->createBot($user, $account, [
            'status' => true,
            'is_child_bot' => false,
            'symbol' => 'BTCUSDT',
            'bot_opened' => now(),
            'sl_tp_active' => false,
            'stop_loss_type' => null,
            'stop_loss_value' => null,
            'take_profit_type' => null,
            'take_profit_value' => null,
        ]);

        $position = BotPosition::query()->create([
            'bot_id' => $bot->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 50000,
            'price_exit' => null,
            'contracts' => 0.02,
            'pnl' => 0,
            'opening_data' => ['status' => 'open'],
            'closing_data' => null,
            'is_manual_close' => false,
            'close_source' => null,
        ]);

        return [$bot, $position];
    }
}
