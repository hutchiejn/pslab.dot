<?php

namespace App\Services\Blog;

use App\Models\BlogArticle;
use App\Models\BlogCategory;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class BlogArticlePublishingService
{
    public function save(array $data, bool $published, ?BlogArticle $article, int $adminId, ?UploadedFile $upload): BlogArticle
    {
        $newCover = $oldCover = null;
        try {
            $saved = DB::transaction(function () use ($upload, $adminId, $article, $data, $published, &$newCover, &$oldCover): BlogArticle {
                $category = BlogCategory::query()->lockForUpdate()->findOrFail($data['category']);
                if ($category->lang !== $data['lang']) {
                    throw ValidationException::withMessages(['category' => 'Category and article must be in the same language.']);
                }

                $requestedParent = array_key_exists('parent_article_id', $data) ? $data['parent_article_id'] : $article?->parent_article_id;
                $records = BlogArticle::query()->whereIn('id', array_filter([$article?->id, $requestedParent]))
                    ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
                $current = $article ? ($records->get($article->id) ?? abort(404)) : new BlogArticle(['admin_id' => $adminId]);
                $parent = $requestedParent ? $records->get($requestedParent) : null;
                $cluster = $data['silo_cluster'] ?? null;
                if ($requestedParent && (!$parent || $parent->id === $current->id || $parent->parent_article_id
                    || (int) $parent->category_id !== $category->id || $parent->lang !== $data['lang'])) {
                    throw ValidationException::withMessages(['parent_article_id' => 'Choose a pillar from the same category and language.']);
                }
                if ($parent && $published && !$parent->is_published) {
                    throw ValidationException::withMessages(['parent_article_id' => 'Publish the pillar before publishing its supporting article.']);
                }
                if ($cluster && ($parent || ($current->silo_path && $cluster !== $current->siloCluster()))) {
                    throw ValidationException::withMessages(['silo_cluster' => 'Choose a cluster for a new pillar. Supporting articles inherit their pillar’s cluster.']);
                }
                if ($current->exists && $current->supportingArticles()->exists()
                    && ($parent || ($cluster && !$current->silo_path) || (int) $current->category_id !== $category->id || $current->lang !== $data['lang'])) {
                    throw ValidationException::withMessages(['parent_article_id' => 'Reassign the supporting articles before moving this pillar.']);
                }
                if ($current->silo_path && ($current->parent_article_id !== $parent?->id
                    || (int) $current->category_id !== $category->id || $current->lang !== $data['lang'])) {
                    throw ValidationException::withMessages(['parent_article_id' => 'Articles with an established guide URL must keep their category, language, and pillar.']);
                }

                $siloPath = $current->silo_path ?? $this->newGuidePath($cluster, $parent, $data['slug']);
                if (!empty($data['move_to_cluster'])) {
                    if (!$current->silo_path || $parent || $current->silo_path !== ($data['move_from_path'] ?? null)) {
                        throw ValidationException::withMessages(['move_to_cluster' => 'Open the current pillar to move its guides.']);
                    }
                    $siloPath = $this->movePillar($current, $data['move_to_cluster']);
                }
                if ($published && !$siloPath && !$current->image && !$upload) {
                    throw ValidationException::withMessages(['image' => 'Add a cover image before publishing this blog article.']);
                }
                if ($upload) {
                    $oldCover = $current->uploadedCover();
                    $newCover = imageUpload($upload, 'images/blog/articles/', '1280x720');
                }
                // Only published SILO pillars can be editorially featured. Saving as draft clears the flag.
                $featured = $published && $siloPath && !$parent
                    && (bool) ($data['is_featured'] ?? $current->is_featured);
                $current->fill([
                    'is_featured' => $featured,
                    'difficulty' => array_key_exists('difficulty', $data) ? $data['difficulty'] : $current->difficulty,
                    'tags' => array_key_exists('tags', $data) ? $data['tags'] : $current->tags,
                    'lang' => $data['lang'],
                    'title' => $data['title'],
                    'slug' => $data['slug'],
                    'image' => $newCover ?? $current->image ?? '',
                    'category_id' => $category->id,
                    'content' => $data['content'] ?? '',
                    'short_description' => $data['short_description'] ?? '',
                    'parent_article_id' => $parent?->id,
                    'silo_path' => $siloPath,
                    'is_published' => $published,
                ])->save();
                if ($siloPath && !$article?->silo_path) {
                    $this->claimPath($siloPath, $current->id);
                }

                return $current;
            });
        } catch (\Throwable $exception) {
            if ($newCover) {
                removeFile($newCover);
            }
            throw $exception;
        }
        if ($newCover && $oldCover) {
            removeFile($oldCover);
        }
        return $saved;
    }

    private function newGuidePath(?string $cluster, ?BlogArticle $parent, string $slug): ?string
    {
        $prefix = $parent?->silo_path ?? ($cluster ? '/'.$cluster : null);
        if (!$prefix) {
            return null;
        }

        $path = $prefix.'/'.Str::lower($slug);
        $this->checkPath($path);
        return $path;
    }

    private function movePillar(BlogArticle $pillar, string $cluster): string
    {
        $destination = '/'.$cluster.'/'.Str::afterLast($pillar->silo_path, '/');
        $guides = $pillar->supportingArticles()->orderBy('id')->lockForUpdate()->get()->prepend($pillar);
        foreach ($guides as $guide) {
            $path = $guide->is($pillar) ? $destination : $destination.'/'.Str::afterLast($guide->silo_path ?? $guide->slug, '/');
            $this->checkPath($path, $guide->id);
            if ($guide->silo_path) {
                $this->claimPath($guide->silo_path, $guide->id);
            }
            $this->claimPath($path, $guide->id);
            if (!$guide->is($pillar)) {
                $guide->update(['silo_path' => $path]);
            }
        }
        return $destination;
    }

    private function checkPath(string $path, ?int $movingId = null): void
    {
        $parts = explode('/', ltrim($path, '/'));
        $configured = config($parts[0], [])[$parts[1]] ?? null;
        $reserved = isset($parts[2]) ? isset($configured['articles'][$parts[2]]) : $configured !== null;
        $owner = DB::table('blog_guide_paths')->where('path', $path)->value('article_id');
        $owned = $movingId && $owner && (int) $owner === $movingId;
        if (strlen($path) > 255 || (($reserved || $owner) && !$owned)
            || BlogArticle::where('silo_path', $path)->when($movingId, fn ($q) => $q->whereKeyNot($movingId))->exists()) {
            throw ValidationException::withMessages([$movingId ? 'move_to_cluster' : 'slug' => "Guide URL unavailable: {$path}"]);
        }
    }

    private function claimPath(string $path, int $articleId): void
    {
        // A unique path owner also protects redirects when two editors save concurrently.
        DB::table('blog_guide_paths')->insertOrIgnore(['path' => $path, 'article_id' => $articleId]);
        $owner = DB::table('blog_guide_paths')->where('path', $path)->lockForUpdate()->value('article_id');
        if ((int) $owner !== $articleId) {
            throw ValidationException::withMessages(['slug' => "Guide URL unavailable: {$path}"]);
        }
    }
}
