<?php

namespace Tests\Unit\TradingBots;

use App\Models\Bot;
use App\Models\BotPosition;
use App\Services\Exchanges\ExchangeManager;
use App\Services\TradingBots\BotOrderExecutionService;
use App\Services\TradingBots\BotSlTpService;
use Mockery;
use Tests\TestCase;

class BotSlTpEvaluationSemanticsTest extends TestCase
{
    public function test_evaluate_without_fixed_usdt_hit_returns_false_without_creating_exchange_orders(): void
    {
        [$bot] = $this->botWithPosition(
            'buy',
            'long',
            [
                'take_profit_type' => 'fixed_usdt',
                'take_profit_value' => 100,
            ],
            0
        );

        $service = $this->serviceExpectingNoClose();

        $result = $service->evaluateSlTp(
            $bot
        );

        $this->assertFalse($result);
        $this->assertFalse($service->placedOrders);
    }

    public function test_price_evaluation_between_targets_returns_false_without_creating_exchange_orders(): void
    {
        [$bot] = $this->botWithPosition(
            'buy',
            'long',
            [
                'stop_loss_type' => 'percentage',
                'stop_loss_value' => 10,
                'take_profit_type' => 'percentage',
                'take_profit_value' => 20,
            ]
        );

        $service = $this->serviceExpectingNoClose();

        $result = $service->evaluateSlTpWithPrice(
            $bot,
            50000
        );

        $this->assertFalse($result);
        $this->assertFalse($service->placedOrders);
    }

    public function test_price_evaluation_returns_true_when_take_profit_actually_closes(): void
    {
        [$bot] = $this->botWithPosition(
            'buy',
            'long',
            [
                'take_profit_type' => 'percentage',
                'take_profit_value' => 20,
            ]
        );

        $service = $this->serviceExpectingClose(
            'take_profit'
        );

        $result = $service->evaluateSlTpWithPrice(
            $bot,
            60000
        );

        $this->assertTrue($result);
        $this->assertFalse($service->placedOrders);
    }

    public function test_price_evaluation_returns_true_when_stop_loss_actually_closes(): void
    {
        [$bot] = $this->botWithPosition(
            'sell',
            'short',
            [
                'stop_loss_type' => 'percentage',
                'stop_loss_value' => 10,
            ]
        );

        $service = $this->serviceExpectingClose(
            'stop_loss'
        );

        $result = $service->evaluateSlTpWithPrice(
            $bot,
            55000
        );

        $this->assertTrue($result);
        $this->assertFalse($service->placedOrders);
    }

    public function test_price_evaluation_does_not_confirm_close_for_pending_failed_or_ignored_results(): void
    {
        foreach ([
            'pending' => 'close_pending',
            'failed' => 'close_failed',
            'ignored' => 'close_ignored',
            'unexpected' => 'close_unknown',
        ] as $executionStatus => $expectedStatus) {
            [$bot] = $this->botWithPosition('buy', 'long', [
                'stop_loss_type' => 'percentage',
                'stop_loss_value' => 10,
            ]);
            $service = $this->serviceExpectingClose('stop_loss', $executionStatus);

            $this->assertFalse(
                $service->evaluateSlTpWithPrice($bot, 45000),
                'A ' . $executionStatus . ' CLOSE must not count as completed.'
            );
            $this->assertSame($expectedStatus, $service->lastCloseOutcome()['status']);
            $this->assertSame('stop_loss', $service->lastCloseOutcome()['close_reason']);
        }
    }

    public function test_fixed_usdt_close_requires_confirmed_success_too(): void
    {
        [$bot] = $this->botWithPosition('buy', 'long', [
            'take_profit_type' => 'fixed_usdt',
            'take_profit_value' => 100,
        ], 150);
        $service = $this->serviceExpectingClose('take_profit', 'pending');

        $this->assertFalse($service->evaluateSlTp($bot));
        $this->assertSame('close_pending', $service->lastCloseOutcome()['status']);
    }

    public function test_close_outcome_is_cleared_between_evaluations(): void
    {
        [$bot] = $this->botWithPosition('buy', 'long', [
            'take_profit_type' => 'percentage',
            'take_profit_value' => 20,
        ]);
        $service = $this->serviceExpectingClose('take_profit');

        $this->assertTrue($service->evaluateSlTpWithPrice($bot, 60000));
        $this->assertSame('close_completed', $service->lastCloseOutcome()['status']);
        $this->assertFalse($service->evaluateSlTpWithPrice($bot, 50000));
        $this->assertNull($service->lastCloseOutcome());
    }

    private function botWithPosition(
        string $side,
        string $type,
        array $settings,
        float $pnl = 0
    ): array {
        $bot = new Bot();

        $bot->forceFill(
            array_merge(
                [
                    'is_child_bot' => false,
                    'sl_tp_active' => true,
                    'stop_loss_type' => null,
                    'stop_loss_value' => null,
                    'take_profit_type' => null,
                    'take_profit_value' => null,
                ],
                $settings
            )
        );

        $position = new BotPosition();

        $position->forceFill([
            'side' => $side,
            'type' => $type,
            'price_entry' => 50000,
            'contracts' => 1,
            'pnl' => $pnl,
        ]);

        $bot->setRelation(
            'activePosition',
            $position
        );

        return [
            $bot,
            $position,
        ];
    }

    private function serviceExpectingNoClose(): object
    {
        $execution = Mockery::mock(
            BotOrderExecutionService::class
        );

        $execution
            ->shouldNotReceive('execute');

        return $this->serviceWithExecution(
            $execution
        );
    }

    private function serviceExpectingClose(
        string $reason,
        string $executionStatus = 'success'
    ): object {
        $execution = Mockery::mock(
            BotOrderExecutionService::class
        );

        $execution
            ->shouldReceive('execute')
            ->once()
            ->withArgs(
                function (
                    $receivedBot,
                    $event
                ) use ($reason): bool {
                    return $receivedBot instanceof Bot
                        && ($event->action ?? null) === 'close'
                        && ($event->close_reason ?? null) === $reason;
                }
            )
            ->andReturn([
                'status' => $executionStatus,
            ]);

        return $this->serviceWithExecution(
            $execution
        );
    }

    private function serviceWithExecution(
        BotOrderExecutionService $execution
    ): object {
        $exchangeManager = Mockery::mock(
            ExchangeManager::class
        );

        return new class(
            $exchangeManager,
            $execution
        ) extends BotSlTpService {
            public bool $placedOrders = false;

            public function placeSlTpOrders(
                Bot $slTpConfig,
                BotPosition $position,
                ?Bot $targetBot = null
            ): void {
                $this->placedOrders = true;
            }
        };
    }
}