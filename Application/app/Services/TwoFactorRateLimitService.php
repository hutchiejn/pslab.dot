<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

class TwoFactorRateLimitService
{
    private const MAX_ATTEMPTS = 5;
    private const DECAY_SECONDS = 900;

    public function hit(string $actorType, int|string $actorId, Request $request): void
    {
        RateLimiter::hit(
            $this->key($actorType, $actorId, $request),
            self::DECAY_SECONDS
        );
    }

    public function clear(string $actorType, int|string $actorId, Request $request): void
    {
        RateLimiter::clear($this->key($actorType, $actorId, $request));
    }

    public function lockoutSeconds(string $actorType, int|string $actorId, Request $request): int
    {
        $key = $this->key($actorType, $actorId, $request);

        if (!RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            return 0;
        }

        return RateLimiter::availableIn($key);
    }

    private function key(string $actorType, int|string $actorId, Request $request): string
    {
        return implode('|', [
            '2fa',
            $actorType,
            (string) $actorId,
            (string) $request->ip(),
        ]);
    }
}
