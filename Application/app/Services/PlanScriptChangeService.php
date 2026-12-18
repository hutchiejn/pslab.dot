<?php

namespace App\Services;

use App\Models\Plan;
use App\Models\Script;
use App\Notifications\Plans\PlanScriptsAddedNotification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

class PlanScriptChangeService
{
    public function __construct(
        protected ScriptAccessService $scriptAccessService,
        protected PendingFeatureChangeService $pendingFeatureChangeService
    ) {
    }

    /**
     * @param Plan $plan
     * @param array $oldScriptIds
     * @param array $newScriptIds
     * @param array $additionalRemovedPlans Map of feature key => array of removed entries
     *        for non-script features we want to grandfather alongside script removals.
     *        Example: ['custom_features' => ['Priority Support']]
     */
    public function handle(
        Plan $plan,
        array $oldScriptIds,
        array $newScriptIds,
        array $additionalRemovedPlans = []
    ): void {
        $oldScriptIds = $this->normalizeScriptIds($oldScriptIds);
        $newScriptIds = $this->normalizeScriptIds($newScriptIds);

        $addedScriptIds = array_values(array_diff($newScriptIds, $oldScriptIds));
        $removedScriptIds = array_values(array_diff($oldScriptIds, $newScriptIds));

        if (empty($addedScriptIds) && empty($removedScriptIds) && empty($additionalRemovedPlans)) {
            return;
        }

        $activeSubscriptions = $plan->subscriptions()
            ->active()
            ->with('user')
            ->get();

        if ($activeSubscriptions->isEmpty()) {
            Log::info('Plan scripts changed without active subscribers', [
                'plan_id' => $plan->id,
                'added_script_ids' => $addedScriptIds,
                'removed_script_ids' => $removedScriptIds,
                'additional_removed_plans' => array_keys($additionalRemovedPlans),
            ]);

            return;
        }

        if (!empty($addedScriptIds)) {
            $this->synchronizeAddedScripts($plan, $activeSubscriptions, $addedScriptIds);
            $this->queueAddedScriptNotifications($plan, $addedScriptIds, $activeSubscriptions);
        }

        if (!empty($removedScriptIds) || !empty($additionalRemovedPlans)) {
            $this->scheduleGrandfatheredRemovals($plan, $removedScriptIds, $additionalRemovedPlans);
        }
    }

    protected function synchronizeAddedScripts(
        Plan $plan,
        Collection $activeSubscriptions,
        array $addedScriptIds
    ): void {
        $userIds = $activeSubscriptions->pluck('user_id')
            ->filter()
            ->map(fn ($userId) => (int) $userId)
            ->unique()
            ->values();

        foreach ($userIds as $userId) {
            try {
                $this->scriptAccessService->synchronizeWithSubscription($userId);
            } catch (\Throwable $exception) {
                Log::error('Failed to synchronize script access after plan script change', [
                    'plan_id' => $plan->id,
                    'user_id' => $userId,
                    'added_script_ids' => $addedScriptIds,
                    'error' => $exception->getMessage(),
                ]);
            }
        }

        Log::info('Processed plan script addition access synchronization', [
            'plan_id' => $plan->id,
            'user_ids' => $userIds->all(),
            'added_script_ids' => $addedScriptIds,
        ]);
    }

    protected function scheduleGrandfatheredRemovals(
        Plan $plan,
        array $removedScriptIds,
        array $additionalRemovedPlans
    ): void {
        $changes = [];

        if (!empty($removedScriptIds)) {
            $changes['scripts'] = [
                'was' => $removedScriptIds,
                'now' => [],
            ];
        }

        foreach ($additionalRemovedPlans as $featureKey => $entries) {
            $entries = collect($entries)->map(fn ($entry) => is_numeric($entry) ? (int) $entry : $entry)->all();
            $changes[$featureKey] = [
                'was' => $entries,
                'now' => [],
            ];
        }

        $this->pendingFeatureChangeService->scheduleForPlanChange($plan, $changes);
    }

    protected function queueAddedScriptNotifications(
        Plan $plan,
        array $addedScriptIds,
        Collection $activeSubscriptions
    ): void {
        $addedScripts = Script::enabled()
            ->whereIn('id', $addedScriptIds)
            ->whereNotNull('slug')
            ->where('slug', '!=', '')
            ->orderBy('name')
            ->get(['id', 'name', 'slug', 'type']);

        if ($addedScripts->isEmpty()) {
            Log::warning('Skipping new plan script notification because no enabled scripts were found', [
                'plan_id' => $plan->id,
                'added_script_ids' => $addedScriptIds,
            ]);

            return;
        }

        $users = $activeSubscriptions->map(fn ($subscription) => $subscription->user)
            ->filter()
            ->unique('id')
            ->values();

        if ($users->isEmpty()) {
            Log::warning('Skipping new plan script notification because no subscribed users were found', [
                'plan_id' => $plan->id,
                'script_ids' => $addedScripts->pluck('id')->all(),
            ]);

            return;
        }

        foreach ($users as $user) {
            try {
                $user->notify(new PlanScriptsAddedNotification($plan, $addedScripts));
            } catch (\Throwable $exception) {
                Log::error('Failed to queue new plan script notification', [
                    'plan_id' => $plan->id,
                    'user_id' => $user->id,
                    'script_ids' => $addedScripts->pluck('id')->all(),
                    'error' => $exception->getMessage(),
                ]);
            }
        }

        Log::info('Queued new plan script notifications', [
            'plan_id' => $plan->id,
            'user_ids' => $users->pluck('id')->all(),
            'script_ids' => $addedScripts->pluck('id')->all(),
        ]);
    }

    protected function normalizeScriptIds(array $scriptIds): array
    {
        return collect($scriptIds)
            ->map(fn ($scriptId) => is_numeric($scriptId) ? (int) $scriptId : null)
            ->filter(fn ($scriptId) => $scriptId !== null && $scriptId > 0)
            ->unique()
            ->values()
            ->all();
    }
}
