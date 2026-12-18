<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;

class ReferralTrackingService
{
    public const COOKIE_NAME = 'psl_referral_code';

    public function __construct(
        protected AffiliateSettingsService $affiliateSettingsService,
        protected ReferralCodeService $referralCodeService,
    ) {
    }

    public function findReferrerByCode(mixed $code): ?User
    {
        $sanitizedCode = $this->referralCodeService->sanitizeCode($code);

        if ($sanitizedCode === '') {
            return null;
        }

        return User::where('referral_code', $sanitizedCode)->first();
    }

    public function storeReferralCookie(User $referrer): void
    {
        $minutes = $this->affiliateSettingsService->referralCookieDurationDays() * 1440;

        Cookie::queue(cookie(
            self::COOKIE_NAME,
            (string) $referrer->referral_code,
            $minutes,
            '/',
            null,
            request()->isSecure(),
            false,
            false,
            'lax'
        ));
    }

    public function forgetReferralCookie(): void
    {
        Cookie::queue(Cookie::forget(self::COOKIE_NAME));
    }

    public function resolveReferrerFromRequest(Request $request): ?User
    {
        return $this->findReferrerByCode($request->cookie(self::COOKIE_NAME));
    }

    public function bindReferrerToUser(User $user, Request $request): void
    {
        if (!is_null($user->referrer_id)) {
            return;
        }

        $referrer = $this->resolveReferrerFromRequest($request);

        if (!$referrer) {
            return;
        }

        if ($referrer->id === $user->id) {
            $this->forgetReferralCookie();

            return;
        }

        if (!empty($user->email) && !empty($referrer->email) && strcasecmp($user->email, $referrer->email) === 0) {
            $this->forgetReferralCookie();

            return;
        }

        $user->forceFill([
            'referrer_id' => $referrer->id,
            'referred_at' => now(),
        ])->saveQuietly();

        $this->forgetReferralCookie();
    }
}
