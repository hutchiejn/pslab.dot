<?php

namespace Database\Seeders;

use App\Models\Admin;
use App\Models\BlogArticle;
use App\Models\BlogCategory;
use App\Models\Language;
use Cviebrock\EloquentSluggable\Services\SlugService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class BitcoinSiloSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            $admin = Admin::query()->oldest('id')->firstOrFail();
            Language::where('code', 'en')->firstOrFail();
            $category = BlogCategory::firstOrCreate(['slug' => 'cryptocurrencies'], [
                'lang' => 'en',
                'name' => 'Cryptocurrencies',
            ]);
            if ($category->lang !== 'en') {
                throw new RuntimeException('The Bitcoin pilot requires an English cryptocurrencies category.');
            }

            $path = '/cryptocurrencies/bitcoin';
            $owner = DB::table('blog_guide_paths')->where('path', $path)->value('article_id');
            if ($owner && BlogArticle::whereKey($owner)->where('silo_path', '!=', $path)->exists()) {
                return;
            }
            $bitcoin = config('cryptocurrencies.bitcoin');
            $pillar = $this->import($path, 'bitcoin', $bitcoin, $category, $admin);
            if ($pillar->parent_article_id || (int) $pillar->category_id !== $category->id || $pillar->lang !== 'en') {
                throw new RuntimeException('The Bitcoin guide URL is already assigned to an incompatible article.');
            }
            foreach ($bitcoin['articles'] as $slug => $guide) {
                $this->import($path.'/'.$slug, 'bitcoin-'.$slug, $guide, $category, $admin, $pillar);
            }
        });
    }

    private function import(string $path, string $slug, array $guide, BlogCategory $category, Admin $admin, ?BlogArticle $parent = null): BlogArticle
    {
        $html = '';
        foreach ($guide['sections'] as $section) {
            $html .= '<h2>'.e($section['heading']).'</h2><p>'.e($section['text']);
            if (isset($section['source'])) {
                [$label, $href] = $section['source'];
                $html .= ' <a href="'.e($href).'">'.e($label).'</a>';
            }
            $html .= '</p>';
        }

        return BlogArticle::firstOrCreate(['silo_path' => $path], [
            'lang' => $category->lang,
            'admin_id' => $admin->id,
            'category_id' => $category->id,
            'parent_article_id' => $parent?->id,
            'title' => $guide['title'],
            'slug' => SlugService::createSlug(BlogArticle::class, 'slug', $slug),
            'image' => '',
            'content' => $html,
            'short_description' => $guide['summary'],
            'is_published' => true,
        ]);
    }
}
