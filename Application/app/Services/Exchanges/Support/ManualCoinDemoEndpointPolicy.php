<?php

namespace App\Services\Exchanges\Support;

use DomainException;

/**
 * Allowlist for operator-only read diagnostics. Not a trade permission certificate.
 * Never accept custom URL paths, credentials, ports, fragments or non-TLS schemes.
 */
final class ManualCoinDemoEndpointPolicy
{
    /** @param list<string> $allowedHosts */
    public static function requireExactHttpsHost(string $url, array $allowedHosts, string $venue): void
    {
        $parts = parse_url($url);
        if (!is_array($parts)
            || strtolower((string) ($parts['scheme'] ?? '')) !== 'https'
            || !in_array(strtolower((string) ($parts['host'] ?? '')), $allowedHosts, true)
            || isset($parts['port'])
            || isset($parts['user'])
            || isset($parts['pass'])
            || isset($parts['query'])
            || isset($parts['fragment'])
            || !in_array((string) ($parts['path'] ?? ''), ['', '/'], true)
        ) {
            throw new DomainException($venue . ' DEMO account endpoint is not on the approved read-only host list.');
        }
    }
}
