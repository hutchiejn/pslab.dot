<?php

namespace App\Console\Commands\Subscriptions;

use App\Models\Subscription;
use App\Services\StripeBillingService;
use Illuminate\Console\Command;

class SyncStripeOverdueSubscriptions extends Command
{
    protected $signature = 'subscriptions:stripe-overdue-sync';

    protected $description = 'Synchronize Stripe-managed subscription lifecycle changes into local access state';

    public function __construct(protected StripeBillingService $stripeBillingService)
    {
        parent::__construct();
    }

    public function handle()
    {
        $subscriptions = Subscription::notFree()
            ->whereNotNull('stripe_subscription_id')
            ->where(function ($query) {
                $query->overdue();

                if (Subscription::hasLifecycleColumn('expired_at')) {
                    $query->orWhereNotNull('expired_at');
                }

                $query->orWhere('cancel_at_period_end', true);
            })
            ->with(['user', 'plan'])
            ->get();

        foreach ($subscriptions as $subscription) {
            $subscription = $this->stripeBillingService->refreshLocalSubscriptionState($subscription);

            $effectiveNow = $this->stripeBillingService->resolveLifecycleNowForSubscription($subscription);
            $earliestOpenInvoiceAt = $this->stripeBillingService->resolveEarliestOpenInvoiceTimestamp($subscription);

            if (
                $subscription->isOverdue()
                && $earliestOpenInvoiceAt
                && (
                    !$subscription->overdue_started_at
                    || $earliestOpenInvoiceAt->lt($subscription->overdue_started_at)
                )
            ) {
                $updates = [];

                if (Subscription::hasLifecycleColumn('overdue_started_at')) {
                    $updates['overdue_started_at'] = $earliestOpenInvoiceAt;
                }

                if (Subscription::hasLifecycleColumn('grace_ends_at')) {
                    $updates['grace_ends_at'] = $earliestOpenInvoiceAt->copy()->addDays($subscription->getGracePeriodDays());
                }

                if (!empty($updates)) {
                    $subscription->forceFill($updates)->save();
                    $subscription->refresh();
                }
            }

            if ($subscription->isOverdue() && (!$subscription->overdue_started_at || !$subscription->grace_ends_at)) {
                $subscription->markOverdue($effectiveNow);
                $subscription->save();
                $subscription->refresh();
            }

            if (
                $subscription->isOverdue()
                && !$subscription->isExpired()
                && $subscription->grace_ends_at
                && $effectiveNow->greaterThanOrEqualTo($subscription->grace_ends_at)
            ) {
                $subscription->markLocallyExpired(Subscription::EXPIRED_REASON_PAYMENT_GRACE, $effectiveNow);
                $subscription->save();
                $subscription->refresh();
            }

            $this->stripeBillingService->ensureExpiredAdminNotification($subscription, $effectiveNow);
        }

        return self::SUCCESS;
    }
}
