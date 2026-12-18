<?php

namespace Tests\Feature\Assets;

use Tests\TestCase;

class MarketplaceDetailThemeConsistencyTest extends TestCase
{
    public function test_marketplace_detail_cards_are_static_on_hover(): void
    {
        foreach ($this->marketplaceCssCopies() as $css) {
            $this->assertStringContainsString(
                '/* Marketplace detail: static cards + complete light mode */',
                $css
            );

            $this->assertStringContainsString(
                '.public-bot-detail .public-bot-panel:hover',
                $css
            );

            $this->assertStringContainsString(
                '.public-bot-detail .public-bot-related-card:hover',
                $css
            );

            $this->assertStringContainsString(
                'transform: none !important;',
                $css
            );

            $this->assertStringContainsString(
                '.public-bot-detail .performance-metrics .metric-card:hover',
                $css
            );
        }
    }

    public function test_marketplace_detail_has_explicit_light_theme_for_reused_bot_partials(): void
    {
        foreach ($this->marketplaceCssCopies() as $css) {
            $this->assertStringContainsString(
                'html[data-theme="light"] .public-bot-detail .bot-ui',
                $css
            );

            $this->assertStringContainsString(
                'html[data-theme="light"] .public-bot-detail .nav-tabs-purple .nav-link.active',
                $css
            );

            $this->assertStringContainsString(
                'html[data-theme="light"] .public-bot-detail .performance-metrics .alert-purple',
                $css
            );

            $this->assertStringContainsString(
                'html[data-theme="light"] .public-bot-detail .performance-metrics .metric-card',
                $css
            );

            $this->assertStringContainsString(
                'html[data-theme="light"] .public-bot-detail .public-bot-data-table',
                $css
            );

            $this->assertStringContainsString(
                '.dt-search input',
                $css
            );
        }
    }

    public function test_fix_is_scoped_to_marketplace_detail_and_does_not_disable_control_hover(): void
    {
        $source = file_get_contents(
            base_path('../assets/extra/css/public-bots.css')
        );

        $this->assertStringContainsString(
            '.public-bot-detail .public-bot-panel:hover',
            $source
        );

        $this->assertStringContainsString(
            '.public-bot-detail .nav-tabs-purple .nav-link:hover',
            $source
        );

        $this->assertStringNotContainsString(
            '.public-bot-btn:hover {' . PHP_EOL . '    transform: none',
            $source
        );
    }

    private function marketplaceCssCopies(): array
    {
        return [
            file_get_contents(
                base_path('../assets/extra/css/public-bots.css')
            ),
            file_get_contents(
                public_path('assets/extra/css/public-bots.css')
            ),
        ];
    }
}