<?php

namespace Tests\Feature\Assets;

use Tests\TestCase;

class BotCopyDesktopWidthLayoutTest extends TestCase
{
    public function test_copy_trade_width_is_owned_by_external_css(): void
    {
        $view = file_get_contents(
            resource_path('views/copy-trade/accept.blade.php')
        );

        $entry = file_get_contents(
            base_path('resources/css/app.css')
        );

        $css = file_get_contents(
            base_path('../assets/extra/css/extra.css')
        );

        $this->assertStringContainsString(
            '<div class="bot-ui bot-copy-page">',
            $view
        );

        $this->assertStringNotContainsString(
            'class="container bot-ui bot-copy-page"',
            $view
        );

        $this->assertStringNotContainsString(
            'class="bot-ui bot-copy-page" style=',
            $view
        );

        $this->assertStringContainsString(
            'assets/extra/css/extra.css',
            $entry
        );

        foreach ([
            '/* Copy Trade page: bounded desktop content width */',
            '.bot-copy-page {',
            'width: 100%;',
            'max-width: 1180px;',
            'margin-inline: auto;',
        ] as $fragment) {
            $this->assertStringContainsString(
                $fragment,
                $css
            );
        }
    }

    public function test_existing_copy_trade_grid_is_preserved(): void
    {
        $view = file_get_contents(
            resource_path('views/copy-trade/accept.blade.php')
        );

        foreach ([
            '<div class="row g-4">',
            '<div class="col-lg-5">',
            '<div class="col-lg-7">',
            'id="copyExchangeAccount"',
            'id="copyLeverage"',
        ] as $fragment) {
            $this->assertStringContainsString(
                $fragment,
                $view
            );
        }
    }

    public function test_failed_width_experiments_are_absent(): void
    {
        $view = file_get_contents(
            resource_path('views/copy-trade/accept.blade.php')
        );

        foreach ([
            'body:has(#copyExchangeAccount)',
            'copyTradeDesktopWidthLayoutV1',
            'copyTradeDesktopWidthLayoutV2',
            'copy-trade-layout-shell',
        ] as $fragment) {
            $this->assertStringNotContainsString(
                $fragment,
                $view
            );
        }
    }
}