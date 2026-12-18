<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Str;

class ReferralCodeService
{
    public function generateUniqueCode(int $length = 8): string
    {
        $alphabet = '23456789abcdefghjkmnpqrstuvwxyz';

        do {
            $code = '';

            for ($i = 0; $i < $length; $i++) {
                $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
        } while (User::where('referral_code', $code)->exists());

        return $code;
    }

    public function ensureUserHasCode(User $user): string
    {
        if (!empty($user->referral_code)) {
            return (string) $user->referral_code;
        }

        $code = $this->generateUniqueCode();

        $user->forceFill([
            'referral_code' => $code,
        ])->saveQuietly();

        return $code;
    }

    public function referralUrlForUser(User $user): string
    {
        $code = $this->ensureUserHasCode($user);

        return url('/r/' . $code);
    }

    public function sanitizeCode(mixed $code): string
    {
        return Str::lower(trim((string) $code));
    }
}
