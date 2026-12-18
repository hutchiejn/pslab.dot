<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\BlogArticle;
use App\Services\Blog\BlogArticlePublishingService;
use App\Http\Controllers\Admin\Blog\ArticleController;
use Database\Seeders\SiloContentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SiloEditorialTest extends TestCase
{
    use RefreshDatabase;

    public function test_editorial_fields_survive_saves_and_control_discovery(): void
    {
        $admin = Admin::factory()->create();
        if (!DB::table('languages')->where('code', 'en')->exists()) {
            DB::table('languages')->insert(['name' => 'English', 'flag' => '', 'code' => 'en', 'direction' => 1, 'sort_id' => 1]);
        }
        $this->seed(SiloContentSeeder::class);
        $bitcoin = BlogArticle::where('silo_path', '/cryptocurrencies/bitcoin')->firstOrFail();
        $other = BlogArticle::where('silo_path', 'like', '/cryptocurrencies/%')->whereNull('parent_article_id')->whereKeyNot($bitcoin->id)->firstOrFail();
        $other->update(['views' => 100000]);
        $data = [
            'category' => $bitcoin->category_id, 'lang' => $bitcoin->lang, 'title' => $bitcoin->title,
            'slug' => $bitcoin->slug, 'content' => $bitcoin->content, 'short_description' => $bitcoin->short_description,
        ];
        $service = app(BlogArticlePublishingService::class);
        $service->save($data + ['is_featured' => '1', 'difficulty' => 'beginner', 'tags' => BlogArticle::normalizeTags(' Bitcoin, ,BITCOIN, Risk Management ')], true, $bitcoin, $admin->id, null);
        $bitcoin->refresh();
        $this->assertTrue($bitcoin->is_featured);
        $this->assertSame(['bitcoin', 'risk management'], $bitcoin->tags);
        $this->assertSame('beginner', $bitcoin->difficulty);
        $this->assertSame('/cryptocurrencies/bitcoin', $bitcoin->silo_path);
        $service->save($data, true, $bitcoin, $admin->id, null);
        $this->assertTrue($bitcoin->fresh()->is_featured);
        $this->get(route('learn.index'))->assertOk()->assertViewHas('featured', fn ($article) => $article->id === $bitcoin->id);
        $this->get(route('cryptocurrencies.index'))->assertOk()->assertViewHas('featuredSlug', 'bitcoin');
        $this->get(route('learn.index', ['difficulty' => 'beginner', 'tag' => 'BITCOIN']))->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, follow')
            ->assertViewHas('articles', fn ($articles) => $articles->total() === 1 && $articles->first()->id === $bitcoin->id);
        $this->get(route('learn.index', ['difficulty' => 'unknown']))->assertStatus(400);
        $this->get(route('learn.index', ['tag' => 'not-present']))->assertOk()->assertSee('No guides found');
        $adminView = app(ArticleController::class)->index(Request::create('/articles', 'GET', ['lang' => 'en', 'featured' => '1', 'difficulty' => 'beginner']));
        $this->assertSame([$bitcoin->id], $adminView->getData()['articles']->pluck('id')->all());
        $service->save($data, false, $bitcoin, $admin->id, null);
        $this->assertFalse($bitcoin->fresh()->is_featured);
        $this->get(route('learn.index'))->assertOk()->assertViewHas('featured', fn ($article) => $article->id !== $bitcoin->id);
        $this->get(route('learn.index', ['tag' => 'bitcoin']))->assertOk()->assertSee('No guides found');
        $service->save($data + ['tags' => [], 'difficulty' => null], true, $bitcoin, $admin->id, null);
        $this->assertSame([], $bitcoin->fresh()->tags);
        $this->assertNull($bitcoin->fresh()->difficulty);
    }
}
