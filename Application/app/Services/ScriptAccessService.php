<?php

namespace App\Services;

use App\Models\TradingviewUsername;
use App\Models\User;
use App\Models\UserPlanPinescriptAccess;
use App\Models\Script;
use App\Models\Subscription;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ScriptAccessService
{
    protected array $stripeLifecycleNowCache = [];

    /**
     * Create pending script access records for a TradingView username
     * 
     * @param TradingviewUsername $tradingviewUsername
     * @return void
     * @throws \Exception
     */
    public function createPendingAccessRecords(TradingviewUsername $tradingviewUsername)
    {
        $user = $tradingviewUsername->user;
        
        if (!$user->subscription || !$user->subscription->plan) {
            throw new \Exception('User must have an active subscription with a plan.');
        }

        $planScripts = $user->subscription->getEffectivePlanFeatureIds('scripts');
        
        if (empty($planScripts)) {
            return; // No scripts in plan, nothing to create
        }

        // Validate that all script IDs exist and are enabled
        $validScriptIds = Script::whereIn('id', $planScripts)->enabled()->pluck('id')->toArray();
        
        if (count($validScriptIds) !== count($planScripts)) {
            $invalidIds = array_diff($planScripts, $validScriptIds);
            Log::warning('Invalid or disabled script IDs found in plan', [
                'plan_id' => $user->subscription->plan->id,
                'invalid_ids' => $invalidIds
            ]);
        }

        $accessRecords = [];
        foreach ($validScriptIds as $scriptId) {
            $accessRecords[] = [
                'user_id' => $user->id,
                'tradingview_username_id' => $tradingviewUsername->id,
                'script_id' => $scriptId,
                'status' => UserPlanPinescriptAccess::STATUS_PENDING,
                'created_at' => now(),
                'updated_at' => now()
            ];
        }

        if (!empty($accessRecords)) {
            // Use insert ignore to prevent duplicates
            DB::table('user_plan_pinescript_access')->insertOrIgnore($accessRecords);
        }
    }

    /**
     * Update script access permissions
     * 
     * @param TradingviewUsername $tradingviewUsername
     * @param array $scriptAccess Array of script_id => status ('granted'|'declined')
     * @return void
     * @throws \Exception
     */
    public function updateScriptAccess(TradingviewUsername $tradingviewUsername, array $scriptAccess)
    {
        $user = $tradingviewUsername->user;
        
        // Validate that user has subscription and plan
        if (!$user->subscription || !$user->subscription->plan) {
            throw new \Exception('User must have an active subscription with a plan.');
        }

        $planScripts = $user->subscription->getEffectivePlanFeatureIds('scripts');
        
        foreach ($scriptAccess as $scriptId => $status) {
            // Validate script is in user's plan
            if (!in_array($scriptId, $planScripts)) {
                throw new \Exception("Script ID {$scriptId} is not included in user's subscription plan.");
            }
            
            // Validate script exists and is enabled
            if (!Script::where('id', $scriptId)->enabled()->exists()) {
                throw new \Exception("Script with ID {$scriptId} does not exist or is disabled.");
            }
            
            // Validate status value
            if (!in_array($status, ['granted', 'declined', 'pending'])) {
                throw new \Exception("Invalid status '{$status}'. Must be 'granted', 'declined', or 'pending'.");
            }

            $statusValue = $status === 'granted' ? 
                UserPlanPinescriptAccess::STATUS_GRANTED : 
                ($status === 'declined' ? UserPlanPinescriptAccess::STATUS_DECLINED : UserPlanPinescriptAccess::STATUS_PENDING);

            UserPlanPinescriptAccess::updateOrCreate(
                [
                    'user_id' => $tradingviewUsername->user_id,
                    'tradingview_username_id' => $tradingviewUsername->id,
                    'script_id' => $scriptId
                ],
                [
                    'status' => $statusValue
                ]
            );
        }
    }

    /**
     * Bulk update script access permissions for all scripts in user's plan
     * 
     * @param TradingviewUsername $tradingviewUsername
     * @param string $action 'grant' or 'decline'
     * @return int Number of records updated
     * @throws \Exception
     */
    public function bulkUpdateScriptAccess(TradingviewUsername $tradingviewUsername, string $action)
    {
        $user = $tradingviewUsername->user;
        
        // Validate that user has subscription and plan
        if (!$user->subscription || !$user->subscription->plan) {
            throw new \Exception('User must have an active subscription with a plan.');
        }

        // Validate action
        if (!in_array($action, ['grant', 'decline'])) {
            throw new \Exception("Invalid action '{$action}'. Must be 'grant' or 'decline'.");
        }

        $planScripts = $user->subscription->getEffectivePlanFeatureIds('scripts');
        
        if (empty($planScripts)) {
            return 0; // No scripts in plan
        }

        // Validate that all script IDs exist and are enabled
        $validScriptIds = Script::whereIn('id', $planScripts)->enabled()->pluck('id')->toArray();
        
        if (count($validScriptIds) !== count($planScripts)) {
            $invalidIds = array_diff($planScripts, $validScriptIds);
            Log::warning('Invalid or disabled script IDs found in plan during bulk update', [
                'plan_id' => $user->subscription->plan->id,
                'invalid_ids' => $invalidIds
            ]);
        }

        $statusValue = $action === 'grant' ? 
            UserPlanPinescriptAccess::STATUS_GRANTED : 
            UserPlanPinescriptAccess::STATUS_DECLINED;

        $updatedCount = 0;

        // Update or create access records for all valid scripts
        foreach ($validScriptIds as $scriptId) {
            $accessRecord = UserPlanPinescriptAccess::updateOrCreate(
                [
                    'user_id' => $user->id,
                    'tradingview_username_id' => $tradingviewUsername->id,
                    'script_id' => $scriptId
                ],
                [
                    'status' => $statusValue
                ]
            );
            
            $updatedCount++;
        }

        Log::info('Bulk updated script access', [
            'tradingview_username_id' => $tradingviewUsername->id,
            'username' => $tradingviewUsername->username,
            'action' => $action,
            'updated_count' => $updatedCount
        ]);

        return $updatedCount;
    }

    /**
     * Check if TradingView username can be approved
     * 
     * @param TradingviewUsername $tradingviewUsername
     * @return bool
     */
    public function canApprove(TradingviewUsername $tradingviewUsername)
    {
        $grantedCount = $tradingviewUsername->scriptAccess()
            ->where('status', UserPlanPinescriptAccess::STATUS_GRANTED)
            ->count();

        return $grantedCount > 0;
    }

    /**
     * Get script access summary for a TradingView username
     * 
     * @param TradingviewUsername $tradingviewUsername
     * @return array
     */
    public function getAccessSummary(TradingviewUsername $tradingviewUsername)
    {
        $accessRecords = $tradingviewUsername->scriptAccess()
            ->with('script')
            ->get();

        return [
            'total' => $accessRecords->count(),
            'granted' => $accessRecords->where('status', UserPlanPinescriptAccess::STATUS_GRANTED)->count(),
            'declined' => $accessRecords->where('status', UserPlanPinescriptAccess::STATUS_DECLINED)->count(),
            'pending' => $accessRecords->where('status', UserPlanPinescriptAccess::STATUS_PENDING)->count(),
            'removed' => $accessRecords->where('status', UserPlanPinescriptAccess::STATUS_REMOVED)->count()
        ];
    }

    /**
     * Get script access summary that matches what's actually displayed in the modal
     * Only counts enabled scripts from the user's current plan
     * 
     * @param TradingviewUsername $tradingviewUsername
     * @return array
     */
    public function getDisplayAccessSummary(TradingviewUsername $tradingviewUsername)
    {
        $user = $tradingviewUsername->user;
        
        // If no subscription or plan, return empty counts
        if (!$user || !$user->subscription || !$user->subscription->plan) {
            return [
                'total' => 0,
                'granted' => 0,
                'declined' => 0,
                'pending' => 0,
                'removed' => 0
            ];
        }

        // Get enabled scripts from user's plan (what's actually shown in modal)
        $availableScripts = $user->subscription->plan->getScripts();
        
        if (!$availableScripts || $availableScripts->isEmpty()) {
            return [
                'total' => 0,
                'granted' => 0,
                'declined' => 0,
                'pending' => 0,
                'removed' => 0
            ];
        }

        $availableScriptIds = $availableScripts->pluck('id')->toArray();

        // Get access records only for enabled scripts in the plan
        $accessRecords = $tradingviewUsername->scriptAccess()
            ->whereIn('script_id', $availableScriptIds)
            ->whereHas('script', function($query) {
                $query->where('is_enabled', true);
            })
            ->get();

        // Filter out removed scripts from total count
        $activeRecords = $accessRecords->where('status', '!=', UserPlanPinescriptAccess::STATUS_REMOVED);

        $summary = [
            'total' => $activeRecords->count(),
            'granted' => $accessRecords->where('status', UserPlanPinescriptAccess::STATUS_GRANTED)->count(),
            'declined' => $accessRecords->where('status', UserPlanPinescriptAccess::STATUS_DECLINED)->count(),
            'pending' => $accessRecords->where('status', UserPlanPinescriptAccess::STATUS_PENDING)->count(),
            'removed' => $accessRecords->where('status', UserPlanPinescriptAccess::STATUS_REMOVED)->count()
        ];

        return $summary;
    }

    public function resolveStatusFromAccessSummary(TradingviewUsername $tradingviewUsername): int
    {
        $summary = $this->getAccessSummary($tradingviewUsername);
        $activeTotal = $summary['granted'] + $summary['declined'] + $summary['pending'];

        if ($summary['granted'] === $activeTotal && $activeTotal > 0) {
            return TradingviewUsername::STATUS_APPROVED;
        }

        if ($summary['declined'] === $activeTotal && $activeTotal > 0) {
            return TradingviewUsername::STATUS_DECLINED;
        }

        if ($summary['pending'] === $activeTotal && $activeTotal > 0) {
            return TradingviewUsername::STATUS_PENDING;
        }

        if ($activeTotal > 0) {
            return TradingviewUsername::STATUS_PARTIAL;
        }

        return TradingviewUsername::STATUS_REMOVED;
    }

    public function expireTradingviewAccessForUser(int $userId): int
    {
        $subscription = Subscription::with('user.tradingview_usernames.scriptAccess')
            ->where('user_id', $userId)
            ->orderByDesc('id')
            ->first();

        if (!$subscription || !$subscription->isExpired()) {
            return 0;
        }

        return $this->expireTradingviewAccessForSubscription($subscription);
    }

    public function restoreExpiredTradingviewAccessForUser(int $userId): int
    {
        $user = User::with(['subscription.plan', 'tradingview_usernames.scriptAccess'])->find($userId);

        if (
            !$user
            || !$user->subscription
            || !$user->subscription->plan
            || !$user->subscription->isActive()
        ) {
            return 0;
        }

        $restoredCount = 0;

        foreach ($user->tradingview_usernames as $tradingviewUsername) {
            if (!$tradingviewUsername->isExpired()) {
                continue;
            }

            $this->resetExpiredUsernameAccessForResubmission($tradingviewUsername);

            $tradingviewUsername->update([
                'status' => TradingviewUsername::STATUS_PENDING,
            ]);

            $restoredCount++;
        }

        return $restoredCount;
    }

    /**
     * Remove all script access for a TradingView username
     * 
     * @param TradingviewUsername $tradingviewUsername
     * @return void
     */
    public function removeAllAccess(TradingviewUsername $tradingviewUsername)
    {
        DB::transaction(function () use ($tradingviewUsername) {
            $tradingviewUsername->scriptAccess()->update([
                'status' => UserPlanPinescriptAccess::STATUS_REMOVED
            ]);

            $this->checkAndUpdateCompleteAccessRemoval($tradingviewUsername->fresh());
        });
    }

    /**
     * Check if all script access has been removed for a TradingView username
     * and update the TradingView username status accordingly
     * 
     * @param TradingviewUsername $tradingviewUsername
     * @return bool True if status was updated to removed
     */
    public function checkAndUpdateCompleteAccessRemoval(TradingviewUsername $tradingviewUsername)
    {
        if (!$tradingviewUsername->isApproved() && !$tradingviewUsername->isPartial()) {
            return false;
        }

        $activeAccessCount = $this->countActiveAccessRecords($tradingviewUsername);

        // If no active access records remain, update TradingView username to removed
        if ($activeAccessCount === 0) {
            $tradingviewUsername->update(['status' => TradingviewUsername::STATUS_REMOVED]);
            
            Log::info('TradingView username status updated to removed due to complete access removal', [
                'tradingview_username_id' => $tradingviewUsername->id,
                'username' => $tradingviewUsername->username,
                'user_id' => $tradingviewUsername->user_id
            ]);
            
            return true;
        }

        return false;
    }

    public function syncExpiredTradingviewUsernames(?Carbon $now = null): int
    {
        $effectiveNow = $now ? $now->copy() : now();

        $subscriptions = Subscription::query()
            ->notFree()
            ->expired()
            ->with('user.tradingview_usernames.scriptAccess')
            ->get()
            ->sortByDesc(function (Subscription $subscription) {
                $expiredAt = $this->resolveSubscriptionExpiryMoment($subscription);

                return $expiredAt ? $expiredAt->getTimestamp() : 0;
            })
            ->unique('user_id')
            ->values();

        $expiredCount = 0;

        foreach ($subscriptions as $subscription) {
            $expiredCount += $this->expireTradingviewAccessForSubscription($subscription, $effectiveNow);
        }

        return $expiredCount;
    }

    public function getDelayedExpiredTradingviewUserIds(?Carbon $now = null): array
    {
        $delayDays = $this->getTradingviewExpiredDelayDays();

        if ($delayDays <= 0) {
            return [];
        }

        return Subscription::query()
            ->notFree()
            ->expired()
            ->with('plan')
            ->get()
            ->filter(function (Subscription $subscription) use ($now) {
                return $this->isAwaitingTradingviewExpiryDelay($subscription, $now);
            })
            ->pluck('user_id')
            ->unique()
            ->values()
            ->all();
    }

    public function hasTradingviewExpiryDelay(?Subscription $subscription): bool
    {
        return $this->isAwaitingTradingviewExpiryDelay($subscription);
    }

    public function isAwaitingTradingviewExpiryDelay(?Subscription $subscription, ?Carbon $now = null): bool
    {
        if (!$subscription || !$subscription->isExpired()) {
            return false;
        }

        $delayDays = $this->getTradingviewExpiredDelayDays();
        if ($delayDays <= 0) {
            return false;
        }

        $expiryMoment = $this->resolveSubscriptionExpiryMoment($subscription);
        if (!$expiryMoment) {
            return false;
        }

        $effectiveNow = $this->resolveTradingviewExpiryComparisonMoment($subscription, $now);

        return $expiryMoment->copy()->addDays($delayDays)->gt($effectiveNow);
    }

    /**
     * Remove specific script access and check for complete removal
     * 
     * @param TradingviewUsername $tradingviewUsername
     * @param array $scriptIds Array of script IDs to remove
     * @return array Status information including whether complete removal occurred
     */
    public function removeSpecificScriptAccess(TradingviewUsername $tradingviewUsername, array $scriptIds)
    {
        if (empty($scriptIds)) {
            return [
                'removed_count' => 0,
                'complete_removal' => false,
                'status_updated' => false
            ];
        }

        // Validate script IDs exist in user's access records
        $validScriptIds = $tradingviewUsername->scriptAccess()
            ->whereIn('script_id', $scriptIds)
            ->pluck('script_id')
            ->toArray();

        if (empty($validScriptIds)) {
            return [
                'removed_count' => 0,
                'complete_removal' => false,
                'status_updated' => false
            ];
        }

        // Update specific access records to removed status
        $removedCount = $tradingviewUsername->scriptAccess()
            ->whereIn('script_id', $validScriptIds)
            ->update(['status' => UserPlanPinescriptAccess::STATUS_REMOVED]);

        // Check if this results in complete access removal
        $statusUpdated = $this->checkAndUpdateCompleteAccessRemoval($tradingviewUsername);

        Log::info('Removed specific script access', [
            'tradingview_username_id' => $tradingviewUsername->id,
            'username' => $tradingviewUsername->username,
            'script_ids' => $validScriptIds,
            'removed_count' => $removedCount,
            'complete_removal' => $statusUpdated
        ]);

        return [
            'removed_count' => $removedCount,
            'complete_removal' => $statusUpdated,
            'status_updated' => $statusUpdated,
            'removed_script_ids' => $validScriptIds
        ];
    }

    /**
     * Validate script access record creation parameters
     * 
     * @param TradingviewUsername $tradingviewUsername
     * @param int $scriptId
     * @return bool
     * @throws \Exception
     */
    public function validateAccessRecord(TradingviewUsername $tradingviewUsername, int $scriptId)
    {
        $user = $tradingviewUsername->user;
        
        // Validate TradingView username belongs to the user
        if ($tradingviewUsername->user_id !== $user->id) {
            throw new \Exception('TradingView username does not belong to the specified user.');
        }
        
        // Validate user has active subscription
        if (!$user->subscription || !$user->subscription->plan) {
            throw new \Exception('User must have an active subscription with a plan.');
        }
        
        // Validate script exists and is enabled
        if (!Script::where('id', $scriptId)->enabled()->exists()) {
            throw new \Exception("Script with ID {$scriptId} does not exist or is disabled.");
        }
        
        // Validate script is included in user's plan
        $planScripts = $user->subscription->getEffectivePlanFeatureIds('scripts');
        if (!in_array($scriptId, $planScripts)) {
            throw new \Exception("Script ID {$scriptId} is not included in user's subscription plan.");
        }
        
        return true;
    }

    /**
     * Check for duplicate access records
     * 
     * @param int $userId
     * @param int $tradingviewUsernameId
     * @param int $scriptId
     * @return bool
     */
    public function hasDuplicateRecord(int $userId, int $tradingviewUsernameId, int $scriptId)
    {
        return UserPlanPinescriptAccess::where([
            'user_id' => $userId,
            'tradingview_username_id' => $tradingviewUsernameId,
            'script_id' => $scriptId
        ])->exists();
    }

    /**
     * Update script access records when subscription changes
     * 
     * @param int $userId
     * @return void
     */
    public function synchronizeWithSubscription(int $userId)
    {
        $user = \App\Models\User::with(['subscription.plan', 'tradingview_usernames'])->find($userId);
        
        if (!$user) {
            throw new \Exception("User with ID {$userId} not found.");
        }

        Log::info('Starting subscription synchronization for user', [
            'user_id' => $userId,
            'has_subscription' => !is_null($user->subscription),
            'subscription_status' => $user->subscription ? $user->subscription->status : null,
            'plan_id' => $user->subscription && $user->subscription->plan ? $user->subscription->plan->id : null
        ]);

        if (!$user->subscription || !$user->subscription->plan) {
            
            $removedCount = $this->removeAccessForNonExpiredTradingviewUsernames($user);
            
            Log::info('Removed all script access due to inactive/missing subscription', [
                'user_id' => $userId,
                'removed_count' => $removedCount
            ]);

            foreach ($user->tradingview_usernames as $tradingviewUsername) {
                if ($tradingviewUsername->isApproved() || $tradingviewUsername->isPartial() || $tradingviewUsername->isExpired()) {
                    $this->checkAndUpdateCompleteAccessRemoval($tradingviewUsername);
                }
            }
            
            return;
        }

        if ($user->subscription->isExpired()) {
            $this->handleSubscriptionExpiration($userId);
            return;
        }

        if ($user->subscription->status != \App\Models\Subscription::STATUS_ACTIVE) {
            $removedCount = $this->removeAccessForNonExpiredTradingviewUsernames($user);

            Log::info('Removed all script access due to inactive subscription status', [
                'user_id' => $userId,
                'removed_count' => $removedCount,
                'subscription_status' => $user->subscription->status
            ]);

            foreach ($user->tradingview_usernames as $tradingviewUsername) {
                if ($tradingviewUsername->isApproved() || $tradingviewUsername->isPartial() || $tradingviewUsername->isExpired()) {
                    $this->checkAndUpdateCompleteAccessRemoval($tradingviewUsername);
                }
            }

            return;
        }

        $restoredExpiredCount = $this->restoreExpiredTradingviewAccessForUser($userId);

        $planScripts = $user->subscription->getEffectivePlanFeatureIds('scripts');
        
        if (empty($planScripts)) {
            // No scripts in plan, remove all access
            $removedCount = $this->removeAccessForNonExpiredTradingviewUsernames($user);
            
            Log::info('Removed all script access due to empty plan scripts', [
                'user_id' => $userId,
                'plan_id' => $user->subscription->plan->id,
                'removed_count' => $removedCount
            ]);

            foreach ($user->tradingview_usernames as $tradingviewUsername) {
                if ($tradingviewUsername->isApproved() || $tradingviewUsername->isPartial() || $tradingviewUsername->isExpired()) {
                    $this->checkAndUpdateCompleteAccessRemoval($tradingviewUsername);
                }
            }
            
            return;
        }

        // Validate that all script IDs in plan exist and are enabled
        $validScriptIds = \App\Models\Script::whereIn('id', $planScripts)->enabled()->pluck('id')->toArray();
        
        if (count($validScriptIds) !== count($planScripts)) {
            $invalidIds = array_diff($planScripts, $validScriptIds);
            Log::warning('Invalid or disabled script IDs found in plan during synchronization', [
                'user_id' => $userId,
                'plan_id' => $user->subscription->plan->id,
                'invalid_ids' => $invalidIds
            ]);
        }

        // Remove access for scripts no longer in plan
        $removedFromPlanCount = UserPlanPinescriptAccess::where('user_id', $userId)
            ->whereNotIn('script_id', $validScriptIds)
            ->whereNotIn('status', [UserPlanPinescriptAccess::STATUS_REMOVED])
            ->update(['status' => UserPlanPinescriptAccess::STATUS_REMOVED]);
        
        Log::info('Removed script access for scripts no longer in plan', [
            'user_id' => $userId,
            'removed_count' => $removedFromPlanCount,
            'valid_script_ids' => $validScriptIds
        ]);

        // Create pending records for new scripts in plan for active TradingView usernames
        $createdRecordsCount = 0;
        foreach ($user->tradingview_usernames as $tradingviewUsername) {
            if ($tradingviewUsername->isPending() || $tradingviewUsername->isApproved() || $tradingviewUsername->isPartial()) {
                try {
                    $this->createPendingAccessRecords($tradingviewUsername);
                    $createdRecordsCount++;
                    
                    // Check if new scripts were added and update status to partial if needed
                    $this->checkAndUpdateForNewScripts($tradingviewUsername);
                } catch (\Exception $e) {
                    Log::warning('Failed to create pending access records during synchronization', [
                        'user_id' => $userId,
                        'tradingview_username_id' => $tradingviewUsername->id,
                        'error' => $e->getMessage()
                    ]);
                }
            }
        }

        foreach ($user->tradingview_usernames as $tradingviewUsername) {
            if ($tradingviewUsername->isApproved() || $tradingviewUsername->isPartial() || $tradingviewUsername->isExpired()) {
                $this->checkAndUpdateCompleteAccessRemoval($tradingviewUsername);
            }
        }

        Log::info('Completed subscription synchronization', [
            'user_id' => $userId,
            'plan_scripts_count' => count($validScriptIds),
            'removed_from_plan_count' => $removedFromPlanCount,
            'tradingview_usernames_processed' => $createdRecordsCount,
            'restored_expired_usernames' => $restoredExpiredCount
        ]);
    }

    /**
     * Handle subscription expiration by updating script access records
     * 
     * @param int $userId
     * @return int
     */
    public function handleSubscriptionExpiration(int $userId): int
    {
        Log::info('Handling subscription expiration for user', ['user_id' => $userId]);

        $expiredCount = $this->expireTradingviewAccessForUser($userId);

        Log::info('Marked TradingView access as expired due to subscription expiration', [
            'user_id' => $userId,
            'expired_count' => $expiredCount
        ]);

        return $expiredCount;
    }

    public function handleSubscriptionExpirationForSubscription(Subscription $subscription, ?Carbon $now = null): int
    {
        Log::info('Handling subscription expiration for subscription', [
            'subscription_id' => $subscription->id,
            'user_id' => $subscription->user_id,
        ]);

        $expiredCount = $this->expireTradingviewAccessForSubscription($subscription, $now);

        Log::info('Marked TradingView access as expired for subscription', [
            'subscription_id' => $subscription->id,
            'user_id' => $subscription->user_id,
            'expired_count' => $expiredCount,
        ]);

        return $expiredCount;
    }

    /**
     * Handle subscription renewal by restoring script access
     * 
     * @param int $userId
     * @return void
     */
    public function handleSubscriptionRenewal(int $userId)
    {
        Log::info('Handling subscription renewal for user', ['user_id' => $userId]);
        
        // Synchronize with the new/renewed subscription
        $this->synchronizeWithSubscription($userId);
    }

    public function requeueRenewedTradingviewAccessForReview(Subscription $subscription): int
    {
        $subscription->loadMissing(['plan', 'user.tradingview_usernames.scriptAccess']);

        if (
            !$subscription->user
            || !$subscription->plan
            || !$subscription->isActive()
        ) {
            return 0;
        }

        $resetCount = 0;

        foreach ($subscription->user->tradingview_usernames as $tradingviewUsername) {
            if (
                !$tradingviewUsername->isApproved()
                && !$tradingviewUsername->isPartial()
                && !$tradingviewUsername->isExpired()
            ) {
                continue;
            }

            $this->resetExpiredUsernameAccessForResubmission($tradingviewUsername);

            if (!$tradingviewUsername->isPending()) {
                $tradingviewUsername->update([
                    'status' => TradingviewUsername::STATUS_PENDING,
                ]);
            }

            $resetCount++;
        }

        return $resetCount;
    }

    /**
     * Decline all script access for a TradingView username
     * Implements cascade effect: when TradingView username is declined, all associated records are declined
     * 
     * @param TradingviewUsername $tradingviewUsername
     * @return void
     */
    public function declineAllAccess(TradingviewUsername $tradingviewUsername)
    {
        // Ensure TradingView username is in pending status before declining
        if (!$tradingviewUsername->isPending()) {
            throw new \Exception('Can only decline access for pending TradingView usernames.');
        }

        // Update all associated script access records to declined status
        $updatedCount = $tradingviewUsername->scriptAccess()->update([
            'status' => UserPlanPinescriptAccess::STATUS_DECLINED
        ]);

        Log::info('Declined all script access for TradingView username', [
            'tradingview_username_id' => $tradingviewUsername->id,
            'username' => $tradingviewUsername->username,
            'updated_records' => $updatedCount
        ]);
    }

    /**
     * Grant access to all scripts in user's plan (for legacy compatibility)
     * 
     * @param TradingviewUsername $tradingviewUsername
     * @return void
     * @throws \Exception
     */
    public function grantAllPlanScripts(TradingviewUsername $tradingviewUsername)
    {
        $user = $tradingviewUsername->user;
        
        if (!$user->subscription || !$user->subscription->plan) {
            throw new \Exception('User must have an active subscription with a plan.');
        }

        $planScripts = $user->subscription->getEffectivePlanFeatureIds('scripts');
        
        if (empty($planScripts)) {
            return; // No scripts in plan
        }

        // Create or update all script access records to granted
        foreach ($planScripts as $scriptId) {
            // Validate script exists and is enabled
            if (Script::where('id', $scriptId)->enabled()->exists()) {
                UserPlanPinescriptAccess::updateOrCreate(
                    [
                        'user_id' => $user->id,
                        'tradingview_username_id' => $tradingviewUsername->id,
                        'script_id' => $scriptId
                    ],
                    [
                        'status' => UserPlanPinescriptAccess::STATUS_GRANTED
                    ]
                );
            }
        }
    }

    /**
     * Check if new scripts have been added to user's plan and update status to partial
     * This is called after creating pending access records for new scripts
     * 
     * @param TradingviewUsername $tradingviewUsername
     * @return bool True if status was changed to partial
     */
    public function checkAndUpdateForNewScripts(TradingviewUsername $tradingviewUsername): bool
    {
        // Only check for approved TradingView usernames
        if (!$tradingviewUsername->isApproved()) {
            return false;
        }

        // Get access summary
        $summary = $this->getAccessSummary($tradingviewUsername);
        
        // If there are any pending scripts, change status to partial
        if ($summary['pending'] > 0) {
            $tradingviewUsername->update(['status' => TradingviewUsername::STATUS_PARTIAL]);
            
            Log::info('TradingView username status updated to partial due to new scripts added', [
                'tradingview_username_id' => $tradingviewUsername->id,
                'username' => $tradingviewUsername->username,
                'user_id' => $tradingviewUsername->user_id,
                'pending_scripts' => $summary['pending'],
                'granted_scripts' => $summary['granted'],
                'total_scripts' => $summary['total']
            ]);
            
            return true;
        }

        return false;
    }

    protected function expireTradingviewAccessForSubscription(Subscription $subscription, ?Carbon $now = null): int
    {
        if (!$subscription->isExpired()) {
            return 0;
        }

        $effectiveNow = $this->resolveTradingviewExpiryComparisonMoment($subscription, $now);
        $expiryMoment = $this->resolveSubscriptionExpiryMoment($subscription);

        if (!$expiryMoment) {
            return 0;
        }

        $delayDays = $this->getTradingviewExpiredDelayDays();
        if ($delayDays > 0 && $expiryMoment->copy()->addDays($delayDays)->gt($effectiveNow)) {
            return 0;
        }

        $user = $subscription->user;
        if (!$user) {
            return 0;
        }

        $user->loadMissing('tradingview_usernames.scriptAccess');

        $expiredCount = 0;

        foreach ($user->tradingview_usernames as $tradingviewUsername) {
            if (
                !$tradingviewUsername->isApproved()
                && !$tradingviewUsername->isPartial()
                && !$tradingviewUsername->isPending()
            ) {
                continue;
            }

            $tradingviewUsername->update([
                'status' => TradingviewUsername::STATUS_EXPIRED,
            ]);

            $expiredCount++;
        }

        return $expiredCount;
    }

    protected function countActiveAccessRecords(TradingviewUsername $tradingviewUsername): int
    {
        if ($tradingviewUsername->relationLoaded('scriptAccess')) {
            return $tradingviewUsername->scriptAccess
                ->whereIn('status', [
                    UserPlanPinescriptAccess::STATUS_PENDING,
                    UserPlanPinescriptAccess::STATUS_GRANTED,
                    UserPlanPinescriptAccess::STATUS_DECLINED,
                ])
                ->count();
        }

        return $tradingviewUsername->scriptAccess()
            ->whereIn('status', [
                UserPlanPinescriptAccess::STATUS_PENDING,
                UserPlanPinescriptAccess::STATUS_GRANTED,
                UserPlanPinescriptAccess::STATUS_DECLINED,
            ])
            ->count();
    }

    protected function resolveSubscriptionExpiryMoment(Subscription $subscription): ?Carbon
    {
        if (Subscription::hasLifecycleColumn('expired_at') && $subscription->expired_at instanceof Carbon) {
            return $subscription->expired_at->copy();
        }

        if ($subscription->expiry_at instanceof Carbon) {
            return $subscription->expiry_at->copy();
        }

        return null;
    }

    protected function getTradingviewExpiredDelayDays(): int
    {
        return (int) (settings('subscription')->tradingview_expired_delay_days ?? 0);
    }

    protected function removeAccessForNonExpiredTradingviewUsernames(User $user): int
    {
        $expiredUsernameIds = $user->tradingview_usernames
            ->where('status', TradingviewUsername::STATUS_EXPIRED)
            ->pluck('id')
            ->all();

        $query = UserPlanPinescriptAccess::where('user_id', $user->id)
            ->whereNotIn('status', [UserPlanPinescriptAccess::STATUS_REMOVED]);

        if (!empty($expiredUsernameIds)) {
            $query->whereNotIn('tradingview_username_id', $expiredUsernameIds);
        }

        return $query->update(['status' => UserPlanPinescriptAccess::STATUS_REMOVED]);
    }

    protected function resolveTradingviewExpiryComparisonMoment(Subscription $subscription, ?Carbon $now = null): Carbon
    {
        $fallbackNow = $now ? $now->copy() : now();

        if (!$subscription->isStripeManaged()) {
            return $fallbackNow;
        }

        $cacheKey = $subscription->getKey()
            ?? $subscription->stripe_subscription_id
            ?? spl_object_hash($subscription);

        if (array_key_exists($cacheKey, $this->stripeLifecycleNowCache)) {
            return $this->stripeLifecycleNowCache[$cacheKey]->copy();
        }

        try {
            $stripeNow = app(StripeBillingService::class)->resolveLifecycleNowForSubscription($subscription);
            $this->stripeLifecycleNowCache[$cacheKey] = $stripeNow->copy();

            return $stripeNow;
        } catch (\Throwable $e) {
            Log::warning('Falling back to the application clock for TradingView expiry delay comparison.', [
                'subscription_id' => $subscription->id,
                'user_id' => $subscription->user_id,
                'stripe_subscription_id' => $subscription->stripe_subscription_id,
                'error' => $e->getMessage(),
            ]);
        }

        return $fallbackNow;
    }

    protected function resetExpiredUsernameAccessForResubmission(TradingviewUsername $tradingviewUsername): int
    {
        $user = $tradingviewUsername->user;

        if (!$user || !$user->subscription || !$user->subscription->plan) {
            return 0;
        }

        $planScripts = $user->subscription->getEffectivePlanFeatureIds('scripts');

        if (empty($planScripts)) {
            return 0;
        }

        $validScriptIds = Script::whereIn('id', $planScripts)
            ->enabled()
            ->pluck('id')
            ->all();

        if (empty($validScriptIds)) {
            return 0;
        }

        $resetCount = 0;

        foreach ($validScriptIds as $scriptId) {
            $accessRecord = UserPlanPinescriptAccess::updateOrCreate(
                [
                    'user_id' => $user->id,
                    'tradingview_username_id' => $tradingviewUsername->id,
                    'script_id' => $scriptId,
                ],
                [
                    'status' => UserPlanPinescriptAccess::STATUS_PENDING,
                ]
            );

            if ($accessRecord->wasRecentlyCreated || $accessRecord->wasChanged('status')) {
                $resetCount++;
            }
        }

        return $resetCount;
    }

    /**
     * Validate that TradingView username status persistence is maintained
     * Ensures that status remains pending until explicit approval
     * 
     * @param TradingviewUsername $tradingviewUsername
     * @return bool
     */
    public function validateStatusPersistence(TradingviewUsername $tradingviewUsername)
    {
        // Check if TradingView username is maintaining pending status correctly
        if ($tradingviewUsername->isPending()) {
            // Verify that no automatic status changes have occurred
            return $tradingviewUsername->maintainPendingStatus();
        }
        
        // If not pending, check if the transition was valid
        return true; // Status has been explicitly changed through proper channels
    }

    /**
     * Ensure cascade effects are properly implemented
     * Validates that when a TradingView username is declined, all associated records are declined
     * 
     * @param TradingviewUsername $tradingviewUsername
     * @return bool
     */
    public function validateCascadeEffects(TradingviewUsername $tradingviewUsername)
    {
        if ($tradingviewUsername->isDeclined()) {
            // Check that all associated script access records are also declined
            $nonDeclinedCount = $tradingviewUsername->scriptAccess()
                ->where('status', '!=', UserPlanPinescriptAccess::STATUS_DECLINED)
                ->count();
                
            return $nonDeclinedCount === 0;
        }
        
        return true; // Not declined, so cascade validation doesn't apply
    }
}
