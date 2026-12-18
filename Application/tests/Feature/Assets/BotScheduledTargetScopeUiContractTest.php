<?php

namespace Tests\Feature\Assets;

use Tests\TestCase;

class BotScheduledTargetScopeUiContractTest extends TestCase
{
    public function test_scheduled_action_modal_has_dynamic_target_selection_and_safe_binding_guidance(): void
    {
        $view = file_get_contents(resource_path('views/user/bots/show.blade.php'));
        $script = file_get_contents(base_path('../assets/extra/js/bot-show.js'));
        $partial = file_get_contents(resource_path('views/user/bots/partials/scheduled-action-list.blade.php'));
        foreach ([
            'data-scheduled-target-scope', 'name="target_scope"', 'name="target_ids[]"',
            '$executionTargets->where(', 'data-scheduled-target-choice', 'data-scheduled-scope-guidance',
            'data-scheduled-position-binding-note', 'target #{{ $scheduledTarget->id }}',
            'price triggers use this bot',
        ] as $marker) {
            $this->assertStringContainsString(strtolower($marker), strtolower($view), $marker);
        }
        foreach (['function syncScope()', 'scopeSelect?.setCustomValidity', 'checkbox.disabled = !selected',
            'data-scheduled-target-choice', 'scopeCheckboxes.filter'] as $marker) {
            $this->assertStringContainsString($marker, $script, $marker);
        }
        $this->assertStringContainsString('Execution accounts', $partial);
    }
}
