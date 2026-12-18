<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

class TradingviewToolDomainService
{
    public function settings(): object
    {
        $settings = settings('tradingview_tester');

        if (is_object($settings)) {
            return $settings;
        }

        return (object) [
            'enabled' => 0,
            'custom_url' => '',
            'tool_only_mode' => 0,
        ];
    }

    public function isEnabled(): bool
    {
        return (bool) ($this->settings()->enabled ?? false) && !empty($this->getCustomUrl());
    }

    public function isToolOnlyMode(): bool
    {
        return (bool) ($this->settings()->tool_only_mode ?? false);
    }

    public function getMainUrl(): string
    {
        $siteUrl = settings('general')->site_url ?? config('app.url') ?? url('/');

        return rtrim((string) $siteUrl, '/');
    }

    public function getMainHost(): ?string
    {
        return $this->extractHost($this->getMainUrl());
    }

    public function getCustomUrl(): ?string
    {
        $customUrl = trim((string) ($this->settings()->custom_url ?? ''));

        if ($customUrl === '') {
            return null;
        }

        return rtrim($customUrl, '/');
    }

    public function getCustomOrigin(): ?string
    {
        $customUrl = $this->getCustomUrl();

        if (!$customUrl) {
            return null;
        }

        $parts = parse_url($customUrl);
        if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
            return null;
        }

        $origin = $parts['scheme'] . '://' . $parts['host'];
        if (!empty($parts['port'])) {
            $origin .= ':' . $parts['port'];
        }

        return $origin;
    }

    public function getCustomHost(): ?string
    {
        return $this->extractHost($this->getCustomUrl());
    }

    public function isSeparateDomain(): bool
    {
        $mainHost = $this->getMainHost();
        $customHost = $this->getCustomHost();

        return $mainHost !== null
            && $customHost !== null
            && !$this->sameHost($mainHost, $customHost);
    }

    public function shouldUseCrossDomainSessionCookies(): bool
    {
        return $this->getSharedSessionDomain() !== null;
    }

    public function getSharedSessionDomain(): ?string
    {
        if (!$this->isEnabled() || !$this->isSeparateDomain()) {
            return null;
        }

        $mainHost = $this->normalizeCookieHost($this->getMainHost());
        $customHost = $this->normalizeCookieHost($this->getCustomHost());

        if (!$this->isCookieHostCandidate($mainHost) || !$this->isCookieHostCandidate($customHost)) {
            return null;
        }

        $sharedDomain = $this->resolveSharedCookieDomain($mainHost, $customHost);
        if (!$sharedDomain) {
            return null;
        }

        return '.' . ltrim($sharedDomain, '.');
    }

    public function getDefaultSessionCookieName(): string
    {
        return Str::slug((string) config('app.name', env('APP_NAME', 'laravel')), '_') . '_session';
    }

    public function getSharedSessionCookieName(): string
    {
        return $this->getDefaultSessionCookieName() . '_shared';
    }

    public function getPreferredSessionCookieName(): string
    {
        return $this->shouldUseCrossDomainSessionCookies()
            ? $this->getSharedSessionCookieName()
            : $this->getDefaultSessionCookieName();
    }

    public function matchesCustomDomain(?Request $request = null): bool
    {
        if (!$this->isEnabled()) {
            return false;
        }

        $request = $request ?: request();

        return $this->sameHost($request->getHost(), $this->getCustomHost());
    }

    public function requestOriginMatchesCustomDomain(?Request $request = null): bool
    {
        if (!$this->isEnabled()) {
            return false;
        }

        $request = $request ?: request();

        foreach (['Origin', 'Referer'] as $header) {
            $value = $request->headers->get($header);
            if (!$value) {
                continue;
            }

            if ($this->sameHost($this->extractHost($value), $this->getCustomHost())) {
                return true;
            }
        }

        return false;
    }

    public function shouldUseToolOnlyShell(?Request $request = null): bool
    {
        return $this->isEnabled()
            && $this->isToolOnlyMode()
            && $this->matchesCustomDomain($request);
    }

    public function shouldUseSameOriginToolRequests(?Request $request = null): bool
    {
        return $this->shouldUseToolOnlyShell($request)
            && $this->shouldUseCrossDomainSessionCookies();
    }

    public function shouldRequireLoginForCustomDomain(Request $request, string $toolName): bool
    {
        return $toolName === 'tradingview-analyzer'
            && $this->isEnabled()
            && $this->isToolOnlyMode()
            && $this->requestOriginMatchesCustomDomain($request);
    }

    public function shouldGiveLoggedUsersUnlimitedAccess(string $toolName): bool
    {
        return false;
    }

    public function getMainHomeUrl(): string
    {
        return $this->getMainUrl();
    }

    public function getMainTesterUrl(): string
    {
        if (request()->isSecure() && $this->sameHost(request()->getHost(), $this->getMainHost())) {
            return preg_replace('~^http://~i', 'https://', $this->buildMainDomainUrl('tools/tradingview-strategy-tester'));
        }
        return $this->buildMainDomainUrl('tools/tradingview-strategy-tester');
    }

    public function getCustomTesterUrl(): string
    {
        return $this->getCustomUrl() ?: $this->getMainTesterUrl();
    }

    public function getPublicTesterUrl(): string
    {
        return $this->isEnabled()
            ? $this->getCustomTesterUrl()
            : $this->getMainTesterUrl();
    }

    public function shouldUseAuthBridge(?string $returnTo = null): bool
    {
        if (
            !$this->isEnabled()
            || !$this->isSeparateDomain()
            || $this->shouldUseCrossDomainSessionCookies()
        ) {
            return false;
        }

        if ($returnTo === null) {
            return true;
        }

        $safeReturnTo = $this->resolveSafeReturnUrl($returnTo);
        if (!$safeReturnTo) {
            return false;
        }

        return $this->sameHost($this->extractHost($safeReturnTo), $this->getCustomHost());
    }

    public function buildAuthenticatedReturnUrl(string $returnTo, int $userId): string
    {
        $safeReturnTo = $this->resolveSafeReturnUrl($returnTo);

        if (!$safeReturnTo) {
            return $returnTo;
        }

        if ($this->shouldForceSharedSessionReload($safeReturnTo)) {
            return $this->appendQueryParameter($safeReturnTo, 'tv_sync', '1');
        }

        if (!$this->shouldUseAuthBridge($safeReturnTo)) {
            return $safeReturnTo ?: $returnTo;
        }

        $token = $this->issueAuthBridgeToken($userId, $safeReturnTo);
        if (!$token) {
            return $safeReturnTo;
        }

        $separator = str_contains($safeReturnTo, '?') ? '&' : '?';

        return $safeReturnTo . $separator . 'tv_auth=' . urlencode($token);
    }

    public function issueAuthBridgeToken(int $userId, ?string $returnTo = null): ?string
    {
        if ($userId <= 0 || !$this->shouldUseAuthBridge($returnTo)) {
            return null;
        }

        $safeReturnTo = $returnTo ? $this->resolveSafeReturnUrl($returnTo) : null;
        $targetHost = $this->extractHost($safeReturnTo) ?: $this->getCustomHost();

        if (!$targetHost) {
            return null;
        }

        $expiresAt = now()->addMinutes($this->getAuthBridgeLifetimeMinutes());
        $nonce = Str::random(40);

        Cache::put($this->getAuthBridgeCacheKey($userId), $nonce, $expiresAt);

        return Crypt::encryptString(json_encode([
            'user_id' => $userId,
            'host' => $targetHost,
            'nonce' => $nonce,
            'expires_at' => $expiresAt->timestamp,
        ]));
    }

    public function resolveAuthBridgeUserId(?string $token, ?Request $request = null): ?int
    {
        if (!$token || !$this->isEnabled() || !$this->isSeparateDomain()) {
            return null;
        }

        $request = $request ?: request();

        try {
            $payload = json_decode(Crypt::decryptString($token), true, 512, JSON_THROW_ON_ERROR);
        } catch (\Throwable $exception) {
            return null;
        }

        $userId = (int) ($payload['user_id'] ?? 0);
        $expiresAt = (int) ($payload['expires_at'] ?? 0);
        $tokenHost = $payload['host'] ?? null;
        $nonce = $payload['nonce'] ?? null;

        if (
            $userId <= 0
            || $expiresAt < now()->timestamp
            || !is_string($tokenHost)
            || $tokenHost === ''
            || !is_string($nonce)
            || $nonce === ''
        ) {
            return null;
        }

        $requestHosts = array_filter([
            $request->getHost(),
            $this->extractHost($request->headers->get('Origin')),
            $this->extractHost($request->headers->get('Referer')),
        ]);

        $matchesTargetHost = false;
        foreach ($requestHosts as $requestHost) {
            if ($this->sameHost($requestHost, $tokenHost)) {
                $matchesTargetHost = true;
                break;
            }
        }

        if (!$matchesTargetHost) {
            return null;
        }

        $cachedNonce = Cache::get($this->getAuthBridgeCacheKey($userId));
        if (!is_string($cachedNonce) || !hash_equals($cachedNonce, $nonce)) {
            return null;
        }

        return $userId;
    }

    public function clearAuthBridgeToken(int $userId): void
    {
        if ($userId <= 0) {
            return;
        }

        Cache::forget($this->getAuthBridgeCacheKey($userId));
    }

    public function buildMainDomainUrl(string $path = ''): string
    {
        $base = $this->getMainUrl();
        $path = ltrim($path, '/');

        return $path === '' ? $base : $base . '/' . $path;
    }

    public function buildLoginUrl(?string $returnTo = null): string
    {
        return $this->appendReturnTo($this->buildMainDomainUrl('login'), $returnTo);
    }

    public function buildRegisterUrl(?string $returnTo = null): string
    {
        return $this->appendReturnTo($this->buildMainDomainUrl('register'), $returnTo);
    }

    public function shouldUseLogoutBridge(?Request $request = null): bool
    {
        if (
            !$this->isEnabled()
            || !$this->isSeparateDomain()
            || $this->shouldUseCrossDomainSessionCookies()
        ) {
            return false;
        }

        $request = $request ?: request();

        return $this->matchesCustomDomain($request)
            || $this->requestOriginMatchesCustomDomain($request);
    }

    public function buildLogoutBridgeUrl(string $guard = 'web', ?string $returnTo = null): string
    {
        $safeReturnTo = $this->resolveSafeReturnUrl($returnTo ?: $this->getCustomTesterUrl());
        $parameters = ['guard' => $guard];

        if ($safeReturnTo) {
            $parameters['return_to'] = $safeReturnTo;
        }

        $signedPath = URL::temporarySignedRoute(
            'logout.bridge',
            now()->addMinutes($this->getAuthBridgeLifetimeMinutes()),
            $parameters,
            false
        );

        return $this->buildMainDomainUrl(ltrim($signedPath, '/'));
    }

    public function buildPostAuthenticationSyncUrl(int $userId, ?string $mainReturnTo = null): ?string
    {
        if (
            $userId <= 0
            || !$this->shouldUseAuthBridge($this->getCustomTesterUrl())
        ) {
            return null;
        }

        return $this->buildAuthenticatedReturnUrl(
            $this->buildTesterSyncReturnUrl($mainReturnTo),
            $userId
        );
    }

    public function buildLoggedOutReturnUrl(?string $returnTo): ?string
    {
        $safeReturnTo = $this->resolveSafeReturnUrl($returnTo);

        if (!$safeReturnTo) {
            return null;
        }

        if ($this->sameHost($this->extractHost($safeReturnTo), $this->getCustomHost())) {
            return $this->appendQueryParameter($safeReturnTo, 'tv_logout', '1');
        }

        return $safeReturnTo;
    }

    public function buildTesterSyncReturnUrl(?string $mainReturnTo = null): string
    {
        $syncUrl = $this->getCustomTesterUrl();
        $safeReturnTo = $this->resolveSafeReturnUrl($mainReturnTo ?: $this->getMainHomeUrl());

        if (
            $safeReturnTo
            && $this->sameHost($this->extractHost($safeReturnTo), $this->getMainHost())
        ) {
            return $this->appendQueryParameter($syncUrl, 'tv_return', $safeReturnTo);
        }

        return $syncUrl;
    }

    public function resolveSafeReturnUrl(?string $returnTo): ?string
    {
        $returnTo = trim((string) $returnTo);

        if ($returnTo === '') {
            return null;
        }

        $parts = parse_url($returnTo);
        if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
            return null;
        }

        if (!in_array(strtolower($parts['scheme']), ['http', 'https'], true)) {
            return null;
        }

        $host = $parts['host'];
        if (
            !$this->sameHost($host, $this->getCustomHost())
            && !$this->sameHost($host, $this->getMainHost())
        ) {
            return null;
        }

        return $returnTo;
    }

    protected function appendReturnTo(string $url, ?string $returnTo): string
    {
        $safeReturnTo = $this->resolveSafeReturnUrl($returnTo);

        if (!$safeReturnTo) {
            return $url;
        }

        return $url . '?return_to=' . urlencode($safeReturnTo);
    }

    protected function shouldForceSharedSessionReload(?string $returnTo): bool
    {
        if (
            !$returnTo
            || !$this->shouldUseCrossDomainSessionCookies()
        ) {
            return false;
        }

        return $this->sameHost($this->extractHost($returnTo), $this->getCustomHost());
    }

    protected function appendQueryParameter(string $url, string $key, string $value): string
    {
        $separator = str_contains($url, '?') ? '&' : '?';

        return $url . $separator . rawurlencode($key) . '=' . rawurlencode($value);
    }

    protected function getAuthBridgeLifetimeMinutes(): int
    {
        return max(10, (int) config('session.lifetime', 120));
    }

    protected function getAuthBridgeCacheKey(int $userId): string
    {
        return 'tradingview_tester.auth_bridge.' . $userId;
    }

    protected function extractHost(?string $url): ?string
    {
        if (!$url) {
            return null;
        }

        $host = parse_url($url, PHP_URL_HOST);

        return $host ? strtolower($host) : null;
    }

    protected function sameHost(?string $first, ?string $second): bool
    {
        if (!$first || !$second) {
            return false;
        }

        return strtolower($first) === strtolower($second);
    }

    protected function normalizeCookieHost(?string $host): ?string
    {
        $host = $host ? strtolower(trim($host)) : null;
        if (!$host) {
            return null;
        }

        return preg_replace('/^www\./', '', $host);
    }

    protected function isCookieHostCandidate(?string $host): bool
    {
        if (!$host || $host === 'localhost') {
            return false;
        }

        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return false;
        }

        return str_contains($host, '.');
    }

    protected function resolveSharedCookieDomain(string $mainHost, string $customHost): ?string
    {
        if ($this->sameHost($mainHost, $customHost)) {
            return $mainHost;
        }

        if (str_ends_with($customHost, '.' . $mainHost)) {
            return $mainHost;
        }

        if (str_ends_with($mainHost, '.' . $customHost)) {
            return $customHost;
        }

        $mainLabels = explode('.', $mainHost);
        $customLabels = explode('.', $customHost);
        $sharedLabels = [];

        while (!empty($mainLabels) && !empty($customLabels)) {
            $mainLabel = array_pop($mainLabels);
            $customLabel = array_pop($customLabels);

            if ($mainLabel !== $customLabel) {
                break;
            }

            array_unshift($sharedLabels, $mainLabel);
        }

        if (count($sharedLabels) < 2) {
            return null;
        }

        $sharedDomain = implode('.', $sharedLabels);

        return $this->hostMatchesCookieDomain($mainHost, $sharedDomain)
            && $this->hostMatchesCookieDomain($customHost, $sharedDomain)
            ? $sharedDomain
            : null;
    }

    protected function hostMatchesCookieDomain(string $host, string $cookieDomain): bool
    {
        return $this->sameHost($host, $cookieDomain)
            || str_ends_with($host, '.' . $cookieDomain);
    }
}
