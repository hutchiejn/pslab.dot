<?php

namespace App\Services;

use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;

class AccountSubscriptionDisplayService
{
    public function __construct(
        protected StripeBillingService $stripeBillingService
    ) {
    }

    public function buildForUser(User $user): array
    {
        $user->loadMissing('subscription.plan');

        $subscription = $this->syncUserSubscription($user);

        return [
            'subscription' => $subscription,
            'plan' => $subscription?->plan,
            'display' => $this->build($subscription, $subscription?->plan),
            'pending_feature_changes_notice' => $this->buildPendingFeatureChangesNotice($subscription, $subscription?->plan),
            'is_manual_subscription' => $subscription ? $subscription->isManualSubscription() : false,
        ];
    }

    public function syncUserSubscription(User $user): ?Subscription
    {
        $subscription = $user->subscription;

        if ($subscription && $subscription->isStripeManaged()) {
            $subscription = $this->stripeBillingService->refreshLocalSubscriptionState($subscription);
            $user->setRelation('subscription', $subscription);
        }

        return $subscription;
    }

    public function build(?Subscription $subscription, ?Plan $plan = null): array
    {
        if (!$subscription) {
            return $this->makeNoPlanDisplay();
        }

        if ($subscription->isCancelScheduled()) {
            return $this->makeCancelScheduledDisplay($subscription, $plan);
        }

        if ($subscription->isPaymentActionRequired()) {
            return $this->makeActionRequiredDisplay($subscription, $plan);
        }

        if ($subscription->isExpired()) {
            return $this->makeExpiredDisplay($subscription, $plan);
        }

        if ($subscription->isBillingRecoveryRequired()) {
            return $this->makeOverdueDisplay($subscription, $plan);
        }

        if ($plan && $subscription->isActive()) {
            return $this->makeActiveDisplay($subscription, $plan);
        }

        return $this->makeInactiveDisplay($subscription, $plan);
    }

    protected function makeNoPlanDisplay(): array
    {
        return [
            'state' => 'no-plan',
            'reason' => 'missing',
            'plan_name' => 'No active plan',
            'headline' => 'No active plan',
            'description' => 'Choose a Tradeless plan to get started.',
            'badge_label' => 'Action needed',
            'badge_class' => 'badge-soft badge-warn',
            'card_class' => 'acx-stat-card-warn',
            'card_state' => 'action',
            'date' => null,
            'date_label' => lang('Next bill date', 'account'),
            'date_status' => 'pending',
            'date_description' => 'Activate a plan to set your next billing schedule.',
            'notice' => null,
            'action' => [
                'type' => 'link',
                'method' => 'GET',
                'label' => 'View pricing',
                'url' => route('pricing'),
                'icon' => 'fa-solid fa-rocket',
            ],
        ];
    }

    protected function makeCancelScheduledDisplay(Subscription $subscription, ?Plan $plan): array
    {
        $planName = $plan?->name ?? 'No active plan';
        $isTrial = $subscription->stripe_status === 'trialing';
        $accessEndsAt = $subscription->getEffectiveAccessEndDate()
            ?? $subscription->current_period_end_at
            ?? $subscription->expiry_at;
        $trialCancellationCopy = 'Your trial stays active until it ends. Automatic billing is off.';

        return [
            'state' => 'cancel-scheduled',
            'reason' => $isTrial ? 'trial_cancel_scheduled' : 'cancelled',
            'plan_name' => $planName,
            'headline' => $planName,
            'description' => $isTrial ? $trialCancellationCopy : lang('subscription cancelled active description', 'account'),
            'badge_label' => $isTrial ? 'Trial ending' : 'Active',
            'badge_class' => 'badge-soft badge-warn',
            'card_class' => 'acx-stat-card-warn',
            'card_state' => 'action',
            'date' => $accessEndsAt,
            'date_label' => $isTrial ? 'Trial ends' : lang('Cancels on', 'account'),
            'date_status' => 'action',
            'date_description' => $isTrial ? 'Trial access ends on this date.' : lang('subscription cancelled active date description', 'account'),
            'notice' => [
                'tone' => 'warning',
                'class' => 'alert alert-warning',
                'message' => $isTrial ? $trialCancellationCopy : str_replace(
                    '{date}',
                    dateFormat($accessEndsAt),
                    lang('subscription cancelled active notice', 'account')
                ),
            ],
            'action' => $this->makeResumeBillingLinkAction(),
        ];
    }

    protected function makeActionRequiredDisplay(Subscription $subscription, ?Plan $plan): array
    {
        return [
            'state' => 'action-required',
            'reason' => 'payment_action_required',
            'plan_name' => $plan?->name ?? 'Action required',
            'headline' => 'Action required',
            'description' => 'Stripe needs additional card authentication before the latest invoice can be collected.',
            'badge_label' => 'Action required',
            'badge_class' => 'badge-soft badge-warn',
            'card_class' => 'acx-stat-card-warn',
            'card_state' => 'action',
            'date' => $subscription->getEffectiveAccessEndDate() ?? $subscription->current_period_end_at ?? $subscription->expiry_at,
            'date_label' => 'Resolve billing before',
            'date_status' => 'action',
            'date_description' => 'Complete the manual verification before this date to keep access uninterrupted.',
            'notice' => [
                'tone' => 'warning',
                'class' => 'alert alert-warning',
                'message' => 'Stripe needs additional card authentication before the latest invoice can be collected. Open Billing Center and complete the verification step.',
            ],
            'action' => [
                'type' => 'link',
                'method' => 'GET',
                'label' => 'Complete billing verification',
                'url' => route('user.settings.billing'),
                'icon' => 'fa-solid fa-shield-halved',
            ],
        ];
    }

    protected function makeExpiredDisplay(Subscription $subscription, ?Plan $plan): array
    {
        if ($subscription->expired_reason === Subscription::EXPIRED_REASON_STRIPE_TRIAL_ENDED) {
            $message = 'Your free trial has ended. Choose a plan to restore access.';

            return [
                'state' => 'expired',
                'reason' => 'trial_ended',
                'headline' => 'Trial expired',
                'description' => $message,
                'badge_label' => 'Trial expired',
                'date' => $subscription->expired_at,
                'date_label' => 'Trial ended on',
                'date_description' => 'Trial access ended on this date.',
                'notice' => ['tone' => 'danger', 'class' => 'alert alert-danger', 'message' => $message],
            ] + $this->makeInactiveDisplay($subscription, $plan);
        }

        $requiresManualBillingStep = !is_null(data_get($subscription, 'billing_action_required_at'));

        return [
            'state' => 'expired',
            'reason' => 'expired',
            'plan_name' => $plan?->name ?? 'No active plan',
            'headline' => 'Expired',
            'description' => $requiresManualBillingStep
                ? 'Billing grace ended and Stripe still needs additional card authentication before access can be restored.'
                : 'Your billing grace period ended. Restore billing to reactivate your Tradeless subscription.',
            'badge_label' => 'Expired',
            'badge_class' => 'badge-soft badge-warn',
            'card_class' => 'acx-stat-card-warn',
            'card_state' => 'action',
            'date' => $subscription->getEffectiveAccessEndDate() ?? $subscription->expired_at ?? $subscription->current_period_end_at ?? $subscription->expiry_at,
            'date_label' => 'Access expired on',
            'date_status' => 'action',
            'date_description' => $requiresManualBillingStep
                ? 'Open Billing Center to complete Stripe verification and reactivate your subscription.'
                : 'Restore billing to reactivate your Tradeless subscription.',
            'notice' => [
                'tone' => 'danger',
                'class' => 'alert alert-danger',
                'message' => $requiresManualBillingStep
                    ? 'Your billing grace period ended and Stripe still needs additional card authentication before the latest invoice can be collected. Open Billing Center to complete the manual step and restore access.'
                    : 'Your billing grace period ended. Restore billing in Billing Center to reactivate your Tradeless subscription.',
            ],
            'action' => [
                'type' => 'link',
                'method' => 'GET',
                'label' => 'Restore billing',
                'url' => route('user.settings.billing'),
                'icon' => 'fa-solid fa-credit-card',
            ],
        ];
    }

    protected function makeOverdueDisplay(Subscription $subscription, ?Plan $plan): array
    {
        return [
            'state' => 'overdue',
            'reason' => 'payment_issue',
            'plan_name' => $plan?->name ?? 'Overdue',
            'headline' => 'Overdue',
            'description' => 'Your payment method was declined or needs more funds. Update billing before access expires.',
            'badge_label' => 'Overdue',
            'badge_class' => 'badge-soft badge-warn',
            'card_class' => 'acx-stat-card-warn',
            'card_state' => 'action',
            'date' => $subscription->getEffectiveAccessEndDate() ?? $subscription->grace_ends_at ?? $subscription->current_period_end_at ?? $subscription->expiry_at,
            'date_label' => 'Grace period ends',
            'date_status' => 'action',
            'date_description' => 'Resolve billing before this date to keep your plan active.',
            'notice' => [
                'tone' => 'warning',
                'class' => 'alert alert-warning',
                'message' => 'Your payment is overdue. Update your billing details before the grace period ends to keep your Tradeless plan active.',
            ],
            'action' => [
                'type' => 'link',
                'method' => 'GET',
                'label' => 'Open billing',
                'url' => route('user.settings.billing'),
                'icon' => 'fa-solid fa-credit-card',
            ],
        ];
    }

    protected function makeActiveDisplay(Subscription $subscription, Plan $plan): array
    {
        $isTrial = $subscription->isStripeManaged() && $subscription->stripe_status === 'trialing';
        $nextBillingDate = $subscription->isStripeManaged()
            ? ($subscription->current_period_end_at ?? $subscription->expiry_at)
            : $subscription->expiry_at;

        return [
            'state' => 'active',
            'reason' => 'active',
            'plan_name' => $plan->name,
            'headline' => $plan->name,
            'description' => $isTrial
                ? 'Your trial is active. Stripe starts billing when the trial ends unless you cancel before then.'
                : 'Your Tradeless subscription is active.',
            'badge_label' => $isTrial ? 'Trial active' : 'Complete',
            'badge_class' => 'badge-soft badge-ok',
            'card_class' => 'acx-stat-card-ok',
            'card_state' => 'complete',
            'date' => $nextBillingDate,
            'date_label' => $isTrial ? 'Trial ends' : lang('Next bill date', 'account'),
            'date_status' => 'complete',
            'date_description' => $isTrial ? 'Paid billing begins on this date.' : 'Keep an eye on your renewal date so access stays uninterrupted.',
            'notice' => null,
            'action' => null,
        ];
    }

    protected function makeInactiveDisplay(Subscription $subscription, ?Plan $plan): array
    {
        $accessEndedAt = $subscription->ended_at
            ?? $subscription->current_period_end_at
            ?? $subscription->expired_at
            ?? $subscription->expiry_at;

        return [
            'state' => 'inactive',
            'reason' => 'inactive',
            'plan_name' => 'No active plan',
            'headline' => 'No active plan',
            'description' => 'Recurring billing has ended for this subscription. Choose a plan again to restore access.',
            'badge_label' => 'Action needed',
            'badge_class' => 'badge-soft badge-warn',
            'card_class' => 'acx-stat-card-warn',
            'card_state' => 'action',
            'date' => $accessEndedAt,
            'date_label' => 'Access ended on',
            'date_status' => 'action',
            'date_description' => 'Resubscribe to start a new billing period and restore access.',
            'notice' => [
                'tone' => 'danger',
                'class' => 'alert alert-danger',
                'message' => $accessEndedAt
                    ? 'Your subscription period ended on ' . dateFormat($accessEndedAt) . '. Resubscribe to restore access.'
                    : 'Your subscription has ended. Resubscribe to restore access.',
            ],
            'action' => [
                'type' => 'link',
                'method' => 'GET',
                'label' => lang('Resubscribe', 'account'),
                'url' => route('pricing'),
                'icon' => 'fa-solid fa-rocket',
            ],
        ];
    }

    protected function makeResumeBillingLinkAction(): array
    {
        return [
            'type' => 'link',
            'method' => 'GET',
            'label' => lang('Resume Plan', 'account'),
            'url' => route('user.settings.billing'),
            'icon' => 'fa-solid fa-rotate-left',
        ];
    }

    protected function buildPendingFeatureChangesNotice(?Subscription $subscription, ?Plan $plan): ?array
    {
        if (!$subscription || !$plan || !$subscription->isActive()) {
            return null;
        }

        if (!$subscription->hasPendingFeatureChanges()) {
            return null;
        }

        $applyAt = $subscription->getPendingFeatureChangeApplyMoment();
        if (!$applyAt) {
            return null;
        }

        $pendingChanges = (array) $subscription->pending_feature_changes;
        $details = $this->describePendingFeatures($pendingChanges);

        if (empty($details)) {
            return null;
        }

        $isPast = $applyAt->lessThanOrEqualTo(now());

        $callout = [
            'class' => $isPast ? 'alert alert-warning' : 'alert alert-info',
            'icon' => $isPast ? 'fa-solid fa-triangle-exclamation' : 'fa-solid fa-calendar-days',
            'title' => $isPast ? 'Plan update is now due' : 'Plan update at the next renewal',
            'message' => $isPast
                ? 'Your grace period has ended and the updated plan perks will take effect shortly.'
                : sprintf(
                    'A few plan perks will change on %s. Your current access stays intact until then.',
                    $applyAt->toDayDateTimeString()
                ),
            'details' => $details,
            'apply_at' => $applyAt->toDayDateTimeString(),
            'action' => [
                'label' => 'Review my subscription',
                'url' => route('user.settings.subscription'),
            ],
        ];

        return [
            'current_plan' => [
                'label' => 'Current Plan',
                'name' => $plan->name,
                'summary' => $isPast ? 'Awaiting plan update' : 'Protected until renewal',
            ],
            'upgrade_action' => [
                'label' => 'Review pricing',
                'url' => route('pricing'),
                'icon' => 'fa-solid fa-star',
            ],
        ] + $callout;
    }

    protected function describePendingFeatures(array $pendingChanges): array
    {
        $lines = [];

        foreach ($pendingChanges as $featureKey => $entries) {
            if (!is_array($entries) || empty($entries)) {
                continue;
            }

            $count = count($entries);
            $label = str_replace('_', ' ', $featureKey);
            $lines[] = $count === 1
                ? "1 {$label} will change on the next renewal"
                : "{$count} {$label} will change on the next renewal";
        }

        return $lines;
    }
}
