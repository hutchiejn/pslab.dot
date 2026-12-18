<?php

namespace App\Services;

use App\Models\Subscription;
use App\Notifications\Subscriptions\SubscriptionBillingRecoveryNotification;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

class SubscriptionBillingRecoveryReminderService
{
    public const TEMPLATE_ALIAS = 'subscription_billing_recovery';
    public const DEFAULT_INTERVAL_DAYS = 7;
    public const DEFAULT_SETTINGS = [
        'billing_recovery_reminder_enabled' => 1,
        'billing_recovery_reminder_interval_days' => self::DEFAULT_INTERVAL_DAYS,
    ];
    public const INTERVAL_OPTIONS = [1, 2, 3, 7, 14, 30];

    public function __construct(
        protected StripeBillingService $stripeBillingService
    ) {
    }

    public function sendDueReminders(?Carbon $now = null): int
    {
        if (!$this->isEnabled()) {
            return 0;
        }

        $now = $now ? $now->copy() : Carbon::now();
        $sent = 0;

        foreach ($this->dueSubscriptions($now) as $subscription) {
            if ($this->deliverReminder($subscription, $now)) {
                $sent++;
            }
        }

        return $sent;
    }

    public function sendReminderIfDue(Subscription $subscription, ?Carbon $now = null): bool
    {
        if (!$this->isEnabled()) {
            return false;
        }

        $now = $now ? $now->copy() : Carbon::now();
        $subscription->loadMissing(['user', 'plan']);

        if (!$subscription->user || !$subscription->plan || $subscription->plan->isFree()) {
            return false;
        }

        if ($this->shouldAggressivelyRefreshFromStripe()) {
            $subscription = $this->stripeBillingService->refreshLocalSubscriptionState($subscription, true);
            $subscription->loadMissing(['user', 'plan']);
        }

        if (
            !$subscription->isBillingRecoveryRequired()
            || !$this->isDueForReminder($subscription, $now)
        ) {
            return false;
        }

        return $this->deliverReminder($subscription, $now);
    }

    public function dueSubscriptions(?Carbon $now = null): Collection
    {
        $now = $now ? $now->copy() : Carbon::now();

        if (
            !Subscription::hasLifecycleColumn('billing_recovery_reminder_last_sent_at')
            || !Subscription::hasLifecycleColumn('billing_recovery_reminder_count')
        ) {
            return collect();
        }

        return $this->candidateSubscriptions()
            ->filter(function (Subscription $subscription) use ($now) {
                return $subscription->isBillingRecoveryRequired()
                    && $this->isDueForReminder($subscription, $now);
            })
            ->values();
    }

    public function isEnabled(): bool
    {
        if (!(bool) $this->subscriptionSettings()['billing_recovery_reminder_enabled']) {
            return false;
        }

        $smtp = settings('smtp');
        if (!$smtp || empty($smtp->status)) {
            return false;
        }

        $template = mailTemplate(self::TEMPLATE_ALIAS);

        return $template && (bool) $template->status;
    }

    public function getIntervalDays(): int
    {
        $interval = (int) $this->subscriptionSettings()['billing_recovery_reminder_interval_days'];

        return in_array($interval, self::INTERVAL_OPTIONS, true)
            ? $interval
            : self::DEFAULT_INTERVAL_DAYS;
    }

    public function buildNotificationContext(Subscription $subscription): array
    {
        return [
            'billing_status' => $this->billingStatusLabel($subscription),
            'grace_end_date' => $this->formatDateForNotification(
                $subscription->grace_ends_at
                    ?: $subscription->current_period_end_at
                    ?: $subscription->expiry_at,
                $subscription->user
            ),
            'expiry_date' => $this->formatDateForNotification(
                $subscription->expired_at
                    ?: $subscription->current_period_end_at
                    ?: $subscription->expiry_at,
                $subscription->user
            ),
            'billing_url' => route('user.settings.billing'),
        ];
    }

    protected function candidateSubscriptions(): Collection
    {
        $query = Subscription::query()
            ->with(['user', 'plan'])
            ->whereHas('user')
            ->whereHas('plan', function ($query) {
                $query->where('is_free', false);
            })
            ->where('status', Subscription::STATUS_ACTIVE)
            ->whereNotNull('stripe_subscription_id');

        if (!$this->shouldAggressivelyRefreshFromStripe()) {
            $query->where(function ($query) {
                $query->whereIn('stripe_status', ['past_due', 'unpaid', 'incomplete_expired']);

                if (Subscription::hasLifecycleColumn('billing_action_required_at')) {
                    $query->orWhereNotNull('billing_action_required_at');
                }

                if (Subscription::hasLifecycleColumn('expired_at')) {
                    $query->orWhereNotNull('expired_at');
                }

                if (Subscription::hasLifecycleColumn('overdue_started_at')) {
                    $query->orWhereNotNull('overdue_started_at');
                }
            });
        }

        $subscriptions = $query
            ->orderBy('id')
            ->get();

        if (!$this->shouldAggressivelyRefreshFromStripe()) {
            return $subscriptions;
        }

        return $subscriptions
            ->map(function (Subscription $subscription) {
                $refreshed = $this->stripeBillingService->refreshLocalSubscriptionState($subscription, true);
                $refreshed->loadMissing(['user', 'plan']);

                return $refreshed;
            })
            ->filter(function (Subscription $subscription) {
                return $subscription->status === Subscription::STATUS_ACTIVE
                    && $subscription->user
                    && $subscription->plan
                    && !$subscription->plan->isFree();
            })
            ->values();
    }

    protected function isDueForReminder(Subscription $subscription, Carbon $now): bool
    {
        if (is_null($subscription->billing_recovery_reminder_last_sent_at)) {
            return true;
        }

        return $subscription->billing_recovery_reminder_last_sent_at
            ->copy()
            ->addDays($this->getIntervalDays())
            ->lessThanOrEqualTo($now);
    }

    protected function billingStatusLabel(Subscription $subscription): string
    {
        if ($subscription->isPaymentActionRequired()) {
            return 'Payment confirmation required';
        }

        if ($subscription->isOverdue()) {
            return 'Payment overdue';
        }

        if ($subscription->isExpired()) {
            return 'Expired after failed payment';
        }

        return 'Billing recovery required';
    }

    protected function formatDateForNotification($date, $user = null): string
    {
        return $date ? dateFormat($date, $user) : 'Not available';
    }

    protected function subscriptionSettings(): array
    {
        return array_merge(
            self::DEFAULT_SETTINGS,
            (array) (settings('subscription') ?: [])
        );
    }

    protected function deliverReminder(Subscription $subscription, Carbon $now): bool
    {
        $subscription->user->notify(
            new SubscriptionBillingRecoveryNotification(
                $subscription,
                $this->buildNotificationContext($subscription)
            )
        );

        $subscription->forceFill([
            'billing_recovery_reminder_last_sent_at' => $now,
            'billing_recovery_reminder_count' => (int) $subscription->billing_recovery_reminder_count + 1,
        ]);

        $saved = $subscription->saveQuietly();

        if (!$saved) {
            Log::warning('Billing recovery reminder was sent but the tracking state was not saved.', [
                'subscription_id' => $subscription->id,
                'user_id' => $subscription->user_id,
            ]);
        }

        return $saved;
    }

    protected function shouldAggressivelyRefreshFromStripe(): bool
    {
        if (app()->environment(['local', 'testing'])) {
            return true;
        }

        try {
            return (bool) data_get($this->stripeBillingService->getGateway(), 'test_mode', false);
        } catch (\Throwable $e) {
            return false;
        }
    }
}
