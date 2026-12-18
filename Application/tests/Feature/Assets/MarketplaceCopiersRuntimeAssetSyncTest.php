<?php

namespace Tests\Feature\Assets;

use Tests\TestCase;

class MarketplaceCopiersRuntimeAssetSyncTest extends TestCase
{
    public function test_both_runtime_public_bot_stylesheets_ship_the_same_copiers_theme(): void
    {
        $rootCss = file_get_contents(
            base_path('../assets/extra/css/public-bots.css')
        );
        $publicCss = file_get_contents(
            public_path('assets/extra/css/public-bots.css')
        );

        $start = '/* Marketplace public Copiers tab: privacy-safe presentation */';
        $end = '/* End Marketplace public Copiers tab */';

        $rootTheme = $this->section($rootCss, $start, $end);
        $publicTheme = $this->section($publicCss, $start, $end);

        $this->assertSame($publicTheme, $rootTheme);

        foreach ([
            '/* Marketplace Copiers theme v2 */',
            'html[data-theme="light"] #marketplace-copiers-pane',
            '#marketplace-copiers-pane .public-copiers-empty',
            '#marketplace-copiers-pane .public-copiers-table thead th',
            '--marketplace-copier-heading:',
            '--marketplace-copier-muted:',
        ] as $fragment) {
            $this->assertStringContainsString($fragment, $rootTheme);
            $this->assertStringContainsString($fragment, $publicTheme);
        }

        $this->assertStringContainsString(
            '/* Marketplace Copiers runtime asset sync v1 */',
            $rootCss
        );
        $this->assertStringContainsString(
            '/* Marketplace Copiers runtime asset sync v1 */',
            $publicCss
        );
    }

    private function section(string $css, string $startMarker, string $endMarker): string
    {
        $start = strpos($css, $startMarker);
        $this->assertNotFalse($start);

        $end = strpos($css, $endMarker, $start + strlen($startMarker));
        $this->assertNotFalse($end);

        $end += strlen($endMarker);

        return substr($css, $start, $end - $start);
    }
}