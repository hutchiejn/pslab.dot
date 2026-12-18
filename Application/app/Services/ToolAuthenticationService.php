<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ToolAuthenticationService
{
    public function __construct(
        protected TradingviewToolDomainService $toolDomainService
    ) {
    }

    public function currentUser(): mixed
    {
        if (Auth::guard('web')->check()) {
            return Auth::guard('web')->user();
        }

        if (Auth::guard('admin')->check()) {
            return Auth::guard('admin')->user();
        }

        return null;
    }

    public function guard(): ?string
    {
        if (Auth::guard('web')->check()) {
            return 'web';
        }

        if (Auth::guard('admin')->check()) {
            return 'admin';
        }

        return null;
    }

    public function isAuthenticated(): bool
    {
        return $this->guard() !== null;
    }

    public function isAdminAuthenticated(): bool
    {
        return Auth::guard('admin')->check();
    }

    public function authenticatedIdentity(): ?array
    {
        $guard = $this->guard();
        $user = $this->currentUser();

        if (!$guard || !$user) {
            return null;
        }

        $dashboardUrl = $guard === 'admin'
            ? route('admin.dashboard')
            : route('user.dashboard.index');

        $settingsUrl = $guard === 'admin'
            ? route('admin.account.index')
            : route('user.settings.index');

        $logoutConfig = $this->resolveLogoutDestination($guard, request());

        return [
            'guard' => $guard,
            'name' => (string) ($user->name ?? $user->email ?? ''),
            'email' => (string) ($user->email ?? ''),
            'avatar_url' => !empty($user->avatar) ? asset($user->avatar) : null,
            'dashboard_url' => $dashboardUrl,
            'settings_url' => $settingsUrl,
            'logout_url' => $logoutConfig['url'],
            'logout_method' => $logoutConfig['method'],
        ];
    }

    public function userId(): ?int
    {
        return Auth::guard('web')->check()
            ? (int) Auth::guard('web')->id()
            : null;
    }

    public function shouldBypassUsageLimits(): bool
    {
        return $this->isAdminAuthenticated();
    }

    public function unlimitedUsageInfo(): array
    {
        return [
            'allowed' => true,
            'remaining' => -1,
            'limit' => -1,
            'used' => 0,
            'reason' => 'admin_unlimited',
            'reset_time' => now()->endOfDay()->toIso8601String(),
        ];
    }

    protected function resolveLogoutDestination(string $guard, ?Request $request = null): array
    {
        if ($this->toolDomainService->shouldUseLogoutBridge($request)) {
            return [
                'url' => $this->toolDomainService->buildLogoutBridgeUrl(
                    $guard,
                    $this->toolDomainService->getCustomTesterUrl()
                ),
                'method' => 'GET',
            ];
        }

        return [
            'url' => $guard === 'admin'
                ? route('admin.logout')
                : route('logout'),
            'method' => 'POST',
        ];
    }
}
