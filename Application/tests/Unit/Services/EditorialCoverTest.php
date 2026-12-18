<?php

namespace Tests\Unit\Services;

use App\Models\BlogArticle;
use App\Services\Blog\SiloGuideCatalog;
use Tests\TestCase;

class EditorialCoverTest extends TestCase
{
    public function test_all_configured_guide_paths_have_distinct_existing_covers(): void
    {
        $paths = array_keys(app(SiloGuideCatalog::class)->entries());
        $covers = config('editorial-covers');
        $this->assertCount(34, $covers);
        $this->assertEqualsCanonicalizing($paths, array_keys($covers));
        $this->assertCount(34, array_unique($covers));
        foreach ($covers as $path => $file) {
            $this->assertFileExists(public_path($file));
            $this->assertSame([1200, 675], array_slice(getimagesize(public_path($file)), 0, 2));
            $article = new BlogArticle(['silo_path' => $path, 'image' => 'images/icon-logo.svg']);
            $this->assertSame(asset($file), $article->editorialCoverUrl());
            $this->assertNull($article->uploadedCover());
        }
    }

    public function test_uploaded_cover_wins_and_unknown_paths_remain_text_only(): void
    {
        $article = new BlogArticle(['silo_path' => '/cryptocurrencies/bitcoin', 'image' => 'images/blog/articles/custom.jpg']);
        $this->assertSame(asset('images/blog/articles/custom.jpg'), $article->editorialCoverUrl());
        $this->assertSame('images/blog/articles/custom.jpg', $article->uploadedCover());
        $article->image = null;
        $article->silo_path = '/cryptocurrencies/new-guide';
        $this->assertNull($article->editorialCoverUrl());
        $article->silo_path = null;
        $this->assertNull($article->editorialCoverUrl());
        $article->silo_path = '/../../secret';
        $this->assertNull($article->editorialCoverUrl());
    }
}
