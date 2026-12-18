<?php

namespace Tests\Feature\Assets;

use Tests\TestCase;

class BotActivityDetailModalTest extends TestCase
{
    public function test_activity_modal_hides_missing_technical_payloads_instead_of_rendering_null(): void
    {
        $show = file_get_contents(resource_path('views/user/bots/show.blade.php'));
        $logs = file_get_contents(resource_path('views/user/bots/logs.blade.php'));
        $script = file_get_contents(base_path('../assets/extra/js/bot-show.js'));

        foreach ([$show, $logs] as $view) {
            $this->assertStringContainsString('id="payloadSection"', $view);
            $this->assertStringContainsString("data-json=\"{{ !is_null(\$detailContext['technical_data'] ?? null) ? json_encode(\$detailContext['technical_data']) : '' }}\"", $view);
        }

        $this->assertStringContainsString("hasPayload = data !== null;", $script);
        $this->assertStringContainsString("payloadSection.classList.toggle('d-none', !hasPayload && !showEmptyPayload);", $script);
        $this->assertStringContainsString("copyDetailsButton?.classList.toggle('d-none', !hasPayload);", $script);
    }
}
