<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\AffiliatePayoutDetail;
use App\Models\AffiliatePayoutRequest;
use App\Services\AffiliateSettingsService;
use App\Services\AffiliatePayoutRequestService;
use App\Services\ReferralCodeService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use RuntimeException;

class AffiliateController extends Controller
{
    public function index(
        AffiliateSettingsService $affiliateSettingsService,
        ReferralCodeService $referralCodeService,
        AffiliatePayoutRequestService $affiliatePayoutRequestService
    )
    {
        $user = $this->user()->fresh(['affiliatePayoutDetail']);
        $referralUrl = $referralCodeService->referralUrlForUser($user);
        $allowedPayoutMethods = $affiliateSettingsService->allowedPayoutMethods();
        $payoutLabels = $affiliateSettingsService->payoutMethodLabels();
        $payoutMethodSchemas = $affiliateSettingsService->payoutMethodFormSchemas();
        $payoutState = $affiliatePayoutRequestService->payoutState($user);

        $stats = [
            'total_referred_users' => $user->referredUsers()->count(),
            'total_pending_commission' => (float) $user->affiliateCommissions()
                ->where('status', \App\Models\AffiliateCommission::STATUS_PENDING)
                ->sum('commission_amount'),
            'total_paid_commission' => (float) $user->affiliateCommissions()
                ->where('status', \App\Models\AffiliateCommission::STATUS_PAID)
                ->sum('commission_amount'),
            'total_commission_earned' => (float) $user->affiliateCommissions()
                ->whereNotIn('status', [
                    \App\Models\AffiliateCommission::STATUS_REJECTED,
                    \App\Models\AffiliateCommission::STATUS_CANCELLED,
                ])
                ->sum('commission_amount'),
            'available_for_payout' => $payoutState['available_balance'],
        ];

        $commissions = $user->affiliateCommissions()
            ->with('referredUser:id,firstname,lastname,email')
            ->latest('id')
            ->paginate(15);

        $payoutRequests = $user->affiliatePayoutRequests()
            ->latest('id')
            ->paginate(10, ['*'], 'payout_page');

        return view('user.settings.affiliate', [
            'user' => $user,
            'referralUrl' => $referralUrl,
            'allowedPayoutMethods' => $allowedPayoutMethods,
            'payoutLabels' => $payoutLabels,
            'payoutMethodSchemas' => $payoutMethodSchemas,
            'payoutState' => $payoutState,
            'stats' => $stats,
            'commissions' => $commissions,
            'payoutRequests' => $payoutRequests,
            'referrals' => $user->referredUsers()->select('id', 'firstname', 'lastname', 'referred_at')->latest('referred_at')->limit(5)->get(),
        ]);
    }

    public function updatePayout(Request $request, AffiliateSettingsService $affiliateSettingsService)
    {
        $allowedPayoutMethods = $affiliateSettingsService->allowedPayoutMethods();

        $baseValidator = Validator::make($request->all(), [
            'payout_method' => ['required', 'string', 'in:' . implode(',', $allowedPayoutMethods)],
        ]);

        if ($baseValidator->fails()) {
            foreach ($baseValidator->errors()->all() as $error) {
                toastr()->error($error);
            }

            return back()->withErrors($baseValidator)->withInput();
        }

        $detailValidator = Validator::make(
            $request->all(),
            $affiliateSettingsService->payoutMethodValidationRules($request->payout_method),
            [],
            $affiliateSettingsService->payoutMethodValidationAttributes($request->payout_method)
        );

        if ($detailValidator->fails()) {
            foreach ($detailValidator->errors()->all() as $error) {
                toastr()->error($error);
            }

            return back()->withErrors($detailValidator)->withInput();
        }

        AffiliatePayoutDetail::updateOrCreate(
            ['user_id' => $this->user()->id],
            [
                'payout_method' => $request->payout_method,
                'payout_details' => $affiliateSettingsService->normalizePayoutDetails(
                    $request->payout_method,
                    (array) $request->input('payout_details', [])
                ),
                'is_active' => true,
            ]
        );

        toastr()->success('Affiliate payout details updated successfully.');

        return back();
    }

    public function requestPayout(AffiliatePayoutRequestService $affiliatePayoutRequestService)
    {
        try {
            $affiliatePayoutRequestService->createRequest($this->user());
        } catch (RuntimeException $e) {
            toastr()->error($e->getMessage());

            return back();
        }

        toastr()->success('Affiliate payout request submitted successfully.');

        return back();
    }

    private function user()
    {
        return authUser();
    }
}
