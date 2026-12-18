<?php

namespace App\Services\TradingBots;

class BotSensitiveDataRedactor
{
    private const SENSITIVE_KEYS = [
        'api_key',
        'apikey',
        'api-secret',
        'api_secret',
        'apisecret',
        'authorization',
        'passphrase',
        'password',
        'secret',
        'signature',
        'token',
        'webhook-token',
        'webhook-secret',
        'x-bapi-api-key',
        'x-bapi-sign',
        'x-mbx-apikey',
    ];

    public function redact(mixed $value): mixed
    {
        if (is_array($value)) {
            return $this->redactArray($value);
        }

        if (is_string($value)) {
            return $this->redactString($value);
        }

        return $value;
    }

    protected function redactArray(array $payload): array
    {
        $redacted = [];

        foreach ($payload as $key => $value) {
            if ($this->isSensitiveKey((string) $key)) {
                $redacted[$key] = '[redacted]';

                continue;
            }

            $redacted[$key] = $this->redact($value);
        }

        return $redacted;
    }

    protected function redactString(string $value): string
    {
        $value = preg_replace(
            '/([?&](?:api[_-]?key|api[_-]?secret|signature|secret|password|passphrase|(?:webhook[_-]?)?token|webhook[_-]?secret|x-mbx-apikey|x-bapi-api-key|x-bapi-sign)=)([^&\\s]+)/i',
            '$1[redacted]',
            $value
        ) ?? $value;

        $pattern = <<<'REGEX'
~(?<![\w-])(["']?)(api[_-]?key|api[_-]?secret|signature|secret|password|passphrase|authorization|(?:webhook[_-]?)?token|webhook[_-]?secret|x-mbx-apikey|x-bapi-api-key|x-bapi-sign)\1\s*([=:])\s*(?:"(?:\\.|[^"\\])*"|'(?:\\.|[^'\\])*'|(?:Bearer|Basic)\s+[^\s,;&}]+|[^\s,;&}]+)~i
REGEX;

        return preg_replace_callback($pattern, static function (array $match): string {
            [, $quote, $key, $separator] = $match;

            return $quote === '' ? "$key=[redacted]" : "{$quote}{$key}{$quote}{$separator}{$quote}[redacted]{$quote}";
        }, $value) ?? '[redacted]';
    }

    protected function isSensitiveKey(string $key): bool
    {
        $normalized = strtolower(str_replace([' ', '_'], ['-', '-'], trim($key)));

        if (in_array($normalized, self::SENSITIVE_KEYS, true)) {
            return true;
        }

        $compact = str_replace('-', '', $normalized);

        return in_array($compact, self::SENSITIVE_KEYS, true);
    }
}
