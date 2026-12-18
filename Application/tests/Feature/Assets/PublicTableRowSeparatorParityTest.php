<?php

namespace Tests\Feature\Assets;

use Tests\TestCase;

class PublicTableRowSeparatorParityTest extends TestCase
{
    public function test_global_app_bundle_imports_the_existing_extra_stylesheet(): void
    {
        $appCss = file_get_contents(resource_path('css/app.css'));
        $layout = file_get_contents(resource_path('views/layouts/front.blade.php'));

        $this->assertStringContainsString("@import '../../../assets/extra/css/extra.css';", $appCss);
        $this->assertStringNotContainsString('public-table-row-separators.css', $layout);
        $this->assertFileDoesNotExist(base_path('../assets/extra/css/public-table-row-separators.css'));
        $this->assertFileDoesNotExist(public_path('assets/extra/css/public-table-row-separators.css'));
    }

    public function test_existing_extra_css_copies_contain_the_separator_only_contract(): void
    {
        $marker = '/* PSL_PUBLIC_TABLE_ROW_SEPARATOR_EXTRA_CSS_V3';
        $sourceCss = file_get_contents(base_path('../assets/extra/css/extra.css'));
        $publicCss = file_get_contents(public_path('assets/extra/css/extra.css'));
        $sourceMarkerOffset = strpos($sourceCss, $marker);
        $publicMarkerOffset = strpos($publicCss, $marker);

        $this->assertNotFalse($sourceMarkerOffset);
        $this->assertNotFalse($publicMarkerOffset);

        $sourceBlock = substr($sourceCss, $sourceMarkerOffset);
        $publicBlock = substr($publicCss, $publicMarkerOffset);

        $this->assertSame($sourceBlock, $publicBlock);
        $this->assertStringContainsString('html:not([data-theme="light"]).psl-public-modal-theme', $sourceBlock);
        $this->assertStringContainsString('table[class] > tbody > tr > *', $sourceBlock);
        $this->assertStringContainsString('table[class] > tbody > tr + tr > *', $sourceBlock);
        $this->assertStringContainsString('#marketplace-positions-pane', $sourceBlock);
        $this->assertSame(2, substr_count($sourceBlock, 'rgba(148, 163, 184, 0.35) !important;'));
        $this->assertStringNotContainsString('#deddd8', $sourceBlock);

        preg_match_all('/^\s{4}([a-z-]+)\s*:/m', $sourceBlock, $declarations);

        $this->assertSame(
            ['border-bottom-color', 'border-top-color'],
            $declarations[1]
        );

        foreach (['thead', 'tfoot', '::-webkit-scrollbar', 'border-left-color', 'border-right-color'] as $forbiddenSelector) {
            $this->assertStringNotContainsString($forbiddenSelector, $sourceBlock);
        }
    }
}
