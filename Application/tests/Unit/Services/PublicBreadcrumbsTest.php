<?php

namespace Tests\Unit\Services;

use App\Services\Blog\PublicBreadcrumbs;
use PHPUnit\Framework\TestCase;

class PublicBreadcrumbsTest extends TestCase
{
    public function test_known_guide_paths_have_compact_labels_without_changing_original_item(): void
    {
        $covers = require __DIR__.'/../../../config/editorial-covers.php';
        $this->assertCount(34, $covers);
        foreach (array_keys($covers) as $path) {
            $item = ['name' => 'Full original article title', 'item' => 'https://example.test'.$path];
            $before = $item;
            $this->assertNotSame($item['name'], PublicBreadcrumbs::label($item));
            $this->assertLessThanOrEqual(25, strlen(PublicBreadcrumbs::label($item)));
            $this->assertSame($before, $item);
        }
    }

    public function test_custom_and_unknown_titles_are_not_rewritten(): void
    {
        $item = ['name' => 'A custom editorial article title', 'item' => 'https://example.test/blog/articles/new'];
        $this->assertSame($item['name'], PublicBreadcrumbs::label($item));
        $item['item'] = 'https://example.test/cryptocurrencies/bitcoin-new';
        $this->assertSame($item['name'], PublicBreadcrumbs::label($item));
    }
}
