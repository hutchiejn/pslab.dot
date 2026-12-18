<?php

namespace App\Http\Middleware;

use App\Services\TradingviewToolDomainService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ClearLegacySharedSessionCookies
{
    public function __construct(
        protected TradingviewToolDomainService $toolDomainService
    ) {
    }

    public function handle(Request $request, Closure $next)
    {
        if (!$this->toolDomainService->shouldUseCrossDomainSessionCookies()) {
            return $next($request);
        }

        if (!$this->isSharedSessionHost($request->getHost())) {
            return $next($request);
        }

        $duplicateCookieNames = $this->duplicateCookieNames($request, array_unique(array_filter([
            $this->toolDomainService->getPreferredSessionCookieName(),
            'XSRF-TOKEN',
        ])));

        if (!empty($duplicateCookieNames) && $this->shouldResetDuplicateCookieState($request)) {
            return $this->applyDuplicateCookieReset(
                redirect()->to($request->fullUrl())
            );
        }

        if (!empty($duplicateCookieNames)) {
            return $this->applyDuplicateCookieReset(
                redirect()->to($this->resolveDuplicateCookieResetUrl($request), 303)
            );
        }

        $response = $next($request);

        return $this->applyLegacyCookieCleanup($response);
    }

    protected function isSharedSessionHost(?string $host): bool
    {
        if (!$host) {
            return false;
        }

        $host = strtolower($host);

        return in_array($host, array_filter([
            strtolower((string) $this->toolDomainService->getMainHost()),
            strtolower((string) $this->toolDomainService->getCustomHost()),
        ]), true);
    }

    protected function shouldResetDuplicateCookieState(Request $request): bool
    {
        // A stale host-only cookie can override the shared-domain session
        // cookie on the first request after enabling the custom tester domain.
        return $request->isMethod('GET') || $request->isMethod('HEAD');
    }

    protected function duplicateCookieNames(Request $request, array $cookieNames): array
    {
        $rawCookieHeader = trim((string) $request->headers->get('Cookie', ''));
        if ($rawCookieHeader === '' || empty($cookieNames)) {
            return [];
        }

        $cookieCounts = [];

        foreach (explode(';', $rawCookieHeader) as $cookiePair) {
            $cookiePair = trim($cookiePair);
            if ($cookiePair === '' || !str_contains($cookiePair, '=')) {
                continue;
            }

            [$cookieName] = explode('=', $cookiePair, 2);
            $cookieName = trim($cookieName);

            if ($cookieName === '') {
                continue;
            }

            $cookieCounts[$cookieName] = ($cookieCounts[$cookieName] ?? 0) + 1;
        }

        $duplicates = [];
        foreach ($cookieNames as $cookieName) {
            if (($cookieCounts[$cookieName] ?? 0) > 1) {
                $duplicates[] = $cookieName;
            }
        }

        return $duplicates;
    }

    protected function resolveDuplicateCookieResetUrl(Request $request): string
    {
        $referer = trim((string) $request->headers->get('Referer', ''));

        if ($referer !== '') {
            $refererHost = parse_url($referer, PHP_URL_HOST);

            if (
                is_string($refererHost)
                && strtolower($refererHost) === strtolower((string) $request->getHost())
            ) {
                return $referer;
            }
        }

        return $request->fullUrl();
    }

    protected function applyLegacyCookieCleanup(Response $response): Response
    {
        $this->clearCookies(
            $response,
            array_unique(array_merge($this->sessionCookieNames(), ['XSRF-TOKEN'])),
            [null]
        );

        return $response;
    }

    protected function applyDuplicateCookieReset(Response $response): Response
    {
        $this->clearCookies(
            $response,
            array_unique(array_merge($this->sessionCookieNames(), ['XSRF-TOKEN'])),
            array_merge(
                [null],
                array_values(array_filter([
                    config('session.domain'),
                ], fn ($domain) => is_string($domain) && trim($domain) !== ''))
            )
        );

        return $response;
    }

    protected function clearCookies(Response $response, array $cookieNames, array $domains): void
    {
        $path = config('session.path', '/');
        $secure = (bool) config('session.secure');
        $sameSite = config('session.same_site', 'lax');

        foreach (array_unique(array_filter($cookieNames)) as $cookieName) {
            foreach ($domains as $domain) {
                $response->headers->clearCookie(
                    $cookieName,
                    $path,
                    $domain,
                    $secure,
                    true,
                    $sameSite
                );
            }
        }
    }

    protected function sessionCookieNames(): array
    {
        return array_unique(array_filter([
            $this->toolDomainService->getDefaultSessionCookieName(),
            $this->toolDomainService->getSharedSessionCookieName(),
        ]));
    }
}
