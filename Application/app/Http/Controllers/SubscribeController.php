<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Models\Transaction;
use App\Services\StripeBillingService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class SubscribeController extends Controller
{
    protected StripeBillingService $stripeBillingService;

    public function __construct(StripeBillingService $stripeBillingService)
    {
        $this->stripeBillingService = $stripeBillingService;
    }

    public function subscribe(Request $request, $id, $type)
    {
        $plan = Plan::findOrFail($id);
        $user = authUser();
        $subscription = $user->subscription;
        $hasInactiveSubscription = $subscription
            && ($subscription->isExpired() || $subscription->isCancelled());
        switch ($type) {
            case 'subscribe':
                abort_if($user->isSubscribed() && !$hasInactiveSubscription, 401);
                $type = 1;
                break;
            case "renew":
                if ($user->isSubscribed()) {
                    abort_if($subscription->isFree() || $subscription->plan->id != $plan->id, 401);
                    if ($subscription->isCancelScheduled() || $subscription->isAboutToExpire() || $subscription->isExpired()) {
                        $type = 2;
                    } else {
                        abort(401);
                    }
                } else {
                    abort(401);
                }
                break;
            case "upgrade":
                abort_if(!$user->isSubscribed() || $hasInactiveSubscription || $subscription->plan_id == $plan->id, 401);
                $type = 3;
                break;
            case "downgrade":
                abort_if(
                    !$user->isSubscribed()
                    || $hasInactiveSubscription
                    || $subscription->plan_id == $plan->id
                    || $plan->price > $subscription->plan->price && $plan->interval > $subscription->plan->interval,
                    401
                );
                $type = 4;
                break;
            default:
                return abort(404);
                break;
        }

        if (
            $user->isSubscribed()
            && $user->subscription->isStripeManaged()
            && !$this->stripeBillingService->shouldStartFreshCheckout($user->subscription, $type)
        ) {
            return $this->handleStripeManagedSubscriptionAction($user, $plan, $type);
        }

        $transaction = $this->createCheckoutTransaction($user, $plan, $type, !$request->boolean('without_trial'));

        if ($transaction) {
            return redirect()->route('checkout.index', $transaction->checkout_id);
        }
    }

    protected function handleStripeManagedSubscriptionAction($user, Plan $plan, int $type)
    {
        if ($type == 2) {
            if ($user->subscription->isCancelScheduled()) {
                return redirect()->route('user.settings.subscription.manage-billing', ['return_to' => 'pricing']);
            } else {
                toastr()->info('This subscription already renews automatically through Stripe.');
            }

            return redirect()->route('user.settings.subscription');
        }

        if ($plan->isFree()) {
            toastr()->info('Switching from a Stripe subscription to a free plan happens after the paid billing period ends. Please use Billing Center to cancel the paid subscription first.');
            return redirect()->route('user.settings.subscription');
        }

        if (!$plan->supportsStripeBilling()) {
            toastr()->error('The selected plan is not configured for Stripe recurring billing.');
            return back();
        }

        $transaction = $this->createStripeManagedChangeTransaction($user, $plan, $type);

        try {
            $this->stripeBillingService->changeSubscriptionPlan($transaction);

            if ($type == 4) {
                toastr()->success('Your subscription plan was updated successfully.');
            } else {
                toastr()->success('Your plan change was submitted. Stripe will confirm the payment shortly.');
            }

            return redirect()->route('user.settings.subscription.success', $transaction->checkout_id);
        } catch (\Throwable $e) {
            $transaction->update([
                'status' => Transaction::STATUS_CANCELLED,
            ]);

            toastr()->error($e->getMessage());

            return back();
        }
    }

    protected function createCheckoutTransaction($user, Plan $plan, int $type, bool $offerTrial): Transaction
    {
        $checkoutId = sha1(Str::random(40) . time());
        $tax = ($plan->price * countryTax($user->address->country ?? ipInfo()->location->country)) / 100;
        $total = ($plan->price + $tax);
        $detailsBeforeDiscount = [
            'price' => priceFormat($plan->price),
            'tax' => priceFormat($tax),
            'total' => priceFormat($total),
        ];
        $offeredTrialDays = $offerTrial && in_array($type, [1, 3], true)
            ? $this->stripeBillingService->availableTrialDays($plan) : 0;
        $trialDays = $offeredTrialDays > 0 && $this->stripeBillingService->isEligibleForTrial($user)
            ? $offeredTrialDays : 0;

        return Transaction::create([
            'checkout_id' => $checkoutId,
            'user_id' => $user->id,
            'plan_id' => $plan->id,
            'details_before_discount' => $detailsBeforeDiscount,
            'price' => priceFormat($plan->price),
            'tax' => $tax,
            'total' => $total,
            'type' => $type,
            ...($trialDays > 0 ? ['trial_days' => $trialDays] : []),
        ]);
    }

    protected function createStripeManagedChangeTransaction($user, Plan $plan, int $type): Transaction
    {
        $zeroDetails = [
            'price' => priceFormat(0),
            'tax' => priceFormat(0),
            'total' => priceFormat(0),
        ];

        return Transaction::create([
            'checkout_id' => sha1(Str::random(40) . time()),
            'user_id' => $user->id,
            'plan_id' => $plan->id,
            'details_before_discount' => $zeroDetails,
            'price' => 0,
            'tax' => 0,
            'total' => 0,
            'type' => $type,
        ]);
    }
}
