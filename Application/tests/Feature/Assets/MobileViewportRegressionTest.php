<?php

namespace Tests\Feature\Assets;

use Tests\TestCase;

class MobileViewportRegressionTest extends TestCase
{
    public function test_global_app_bundle_imports_mobile_layout_contract(): void
    {
        $entry = file_get_contents(base_path('resources/css/app.css'));

        $this->assertStringContainsString(
            "@import '../../../assets/extra/css/mobile-layout.css';",
            $entry
        );
    }

    public function test_mobile_layout_contract_covers_priority_user_and_public_surfaces(): void
    {
        $css = file_get_contents(base_path('../assets/extra/css/mobile-layout.css'));

        $this->assertStringContainsString(
            'PineScriptLab - Ticket 002: Mobile View Regression Fix',
            $css
        );

        $this->assertStringContainsString(
            'body.dash .dash-content > .container-xxl',
            $css
        );

        $this->assertStringContainsString(
            'body.dash .dash-page-header',
            $css
        );

        $this->assertStringContainsString(
            'body.dash .bot-ui .bot-filter-menu',
            $css
        );

        $this->assertStringContainsString(
            'body.dash .bot-ui .bot-list-table tbody td',
            $css
        );

        $this->assertStringContainsString(
            'body.dash .acx-dashboard',
            $css
        );

        $this->assertStringContainsString(
            'body:not(.dash) .ldp-section',
            $css
        );

        $this->assertStringContainsString(
            'body:not(.dash) .table-responsive',
            $css
        );

        $this->assertStringContainsString(
            'body.auth-entry-page .sign-nav .container',
            $css
        );
    }

    public function test_priority_user_views_keep_responsive_table_contracts(): void
    {
        $bots = file_get_contents(
            resource_path('views/user/bots/index.blade.php')
        );

        $exchangeAccounts = file_get_contents(
            resource_path('views/user/exchange-accounts/index.blade.php')
        );

        $botShow = file_get_contents(
            resource_path('views/user/bots/show.blade.php')
        );

        $this->assertStringContainsString(
            'table-responsive bot-list-table-wrapper',
            $bots
        );

        $this->assertStringContainsString(
            'data-label="Bot / Asset"',
            $bots
        );

        $this->assertStringContainsString(
            'class="table-responsive"',
            $exchangeAccounts
        );

        $this->assertStringContainsString(
            'data-label="Account"',
            $exchangeAccounts
        );

        $this->assertStringContainsString(
            'class="bot-ui"',
            $botShow
        );

        $this->assertStringContainsString(
            'class="table-responsive bot-detail-table-scroll"',
            $botShow
        );
    }

    public function test_bot_detail_tables_share_the_marketplace_horizontal_scroll_contract(): void
    {
        $view = file_get_contents(
            resource_path('views/user/bots/show.blade.php')
        );

        $sourceCss = file_get_contents(
            base_path('../assets/extra/css/extra.css')
        );

        $publicCss = file_get_contents(
            public_path('assets/extra/css/extra.css')
        );

        $this->assertSame(5, substr_count($view, 'bot-detail-table-scroll'));

        foreach ([$sourceCss, $publicCss] as $css) {
            $this->assertMatchesRegularExpression(
                '/\.bot-ui \.table-responsive\.bot-detail-table-scroll\s*\{[^}]*overflow-x:\s*auto;[^}]*scrollbar-width:\s*thin !important;/s',
                $css
            );

            $this->assertMatchesRegularExpression(
                '/\.bot-ui \.bot-detail-table-scroll > \.bot-table\s*\{[^}]*min-width:\s*680px;/s',
                $css
            );
        }
    }

    public function test_bot_performance_tables_keep_the_horizontal_scrollbar_in_view(): void
    {
        $css = file_get_contents(
            base_path('../assets/extra/css/performance-tables.css')
        );

        $this->assertMatchesRegularExpression(
            '/\.bot-ui \.performance-table-scroll\s*\{[^}]*max-height:\s*clamp\(360px, 60vh, 720px\);[^}]*max-width:\s*100%;[^}]*overflow:\s*auto;/s',
            $css
        );

        $this->assertMatchesRegularExpression(
            '/\.bot-ui \.performance-table-scroll \.performance-datatable\s*\{[^}]*min-width:\s*1100px;/s',
            $css
        );

        $this->assertStringContainsString(
            '.bot-ui .performance-table-scroll::-webkit-scrollbar',
            $css
        );
    }
}
