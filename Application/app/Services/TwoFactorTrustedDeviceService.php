<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;

class TwoFactorTrustedDeviceService
{
    public const COOKIE_NAME = 'psl_2fa_trusted';

    public function isTrusted(Request $request, User $user): bool
    {
        return hash_equals($this->token($user), (string) $request->cookie(self::COOKIE_NAME, ''));
    }

    public function trust(User $user): void
    {
        Cookie::queue(cookie(
            self::COOKIE_NAME,
            $this->token($user),
            $this->minutes()
        ));
    }

    public function forget(): void
    {
        Cookie::queue(Cookie::forget(self::COOKIE_NAME));
    }

    public function token(User $user): string
    {
        return $user->id . '|' . hash_hmac(
            'sha256',
            implode('|', [$user->id, $user->password, $user->google2fa_secret]),
            (string) config('app.key')
        );
    }

    protected function minutes(): int
    {
        $days = (int) data_get(settings('general'), 'two_factor_trust_days', 15);

        return max(1, min(365, $days)) * 1440;
    }
}
