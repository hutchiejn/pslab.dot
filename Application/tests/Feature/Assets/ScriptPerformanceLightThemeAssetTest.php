<?php

namespace Tests\Feature\Assets;

use Tests\TestCase;

class ScriptPerformanceLightThemeAssetTest extends TestCase
{
    public function test_performance_assets_support_light_mode_in_both_asset_trees(): void
    {
        foreach ([base_path('../assets/extra/css/extra.css'), public_path('assets/extra/css/extra.css')] as $path) {
            $css = file_get_contents($path);

            $this->assertStringContainsString('html[data-theme="light"] .performance-metrics .performance-chart-shell', $css);
            $this->assertStringContainsString('html[data-theme="light"] #calculationCard', $css);
            $this->assertStringContainsString('box-shadow: 0 1px 3px rgba(15, 23, 42, 0.08)', $css);
        }

        foreach ([base_path('../assets/extra/js/performance-calculator.js'), public_path('assets/extra/js/performance-calculator.js')] as $path) {
            $javascript = file_get_contents($path);

            $this->assertStringContainsString("document.documentElement.dataset.theme === 'light'", $javascript);
            $this->assertStringContainsString("window.addEventListener('pscriptlab:themechange'", $javascript);
        }
    }
}
