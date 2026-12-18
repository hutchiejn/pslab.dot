<?php

namespace Tests\Feature\Assets;

use Tests\TestCase;

class MarketplacePerformanceTabsTest extends TestCase
{
    public function test_marketplace_keeps_the_three_task_490_tabs(): void
    {
        $partial = file_get_contents(
            resource_path('views/public-bots/partials/performance-tabs.blade.php')
        );

        foreach ([
            'marketplace-performance-tab',
            'marketplace-positions-tab',
            'marketplace-breakdown-tab',
            'Performance',
            'Positions',
            'Performance Breakdown',
        ] as $fragment) {
            $this->assertStringContainsString(
                $fragment,
                $partial
            );
        }
    }

    public function test_marketplace_performance_reuses_existing_bot_metric_partial(): void
    {
        $partial = file_get_contents(
            resource_path('views/public-bots/partials/performance-tabs.blade.php')
        );

        $this->assertStringContainsString(
            "user.bots.partials.extra-metrics",
            $partial
        );

        $this->assertStringContainsString(
            'bot-metric-grid',
            $partial
        );

        $this->assertStringContainsString(
            'Cumulative P&amp;L',
            $partial
        );

        $this->assertStringContainsString(
            'Win Rate',
            $partial
        );

        $this->assertStringContainsString(
            'Trades',
            $partial
        );
    }

    public function test_marketplace_breakdown_reuses_existing_bot_breakdown_partial(): void
    {
        $marketplace = file_get_contents(
            resource_path('views/public-bots/partials/performance-tabs.blade.php')
        );

        $botBreakdown = file_get_contents(
            resource_path('views/user/bots/partials/performance-breakdown.blade.php')
        );

        $this->assertStringContainsString(
            "user.bots.partials.performance-breakdown",
            $marketplace
        );

        foreach ([
            "scripts.partials.performance.peak-drawdown-table",
            "scripts.partials.performance.monthly-table",
            "scripts.partials.performance.yearly-table",
        ] as $sharedPartial) {
            $this->assertStringContainsString(
                $sharedPartial,
                $botBreakdown
            );
        }
    }

    public function test_marketplace_loads_existing_performance_table_bundle(): void
    {
        $show = file_get_contents(
            resource_path('views/public-bots/show.blade.php')
        );

        $botBundle = file_get_contents(
            base_path('resources/js/bot-show.js')
        );

        $this->assertStringContainsString(
            "@vite('resources/js/bot-show.js')",
            $show
        );

        $this->assertStringContainsString(
            "performance-tables.js",
            $botBundle
        );
    }

    public function test_marketplace_wrapper_does_not_reimplement_breakdown_tables(): void
    {
        $partial = file_get_contents(
            resource_path('views/public-bots/partials/performance-tabs.blade.php')
        );

        $this->assertStringNotContainsString(
            'id="marketplace-peak-pane"',
            $partial
        );

        $this->assertStringNotContainsString(
            'id="marketplace-monthly-pane"',
            $partial
        );

        $this->assertStringNotContainsString(
            'id="marketplace-yearly-pane"',
            $partial
        );

        $this->assertStringNotContainsString(
            '<th>Drawdown</th>',
            $partial
        );
    }
}