<?php

namespace Tests\Feature\Assets;

use Tests\TestCase;

class BotPositionsInlineNavigationContractTest extends TestCase
{
    public function test_position_filters_use_capture_phase_inline_navigation_even_with_stale_vite_bundle(): void
    {
        $view = file_get_contents(resource_path('views/user/bots/show.blade.php'));
        $navigation = file_get_contents(resource_path('views/user/bots/partials/positions-inline-navigation.blade.php'));
        $explorer = file_get_contents(resource_path('views/user/bots/partials/position-explorer.blade.php'));

        $this->assertStringContainsString("@include('user.bots.partials.positions-inline-navigation')", $view);
        $this->assertStringContainsString("@vite('resources/js/bot-show.js')", $view);
        $this->assertStringContainsString("document.addEventListener('click'", $navigation);
        $this->assertStringContainsString('}, true);', $navigation);
        $this->assertStringContainsString('event.preventDefault();', $navigation);
        $this->assertStringContainsString('event.stopPropagation();', $navigation);
        $this->assertStringContainsString("'X-PSLab-Positions': 'fragment'", $navigation);
        $this->assertStringContainsString('region.innerHTML = fragment.innerHTML', $navigation);
        $this->assertStringContainsString("document.dispatchEvent(new Event('bot:positions-updated'))", $navigation);
        $this->assertStringContainsString("window.addEventListener('popstate'", $navigation);
        $this->assertStringContainsString('data-bot-positions-fragment', $explorer);
        $this->assertStringContainsString('data-bot-positions-view="history"', $explorer);
    }
}
