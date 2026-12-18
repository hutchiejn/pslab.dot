<?php

namespace App\Services;

use App\Models\AffiliateCommission;
use App\Models\Subscription;
use App\Models\Transaction;
use App\Models\User;
use Carbon\Carbon;

class AffiliateCommissionService
{
    public function __construct(
        protected AffiliateSettingsService $affiliateSettingsService,
    ) {
    }

    public function createForTransaction(Transaction $transaction, ?Subscription $subscription = null): ?AffiliateCommission
    {
        $transaction->loadMissing(['user.subscription', 'user.subscription.plan']);

        if (!$transaction->isPaid()) {
            return null;
        }

        if ((float) $transaction->total <= 0) {
            return null;
        }

        $subscriber = $transaction->user;

        if (!$subscriber || !$subscriber->referrer_id) {
            return null;
        }

        $affiliate = User::find($subscriber->referrer_id);

        if (!$affiliate) {
            return null;
        }

        if ($this->hasDuplicateCommission($transaction, $subscriber)) {
            return null;
        }

        $window = $this->resolveEligibilityWindow($subscriber, $transaction);

        if (!$window['eligible']) {
            return null;
        }

        $percentage = $this->affiliateSettingsService->commissionPercentageForAffiliate($affiliate);
        $amountPaid = round((float) $transaction->total, 2);
        $commissionAmount = round($amountPaid * ($percentage / 100), 2);

        if ($commissionAmount <= 0) {
            return null;
        }

        return AffiliateCommission::create([
            'affiliate_user_id' => $affiliate->id,
            'referred_user_id' => $subscriber->id,
            'subscription_id' => $subscription?->id ?? $subscriber->subscription?->id,
            'transaction_id' => $transaction->id,
            'payment_id' => $transaction->payment_id,
            'amount_paid' => $amountPaid,
            'commission_percentage' => $percentage,
            'commission_amount' => $commissionAmount,
            'currency' => (string) (settings('currency')->code ?? 'USD'),
            'status' => AffiliateCommission::STATUS_PENDING,
            'eligible_period' => $window['period'],
            'source_type' => $this->resolveSourceType($transaction),
        ]);
    }

    protected function hasDuplicateCommission(Transaction $transaction, User $subscriber): bool
    {
        return AffiliateCommission::query()
            ->where(function ($query) use ($transaction) {
                $query->where('transaction_id', $transaction->id);

                if (!empty($transaction->payment_id)) {
                    $query->orWhere('payment_id', $transaction->payment_id);
                }
            })
            ->where('referred_user_id', $subscriber->id)
            ->exists();
    }

    protected function resolveEligibilityWindow(User $subscriber, Transaction $transaction): array
    {
        $period = $this->affiliateSettingsService->commissionDurationModel();

        if ($period === AffiliateSettingsService::COMMISSION_MODEL_RECURRING) {
            return [
                'eligible' => true,
                'period' => $period,
            ];
        }

        $firstPaidTransaction = Transaction::query()
            ->where('user_id', $subscriber->id)
            ->where('status', Transaction::STATUS_PAID)
            ->where('total', '>', 0)
            ->orderBy('created_at')
            ->orderBy('id')
            ->first();

        if (!$firstPaidTransaction) {
            return [
                'eligible' => false,
                'period' => $period,
            ];
        }

        if ($period === AffiliateSettingsService::COMMISSION_MODEL_FIRST_MONTH) {
            return [
                'eligible' => $firstPaidTransaction->id === $transaction->id,
                'period' => $period,
            ];
        }

        $firstPaidAt = Carbon::parse($firstPaidTransaction->created_at);
        $transactionAt = Carbon::parse($transaction->created_at);
        $windowEnd = match ($period) {
            AffiliateSettingsService::COMMISSION_MODEL_FIRST_WEEK => $firstPaidAt->copy()->addWeek(),
            AffiliateSettingsService::COMMISSION_MODEL_FIRST_THREE_MONTHS => $firstPaidAt->copy()->addMonthsNoOverflow(3),
            default => $firstPaidAt->copy()->addYearNoOverflow(),
        };

        return [
            'eligible' => $transactionAt->lte($windowEnd),
            'period' => $period,
        ];
    }

    protected function resolveSourceType(Transaction $transaction): string
    {
        return match ((int) $transaction->type) {
            1 => 'new_subscription',
            2 => 'renewal',
            3 => 'upgrade',
            4 => 'downgrade',
            default => 'subscription_payment',
        };
    }
}
