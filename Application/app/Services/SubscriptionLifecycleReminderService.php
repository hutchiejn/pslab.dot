<?php

namespace App\Services;

use App\Models\Subscription;
use App\Notifications\Subscriptions\SubscriptionAboutToExpiredNotification;
use App\Notifications\Subscriptions\SubscriptionExpiredNotification;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class SubscriptionLifecycleReminderService
{
    public function sendExpiredReminders(?Carbon $now = null): int
    {
        $effectiveNow = $now ? $now->copy() : now();

        app(ScriptAccessService::class)->syncExpiredTradingviewUsernames($effectiveNow);

        if (!$this->isTemplateEnabled('subscription_expired')) {
            return 0;
        }

        $reminderThreshold = $effectiveNow->copy()->subDays((int) settings('subscription')->expired_reminder);

        $subscriptions = Subscription::notFree()
            ->expiredReminderNotSent()
            ->with(['user', 'plan'])
            ->where(function ($query) use ($reminderThreshold) {
                $query->where(function ($legacyQuery) use ($reminderThreshold) {
                    $legacyQuery->whereNull('stripe_subscription_id')
                        ->where('status', Subscription::STATUS_ACTIVE)
                        ->where('expiry_at', '<=', $reminderThreshold);
                })->orWhere(function ($stripeQuery) use ($reminderThreshold) {
                    if (!Subscription::hasLifecycleColumn('expired_at')) {
                        $stripeQuery->whereRaw('1 = 0');

                        return;
                    }

                    $stripeQuery->whereNotNull('expired_at')
                        ->where('expired_at', '<=', $reminderThreshold);
                });
            })
            ->get();

        return $this->notifyUsersOnce(
            $subscriptions,
            'expired_reminder',
            fn (Subscription $subscription) => new SubscriptionExpiredNotification($subscription),
            fn (Collection $userSubscriptions) => $userSubscriptions
                ->sortByDesc(fn (Subscription $subscription) => $this->dateTimestamp(
                    $subscription->getEffectiveAccessEndDate() ?: $subscription->expiry_at
                ))
                ->first()
        );
    }

    public function sendAboutToExpireReminders(): int
    {
        if (!$this->isTemplateEnabled('subscription_about_expired')) {
            return 0;
        }

        $subscriptions = Subscription::notFree()
            ->isAboutToExpire()
            ->aboutToExpireReminderNotSent()
            ->with(['user', 'plan'])
            ->get();

        return $this->notifyUsersOnce(
            $subscriptions,
            'about_to_expire_reminder',
            fn (Subscription $subscription) => new SubscriptionAboutToExpiredNotification($subscription),
            fn (Collection $userSubscriptions) => $userSubscriptions
                ->sortBy(fn (Subscription $subscription) => $this->dateTimestamp(
                    $subscription->getReminderDate() ?: $subscription->expiry_at,
                    PHP_INT_MAX
                ))
                ->first()
        );
    }

    protected function notifyUsersOnce(
        Collection $subscriptions,
        string $reminderColumn,
        callable $notificationFactory,
        callable $subscriptionSelector
    ): int {
        $sent = 0;

        foreach ($subscriptions->groupBy('user_id') as $userSubscriptions) {
            /** @var \App\Models\Subscription|null $subscription */
            $subscription = $subscriptionSelector($userSubscriptions->values());

            if (!$subscription || !$subscription->user) {
                continue;
            }

            // Claim the reminder rows first so overlapping scheduler runs do not email the same user twice.
            $claimed = Subscription::query()
                ->whereIn('id', $userSubscriptions->pluck('id'))
                ->where($reminderColumn, false)
                ->update([$reminderColumn => true]);

            if ($claimed === 0) {
                continue;
            }

            $subscription->user->notify($notificationFactory($subscription));
            $sent++;
        }

        return $sent;
    }

    protected function isTemplateEnabled(string $alias): bool
    {
        return (bool) optional(mailTemplate($alias))->status;
    }

    protected function dateTimestamp($date, int $fallback = 0): int
    {
        return $date instanceof Carbon ? $date->getTimestamp() : $fallback;
    }
}
