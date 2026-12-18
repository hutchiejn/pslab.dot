<?php

namespace Tests\Feature\Assets;

use Tests\TestCase;

class BotScheduledActionSpotUiTest extends TestCase
{
    public function test_spot_schedule_modal_hides_direction_and_submits_long_invariant(): void
    {
        $view = file_get_contents(
            resource_path('views/user/bots/show.blade.php')
        );

        foreach ([
            'data-is-spot="{{ $isSpotBot ? \'1\' : \'0\' }}"',
            '<div class="{{ $isSpotBot ? \'col-12\' : \'col-md-6\' }}" data-scheduled-action-field>',
            '@if ($isSpotBot)',
            '<input id="botScheduledPositionType" name="position_type" type="hidden" value="long">',
            '@else',
            '<div class="col-md-6" data-scheduled-position-type>',
        ] as $fragment) {
            $this->assertStringContainsString($fragment, $view);
        }
    }

    public function test_schedule_modal_script_keeps_spot_action_full_width_without_direction_copy(): void
    {
        $script = file_get_contents(
            base_path('../assets/extra/js/bot-show.js')
        );

        foreach ([
            "const isSpot = form.getAttribute('data-is-spot') === '1';",
            'const hidesDirection = isSpot || isCloseAction;',
            "actionSection.classList.toggle('col-12', hidesDirection);",
            "positionType.required = !isSpot && action?.value === 'open';",
            "return 'Open position';",
        ] as $fragment) {
            $this->assertStringContainsString($fragment, $script);
        }
    }

    public function test_spot_scheduled_action_list_omits_the_internal_long_direction(): void
    {
        $list = file_get_contents(
            resource_path('views/user/bots/partials/scheduled-action-list.blade.php')
        );

        $this->assertStringContainsString(
            'if (!$isSpotBot && $scheduledAction->position_type)',
            $list
        );
        $this->assertStringContainsString(
            '$scheduledActionLabel .= \' \' . strtoupper((string) $scheduledAction->position_type);',
            $list
        );
    }
}
