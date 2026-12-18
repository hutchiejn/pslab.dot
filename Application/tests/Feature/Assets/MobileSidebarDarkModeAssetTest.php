<?php

namespace Tests\Feature\Assets;

use Tests\TestCase;

class MobileSidebarDarkModeAssetTest extends TestCase
{
    public function test_dark_mobile_sidebar_has_canonical_dark_theme_override(): void
    {
        $css = file_get_contents(base_path('../assets/main/css/light-theme.css'));

        $this->assertStringContainsString(
            '/* Ticket 002 v2: canonical dark mobile sidebar override */',
            $css
        );

        $this->assertStringContainsString(
            '@media (max-width: 1199.98px)',
            $css
        );

        $this->assertStringContainsString(
            'html[data-theme="dark"] .nav-bar {',
            $css
        );

        $this->assertStringContainsString(
            '--nav-drawer-surface: var(--darkModePrimaryColor, #0f0b1d);',
            $css
        );

        $this->assertStringContainsString(
            '--nav-drawer-surface-subtle: var(--darkModeSecondaryColor, #1e1439);',
            $css
        );

        $this->assertStringContainsString(
            '--nav-drawer-hover: var(--darkModeThirdColor, #2a1b45);',
            $css
        );

        $this->assertStringContainsString(
            '--nav-drawer-text: #ffffff;',
            $css
        );

        $this->assertStringContainsString(
            '--nav-drawer-muted: #d2d2d2;',
            $css
        );

        $this->assertStringContainsString(
            'background: var(--nav-drawer-surface) !important;',
            $css
        );

        $this->assertStringContainsString(
            'border-left-color: var(--nav-drawer-border) !important;',
            $css
        );

        $this->assertStringContainsString(
            '/* End Ticket 002 v2 */',
            $css
        );
    }
}