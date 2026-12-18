<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class StripeTrustedUrlService
{
    protected array $allowedHosts = [
        'billing.stripe.com',
        'invoice.stripe.com',
        'pay.stripe.com',
        'files.stripe.com',
    ];

    public function sanitize(?string $url, string $type, array $context = []): ?string
    {
        if (!is_string($url) || trim($url) === '') {
            return null;
        }

        $normalizedUrl = trim($url);

        if (filter_var($normalizedUrl, FILTER_VALIDATE_URL) === false) {
            $this->logRejectedUrl($normalizedUrl, $type, $context);

            return null;
        }

        $scheme = strtolower((string) parse_url($normalizedUrl, PHP_URL_SCHEME));
        $host = strtolower((string) parse_url($normalizedUrl, PHP_URL_HOST));

        if ($scheme !== 'https' || !$this->isAllowedHost($host)) {
            $this->logRejectedUrl($normalizedUrl, $type, $context);

            return null;
        }

        return $normalizedUrl;
    }

    protected function isAllowedHost(string $host): bool
    {
        foreach ($this->allowedHosts as $allowedHost) {
            if ($host === $allowedHost || Str::endsWith($host, '.' . $allowedHost)) {
                return true;
            }
        }

        return false;
    }

    protected function logRejectedUrl(string $url, string $type, array $context = []): void
    {
        Log::warning('Rejected untrusted Stripe billing URL.', array_merge([
            'url_type' => $type,
            'url_host' => parse_url($url, PHP_URL_HOST) ?: null,
            'url_scheme' => parse_url($url, PHP_URL_SCHEME) ?: null,
            'url_hash' => hash('sha256', $url),
        ], $context));
    }
}
