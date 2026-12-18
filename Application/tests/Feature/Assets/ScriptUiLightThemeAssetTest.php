<?php

namespace Tests\Feature\Assets;

use Tests\TestCase;

class ScriptUiLightThemeAssetTest extends TestCase
{
    public function test_plan_tooltips_and_card_hover_borders_use_light_theme_tokens(): void
    {
        $component = file_get_contents(resource_path('views/components/script-plan-indicator.blade.php'));

        $this->assertSame(2, substr_count($component, 'data-bs-custom-class="plan-availability-tooltip"'));

        foreach ([base_path('../assets/extra/css/extra.css'), public_path('assets/extra/css/extra.css')] as $path) {
            $css = file_get_contents($path);

            $this->assertStringContainsString('html[data-theme="light"] .plan-availability-tooltip', $css);
            $this->assertStringContainsString('html[data-theme="light"] .plan-availability-tooltip .plan-tooltip-premium', $css);
            $this->assertStringContainsString('html[data-theme="light"] body .card-v:hover', $css);
            $this->assertStringContainsString('html:not([data-theme="dark"]):not(.dark) body:not(.dark) .card-v:hover', $css);
            $this->assertStringContainsString('border-color: var(--color-primary, #6d5dfc) !important;', $css);
            $this->assertStringContainsString('outline: none !important;', $css);
            $this->assertStringContainsString('html[data-theme="light"] body .card-v .card-v:hover', $css);
            $this->assertStringContainsString('.metric-card', $css);
        }

        $themeCss = file_get_contents(base_path('../assets/main/css/light-theme.css'));

        $this->assertStringContainsString('html[data-theme="light"] body .card-v:hover', $themeCss);
        $this->assertStringContainsString('html:not([data-theme="dark"]):not(.dark) body:not(.dark) .card-v:hover', $themeCss);
        $this->assertStringContainsString('border-color: var(--color-primary, #6d5dfc) !important;', $themeCss);
        $this->assertStringContainsString('outline: none !important;', $themeCss);
        $this->assertStringContainsString('html[data-theme="light"] body .card-v .card-v:hover', $themeCss);

        foreach ([base_path('../assets/extra/css/toasts.css'), public_path('assets/extra/css/toasts.css')] as $path) {
            $hoverCss = file_get_contents($path);

            $this->assertStringContainsString('html:not([data-theme="dark"]):not(.dark) body:not(.dark) .card-v:hover', $hoverCss);
            $this->assertStringContainsString('border-color: var(--color-primary, #6d5dfc) !important;', $hoverCss);
            $this->assertStringContainsString('html:not([data-theme="dark"]):not(.dark) body:not(.dark) .card-v .card-v:hover', $hoverCss);
        }
    }
}
