<?php

namespace Tests\Feature\Assets;

use Tests\TestCase;

class MarketplaceCopiersThemeTest extends TestCase
{
    public function test_copiers_empty_state_uses_the_accessible_card_layout(): void
    {
        $partial = file_get_contents(
            resource_path('views/public-bots/partials/copiers-list.blade.php')
        );

        foreach ([
            'class="public-copiers-empty"',
            'role="status"',
            'class="public-copiers-empty-icon"',
            '<h4>No active copiers</h4>',
            'This bot does not currently have any active copiers.',
        ] as $fragment) {
            $this->assertStringContainsString($fragment, $partial);
        }
    }

    public function test_copiers_tab_has_explicit_dark_and_light_theme_tokens(): void
    {
        $css = file_get_contents(
            public_path('assets/extra/css/public-bots.css')
        );

        foreach ([
            '/* Marketplace Copiers theme v2 */',
            '#marketplace-copiers-pane {',
            'html[data-theme="light"] #marketplace-copiers-pane',
            '--marketplace-copier-heading:',
            '--marketplace-copier-muted:',
            '--marketplace-copier-surface:',
            '#marketplace-copiers-pane .public-bot-tab-heading > span',
            '#marketplace-copiers-pane .public-copiers-table thead th',
            '#marketplace-copiers-pane .public-copiers-empty',
            '/* Marketplace Copiers Positions-style empty state v1 */',
            '#marketplace-copiers-pane .public-copiers-empty h4',
        ] as $fragment) {
            $this->assertStringContainsString($fragment, $css);
        }
    }
}