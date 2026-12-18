<?php

namespace Tests\Unit\TradingBots;

use App\Models\Bot;
use App\Models\BotExecutionTarget;
use App\Models\BotPosition;
use App\Services\Exchanges\Binance\Adapters\BinanceFuturesAdapter;
use App\Services\Exchanges\ExchangeManager;
use App\Services\TradingBots\BotSlTpService;
use Illuminate\Validation\ValidationException;
use Mockery;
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

    public function test_tracked_protection_cleanup_is_targeted_and_has_no_symbol_wide_fallback(): void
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
            'cancelProtectionOrders'
        );

        $fallback = strpos(
            $cancelMethod,
            "if (method_exists(\$adapter, 'cancelOpenOrders'))"
        );

        $this->assertNotFalse($guard);
        $this->assertFalse($fallback);

        $this->assertStringContainsString(
            '$position && $this->nativeProtectionState($position) !== []',
            $cancelMethod
        );
    }

    public function test_multi_target_disable_cleans_every_position_with_its_own_account(): void
    {
        [$bot, $accounts, $positions, $tracked] = $this->multiTargetProtectionFixture();
        $manager = Mockery::mock(ExchangeManager::class);

        foreach ($accounts as $index => $account) {
            $adapter = Mockery::mock(BinanceFuturesAdapter::class);
            $adapter->shouldReceive('supportsNativeProtectionOrders')->once()->andReturnTrue();
            $adapter->shouldReceive('cancelProtectionOrders')
                ->once()
                ->with(
                    Mockery::on(fn ($candidate): bool => (int) $candidate->id === (int) $account->id),
                    $tracked[$index]
                )
                ->andReturn(['ok' => true, 'status' => 'fulfilled']);
            $manager->shouldReceive('forAccount')
                ->once()
                ->with(Mockery::on(fn ($candidate): bool => (int) $candidate->id === (int) $account->id))
                ->andReturn($adapter);
        }

        (new BotSlTpService($manager))->updateConfiguration($bot, [
            'sl_tp_active' => false,
            'stop_loss_type' => null,
            'stop_loss_value' => null,
            'take_profit_type' => null,
            'take_profit_value' => null,
        ]);

        $this->assertFalse((bool) $bot->fresh()->sl_tp_active);
        $this->assertNull($positions[0]->fresh()->native_protection);
        $this->assertNull($positions[1]->fresh()->native_protection);
    }

    public function test_multi_target_disable_partial_cleanup_failure_keeps_configuration_enabled(): void
    {
        [$bot, $accounts, $positions, $tracked] = $this->multiTargetProtectionFixture();
        $manager = Mockery::mock(ExchangeManager::class);

        foreach ($accounts as $index => $account) {
            $adapter = Mockery::mock(BinanceFuturesAdapter::class);
            $adapter->shouldReceive('supportsNativeProtectionOrders')->once()->andReturnTrue();
            $adapter->shouldReceive('cancelProtectionOrders')
                ->once()
                ->with(
                    Mockery::on(fn ($candidate): bool => (int) $candidate->id === (int) $account->id),
                    $tracked[$index]
                )
                ->andReturn($index === 0
                    ? ['ok' => true, 'status' => 'fulfilled']
                    : ['ok' => false, 'status' => 'failed', 'message' => 'forced secondary failure']);
            $manager->shouldReceive('forAccount')
                ->once()
                ->with(Mockery::on(fn ($candidate): bool => (int) $candidate->id === (int) $account->id))
                ->andReturn($adapter);
        }

        try {
            (new BotSlTpService($manager))->updateConfiguration($bot, [
                'sl_tp_active' => false,
                'stop_loss_type' => null,
                'stop_loss_value' => null,
                'take_profit_type' => null,
                'take_profit_value' => null,
            ]);
            $this->fail('Partial cleanup failure did not block SL/TP disable.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('forced secondary failure', $exception->errors()['sl_tp_active'][0]);
        }

        $this->assertTrue((bool) $bot->fresh()->sl_tp_active);
        $this->assertNull($positions[0]->fresh()->native_protection);
        $this->assertSame($tracked[1], json_decode((string) $positions[1]->fresh()->native_protection, true));
    }

    private function multiTargetProtectionFixture(): array
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $accounts = collect([0, 1])->map(fn (int $index) => $this->createExchangeApiKey(
            $user,
            $exchange,
            ['name' => $index === 0 ? 'Primary' : 'Secondary']
        ));
        $bot = $this->createBot($user, $accounts[0], [
            'sl_tp_active' => true,
            'take_profit_type' => 'percentage',
            'take_profit_value' => 5,
        ]);
        $tracked = [];
        $positions = $accounts->map(function ($account, int $index) use ($bot, &$tracked): BotPosition {
            $target = BotExecutionTarget::query()->create([
                'bot_id' => $bot->id,
                'exchange_api_key_id' => $account->id,
                'order_size' => 1000,
                'leverage' => 10,
                'enabled' => true,
                'position_sync_state' => Bot::POSITION_SYNC_READY,
            ]);
            $position = BotPosition::query()->create([
                'bot_id' => $bot->id,
                'bot_execution_target_id' => $target->id,
                'side' => 'buy',
                'type' => 'long',
                'price_entry' => 50000,
                'contracts' => 0.02,
            ]);
            $ownerKey = 'pslp-' . substr(hash('sha256', $bot->id . ':' . $position->id), 0, 16);
            $tracked[$index] = [
                'provider' => 'binance_futures_algo',
                'owner_key' => $ownerKey,
                'generation' => 1,
                'stop_loss' => [
                    'algo_id' => 9000 + $index,
                    'client_algo_id' => $ownerKey . '-sl-1',
                ],
                'take_profit' => null,
            ];
            $position->setAttribute('native_protection', $tracked[$index]);
            $position->save();

            return $position;
        });

        return [$bot, $accounts->values(), $positions->values(), $tracked];
    }
}
