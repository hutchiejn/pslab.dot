<?php

namespace Tests\Unit\TradingBots;

use App\Models\Bot;
use App\Models\BotPosition;
use App\Services\TradingBots\BotPositionProtectionViewService;
use App\Services\TradingBots\BotPositionSlTpDisplaySnapshotService;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

class BotPositionSlTpDisplaySnapshotServiceTest extends TestCase
{
    use UsesMinimalTradingBotSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootMinimalTradingBotSchema();
    }

    private function position(Bot $bot, array $extra = []): BotPosition
    {
        return BotPosition::query()->create(array_merge([
            'bot_id' => $bot->id, 'side' => 'buy', 'type' => 'long',
            'price_entry' => 2400, 'contracts' => 1, 'pnl' => 0,
            'opening_data' => ['exchange_order_id' => 'order-safe'],
        ], $extra));
    }

    public function test_bot_settings_are_saved_as_display_only_evidence_not_executable_override(): void
    {
        $bot = new Bot();
        $bot->forceFill(['sl_tp_active' => true, 'stop_loss_type' => 'percentage',
            'stop_loss_value' => 1, 'take_profit_type' => 'percentage', 'take_profit_value' => 2]);
        $service = app(BotPositionSlTpDisplaySnapshotService::class);
        $data = $service->forNewPosition($bot, ['exchange_order_id' => 'order-safe'], null);
        $this->assertSame('order-safe', $data['exchange_order_id']);
        $this->assertSame(1, $data[$service::ENTRY_LEVERAGE_KEY]);
        $this->assertSame('bot', $data[$service::OPENING_DATA_KEY]['source']);
        $this->assertSame(['type' => 'percentage', 'value' => 1.0],
            $data[$service::OPENING_DATA_KEY]['stop_loss']);
        $this->assertSame(['type' => 'percentage', 'value' => 2.0],
            $data[$service::OPENING_DATA_KEY]['take_profit']);
        $this->assertArrayNotHasKey($service::OPENING_DATA_KEY,
            $service->forNewPosition($bot, [], ['source' => 'scheduled_action']));
    }

    public function test_roi_snapshot_records_entry_leverage_and_preserves_new_type(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'leverage' => 10,
            'sl_tp_active' => true,
            'stop_loss_type' => 'roi_percentage',
            'stop_loss_value' => 10,
        ]);
        $service = app(BotPositionSlTpDisplaySnapshotService::class);
        $data = $service->forNewPosition($bot, [], null);
        $this->assertSame(10, $data[$service::ENTRY_LEVERAGE_KEY]);
        $this->assertSame('roi_percentage', $data[$service::OPENING_DATA_KEY]['stop_loss']['type']);
    }

    public function test_bot_settings_snapshot_is_shown_for_history_without_inheriting_current_config(): void
    {
        $bot = new Bot();
        $bot->forceFill(['id' => 11, 'sl_tp_active' => false, 'stop_loss_type' => null]);
        $position = new BotPosition();
        $position->forceFill([
            'bot_id' => 11, 'side' => 'buy', 'type' => 'long',
            'price_entry' => 2400, 'contracts' => 1, 'price_exit' => 2410,
            'sl_tp_config' => null,
            'opening_data' => [BotPositionSlTpDisplaySnapshotService::OPENING_DATA_KEY => [
                'source' => 'bot',
                'stop_loss' => ['type' => 'percentage', 'value' => 1],
                'take_profit' => ['type' => 'percentage', 'value' => 2],
                'recorded_at' => '2026-10-23T01:00:00+00:00',
            ]],
        ]);
        $view = app(BotPositionProtectionViewService::class)->forPosition($bot, $position);
        $this->assertSame('configured', $view['status']);
        $this->assertSame('Bot settings recorded while position was open', $view['source']);
        $this->assertSame('1% market price', $view['stop_loss']['label']);
        $this->assertSame('2% market price', $view['take_profit']['label']);
        $this->assertEqualsWithDelta(2376, $view['stop_loss']['trigger_price'], 0.0000001);
        $this->assertEqualsWithDelta(2448, $view['take_profit']['trigger_price'], 0.0000001);
        $this->assertNull($position->sl_tp_config);

        $position->opening_data = [];
        $missing = app(BotPositionProtectionViewService::class)->forPosition($bot, $position);
        $this->assertSame('not_recorded', $missing['status']);
    }

    public function test_configuration_save_captures_existing_open_position_without_freezing_bot_updates(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, ['sl_tp_active' => false]);
        $position = $this->position($bot);
        $slTp = app(\App\Services\TradingBots\BotSlTpService::class);

        $first = ['sl_tp_active' => true, 'stop_loss_type' => 'percentage',
            'stop_loss_value' => 1, 'take_profit_type' => null, 'take_profit_value' => null];
        $this->assertTrue($slTp->updateConfiguration($bot, $first));
        $this->assertSame(1.0, (float) data_get($position->fresh()->opening_data,
            BotPositionSlTpDisplaySnapshotService::OPENING_DATA_KEY . '.stop_loss.value'));
        $this->assertNull($position->fresh()->sl_tp_config);

        $second = array_replace($first, ['stop_loss_value' => 2]);
        $this->assertTrue($slTp->updateConfiguration($bot, $second));
        $refreshed = $position->fresh();
        $this->assertSame(2.0, (float) data_get($refreshed->opening_data,
            BotPositionSlTpDisplaySnapshotService::OPENING_DATA_KEY . '.stop_loss.value'));
        $this->assertSame(2.0, (float) $slTp->resolveEffectiveConfiguration($bot, $refreshed)['stop_loss_value']);
        $this->assertNull($refreshed->sl_tp_config);
    }

    public function test_saved_bot_changes_touch_only_open_inheriting_positions(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, ['sl_tp_active' => true,
            'stop_loss_type' => 'percentage', 'stop_loss_value' => 1]);
        $open = $this->position($bot);
        $scheduled = $this->position($bot, ['sl_tp_config' => [
            'source' => 'scheduled_action', 'stop_loss' => ['type' => 'percentage', 'value' => 3],
        ]]);
        $closed = $this->position($bot, ['price_exit' => 2405]);
        $service = app(BotPositionSlTpDisplaySnapshotService::class);
        $service->recordBotSettingsChange($bot);

        $record = $open->fresh();
        $this->assertSame('bot', data_get($record->opening_data, $service::OPENING_DATA_KEY . '.source'));
        $this->assertNull($record->sl_tp_config);
        $this->assertNull(data_get($scheduled->fresh()->opening_data, $service::OPENING_DATA_KEY));
        $this->assertNull(data_get($closed->fresh()->opening_data, $service::OPENING_DATA_KEY));

        $bot->forceFill(['sl_tp_active' => false]);
        $service->recordBotSettingsChange($bot);
        $disabled = $open->fresh();
        $this->assertNotNull(data_get($disabled->opening_data, $service::OPENING_DATA_KEY . '.disabled_at'));
        $this->assertNull($disabled->sl_tp_config);
        $this->assertSame('not_configured',
            app(BotPositionProtectionViewService::class)->forPosition($bot, $disabled)['status']);
    }
}
