<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\BlogArticle;
use Database\Seeders\SiloContentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BlogEditorialPresentationTest extends TestCase
{
    use RefreshDatabase;

    private function importGuides(): BlogArticle
    {
        Admin::factory()->create();
        if (!DB::table('languages')->where('code', 'en')->exists()) {
            DB::table('languages')->insert(['name' => 'English', 'flag' => '', 'code' => 'en', 'direction' => 1, 'sort_id' => 1]);
        }
        $this->seed(SiloContentSeeder::class);
        $this->seed(\Database\Seeders\SettingsTableSeeder::class);
        $this->resetSettingsCache();

        return BlogArticle::where('silo_path', '/tradingview-automation/how-it-works')->firstOrFail();
    }

    public function test_blog_uses_guide_artwork_and_uploaded_covers_with_editorial_reader(): void
    {
        $article = $this->importGuides();
        $article->update(['image' => 'images/icon-logo.svg']);
        $this->assertFalse($article->hasEditorialCover());
        $this->assertNotNull($article->editorialCoverUrl());
        $this->assertNull($article->uploadedCover());
        $this->get(route('blog.index', ['search' => $article->title]))->assertOk()
            ->assertSee('data-editorial-listing-v2', false)->assertSee($article->editorialCoverUrl(), false)
            ->assertDontSee('data-editorial-placeholder=', false)->assertDontSee('data-editorial-feature', false)
            ->assertSee('<meta name="robots" content="noindex,', false)->assertHeader('X-Robots-Tag', 'noindex, follow');
        $this->get($article->publicUrl())->assertOk()
            ->assertSee('data-article-desktop-toc', false)->assertSee('article-toc-link', false)
            ->assertSee('data-silo-pillar-intro', false)->assertSee('data-article-reader-v2', false)
            ->assertSee($article->editorialCoverUrl(), false)->assertDontSee('data-reader-workflow', false)->assertSee('data-reader-comments', false)
            ->assertSee('data-reader-resources', false)->assertDontSee('article-reader-discovery', false);
        $this->assertStringContainsString('editorial-covers/', $article->editorialCoverUrl());
        $article->update(['image' => 'images/blog/articles/editorial-test.jpg']);
        $this->assertSame($article->coverUrl(), $article->editorialCoverUrl());
        $this->get($article->publicUrl())->assertOk()->assertSee($article->coverUrl(), false)->assertDontSee('data-reader-workflow', false);
        $this->get(route('blog.index', ['search' => $article->title]))->assertOk()->assertSee($article->coverUrl(), false);
        $this->get(route('blog.index', ['search' => 'zzznomatchingguidezzz']))->assertOk()->assertSee('Browse all articles');
        $article->update(['is_published' => false]);
        $this->get($article->publicUrl())->assertNotFound();
    }

    public function test_featured_guide_does_not_repeat_in_paginated_grid_and_filters_remain_scoped(): void
    {
        $article = $this->importGuides();
        $article->update(['image' => '', 'is_featured' => true]);
        $first = $this->get(route('blog.index'))->assertOk()->assertSee('data-editorial-feature', false)
            ->assertViewHas('showFeatured', fn ($featured) => $featured->is($article));
        $firstPage = $first->viewData('blogArticles');
        $this->assertNotContains($article->id, $firstPage->pluck('id')->all());
        $this->assertSame(9, $firstPage->perPage());
        $second = $this->get(route('blog.index', ['page' => 2]))->assertOk()->assertDontSee('data-editorial-feature', false);
        $secondIds = $second->viewData('blogArticles')->pluck('id')->all();
        $this->assertNotContains($article->id, $secondIds);
        $this->assertSame([], array_values(array_intersect($firstPage->pluck('id')->all(), $secondIds)));
        $filtered = $this->get(route('blog.index', ['topic' => 'tradingview-automation']))->assertOk()
            ->assertDontSee('data-editorial-feature', false);
        $this->assertTrue($filtered->viewData('blogArticles')->every(fn ($guide) => $guide->siloCluster() === 'tradingview-automation'));
        $this->get(route('blog.index', ['search' => 'zzznomatch%_zzz']))->assertOk()->assertSee('Browse all articles');
        $this->get(route('blog.category', $article->blogCategory->slug))->assertOk()->assertSee('data-editorial-listing-v2', false);
        $this->get(route('blog.categories'))->assertOk()->assertSee('data-editorial-listing-v2', false);
        $this->get(url('/blog/articles'))->assertOk()->assertSee('data-editorial-listing-v2', false);
    }
    public function test_supporting_guide_uses_compact_breadcrumbs_and_full_schema_titles(): void
    {
        $parent = $this->importGuides();
        $child = BlogArticle::where('silo_path', '/tradingview-automation/connection-test')->firstOrFail();
        $response = $this->get($child->publicUrl())->assertOk()
            ->assertSee('data-public-breadcrumb', false)
            ->assertSee('public-crumb-collapse', false)
            ->assertSee('Webhook testing')
            ->assertSee($parent->publicUrl(), false);
        $html = $response->getContent();
        preg_match_all('~<script type="application/ld\+json">(.*?)</script>~s', $html, $matches);
        $lists = array_values(array_filter(array_map(fn ($json) => json_decode($json, true), $matches[1]),
            fn ($schema) => ($schema['@type'] ?? null) === 'BreadcrumbList'));
        $this->assertCount(1, $lists);
        $items = $lists[0]['itemListElement'];
        $this->assertSame($child->title, end($items)['name']);
        $this->assertSame($child->publicUrl(), end($items)['item']);
        $this->assertSame($parent->title, $items[count($items)-2]['name']);
        $this->assertSame(1, substr_count($html, 'assets/landing/css/blog-article.css?v='));
    }
}
