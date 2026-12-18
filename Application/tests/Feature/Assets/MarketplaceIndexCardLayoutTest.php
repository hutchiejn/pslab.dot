<?php

namespace Tests\Feature\Assets;

use Tests\TestCase;

class MarketplaceIndexCardLayoutTest extends TestCase
{
    public function test_marketplace_index_cards_use_compact_script_card_hook(): void
    {
        $index = file_get_contents(
            resource_path('views/public-bots/index.blade.php')
        );

        $this->assertStringContainsString(
            'trading-strategy-card public-bot-script-card marketplace-strategy-card',
            $index
        );

        $this->assertStringContainsString(
            'class="strategy-chart-preview"',
            $index
        );

        $this->assertStringContainsString(
            'class="strategy-info"',
            $index
        );

        $this->assertStringContainsString(
            'class="performance-metrics"',
            $index
        );

        $this->assertStringContainsString(
            'class="strategy-actions mt-auto"',
            $index
        );
    }

    public function test_marketplace_preview_height_cannot_consume_the_whole_card(): void
    {
        foreach ($this->marketplaceCssCopies() as $css) {
            $this->assertStringContainsString(
                '/* Marketplace index: compact /scripts card adapter */',
                $css
            );

            $this->assertStringContainsString(
                '.marketplace-index-section .public-bot-script-card .strategy-chart-preview',
                $css
            );

            $this->assertStringContainsString(
                'flex: 0 0 160px;',
                $css
            );

            $this->assertStringContainsString(
                'height: 160px !important;',
                $css
            );

            $this->assertStringContainsString(
                'max-height: 160px !important;',
                $css
            );

            $this->assertStringContainsString(
                '.marketplace-index-section .public-bot-script-card .strategy-info',
                $css
            );

            $this->assertStringContainsString(
                'flex: 1 1 auto;',
                $css
            );
        }
    }

    public function test_marketplace_card_content_remains_compact_and_visible(): void
    {
        foreach ($this->marketplaceCssCopies() as $css) {
            $this->assertStringContainsString(
                '.marketplace-index-section .public-bot-script-card .performance-metrics .metric-card',
                $css
            );

            $this->assertStringContainsString(
                '.marketplace-index-section .public-bot-script-card .strategy-actions',
                $css
            );

            $this->assertStringContainsString(
                'margin-top: auto !important;',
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