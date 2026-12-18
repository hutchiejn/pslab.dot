<?php

namespace Tests\Feature\Assets;

use Tests\TestCase;

class MarketplaceDescriptionPrimaryTextLightThemeTest extends TestCase
{
    public function test_description_is_shown_in_overview_but_not_repeated_in_the_header(): void
    {
        $showView = file_get_contents(
            resource_path('views/public-bots/show.blade.php')
        );
        $overviewView = file_get_contents(
            resource_path('views/public-bots/partials/performance-tabs.blade.php')
        );

        $this->assertStringNotContainsString(
            'marketplace-detail-description',
            $showView
        );
        $this->assertStringContainsString(
            '$overviewDescription',
            $overviewView
        );
    }

    public function test_overview_description_uses_marketplace_primary_light_text_rule(): void
    {
        foreach ([
            base_path('../assets/extra/css/public-bots.css'),
            public_path('assets/extra/css/public-bots.css'),
        ] as $path) {
            $css = file_get_contents($path);

            $this->assertStringContainsString(
                'Rich description: use the same normal text tone as Marketplace light mode.',
                $css
            );

            $this->assertStringContainsString(
                'color: var(--marketplace-light-text) !important;',
                $css
            );

            $this->assertStringNotContainsString(
                'MARKETPLACE_DESCRIPTION_TEXT_PARITY_LIGHT_V1',
                $css
            );
        }
    }

    public function test_overview_markup_still_uses_description_section_and_item_single_paragraph(): void
    {
        $view = file_get_contents(
            resource_path('views/public-bots/partials/performance-tabs.blade.php')
        );

        $this->assertStringContainsString(
            '<div class="description-section">',
            $view
        );

        $this->assertStringContainsString(
            '<div class="item-single-paragraph">',
            $view
        );
    }
}
