<?php

namespace Tests\Feature\Assets;

use Tests\TestCase;

class ScheduledOpenPositionSpecificSlTpUiTest extends TestCase
{
    public function test_scheduled_open_ui_exposes_percentage_only_position_protection(): void
    {
        $blade = file_get_contents(resource_path('views/user/bots/show.blade.php'));
        $list = file_get_contents(resource_path('views/user/bots/partials/scheduled-action-list.blade.php'));
        $js = file_get_contents(base_path('../assets/extra/js/bot-show.js'));
        $css = file_get_contents(base_path('../assets/extra/css/extra.css'));

        $this->assertStringContainsString('Add Stop-Loss / Take-Profit protection', $blade);
        $this->assertStringContainsString('bot-scheduled-form-grid', $blade);
        $this->assertStringContainsString('bot-scheduled-protection-summary', $blade);
        $this->assertStringContainsString('Protection preview', $blade);
        $this->assertStringContainsString('data-scheduled-sl-tp-preview', $blade);
        $this->assertStringContainsString('data-scheduled-percentage-guidance', $blade);
        $this->assertStringContainsString('name="stop_loss_percentage"', $blade);
        $this->assertStringContainsString('name="take_profit_percentage"', $blade);
        $this->assertStringContainsString('<option value="price_increase_percentage">From price now — increase by percentage</option>', $blade);
        $this->assertStringContainsString('<option value="price_decrease_percentage">From price now — decrease by percentage</option>', $blade);
        $this->assertStringContainsString('<option value="datetime">By date &amp; time</option>', $blade);
        $this->assertStringContainsString('<option value="target_price">Target price</option>', $blade);
        $this->assertStringNotContainsString('When the price rises by a percentage', $blade);
        $this->assertStringNotContainsString('When the price falls by a percentage', $blade);
        $this->assertStringNotContainsString('At a date and time', $blade);
        $this->assertStringNotContainsString('When the price reaches a target', $blade);
        $this->assertStringNotContainsString('scheduled_stop_loss_target_price', $blade);
        $this->assertStringNotContainsString('scheduled_take_profit_fixed_usdt', $blade);

        $this->assertStringContainsString('#botScheduleActionModal .bot-scheduled-protection-summary', $css);
        $this->assertStringContainsString('#botScheduleActionModal .bot-scheduled-protection-preview', $css);
        $this->assertStringContainsString('max-height: calc(100dvh - 32px)', $css);

        $this->assertStringContainsString('data-scheduled-sl-tp-section', $js);
        $this->assertStringContainsString("slTpSection?.classList.toggle('d-none', isCloseAction)", $js);
        $this->assertStringContainsString('function updateSlTpPreview()', $js);
        $this->assertStringContainsString('function percentageTriggerState()', $js);
        $this->assertStringContainsString('percentage.setCustomValidity', $js);
        $this->assertStringContainsString('percentage.disabled = !percentageTrigger', $js);
        $this->assertStringContainsString("targetPrice.disabled = trigger !== 'target_price'", $js);
        $this->assertStringContainsString("scheduledFor.disabled = trigger !== 'datetime'", $js);
        $this->assertStringContainsString('This is above the 1,000% limit.', $js);
        $this->assertStringContainsString('A price cannot fall by 100% or more.', $js);
        $this->assertStringContainsString('Final prices use the actual fill; a blank field stays off.', $js);
        $this->assertStringContainsString('SL ', $list);
        $this->assertStringContainsString('TP ', $list);
    }
}
