<?php

namespace App\Services\Impersonation;

use App\Events\ImpersonationEnded;
use App\Events\ImpersonationStarted;
use App\Models\Admin;
use App\Models\ImpersonationSessionLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ImpersonationService
{
    public const SESSION_ADMIN_ID = 'impersonation_admin_id';
    public const SESSION_TARGET_USER_ID = 'impersonation_target_user_id';
    public const SESSION_ORIGINAL_USER_ID = 'impersonation_original_user_id';
    public const SESSION_LOG_ID = 'impersonation_log_id';
    public const SESSION_STARTED_AT = 'impersonation_started_at';
    public const SESSION_FINGERPRINT = 'impersonation_fingerprint';
    private const MAX_SESSION_AGE_SECONDS = 7200;

    public function start(Admin $admin, User $targetUser, Request $request): void
    {
        $request->session()->regenerate();
        $request->session()->regenerateToken();

        $originalUserId = Auth::guard('web')->id();
        $sessionLog = ImpersonationSessionLog::query()->create([
            'admin_id' => (int) $admin->id,
            'user_id' => (int) $targetUser->id,
            'ip_address' => $request->ip(),
            'started_at' => now(),
        ]);

        $request->session()->put([
            self::SESSION_ADMIN_ID => (int) $admin->id,
            self::SESSION_TARGET_USER_ID => (int) $targetUser->id,
            self::SESSION_ORIGINAL_USER_ID => $originalUserId ? (int) $originalUserId : null,
            self::SESSION_LOG_ID => (int) $sessionLog->id,
            self::SESSION_STARTED_AT => now()->timestamp,
            self::SESSION_FINGERPRINT => $this->sessionFingerprint($request),
        ]);

        Auth::guard('web')->login($targetUser);

        // Bypass user OTP challenge while admin is in controlled impersonation mode.
        $request->session()->put('2fa', (int) $targetUser->id);
        $request->session()->regenerate();
        $request->session()->regenerateToken();

        event(new ImpersonationStarted($admin, $targetUser, $sessionLog));
    }

    public function stop(Request $request): void
    {
        $admin = Auth::guard('admin')->user();
        $admin = $admin instanceof Admin ? $admin : null;

        $user = Auth::guard('web')->user();
        $user = $user instanceof User ? $user : null;
        $log = $this->resolveOpenLog($request);

        if ($log && !$log->ended_at) {
            $log->forceFill([
                'ended_at' => now(),
            ])->save();
        }

        $originalUserId = (int) ($request->session()->pull(self::SESSION_ORIGINAL_USER_ID) ?? 0);
        $this->clearSession($request);

        if (Auth::guard('web')->check()) {
            Auth::guard('web')->logout();
        }

        $request->session()->forget('2fa');
        $request->session()->regenerate();
        $request->session()->regenerateToken();

        if ($originalUserId > 0) {
            Auth::guard('web')->loginUsingId($originalUserId);
        }

        event(new ImpersonationEnded($admin, $user, $log));
    }

    public function isImpersonating(?Request $request = null): bool
    {
        $request = $request ?: request();
        $adminId = (int) $request->session()->get(self::SESSION_ADMIN_ID, 0);
        $targetUserId = (int) $request->session()->get(self::SESSION_TARGET_USER_ID, 0);
        $sessionLogId = (int) $request->session()->get(self::SESSION_LOG_ID, 0);
        $startedAt = (int) $request->session()->get(self::SESSION_STARTED_AT, 0);
        $fingerprint = (string) $request->session()->get(self::SESSION_FINGERPRINT, '');

        if ($adminId <= 0 || $targetUserId <= 0 || $sessionLogId <= 0) {
            return false;
        }

        if ($startedAt <= 0 || (now()->timestamp - $startedAt) > self::MAX_SESSION_AGE_SECONDS) {
            $this->clearSession($request);
            return false;
        }

        if (!hash_equals($this->sessionFingerprint($request), $fingerprint)) {
            $this->clearSession($request);
            return false;
        }

        $admin = Auth::guard('admin')->user();
        $admin = $admin instanceof Admin ? $admin : null;

        $webUser = Auth::guard('web')->user();
        $webUser = $webUser instanceof User ? $webUser : null;

        if (!($admin
            && (int) $admin->id === $adminId
            && $webUser
            && (int) $webUser->id === $targetUserId
        )) {
            return false;
        }

        $sessionLog = ImpersonationSessionLog::query()
            ->whereKey($sessionLogId)
            ->where('admin_id', $adminId)
            ->where('user_id', $targetUserId)
            ->whereNull('ended_at')
            ->first();

        return (bool) $sessionLog;
    }

    public function impersonatedUser(?Request $request = null): ?User
    {
        if (!$this->isImpersonating($request)) {
            return null;
        }

        $request = $request ?: request();
        $targetUserId = (int) $request->session()->get(self::SESSION_TARGET_USER_ID, 0);

        return $targetUserId > 0
            ? User::query()->find($targetUserId)
            : null;
    }

    protected function resolveOpenLog(Request $request): ?ImpersonationSessionLog
    {
        $logId = (int) $request->session()->get(self::SESSION_LOG_ID, 0);

        if ($logId > 0) {
            return ImpersonationSessionLog::query()->find($logId);
        }

        $adminId = (int) $request->session()->get(self::SESSION_ADMIN_ID, 0);
        $targetUserId = (int) $request->session()->get(self::SESSION_TARGET_USER_ID, 0);

        if ($adminId <= 0 || $targetUserId <= 0) {
            return null;
        }

        return ImpersonationSessionLog::query()
            ->where('admin_id', $adminId)
            ->where('user_id', $targetUserId)
            ->whereNull('ended_at')
            ->latest('id')
            ->first();
    }

    protected function sessionFingerprint(Request $request): string
    {
        return hash('sha256', (string) $request->userAgent());
    }

    protected function clearSession(Request $request): void
    {
        $request->session()->forget([
            self::SESSION_ADMIN_ID,
            self::SESSION_TARGET_USER_ID,
            self::SESSION_ORIGINAL_USER_ID,
            self::SESSION_LOG_ID,
            self::SESSION_STARTED_AT,
            self::SESSION_FINGERPRINT,
        ]);
    }
}
