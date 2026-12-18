<?php

namespace Tests\Feature\Assets;

use Tests\TestCase;

class PublicModalConsistencyTest extends TestCase
{
    public function test_non_admin_modal_layouts_opt_into_shared_stability_and_theme(): void
    {
        $views = [
            'layouts/front.blade.php',
            'layouts/single.blade.php',
            'layouts/auth.blade.php',
            'layouts/tradingview-tester.blade.php',
            'landing/index.blade.php',
        ];

        foreach ($views as $viewPath) {
            $view = file_get_contents(resource_path('views/' . $viewPath));

            $this->assertStringContainsString(
                'psl-modal-stable',
                $view,
                $viewPath . ' must reserve modal scrollbar geometry.'
            );

            $this->assertStringContainsString(
                'psl-public-modal-theme',
                $view,
                $viewPath . ' must use the shared public modal theme.'
            );
        }
    }

    public function test_shared_modal_css_contains_zero_shift_and_dashboard_palette_contract(): void
    {
        $css = file_get_contents(base_path('../assets/extra/css/extra.css'));

        $this->assertStringContainsString(
            '/* PSL non-admin modal stability + dashboard-consistent theme */',
            $css
        );

        $this->assertStringContainsString(
            'html.psl-modal-stable',
            $css
        );

        $this->assertStringContainsString(
            'scrollbar-gutter: stable',
            $css
        );

        $this->assertStringContainsString(
            'html.psl-modal-stable body.modal-open',
            $css
        );

        $this->assertStringContainsString(
            '--psl-modal-surface: var(--darkModePrimaryColor, #0f0b1d);',
            $css
        );

        $this->assertStringContainsString(
            '--psl-modal-secondary: var(--secondaryColor, #641bc0);',
            $css
        );

        $this->assertStringContainsString(
            'linear-gradient(135deg, #8f37ff, #3b8cff)',
            $css
        );
    }

    public function test_admin_layouts_are_not_opted_into_public_modal_theme(): void
    {
        $adminLayouts = [
            'admin/layouts/application.blade.php',
            'admin/layouts/auth.blade.php',
            'admin/layouts/form.blade.php',
            'admin/layouts/grid.blade.php',
        ];

        foreach ($adminLayouts as $viewPath) {
            $view = file_get_contents(resource_path('views/' . $viewPath));

            $this->assertStringNotContainsString(
                'psl-public-modal-theme',
                $view,
                $viewPath . ' must remain outside the public modal theme.'
            );
        }
    }

    public function test_configurable_popup_uses_centered_dashboard_style_geometry(): void
    {
        $view = file_get_contents(
            resource_path('views/configurations/widgets.blade.php')
        );

        $this->assertStringContainsString(
            'class="modal-dialog modal-dialog-centered"',
            $view
        );
    }
}