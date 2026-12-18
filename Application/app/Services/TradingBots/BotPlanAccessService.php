<?php

namespace App\Services\TradingBots;

use App\Models\Bot;
use App\Models\Exchange;
use App\Models\ExchangeApiKey;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Exchanges\ExchangeSettingsService;
use App\Services\StripeBillingService;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class BotPlanAccessService
{
    public function activeSubscriptionForUser(User $user, bool $enforcePendingPlanLimits = true): ?Subscription
    {
        $user->load('subscription.plan');
        $subscription = $user->subscription;

        if (!$subscription || !$subscription->isActive() || !$subscription->plan) {
            return null;
        }

        if (!$enforcePendingPlanLimits) {
            return $subscription;
        }

        $subscription = $this->refreshStripeSubscriptionForPendingBotEnforcement($subscription);

        return $this->enforceDuePlanLimitsIfNeeded($subscription);
    }

    public function activePlanForUser(User $user, bool $enforcePendingPlanLimits = true): ?Plan
    {
        return $this->activeSubscriptionForUser($user, $enforcePendingPlanLimits)?->plan;
    }

    public function shouldEnforcePlanLimits(User $user): bool
    {
        $subscription = $this->activeSubscriptionForUser($user);

        if (!$subscription) {
            return true;
        }

        return $subscription->shouldEnforceBotPlanLimitsNow();
    }

    public function allowedExchangeIdsForUser(User $user): array
    {
        if (!$this->shouldEnforcePlanLimits($user)) {
            return [];
        }

        $plan = $this->activePlanForUser($user);

        if (!$plan) {
            return [];
        }

        return array_values(array_unique(array_merge(
            $plan->getAllowedExchangeIds(),
            $this->developmentStageOverrideExchangeIdsForUser($user)
        )));
    }

    public function allowsExchangeForUser(User $user, int $exchangeId): bool
    {
        if (!$this->shouldEnforcePlanLimits($user)) {
            return true;
        }

        $plan = $this->activePlanForUser($user);

        if (!$plan) {
            return true;
        }

        if ($plan->allowsExchange($exchangeId)) {
            return true;
        }

        return $this->isDevelopmentStageOverrideExchangeIdForUser($user, $exchangeId);
    }

    public function assertExchangeAllowed(User $user, ExchangeApiKey $account): void
    {
        if (!$this->shouldEnforcePlanLimits($user)) {
            return;
        }

        $plan = $this->activePlanForUser($user);

        if (!$plan || $plan->allowsExchange((int) $account->exchange_id)) {
            return;
        }

        if ($this->isDevelopmentStageOverrideForUser($user, $account)) {
            return;
        }

        $account->loadMissing('exchange');
        $exchangeName = $account->exchange?->displayLabel() ?? 'selected exchange';

        throw ValidationException::withMessages([
            'exchange_api_key_id' => "Your current plan does not allow {$exchangeName} bots.",
        ]);
    }

    public function maxExchangeTargetsForUser(User $user): int
    {
        return $this->activePlanForUser($user)?->maxExchangeTargetsPerBot() ?? 1;
    }

    public function maxExchangeTargetsForCopier(User $user, Bot $parentBot): int
    {
        return $parentBot->allow_copier_multi_exchange
            ? $this->maxExchangeTargetsForUser($user)
            : 1;
    }

    public function assertExecutionTargetAccounts(
        User $user,
        Collection $accounts,
        ?Bot $parentBot = null
    ): void {
        if ($accounts->isEmpty()) {
            throw ValidationException::withMessages([
                'exchange_api_key_ids' => 'Select at least one execution exchange account.',
            ]);
        }

        if ($accounts->pluck('id')->unique()->count() !== $accounts->count()) {
            throw ValidationException::withMessages([
                'exchange_api_key_ids' => 'Duplicate execution exchange accounts are not allowed.',
            ]);
        }

        if ($accounts->contains(fn (ExchangeApiKey $account) => (int) $account->user_id !== (int) $user->id)) {
            throw ValidationException::withMessages([
                'exchange_api_key_ids' => 'Every selected execution exchange account must belong to you.',
            ]);
        }

        $maximum = $parentBot
            ? $this->maxExchangeTargetsForCopier($user, $parentBot)
            : $this->maxExchangeTargetsForUser($user);

        if ($accounts->count() > $maximum) {
            $message = $parentBot && !$parentBot->allow_copier_multi_exchange
                ? 'The bot owner allows copiers to use one exchange account.'
                : "Your current plan allows up to {$maximum} exchange account(s) per bot.";

            throw ValidationException::withMessages([
                'exchange_api_key_ids' => $message,
            ]);
        }

        foreach ($accounts as $account) {
            $this->assertExchangeAllowed($user, $account);
        }
    }

    public function assertPublicBotAccessAllowed(User $user, Bot $bot): void
    {
        $allowedPlanIds = $bot->getPublicAccessPlanIds();

        if (empty($allowedPlanIds)) {
            return;
        }

        $plan = $this->activePlanForUser($user);

        if ($plan && $bot->allowsPublicAccessForPlanId((int) $plan->id)) {
            return;
        }

        $labels = Plan::query()
            ->whereIn('id', $allowedPlanIds)
            ->orderBy('price')
            ->orderBy('interval')
            ->orderBy('name')
            ->get()
            ->map(function (Plan $allowedPlan): string {
                return $allowedPlan->name . ' (' . $allowedPlan->interval_label . ')';
            })
            ->values();

        $message = $labels->isNotEmpty()
            ? 'This Marketplace bot is available to these plans: ' . $labels->implode(', ') . '.'
            : 'This Marketplace bot is not available to your current plan.';

        throw ValidationException::withMessages([
            'subscription' => $message,
        ]);
    }
    public function assertCanRunAdditionalBot(User $user, ?Bot $ignoreBot = null): void
    {
        if (!$this->shouldEnforcePlanLimits($user)) {
            return;
        }

        $plan = $this->activePlanForUser($user);

        if (!$plan || $plan->isUnlimitedBots()) {
            return;
        }

        $activeBotCount = Bot::query()
            ->where('user_id', $user->id)
            ->where('status', 1)
            ->when($ignoreBot, fn ($query) => $query->where('id', '!=', $ignoreBot->id))
            ->count();

        if ($activeBotCount < (int) $plan->max_active_bots) {
            return;
        }

        throw ValidationException::withMessages([
            'subscription' => 'You have reached your plan bot limit. Upgrade your plan to run more bots.',
        ]);
    }

    public function assertChildBotLeverageWithinParentLimit(Bot $parentBot, int $requestedLeverage): void
    {
        if ($requestedLeverage > (int) $parentBot->leverage) {
            throw ValidationException::withMessages([
                'leverage' => 'Leverage cannot exceed the parent bot\'s leverage of ' . (int) $parentBot->leverage . 'x.',
            ]);
        }
    }

    public function marginLimitForUser(User $user): ?float
    {
        if (!$this->shouldEnforcePlanLimits($user)) {
            return null;
        }

        $plan = $this->activePlanForUser($user);

        if (!$plan) {
            return null;
        }

        return $plan->getBotMarginLimit();
    }

    public function allowsBotSharingForUser(User $user): bool
    {
        $subscription = $this->activeSubscriptionForUser($user);

        return $subscription
            && ($subscription->plan->allowsBotSharing() || $subscription->hasGrandfatheredBotSharingAccess());
    }

    public function assertBotSharingAllowed(User $user): void
    {
        if ($this->allowsBotSharingForUser($user)) {
            return;
        }

        throw ValidationException::withMessages([
            'subscription' => 'Your current plan does not include bot sharing. Upgrade your plan to invite copiers.',
        ]);
    }

    public function assertMarginWithinPlanLimit(
        User $user,
        float $investmentValue,
        string $field = 'investment_value',
        string $label = 'initial margin'
    ): void
    {
        $marginLimit = $this->marginLimitForUser($user);

        if (is_null($marginLimit)) {
            return;
        }

        if ($investmentValue <= $marginLimit + 0.00000001) {
            return;
        }

        throw ValidationException::withMessages([
            $field => 'Your current plan allows up to '
                . number_format($marginLimit, 2, '.', ',')
                . ' USDT ' . $label . ' per bot.',
        ]);
    }

    protected function enforceDuePlanLimitsIfNeeded(Subscription $subscription): Subscription
    {
        if (!$subscription->shouldEnforceBotPlanLimitsNow()) {
            return $subscription;
        }

        if (
            !is_null($subscription->bot_limits_enforced_at)
            && is_null($subscription->bot_limits_blocked_due_to_open_positions_at)
        ) {
            return $subscription;
        }

        try {
            app(BotPlanPolicyEnforcementService::class)->enforceForSubscription(
                $subscription->fresh(['plan', 'user']) ?? $subscription->loadMissing(['plan', 'user'])
            );
        } catch (\Throwable $e) {
            Log::warning('Failed to auto-enforce due bot plan limits during access checks.', [
                'subscription_id' => $subscription->id,
                'user_id' => $subscription->user_id,
                'error' => $e->getMessage(),
            ]);
        }

        return $subscription->fresh(['plan', 'user']) ?? $subscription;
    }

    protected function refreshStripeSubscriptionForPendingBotEnforcement(Subscription $subscription): Subscription
    {
        if (
            !$subscription->isStripeManaged()
            || is_null($subscription->bot_limits_enforce_after)
            || !is_null($subscription->bot_limits_enforced_at)
        ) {
            return $subscription;
        }

        try {
            return app(StripeBillingService::class)->refreshLocalSubscriptionState($subscription, true)
                ->loadMissing('plan');
        } catch (\Throwable $e) {
            Log::warning('Failed to refresh Stripe subscription before bot plan access check.', [
                'subscription_id' => $subscription->id,
                'user_id' => $subscription->user_id,
                'error' => $e->getMessage(),
            ]);
        }

        return $subscription;
    }

    protected function developmentStageOverrideExchangeIdsForUser(User $user): array
    {
        return Exchange::query()
            ->selectable()
            ->where('is_visible', true)
            ->get()
            ->filter(fn (Exchange $exchange) => $this->isDevelopmentStageOverrideForUser($user, $exchange))
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();
    }

    protected function isDevelopmentStageOverrideExchangeIdForUser(User $user, int $exchangeId): bool
    {
        if ($exchangeId <= 0) {
            return false;
        }

        $exchange = Exchange::query()->find($exchangeId);

        if (!$exchange) {
            return false;
        }

        return $this->isDevelopmentStageOverrideForUser($user, $exchange);
    }

    protected function isDevelopmentStageOverrideForUser(User $user, Exchange|ExchangeApiKey $subject): bool
    {
        $exchangeSettings = $this->exchangeSettings();

        if (!$exchangeSettings->developmentStageEnabled($subject)) {
            return false;
        }

        return $exchangeSettings->isExchangeAccessibleToUser($subject, $user);
    }

    protected function exchangeSettings(): ExchangeSettingsService
    {
        return app(ExchangeSettingsService::class);
    }
}
