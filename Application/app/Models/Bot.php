<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Bot extends Model
{
    public const MARGIN_MODE_ISOLATED = 'isolated';
    public const MARGIN_MODE_CROSS = 'cross';
    public const MARGIN_MODES = [
        self::MARGIN_MODE_ISOLATED,
        self::MARGIN_MODE_CROSS,
    ];
    public const POSITION_SYNC_READY = 'ready';
    public const POSITION_SYNC_AWAITING_FLAT = 'awaiting_flat';
    public const WEBHOOK_CONNECTION_PENDING = 'pending';
    public const WEBHOOK_CONNECTION_VERIFIED = 'verified';
    public const ENTRY_DIRECTIONS = [
        'both' => 'Long & Short',
        'long' => 'Long only',
        'short' => 'Short only',
    ];
    public const EXECUTION_CUTOFF_MESSAGE = 'This bot’s execution end date has passed.';
    public const ENTRY_LIMIT_MESSAGE = 'This bot reached its successful entry limit.';
    public const ENTRY_LIMIT_PENDING_MESSAGE = 'The remaining entry slots for this bot are awaiting exchange confirmation.';

    protected $fillable = [
        'user_id',
        'bot_terms_accepted_at',
        'bot_terms_accepted_ip',
        'bot_terms_revision',
        'exchange_api_key_id',
        'hash',
        'name',
        'public_title',
        'public_slug',
        'preview_image',
        'screenshots',
        'description',
        'public_description',
        'public_short_description',
        'public_seo_keywords',
        'public_features',
        'public_access_plan_ids',
        'public_metrics_require_auth',
        'symbol',
        'trade_symbol_allowlist',
        'order_size',
        'cumulative_pnl',
        'leverage',
        'margin_mode',
        'scale_in_enabled',
        'scale_in_mode',
        'scale_in_value',
        'max_scale_ins',
        'max_position_margin',
        'scale_in_min_distance_percent',
        'scale_in_cooldown_minutes',
        'is_live',
        'status',
        'is_public',
        'bot_type',
        'entry_direction',
        'execution_end_date',
        'execution_end_timezone',
        'entry_execution_limit',
        'entry_execution_tracking_started_at',
        'investment_type',
        'compounding_percentage',
        'total_trades',
        'total_wins',
        'total_losses',
        'webhook_url',
        'webhook_token_hash',
        'webhook_id',
        'bot_opened',
        'bot_closed',
        'position_sync_state',
        'inherited_position_type',
        'webhook_connection_status',
        'webhook_verified_at',
        'admin_activated_at',
        'parent_bot_id',
        'is_child_bot',
        'share_id',
        'copier_count',
        'allow_copier_multi_exchange',
        'stop_loss_type',
        'stop_loss_value',
        'take_profit_type',
        'take_profit_value',
        'sl_tp_active',
    ];

    protected $casts = [
        'bot_terms_accepted_at' => 'immutable_datetime',
        'bot_terms_accepted_ip' => 'encrypted',
        'trade_symbol_allowlist' => 'array',
        'is_live' => 'boolean',
        'status' => 'boolean',
        'is_public' => 'boolean',
        'public_features' => 'array',
        'public_access_plan_ids' => 'array',
        'public_metrics_require_auth' => 'boolean',
        'screenshots' => 'array',
        'bot_opened' => 'datetime',
        'bot_closed' => 'datetime',
        'webhook_verified_at' => 'datetime',
        'admin_activated_at' => 'datetime',
        'order_size' => 'decimal:8',
        'cumulative_pnl' => 'decimal:8',
        'leverage' => 'integer',
        'scale_in_enabled' => 'boolean',
        'scale_in_value' => 'decimal:8',
        'max_scale_ins' => 'integer',
        'max_position_margin' => 'decimal:8',
        'scale_in_min_distance_percent' => 'decimal:4',
        'scale_in_cooldown_minutes' => 'integer',
        'compounding_percentage' => 'decimal:2',
        'total_trades' => 'integer',
        'entry_execution_limit' => 'integer',
        'execution_settings_editable' => 'boolean',
        'entry_execution_tracking_started_at' => 'datetime',
        'total_wins' => 'integer',
        'total_losses' => 'integer',
        'is_child_bot' => 'boolean',
        'copier_count' => 'integer',
        'allow_copier_multi_exchange' => 'boolean',
        'stop_loss_value' => 'decimal:8',
        'take_profit_value' => 'decimal:8',
        'sl_tp_active' => 'boolean',
    ];

    /**
     * Get the webhook url.
     */
    protected function getWebhookUrlAttribute($value): ?string
    {
        if (!$value) {
            return null;
        }

        try {
            return decrypt($value);
        } catch (\Throwable $e) {
            if ($this->looksLikeLegacyPlainWebhookToken((string) $value)) {
                return $value;
            }

            return 'INVALID_TOKEN_PLEASE_ROTATE';
        }
    }

    /**
     * Set the webhook url.
     */
    protected function setWebhookUrlAttribute($value): void
    {
        $this->attributes['webhook_url'] = encrypt($value);
    }

    protected $hidden = [
        'bot_terms_accepted_at',
        'bot_terms_accepted_ip',
        'bot_terms_revision',
        'hash',
        'webhook_url',
        'webhook_id',
        'webhook_token_hash',
    ];

    protected static function booted(): void
    {
        static::saving(function (Bot $bot) {
            if ($bot->is_child_bot) {
                $bot->is_public = false;
            }

            if (!$bot->isDirty('webhook_url')) {
                return;
            }

            $token = trim((string) $bot->webhook_url);

            $bot->webhook_token_hash = $token !== ''
                ? hash('sha256', $token)
                : null;
        });
    }

    public function getRouteKeyName(): string
    {
        return 'hash';
    }

    public function resolveRouteBinding($value, $field = null): ?Model
    {
        $field = $field ?? $this->getRouteKeyName();

        return $this->newQuery()
            ->where($field, $value)
            ->first();
    }

    /**
     * Marketplace access contract:
     * - empty / NULL => every active subscription plan may copy the bot
     * - non-empty IDs => only those exact plans may copy the bot
     */
    public function getPublicAccessPlanIds(): array
    {
        return collect($this->public_access_plan_ids ?? [])
            ->map(fn ($id) => (int) $id)
            ->filter(fn (int $id) => $id > 0)
            ->unique()
            ->values()
            ->all();
    }

    public function isPublicAccessAvailableToAllPlans(): bool
    {
        return empty($this->getPublicAccessPlanIds());
    }

    /**
     * Decide whether this Marketplace bot may expose performance data
     * to the current web viewer.
     */
    public function canShowPublicMetricsTo(?User $user): bool
    {
        return !$this->public_metrics_require_auth || $user !== null;
    }

    public function allowsPublicAccessForPlanId(?int $planId): bool
    {
        $allowedPlanIds = $this->getPublicAccessPlanIds();

        if (empty($allowedPlanIds)) {
            return !is_null($planId);
        }

        if (is_null($planId) || $planId <= 0) {
            return false;
        }

        return in_array($planId, $allowedPlanIds, true);
    }
    public function scopePublicMarketplace(Builder $query): Builder
    {
        return $query->where('is_public', true)
            ->where('is_child_bot', false)
            ->whereNotNull('public_slug');
    }

    public function scopeMarketplaceEligibleForPlan(Builder $query, ?int $activePlanId): Builder
    {
        return $query->marketplaceListedForPlan($activePlanId)
            ->where('status', true);
    }

    /** Public discovery is independent of whether a bot is currently executing. */
    public function scopeMarketplaceListedForPlan(Builder $query, ?int $activePlanId): Builder
    {
        return $query->publicMarketplace()
            ->where('public_slug', '!=', '')
            ->visibleToMarketplacePlan($activePlanId);
    }

    /**
     * Limit a public marketplace query to bots visible to the current active plan.
     *
     * NULL and empty plan lists are public to every marketplace visitor. Selected
     * plan lists are only public to an authenticated visitor with that active plan.
     */
    public function scopeVisibleToMarketplacePlan(Builder $query, ?int $activePlanId): Builder
    {
        return $query->where(function (Builder $query) use ($activePlanId) {
            $query->whereNull('public_access_plan_ids')
                ->orWhereJsonLength('public_access_plan_ids', 0);

            if ($activePlanId > 0) {
                $query->orWhereJsonContains('public_access_plan_ids', $activePlanId);
            }
        });
    }

    public function getPreviewImageUrl(): ?string
    {
        return $this->preview_image
            ? getLinkFromStorageProvider($this->preview_image)
            : null;
    }

    public function getScreenshotUrls(): array
    {
        return collect($this->screenshots ?? [])
            ->filter()
            ->map(fn ($path) => getLinkFromStorageProvider($path))
            ->values()
            ->all();
    }

    public function hasScreenshots(): bool
    {
        return !empty($this->screenshots);
    }

    public function deletePreviewImage(): void
    {
        if ($this->preview_image && storageProvider()) {
            removeFileFromStorage($this->preview_image);
        }
    }

    public function deleteScreenshots(): void
    {
        if (!$this->screenshots || !storageProvider()) {
            return;
        }

        foreach ($this->screenshots as $screenshot) {
            removeFileFromStorage($screenshot);
        }
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function exchangeApiKey(): BelongsTo
    {
        return $this->belongsTo(ExchangeApiKey::class);
    }

    public function exchangeAccount(): BelongsTo
    {
        return $this->belongsTo(ExchangeApiKey::class, 'exchange_api_key_id'); // Aliased for simpler refactoring
    }

    public function symbolRecord(): BelongsTo
    {
        return $this->belongsTo(Symbol::class, 'symbol_id');
    }

    public function positions(): HasMany
    {
        return $this->hasMany(BotPosition::class);
    }

    public function executionTargets(): HasMany
    {
        return $this->hasMany(BotExecutionTarget::class);
    }

    public function enabledExecutionTargets(): HasMany
    {
        return $this->executionTargets()->where('enabled', true);
    }

    public function currentExecutionTarget(): ?BotExecutionTarget
    {
        return $this->relationLoaded('executionTargetContext')
            ? $this->getRelation('executionTargetContext')
            : null;
    }

    public function executionTargetId(): ?int
    {
        return $this->currentExecutionTarget()?->id;
    }

    public function forExecutionTarget(BotExecutionTarget $target): self
    {
        $context = clone $this;
        $target->loadMissing('exchangeApiKey.exchange');
        $context->setRelation('executionTargetContext', $target);
        $context->setRelation('exchangeApiKey', $target->exchangeApiKey);
        $context->forceFill([
            'exchange_api_key_id' => $target->exchange_api_key_id,
            'investment_type' => $target->investment_type,
            'compounding_percentage' => $target->compounding_percentage,
            'order_size' => $target->order_size,
            'leverage' => $target->leverage,
            'is_live' => (bool) $target->exchangeApiKey?->is_live,
            'position_sync_state' => $target->position_sync_state,
            'inherited_position_type' => $target->inherited_position_type,
            'bot_opened' => $target->bot_opened,
            'bot_closed' => $target->bot_closed,
        ]);
        $context->syncOriginalAttributes([
            'exchange_api_key_id',
            'investment_type',
            'compounding_percentage',
            'order_size',
            'leverage',
            'is_live',
            'position_sync_state',
            'inherited_position_type',
            'bot_opened',
            'bot_closed',
        ]);

        return $context;
    }

    public function scheduledActions(): HasMany
    {
        return $this->hasMany(BotScheduledAction::class);
    }

    /**
     * Historical trades imported from TradingView for public performance only.
     */
    public function importedTrades(): HasMany
    {
        return $this->hasMany(BotImportedTrade::class);
    }

    public function syntheticCopiers(): HasMany
    {
        return $this->hasMany(PublicBotSyntheticCopier::class);
    }

    public function activePosition(): HasOne
    {
        $targetId = $this->executionTargetId();

        return $this->hasOne(BotPosition::class)->ofMany(['id' => 'max'], function (Builder $query) use ($targetId) {
            $query->whereNull('price_exit')->whereNull('close_source');

            if ($targetId) {
                $query->where('bot_execution_target_id', $targetId);
            }
        });
    }

    public function scopeNeedsSlTpEvaluation(Builder $query): Builder
    {
        return $query->where(function (Builder $query) {
            $query->where('sl_tp_active', true)
                ->orWhereHas('activePosition', function (Builder $positionQuery) {
                    $positionQuery->whereNotNull('sl_tp_config');
                });
        });
    }

    public function histories(): HasMany
    {
        return $this->hasMany(BotHistory::class);
    }

    public function webhookEvents(): HasMany
    {
        return $this->hasMany(BotWebhookEvent::class);
    }

    public function leverageHistories(): HasMany
    {
        return $this->hasMany(BotLeverageHistory::class);
    }

    public function orderSizeHistories(): HasMany
    {
        return $this->hasMany(BotOrderSizeHistory::class);
    }

    public function initialMarginHistories(): HasMany
    {
        return $this->hasMany(BotInitialMarginHistory::class);
    }

    public function cumulativePnlEntries(): HasMany
    {
        return $this->hasMany(BotCumulativePnl::class);
    }

    public function parentBot(): BelongsTo
    {
        return $this->belongsTo(Bot::class, 'parent_bot_id');
    }

    public function childBots(): HasMany
    {
        return $this->hasMany(Bot::class, 'parent_bot_id');
    }

    public function share(): BelongsTo
    {
        return $this->belongsTo(BotShare::class, 'share_id');
    }

    public function shares(): HasMany
    {
        return $this->hasMany(BotShare::class, 'parent_bot_id');
    }

    public function activeShares(): HasMany
    {
        return $this->shares()->where('status', 'active');
    }

    public function copiers(): HasMany
    {
        return $this->hasMany(BotCopier::class, 'parent_bot_id');
    }

    public function activeCopiers(): HasMany
    {
        return $this->copiers()->where('status', 'active');
    }

    public function getMarketplaceCopiersCountAttribute(): int
    {
        return (int) ($this->attributes['active_copiers_count'] ?? 0)
            + (int) ($this->attributes['synthetic_copiers_count'] ?? 0);
    }

    public function isActive(): bool
    {
        return $this->status;
    }

    public function entryDirectionRestriction(string $positionType): ?string
    {
        $direction = $this->entry_direction ?? 'both';

        return $direction === 'both' || $direction === $positionType
            ? null
            : (isset(self::ENTRY_DIRECTIONS[$direction])
                ? 'This bot is set to ' . self::ENTRY_DIRECTIONS[$direction] . '.'
                : 'This bot has an invalid entry direction setting.');
    }

    public function executionCutoffRestriction(?CarbonInterface $at = null): ?string
    {
        if (!$this->execution_end_date) {
            return null;
        }

        $cutoff = CarbonImmutable::parse($this->execution_end_date, $this->execution_end_timezone ?? 'UTC')
            ->addDay()->startOfDay();

        return ($at ?? now())->greaterThanOrEqualTo($cutoff) ? self::EXECUTION_CUTOFF_MESSAGE : null;
    }

    public function entryRestriction(string $positionType): ?string
    {
        return $this->executionCutoffRestriction() ?? $this->entryDirectionRestriction($positionType);
    }

    public function entryExecutionUsage(): array
    {
        if (!$this->entry_execution_tracking_started_at) {
            return ['completed' => 0, 'occupied' => 0];
        }

        $confirmed = [BotOrderExecution::STATUS_EXCHANGE_FULFILLED, BotOrderExecution::STATUS_COMPLETED];
        $batches = BotOrderExecution::query()->where('bot_id', $this->id)
            ->whereNotNull('entry_batch_key')->where('status', '!=', BotOrderExecution::STATUS_FAILED);
        $usage = $batches->toBase()->selectRaw(
            'COUNT(DISTINCT entry_batch_key) AS occupied, '
            . 'COUNT(DISTINCT CASE WHEN status IN (?, ?) THEN entry_batch_key END) AS completed',
            $confirmed
        )->first();

        return ['completed' => (int) $usage->completed, 'occupied' => (int) $usage->occupied];
    }

    public function entryExecutionLimitRestriction(?string $batchKey = null, ?array $usage = null): ?string
    {
        if ($this->entry_execution_limit === null) {
            return null;
        }

        $usage ??= $this->entryExecutionUsage();
        if ($usage['occupied'] < $this->entry_execution_limit) {
            return null;
        }

        if ($batchKey && BotOrderExecution::query()->where('bot_id', $this->id)->where('entry_batch_key', $batchKey)
            ->where('status', '!=', BotOrderExecution::STATUS_FAILED)->exists()) {
            return null;
        }

        return $usage['completed'] >= $this->entry_execution_limit
            ? self::ENTRY_LIMIT_MESSAGE
            : self::ENTRY_LIMIT_PENDING_MESSAGE;
    }

    public function isAwaitingFlat(): bool
    {
        return (string) $this->position_sync_state === self::POSITION_SYNC_AWAITING_FLAT;
    }

    public function isWebhookVerified(): bool
    {
        return true;
    }

    public function normalizedMarginMode(): ?string
    {
        $marginMode = strtolower(trim((string) $this->margin_mode));

        return in_array($marginMode, self::MARGIN_MODES, true)
            ? $marginMode
            : null;
    }

    public function hasReviewedMarginMode(): bool
    {
        return $this->normalizedMarginMode() !== null;
    }

    public function usesCrossMargin(): bool
    {
        return $this->normalizedMarginMode() === self::MARGIN_MODE_CROSS;
    }

    public function usesIsolatedMargin(): bool
    {
        return $this->normalizedMarginMode() === self::MARGIN_MODE_ISOLATED;
    }

    public function requiresWebhookConnectionTest(): bool
    {
        return false;
    }

    protected function looksLikeLegacyPlainWebhookToken(string $value): bool
    {
        return preg_match('/^[A-Za-z0-9]{24,128}$/', trim($value)) === 1;
    }
}
