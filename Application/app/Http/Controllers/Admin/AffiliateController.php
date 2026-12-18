<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AffiliateCommission;
use App\Models\AffiliatePayoutRequest;
use App\Models\User;
use App\Services\AffiliatePayoutRequestService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use RuntimeException;

class AffiliateController extends Controller
{
    public function index()
    {
        $affiliates = User::query()
            ->whereNotNull('referral_code')
            ->withCount('referredUsers')
            ->withSum('affiliateCommissions', 'commission_amount')
            ->latest('id')
            ->paginate(25);

        return view('admin.affiliates.index', [
            'affiliates' => $affiliates,
        ]);
    }

    public function show(User $user)
    {
        $user->load(['affiliatePayoutDetail'])
            ->loadCount('referredUsers')
            ->loadSum('affiliateCommissions', 'commission_amount');

        $referredUsers = $user->referredUsers()
            ->with('subscription.plan')
            ->latest('referred_at')
            ->paginate(20);

        $commissions = AffiliateCommission::query()
            ->where('affiliate_user_id', $user->id)
            ->with(['referredUser:id,firstname,lastname,email', 'subscription.plan'])
            ->latest('id')
            ->limit(20)
            ->get();

        $summary = [
            'pending_commissions' => (float) AffiliateCommission::query()
                ->where('affiliate_user_id', $user->id)
                ->where('status', AffiliateCommission::STATUS_PENDING)
                ->sum('commission_amount'),
            'approved_commissions' => (float) AffiliateCommission::query()
                ->where('affiliate_user_id', $user->id)
                ->where('status', AffiliateCommission::STATUS_APPROVED)
                ->sum('commission_amount'),
            'paid_commissions' => (float) AffiliateCommission::query()
                ->where('affiliate_user_id', $user->id)
                ->where('status', AffiliateCommission::STATUS_PAID)
                ->sum('commission_amount'),
        ];

        return view('admin.affiliates.show', [
            'affiliate' => $user,
            'referredUsers' => $referredUsers,
            'commissions' => $commissions,
            'summary' => $summary,
        ]);
    }

    public function commissions()
    {
        $commissions = AffiliateCommission::query()
            ->with([
                'affiliateUser:id,firstname,lastname,email',
                'referredUser:id,firstname,lastname,email',
                'subscription.plan',
                'payoutRequest:id,status',
            ])
            ->latest('id')
            ->paginate(30);

        return view('admin.affiliates.commissions', [
            'commissions' => $commissions,
        ]);
    }

    public function updateCommissionStatus(Request $request, AffiliateCommission $commission)
    {
        $validator = Validator::make($request->all(), [
            'status' => ['required', 'in:' . implode(',', [
                AffiliateCommission::STATUS_PENDING,
                AffiliateCommission::STATUS_APPROVED,
                AffiliateCommission::STATUS_REJECTED,
                AffiliateCommission::STATUS_CANCELLED,
            ])],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                toastr()->error($error);
            }

            return back();
        }

        if (!is_null($commission->affiliate_payout_request_id)) {
            toastr()->error('This commission is already attached to a payout request and can no longer be updated here.');

            return back();
        }

        $commission->update([
            'status' => $request->status,
        ]);

        toastr()->success('Affiliate commission status updated successfully.');

        return back();
    }

    public function payoutRequests()
    {
        $payoutRequests = AffiliatePayoutRequest::query()
            ->with([
                'affiliateUser:id,firstname,lastname,email',
                'commissions:id,affiliate_payout_request_id,commission_amount,status',
            ])
            ->latest('id')
            ->paginate(30);

        return view('admin.affiliates.payout-requests', [
            'payoutRequests' => $payoutRequests,
        ]);
    }

    public function showPayoutRequest(AffiliatePayoutRequest $payoutRequest)
    {
        $payoutRequest->load([
            'affiliateUser:id,firstname,lastname,email',
            'commissions.referredUser:id,firstname,lastname,email',
            'commissions.subscription.plan',
        ]);

        return view('admin.affiliates.payout-request-show', [
            'payoutRequest' => $payoutRequest,
        ]);
    }

    public function updatePayoutRequestStatus(
        Request $request,
        AffiliatePayoutRequest $payoutRequest,
        AffiliatePayoutRequestService $affiliatePayoutRequestService
    ) {
        $validator = Validator::make($request->all(), [
            'status' => ['required', 'in:' . implode(',', [
                AffiliatePayoutRequest::STATUS_PENDING,
                AffiliatePayoutRequest::STATUS_PROCESSING,
                AffiliatePayoutRequest::STATUS_PAID,
                AffiliatePayoutRequest::STATUS_REJECTED,
            ])],
            'admin_notes' => ['nullable', 'string', 'max:5000'],
            'payout_reference' => ['nullable', 'string', 'max:255'],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                toastr()->error($error);
            }

            return back();
        }

        try {
            $affiliatePayoutRequestService->updateStatus(
                $payoutRequest,
                (string) $request->input('status'),
                $request->filled('admin_notes') ? trim((string) $request->input('admin_notes')) : null,
                $request->filled('payout_reference') ? trim((string) $request->input('payout_reference')) : null,
            );
        } catch (RuntimeException $e) {
            toastr()->error($e->getMessage());

            return back();
        }

        toastr()->success('Affiliate payout request updated successfully.');

        return back();
    }
}
