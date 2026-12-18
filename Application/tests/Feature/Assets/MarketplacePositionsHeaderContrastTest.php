<?php

namespace Tests\Feature\Assets;

use Tests\TestCase;

class MarketplacePositionsHeaderContrastTest extends TestCase
{
    public function test_positions_heading_and_table_headers_have_explicit_dark_contrast(): void
    {
        foreach ([
            base_path('../assets/extra/css/public-bots.css'),
            public_path('assets/extra/css/public-bots.css'),
        ] as $path) {
            $css = file_get_contents($path);

            $this->assertStringContainsString(
                'Marketplace Positions header contrast fix',
                $css
            );

            foreach ([
                'html:not([data-theme="light"]) #marketplace-positions-pane .public-bot-tab-heading h3',
                'html:not([data-theme="light"]) #marketplace-positions-pane .public-bot-tab-heading p',
                'html:not([data-theme="light"]) #marketplace-positions-pane .public-bot-tab-heading > span',
                'html:not([data-theme="light"]) #marketplace-positions-pane .public-bot-data-table thead th',
                'color: #f8fafc !important;',
                'color: #b8b2c7 !important;',
                'color: #e9e5ff !important;',
                'color: #f1eef9 !important;',
            ] as $fragment) {
                $this->assertStringContainsString(
                    $fragment,
                    $css
                );
            }
        }
    }

    public function test_positions_heading_has_explicit_light_mode_contrast(): void
    {
        $css = file_get_contents(
            base_path('../assets/extra/css/public-bots.css')
        );

        foreach ([
            'html[data-theme="light"] #marketplace-positions-pane .public-bot-tab-heading h3',
            'html[data-theme="light"] #marketplace-positions-pane .public-bot-tab-heading p',
            'html[data-theme="light"] #marketplace-positions-pane .public-bot-tab-heading > span',
            'html[data-theme="light"] #marketplace-positions-pane .public-bot-data-table thead th',
        ] as $fragment) {
            $this->assertStringContainsString(
                $fragment,
                $css
            );
        }
    }

    public function test_positions_markup_still_uses_existing_heading_and_table_structure(): void
    {
        $view = file_get_contents(
            resource_path('views/public-bots/partials/performance-tabs.blade.php')
        );

        foreach ([
            'class="public-bot-tab-heading"',
            '<h3>Closed Positions</h3>',
            'id="marketplace-positions-pane"',
            'public-bot-data-table',
        ] as $fragment) {
            $this->assertStringContainsString(
                $fragment,
                $view
            );
        }
    }
}