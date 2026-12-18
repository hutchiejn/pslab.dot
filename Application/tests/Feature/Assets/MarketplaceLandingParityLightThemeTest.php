<?php

namespace Tests\Feature\Assets;

use Tests\TestCase;

class MarketplaceLandingParityLightThemeTest extends TestCase
{
    public function test_marketplace_light_theme_uses_landing_role_tokens_only_in_public_bots_css(): void
    {
        foreach ([
            base_path('../assets/extra/css/public-bots.css'),
            public_path('assets/extra/css/public-bots.css'),
        ] as $path) {
            $css = file_get_contents($path);

            $this->assertStringContainsString(
                'MARKETPLACE_LANDING_PARITY_LIGHT_V1',
                $css
            );

            foreach ([
                'var(--ui-canvas, #f3f2ef)',
                'var(--ui-surface, #faf9f6)',
                'var(--ui-surface-subtle, #f5f4f0)',
                'var(--ui-text, #111827)',
                'var(--ui-text-secondary, #293548)',
                'var(--ui-text-muted, #374151)',
                'var(--ui-border, #deddd8)',
                'var(--ui-shadow-xs',
            ] as $token) {
                $this->assertStringContainsString($token, $css);
            }
        }
    }

    public function test_marketplace_description_overrides_legacy_washed_out_text_only_inside_marketplace(): void
    {
        $css = file_get_contents(
            base_path('../assets/extra/css/public-bots.css')
        );

        $this->assertStringContainsString(
            '.marketplace-detail-page .marketplace-detail-description',
            $css
        );
        $this->assertStringContainsString(
            'color: var(--marketplace-light-text-secondary) !important;',
            $css
        );

        // The scoped Marketplace stylesheet must not redefine global body/theme
        // colors. The landing/system theme remains authoritative everywhere else.
        $marker = strpos($css, 'MARKETPLACE_LANDING_PARITY_LIGHT_V1');
        $this->assertNotFalse($marker);

        $block = substr($css, $marker);

        $this->assertStringNotContainsString(
            'html[data-theme="light"] body {',
            $block
        );
        $this->assertStringNotContainsString(
            ':root {',
            $block
        );
    }

    public function test_marketplace_semantic_profit_loss_colors_remain_token_driven(): void
    {
        $css = file_get_contents(
            base_path('../assets/extra/css/public-bots.css')
        );

        $this->assertStringContainsString(
            'color: var(--marketplace-light-success) !important;',
            $css
        );
        $this->assertStringContainsString(
            'color: var(--marketplace-light-danger) !important;',
            $css
        );
    }
}
