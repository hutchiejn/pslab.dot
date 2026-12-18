<?php

namespace Tests\Feature\Assets;

use Tests\TestCase;

class MarketplacePositionsLightModeTextTest extends TestCase
{
    public function test_positions_table_has_explicit_light_mode_text_contrast(): void
    {
        foreach ($this->marketplaceCssCopies() as $css) {
            $this->assertStringContainsString(
                '/* Marketplace Positions: explicit light-mode cell contrast */',
                $css
            );

            $this->assertStringContainsString(
                'html[data-theme="light"] .marketplace-detail-page .public-bot-data-table tbody td',
                $css
            );

            $this->assertStringContainsString(
                'html[data-theme="light"] .marketplace-detail-page .public-bot-data-table tbody td:first-child',
                $css
            );

            $this->assertStringContainsString(
                'color: var(--ui-text, #1f2937) !important;',
                $css
            );

            $this->assertStringContainsString(
                'html[data-theme="light"] .marketplace-detail-page .public-bot-data-table tbody td small',
                $css
            );

            $this->assertStringContainsString(
                'color: var(--ui-text-secondary, #667085) !important;',
                $css
            );
        }
    }

    public function test_positions_light_mode_preserves_semantic_colors(): void
    {
        foreach ($this->marketplaceCssCopies() as $css) {
            $this->assertStringContainsString(
                'tbody td.is-profit',
                $css
            );

            $this->assertStringContainsString(
                'tbody td.is-loss',
                $css
            );

            $this->assertStringContainsString(
                '.public-bot-direction.is-long',
                $css
            );

            $this->assertStringContainsString(
                '.public-bot-direction.is-short',
                $css
            );
        }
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