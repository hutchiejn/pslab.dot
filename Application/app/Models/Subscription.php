<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Services\ScriptAccessService;
use Illuminate\Support\Facades\Schema;

class Subscription extends Model
{
    use HasFactory;

    public const STATUS_ACTIVE = 1;
    public const STATUS_CANCELLED = 0;
    public const EXPIRED_REASON_LEGACY = 'legacy_expired';
    public const EXPIRED_REASON_PAYMENT_GRACE = 'payment_grace_elapsed';
    public const EXPIRED_REASON_STRIPE_UNPAID = 'stripe_unpaid';
    public const EXPIRED_REASON_STRIPE_CANCELED = 'stripe_canceled';
    public const EXPIRED_REASON_STRIPE_TRIAL_ENDED = 'stripe_trial_ended';

    public const SOURCE_PAID = 'paid';
    public const SOURCE_MANUAL = 'manual';
    public const SOURCE_GIFT = 'gift';
    public const SOURCE_PROMO = 'promo';
    public const SOURCE_MIGRATION = 'migration';

    protected static array $columnAvailabilityCache = [];

    /**
     * The "booted" method of the model.
     */
    protected static function booted()
    {
        static::deleting(function ($subscription) {
            try {
                if ($subscription->isExpired()) {
                    $scriptAccessService = app(ScriptAccessService::class);
                    $scriptAccessService->handleSubscriptionExpirationForSubscription($subscription);
                }
            } catch (\Exception $e) {
                \Log::error('Failed to preserve expired TradingView access before subscription deletion', [
                    'subscription_id' => $subscription->id,
                    'user_id' => $subscription->user_id,
                    'error' => $e->getMessage()
                ]);
            }
        });

        // Listen for subscription updates to synchronize script access
        static::updated(function ($subscription) {
            // Check if plan_id or status changed
            if ($subscription->wasChanged(['plan_id', 'status', 'expired_at', 'expiry_at'])) {
                try {
                    $scriptAccessService = app(ScriptAccessService::class);

                    if (static::wasReactivatedFromExpiredState($subscription)) {
                        $scriptAccessService->requeueRenewedTradingviewAccessForReview($subscription);
                    }

                    $scriptAccessService->synchronizeWithSubscription($subscription->user_id);
                } catch (\Exception $e) {
                    \Log::error('Failed to synchronize script access after subscription update', [
                        'subscription_id' => $subscription->id,
                        'user_id' => $subscription->user_id,
                        'error' => $e->getMessage()
                    ]);
                }
            }
        });

        // Listen for subscription creation to create initial script access records
        static::created(function ($subscription) {
            try {
                $scriptAccessService = app(ScriptAccessService::class);
                $scriptAccessService->synchronizeWithSubscription($subscription->user_id);
            } catch (\Exception $e) {
                \Log::error('Failed to synchronize script access after subscription creation', [
                    'subscription_id' => $subscription->id,
                    'user_id' => $subscription->user_id,
                    'error' => $e->getMessage()
                ]);
            }
        });

        // Listen for subscription deletion to remove script access
        static::deleted(function ($subscription) {
            try {
                $scriptAccessService = app(ScriptAccessService::class);
                $scriptAccessService->synchronizeWithSubscription($subscription->user_id);
            } catch (\Exception $e) {
                \Log::error('Failed to synchronize script access after subscription deletion', [
                    'subscription_id' => $subscription->id,
                    'user_id' => $subscription->user_id,
                    'error' => $e->getMessage()
                ]);
            }
        });
    }

    public function scopeExpired($query)
    {
        $query->notFree()
            ->where(function ($expiredQuery) {
                if (self::hasLifecycleColumn('expired_at')) {
                    $expiredQuery->whereNotNull('expired_at')
                        ->orWhere(function ($legacyQuery) {
                            $legacyQuery->whereNull('stripe_subscription_id')
                                ->where('status', self::STATUS_ACTIVE)
                                ->where('expiry_at', '<', Carbon::now());
                        });

                    return;
                }

                $expiredQuery->whereNull('stripe_subscription_id')
                    ->where('status', self::STATUS_ACTIVE)
                    ->where('expiry_at', '<', Carbon::now());
            });
    }

    public function isExpired()
    {
        if (self::hasLifecycleColumn('expired_at') && !is_null($this->expired_at)) {
            return true;
        }

        if ($this->isStripeManaged()) {
            return false;
        }

        return $this->status == self::STATUS_ACTIVE &&
        $this->plan &&
        !$this->plan->isFree() &&
        $this->expiry_at < Carbon::now();
    }

    public function scopeOverdue($query)
    {
        $query->whereNotNull('stripe_subscription_id')
            ->where('status', self::STATUS_ACTIVE)
            ->where('stripe_status', 'past_due');

        if (self::hasLifecycleColumn('expired_at')) {
            $query->whereNull('expired_at');
        }

        return $query;
    }

    public function isOverdue(): bool
    {
        return $this->isStripeManaged()
            && $this->status == self::STATUS_ACTIVE
            && $this->stripe_status === 'past_due'
            && !$this->isExpired();
    }

    public function isBillingRecoveryRequired(): bool
    {
        if (!$this->isStripeManaged() || $this->isCancelScheduled()) {
            return false;
        }

        if ($this->isPaymentActionRequired()) {
            return true;
        }

        if ($this->isOverdue()) {
            return true;
        }

        return $this->isExpired() && in_array($this->expired_reason, [
            self::EXPIRED_REASON_PAYMENT_GRACE,
            self::EXPIRED_REASON_STRIPE_UNPAID,
        ], true);
    }

    public function isInGracePeriod(): bool
    {
        if (!$this->isOverdue()) {
            return false;
        }

        if (is_null($this->grace_ends_at)) {
            return true;
        }

        return Carbon::now()->lt($this->grace_ends_at);
    }

    public function getGracePeriodDays(): int
    {
        return (int) (settings('subscription')->stripe_grace_period ?? 7);
    }

    public function scopeIsAboutToExpire($query)
    {
        $now = Carbon::now();
        $expiryThreshold = self::reminderWindowEnd($now);
        return $query->whereHas('plan', function ($planQuery) {
            $planQuery->where('is_free', false);
        })->where('status', self::STATUS_ACTIVE)
            ->where(function ($query) use ($now, $expiryThreshold) {
                $query->where(function ($legacyQuery) use ($now, $expiryThreshold) {
                    $legacyQuery->whereNull('stripe_subscription_id')
                        ->where('expiry_at', '>', $now)
                        ->where('expiry_at', '<', $expiryThreshold);
                })->orWhere(function ($stripeQuery) use ($now, $expiryThreshold) {
                    $stripeQuery->whereNotNull('stripe_subscription_id')
                        ->where('cancel_at_period_end', true)
                        ->where('current_period_end_at', '>', $now)
                        ->where('current_period_end_at', '<', $expiryThreshold);

                    if (self::hasLifecycleColumn('expired_at')) {
                        $stripeQuery->whereNull('expired_at');
                    }
                });
            });
    }

    public function isAboutToExpire()
    {
        if (!$this->plan || $this->plan->isFree()) {
            return false;
        }

        if ($this->isExpired() || $this->isOverdue()) {
            return false;
        }

        if ($this->isStripeManaged() && !$this->isCancelScheduled()) {
            return false;
        }

        $reminderDate = $this->getReminderDate();

        if (!$reminderDate) {
            return false;
        }

        $expiry = Carbon::parse($reminderDate);
        $now = Carbon::now();
        $expiryThreshold = self::reminderWindowEnd($now);

        return $now->lt($expiry) && $expiry->lt($expiryThreshold);
    }

    /** Whole days remaining, preserving the reminder threshold across Carbon versions. */
    private static function reminderWindowEnd(Carbon $now): Carbon
    {
        return $now->copy()->addDays((int) settings('subscription')->about_to_expire_reminder + 1);
    }

    public function scopeFree($query)
    {
        $query->whereHas('plan', function ($query) {
            $query->where('is_free', true);
        });
    }

    public function scopeNotFree($query)
    {
        $query->whereHas('plan', function ($query) {
            $query->where('is_free', false);
        });
    }

    public function isFree()
    {
        return $this->plan ? $this->plan->isFree() : false;
    }

    public function scopeActive($query)
    {
        $query->where('status', self::STATUS_ACTIVE)
            ->where(function ($query) {
                $query->where(function ($legacyQuery) {
                    $legacyQuery->whereNull('stripe_subscription_id')
                        ->where('expiry_at', '>', Carbon::now());
                })->orWhere(function ($stripeQuery) {
                    $stripeQuery->whereNotNull('stripe_subscription_id')
                        ->whereIn('stripe_status', ['active', 'trialing', 'past_due']);
                });
            });

        if (self::hasLifecycleColumn('expired_at')) {
            $query->whereNull('expired_at');
        }
    }

    public function isActive()
    {
        if ($this->status != self::STATUS_ACTIVE || $this->isExpired()) {
            return false;
        }

        if ($this->isStripeManaged()) {
            return in_array($this->stripe_status, ['active', 'trialing', 'past_due'], true);
        }

        return $this->expiry_at > Carbon::now();
    }

    public function scopeCancelled($query)
    {
        $query->where('status', self::STATUS_CANCELLED);

        if (self::hasLifecycleColumn('expired_at')) {
            $query->whereNull('expired_at');
        }
    }

    public function isCancelled()
    {
        return $this->status == self::STATUS_CANCELLED && !$this->isExpired();
    }

    public function scopeAboutToExpireReminderNotSent($query)
    {
        return $query->where('about_to_expire_reminder', false);
    }

    public function scopeExpiredReminderNotSent($query)
    {
        return $query->where('expired_reminder', false);
    }

    /**
     * The attributes that are mass assignable.
     *
     * @var string[]
     */
    protected $fillable = [
        'user_id',
        'plan_id',
        'stripe_subscription_id',
        'stripe_subscription_item_id',
        'stripe_price_id',
        'stripe_status',
        'generated_images',
        'status',
        'expiry_at',
        'current_period_start_at',
        'current_period_end_at',
        'cancel_at_period_end',
        'cancel_at',
        'canceled_at',
        'ended_at',
        'overdue_started_at',
        'grace_ends_at',
        'expired_at',
        'expired_reason',
        'expired_admin_notified_at',
        'latest_invoice_id',
        'default_payment_method_id',
        'billing_action_required_at',
        'billing_action_required_invoice_id',
        'billing_recovery_reminder_last_sent_at',
        'billing_recovery_reminder_count',
        'bot_limits_enforce_after',
        'bot_limits_enforced_at',
        'bot_limits_blocked_due_to_open_positions_at',
        'bot_sharing_grandfathered_until',
        'about_to_expire_reminder',
        'expired_reminder',
        'is_viewed',
        'subscription_source',
        'pending_feature_changes',
        'pending_feature_changes_apply_at',
        'pending_feature_changes_applied_at',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array
     */
    protected $casts = [
        'expiry_at' => 'datetime',
        'current_period_start_at' => 'datetime',
        'current_period_end_at' => 'datetime',
        'stripe_trial_start_at' => 'datetime',
        'stripe_trial_end_at' => 'datetime',
        'cancel_at_period_end' => 'boolean',
        'cancel_at' => 'datetime',
        'canceled_at' => 'datetime',
        'ended_at' => 'datetime',
        'overdue_started_at' => 'datetime',
        'grace_ends_at' => 'datetime',
        'expired_at' => 'datetime',
        'expired_admin_notified_at' => 'datetime',
        'billing_action_required_at' => 'datetime',
        'billing_recovery_reminder_last_sent_at' => 'datetime',
        'bot_limits_enforce_after' => 'datetime',
        'bot_limits_enforced_at' => 'datetime',
        'bot_limits_blocked_due_to_open_positions_at' => 'datetime',
        'bot_sharing_grandfathered_until' => 'datetime',
        'pending_feature_changes_apply_at' => 'datetime',
        'pending_feature_changes_applied_at' => 'datetime',
        'pending_feature_changes' => 'array',
        'generated_images' => 'int',
        'billing_recovery_reminder_count' => 'int',
    ];

    /**
     * Relationships
     */
    public function user()
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }

    public function plan()
    {
        return $this->belongsTo(Plan::class, 'plan_id', 'id');
    }

    public function isStripeManaged(): bool
    {
        return !$this->isFree() && !empty($this->stripe_subscription_id);
    }

    public function isCancelScheduled(): bool
    {
        return $this->isStripeManaged()
            && $this->status == self::STATUS_ACTIVE
            && (bool) $this->cancel_at_period_end;
    }

    public function getReminderDate()
    {
        if ($this->isCancelScheduled() && $this->current_period_end_at) {
            return $this->current_period_end_at;
        }

        return $this->expiry_at;
    }

    public function getEffectiveAccessEndDate()
    {
        if ($this->isExpired()) {
            return $this->expired_at;
        }

        if ($this->isOverdue() && $this->grace_ends_at) {
            return $this->grace_ends_at;
        }

        if ($this->isCancelScheduled() && $this->current_period_end_at) {
            return $this->current_period_end_at;
        }

        return $this->expiry_at;
    }

    public function isPaymentActionRequired(): bool
    {
        if (
            !$this->isStripeManaged()
            || !self::hasLifecycleColumn('billing_action_required_at')
            || is_null($this->billing_action_required_at)
        ) {
            return false;
        }

        if ($this->isExpired()) {
            return false;
        }

        return $this->status == self::STATUS_ACTIVE;
    }

    public function markOverdue(?Carbon $startedAt = null): void
    {
        if (!$this->isStripeManaged() || $this->isExpired()) {
            return;
        }

        $startedAt = $this->overdue_started_at ?: ($startedAt ?: Carbon::now());
        $updates = [];

        if (self::hasLifecycleColumn('overdue_started_at')) {
            $updates['overdue_started_at'] = $startedAt;
        }

        if (self::hasLifecycleColumn('grace_ends_at')) {
            $updates['grace_ends_at'] = $this->grace_ends_at ?: $startedAt->copy()->addDays($this->getGracePeriodDays());
        }

        if (!empty($updates)) {
            $this->forceFill($updates);
        }
    }

    public function clearOverdueLifecycle(): void
    {
        $updates = [];

        foreach ([
            'overdue_started_at',
            'grace_ends_at',
            'expired_at',
            'expired_reason',
            'expired_admin_notified_at',
        ] as $column) {
            if (self::hasLifecycleColumn($column)) {
                $updates[$column] = null;
            }
        }

        if (!empty($updates)) {
            $this->forceFill($updates);
        }
    }

    public function markBillingActionRequired(?string $invoiceId = null, ?Carbon $actionRequiredAt = null): void
    {
        $updates = [];

        if (self::hasLifecycleColumn('billing_action_required_at')) {
            $updates['billing_action_required_at'] = $this->billing_action_required_at ?: ($actionRequiredAt ?: Carbon::now());
        }

        if (self::hasLifecycleColumn('billing_action_required_invoice_id')) {
            $updates['billing_action_required_invoice_id'] = $invoiceId ?: $this->billing_action_required_invoice_id;
        }

        if (!empty($updates)) {
            $this->forceFill($updates);
        }
    }

    public function clearBillingActionRequired(): void
    {
        $updates = [];

        foreach ([
            'billing_action_required_at',
            'billing_action_required_invoice_id',
        ] as $column) {
            if (self::hasLifecycleColumn($column)) {
                $updates[$column] = null;
            }
        }

        if (!empty($updates)) {
            $this->forceFill($updates);
        }
    }

    public function clearBillingRecoveryReminderState(): void
    {
        $updates = [];

        if (self::hasLifecycleColumn('billing_recovery_reminder_last_sent_at')) {
            $updates['billing_recovery_reminder_last_sent_at'] = null;
        }

        if (self::hasLifecycleColumn('billing_recovery_reminder_count')) {
            $updates['billing_recovery_reminder_count'] = 0;
        }

        if (!empty($updates)) {
            $this->forceFill($updates);
        }
    }

    public function markLocallyExpired(string $reason, ?Carbon $expiredAt = null): void
    {
        if (!self::hasLifecycleColumn('expired_at') || !self::hasLifecycleColumn('expired_reason')) {
            return;
        }

        if (!is_null($this->expired_at)) {
            return;
        }

        $this->forceFill([
            'expired_at' => $expiredAt ?: Carbon::now(),
            'expired_reason' => $reason,
        ]);
    }

    protected static function wasReactivatedFromExpiredState(self $subscription): bool
    {
        $subscription->loadMissing('plan');

        if (!$subscription->plan || $subscription->plan->isFree() || !$subscription->isActive()) {
            return false;
        }

        if (
            self::hasLifecycleColumn('expired_at')
            && !is_null($subscription->getOriginal('expired_at'))
        ) {
            return true;
        }

        $originalExpiryAt = $subscription->getOriginal('expiry_at');

        if (empty($originalExpiryAt)) {
            return false;
        }

        return Carbon::parse($originalExpiryAt)->lt(Carbon::now());
    }

    public static function hasLifecycleColumn(string $column): bool
    {
        $instance = new static();
        $connection = $instance->getConnectionName() ?: config('database.default');
        $cacheKey = $connection . '.' . $instance->getTable() . '.' . $column;

        if (array_key_exists($cacheKey, self::$columnAvailabilityCache)) {
            return self::$columnAvailabilityCache[$cacheKey];
        }

        try {
            self::$columnAvailabilityCache[$cacheKey] = Schema::connection($connection)->hasColumn($instance->getTable(), $column);
        } catch (\Throwable $e) {
            self::$columnAvailabilityCache[$cacheKey] = false;
        }

        return self::$columnAvailabilityCache[$cacheKey];
    }

    public function shouldEnforceBotPlanLimitsNow(): bool
    {
        if (!is_null($this->bot_limits_enforced_at)) {
            return true;
        }

        if (!is_null($this->bot_limits_blocked_due_to_open_positions_at)) {
            return true;
        }

        if (is_null($this->bot_limits_enforce_after)) {
            return true;
        }

        if (
            !is_null($this->current_period_start_at)
            && $this->current_period_start_at->greaterThanOrEqualTo($this->bot_limits_enforce_after)
        ) {
            return true;
        }

        return Carbon::now()->greaterThanOrEqualTo($this->bot_limits_enforce_after);
    }

    public function hasGrandfatheredBotSharingAccess(): bool
    {
        if (is_null($this->bot_sharing_grandfathered_until)) {
            return false;
        }

        if (
            !is_null($this->current_period_start_at)
            && $this->current_period_start_at->greaterThanOrEqualTo($this->bot_sharing_grandfathered_until)
        ) {
            return false;
        }

        return Carbon::now()->lt($this->bot_sharing_grandfathered_until);
    }

    public function getSubscriptionSource(): string
    {
        $raw = $this->subscription_source;

        if (empty($raw) && !empty($this->stripe_subscription_id)) {
            return self::SOURCE_PAID;
        }

        $known = [
            self::SOURCE_PAID,
            self::SOURCE_MANUAL,
            self::SOURCE_GIFT,
            self::SOURCE_PROMO,
            self::SOURCE_MIGRATION,
        ];

        return in_array($raw, $known, true) ? $raw : self::SOURCE_PAID;
    }

    public function isManualSubscription(): bool
    {
        return $this->getSubscriptionSource() === self::SOURCE_MANUAL;
    }

    public function hasPendingFeatureChanges(): bool
    {
        if (empty($this->pending_feature_changes)) {
            return false;
        }

        if (!is_null($this->pending_feature_changes_applied_at)) {
            return false;
        }

        return true;
    }

    public function pendingFeatureChangesInclude(string $featureKey): bool
    {
        if (!$this->hasPendingFeatureChanges()) {
            return false;
        }

        $changes = (array) $this->pending_feature_changes;

        return !empty($changes[$featureKey]);
    }

    public function getPendingFeatureChangeApplyMoment(): ?Carbon
    {
        if (!$this->hasPendingFeatureChanges()) {
            return null;
        }

        if ($this->pending_feature_changes_apply_at instanceof Carbon) {
            return $this->pending_feature_changes_apply_at->copy();
        }

        return null;
    }

    public function resolvePendingFeatureChangeDeadline(): Carbon
    {
        $moment = $this->getEffectiveAccessEndDate();

        if ($moment instanceof Carbon) {
            return $moment->copy();
        }

        return Carbon::now();
    }

    /**
     * Plan-field union that respects pending removals during the grace window.
     *
     * @param string $featureKey 'scripts' | 'custom_features' | 'allowed_exchange_ids' | 'max_active_bots' | ...
     * @return array
     */
    public function getEffectivePlanFeatureIds(string $featureKey): array
    {
        if (!$this->plan) {
            return [];
        }

        $raw = data_get($this->plan, $featureKey);

        if (is_object($raw) && method_exists($raw, 'toArray')) {
            $current = $raw->toArray();
        } elseif (is_array($raw)) {
            $current = $this->normalizeJsonArray($raw);
        } else {
            $current = [];
        }

        if (!$this->pendingFeatureChangesInclude($featureKey)) {
            return $current;
        }

        $pending = (array) $this->pending_feature_changes;
        $removed = $pending[$featureKey] ?? [];

        if (!is_array($removed)) {
            $removed = [];
        }

        return $this->mergeFeatureList($current, $removed);
    }

    protected function normalizeJsonArray(mixed $value): array
    {
        if ($value instanceof \Illuminate\Support\Collection) {
            $value = $value->all();
        }

        if (!is_array($value)) {
            return [];
        }

        return $value;
    }

    /**
     * @param array $current
     * @param array $preserved
     * @return array
     */
    protected function mergeFeatureList(array $current, array $preserved): array
    {
        $combined = $current;

        foreach ($preserved as $entry) {
            if (!in_array($entry, $combined, true)) {
                $combined[] = $entry;
            }
        }

        return $combined;
    }

    public function clearPendingFeatureChanges(): void
    {
        $updates = [
            'pending_feature_changes' => null,
            'pending_feature_changes_apply_at' => null,
            'pending_feature_changes_applied_at' => Carbon::now(),
        ];

        $this->forceFill($updates)->save();
    }

}
