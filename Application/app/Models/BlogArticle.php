<?php

namespace App\Models;

use Cviebrock\EloquentSluggable\Sluggable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class BlogArticle extends Model
{
    use HasFactory, Sluggable;
    /**
     * Return the sluggable configuration array for this model.
     *
     * @return array
     */
    public function sluggable(): array
    {
        return [
            'slug' => [
                'source' => 'title',
            ],
        ];
    }

    /**
     * The attributes that are mass assignable.
     *
     * @var string[]
     */
    protected $fillable = [
        'lang',
        'admin_id',
        'category_id',
        'title',
        'slug',
        'image',
        'content',
        'short_description',
        'views',
        'is_published',
        'parent_article_id',
        'silo_path',
        'is_featured',
        'difficulty',
        'tags',
    ];

    protected $casts = ['is_published' => 'boolean', 'parent_article_id' => 'integer', 'is_featured' => 'boolean', 'tags' => 'array'];

    public const DIFFICULTIES = ['beginner', 'intermediate', 'advanced'];

    public static function normalizeTags(?string $input): array
    {
        $tags = array_map(fn ($tag) => \Illuminate\Support\Str::lower(trim($tag)), explode(',', $input ?? ''));
        return array_values(array_unique(array_filter($tags, fn ($tag) => $tag !== '')));
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('is_published', true)->where(function (Builder $visibility): void {
            $visibility->whereNull('parent_article_id')->orWhereHas('parentArticle', function (Builder $parent): void {
                $parent->where('is_published', true);
            });
        });
    }

    public function scopeInSilo(Builder $query): Builder
    {
        return $query->where(function (Builder $articles): void {
            $articles->whereNotNull('silo_path')->orWhereNotNull('parent_article_id')->orWhereHas('supportingArticles');
        });
    }

    public function publicUrl(): string
    {
        return $this->silo_path ? url($this->silo_path) : route('blog.article', $this->slug);
    }

    public function siloCluster(): ?string
    {
        return $this->silo_path ? explode('/', $this->silo_path, 3)[1] : null;
    }

    public function coverUrl(): string
    {
        return asset($this->image ?: 'images/icon-logo.svg');
    }

    public function hasEditorialCover(): bool
    {
        return filled($this->image) && ltrim((string) $this->image, '/') !== 'images/icon-logo.svg';
    }

    /** Static guide artwork is a presentation fallback, never a stored upload. */
    public function editorialCoverUrl(): ?string
    {
        if ($this->hasEditorialCover()) {
            return $this->coverUrl();
        }

        $path = config('editorial-covers', [])[$this->silo_path ?? ''] ?? null;

        return is_string($path) && is_file(public_path($path)) ? asset($path) : null;
    }

    public function uploadedCover(): ?string
    {
        return dirname((string) $this->image) === 'images/blog/articles' ? $this->image : null;
    }

    public function parentArticle()
    {
        return $this->belongsTo(self::class, 'parent_article_id');
    }

    public function supportingArticles()
    {
        return $this->hasMany(self::class, 'parent_article_id');
    }

    /**
     * Relationships
     */
    public function blogCategory()
    {
        return $this->belongsTo(BlogCategory::class, 'category_id', 'id');
    }

    public function admin()
    {
        return $this->belongsTo(Admin::class, 'admin_id', 'id');
    }

    public function comments()
    {
        return $this->hasMany(BlogComment::class, 'article_id', 'id');
    }

    public function language()
    {
        return $this->belongsTo(Language::class, 'lang', 'code');
    }
}
