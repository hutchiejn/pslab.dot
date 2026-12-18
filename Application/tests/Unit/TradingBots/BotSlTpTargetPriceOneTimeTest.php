<?php

namespace Tests\Unit\TradingBots;

use App\Models\Bot;
use App\Models\BotExecutionTarget;
use App\Models\BotPosition;
use App\Services\Exchanges\ExchangeManager;
use App\Services\TradingBots\BotSlTpService;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

class BotSlTpTargetPriceOneTimeTest extends TestCase
{
    use UsesMinimalTradingBotSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bootMinimalTradingBotSchema();
    }

    public function test_target_price_take_profit_disarms_sltp_after_close(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);

        $bot = $this->createBot($user, $account, [
            'symbol' => 'BTCUSDT',
            'sl_tp_active' => true,
            'take_profit_type' => 'target_price',
            'take_profit_value' => 60000,
        ]);

        $service = new BotSlTpService(
            app(ExchangeManager::class)
        );

        $this->assertTrue(
            $service->disarmOneTimeTargetPrice(
                $bot,
                'take_profit'
            )
        );

        $this->assertFalse(
            (bool) $bot->fresh()->sl_tp_active
        );
    }

    public function test_percentage_take_profit_remains_enabled_after_close(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);

        $bot = $this->createBot($user, $account, [
            'symbol' => 'BTCUSDT',
            'sl_tp_active' => true,
            'take_profit_type' => 'percentage',
            'take_profit_value' => 10,
        ]);

        $service = new BotSlTpService(
            app(ExchangeManager::class)
        );

        $this->assertFalse(
            $service->disarmOneTimeTargetPrice(
                $bot,
                'take_profit'
            )
        );

        $this->assertTrue(
            (bool) $bot->fresh()->sl_tp_active
        );
    }

    public function test_primary_target_price_tp_snapshots_protection_for_secondary_open_target(): void
    {
        [$bot, $primary, $secondary, $primaryPosition, $secondaryPosition] = $this->multiTargetFixture([
            'take_profit_type' => 'target_price',
            'take_profit_value' => 60000,
        ]);
        $closedAt = now();
        $primaryPosition->forceFill(['close_source' => BotPosition::CLOSE_SOURCE_BOT_SIGNAL])->save();
        $primary->forceFill(['bot_opened' => null, 'bot_closed' => $closedAt])->save();
        $bot->forceFill(['bot_opened' => null, 'bot_closed' => $closedAt])->save();

        $service = new BotSlTpService(app(ExchangeManager::class));

        $this->assertTrue($service->disarmOneTimeTargetPrice($bot, 'take_profit', $primaryPosition));
        $this->assertFalse((bool) $bot->fresh()->sl_tp_active);
        $this->assertSame(BotPosition::CLOSE_SOURCE_BOT_SIGNAL, $primaryPosition->fresh()->close_source);
        $this->assertNull($secondaryPosition->fresh()->close_source);
        $this->assertTrue($service->hasEffectiveConfiguration($bot->fresh(), $secondaryPosition->fresh()));
        $this->assertSame('target_price', data_get($secondaryPosition->fresh()->sl_tp_config, 'take_profit.type'));
        $this->assertNull($primary->fresh()->bot_opened);
        $this->assertNotNull($bot->fresh()->bot_closed);
        $this->assertNull($secondary->fresh()->bot_closed);
    }

    public function test_secondary_target_price_sl_preserves_primary_position_and_snapshot(): void
    {
        [$bot, $primary, $secondary, $primaryPosition, $secondaryPosition] = $this->multiTargetFixture([
            'stop_loss_type' => 'target_price',
            'stop_loss_value' => 45000,
        ]);
        $primaryOpened = $bot->bot_opened;
        $secondaryPosition->forceFill(['close_source' => BotPosition::CLOSE_SOURCE_BOT_SIGNAL])->save();
        $secondary->forceFill(['bot_opened' => null, 'bot_closed' => now()])->save();

        $service = new BotSlTpService(app(ExchangeManager::class));

        $this->assertTrue($service->disarmOneTimeTargetPrice(
            $bot->forExecutionTarget($secondary),
            'stop_loss',
            $secondaryPosition
        ));
        $this->assertFalse((bool) $bot->fresh()->sl_tp_active);
        $this->assertNull($primaryPosition->fresh()->close_source);
        $this->assertSame(BotPosition::CLOSE_SOURCE_BOT_SIGNAL, $secondaryPosition->fresh()->close_source);
        $this->assertTrue($service->hasEffectiveConfiguration($bot->fresh(), $primaryPosition->fresh()));
        $this->assertSame('target_price', data_get($primaryPosition->fresh()->sl_tp_config, 'stop_loss.type'));
        $this->assertSame($primaryOpened->format('Y-m-d H:i:s'), $bot->fresh()->bot_opened->format('Y-m-d H:i:s'));
        $this->assertNull($bot->fresh()->bot_closed);
        $this->assertNotNull($secondary->fresh()->bot_closed);
    }

    public function test_order_execution_integrates_success_and_exchange_auto_close_disarm_paths(): void
    {
        $source = str_replace(
            "\r\n",
            "\n",
            file_get_contents(
                app_path('Services/TradingBots/BotOrderExecutionService.php')
            )
        );

        foreach ([
            '$this->slTpService->disarmOneTimeTargetPrice(',
            '$closeReason = $this->reconcileLocallyClosedPosition(',
            '): ?string {',
            '$fallbackSlTpBot = $bot->is_child_bot',
            '$bot->parentBot',
            '&& $this->slTpService->hasEffectiveConfiguration($fallbackSlTpBot, $newPosition)) {',
        ] as $fragment) {
            $this->assertStringContainsString(
                $fragment,
                $source
            );
        }
    }

    public function test_ui_and_save_response_explain_target_price_is_one_time(): void
    {
        $view = file_get_contents(
            resource_path('views/user/bots/show.blade.php')
        );
        $controller = file_get_contents(
            app_path('Http/Controllers/User/BotController.php')
        );

        $this->assertStringContainsString(
            'Target Price is one-time.',
            $view
        );

        $this->assertStringContainsString(
            'SL/TP turns off automatically',
            $view
        );

        foreach ([
            'id="botTargetPriceNoticeModal"',
            'data-sltp-target-price-context',
            "select.value !== 'target_price'",
            'targetPriceModal.show();',
            'I understand',
        ] as $fragment) {
            $this->assertStringContainsString($fragment, $view);
        }

        $this->assertStringContainsString(
            'Target Price is one-time:',
            $controller
        );

        $this->assertStringContainsString(
            '$usesOneTimeTargetPrice',
            $controller
        );
    }

    private function multiTargetFixture(array $configuration): array
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $primaryAccount = $this->createExchangeApiKey($user, $exchange);
        $secondaryAccount = $this->createExchangeApiKey($user, $exchange, ['name' => 'Secondary']);
        $openedAt = now()->subMinute();
        $bot = $this->createBot($user, $primaryAccount, array_merge([
            'symbol' => 'BTCUSDT',
            'sl_tp_active' => true,
            'bot_opened' => $openedAt,
        ], $configuration));
        $primary = BotExecutionTarget::query()->create([
            'bot_id' => $bot->id,
            'exchange_api_key_id' => $primaryAccount->id,
            'order_size' => 1000,
            'leverage' => 10,
            'enabled' => true,
            'bot_opened' => $openedAt,
            'position_sync_state' => Bot::POSITION_SYNC_READY,
        ]);
        $secondary = BotExecutionTarget::query()->create([
            'bot_id' => $bot->id,
            'exchange_api_key_id' => $secondaryAccount->id,
            'order_size' => 1000,
            'leverage' => 10,
            'enabled' => true,
            'bot_opened' => $openedAt,
            'position_sync_state' => Bot::POSITION_SYNC_READY,
        ]);
        $positions = collect([$primary, $secondary])->map(fn (BotExecutionTarget $target) => BotPosition::query()->create([
            'bot_id' => $bot->id,
            'bot_execution_target_id' => $target->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 50000,
            'contracts' => 0.02,
            'pnl' => 0,
        ]));

        return [$bot, $primary, $secondary, $positions->first(), $positions->last()];
    }
}
