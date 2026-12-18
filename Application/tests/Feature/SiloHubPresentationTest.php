<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\BlogArticle;
use Database\Seeders\SiloContentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SiloHubPresentationTest extends TestCase
{
    use RefreshDatabase;

    public function test_topic_hubs_show_published_guides_and_hide_drafts(): void
    {
        Admin::factory()->create();
        if (!DB::table('languages')->where('code', 'en')->exists()) {
            DB::table('languages')->insert(['name' => 'English', 'flag' => '', 'code' => 'en', 'direction' => 1, 'sort_id' => 1]);
        }
        $this->seed(SiloContentSeeder::class);
        $this->seed(\Database\Seeders\SettingsTableSeeder::class);
        $this->resetSettingsCache();
        $bitcoin = BlogArticle::where('silo_path', '/cryptocurrencies/bitcoin')->firstOrFail();
        $bitcoin->update(['title' => 'Unique pillar marker', 'views' => 100000]);
        $child = $bitcoin->supportingArticles()->firstOrFail();
        $child->update(['title' => 'Unique child marker']);
        foreach (array_keys(config('guide-clusters')) as $key) {
            $this->get(route($key.'.index'))->assertOk()->assertSee('Core guides')->assertSee('Learning topics')->assertSee('data-editorial-topic-v2', false);
        }
        $this->get(route('cryptocurrencies.index'))->assertOk()->assertViewHas('featuredSlug', 'bitcoin')
            ->assertSee('Unique pillar marker')->assertSee('Unique child marker');
        $this->get($bitcoin->publicUrl())->assertOk()->assertSee('data-silo-pillar-intro', false)
            ->assertSee('data-silo-supporting-grid', false)
            ->assertSee('property="og:type" content="article"', false)
            ->assertSee('"@type":"Article"', false);
        $child->update(['is_published' => false]);
        $this->get(route('cryptocurrencies.index'))->assertOk()->assertDontSee('Unique child marker');
        $bitcoin->update(['is_published' => false]);
        $this->get(route('cryptocurrencies.index'))->assertOk()->assertDontSee('Unique pillar marker');
        $this->get($bitcoin->publicUrl())->assertNotFound();
        $this->get(route('crypto-exchanges.index'))->assertOk()->assertSee('What to compare before choosing an exchange');
    }
}
