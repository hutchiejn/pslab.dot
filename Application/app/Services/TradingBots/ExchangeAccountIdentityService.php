<?php

namespace App\Services\TradingBots;

use App\Models\ExchangeApiKey;

class ExchangeAccountIdentityService
{
    public function resolveScopeAttributes(ExchangeApiKey $account, ?array $connectionResponse = null): array
    {
        $exchangeIdentifier = $this->findExchangeIdentifier($connectionResponse['data'] ?? null);

        if ($exchangeIdentifier) {
            return $this->scopeAttributes(
                $account,
                'exchange_account',
                $exchangeIdentifier,
                'Exchange account ' . $this->shortLabel($exchangeIdentifier)
            );
        }

        $apiKey = trim((string) $account->key);

        if ($apiKey !== '') {
            return $this->scopeAttributes(
                $account,
                'api_key',
                hash('sha256', $apiKey),
                'API key ' . $this->maskApiKey($apiKey)
            );
        }

        return [
            'account_scope_hash' => null,
            'account_scope_source' => null,
            'account_scope_label' => null,
        ];
    }

    public function syncFromConnectionResponse(ExchangeApiKey $account, ?array $connectionResponse = null): ExchangeApiKey
    {
        $account->forceFill($this->resolveScopeAttributes($account, $connectionResponse))->save();

        return $account->fresh();
    }

    protected function scopeAttributes(
        ExchangeApiKey $account,
        string $source,
        string $identifier,
        string $label
    ): array {
        $mode = $account->is_live ? 'live' : 'testnet';
        $scopeMaterial = implode('|', [
            (int) $account->exchange_id,
            $mode,
            $source,
            $identifier,
        ]);

        return [
            'account_scope_hash' => hash('sha256', $scopeMaterial),
            'account_scope_source' => $source,
            'account_scope_label' => $label,
        ];
    }

    protected function findExchangeIdentifier(mixed $value): ?string
    {
        if (!is_array($value)) {
            return null;
        }

        foreach (['accountAlias', 'uid', 'accountId', 'account_id', 'subAccountId', 'sub_account_id'] as $key) {
            if (isset($value[$key]) && trim((string) $value[$key]) !== '') {
                return $key . ':' . trim((string) $value[$key]);
            }
        }

        foreach ($value as $item) {
            $identifier = $this->findExchangeIdentifier($item);

            if ($identifier) {
                return $identifier;
            }
        }

        return null;
    }

    protected function maskApiKey(string $apiKey): string
    {
        if (strlen($apiKey) <= 8) {
            return str_repeat('*', max(strlen($apiKey), 4));
        }

        return substr($apiKey, 0, 4) . '...' . substr($apiKey, -4);
    }

    protected function shortLabel(string $identifier): string
    {
        $value = str_contains($identifier, ':')
            ? substr($identifier, strpos($identifier, ':') + 1)
            : $identifier;

        if (strlen($value) <= 12) {
            return $value;
        }

        return substr($value, 0, 6) . '...' . substr($value, -4);
    }
}
