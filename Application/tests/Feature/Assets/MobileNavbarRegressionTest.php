<?php

namespace Tests\Feature\Assets;

use Tests\TestCase;

class MobileNavbarRegressionTest extends TestCase
{
    public function test_mobile_avatar_cannot_flex_into_an_oval(): void
    {
        $css = file_get_contents(base_path('../assets/extra/css/mobile-layout.css'));

        $this->assertStringContainsString(
            '/* Ticket 002 hotfix: mobile navbar geometry */',
            $css
        );

        $this->assertStringContainsString(
            'body:not(.vironeer-admin) .nav-bar .user-menu .user-img',
            $css
        );

        $this->assertStringContainsString(
            'flex: 0 0 30px !important;',
            $css
        );

        $this->assertStringContainsString(
            'aspect-ratio: 1 / 1;',
            $css
        );

        $this->assertStringContainsString(
            'object-fit: cover;',
            $css
        );

        $this->assertStringContainsString(
            'border-radius: 50% !important;',
            $css
        );
    }

    public function test_mobile_tradingview_status_panel_is_viewport_contained(): void
    {
        $css = file_get_contents(base_path('../assets/extra/css/mobile-layout.css'));

        $this->assertStringContainsString(
            'body:not(.vironeer-admin) .nav-bar .tradingview-access-dropdown .drop-down-menu',
            $css
        );

        $this->assertStringContainsString(
            'position: fixed !important;',
            $css
        );

        $this->assertStringContainsString(
            'left: 12px !important;',
            $css
        );

        $this->assertStringContainsString(
            'right: 12px !important;',
            $css
        );

        $this->assertStringContainsString(
            'max-width: calc(100vw - 24px) !important;',
            $css
        );

        $this->assertStringContainsString(
            'max-height: calc(100dvh - 104px);',
            $css
        );

        $this->assertStringContainsString(
            'overflow-y: auto;',
            $css
        );

        $this->assertStringContainsString(
            '/* End Ticket 002 mobile navbar hotfix */',
            $css
        );
    }
}