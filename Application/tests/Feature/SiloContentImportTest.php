<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\BlogArticle;
use App\Services\Blog\SiloGuideCatalog;
use Database\Seeders\SiloContentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SiloContentImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_import_preserves_canonical_paths_and_existing_editor_changes(): void
    {
        Admin::factory()->create();
        if (!DB::table('languages')->where('code', 'en')->exists()) {
            DB::table('languages')->insert([
                'name' => 'English', 'flag' => '', 'code' => 'en', 'direction' => 1, 'sort_id' => 1,
            ]);
        }
        $entries = app(SiloGuideCatalog::class)->entries();
        $this->assertCount(34, $entries);
        $this->seed(SiloContentSeeder::class);
        foreach ($entries as $path => $entry) {
            $article = BlogArticle::where('silo_path', $path)->firstOrFail();
            $this->assertSame($entry['title'], $article->title);
            $this->assertSame($entry['content'], $article->content);
            $this->assertSame($article->id, (int) DB::table('blog_guide_paths')->where('path', $path)->value('article_id'));
            $this->assertSame($entry['parent'], $article->parentArticle?->silo_path);
            $this->assertTrue($article->is_published);
        }
        $pillar = BlogArticle::where('silo_path', '/tradingview-automation/how-it-works')->firstOrFail();
        $child = BlogArticle::where('silo_path', '/tradingview-automation/alert-types')->firstOrFail();
        $this->assertSame($pillar->id, $child->parent_article_id);
        $pillar->update(['title' => 'Editor revision', 'content' => '<p>Edited guide.</p>', 'is_published' => false]);
        $before = BlogArticle::count();
        $this->seed(SiloContentSeeder::class);
        $this->assertSame($before, BlogArticle::count());
        $this->assertSame('Editor revision', $pillar->fresh()->title);
        $this->assertSame('<p>Edited guide.</p>', $pillar->fresh()->content);
        $this->assertFalse($pillar->fresh()->is_published);
        $this->assertFalse(BlogArticle::published()->whereKey($child->id)->exists());
    }

    public function test_existing_redirect_is_not_recreated(): void
    {
        Admin::factory()->create();
        if (!DB::table('languages')->where('code', 'en')->exists()) {
            DB::table('languages')->insert([
                'name' => 'English', 'flag' => '', 'code' => 'en', 'direction' => 1, 'sort_id' => 1,
            ]);
        }
        $this->seed(SiloContentSeeder::class);
        $old = '/cryptocurrencies/altcoins';
        $article = BlogArticle::where('silo_path', $old)->firstOrFail();
        $article->update(['silo_path' => '/trading-indicators/altcoin-reference']);
        DB::table('blog_guide_paths')->insert(['path' => $article->silo_path, 'article_id' => $article->id]);
        $this->seed(SiloContentSeeder::class);
        $this->assertFalse(BlogArticle::where('silo_path', $old)->exists());
        $this->assertSame($article->id, (int) DB::table('blog_guide_paths')->where('path', $old)->value('article_id'));
    }
}
