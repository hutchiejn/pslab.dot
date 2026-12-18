<?php

namespace App\Services;

use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Notifications\Subscriptions\PendingFeatureChangesAppliedNotification;
use App\Notifications\Subscriptions\PendingFeatureChangesScheduledNotification;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

class PendingFeatureChangeService
{
    /**
     * Supported top-level feature keys. Consumers (ScriptAccessService, dashboards,
     * etc.) read these from Subscription::pending_feature_changes after this
     * service has scheduled or applied them.
     */
    public const FEATURE_KEYS = [
        'scripts',
        'custom_features',
        'allowed_exchange_ids',
        'max_active_bots',
        'max_margin_per_bot',
        'allow_bot_sharing',
        'max_tradingview_usernames',
        'advertisements',
    ];

    public function __construct(
        protected ScriptAccessService $scriptAccessService
    ) {
    }

    /**
     * Compare an old vs new plan snapshot and schedule the *removals* for every
     * active subscriber so they keep grandfathered access until renewal.
     *
     * Additions are intentionally NOT scheduled here — the PlanScriptChangeService
     * already applies additions immediately + notifies. This service covers the
     * grandfathering half of the requirement.
     *
     * @param Plan $plan
     * @param array<string, array{was:array, now:array}> $changes
     */
    public function scheduleForPlanChange(Plan $plan, array $changes): void
    {
        $hasRemovals = false;
        foreach ($changes as $featureKey => $diff) {
            if (!in_array($featureKey, self::FEATURE_KEYS, true)) {
                continue;
            }
            $removed = array_values(array_diff(
                $this->normalizeArray($diff['was'] ?? []),
                $this->normalizeArray($diff['now'] ?? [])
            ));
            if (!empty($removed)) {
                $hasRemovals = true;
                break;
            }
        }

        if (!$hasRemovals) {
            return;
        }

        Subscription::query()
            ->where('plan_id', $plan->id)
            ->where('status', Subscription::STATUS_ACTIVE)
            ->with('user')
            ->chunkById(200, function ($subscriptions) use ($plan, $changes) {
                foreach ($subscriptions as $subscription) {
                    $this->scheduleForSubscription($subscription, $plan, $changes);
                }
            });
    }

    public function scheduleForSubscription(
        Subscription $subscription,
        Plan $plan,
        array $changes
    ): ?Subscription {
        $effectiveChanges = $this->mergeWithExistingChanges(
            $subscription,
            $changes
        );

        if (empty($effectiveChanges)) {
            return null;
        }

        $applyAt = $this->resolveApplyAt($subscription);

        $subscription->forceFill([
            'pending_feature_changes' => $effectiveChanges,
            'pending_feature_changes_apply_at' => $applyAt,
            'pending_feature_changes_applied_at' => null,
        ])->save();

        $subscription->user?->notify(new PendingFeatureChangesScheduledNotification(
            $subscription,
            $plan,
            $effectiveChanges,
            $applyAt
        ));

        return $subscription;
    }

    /**
     * Sweep — find subscriptions whose pending changes are now due and enforce them.
     */
    public function applyDueChanges(int $chunkSize = 100): int
    {
        $processed = 0;

        Subscription::query()
            ->whereNotNull('pending_feature_changes')
            ->whereNull('pending_feature_changes_applied_at')
            ->whereNotNull('pending_feature_changes_apply_at')
            ->where('pending_feature_changes_apply_at', '<=', Carbon::now())
            ->where('status', Subscription::STATUS_ACTIVE)
            ->with(['plan', 'user'])
            ->chunkById($chunkSize, function ($subscriptions) use (&$processed) {
                foreach ($subscriptions as $subscription) {
                    try {
                        $this->applyForSubscription($subscription);
                        $processed++;
                    } catch (\Throwable $e) {
                        Log::error('Failed to apply pending feature changes for subscription', [
                            'subscription_id' => $subscription->id,
                            'user_id' => $subscription->user_id,
                            'error' => $e->getMessage(),
                        ]);
                    }
                }
            });

        return $processed;
    }

    public function applyForSubscription(Subscription $subscription): void
    {
        $subscription->loadMissing(['plan', 'user']);

        if (!$subscription->plan || !$subscription->user) {
            return;
        }

        $pending = (array) $subscription->pending_feature_changes;

        $subscription->clearPendingFeatureChanges();

        try {
            $this->scriptAccessService->synchronizeWithSubscription($subscription->user_id);
        } catch (\Throwable $e) {
            Log::warning('Failed to synchronize script access after applying pending feature changes', [
                'subscription_id' => $subscription->id,
                'error' => $e->getMessage(),
            ]);
        }

        $subscription->user->notify(new PendingFeatureChangesAppliedNotification(
            $subscription->fresh(['plan']),
            $pending
        ));
    }

    /**
     * Build a diff payload from the current plan vs the previous values a caller
     * passes in. This is the helper used by PlanController-style callers that
     * already track old/new plan fields.
     *
     * @param Plan $plan
     * @param array $oldValues keyed by feature key (scripts, custom_features, allowed_exchange_ids, ...)
     * @return array<string, array{was:array, now:array}>
     */
    public function buildChangesFromSnapshot(Plan $plan, array $oldValues): array
    {
        $changes = [];

        if (array_key_exists('scripts', $oldValues)) {
            $changes['scripts'] = [
                'was' => $this->normalizeArray($oldValues['scripts']),
                'now' => $this->normalizeArray($plan->scripts ?? []),
            ];
        }

        if (array_key_exists('custom_features', $oldValues)) {
            $changes['custom_features'] = [
                'was' => $this->normalizeArray($oldValues['custom_features']),
                'now' => $this->normalizeArray($plan->custom_features ?? []),
            ];
        }

        if (array_key_exists('allowed_exchange_ids', $oldValues)) {
            $changes['allowed_exchange_ids'] = [
                'was' => $this->normalizeArray($oldValues['allowed_exchange_ids']),
                'now' => $this->normalizeArray($plan->getAllowedExchangeIds()),
            ];
        }

        return $changes;
    }

    protected function mergeWithExistingChanges(
        Subscription $subscription,
        array $newChanges
    ): array {
        $existing = (array) ($subscription->pending_feature_changes ?? []);
        $merged = $existing;

        foreach ($newChanges as $featureKey => $diff) {
            if (!in_array($featureKey, self::FEATURE_KEYS, true)) {
                continue;
            }

            $alreadyScheduled = $this->normalizeArray($existing[$featureKey] ?? []);
            $newlyRemoved = array_values(array_diff(
                $this->normalizeArray($diff['was'] ?? []),
                $this->normalizeArray($diff['now'] ?? [])
            ));

            $combined = array_values(array_unique(array_merge($alreadyScheduled, $newlyRemoved)));

            if (!empty($combined)) {
                $merged[$featureKey] = $combined;
            } else {
                unset($merged[$featureKey]);
            }
        }

        return $merged;
    }

    protected function resolveApplyAt(Subscription $subscription): Carbon
    {
        $candidate = $subscription->current_period_end_at
            ?? $subscription->expiry_at;

        if ($candidate instanceof Carbon) {
            return $candidate->copy()->greaterThan(Carbon::now())
                ? $candidate->copy()
                : Carbon::now();
        }

        return Carbon::parse($candidate)->greaterThan(Carbon::now())
            ? Carbon::parse($candidate)
            : Carbon::now();
    }

    protected function normalizeArray(mixed $value): array
    {
        if ($value instanceof \Illuminate\Support\Collection) {
            $value = $value->all();
        }

        if (is_object($value) && method_exists($value, 'toArray')) {
            $value = $value->toArray();
        }

        if (!is_array($value)) {
            return [];
        }

        if (array_is_list($value)) {
            return collect($value)
                ->map(function ($entry) {
                    return is_scalar($entry) ? $entry : json_encode($entry);
                })
                ->values()
                ->all();
        }

        return collect($value)
            ->map(fn ($entry) => is_scalar($entry) ? $entry : json_encode($entry))
            ->values()
            ->all();
    }
}
