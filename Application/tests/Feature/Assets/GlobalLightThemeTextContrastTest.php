<?php

namespace Tests\Feature\Assets;

use Tests\TestCase;

class GlobalLightThemeTextContrastTest extends TestCase
{
    public function test_shared_light_text_roles_meet_wcag_aaa_on_customer_surfaces(): void
    {
        $css = file_get_contents(base_path('../assets/main/css/light-theme.css'));

        $roles = [
            'primary' => $this->cssVariable($css, 'ui-text'),
            'secondary' => $this->cssVariable($css, 'ui-text-secondary'),
            'muted' => $this->cssVariable($css, 'ui-text-muted'),
            'subtle' => $this->cssVariable($css, 'ui-text-subtle'),
            'placeholder' => $this->cssVariable($css, 'ui-form-placeholder'),
        ];

        $surfaces = [
            'canvas' => $this->cssVariable($css, 'ui-canvas'),
            'surface' => $this->cssVariable($css, 'ui-surface'),
            'soft surface' => $this->cssVariable($css, 'ui-surface-subtle'),
            'raised surface' => $this->cssVariable($css, 'ui-surface-raised'),
        ];

        foreach ($roles as $role => $foreground) {
            foreach ($surfaces as $surface => $background) {
                $this->assertContrastAtLeast(
                    7.0,
                    $foreground,
                    $background,
                    "The {$role} light-theme role must meet WCAG AAA on the {$surface}."
                );
            }
        }
    }

    public function test_light_semantic_and_brand_text_pairs_meet_wcag_aa(): void
    {
        $css = file_get_contents(base_path('../assets/main/css/light-theme.css'));

        $pairs = [
            'link on brand soft' => ['ui-link', 'ui-brand-soft'],
            'success on success soft' => ['ui-success', 'ui-success-bg'],
            'info on info soft' => ['ui-info', 'ui-info-bg'],
            'warning on warning soft' => ['ui-warning', 'ui-warning-bg'],
            'danger on danger soft' => ['ui-danger', 'ui-danger-bg'],
            'danger on canvas' => ['ui-danger', 'ui-canvas'],
        ];

        foreach ($pairs as $label => [$foregroundName, $backgroundName]) {
            $this->assertContrastAtLeast(
                4.5,
                $this->cssVariable($css, $foregroundName),
                $this->cssVariable($css, $backgroundName),
                "The {$label} light-theme pair must meet WCAG AA."
            );
        }

        $this->assertContrastAtLeast(
            4.5,
            '#ffffff',
            $this->cssVariable($css, 'ui-brand'),
            'White text on the primary brand fill must meet WCAG AA.'
        );

        foreach ([
            'success badge' => ['#ffffff', $this->cssVariable($css, 'ui-success')],
            'danger badge' => ['#ffffff', $this->cssVariable($css, 'ui-danger')],
            'info badge' => [$this->cssVariable($css, 'ui-text'), $this->cssVariable($css, 'ui-info-bg')],
            'warning badge' => [$this->cssVariable($css, 'ui-text'), $this->cssVariable($css, 'ui-warning-bg')],
        ] as $label => [$foreground, $background]) {
            $this->assertContrastAtLeast(4.5, $foreground, $background, "The {$label} must meet WCAG AA.");
        }
    }

    public function test_auth_and_component_assets_use_the_shared_light_contract(): void
    {
        $authEntry = file_get_contents(base_path('resources/css/auth.css'));
        $authLayout = file_get_contents(resource_path('views/layouts/auth.blade.php'));
        $themeCss = file_get_contents(base_path('../assets/main/css/light-theme.css'));

        $authSource = "@import '../../../assets/auth/css/app.css';";
        $sharedTheme = "@import '../../../assets/main/css/light-theme.css';";

        $this->assertStringContainsString($authSource, $authEntry);
        $this->assertStringContainsString($sharedTheme, $authEntry);
        $this->assertLessThan(strpos($authEntry, $sharedTheme), strpos($authEntry, $authSource));
        $this->assertStringContainsString("@vite('resources/css/auth.css')", $authLayout);
        $this->assertStringNotContainsString("assetWithVersion('assets/auth/css/app.css')", $authLayout);

        foreach ([
            '--ui-text-secondary: #293548;',
            '--ui-text-muted: #374151;',
            '--ui-text-subtle: #46515f;',
            '--ui-form-placeholder: #46515f;',
            '--ui-danger: #b8323a;',
            '.billing-page-subtitle,',
            '.billing-invoice-table thead th',
            '.billing-invoice-table tbody td',
            '.billing-status-uncollectible',
            '.settings-link:not(.active)',
            '.btn-outline-danger:not(.ldp-btn-gradient)',
            '--bot-accent: var(--ui-success);',
            '--bot-danger: var(--ui-danger);',
            'html[data-theme="light"] .badge.bg-info',
            'html[data-theme="light"] .badge.bg-warning',
            'cursor: not-allowed !important;',
            'cursor: progress !important;',
            'html[data-theme="light"] :is(input, textarea, .form-control, .form-select, .ldp-input, .ldp-an-input)::placeholder',
            'html[data-theme="light"] .nav-tabs .nav-link:not(.active)',
            'html[data-theme="light"] .nav-tabs .nav-link.active',
            'html[data-theme="light"] .ldp-chip.active',
            'body.psl-landing :is(.ldp-an-help, .leverage-label)',
            '.plan-script-name, .plan-exchange-item, .plan-exchange-name)',
            'html[data-theme="light"] .pricing-redesign .ldp-chip { color: var(--ui-link) !important; }',
            '.ldp-footer-text,',
            '.dash-footer-copyright,',
            'html[data-theme="light"] .ldp-footer-separator',
            '--acx-positive: var(--ui-success);',
            '--acx-negative: var(--ui-danger);',
        ] as $marker) {
            $this->assertStringContainsString($marker, $themeCss);
        }

        $this->assertMatchesRegularExpression(
            '/\.spt-date-input\):disabled\s*\{[^}]*opacity:\s*1;/s',
            $themeCss
        );
    }

    public function test_direct_served_customer_light_assets_use_the_strong_text_contract(): void
    {
        foreach ([
            base_path('../assets/extra/css/user-light-mode.css'),
            public_path('assets/extra/css/user-light-mode.css'),
        ] as $path) {
            $css = file_get_contents($path);

            $this->assertStringContainsString(
                '--dashboard-modal-muted: var(--color-text-muted, #374151);',
                $css
            );
            $this->assertStringContainsString(
                '--dashboard-modal-secondary-bg: var(--color-bg-soft, #ecebe7);',
                $css
            );
            $this->assertStringContainsString(
                'body.dash .modal .modal-footer .btn-secondary',
                $css
            );
            $this->assertStringContainsString(
                'body.dash .modal .btn-secondary[data-bs-dismiss="modal"]',
                $css
            );
        }

        $marketplaceSource = file_get_contents(base_path('../assets/extra/css/public-bots.css'));
        $marketplaceRuntime = file_get_contents(public_path('assets/extra/css/public-bots.css'));

        $this->assertSame($marketplaceSource, $marketplaceRuntime);

        foreach ([$marketplaceSource, $marketplaceRuntime] as $css) {
            $this->assertStringContainsString(
                '--marketplace-light-brand: var(--ui-link, #5b4fd9);',
                $css
            );
            $this->assertStringContainsString(
                '--marketplace-light-text-secondary: var(--ui-text-secondary, #293548);',
                $css
            );
            $this->assertStringContainsString(
                '--marketplace-light-text-muted: var(--ui-text-muted, #374151);',
                $css
            );
            $this->assertStringContainsString(
                '.marketplace-preview-placeholder .placeholder-text',
                $css
            );
        }
    }

    public function test_legacy_dark_table_text_rule_cannot_leak_into_light_mode(): void
    {
        foreach ([
            base_path('../assets/main/css/app.css'),
            public_path('assets/main/css/app.css'),
        ] as $path) {
            $css = file_get_contents($path);

            $this->assertDoesNotMatchRegularExpression('/\.dark tbody,\s*td,/', $css);

            foreach (['tbody', 'td', 'tfoot', 'th', 'thead', 'tr'] as $element) {
                $this->assertStringContainsString(".dark {$element}", $css);
            }
        }
    }

    public function test_rich_select_controls_and_portals_stay_inside_the_viewport(): void
    {
        $blocks = [];

        foreach ([
            base_path('../assets/extra/css/extra.css'),
            public_path('assets/extra/css/extra.css'),
        ] as $path) {
            $css = file_get_contents($path);

            foreach (['bot-native-rich-select', 'exchange-symbol-native-select'] as $class) {
                $matched = preg_match('/\.bot-ui \.' . $class . '\s*\{([^}]*)\}/', $css, $matches);

                $this->assertSame(1, $matched, "Missing hidden {$class} rule in {$path}.");

                foreach ([
                    'width: 1px;',
                    'max-width: 1px;',
                    'overflow: hidden;',
                    'clip-path: inset(50%);',
                ] as $marker) {
                    $this->assertStringContainsString($marker, $matches[1]);
                }

                $blocks[$class][] = preg_replace('/\s+/', ' ', trim($matches[1]));
            }
        }

        foreach ($blocks as $class => $copies) {
            $this->assertSame($copies[0], $copies[1], "The {$class} source/runtime rules must match.");
        }

        $portal = file_get_contents(base_path('../assets/extra/js/rich-select-portal.js'));
        $this->assertStringContainsString('window.innerWidth - (viewportPadding * 2)', $portal);
    }

    public function test_light_navigation_dropdown_has_opaque_stable_states(): void
    {
        $css = file_get_contents(base_path('../assets/main/css/light-theme.css'));

        $this->assertMatchesRegularExpression(
            '/html\[data-theme="light"\] \.nav-bar \.drop-down \.drop-down-menu,\s*html\[data-theme="light"\] \.nav-bar \.drop-down \.drop-down-menu \.drop-down-item\s*\{[^}]*transition:\s*none;/s',
            $css
        );
        $this->assertMatchesRegularExpression(
            '/html\[data-theme="light"\] \.nav-bar \.drop-down \.drop-down-menu \.drop-down-item\s*\{[^}]*background:\s*transparent;[^}]*color:\s*var\(--ui-text-secondary\) !important;/s',
            $css
        );
    }

    public function test_standalone_public_content_pages_initialize_theme_before_css_and_use_one_light_canvas(): void
    {
        $themeInit = file_get_contents(resource_path('views/global/theme-init.blade.php'));
        $globalHead = file_get_contents(resource_path('views/global/head.blade.php'));
        $themeCss = file_get_contents(base_path('../assets/main/css/light-theme.css'));

        $this->assertStringContainsString("var storageKey = 'pscriptlab.theme';", $themeInit);
        $this->assertStringContainsString('document.documentElement.dataset.theme = theme;', $themeInit);
        $this->assertStringContainsString("@include('global.theme-init')", $globalHead);

        foreach (['terms', 'privacy', 'refund', 'faq', 'disclaimer'] as $page) {
            $view = file_get_contents(resource_path("views/landing/pages/{$page}.blade.php"));
            $themeInitPosition = strpos($view, "@include('global.theme-init')");
            $stylesPosition = strpos($view, "@include('global.styles')");

            $this->assertNotFalse($themeInitPosition, "Missing early theme initialization on {$page}.");
            $this->assertNotFalse($stylesPosition, "Missing shared styles on {$page}.");
            $this->assertLessThan($stylesPosition, $themeInitPosition, "Theme initialization must precede CSS on {$page}.");
            $this->assertStringContainsString('<body class="legal-page">', $view);
        }

        $aboutView = file_get_contents(resource_path('views/landing/pages/about.blade.php'));
        $aboutThemeInitPosition = strpos($aboutView, "@include('global.theme-init')");
        $aboutStylesPosition = strpos($aboutView, "@include('global.styles')");

        $this->assertNotFalse($aboutThemeInitPosition, 'Missing early theme initialization on about.');
        $this->assertNotFalse($aboutStylesPosition, 'Missing shared styles on about.');
        $this->assertLessThan($aboutStylesPosition, $aboutThemeInitPosition, 'Theme initialization must precede CSS on about.');
        $this->assertStringContainsString('<body class="about-page">', $aboutView);

        $this->assertMatchesRegularExpression(
            '/html\[data-theme="light"\] body:is\(\.legal-page, \.about-page\)\s*\{[^}]*background:\s*var\(--ui-canvas\);/s',
            $themeCss
        );
        $this->assertMatchesRegularExpression(
            '/html\[data-theme="light"\] body:is\(\.legal-page, \.about-page\) :is\(\.ldp-bg-grid, \.ldp-blob\)\s*\{[^}]*display:\s*none;/s',
            $themeCss
        );
    }

    public function test_customer_error_layout_uses_strong_standalone_light_text_roles(): void
    {
        $layout = file_get_contents(resource_path('views/vendor/errors/layout.blade.php'));

        foreach ([
            '--error-text: #111827;',
            '--error-text-secondary: #293548;',
            '--error-text-muted: #374151;',
            'background: var(--error-canvas);',
            'color: var(--error-text-muted);',
            '.error--page :is(.btn-primary, .btn-outline-primary)',
            'background-color: #5b4fd9;',
            'color: #5b4fd9;',
        ] as $marker) {
            $this->assertStringContainsString($marker, $layout);
        }

        $this->assertStringNotContainsString("@vite(", $layout);
    }

    public function test_customer_charts_consume_light_theme_text_and_semantic_tokens(): void
    {
        $dashboard = file_get_contents(base_path('../assets/extra/js/dashboard-bot-metrics.js'));
        $calculator = file_get_contents(base_path('../assets/extra/js/performance-calculator.js'));
        $analysis = file_get_contents(base_path('../assets/extra/js/trading-analysis.js'));

        $this->assertStringContainsString("getPropertyValue('--acx-positive')", $dashboard);
        $this->assertStringContainsString("getPropertyValue('--acx-negative')", $dashboard);
        $this->assertStringContainsString("isLight ? '#111827' : '#f0ebfb'", $dashboard);
        $this->assertStringContainsString("isLight ? '#293548' : '#b9b1ce'", $dashboard);

        foreach ([$calculator, $analysis] as $chartSource) {
            $this->assertStringContainsString("value('--ui-text-secondary', '#293548')", $chartSource);
            $this->assertStringContainsString("value('--ui-text-muted', '#374151')", $chartSource);
            $this->assertStringContainsString("value('--ui-success', '#087f5b')", $chartSource);
            $this->assertStringContainsString("value('--ui-danger', '#b8323a')", $chartSource);
        }

        $this->assertStringNotContainsString("const textColor = isLight ? '#64748b'", $calculator);
        $this->assertStringNotContainsString("color: '#6b7280'", $analysis);
    }

    public function test_billing_stripe_element_uses_readable_theme_roles_and_runtime_parity(): void
    {
        $source = file_get_contents(base_path('../assets/extra/js/billing-center.js'));
        $runtime = file_get_contents(public_path('assets/extra/js/billing-center.js'));

        $this->assertSame(
            str_replace("\r\n", "\n", $source),
            str_replace("\r\n", "\n", $runtime)
        );

        foreach ([
            "colorPrimary: isDarkMode ? '#b69cff' : '#5b4fd9'",
            "accessibleColorOnColorPrimary: isDarkMode ? '#111827' : '#ffffff'",
            "colorBackground: isDarkMode ? '#21183a' : '#fdfcf9'",
            "colorText: isDarkMode ? '#f4f7ff' : '#111827'",
            "colorTextSecondary: isDarkMode ? '#d6d9e4' : '#293548'",
            "colorTextPlaceholder: isDarkMode ? '#c3cad9' : '#46515f'",
            "colorDanger: isDarkMode ? '#ff8b98' : '#b8323a'",
            "window.addEventListener('pscriptlab:themechange'",
            'elements.update({ appearance: getStripeAppearance(theme) });',
        ] as $marker) {
            $this->assertStringContainsString($marker, $source);
        }

        $this->assertStringNotContainsString("colorTextSecondary: isDarkMode ? '#94a3bf' : '#8c94a6'", $source);

        foreach ([
            'light primary text' => ['#111827', '#fdfcf9'],
            'light secondary text' => ['#293548', '#fdfcf9'],
            'light placeholder text' => ['#46515f', '#fdfcf9'],
            'dark primary text' => ['#f4f7ff', '#21183a'],
            'dark secondary text' => ['#d6d9e4', '#21183a'],
            'dark placeholder text' => ['#c3cad9', '#21183a'],
        ] as $label => [$foreground, $background]) {
            $this->assertContrastAtLeast(7.0, $foreground, $background, "Stripe {$label} must meet WCAG AAA.");
        }

        foreach ([
            'light primary action' => ['#5b4fd9', '#fdfcf9'],
            'light primary action label' => ['#ffffff', '#5b4fd9'],
            'light danger text' => ['#b8323a', '#fdfcf9'],
            'dark primary action' => ['#b69cff', '#21183a'],
            'dark primary action label' => ['#111827', '#b69cff'],
            'dark danger text' => ['#ff8b98', '#21183a'],
        ] as $label => [$foreground, $background]) {
            $this->assertContrastAtLeast(4.5, $foreground, $background, "Stripe {$label} must meet WCAG AA.");
        }
    }

    private function cssVariable(string $css, string $name): string
    {
        $matched = preg_match('/--' . preg_quote($name, '/') . ':\s*(#[0-9a-f]{6})\s*;/i', $css, $matches);

        $this->assertSame(1, $matched, "Missing hexadecimal --{$name} token.");

        return strtolower($matches[1]);
    }

    private function assertContrastAtLeast(
        float $minimum,
        string $foreground,
        string $background,
        string $message
    ): void {
        $ratio = $this->contrastRatio($foreground, $background);

        $this->assertGreaterThanOrEqual(
            $minimum,
            $ratio,
            $message . " Actual ratio: " . number_format($ratio, 2) . ':1.'
        );
    }

    private function contrastRatio(string $foreground, string $background): float
    {
        $foregroundLuminance = $this->relativeLuminance($foreground);
        $backgroundLuminance = $this->relativeLuminance($background);

        return (max($foregroundLuminance, $backgroundLuminance) + 0.05)
            / (min($foregroundLuminance, $backgroundLuminance) + 0.05);
    }

    private function relativeLuminance(string $hex): float
    {
        $channels = array_map(
            static fn (string $channel): float => hexdec($channel) / 255,
            str_split(ltrim($hex, '#'), 2)
        );

        $linear = array_map(
            static fn (float $channel): float => $channel <= 0.04045
                ? $channel / 12.92
                : (($channel + 0.055) / 1.055) ** 2.4,
            $channels
        );

        return (0.2126 * $linear[0]) + (0.7152 * $linear[1]) + (0.0722 * $linear[2]);
    }
}
