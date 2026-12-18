<?php

namespace Tests\Feature\Assets;

use Tests\TestCase;

class MarketplacePositionsDataTableTest extends TestCase
{
    public function test_positions_keeps_existing_datatables_for_sorting_and_uses_load_more(): void
    {
        $partial = file_get_contents(
            resource_path('views/public-bots/partials/performance-tabs.blade.php')
        );

        $bundle = file_get_contents(
            base_path('../assets/extra/js/performance-tables.js')
        );

        $this->assertStringContainsString(
            'id="marketplacePositionsTable"',
            $partial
        );

        $this->assertStringContainsString(
            'id="marketplacePositionsLoadMore"',
            $partial
        );

        $this->assertStringContainsString(
            '>Load More<',
            preg_replace('/\s+/', '', $partial)
        );

        $this->assertStringContainsString(
            "import DataTable from 'datatables.net'",
            $bundle
        );

        $this->assertStringContainsString(
            'initMarketplacePositions(containerId)',
            $bundle
        );
    }

    public function test_positions_removes_standard_datatables_controls(): void
    {
        $bundle = file_get_contents(
            base_path('../assets/extra/js/performance-tables.js')
        );

        foreach ([
            'searching: false',
            'info: false',
            'lengthChange: false',
            'topStart: null',
            'topEnd: null',
            'bottomStart: null',
            'bottomEnd: null',
        ] as $fragment) {
            $this->assertStringContainsString(
                $fragment,
                $bundle
            );
        }

        foreach ([
            'searching: true',
            'info: true',
            'lengthChange: true',
            "searchPlaceholder: 'Search positions...'",
            "lengthMenu: [10, 25, 50, 100]",
        ] as $fragment) {
            $this->assertStringNotContainsString(
                $fragment,
                $this->positionsMethodOnly($bundle)
            );
        }
    }

    public function test_load_more_reveals_positions_in_fixed_chunks(): void
    {
        $bundle = file_get_contents(
            base_path('../assets/extra/js/performance-tables.js')
        );

        foreach ([
            "document.getElementById('marketplacePositionsLoadMore')",
            'const defaultChunkSize = 10',
            'currentLength + chunkSize',
            'table.page.len(nextLength).draw(false)',
            'syncLoadMore()',
        ] as $fragment) {
            $this->assertStringContainsString(
                $fragment,
                $bundle
            );
        }
    }

    public function test_positions_preserves_raw_sort_values_and_public_safety(): void
    {
        $partial = file_get_contents(
            resource_path('views/public-bots/partials/performance-tabs.blade.php')
        );

        foreach ([
            'data-order="{{ (int) ($trade[\'trade_number\'] ?? 0) }}"',
            'data-order="{{ $netPnl }}"',
        ] as $fragment) {
            $this->assertStringContainsString(
                $fragment,
                $partial
            );
        }

        foreach ([
            'order_size',
            'position_size_qty',
            'position_size_value',
        ] as $privateField) {
            $this->assertStringNotContainsString(
                $privateField,
                $partial
            );
        }
    }

    private function positionsMethodOnly(string $bundle): string
    {
        $start = strpos(
            $bundle,
            'initMarketplacePositions(containerId)'
        );

        if ($start === false) {
            return '';
        }

        $end = strpos(
            $bundle,
            'redraw(containerId)',
            $start
        );

        if ($end === false) {
            return substr($bundle, $start);
        }

        return substr(
            $bundle,
            $start,
            $end - $start
        );
    }
}