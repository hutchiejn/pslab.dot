<?php

namespace App\Services;

use App\Models\Plan;
use App\Models\Script;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Service responsible for handling plan display logic and formatting
 * Follows Single Responsibility Principle - only handles plan display concerns
 */
class PlanDisplayService
{
    public function getAffiliateEstimatorPlans(): Collection
    {
        return Plan::visible()->notFree()
            ->whereIn('interval', [Plan::INTERVAL_MONTHLY, Plan::INTERVAL_YEARLY])
            ->where('price', '>', 0)
            ->orderBy('interval')
            ->orderBy('price')
            ->orderBy('id')
            ->get(['id', 'name', 'interval', 'price'])
            ->map(fn (Plan $plan) => [
                'id' => $plan->id,
                'name' => $plan->name,
                'tier' => $this->normalizedPlanName($plan),
                'interval' => (int) $plan->interval,
                'price' => $plan->price,
            ]);
    }

    public function getPricingTrialDays(Collection $planGroups, ?User $user): Collection
    {
        $billing = app(StripeBillingService::class);
        $trials = $planGroups->flatMap(fn (array $group) => $group['plans'])
            ->mapWithKeys(fn (Plan $plan) => [$plan->id => $billing->availableTrialDays($plan)])
            ->filter();

        if ($trials->isEmpty() || ($user && !$billing->isEligibleForTrial($user))) {
            return collect();
        }

        return $trials;
    }

    /**
     * Build display-only savings data for matching monthly/yearly plan tiers.
     */
    public function getYearlySavings(Collection $monthlyPlans, Collection $yearlyPlans): array
    {
        $monthlyPlansByName = $monthlyPlans
            ->filter(fn (Plan $plan) => $plan->isMonthly() && ! $plan->isFree())
            ->keyBy(fn (Plan $plan) => $this->normalizedPlanName($plan));

        $byPlanId = [];

        foreach ($yearlyPlans as $yearlyPlan) {
            if (! $yearlyPlan instanceof Plan || ! $yearlyPlan->isYearly() || $yearlyPlan->isFree()) {
                continue;
            }

            $monthlyPlan = $monthlyPlansByName->get($this->normalizedPlanName($yearlyPlan));
            if (! $monthlyPlan) {
                continue;
            }

            $monthlyAnnualPrice = round((float) $monthlyPlan->price * 12, 2);
            $yearlyPrice = round((float) $yearlyPlan->price, 2);
            $annualSavings = round($monthlyAnnualPrice - $yearlyPrice, 2);

            if ($monthlyAnnualPrice <= 0 || $yearlyPrice <= 0 || $annualSavings <= 0) {
                continue;
            }

            $percentage = round(($annualSavings / $monthlyAnnualPrice) * 100, 1);
            $percentage = fmod($percentage, 1.0) === 0.0 ? (int) $percentage : $percentage;

            $byPlanId[(int) $yearlyPlan->getKey()] = [
                'annual_price' => $yearlyPrice,
                'monthly_equivalent' => round($yearlyPrice / 12, 2),
                'annual_savings' => $annualSavings,
                'percentage' => $percentage,
            ];
        }

        $percentages = collect($byPlanId)->pluck('percentage')->unique()->values();

        return [
            'by_plan_id' => $byPlanId,
            'badge_percentage' => $percentages->max(),
            'badge_is_up_to' => $percentages->count() > 1,
        ];
    }

    /**
     * Get formatted plan availability information for a script
     * 
     * @param Script $script
     * @return array
     */
    public function getScriptPlanAvailability(Script $script): array
    {
        $plans = $script->getIncludedPlans();
        
        if ($plans->isEmpty()) {
            return [
                'available' => false,
                'plans' => collect(),
                'display_text' => 'Not available in any plan',
                'badge_class' => 'plan-badge-unavailable',
                'icon' => 'fas fa-lock'
            ];
        }

        return [
            'available' => true,
            'plans' => $plans,
            'display_text' => $this->formatPlanDisplayText($plans),
            'badge_class' => $this->getPlanBadgeClass($plans),
            'icon' => $this->getPlanIcon($plans)
        ];
    }

    /**
     * Format plan names for display
     * 
     * @param Collection|EloquentCollection $plans
     * @return string
     */
    private function formatPlanDisplayText($plans): string
    {
        // Ensure we have a collection to work with
        if (!$plans || $plans->isEmpty()) {
            return 'No plans available';
        }
        
        $planNames = $plans->pluck('name')->unique()->sort();
        
        if ($planNames->count() === 1) {
            $planName = $planNames->first();
            // Only add "Plan" suffix if the name doesn't already end with "Plan" or "plan"
            if (!preg_match('/\bplan\b$/i', $planName)) {
                return $planName . ' Plan';
            }
            return $planName;
        }
        
        if ($planNames->count() === 2) {
            return $planNames->implode(' & ') . ' Plans';
        }
        
        if ($planNames->count() <= 3) {
            return $planNames->implode(', ') . ' Plans';
        }
        
        return $planNames->take(2)->implode(', ') . ' +' . ($planNames->count() - 2) . ' more';
    }

    /**
     * Get appropriate badge class based on plan types
     * 
     * @param Collection|EloquentCollection $plans
     * @return string
     */
    private function getPlanBadgeClass($plans): string
    {
        $hasFree = $plans->contains('is_free', true);
        $hasPaid = $plans->contains('is_free', false);
        
        if ($hasFree && $hasPaid) {
            return 'plan-badge-mixed'; // Mixed free and paid plans
        }
        
        if ($hasFree) {
            return 'plan-badge-free'; // Only free plans
        }
        
        return 'plan-badge-premium'; // Only paid plans
    }

    /**
     * Get appropriate icon based on plan types
     * 
     * @param Collection|EloquentCollection $plans
     * @return string
     */
    private function getPlanIcon($plans): string
    {
        $hasFree = $plans->contains('is_free', true);
        $hasPaid = $plans->contains('is_free', false);
        
        if ($hasFree && $hasPaid) {
            return 'fas fa-layer-group'; // Mixed plans
        }
        
        if ($hasFree) {
            return 'fas fa-gift'; // Free plans
        }
        
        return 'fas fa-crown'; // Paid plans only
    }

    private function normalizedPlanName(Plan $plan): string
    {
        return Str::of($plan->name)->squish()->lower()->toString();
    }

    /**
     * Get detailed plan information for tooltips or modals
     * 
     * @param Script $script
     * @return array
     */
    public function getDetailedPlanInfo(Script $script): array
    {
        $plans = $script->getIncludedPlans();
        
        return $plans->map(function ($plan) {
            return [
                'id' => $plan->id,
                'name' => $plan->name,
                'is_free' => $plan->is_free,
                'price' => $plan->price,
                'interval' => $plan->interval,
                'interval_text' => formatInterval($plan->interval),
                'is_featured' => $plan->is_featured ?? false
            ];
        })->toArray();
    }

    /**
     * Check if user has access to script through their current plan
     * 
     * @param Script $script
     * @param \App\Models\User|null $user
     * @return array
     */
    public function getUserScriptAccess(Script $script, $user = null): array
    {
        if (!$user || !$user->subscription || !$user->subscription->plan) {
            return [
                'has_access' => false,
                'reason' => 'No active subscription',
                'action_needed' => 'Subscribe to a plan'
            ];
        }

        $userPlan = $user->subscription->plan;
        $planScripts = $userPlan->scripts ?? [];
        
        if (!in_array($script->id, $planScripts)) {
            return [
                'has_access' => false,
                'reason' => 'Script not included in current plan',
                'action_needed' => 'Upgrade plan',
                'current_plan' => $userPlan->name
            ];
        }

        return [
            'has_access' => true,
            'reason' => 'Included in current plan',
            'current_plan' => $userPlan->name
        ];
    }

    /**
     * Get plan comparison data for upgrade suggestions
     * 
     * @param Script $script
     * @param \App\Models\User|null $user
     * @return array
     */
    public function getPlanUpgradeSuggestions(Script $script, $user = null): array
    {
        $scriptPlans = $script->getIncludedPlans();
        
        if (!$user || !$user->subscription || !$user->subscription->plan) {
            return [
                'suggestions' => $scriptPlans->sortBy('price')->values()->toArray(),
                'current_plan' => null
            ];
        }

        $currentPlan = $user->subscription->plan;
        $currentPrice = $currentPlan->price;
        
        // Filter plans that are upgrades (higher price) or different tiers
        $upgradePlans = $scriptPlans->filter(function ($plan) use ($currentPrice, $currentPlan) {
            return $plan->id !== $currentPlan->id && 
                   ($plan->price > $currentPrice || $plan->is_featured);
        });

        return [
            'suggestions' => $upgradePlans->sortBy('price')->values()->toArray(),
            'current_plan' => $currentPlan->toArray()
        ];
    }
}
