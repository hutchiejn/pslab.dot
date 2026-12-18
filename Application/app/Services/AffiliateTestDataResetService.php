<?php

namespace App\Services;

use App\Models\AffiliateCommission;
use App\Models\AffiliatePayoutDetail;
use App\Models\AffiliatePayoutRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AffiliateTestDataResetService
{
    public const DEMO_USER_EMAILS = [
        'admin@demo.com',
        'user@demo.com',
        'john.trader@demo.com',
        'sarah.investor@demo.com',
        'mike.crypto@demo.com',
    ];

    public function summary(): array
    {
        return [
            'users_before' => User::count(),
            'non_demo_users_before' => User::query()
                ->whereNotIn('email', self::DEMO_USER_EMAILS)
                ->count(),
            'affiliate_commissions_before' => Schema::hasTable('affiliate_commissions')
                ? AffiliateCommission::count()
                : 0,
            'affiliate_payout_requests_before' => Schema::hasTable('affiliate_payout_requests')
                ? AffiliatePayoutRequest::count()
                : 0,
            'affiliate_payout_details_before' => Schema::hasTable('affiliate_payout_details')
                ? AffiliatePayoutDetail::count()
                : 0,
        ];
    }

    public function reset(): array
    {
        return DB::transaction(function () {
            $deletedCommissions = Schema::hasTable('affiliate_commissions')
                ? AffiliateCommission::query()->delete()
                : 0;

            $deletedPayoutRequests = Schema::hasTable('affiliate_payout_requests')
                ? AffiliatePayoutRequest::query()->delete()
                : 0;

            $deletedPayoutDetails = Schema::hasTable('affiliate_payout_details')
                ? AffiliatePayoutDetail::query()->delete()
                : 0;

            $deletedUsers = User::query()
                ->whereNotIn('email', self::DEMO_USER_EMAILS)
                ->delete();

            return [
                'deleted_non_demo_users' => $deletedUsers,
                'deleted_affiliate_commissions' => $deletedCommissions,
                'deleted_affiliate_payout_requests' => $deletedPayoutRequests,
                'deleted_affiliate_payout_details' => $deletedPayoutDetails,
                'users_after' => User::count(),
                'non_demo_users_after' => User::query()
                    ->whereNotIn('email', self::DEMO_USER_EMAILS)
                    ->count(),
                'affiliate_commissions_after' => Schema::hasTable('affiliate_commissions')
                    ? AffiliateCommission::count()
                    : 0,
                'affiliate_payout_requests_after' => Schema::hasTable('affiliate_payout_requests')
                    ? AffiliatePayoutRequest::count()
                    : 0,
                'affiliate_payout_details_after' => Schema::hasTable('affiliate_payout_details')
                    ? AffiliatePayoutDetail::count()
                    : 0,
                'remaining_demo_users' => User::query()
                    ->whereIn('email', self::DEMO_USER_EMAILS)
                    ->orderBy('id')
                    ->pluck('email')
                    ->values()
                    ->all(),
            ];
        });
    }
}
