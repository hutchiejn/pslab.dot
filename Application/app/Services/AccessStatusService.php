<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use App\Models\TradingviewUsername;
use App\Models\UserPlanPinescriptAccess;
use App\Models\Script;
use Illuminate\Support\Facades\Log;

class AccessStatusService
{
    public function __construct(
        protected StripeBillingService $stripeBillingService
    ) {
    }

    /**
     * Get comprehensive access status for a user
     *
     * @param User $user
     * @return array
     */
    public function getUserAccessStatus(User $user): array
    {
        try {
            if ($user->subscription && $user->subscription->isStripeManaged()) {
                $subscription = $this->stripeBillingService->refreshLocalSubscriptionState($user->subscription);
                $user->setRelation('subscription', $subscription);
            }

            // Check subscription status
            $hasSubscription = $user->isSubscribed() && 
                              $user->subscription && 
                              $user->subscription->isActive();

            // Get all TradingView usernames for the user
            $usernames = TradingviewUsername::where('user_id', $user->id)
                ->whereNotIn('status', [TradingviewUsername::STATUS_REMOVED])
                ->orderBy('created_at', 'desc')
                ->get();

            // Calculate overall status
            $overallStatus = $this->calculateOverallStatus($usernames);

            // Format usernames data
            $usernamesData = $this->formatUsernamesData($usernames);

            // Get script access data
            $scriptsData = $this->getScriptsData($user->id);

            // Calculate script summary
            $scriptsSummary = $this->calculateScriptsSummary($scriptsData);

            // Determine next action
            $nextAction = $this->determineNextAction(
                $hasSubscription,
                $usernames,
                $overallStatus
            );

            // Get username limits
            $usernameLimit = null;
            $canAddUsername = false;
            
            if ($hasSubscription && $user->subscription->plan) {
                $plan = $user->subscription->plan;
                $usernameLimit = $plan->isUnlimitedUsernames() ? null : $plan->getUsernameLimit();
                $canAddUsername = $user->canAddUsername();
            }

            return [
                'overall_status' => $overallStatus,
                'usernames' => $usernamesData,
                'scripts_summary' => $scriptsSummary,
                'scripts' => $scriptsData,
                'next_action' => $nextAction,
                'has_subscription' => $hasSubscription,
                'can_add_username' => $canAddUsername,
                'username_limit' => $usernameLimit,
                'active_username_count' => $user->getActiveUsernameCount(),
            ];
        } catch (\Exception $e) {
            Log::error('Failed to get user access status', [
                'user_id' => $user->id,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            throw $e;
        }
    }

    /**
     * Calculate overall status based on username statuses
     * Priority: approved (all) > partial (some approved, some pending OR single username with partial status) > pending > declined > not-submitted
     *
     * @param \Illuminate\Database\Eloquent\Collection $usernames
     * @return string
     */
    private function calculateOverallStatus($usernames): string
    {
        if ($usernames->isEmpty()) {
            return 'not-submitted';
        }

        $hasApproved = $usernames->contains(fn($u) => $u->isApproved());
        $hasPending = $usernames->contains(fn($u) => $u->isPending());
        $hasDeclined = $usernames->contains(fn($u) => $u->isDeclined());
        $hasPartial = $usernames->contains(fn($u) => $u->isPartial());
        $hasExpired = $usernames->contains(fn($u) => $u->isExpired());

        // If any username has partial status, overall status is partial
        if ($hasPartial) {
            return 'partial';
        }

        // If user has both approved AND pending usernames, status is "partial"
        if ($hasApproved && $hasPending) {
            return 'partial';
        }

        // If all usernames are approved (no pending, no partial)
        if ($hasApproved) {
            return 'approved';
        }

        // If only pending usernames exist
        if ($hasPending) {
            return 'pending';
        }

        // If only declined usernames exist
        if ($hasDeclined) {
            return 'declined';
        }

        if ($hasExpired) {
            return 'expired';
        }

        // Default to not-submitted
        return 'not-submitted';
    }

    /**
     * Format usernames data for response
     *
     * @param \Illuminate\Database\Eloquent\Collection $usernames
     * @return array
     */
    private function formatUsernamesData($usernames): array
    {
        return $usernames->map(function ($username) {
            // Get script counts for this username
            $grantedCount = UserPlanPinescriptAccess::where('tradingview_username_id', $username->id)
                ->where('status', UserPlanPinescriptAccess::STATUS_GRANTED)
                ->count();

            $pendingCount = UserPlanPinescriptAccess::where('tradingview_username_id', $username->id)
                ->where('status', UserPlanPinescriptAccess::STATUS_PENDING)
                ->count();

            $declinedCount = UserPlanPinescriptAccess::where('tradingview_username_id', $username->id)
                ->where('status', UserPlanPinescriptAccess::STATUS_DECLINED)
                ->count();

            return [
                'id' => $username->id,
                'username' => $username->username,
                'status' => $this->mapUsernameStatusToString($username->status),
                'status_label' => $username->status_label,
                'granted_scripts_count' => $grantedCount,
                'pending_scripts_count' => $pendingCount,
                'declined_scripts_count' => $declinedCount,
                'created_at' => $username->created_at->toIso8601String(),
                'updated_at' => $username->updated_at->toIso8601String(),
            ];
        })->toArray();
    }

    /**
     * Get scripts data with access status
     *
     * @param int $userId
     * @return array
     */
    private function getScriptsData(int $userId): array
    {
        $scriptAccess = UserPlanPinescriptAccess::where('user_id', $userId)
            ->with(['script' => function ($query) {
                $query->enabled();
            }, 'tradingviewUsername'])
            ->get();

        return $scriptAccess->filter(function ($access) {
            return $access->script !== null;
        })->map(function ($access) {
            return [
                'id' => $access->script->id,
                'name' => $access->script->name,
                'status' => $this->mapScriptAccessStatusToString($access->status),
                'status_label' => $access->status_label,
                'tradingview_username_id' => $access->tradingview_username_id,
                'tradingview_username' => $access->tradingviewUsername ? $access->tradingviewUsername->username : null,
                'view_url' => route('scripts.show', $access->script->slug),
                'chart_url' => tradingviewAffiliateUrl($access->script->chart_url),
                'tradingview_script_url' => tradingviewAffiliateUrl($access->script->tradingview_script_url),
            ];
        })->values()->toArray();
    }

    /**
     * Calculate scripts summary counts
     *
     * @param array $scriptsData
     * @return array
     */
    private function calculateScriptsSummary(array $scriptsData): array
    {
        $granted = 0;
        $pending = 0;
        $declined = 0;

        foreach ($scriptsData as $script) {
            switch ($script['status']) {
                case 'granted':
                    $granted++;
                    break;
                case 'pending':
                    $pending++;
                    break;
                case 'declined':
                    $declined++;
                    break;
            }
        }

        return [
            'total' => count($scriptsData),
            'granted' => $granted,
            'pending' => $pending,
            'declined' => $declined,
        ];
    }

    /**
     * Determine the next action for the user
     * Priority order:
     * 1. No subscription → Subscribe
     * 2. No usernames → Submit username
     * 3. Has declined → Contact support
     * 4. Has partial → Some approved, some pending
     * 5. Has pending → Wait for approval
     * 6. Has approved → Access scripts
     *
     * @param bool $hasSubscription
     * @param \Illuminate\Database\Eloquent\Collection $usernames
     * @param string $overallStatus
     * @return array
     */
    private function determineNextAction(
        bool $hasSubscription,
        $usernames,
        string $overallStatus
    ): array {
        if ($overallStatus === 'expired') {
            return [
                'type' => 'billing',
                'title' => 'Restore billing to regain access',
                'description' => 'Your TradingView access expired because the subscription is no longer active. Update billing or renew your plan to restore access.',
                'action_url' => route('user.settings.subscription'),
                'action_text' => 'Review Subscription',
            ];
        }

        // Priority 1: No subscription
        if (!$hasSubscription) {
            return [
                'type' => 'subscribe',
                'title' => 'Subscribe to a plan',
                'description' => 'Get access to premium TradingView scripts by subscribing to one of our plans.',
                'action_url' => route('pricing'),
                'action_text' => 'View Plans',
            ];
        }

        // Priority 2: No usernames submitted
        if ($usernames->isEmpty()) {
            return [
                'type' => 'submit-username',
                'title' => 'Submit your TradingView username',
                'description' => 'Submit your TradingView username to get access to premium scripts.',
                'action_url' => route('user.settings.index'),
                'action_text' => 'Submit Username',
            ];
        }

        // Priority 3: Has declined username
        if ($overallStatus === 'declined') {
            return [
                'type' => 'contact-support',
                'title' => 'Contact support or resubmit',
                'description' => 'Your TradingView username was declined. Please contact support for assistance or submit a different username.',
                'action_url' => route('user.settings.index'),
                'action_text' => 'Manage Usernames',
            ];
        }

        // Priority 4: Has partial approval (some approved, some pending OR username with partial script access)
        if ($overallStatus === 'partial') {
            return [
                'type' => 'partial-access',
                'title' => 'Partial access granted',
                'description' => 'Some scripts are approved while others are pending admin approval. You can access approved scripts now.',
                'action_url' => route('user.settings.access'),
                'action_text' => 'View Access Details',
            ];
        }

        // Priority 5: Has pending username
        if ($overallStatus === 'pending') {
            return [
                'type' => 'wait',
                'title' => 'Wait for admin approval',
                'description' => 'Your TradingView username is pending approval. You\'ll be notified once approved.',
                'action_url' => null,
                'action_text' => null,
            ];
        }

        // Priority 6: Has approved username
        if ($overallStatus === 'approved') {
            return [
                'type' => 'access-scripts',
                'title' => 'Access your scripts in TradingView',
                'description' => 'Your TradingView username is approved. You can now access your premium scripts.',
                'action_url' => route('scripts.index'),
                'action_text' => 'View Scripts',
            ];
        }

        // Fallback
        return [
            'type' => 'unknown',
            'title' => 'Check your access status',
            'description' => 'Please check your access settings for more information.',
            'action_url' => route('user.settings.index'),
            'action_text' => 'View Settings',
        ];
    }

    /**
     * Map username status integer to string
     *
     * @param int $status
     * @return string
     */
    private function mapUsernameStatusToString(int $status): string
    {
        $map = [
            TradingviewUsername::STATUS_PENDING => 'pending',
            TradingviewUsername::STATUS_APPROVED => 'approved',
            TradingviewUsername::STATUS_DECLINED => 'declined',
            TradingviewUsername::STATUS_REMOVED => 'removed',
            TradingviewUsername::STATUS_PARTIAL => 'partial',
            TradingviewUsername::STATUS_EXPIRED => 'expired',
        ];

        return $map[$status] ?? 'unknown';
    }

    /**
     * Map script access status integer to string
     *
     * @param int $status
     * @return string
     */
    private function mapScriptAccessStatusToString(int $status): string
    {
        $map = [
            UserPlanPinescriptAccess::STATUS_PENDING => 'pending',
            UserPlanPinescriptAccess::STATUS_GRANTED => 'granted',
            UserPlanPinescriptAccess::STATUS_DECLINED => 'declined',
            UserPlanPinescriptAccess::STATUS_REMOVED => 'removed',
        ];

        return $map[$status] ?? 'unknown';
    }
}
