<?php

namespace Tests\Feature\Assets;

use Tests\TestCase;

class BotScheduledPositionEligibilityContractTest extends TestCase
{
    public function test_modal_and_execution_paths_enforce_position_eligibility(): void
    {
        $view = file_get_contents(resource_path('views/user/bots/show.blade.php'));
        $js = file_get_contents(base_path('../assets/extra/js/bot-show.js'));
        $source = file_get_contents(app_path('Services/TradingBots/BotScheduledActionService.php'));
        $execution = file_get_contents(app_path('Services/TradingBots/BotScheduledActionTargetExecutionService.php'));
        $trigger = file_get_contents(app_path('Services/TradingBots/BotScheduledActionTriggerService.php'));
        foreach (['data-scheduled-close-eligible', 'scheduledAccountEligibility', 'data-scheduled-can-open'] as $marker) {
            $this->assertStringContainsString($marker, $view);
        }
        foreach (['function eligibleAccountBoxes()', 'filterAccountRows()', 'canScheduleOpen', 'submitButton.disabled'] as $marker) {
            $this->assertStringContainsString($marker, $js);
        }
        $this->assertStringContainsString('BotScheduledActionEligibilityService::class', $source);
        $this->assertStringContainsString('BotScheduledActionEligibilityService::class', $execution);
        $this->assertStringNotContainsString('if (!isset($bindings[$key])', $trigger);
    }
}
