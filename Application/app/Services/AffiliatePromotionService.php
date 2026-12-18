<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Cache;

class AffiliatePromotionService
{
    public function forDashboard(User $user): ?array
    {
        $percentage = app(AffiliateSettingsService::class)->commissionPercentageForAffiliate($user);
        if ($percentage <= 0) {
            return null;
        }

        // ponytail: cache-backed frequency cap; use durable user state if cache resets must preserve it.
        if (!Cache::add('affiliate-promotion:user:' . $user->id, true, now()->addDay())) {
            return null;
        }

        return [
            'percentage' => rtrim(rtrim(number_format($percentage, 2, '.', ''), '0'), '.'),
            'referral_url' => app(ReferralCodeService::class)->referralUrlForUser($user),
        ];
    }
}
