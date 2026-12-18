<?php

namespace Tests\Unit\TradingBots;

use App\Models\Bot;
use App\Models\BotExecutionTarget;
use App\Models\BotPosition;
use App\Services\Exchanges\ExchangeManager;
use App\Services\TradingBots\BotSlTpService;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

class BotSlTpDirectionalSafetyTest extends TestCase
{
    use UsesMinimalTradingBotSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootMinimalTradingBotSchema();
    }

    public function test_long_take_profit_triggers_on_price_rise(): void
    {
        $this->assertSame(
            'take_profit',
            $this->resolve(
                'buy',
                [
                    'take_profit_type' => 'percentage',
                    'take_profit_value' => 20,
                ],
                60000
            )
        );
    }

    public function test_long_stop_loss_triggers_on_price_fall(): void
    {
        $this->assertSame(
            'stop_loss',
            $this->resolve(
                'buy',
                [
                    'stop_loss_type' => 'percentage',
                    'stop_loss_value' => 10,
                ],
                45000
            )
        );
    }

    public function test_short_take_profit_triggers_on_price_fall(): void
    {
        $this->assertSame(
            'take_profit',
            $this->resolve(
                'sell',
                [
                    'take_profit_type' => 'percentage',
                    'take_profit_value' => 20,
                ],
                40000
            )
        );
    }

    public function test_short_stop_loss_triggers_on_price_rise(): void
    {
        $this->assertSame(
            'stop_loss',
            $this->resolve(
                'sell',
                [
                    'stop_loss_type' => 'percentage',
                    'stop_loss_value' => 10,
                ],
                55000
            )
        );
    }

    public function test_price_between_short_targets_does_not_trigger(): void
    {
        $this->assertNull(
            $this->resolve(
                'sell',
                [
                    'stop_loss_type' => 'percentage',
                    'stop_loss_value' => 10,
                    'take_profit_type' => 'percentage',
                    'take_profit_value' => 20,
                ],
                50000
            )
        );
    }

    public function test_long_fixed_usdt_take_profit_uses_correct_direction(): void
    {
        $this->assertSame(
            'take_profit',
            $this->resolve(
                'buy',
                [
                    'take_profit_type' => 'fixed_usdt',
                    'take_profit_value' => 5000,
                ],
                55000
            )
        );
    }

    public function test_short_fixed_usdt_take_profit_uses_correct_direction(): void
    {
        $this->assertSame(
            'take_profit',
            $this->resolve(
                'sell',
                [
                    'take_profit_type' => 'fixed_usdt',
                    'take_profit_value' => 5000,
                ],
                45000
            )
        );
    }

    public function test_invalid_long_target_prices_are_rejected(): void
    {
        [$bot, $position] = $this->fixture(
            'buy',
            []
        );

        $bot->setRelation(
            'activePosition',
            $position
        );

        try {
            $this->service()->validateConfiguration(
                $bot,
                [
                    'sl_tp_active' => true,
                    'stop_loss_type' => 'target_price',
                    'stop_loss_value' => 55000,
                    'take_profit_type' => 'target_price',
                    'take_profit_value' => 45000,
                ]
            );

            $this->fail(
                'Invalid Long target prices were accepted.'
            );
        } catch (ValidationException $exception) {
            $errors = $exception->errors();

            $this->assertArrayHasKey(
                'stop_loss_value',
                $errors
            );

            $this->assertArrayHasKey(
                'take_profit_value',
                $errors
            );
        }
    }

    public function test_invalid_short_target_prices_are_rejected(): void
    {
        [$bot, $position] = $this->fixture(
            'sell',
            []
        );

        $bot->setRelation(
            'activePosition',
            $position
        );

        try {
            $this->service()->validateConfiguration(
                $bot,
                [
                    'sl_tp_active' => true,
                    'stop_loss_type' => 'target_price',
                    'stop_loss_value' => 45000,
                    'take_profit_type' => 'target_price',
                    'take_profit_value' => 55000,
                ]
            );

            $this->fail(
                'Invalid Short target prices were accepted.'
            );
        } catch (ValidationException $exception) {
            $errors = $exception->errors();

            $this->assertArrayHasKey(
                'stop_loss_value',
                $errors
            );

            $this->assertArrayHasKey(
                'take_profit_value',
                $errors
            );
        }
    }

    public function test_enabled_sltp_requires_at_least_one_target(): void
    {
        [$bot] = $this->fixture(
            'buy',
            []
        );

        try {
            $this->service()->validateConfiguration(
                $bot,
                [
                    'sl_tp_active' => true,
                    'stop_loss_type' => null,
                    'stop_loss_value' => null,
                    'take_profit_type' => null,
                    'take_profit_value' => null,
                ]
            );

            $this->fail(
                'Enabled SL/TP without a target was accepted.'
            );
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey(
                'sl_tp_active',
                $exception->errors()
            );
        }
    }

    public function test_target_price_validation_checks_every_open_execution_target(): void
    {
        $bot = $this->storedMultiTargetFixture([50000, 55000]);
        $service = $this->service();

        $service->validateConfiguration($bot, [
            'sl_tp_active' => true,
            'take_profit_type' => 'target_price',
            'take_profit_value' => 60000,
        ]);

        try {
            $service->validateConfiguration($bot, [
                'sl_tp_active' => true,
                'take_profit_type' => 'target_price',
                'take_profit_value' => 52000,
            ]);
            $this->fail('A target price invalid for one open execution target was accepted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('take_profit_value', $exception->errors());
        }
    }

    public function test_percentage_that_can_produce_non_positive_trigger_is_rejected(): void
    {
        foreach ([
            ['buy', 'stop_loss', 100],
            ['buy', 'stop_loss', 101],
            ['sell', 'take_profit', 100],
            ['sell', 'take_profit', 101],
        ] as [$side, $prefix, $value]) {
            [$bot, $position] = $this->fixture($side, []);
            $bot->setRelation('activePosition', $position);

            try {
                $this->service()->validateConfiguration($bot, [
                    'sl_tp_active' => true,
                    $prefix . '_type' => 'percentage',
                    $prefix . '_value' => $value,
                ]);
                $this->fail("{$side} {$prefix} {$value}% was accepted.");
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey($prefix . '_value', $exception->errors());
            }
        }

        [$bot, $position] = $this->fixture('buy', []);
        $bot->setRelation('activePosition', $position);
        $this->service()->validateConfiguration($bot, [
            'sl_tp_active' => true,
            'stop_loss_type' => 'percentage',
            'stop_loss_value' => 5,
            'take_profit_type' => 'percentage',
            'take_profit_value' => 5,
        ]);
        $this->assertTrue(true);
    }

    public function test_runtime_rejects_stale_invalid_long_target_price(): void
    {
        [$bot, $position] = $this->fixture(
            'buy',
            [
                'take_profit_type' => 'target_price',
                'take_profit_value' => 45000,
            ]
        );

        $this->assertNull(
            $this->service()->tpForTest(
                $bot,
                $position
            )
        );
    }

    public function test_runtime_rejects_stale_invalid_short_target_price(): void
    {
        [$bot, $position] = $this->fixture(
            'sell',
            [
                'stop_loss_type' => 'target_price',
                'stop_loss_value' => 45000,
            ]
        );

        $this->assertNull(
            $this->service()->slForTest(
                $bot,
                $position
            )
        );
    }

    private function resolve(
        string $side,
        array $settings,
        float $currentPrice
    ): ?string {
        [$bot, $position] = $this->fixture(
            $side,
            $settings
        );

        return $this->service()->resolveForTest(
            $bot,
            $position,
            $currentPrice
        );
    }

    private function fixture(
        string $side,
        array $settings
    ): array {
        $bot = new Bot();

        $bot->forceFill(
            array_merge(
                [
                    'sl_tp_active' => true,
                    'stop_loss_type' => null,
                    'stop_loss_value' => null,
                    'take_profit_type' => null,
                    'take_profit_value' => null,
                ],
                $settings
            )
        );

        // Prevent an accidental database relationship query in tests
        // unless an active position is intentionally attached later.
        $bot->setRelation(
            'activePosition',
            null
        );

        $position = new BotPosition();

        $position->forceFill([
            'side' => $side,
            'type' => $side === 'sell'
                ? 'short'
                : 'long',
            'price_entry' => 50000,
            'contracts' => 1,
            'pnl' => 0,
        ]);

        return [
            $bot,
            $position,
        ];
    }

    private function storedMultiTargetFixture(array $entryPrices): Bot
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $primaryAccount = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $primaryAccount);

        foreach ($entryPrices as $index => $entryPrice) {
            $account = $index === 0
                ? $primaryAccount
                : $this->createExchangeApiKey($user, $exchange, ['name' => 'Target ' . ($index + 1)]);
            $target = BotExecutionTarget::query()->create([
                'bot_id' => $bot->id,
                'exchange_api_key_id' => $account->id,
                'order_size' => 1000,
                'leverage' => 10,
                'enabled' => true,
                'position_sync_state' => Bot::POSITION_SYNC_READY,
            ]);
            BotPosition::query()->create([
                'bot_id' => $bot->id,
                'bot_execution_target_id' => $target->id,
                'side' => 'buy',
                'type' => 'long',
                'price_entry' => $entryPrice,
                'contracts' => 0.02,
            ]);
        }

        return $bot;
    }

    private function service(): object
    {
        return new class(
            app(ExchangeManager::class)
        ) extends BotSlTpService {
            public function resolveForTest(
                Bot $bot,
                BotPosition $position,
                float $price
            ): ?string {
                return $this->resolvePriceCloseReason(
                    $bot,
                    $position,
                    $price
                );
            }

            public function slForTest(
                Bot $bot,
                BotPosition $position
            ): ?float {
                return $this->calculateSlTriggerPrice(
                    $bot,
                    $position
                );
            }

            public function tpForTest(
                Bot $bot,
                BotPosition $position
            ): ?float {
                return $this->calculateTpTriggerPrice(
                    $bot,
                    $position
                );
            }
        };
    }
}
