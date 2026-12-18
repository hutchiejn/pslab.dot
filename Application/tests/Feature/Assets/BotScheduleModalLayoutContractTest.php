<?php

namespace Tests\Feature\Assets;

use Tests\TestCase;

class BotScheduleModalLayoutContractTest extends TestCase
{
    public function test_schedule_modal_remains_scoped_accessible_and_multi_target_compatible(): void
    {
        $view = file_get_contents(resource_path('views/user/bots/show.blade.php'));
        $styles = file_get_contents(resource_path('views/user/bots/partials/scheduled-action-modal-styles.blade.php'));
        $script = file_get_contents(base_path('../assets/extra/js/bot-show.js'));

        foreach ([
            'id="botScheduleActionForm"', 'data-ajax-submit', 'bot-schedule-step',
            'data-scheduled-target-scope', 'data-scheduled-target-choice', 'name="target_ids[]"',
            'data-scheduled-account-search', 'data-scheduled-select-all', 'data-scheduled-clear-all',
            'data-scheduled-footer-scope', 'form="botScheduleActionForm"',
            'data-scheduled-live-warning', 'data-scheduled-position-binding-note',
            'data-scheduled-preview-text', 'data-scheduled-sl-tp-section',
            'data-scheduled-percentage', 'data-scheduled-target-price', 'data-scheduled-datetime',
            'data-scheduled-timezone-label', 'data-processing-submit',
            "@foreach (\$executionTargets->where('enabled', true)",
        ] as $marker) {
            $this->assertStringContainsString($marker, $view, $marker);
        }
        $this->assertSame(3, substr_count($view, 'class="bot-schedule-step"'));
        $this->assertStringContainsString('#botScheduleActionModal .modal-footer', $styles);
        $this->assertStringContainsString('@media (max-width: 575.98px)', $styles);
        foreach (['function filterAccountRows()', 'function syncScope()', 'scopeSelect?.setCustomValidity',
            'scopeCheckboxes.filter', 'checkbox.disabled = !selected', 'data-scheduled-target-live',
            'filterAccountRows', 'footerScope.textContent'] as $marker) {
            $this->assertStringContainsString($marker, $script, $marker);
        }
    }
}
