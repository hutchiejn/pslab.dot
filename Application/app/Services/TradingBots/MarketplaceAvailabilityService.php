<?php

namespace App\Services\TradingBots;

use App\Models\Bot;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class MarketplaceAvailabilityService
{
    private const REQUEST_AVAILABLE_ATTRIBUTE = 'marketplace.available';

    private const REQUEST_ACTIVE_PLAN_ID_ATTRIBUTE = 'marketplace.active_plan_id';

    private const REQUEST_ACTIVE_PLAN_RESOLVED_ATTRIBUTE = 'marketplace.active_plan_resolved';

    public function __construct(private BotPlanAccessService $planAccess)
    {
    }

    public function isEnabledByAdmin(): bool
    {
        $actions = settings('actions');

        if (!$actions || !is_object($actions)) {
            return false;
        }

        return (bool) ($actions->marketplace_status ?? true);
    }

    public function eligibleBotsForRequest(Request $request): Builder
    {
        return Bot::marketplaceEligibleForPlan($this->activePlanIdForRequest($request));
    }

    public function listedBotsForRequest(Request $request): Builder
    {
        return Bot::marketplaceListedForPlan($this->activePlanIdForRequest($request));
    }

    public function isAvailableForRequest(Request $request): bool
    {
        if ($request->attributes->has(self::REQUEST_AVAILABLE_ATTRIBUTE)) {
            return (bool) $request->attributes->get(self::REQUEST_AVAILABLE_ATTRIBUTE);
        }

        $available = $this->isEnabledByAdmin();

        $request->attributes->set(self::REQUEST_AVAILABLE_ATTRIBUTE, $available);

        return $available;
    }

    public function activePlanIdForRequest(Request $request): ?int
    {
        if ($request->attributes->getBoolean(self::REQUEST_ACTIVE_PLAN_RESOLVED_ATTRIBUTE)) {
            $planId = (int) $request->attributes->get(self::REQUEST_ACTIVE_PLAN_ID_ATTRIBUTE, 0);

            return $planId > 0 ? $planId : null;
        }

        $planId = $this->activePlanIdFor($request->user());
        $request->attributes->set(self::REQUEST_ACTIVE_PLAN_ID_ATTRIBUTE, $planId);
        $request->attributes->set(self::REQUEST_ACTIVE_PLAN_RESOLVED_ATTRIBUTE, true);

        return $planId;
    }

    private function activePlanIdFor(?User $user): ?int
    {
        if (!$user) {
            return null;
        }

        $planId = (int) ($this->planAccess->activePlanForUser($user, false)?->id ?? 0);

        return $planId > 0 ? $planId : null;
    }
}
