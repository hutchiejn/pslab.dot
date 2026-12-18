<?php

namespace App\Services;

class TwoFactorOtpService
{
    public function verify(?string $secret, string $otpCode): array
    {
        $secret = is_string($secret) ? trim($secret) : '';
        $otpCode = trim((string) $otpCode);

        if ($secret === '') {
            return [
                'ok' => false,
                'reason' => 'missing_secret',
                'message' => '2FA secret is missing or cannot be decrypted. Please reset 2FA.',
            ];
        }

        $window = (int) config('google2fa.window', 1);
        $window = max(0, $window);

        try {
            $google2fa = app('pragmarx.google2fa');
            $valid = (bool) $google2fa->verifyKey($secret, $otpCode, $window);

            return [
                'ok' => $valid,
                'reason' => $valid ? null : 'invalid_otp',
                'message' => $valid ? null : 'Invalid OTP code.',
            ];
        } catch (\Throwable $e) {
            return [
                'ok' => false,
                'reason' => 'verification_error',
                'message' => 'Unable to verify OTP right now. Please try again.',
            ];
        }
    }
}

