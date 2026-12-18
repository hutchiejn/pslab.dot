<?php

namespace App\Models;

use Cviebrock\EloquentSluggable\Sluggable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;

class Script extends Model
{
    use HasFactory, Sluggable;

    public function sluggable(): array
    {
        return [
            'slug' => [
                'source' => 'name',
            ],
        ];
    }

    public function scopePaid($query)
    {
        $query->where('is_paid', 1);
    }

    public function scopeFree($query)
    {
        $query->where('is_paid', 0);
    }

    public function scopeEnabled($query)
    {
        $query->where('is_enabled', 1);
    }

    public function isPaid()
    {
        return $this->is_paid;
    }

    public function isEnabled()
    {
        return $this->is_enabled;
    }

    public static function getTypes()
    {
        return [
            'indicator' => 'Indicator',
            'strategy' => 'Strategy',
        ];
    }

    public function getTypeLabel()
    {
        $types = self::getTypes();
        return $types[$this->type] ?? ucfirst($this->type);
    }

    public function getTypeBadgeClass()
    {
        $badgeClasses = [
            'indicator' => 'bg-lg-1',
            'strategy' => 'bg-success',
        ];
        return $badgeClasses[$this->type] ?? 'bg-primary';
    }

    public function getMarketBadgeClass(): string
    {
        if (!$this->market) {
            return 'bg-secondary';
        }
        
        // Different colors for different markets
        $badgeClasses = [
            'crypto' => 'bg-primary',
            'stocks' => 'bg-success',
            'forex' => 'bg-info',
            'commodities' => 'bg-warning',
            'indices' => 'bg-danger',
        ];
        
        $marketSlug = strtolower($this->market->slug);
        return $badgeClasses[$marketSlug] ?? 'bg-primary';
    }

    public function category()
    {
        return $this->belongsTo(ScriptCategory::class);
    }

    public function market()
    {
        return $this->belongsTo(Market::class);
    }

    public function scriptAccess()
    {
        return $this->hasMany(UserPlanPinescriptAccess::class);
    }

    /**
     * Get all views for this script
     */
    public function views()
    {
        return $this->hasMany(ScriptView::class);
    }

    /**
     * Get unique views count (total unique IP addresses per day)
     */
    public function getUniqueViewsCount()
    {
        return $this->views()->count();
    }

    /**
     * Get unique views count for a specific date range
     */
    public function getUniqueViewsCountForDateRange($startDate, $endDate)
    {
        return $this->views()
            ->whereBetween('viewed_date', [$startDate, $endDate])
            ->count();
    }

    /**
     * Get unique views count for today
     */
    public function getTodayUniqueViewsCount()
    {
        return $this->views()
            ->whereDate('viewed_date', now()->toDateString())
            ->count();
    }

    /**
     * Get all plans that include this script (without grouping)
     * Returns all plan records including both monthly and yearly variants
     * Uses caching to avoid N+1 queries
     */
    public function getAllIncludedPlans()
    {
        // Cache the result to avoid repeated queries
        if (!isset($this->allIncludedPlansCache)) {
            $scriptId = $this->id;
            
            // Query using both string and integer comparison to handle mixed types in JSON
            $this->allIncludedPlansCache = Plan::where(function($query) use ($scriptId) {
                $query->whereJsonContains('scripts', (string) $scriptId)
                    ->orWhereJsonContains('scripts', (int) $scriptId);
            })->get();
        }
        return $this->allIncludedPlansCache;
    }

    /**
     * Get all plans that include this script
     * Uses caching to avoid N+1 queries
     * Returns unique plans by name (groups monthly/yearly variants)
     */
    public function getIncludedPlans()
    {
        // Cache the result to avoid repeated queries
        if (!isset($this->includedPlansCache)) {
            $allPlans = $this->getAllIncludedPlans();
            
            // Group by plan name to show each tier once (regardless of monthly/yearly)
            $uniquePlans = $allPlans->where('is_visible', true)->unique('name');
            
            // Convert back to Eloquent Collection to maintain type consistency
            $this->includedPlansCache = new \Illuminate\Database\Eloquent\Collection($uniquePlans->values()->all());
        }
        return $this->includedPlansCache;
    }
    
    /**
     * Static method to eager load plans for multiple scripts
     * This eliminates N+1 queries when displaying multiple script cards
     * Returns unique plans by name (groups monthly/yearly variants)
     * 
     * @param \Illuminate\Database\Eloquent\Collection $scripts
     * @return \Illuminate\Database\Eloquent\Collection
     */
    public static function withIncludedPlans($scripts)
    {
        $scriptIds = $scripts->pluck('id')->map(function ($id) {
            return (string) $id;
        })->all();

        if (empty($scriptIds)) {
            return $scripts;
        }

        $scriptIdLookup = array_fill_keys($scriptIds, true);
        $allPlans = Plan::all();
        $plansByScript = [];

        foreach ($allPlans as $plan) {
            $planScripts = $plan->scripts ?? [];

            if ($planScripts instanceof \Traversable) {
                $planScripts = iterator_to_array($planScripts);
            } elseif (is_object($planScripts)) {
                $planScripts = (array) $planScripts;
            }

            if (!is_array($planScripts)) {
                continue;
            }

            foreach ($planScripts as $planScriptId) {
                $normalizedId = (string) $planScriptId;

                if (!isset($scriptIdLookup[$normalizedId])) {
                    continue;
                }

                if (!isset($plansByScript[$normalizedId])) {
                    $plansByScript[$normalizedId] = [];
                }

                $plansByScript[$normalizedId][] = $plan;
            }
        }

        foreach ($scripts as $script) {
            $allPlansForScript = new EloquentCollection($plansByScript[(string) $script->id] ?? []);
            $script->allIncludedPlansCache = $allPlansForScript;
            $script->includedPlansCache = new EloquentCollection(
                $allPlansForScript->where('is_visible', true)->unique('name')->values()->all()
            );
        }

        return $scripts;
    }
    
    /**
     * Cache for included plans
     */
    public $includedPlansCache;
    
    /**
     * Cache for all included plans (without grouping)
     */
    public $allIncludedPlansCache;

    /**
     * Get plan names that include this script as a comma-separated string
     */
    public function getPlanNamesString()
    {
        $plans = $this->getIncludedPlans();
        return $plans->pluck('name')->implode(', ');
    }

    public function deleteThumbnail()
    {
        if ($this->thumbnail) {
            $storageProvider = storageProvider();
            if ($storageProvider) {
                $handler = new $storageProvider->handler;
                $handler->delete($this->thumbnail);
            }
        }
    }

    public function deletePreviewImage()
    {
        if ($this->preview_image) {
            $storageProvider = storageProvider();
            if ($storageProvider) {
                $handler = new $storageProvider->handler;
                $handler->delete($this->preview_image);
            }
        }
    }

    public function deleteScreenshots()
    {
        if ($this->screenshots) {
            $storageProvider = storageProvider();
            if ($storageProvider) {
                $handler = new $storageProvider->handler;
                foreach ($this->screenshots as $screenshot) {
                    $handler->delete($screenshot);
                }
            }
        }
    }

    public function deleteUploadPath()
    {
        if ($this->upload_path) {
            removeFileFromStorage($this->upload_path);
        }
    }

    protected $fillable = [
        'name',
        'category_id',
        'market_id',
        'type',
        'slug',
        'short_description',
        'description',
        'thumbnail',
        'preview_image',
        'screenshots',
        'instrument',
        'timeframe',
        'order_size',
        'leverage',
        'upload_path',
        'original_filename',
        'backtesting_info',
        'tradingview_script_url',
        'backtest_start',
        'backtest_end',
        'pros',
        'cons',
        'who_its_for',
        'not_for',
        'important_note',
        'analysis_data',
        'chart_url',
        'is_paid',
        'is_enabled',
        'features',
        'performance_summary',
        'settings',
        'coins',
        'total_trades',
        'wins',
        'losses',
        'win_rate',
        'win_rate_pct',
        'average_trade_duration',
        'highest_holding_position',
        'profit_factor',
        'max_drawdown_percent',
        'max_equity_dd_pct',
        'total_return_pct',
        'longest_no_profit_streak',
        'longest_profitable_streak',
        'default_performance',
        'backtest_data_updated_at',
        'overall_profit',
        'return_on_initial_capital',
        'average_profit',
        'marketplace_status',
        'marketplace_card',
        'performance_profile',
        'drawdown_tier',
        'badges',
        'marketplace_cta_copy',
        'preset_warning_level',
    ];

    protected $casts = [
        'features' => 'object',
        'performance_summary' => 'object',
        'settings' => 'object',
        'coins' => 'object',
        'screenshots' => 'object',
        'pros' => 'array',
        'cons' => 'array',
        'who_its_for' => 'array',
        'not_for' => 'array',
        'analysis_data' => 'array',
        'default_performance' => 'array',
        'backtest_data_updated_at' => 'datetime',
        'marketplace_card' => 'array',
        'performance_profile' => 'array',
        'drawdown_tier' => 'array',
        'badges' => 'array',
    ];

    /**
     * Get the URL for viewing this script
     */
    public function getUrl()
    {
        return route('scripts.show', $this->slug);
    }

    /**
     * Get the thumbnail URL
     */
    public function getThumbnailUrl()
    {
        if ($this->thumbnail) {
            return getLinkFromStorageProvider($this->thumbnail);
        }
        return asset('images/default-script.png');
    }

    /**
     * Get the preview image URL
     */
    public function getPreviewImageUrl()
    {
        if ($this->preview_image) {
            return getLinkFromStorageProvider($this->preview_image);
        }
        return null;
    }

    /**
     * Get screenshot URLs as array
     */
    public function getScreenshotUrls()
    {
        if (!$this->screenshots) {
            return [];
        }

        $screenshots = is_array($this->screenshots) ? $this->screenshots : (array) $this->screenshots;
        
        return array_map(function($screenshot) {
            return getLinkFromStorageProvider($screenshot);
        }, $screenshots);
    }

    /**
     * Check if script has screenshots
     */
    public function hasScreenshots()
    {
        return $this->screenshots && count((array) $this->screenshots) > 0;
    }

    /**
     * Get the Excel file download URL
     */
    public function getExcelFileUrl()
    {
        if ($this->upload_path) {
            return storageAsset($this->upload_path);
        }
        return null;
    }

    /**
     * Get formatted features list
     */
    public function getFeaturesList()
    {
        if (!$this->features) {
            return [];
        }

        $features = is_array($this->features) ? $this->features : (array) $this->features;
        
        return array_map(function($feature) {
            return is_object($feature) ? ($feature->value ?? '') : $feature;
        }, $features);
    }

    /**
     * Get formatted coins list
     */
    public function getCoinsList()
    {
        if (!$this->coins) {
            return [];
        }

        $coins = is_array($this->coins) ? $this->coins : (array) $this->coins;
        
        return array_map(function($coin) {
            return is_object($coin) ? ($coin->value ?? '') : $coin;
        }, $coins);
    }

    /**
     * Get pros/cons from stored classifier data
     */
    public function getProsCons(): array
    {
        // Ensure we get fresh data from attributes
        $pros = $this->getAttribute('pros');
        $cons = $this->getAttribute('cons');
        
        return [
            'pros' => is_array($pros) ? $pros : [],
            'cons' => is_array($cons) ? $cons : []
        ];
    }

    /**
     * Get "who it's for" from stored classifier data
     */
    public function getWhoItsFor(): array
    {
        $whoItsFor = $this->getAttribute('who_its_for');
        return is_array($whoItsFor) ? $whoItsFor : [];
    }

    /**
     * Get "not for" from stored classifier data
     */
    public function getNotFor(): array
    {
        $notFor = $this->getAttribute('not_for');
        return is_array($notFor) ? $notFor : [];
    }

    /**
     * Get marketplace CTA copy from stored classifier data
     */
    public function getMarketplaceCta(): string
    {
        return $this->marketplace_cta_copy ?? '';
    }

    /**
     * Get warning level (low, medium, high) from stored classifier data
     */
    public function getWarningLevel(): string
    {
        return $this->preset_warning_level ?? 'medium';
    }

    /**
     * Get marketplace status badge from stored classifier data
     */
    public function getMarketplaceStatus(): string
    {
        return $this->marketplace_status ?? 'Experimental';
    }

    /**
     * Get performance badges from stored classifier data
     */
    public function getBadges(): array
    {
        return $this->badges ?? [];
    }

    /**
     * Get performance profile from stored classifier data
     */
    public function getPerformanceProfile(): ?array
    {
        return $this->performance_profile;
    }

    /**
     * Get drawdown tier from stored classifier data
     */
    public function getDrawdownTier(): ?array
    {
        return $this->drawdown_tier;
    }

    /**
     * Get marketplace card data from stored classifier data
     */
    public function getMarketplaceCard(): ?array
    {
        return $this->marketplace_card;
    }
}
