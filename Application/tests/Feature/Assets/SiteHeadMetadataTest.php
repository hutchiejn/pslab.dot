<?php

namespace Tests\Feature\Assets;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

class SiteHeadMetadataTest extends TestCase
{
    public function test_every_site_head_includes_the_shared_apple_touch_icon(): void
    {
        $include = "@include('global.apple-touch-icon')";
        foreach (['global/head', 'admin/includes/head'] as $sharedHead) {
            $this->assertSame(1, substr_count(file_get_contents(resource_path("views/{$sharedHead}.blade.php")), $include));
        }

        foreach (File::allFiles(resource_path('views')) as $file) {
            if (!str_ends_with($file->getFilename(), '.blade.php')) {
                continue;
            }
            $source = file_get_contents($file->getPathname());
            if (!preg_match('/<head(?:\s|>)/i', $source)) {
                continue;
            }
            $this->assertMatchesRegularExpression(
                "/@include\('(global\.head|admin\.includes\.head|global\.apple-touch-icon)'\)/",
                $source,
                $file->getPathname() . ' is missing the shared touch icon.'
            );
        }
    }

    public function test_x_default_homepage_alternate_is_removed_and_language_alternates_are_preserved(): void
    {
        $source = file_get_contents(resource_path('views/configurations/metaTags.blade.php'));

        $this->assertStringNotContainsString('hreflang="x-default"', $source);
        $this->assertStringContainsString('hreflang="{{ $language->code }}"', $source);
        $this->assertStringContainsString('rel="canonical"', $source);
    }

    public function test_touch_icon_uses_the_requested_existing_favicon_url(): void
    {
        $html = view('global.apple-touch-icon')->render();

        $this->assertStringContainsString('rel="apple-touch-icon"', $html);
        $this->assertStringContainsString('href="https://tradeless.app/images/favicon.png"', $html);
        $this->assertStringNotContainsString('/apple-touch-icon.png', $html);
    }

    public function test_standalone_page_titles_use_the_page_name_without_a_brand_suffix(): void
    {
        $titles = [
            'terms' => 'Terms of Service',
            'privacy' => 'Privacy Policy',
            'refund' => 'Refund Policy',
            'faq' => 'Frequently Asked Questions',
            'disclaimer' => 'Disclaimer',
            'copy-trading' => 'Copy Trading',
        ];

        foreach ($titles as $page => $title) {
            $source = File::get(resource_path("views/landing/pages/{$page}.blade.php"));
            $this->assertStringContainsString("<title>{$title}</title>", $source, $page);
        }

        $copyTrading = File::get(resource_path('views/landing/pages/copy-trading.blade.php'));
        $this->assertStringContainsString('<meta property="og:title" content="Copy Trading">', $copyTrading);
    }
}
