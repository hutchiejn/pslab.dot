<?php

namespace Tests\Feature\Assets;

use Tests\TestCase;

class SharedMobileNavigationContractTest extends TestCase
{
    public function test_modern_drawer_preserves_one_account_menu_and_one_theme_control(): void
    {
        $view = file_get_contents(resource_path('views/includes/navigation/shared.blade.php'));
        $this->assertSame(1, substr_count($view, "@include('global.user-menu')"));
        $this->assertSame(1, substr_count($view, "@include('includes.theme-toggle')"));
        $this->assertStringContainsString('data-nav-mobile="026d"', $view);
        $this->assertStringContainsString('data-nav-account-slot', $view);
        $this->assertStringContainsString('id="navbar-drawer-panel"', $view);
    }

    public function test_shared_dropdown_code_is_identical_in_both_asset_copies(): void
    {
        $extract = static function (string $path): string {
            $text = str_replace("\r\n", "\n", file_get_contents($path));
            $start = strpos($text, '    const dropdowns =');
            $end = strpos($text, '    let navbar =', $start);
            if ($start === false || $end === false) {
                throw new \RuntimeException('Missing dropdown block: ' . $path);
            }
            return substr($text, $start, $end - $start);
        };
        $this->assertSame($extract(base_path('../assets/main/js/app.js')), $extract(public_path('assets/main/js/app.js')));
    }

    public function test_mobile_drawer_code_is_identical_in_both_asset_copies(): void
    {
        $root = base_path('../assets/main/js/app.js');
        $public = public_path('assets/main/js/app.js');
        $extract = static function (string $path): string {
            $text = str_replace("\r\n", "\n", file_get_contents($path));
            $start = strpos($text, '    // Pass 026D:');
            $end = strpos($text, '    } else' . "\n" . '    if (navbarMenu && navbarMenuBtn)', $start);
            if ($start === false || $end === false) {
                throw new \RuntimeException('Missing mobile drawer block: ' . $path);
            }
            return substr($text, $start, $end - $start);
        };
        $this->assertSame($extract($root), $extract($public));
    }
    public function test_account_menu_exposes_dashboard_and_profile_without_new_routes(): void
    {
        $view = file_get_contents(resource_path('views/global/user-menu.blade.php'));
        $this->assertSame(1, substr_count($view, "route('user.dashboard.index')"));
        $this->assertStringContainsString("lang('Profile', 'account')", $view);
        $this->assertStringContainsString("route('user.settings.index')", $view);
        $this->assertSame(1, substr_count($view, "route('user.bots.index')"));
        $this->assertStringContainsString("lang('Bot List')", $view);
        $this->assertStringContainsString('nav-account-avatar', $view);
        $this->assertSame(1, substr_count($view, 'id="logout-form"'));
        $this->assertSame(1, substr_count($view, 'id="leave-impersonation-form"'));
    }
    public function test_right_aligned_navigation_dark_panel_styles_match(): void
    {
        $extract = static function (string $path): string {
            $text = str_replace("\r\n", "\n", file_get_contents($path));
            $start = strpos($text, '/* Pass 026I:');
            if ($start === false) {
                throw new \RuntimeException('Missing right-aligned navigation block: ' . $path);
            }
            return substr($text, $start);
        };
        $css = $extract(base_path('../assets/main/css/app.css'));
        $this->assertSame($css, $extract(public_path('assets/main/css/app.css')));
        $this->assertStringContainsString('justify-content: flex-end', $css);
        $this->assertStringContainsString('--nav-panel-bg: #15141d', $css);
    }
}
