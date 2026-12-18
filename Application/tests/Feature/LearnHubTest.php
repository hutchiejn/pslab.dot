<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\BlogArticle;
use Database\Seeders\SiloContentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class LearnHubTest extends TestCase
{
    use RefreshDatabase;

    public function test_hub_uses_canonical_published_guides_and_retains_filters(): void
    {
        Admin::factory()->create();
        if (!DB::table('languages')->where('code', 'en')->exists()) {
            DB::table('languages')->insert([
                'name' => 'English', 'flag' => '', 'code' => 'en', 'direction' => 1, 'sort_id' => 1,
            ]);
        }
        $this->seed(SiloContentSeeder::class);
        $bitcoin = BlogArticle::where('silo_path', '/cryptocurrencies/bitcoin')->firstOrFail();
        $bitcoin->update(['views' => 100000, 'title' => 'Unique Bitcoin guide marker']);

        $this->get(route('learn.index'))->assertOk()
            ->assertViewHas('articles', fn ($articles) => $articles->total() === 33 && $articles->count() === 12)
            ->assertViewHas('guideCount', 34)
            ->assertViewHas('featured', fn ($article) => $article->id === $bitcoin->id)
            ->assertSee($bitcoin->publicUrl(), false)
            ->assertSee('Explore by topic')
            ->assertSee('data-editorial-learning-v2', false)
            ->assertSee('id="learn-difficulty"', false)
            ->assertSee($bitcoin->editorialCoverUrl(), false)
            ->assertSee('"@type":"CollectionPage"', false)
            ->assertViewHas('topics', fn ($topics) => array_sum(array_column($topics, 'count')) === 34 && $topics['cryptocurrencies']['count'] === 16);
        $this->get(route('learn.index', ['page' => 2]))->assertOk()
            ->assertViewHas('discover', false)->assertViewHas('featured', null)
            ->assertViewHas('guideCount', 34)
            ->assertViewHas('articles', fn ($articles) => !$articles->getCollection()->contains('id', $bitcoin->id))
            ->assertSee('href="'.e(route('learn.index', ['page' => 2])).'"', false)
            ->assertSee('property="og:url" content="'.e(route('learn.index', ['page' => 2])).'"', false);
        $seen = [$bitcoin->id];
        for ($page = 1; $page <= 3; $page++) {
            $response = $this->get(route('learn.index', ['page' => $page]))->assertOk();
            $response->assertSee('id="main-content" tabindex="-1"', false);
            $ids = $response->viewData('articles')->pluck('id')->all();
            $this->assertSame([], array_intersect($seen, $ids));
            $seen = array_merge($seen, $ids);
        }
        $this->assertCount(34, $seen);
        $this->get(route('learn.index', ['q' => 'Unique Bitcoin guide marker', 'topic' => 'cryptocurrencies']))
            ->assertOk()->assertHeader('X-Robots-Tag', 'noindex, follow')
            ->assertSee('name="robots" content="noindex,', false)
            ->assertDontSee('"@type":"CollectionPage"', false)
            ->assertViewHas('articles', fn ($articles) => $articles->total() === 1 && $articles->first()->id === $bitcoin->id);
        $this->get(route('learn.index', ['q' => '%_unlikely_marker']))->assertOk()->assertSee('No guides found');
        $this->get(route('learn.index', ['topic' => 'invalid']))->assertStatus(400);
        $this->get(route('learn.index', ['page' => 999]))->assertNotFound();

        $bitcoin->update(['is_published' => false]);
        $this->get(route('learn.index', ['topic' => 'cryptocurrencies']))->assertOk()
            ->assertViewHas('articles', fn ($articles) => $articles->total() < 16
                && !$articles->getCollection()->contains('id', $bitcoin->id)
                && !$articles->getCollection()->contains('parent_article_id', $bitcoin->id));
        $this->get(route('cryptocurrencies.show', 'bitcoin'))->assertNotFound();
    }
}
