<?php

namespace Tests\Feature\Assets;

use Tests\TestCase;

class MarketplacePositionsDataTableLayoutContrastTest extends TestCase
{
    public function test_positions_table_stays_full_width_and_balanced(): void
    {
        $css = file_get_contents(
            base_path('../assets/extra/css/performance-tables.css')
        );

        foreach ([
            'Marketplace Positions Load More table v3',
            '#marketplace-positions-pane .dt-layout-row.dt-layout-table',
            'flex: 1 1 100% !important;',
            'table-layout: fixed;',
            '#marketplace-positions-pane .marketplace-positions-datatable th:nth-child(5)',
        ] as $fragment) {
            $this->assertStringContainsString(
                $fragment,
                $css
            );
        }
    }

    public function test_standard_datatables_chrome_is_hidden(): void
    {
        $css = file_get_contents(
            base_path('../assets/extra/css/performance-tables.css')
        );

        foreach ([
            '#marketplace-positions-pane .dt-length',
            '#marketplace-positions-pane .dt-search',
            '#marketplace-positions-pane .dt-info',
            '#marketplace-positions-pane .dt-paging',
            'display: none !important;',
        ] as $fragment) {
            $this->assertStringContainsString(
                $fragment,
                $css
            );
        }
    }

    public function test_load_more_control_and_table_are_theme_safe(): void
    {
        $css = file_get_contents(
            base_path('../assets/extra/css/performance-tables.css')
        );

        foreach ([
            '.marketplace-positions-load-more-wrap',
            '.marketplace-positions-load-more[hidden]',
            'html:not([data-theme="light"]) #marketplace-positions-pane .marketplace-positions-datatable tbody td',
            'html[data-theme="light"] #marketplace-positions-pane .marketplace-positions-datatable tbody td',
        ] as $fragment) {
            $this->assertStringContainsString(
                $fragment,
                $css
            );
        }
    }
}