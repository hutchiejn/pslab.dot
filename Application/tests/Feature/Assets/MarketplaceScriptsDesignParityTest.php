<?php

namespace Tests\Feature\Assets;

use Tests\TestCase;

class MarketplaceScriptsDesignParityTest extends TestCase
{
    public function test_marketplace_index_uses_performance_first_strategy_cards(): void
    {
        $marketplace = file_get_contents(
            resource_path('views/public-bots/index.blade.php')
        );

        foreach ([
            'marketplace-bot-card',
            'marketplace-bot-media',
            'marketplace-bot-media-link',
            'marketplace-bot-identity',
            'marketplace-bot-title-row',
            'marketplace-bot-title-mark',
            'marketplace-bot-features',
            'marketplace-bot-feature-mark',
            'marketplace-bot-performance',
            'marketplace-bot-primary-metric',
            'marketplace-bot-metrics',
            'marketplace-bot-card-footer',
        ] as $marketplaceClass) {
            $this->assertStringContainsString($marketplaceClass, $marketplace);
        }

        $this->assertStringNotContainsString('marketplace-plan-card', $marketplace);
        $this->assertStringContainsString('getPreviewImageUrl()', $marketplace);
        $this->assertStringContainsString('loading="lazy"', $marketplace);
        $this->assertStringContainsString('Strategy preview', $marketplace);
        $this->assertStringContainsString('Marketplace listed', $marketplace);
        $this->assertStringContainsString('$bot->public_features', $marketplace);
        $this->assertStringContainsString('->take(3)', $marketplace);
        $this->assertStringContainsString('marketplace-bot-cta', $marketplace);

        foreach ([
            'marketplace-bot-card-header',
            'marketplace-bot-market',
            'marketplace-bot-status',
            'marketplace-bot-media-label',
            'Marketplace Strategy',
        ] as $removedImageOverlay) {
            $this->assertStringNotContainsString($removedImageOverlay, $marketplace);
        }
    }

    public function test_marketplace_index_cards_keep_public_and_locked_performance_states(): void
    {
        $marketplace = file_get_contents(
            resource_path('views/public-bots/index.blade.php')
        );

        foreach ([
            '$canViewMetrics',
            'All-time PnL',
            'Win rate',
            'Trades',
            'Copiers',
            'is-win-rate',
            'is-trades',
            'is-copiers',
            'Performance locked',
        ] as $cardClass) {
            $this->assertStringContainsString($cardClass, $marketplace);
        }

        foreach ([
            'marketplace-preview-icon',
            'marketplace-card-meta',
            'marketplace-card-summary',
            'marketplace-card-cta',
            'marketplace-plan-card',
        ] as $removedCardClass) {
            $this->assertStringNotContainsString($removedCardClass, $marketplace);
        }

        $this->assertStringContainsString("route('login')", $marketplace);
        $this->assertStringContainsString('View strategy', $marketplace);
    }

    public function test_marketplace_detail_reuses_scripts_detail_structure(): void
    {
        $marketplace = file_get_contents(
            resource_path('views/public-bots/show.blade.php')
        );

        $scripts = file_get_contents(
            resource_path('views/scripts/view.blade.php')
        );

        foreach ([
            'script-detail-section',
            'item-single-title',
            'card-v border p-4',
            'card-no-hover',
            'item-single-preview',
            'script-tabs-card',
            'sidebar-sticky',
            'script-info-list',
            'script-info-item',
            'script-action-btn',
        ] as $sharedClass) {
            $this->assertStringContainsString(
                $sharedClass,
                $marketplace
            );

            $this->assertStringContainsString(
                $sharedClass,
                $scripts
            );
        }
    }

    public function test_marketplace_preserves_marketplace_specific_behavior(): void
    {
        $index = file_get_contents(
            resource_path('views/public-bots/index.blade.php')
        );

        $show = file_get_contents(
            resource_path('views/public-bots/show.blade.php')
        );

        $this->assertStringContainsString(
            "route('public-bots.index')",
            $index
        );

        $this->assertStringContainsString(
            "route('public-bots.show'",
            $index
        );

        $this->assertStringContainsString(
            "route('public-bots.copy'",
            $show
        );

        $this->assertStringContainsString(
            "public-bots.partials.performance-tabs",
            $show
        );

        $this->assertStringContainsString(
            "@vite('resources/js/bot-show.js')",
            $show
        );

        // Ticket 003 must stay intact.
        $this->assertStringNotContainsString(
            '<dt>Order Size</dt>',
            $show
        );

        $this->assertStringNotContainsString(
            '$bot->order_size',
            $show
        );
    }

    public function test_marketplace_css_does_not_recreate_scripts_core_components(): void
    {
        foreach ([
            base_path('../assets/extra/css/public-bots.css'),
            public_path('assets/extra/css/public-bots.css'),
        ] as $path) {
            $css = file_get_contents($path);

            $this->assertStringContainsString(
                'Supplemental styles only.',
                $css
            );

            foreach ([
                'card-v',
                'trading-strategy-card',
                'script-detail-section',
                'nav-tabs-purple',
            ] as $coreComponent) {
                $this->assertDoesNotMatchRegularExpression(
                    '/^\.' . preg_quote($coreComponent, '/') . '\s*\{/m',
                    $css
                );
            }
        }
    }

    public function test_marketplace_cards_keep_the_compact_reference_proportions(): void
    {
        foreach ([
            base_path('../assets/extra/css/public-bots.css'),
            public_path('assets/extra/css/public-bots.css'),
        ] as $path) {
            $css = file_get_contents($path);

            $this->assertStringContainsString(
                'grid-template-columns: repeat(3, minmax(0, 360px));',
                $css
            );
            $this->assertStringContainsString('aspect-ratio: 16 / 7;', $css);
            $this->assertStringContainsString('border: 0;', $css);
            $this->assertStringContainsString('margin: 0;', $css);
            $this->assertStringContainsString('box-sizing: border-box;', $css);
            $this->assertStringContainsString('.marketplace-bot-features {', $css);
            $this->assertStringContainsString('grid-template-columns: 16px minmax(0, 1fr);', $css);
            $this->assertStringContainsString('--metric-accent: var(--ldp-good', $css);
            $this->assertStringContainsString('--metric-accent: var(--ldp-accent2', $css);
            $this->assertStringContainsString('--metric-accent: var(--bot-accent);', $css);
            $this->assertStringContainsString('background-image: none !important;', $css);
            $this->assertStringNotContainsString('linear-gradient', $css);
        }
    }
}
