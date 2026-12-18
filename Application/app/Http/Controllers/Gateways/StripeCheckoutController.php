<?php

namespace App\Http\Controllers\Gateways;

use App\Http\Controllers\Controller;
use App\Models\Transaction;
use App\Services\StripeBillingService;
use Illuminate\Http\Request;
use Stripe\Checkout\Session as StripeSession;

class StripeCheckoutController extends Controller
{
    public static function process($trx)
    {
        if ($trx->status != 0) {
            $data['error'] = true;
            $data['msg'] = lang('Invalid or expired transaction', 'checkout');
            return json_encode($data);
        }
        try {
            $stripeBillingService = app(StripeBillingService::class);
            $session = $stripeBillingService->createCheckoutSession(
                $trx,
                request()->cookie(StripeBillingService::TRIAL_BROWSER_COOKIE),
                request()->input('trial_browser_fingerprint'),
            );

            if ($session) {
                $data['error'] = false;
                $data['redirectUrl'] = $session->url;
                return json_encode($data);
            }
        } catch (\Exception $e) {
            $data['error'] = true;
            $data['msg'] = $e->getMessage();
            return json_encode($data);
        }
    }

    public function ipn(Request $request, StripeBillingService $stripeBillingService)
    {
        $session_id = $request->session_id;

        if (empty($session_id)) {
            toastr()->error(lang('Payment failed', 'checkout'));
            return redirect()->route('user.settings.subscription');
        }

        try {
            $stripeBillingService->configure();
            $trx = Transaction::where('user_id', authUser()->id)
                ->where(function ($query) use ($session_id) {
                    $query->where('stripe_checkout_session_id', $session_id)
                        ->orWhere('payment_id', $session_id);
                })->first();

            if (is_null($trx)) {
                toastr()->error(lang('Invalid or expired transaction', 'checkout'));
                return redirect()->route('user.settings.subscription');
            }

            $session = StripeSession::retrieve($session_id);

            if ($session->status !== 'complete') {
                toastr()->error(lang('Payment failed', 'checkout'));
                return redirect()->route('user.settings.subscription');
            }

            $subscription = $stripeBillingService->synchronizeCheckoutSessionById($session_id, $trx->user_id);

            if (!$subscription && $trx->trial_days > 0 && $trx->fresh()->isCancelled()) {
                toastr()->error('A free trial is unavailable for this browser or card. No trial access was granted.');
                return redirect()->route('pricing');
            }

            toastr()->success('Checkout completed. We are confirming your Stripe subscription.');

            return redirect()->route('user.settings.subscription.success', $trx->checkout_id);
        } catch (\Exception $e) {
            toastr()->error(lang('Payment failed', 'checkout'));
            return redirect()->route('user.settings.subscription');
        }
    }
}
