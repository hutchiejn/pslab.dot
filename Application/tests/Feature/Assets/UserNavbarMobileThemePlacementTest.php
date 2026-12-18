<?php

namespace Tests\Feature\Assets;

use Tests\TestCase;

class UserNavbarMobileThemePlacementTest extends TestCase
{
    public function test_user_theme_toggle_is_inside_drawer_utilities_not_top_bar_actions(): void
    {
        $navbar = file_get_contents(
            resource_path('views/includes/navigation/shared.blade.php')
        );

        $this->assertSame(
            1,
            substr_count($navbar, "@include('includes.theme-toggle')")
        );

        $utilitiesStart = strpos(
            $navbar,
            '<div class="nav-bar-utilities"'
        );

        $themeStart = strpos(
            $navbar,
            '<div class="nav-bar-theme">'
        );

        $themeInclude = strpos(
            $navbar,
            "@include('includes.theme-toggle')"
        );

        $actionsStart = strpos(
            $navbar,
            '<div class="nav-bar-actions">'
        );

        $userMenuInclude = strpos(
            $navbar,
            "@include('global.user-menu')",
            $actionsStart
        );

        $this->assertNotFalse($utilitiesStart);
        $this->assertNotFalse($themeStart);
        $this->assertNotFalse($themeInclude);
        $this->assertNotFalse($actionsStart);
        $this->assertNotFalse($userMenuInclude);

        $this->assertGreaterThan($utilitiesStart, $themeStart);
        $this->assertGreaterThan($themeStart, $themeInclude);

        // The single theme include must occur before the desktop/mobile
        // top-bar actions container. Therefore it is inside the drawer.
        $this->assertLessThan($actionsStart, $themeInclude);

        $actionsFragment = substr(
            $navbar,
            $actionsStart,
            1800
        );

        $this->assertStringNotContainsString(
            "@include('includes.theme-toggle')",
            $actionsFragment
        );

        $this->assertStringContainsString(
            "@include('global.user-menu')",
            $actionsFragment
        );

        $this->assertStringContainsString(
            'nav-bar-menu-btn',
            $actionsFragment
        );
    }

    public function test_mobile_css_keeps_user_theme_toggle_inside_drawer(): void
    {
        $css = file_get_contents(
            base_path('../assets/extra/css/mobile-layout.css')
        );

        $this->assertStringContainsString(
            '/* Ticket 002 hotfix: /user theme toggle lives in burger menu */',
            $css
        );

        $this->assertStringContainsString(
            'body.dash .nav-bar .nav-bar-actions > .theme-toggle',
            $css
        );

        $this->assertStringContainsString(
            'body.dash .nav-bar .nav-bar-menu .nav-bar-theme .theme-toggle',
            $css
        );

        $this->assertStringContainsString(
            'body.dash .nav-bar .nav-bar-menu .nav-bar-theme .theme-toggle__label',
            $css
        );
    }
}