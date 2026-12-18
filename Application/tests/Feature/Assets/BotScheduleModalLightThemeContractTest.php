<?php

namespace Tests\Feature\Assets;

use Tests\TestCase;

class BotScheduleModalLightThemeContractTest extends TestCase
{
    public function test_schedule_modal_light_mode_styles_are_scoped_and_readable(): void
    {
        $path = resource_path('views/user/bots/partials/scheduled-action-modal-styles.blade.php');
        $css = file_get_contents($path);
        $this->assertNotFalse($css);

        $lightPrefix = 'html[data-theme="light"] body.dash #botScheduleActionModal';
        $this->assertStringContainsString($lightPrefix, $css);

        foreach ([
            '.modal-footer',
            '.bot-schedule-intro',
            '.bot-schedule-step-number',
            '.bot-schedule-account-panel',
            '.bot-schedule-count',
            '.bot-schedule-target-item',
            '.bot-schedule-env.is-testnet',
            '.bot-schedule-env.is-live',
            '.bot-schedule-live-warning',
            '.bot-schedule-text-action',
            '.form-select',
            '.form-control',
            '.input-group-text',
            '.bot-subpanel',
            '.bot-scheduled-protection',
            '.bot-scheduled-preview',
            '.bot-scheduled-protection-preview',
        ] as $selector) {
            $this->assertStringContainsString($lightPrefix.' '.$selector, $css, $selector);
        }

        $this->assertStringContainsString('color-scheme: light;', $css);
        $this->assertStringContainsString('color: #5626a0;', $css); // Readable account count
        $this->assertStringContainsString('background: #ede5ff;', $css);
        $this->assertStringContainsString('border-color: #8554da !important;', $css); // Accessible focus state
    }

    public function test_light_mode_change_preserves_dark_mode_and_form_contract(): void
    {
        $css = file_get_contents(resource_path('views/user/bots/partials/scheduled-action-modal-styles.blade.php'));
        $view = file_get_contents(resource_path('views/user/bots/show.blade.php'));

        $this->assertStringContainsString('#botScheduleActionModal .modal-dialog', $css);
        $this->assertStringContainsString('#botScheduleActionModal .modal-footer', $css);
        $this->assertStringContainsString('@media (max-width: 575.98px)', $css);
        $this->assertStringContainsString('id="botScheduleActionForm"', $view);
        $this->assertStringContainsString('data-scheduled-target-choice', $view);
        $this->assertStringContainsString('data-scheduled-sl-tp-fields', $view);
        $this->assertStringContainsString('form="botScheduleActionForm"', $view);
    }
}
