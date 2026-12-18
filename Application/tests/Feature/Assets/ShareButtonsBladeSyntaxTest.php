<?php

namespace Tests\Feature\Assets;

use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

class ShareButtonsBladeSyntaxTest extends TestCase
{
    public function test_share_buttons_partial_compiles_without_inline_pinterest_directives(): void
    {
        $blade = file_get_contents(
            resource_path('views/partials/share-buttons.blade.php')
        );

        $this->assertStringContainsString(
            '$pinterestShareUrl',
            $blade
        );

        $this->assertStringContainsString(
            'http_build_query($pinterestQuery',
            $blade
        );

        $this->assertStringContainsString(
            'href="{{ $pinterestShareUrl }}"',
            $blade
        );

        $this->assertStringNotContainsString(
            '@endif@if',
            $blade
        );

        $this->assertStringNotContainsString(
            'pinterest.com/pin/create/button/?url={{ $encodedShareUrl }}@if',
            $blade
        );

        $compiled = Blade::compileString($blade);

        $this->assertNotEmpty($compiled);
        $this->assertStringNotContainsString(
            '@endif',
            $compiled
        );
    }
}