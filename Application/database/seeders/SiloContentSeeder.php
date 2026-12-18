<?php

namespace Database\Seeders;

use App\Models\Admin;
use App\Models\BlogArticle;
use App\Models\BlogCategory;
use App\Models\Language;
use App\Services\Blog\SiloGuideCatalog;
use Cviebrock\EloquentSluggable\Services\SlugService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/** Explicit, repeatable import. Existing editor changes and redirects always win. */
class SiloContentSeeder extends Seeder
{
    public function run(): void
    {
        if (!Schema::hasTable('blog_guide_paths') || !Schema::hasColumns('blog_articles', ['silo_path', 'parent_article_id', 'is_published'])) {
            throw new RuntimeException('Install the existing SILO migrations before importing guides.');
        }
        $entries = app(SiloGuideCatalog::class)->entries();
        $counts = ['created' => 0, 'preserved' => 0, 'redirected' => 0];
        DB::transaction(function () use ($entries, &$counts): void {
            Language::where('code', 'en')->firstOrFail();
            // A deliberate, deterministic attribution for imported legacy content.
            $admin = Admin::query()->oldest('id')->firstOrFail();
            $parents = [];
            foreach ($entries as $path => $entry) {
                $existing = BlogArticle::where('silo_path', $path)->lockForUpdate()->first();
                $owner = DB::table('blog_guide_paths')->where('path', $path)->lockForUpdate()->value('article_id');
                if ($owner && (!$existing || (int) $owner !== (int) $existing->id)) {
                    if ($existing) {
                        throw new RuntimeException('Conflicting guide path owner: '.$path);
                    }
                    // The original path is an alias; never recreate a moved article.
                    $counts['redirected']++;
                    $parents[$path] = null;
                    continue;
                }
                if ($existing) {
                    $this->claim($path, $existing->id);
                    $parents[$path] = $existing;
                    $counts['preserved']++;
                    continue;
                }
                $parent = $entry['parent'] ? ($parents[$entry['parent']] ?? null) : null;
                if ($entry['parent'] && !$parent) {
                    throw new RuntimeException('Missing canonical parent for '.$path.'. Reconcile the moved pillar before importing its missing child.');
                }
                if ($parent && ($parent->parent_article_id || $parent->lang !== 'en')) {
                    throw new RuntimeException('Incompatible existing pillar: '.$entry['parent']);
                }
                $category = $parent ? BlogCategory::findOrFail($parent->category_id) : BlogCategory::firstOrCreate(
                    ['slug' => $entry['cluster']],
                    ['lang' => 'en', 'name' => config('guide-clusters.'.$entry['cluster'].'.heading')]
                );
                if ($category->lang !== 'en') {
                    throw new RuntimeException('Import category must be English: '.$entry['cluster']);
                }
                $article = BlogArticle::create([
                    'lang' => 'en', 'admin_id' => $admin->id, 'category_id' => $category->id,
                    'title' => $entry['title'],
                    'slug' => SlugService::createSlug(BlogArticle::class, 'slug', $entry['slug']),
                    'image' => '', 'content' => $entry['content'], 'short_description' => $entry['summary'],
                    'silo_path' => $path, 'parent_article_id' => $parent?->id,
                    'is_published' => !$parent || $parent->is_published,
                ]);
                $this->claim($path, $article->id);
                $parents[$path] = $article;
                $counts['created']++;
            }
        });
        foreach ($counts as $label => $count) {
            $this->command?->info(ucfirst($label).': '.$count);
        }
    }

    private function claim(string $path, int $id): void
    {
        DB::table('blog_guide_paths')->insertOrIgnore(['path' => $path, 'article_id' => $id]);
        if ((int) DB::table('blog_guide_paths')->where('path', $path)->lockForUpdate()->value('article_id') !== $id) {
            throw new RuntimeException('Conflicting guide path owner: '.$path);
        }
    }
}
