<?php

namespace App\Models;

use App\Scopes\SortByIdScope;
use App\Traits\HasLocalizedRoutes;
use App\Traits\HasTranslations;
use Cviebrock\EloquentSluggable\Sluggable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Category extends Model
{
    use HasFactory, Sluggable, HasLocalizedRoutes, HasTranslations;

    const BUYER_FEE_TYPE_FIXED = 1;
    const BUYER_FEE_TYPE_PERCENTAGE = 2;

    const FILE_TYPE_FILE_WITH_IMAGE_PREVIEW = 1;
    const FILE_TYPE_FILE_WITH_VIDEO_PREVIEW = 2;
    const FILE_TYPE_FILE_WITH_AUDIO_PREVIEW = 3;

    protected static function booted()
    {
        static::addGlobalScope(new SortByIdScope);
        static::addGlobalScope(new \App\Models\Scopes\WithTranslationsScope());
    }

    public function sluggable(): array
    {
        return [
            'slug' => [
                'source' => 'name',
            ],
        ];
    }

    public function isBuyerFeeTypeFixed()
    {
        return $this->buyer_fee_type == self::BUYER_FEE_TYPE_FIXED;
    }

    public function isBuyerFeeTypePercentage()
    {
        return $this->buyer_fee_type == self::BUYER_FEE_TYPE_PERCENTAGE;
    }

    public function isFileTypeFileWithImagePreview()
    {
        return $this->file_type == self::FILE_TYPE_FILE_WITH_IMAGE_PREVIEW;
    }

    public function isFileTypeFileWithVideoPreview()
    {
        return $this->file_type == self::FILE_TYPE_FILE_WITH_VIDEO_PREVIEW;
    }

    public function isFileTypeFileWithAudioPreview()
    {
        return $this->file_type == self::FILE_TYPE_FILE_WITH_AUDIO_PREVIEW;
    }

    protected $fillable = [
        'name',
        'slug',
        'title',
        'description',
        'buyer_fee_type',
        'regular_buyer_fee',
        'extended_buyer_fee',
        'file_type',
        'thumbnail_width',
        'thumbnail_height',
        'preview_image_height',
        'preview_image_height',
        'maximum_screenshots',
        'main_file_types',
        'max_preview_file_size',
        'views',
        'source_language_code',
        'translation_status',
        'translated_languages',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'translated_languages' => 'array',
        'translation_status' => 'string',
        'buyer_fee_type' => 'integer',
    ];

    /**
     * The model's default values for attributes.
     *
     * @var array
     */
    protected $attributes = [
        'buyer_fee_type' => self::BUYER_FEE_TYPE_FIXED,
    ];

    public function getLink()
    {
        $slug = $this->getTranslatedSlug();
        return $this->localizedRoute('categories.category', ['slug' => $slug]);
    }

    /**
     * Get the slug - slugs are never translated for categories
     * Always returns the original slug regardless of language
     *
     * @param string|null $languageCode Optional language code (ignored - slugs are not translated)
     * @return string
     */
    public function getTranslatedSlug(?string $languageCode = null): string
    {
        return $this->slug ?? '';
    }

    public function getFileTypeName()
    {
        return self::getFileTypeOptions()[$this->file_type];
    }

    public static function getBuyerFeeTypeOptions()
    {
        return [
            self::BUYER_FEE_TYPE_FIXED => translate('Fixed'),
            self::BUYER_FEE_TYPE_PERCENTAGE => translate('Percentage'),
        ];
    }

    public static function getFileTypeOptions()
    {
        return [
            self::FILE_TYPE_FILE_WITH_IMAGE_PREVIEW => translate('File With Preview Image'),
            self::FILE_TYPE_FILE_WITH_VIDEO_PREVIEW => translate('File With Video Preview'),
            self::FILE_TYPE_FILE_WITH_AUDIO_PREVIEW => translate('File With Audio Preview'),
        ];
    }

    public function getAllowedUploadFileTypes()
    {
        $array = explode(',', $this->main_file_types);

        if ($this->isFileTypeFileWithVideoPreview()) {
            $array = array_merge($array, ['mp4', 'webp']);
        }

        if ($this->isFileTypeFileWithAudioPreview()) {
            $array = array_merge($array, ['mp3', 'wav']);
        }

        $array = array_merge($array, ['jpeg', 'jpg', 'png']);
        $arr = $array = array_map(function ($value) {return '.' . $value;}, $array);
        return implode(',', $arr);
    }

    public function reviewers()
    {
        return $this->belongsToMany(Reviewer::class);
    }

    public function subCategories()
    {
        return $this->hasMany(SubCategory::class);
    }

    public function categoryOptions()
    {
        return $this->hasMany(CategoryOption::class);
    }

    public function items()
    {
        return $this->hasMany(Item::class);
    }

    public function translations()
    {
        return $this->hasMany(CategoryTranslation::class);
    }

    public function sourceLanguage()
    {
        return $this->belongsTo(Language::class, 'source_language_code', 'code');
    }



    /**
     * Scope to search categories across source content and translations (optimized)
     *
     * @param \Illuminate\Database\Eloquent\Builder $query
     * @param string $searchTerm
     * @param string|null $languageCode
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function scopeSearch($query, string $searchTerm, ?string $languageCode = null)
    {
        $searchService = app(\App\Services\CategorySearchService::class);
        return $searchService->search($searchTerm, $languageCode, ['with_priority' => false]);
    }

    /**
     * Scope to prioritize current language matches in search results (optimized)
     *
     * @param \Illuminate\Database\Eloquent\Builder $query
     * @param string $searchTerm
     * @param string|null $languageCode
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function scopeSearchWithPriority($query, string $searchTerm, ?string $languageCode = null)
    {
        $searchService = app(\App\Services\CategorySearchService::class);
        return $searchService->search($searchTerm, $languageCode, ['with_priority' => true]);
    }



    /**
     * Get translations by status following blog patterns
     *
     * @param string $status Translation status to filter by
     * @return \Illuminate\Database\Eloquent\Collection
     */
    public function getTranslationsByStatus(string $status): \Illuminate\Database\Eloquent\Collection
    {
        return $this->translations()
            ->where('translation_status', $status)
            ->with('language')
            ->get();
    }

    /**
     * Update translation status metadata following blog patterns
     *
     * @return void
     */
    public function updateTranslationStatusMetadata(): void
    {
        $translationService = app(\App\Services\Translations\CategoryTranslationService::class);
        $translationService->updateCategoryTranslationMetadata($this);
    }

    /**
     * Bulk update translation status for this category following blog patterns
     *
     * @param array $languageCodes Array of language codes to update
     * @param string $newStatus New status to set
     * @return array Results of bulk update operation
     */
    public function bulkUpdateTranslationStatus(array $languageCodes, string $newStatus): array
    {
        $translationService = app(\App\Services\Translations\CategoryTranslationService::class);
        
        $results = [
            'success' => [],
            'failed' => [],
            'skipped' => [],
        ];
        
        foreach ($languageCodes as $languageCode) {
            try {
                $translation = $this->getTranslation($languageCode);
                
                if (!$translation) {
                    $results['skipped'][] = [
                        'language_code' => $languageCode,
                        'reason' => 'Translation not found',
                    ];
                    continue;
                }
                
                if ($translation->translation_status === $newStatus) {
                    $results['skipped'][] = [
                        'language_code' => $languageCode,
                        'reason' => 'Status already set',
                    ];
                    continue;
                }
                
                $translationService->updateTranslationStatus($translation, $newStatus);
                
                $results['success'][] = [
                    'language_code' => $languageCode,
                    'translation_id' => $translation->id,
                    'new_status' => $newStatus,
                ];
                
            } catch (\Exception $e) {
                $results['failed'][] = [
                    'language_code' => $languageCode,
                    'error' => $e->getMessage(),
                ];
            }
        }
        
        return $results;
    }



    /**
     * Get translation status summary following blog patterns
     *
     * @return array Translation status summary
     */
    public function getTranslationStatusSummary(): array
    {
        $translationService = app(\App\Services\Translations\CategoryTranslationService::class);
        return $translationService->getTranslationStatus($this);
    }

    /**
     * Check if category has localized URL for a language
     *
     * @param string $languageCode
     * @return bool
     */
    public function hasLocalizedUrl(string $languageCode): bool
    {
        // Return true if translation exists or is source language
        return $languageCode === $this->source_language_code || $this->hasTranslation($languageCode);
    }

    /**
     * Get localized URL for a specific language
     *
     * @param string $languageCode
     * @return string|null
     */
    public function getLocalizedUrl(string $languageCode): ?string
    {
        if (!$this->hasLocalizedUrl($languageCode)) {
            return null;
        }

        try {
            $slug = $this->getTranslatedSlug($languageCode);
            return $this->localizedRoute('categories.category', ['slug' => $slug], $languageCode);
        } catch (\Exception $e) {
            Log::warning('Failed to get localized URL for category', [
                'category_id' => $this->id,
                'language_code' => $languageCode,
                'error' => $e->getMessage(),
            ]);
            return null;
        }
    }

    /**
     * Get available translation languages (for API consistency)
     *
     * @return array
     */
    public function getAvailableTranslationLanguages(): array
    {
        return $this->translated_languages ?? [];
    }

    /**
     * Get translated name for the current or specified language (with fallback)
     * Overrides HasTranslations trait to query directly and avoid global scope issues
     * 
     * @param string|null $languageCode
     * @return string
     */
    public function getTranslatedName(?string $languageCode = null): string
    {
        try {
            $currentLanguage = $languageCode ?? currentLanguageCode();
            
            // If current language is the source language, return original
            if ($currentLanguage === ($this->source_language_code ?? 'en')) {
                return $this->name ?? '';
            }
            
            // Query the translation directly to avoid global scope issues
            $translation = $this->translations()
                ->where('language_code', $currentLanguage)
                ->where('translation_status', 'completed')
                ->first();
            
            // Return translated name or fall back to source language name
            return $translation && !empty($translation->name) ? $translation->name : ($this->name ?? '');
            
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::warning('Failed to get translated name, using fallback', [
                'category_id' => $this->id,
                'language_code' => $languageCode,
                'error' => $e->getMessage(),
            ]);
            
            // Fallback to original name
            return $this->name ?? '';
        }
    }
}