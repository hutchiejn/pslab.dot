<?php

namespace App\Http\Controllers;

use App\Services\ReferralTrackingService;
use Illuminate\Http\RedirectResponse;

class ReferralController extends Controller
{
    public function visit(string $code, ReferralTrackingService $referralTrackingService): RedirectResponse
    {
        $referrer = $referralTrackingService->findReferrerByCode($code);

        if ($referrer) {
            $referralTrackingService->storeReferralCookie($referrer);
        } else {
            $referralTrackingService->forgetReferralCookie();
        }

        if (auth()->check()) {
            return redirect()->route('user.dashboard.index');
        }

        return redirect()->route('register');
    }
}
