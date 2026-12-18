<?php

namespace Tests\Feature\Assets;

use Tests\TestCase;

class MarketplacePerformanceTableInitializationTest extends TestCase
{
    public function test_marketplace_uses_existing_performance_tables_api(): void
    {
        $show = file_get_contents(
            resource_path('views/public-bots/show.blade.php')
        );

        $this->assertStringContainsString(
            "@vite('resources/js/bot-show.js')",
            $show
        );

        $this->assertStringContainsString(
            'Task 490 v3: initialize reused performance tables on Marketplace tabs.',
            $show
        );

        $this->assertStringContainsString(
            'window.PerformanceTables',
            $show
        );

        $this->assertStringContainsString(
            'tables.initFromDataAttributes()',
            $show
        );

        $this->assertStringContainsString(
            'tables.redrawAll()',
            $show
        );
    }

    public function test_initializer_runs_for_marketplace_and_nested_breakdown_tabs(): void
    {
        $show = file_get_contents(
            resource_path('views/public-bots/show.blade.php')
        );

        $this->assertStringContainsString(
            "document.getElementById('marketplace-breakdown-tab')",
            $show
        );

        $this->assertStringContainsString(
            "'#botBreakdownTabNav button[data-bs-toggle=\"tab\"]'",
            $show
        );

        $this->assertStringContainsString(
            "'shown.bs.tab'",
            $show
        );
    }

    public function test_shared_performance_partials_remain_reused_unchanged_by_marketplace_wrapper(): void
    {
        $marketplace = file_get_contents(
            resource_path('views/public-bots/partials/performance-tabs.blade.php')
        );

        $breakdown = file_get_contents(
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
        ] as $partial) {
            $this->assertStringContainsString(
                $partial,
                $breakdown
            );
        }
    }

    public function test_existing_performance_table_bundle_exports_reusable_initializer(): void
    {
        $bundleSource = file_get_contents(
            base_path('../assets/extra/js/performance-tables.js')
        );

        $this->assertStringContainsString(
            'PerformanceTables.initFromDataAttributes = initFromDataAttributes',
            $bundleSource
        );

        $this->assertStringContainsString(
            'window.PerformanceTables = PerformanceTables',
            $bundleSource
        );
    }

    public function test_shared_period_tables_display_latest_period_first_after_chronological_calculation(): void
    {
        $renderedRows = function (string $view, string $key, array $breakdown): array {
            $html = view($view, [
                'metrics' => [$key => $breakdown],
            ])->render();

            $this->assertSame(1, preg_match("/data-table-data='([^']+)'/", $html, $matches));

            return json_decode($matches[1], true, 512, JSON_THROW_ON_ERROR);
        };

        $monthlyRows = $renderedRows(
            'scripts.partials.performance.monthly-table',
            'monthly_breakdown',
            [
                ['month' => 'Jan 2025', 'trades' => 1, 'profit' => 10],
                ['month' => 'Aug 2026', 'trades' => 1, 'profit' => -2],
            ]
        );
        $yearlyRows = $renderedRows(
            'scripts.partials.performance.yearly-table',
            'yearly_breakdown',
            [
                ['year' => '2025', 'trades' => 1, 'profit' => 10],
                ['year' => '2026', 'trades' => 1, 'profit' => -2],
            ]
        );

        $this->assertSame('Aug 2026', $monthlyRows[0]['month']);
        $this->assertSame(8, $monthlyRows[0]['cumulative_pnl']);
        $this->assertSame(2026, $yearlyRows[0]['year']);
        $this->assertSame(8, $yearlyRows[0]['cumulative_pnl']);
    }

    public function test_monthly_and_yearly_dash_placeholders_follow_numeric_right_alignment(): void
    {
        $styles = file_get_contents(
            base_path('../assets/extra/css/performance-tables.css')
        );

        $this->assertStringContainsString(
            '#monthlyTable td.text-end .performance-placeholder',
            $styles
        );
        $this->assertStringContainsString(
            '#yearlyTable td.text-end .performance-placeholder',
            $styles
        );
        $this->assertStringContainsString('justify-content: flex-end;', $styles);
        $this->assertStringContainsString('text-align: right;', $styles);
    }
}
