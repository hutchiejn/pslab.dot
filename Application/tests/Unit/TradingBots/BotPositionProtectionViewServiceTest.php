<?php

namespace Tests\Unit\TradingBots;

use App\Models\Bot;
use App\Models\BotPosition;
use App\Services\TradingBots\BotPositionProtectionViewService;
use Tests\TestCase;

class BotPositionProtectionViewServiceTest extends TestCase
{
    private function bot(array $settings = []): Bot
    {
        $bot = new Bot();
        $bot->forceFill(array_merge(['id' => 11, 'sl_tp_active' => false], $settings));
        return $bot;
    }

    private function position(array $settings = []): BotPosition
    {
        $position = new BotPosition();
        $position->forceFill(array_merge([
            'id' => 117, 'bot_id' => 11, 'bot_execution_target_id' => 18,
            'type' => 'long', 'price_entry' => '2455.99000000',
            'contracts' => '0.03200000', 'price_exit' => null,
            'close_source' => null, 'sl_tp_config' => null,
        ], $settings));
        return $position;
    }

    public function test_scheduled_long_stop_loss_is_rendered_without_claiming_live_monitoring(): void
    {
        $position = $this->position(['sl_tp_config' => [
            'source' => 'scheduled_action',
            'stop_loss' => ['type' => 'percentage', 'value' => 1],
            'take_profit' => null,
        ]]);
        $value = app(BotPositionProtectionViewService::class)->forPosition($this->bot(), $position);
        $this->assertSame('configured', $value['status']);
        $this->assertSame('Scheduled action', $value['source']);
        $this->assertSame('1% market price', $value['stop_loss']['label']);
        $this->assertEqualsWithDelta(2431.4301, $value['stop_loss']['trigger_price'], 0.00000001);
        $this->assertNull($value['take_profit']);
        $this->assertFalse($value['historical']);
    }

    public function test_short_position_supports_both_sl_and_tp_with_distinct_triggers(): void
    {
        $position = $this->position(['type' => 'short', 'sl_tp_config' => [
            'source' => 'scheduled_action',
            'stop_loss' => ['type' => 'percentage', 'value' => 2],
            'take_profit' => ['type' => 'percentage', 'value' => 3],
        ]]);
        $value = app(BotPositionProtectionViewService::class)->forPosition($this->bot(), $position);
        $this->assertSame('2% market price', $value['stop_loss']['label']);
        $this->assertSame('3% market price', $value['take_profit']['label']);
        $this->assertEqualsWithDelta(2505.1098, $value['stop_loss']['trigger_price'], 0.00000001);
        $this->assertEqualsWithDelta(2382.3103, $value['take_profit']['trigger_price'], 0.00000001);
    }

    public function test_open_position_can_inherit_current_bot_sl_settings(): void
    {
        $bot = $this->bot(['sl_tp_active' => true, 'stop_loss_type' => 'fixed_usdt',
            'stop_loss_value' => 2, 'take_profit_type' => null]);
        $value = app(BotPositionProtectionViewService::class)->forPosition($bot, $this->position());
        $this->assertSame('configured', $value['status']);
        $this->assertSame('Current bot settings', $value['source']);
        $this->assertSame('2 USDT', $value['stop_loss']['label']);
        $this->assertNull($value['take_profit']);
    }

    public function test_closed_position_without_snapshot_does_not_inherit_current_bot_settings(): void
    {
        $bot = $this->bot(['sl_tp_active' => true,
            'stop_loss_type' => 'percentage', 'stop_loss_value' => 1]);
        $value = app(BotPositionProtectionViewService::class)->forPosition($bot,
            $this->position(['price_exit' => '2440.00000000', 'close_source' => 'scheduled_action']));
        $this->assertSame('not_recorded', $value['status']);
        $this->assertTrue($value['historical']);
        $this->assertNull($value['stop_loss']);
    }

    public function test_works_for_unbounded_number_of_targets_and_rejects_invalid_legs(): void
    {
        $positions = [];
        for ($i = 1; $i <= 7; $i++) {
            $positions[] = $this->position(['id' => 120 + $i, 'bot_execution_target_id' => 200 + $i,
                'sl_tp_config' => ['source' => 'scheduled_action',
                    'stop_loss' => ['type' => 'percentage', 'value' => $i],
                    'take_profit' => ['type' => 'percentage', 'value' => 0]]]);
        }
        $result = app(BotPositionProtectionViewService::class)->forPositions($this->bot(), $positions);
        $this->assertCount(7, $result);
        $this->assertSame('7% market price', $result[127]['stop_loss']['label']);
        $this->assertNull($result[127]['take_profit']);
    }
}
