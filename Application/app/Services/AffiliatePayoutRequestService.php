<?php

namespace App\Services;

use App\Models\AffiliateCommission;
use App\Models\AffiliatePayoutDetail;
use App\Models\AffiliatePayoutRequest;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class AffiliatePayoutRequestService
{
    public function __construct(
        protected AffiliateSettingsService $affiliateSettingsService,
    ) {
    }

    public function minimumPayoutAmount(): float
    {
        return $this->affiliateSettingsService->minimumPayoutRequestAmount();
    }

    public function eligibleCommissionsQuery(User $user)
    {
        return AffiliateCommission::query()
            ->where('affiliate_user_id', $user->id)
            ->where('status', AffiliateCommission::STATUS_APPROVED)
            ->whereNull('affiliate_payout_request_id');
    }

    public function eligibleCommissions(User $user): Collection
    {
        return $this->eligibleCommissionsQuery($user)
            ->latest('id')
            ->get();
    }

    public function availableBalance(User $user): float
    {
        return round((float) $this->eligibleCommissionsQuery($user)->sum('commission_amount'), 2);
    }

    public function activeRequest(User $user): ?AffiliatePayoutRequest
    {
        return AffiliatePayoutRequest::query()
            ->where('affiliate_user_id', $user->id)
            ->whereIn('status', [
                AffiliatePayoutRequest::STATUS_PENDING,
                AffiliatePayoutRequest::STATUS_PROCESSING,
            ])
            ->latest('id')
            ->first();
    }

    public function payoutState(User $user): array
    {
        $user->loadMissing('affiliatePayoutDetail');

        $payoutDetail = $user->affiliatePayoutDetail;
        $availableBalance = $this->availableBalance($user);
        $minimumAmount = $this->minimumPayoutAmount();
        $activeRequest = $this->activeRequest($user);
        $hasValidPayoutDetail = $this->hasValidPayoutDetail($payoutDetail);

        $canRequest = $hasValidPayoutDetail
            && !$activeRequest
            && $availableBalance >= $minimumAmount;

        return [
            'available_balance' => $availableBalance,
            'minimum_amount' => $minimumAmount,
            'active_request' => $activeRequest,
            'has_valid_payout_detail' => $hasValidPayoutDetail,
            'can_request' => $canRequest,
            'blocked_reason' => $this->resolveBlockedReason(
                $availableBalance,
                $minimumAmount,
                $payoutDetail,
                $activeRequest
            ),
        ];
    }

    public function createRequest(User $user): AffiliatePayoutRequest
    {
        $user->loadMissing('affiliatePayoutDetail');
        $payoutState = $this->payoutState($user);

        if (!$payoutState['can_request']) {
            throw new RuntimeException($payoutState['blocked_reason'] ?: 'This affiliate payout request cannot be created right now.');
        }

        /** @var \Illuminate\Support\Collection<int, AffiliateCommission> $commissions */
        $commissions = $this->eligibleCommissions($user);

        if ($commissions->isEmpty()) {
            throw new RuntimeException('There are no approved unpaid commissions available for payout.');
        }

        $payoutDetail = $user->affiliatePayoutDetail;
        $currency = (string) ($commissions->first()?->currency ?: (settings('currency')->code ?? 'USD'));

        return DB::transaction(function () use ($user, $payoutDetail, $commissions, $currency) {
            $request = AffiliatePayoutRequest::create([
                'affiliate_user_id' => $user->id,
                'payout_method' => (string) $payoutDetail->payout_method,
                'payout_details_snapshot' => (array) $payoutDetail->payout_details,
                'total_amount' => round((float) $commissions->sum('commission_amount'), 2),
                'currency' => $currency,
                'status' => AffiliatePayoutRequest::STATUS_PENDING,
                'requested_at' => now(),
            ]);

            AffiliateCommission::query()
                ->whereIn('id', $commissions->pluck('id'))
                ->update([
                    'affiliate_payout_request_id' => $request->id,
                ]);

            return $request->fresh(['commissions', 'affiliateUser']);
        });
    }

    public function updateStatus(
        AffiliatePayoutRequest $request,
        string $status,
        ?string $adminNotes = null,
        ?string $payoutReference = null
    ): AffiliatePayoutRequest {
        $allowedStatuses = [
            AffiliatePayoutRequest::STATUS_PENDING,
            AffiliatePayoutRequest::STATUS_PROCESSING,
            AffiliatePayoutRequest::STATUS_PAID,
            AffiliatePayoutRequest::STATUS_REJECTED,
        ];

        if (!in_array($status, $allowedStatuses, true)) {
            throw new RuntimeException('Invalid affiliate payout request status.');
        }

        $this->assertTransitionAllowed($request, $status);

        return DB::transaction(function () use ($request, $status, $adminNotes, $payoutReference) {
            $request->loadMissing('commissions');

            $attributes = [
                'status' => $status,
                'admin_notes' => $adminNotes,
                'payout_reference' => $payoutReference,
            ];

            if ($status === AffiliatePayoutRequest::STATUS_PENDING) {
                $attributes['processed_at'] = null;
                $attributes['paid_at'] = null;
            }

            if ($status === AffiliatePayoutRequest::STATUS_PROCESSING) {
                $attributes['processed_at'] = $request->processed_at ?: now();
                $attributes['paid_at'] = null;
            }

            if ($status === AffiliatePayoutRequest::STATUS_PAID) {
                if ($request->commissions->isEmpty()) {
                    throw new RuntimeException('This payout request has no linked commissions to mark as paid.');
                }

                $attributes['processed_at'] = $request->processed_at ?: now();
                $attributes['paid_at'] = now();

                $request->commissions()->update([
                    'status' => AffiliateCommission::STATUS_PAID,
                ]);
            }

            if ($status === AffiliatePayoutRequest::STATUS_REJECTED) {
                $request->commissions()->update([
                    'affiliate_payout_request_id' => null,
                ]);

                $attributes['paid_at'] = null;
            }

            $request->update($attributes);

            return $request->fresh(['commissions', 'affiliateUser']);
        });
    }

    protected function hasValidPayoutDetail(?AffiliatePayoutDetail $payoutDetail): bool
    {
        if (!$payoutDetail || !$payoutDetail->is_active) {
            return false;
        }

        if (!$this->affiliateSettingsService->isPayoutMethodAllowed($payoutDetail->payout_method)) {
            return false;
        }

        return !empty((array) $payoutDetail->payout_details);
    }

    protected function resolveBlockedReason(
        float $availableBalance,
        float $minimumAmount,
        ?AffiliatePayoutDetail $payoutDetail,
        ?AffiliatePayoutRequest $activeRequest
    ): ?string {
        if ($activeRequest) {
            return 'You already have an affiliate payout request being reviewed.';
        }

        if (!$payoutDetail || !$payoutDetail->is_active) {
            return 'Add your payout method details before requesting an affiliate payout.';
        }

        if (!$this->affiliateSettingsService->isPayoutMethodAllowed($payoutDetail->payout_method)) {
            return 'Your saved payout method is no longer allowed. Please update it before requesting payout.';
        }

        if (empty((array) $payoutDetail->payout_details)) {
            return 'Add your payout details before requesting an affiliate payout.';
        }

        if ($availableBalance < $minimumAmount) {
            return 'Your approved commission balance has not reached the minimum payout amount yet.';
        }

        return null;
    }

    protected function assertTransitionAllowed(AffiliatePayoutRequest $request, string $nextStatus): void
    {
        $currentStatus = $request->status;

        if ($currentStatus === AffiliatePayoutRequest::STATUS_PAID && $nextStatus !== AffiliatePayoutRequest::STATUS_PAID) {
            throw new RuntimeException('Paid affiliate payout requests cannot be changed.');
        }

        if ($currentStatus === AffiliatePayoutRequest::STATUS_REJECTED && $nextStatus !== AffiliatePayoutRequest::STATUS_REJECTED) {
            throw new RuntimeException('Rejected affiliate payout requests cannot be changed.');
        }

        $allowedTransitions = [
            AffiliatePayoutRequest::STATUS_PENDING => [
                AffiliatePayoutRequest::STATUS_PENDING,
                AffiliatePayoutRequest::STATUS_PROCESSING,
                AffiliatePayoutRequest::STATUS_REJECTED,
            ],
            AffiliatePayoutRequest::STATUS_PROCESSING => [
                AffiliatePayoutRequest::STATUS_PENDING,
                AffiliatePayoutRequest::STATUS_PROCESSING,
                AffiliatePayoutRequest::STATUS_PAID,
                AffiliatePayoutRequest::STATUS_REJECTED,
            ],
            AffiliatePayoutRequest::STATUS_PAID => [
                AffiliatePayoutRequest::STATUS_PAID,
            ],
            AffiliatePayoutRequest::STATUS_REJECTED => [
                AffiliatePayoutRequest::STATUS_REJECTED,
            ],
        ];

        if (!in_array($nextStatus, $allowedTransitions[$currentStatus] ?? [], true)) {
            throw new RuntimeException('This affiliate payout request status transition is not allowed.');
        }
    }
}
