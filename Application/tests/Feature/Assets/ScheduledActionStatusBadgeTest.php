<?php

namespace Tests\Feature\Assets;

use Tests\TestCase;

class ScheduledActionStatusBadgeTest extends TestCase
{
    public function test_cancelled_scheduled_actions_use_the_existing_danger_badge(): void
    {
        $view = file_get_contents(
            resource_path('views/user/bots/show.blade.php')
        );
        $css = file_get_contents(
            base_path('../assets/extra/css/extra.css')
        );

        $this->assertStringContainsString(
            "'cancelled' => 'bot-badge-error'",
            $view
        );
        $this->assertStringContainsString(
            "'skipped' => 'bot-badge-draft'",
            $view
        );
        $this->assertStringContainsString(
            '.bot-ui .bot-badge-error',
            $css
        );
        $this->assertStringContainsString(
            'background: var(--bot-danger-soft)',
            $css
        );
        $this->assertStringContainsString(
            'color: var(--bot-danger)',
            $css
        );
    }
}
