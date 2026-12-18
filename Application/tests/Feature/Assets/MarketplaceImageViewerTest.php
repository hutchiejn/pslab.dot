<?php

namespace Tests\Feature\Assets;

use Tests\TestCase;

class MarketplaceImageViewerTest extends TestCase
{
    public function test_marketplace_screenshots_use_the_existing_fancybox_viewer(): void
    {
        $view = file_get_contents(
            resource_path('views/public-bots/show.blade.php')
        );

        $this->assertStringContainsString(
            'assets/vendor/libs/jquery/fancybox/jquery.fancybox.min.css',
            $view
        );
        $this->assertStringContainsString(
            'assets/vendor/libs/jquery/fancybox/jquery.fancybox.min.js',
            $view
        );
        $this->assertStringContainsString('data-fancybox="itemSlide"', $view);
        $this->assertStringContainsString(
            'window.Fancybox.bind(\'[data-fancybox="itemSlide"]\')',
            $view
        );
        $this->assertDoesNotMatchRegularExpression(
            '/href="\{\{ \$screenshot \}\}"\s+target="_blank"/',
            $view
        );
    }
}
