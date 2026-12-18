<?php

namespace Tests\Unit\TradingBots;

use App\Models\Bot;
use App\Services\Exchanges\ExchangeManager;
use App\Services\TradingBots\BotSlTpService;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

class BotSlTpDisableNativeProtectionCleanupTest extends TestCase
{
    use UsesMinimalTradingBotSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bootMinimalTradingBotSchema();
    }

    public function test_disabling_configuration_runs_cleanup_before_persistence(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');

        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey(
            $user,
            $exchange
        );

        $bot = $this->createBot(
            $user,
            $account,
            [
                'symbol' => 'BTCUSDT',
                'sl_tp_active' => true,
                'take_profit_type' => 'percentage',
                'take_profit_value' => 11,
            ]
        );

        $service = new class(
            app(ExchangeManager::class)
        ) extends BotSlTpService {
            public int $cleanupCalls = 0;

            public function retryTrackedProtectionCleanup(
                Bot $bot
            ): array {
                $this->cleanupCalls++;

                return [
                    'ok' => true,
                    'status' => 'fulfilled',
                    'message' => 'cleanup ok',
                ];
            }
        };

        $service->updateConfiguration(
            $bot,
            [
                'sl_tp_active' => false,
                'stop_loss_type' => null,
                'stop_loss_value' => null,
                'take_profit_type' => 'percentage',
                'take_profit_value' => 11,
            ]
        );

        $fresh = $bot->fresh();

        $this->assertSame(
            1,
            $service->cleanupCalls
        );

        $this->assertFalse(
            (bool) $fresh->sl_tp_active
        );

        // Disabled master toggle may retain the user's configured values.
        $this->assertSame(
            'percentage',
            $fresh->take_profit_type
        );

        $this->assertSame(
            11.0,
            (float) $fresh->take_profit_value
        );
    }

    public function test_cleanup_failure_does_not_persist_disabled_state(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');

        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey(
            $user,
            $exchange
        );

        $bot = $this->createBot(
            $user,
            $account,
            [
                'symbol' => 'BTCUSDT',
                'sl_tp_active' => true,
                'take_profit_type' => 'percentage',
                'take_profit_value' => 11,
            ]
        );

        $service = new class(
            app(ExchangeManager::class)
        ) extends BotSlTpService {
            public function retryTrackedProtectionCleanup(
                Bot $bot
            ): array {
                return [
                    'ok' => false,
                    'status' => 'failed',
                    'message' => 'forced cleanup failure',
                ];
            }
        };

        try {
            $service->updateConfiguration(
                $bot,
                [
                    'sl_tp_active' => false,
                    'stop_loss_type' => null,
                    'stop_loss_value' => null,
                    'take_profit_type' => 'percentage',
                    'take_profit_value' => 11,
                ]
            );

            $this->fail(
                'Expected cleanup failure to block SL/TP disable.'
            );
        } catch (ValidationException $exception) {
            $this->assertSame(
                'forced cleanup failure',
                $exception->errors()['sl_tp_active'][0] ?? null
            );
        }

        $this->assertTrue(
            (bool) $bot->fresh()->sl_tp_active
        );
    }

    public function test_tracked_protection_guard_precedes_symbol_wide_fallback(): void
    {
        $source = str_replace(
            "\r\n",
            "\n",
            file_get_contents(
                app_path(
                    'Services/TradingBots/BotSlTpService.php'
                )
            )
        );

        $cancelStart = strpos(
            $source,
            'public function cancelSlTpOrders'
        );

        $retryStart = strpos(
            $source,
            'public function retryTrackedProtectionCleanup'
        );

        $this->assertNotFalse($cancelStart);
        $this->assertNotFalse($retryStart);

        $cancelMethod = substr(
            $source,
            $cancelStart,
            $retryStart - $cancelStart
        );

        $guard = strpos(
            $cancelMethod,
            'PHASE8_TRACKED_CANCEL_NO_SYMBOL_FALLBACK_V3'
        );

        $fallback = strpos(
            $cancelMethod,
            "if (method_exists(\$adapter, 'cancelOpenOrders'))"
        );

        $this->assertNotFalse($guard);
        $this->assertNotFalse($fallback);
        $this->assertLessThan($fallback, $guard);

        $this->assertStringContainsString(
            '$position && $this->nativeProtectionState($position) !== []',
            $cancelMethod
        );
    }
}