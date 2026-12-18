<?php

namespace App\Services\Exchanges\Bybit;

use App\Models\Exchange;
use App\Models\ExchangeApiKey;
use App\Services\Exchanges\ExchangeManager;

class BybitFuturesValidationService
{
    public function __construct(private ExchangeManager $exchangeManager)
    {
    }

    public function validate(ExchangeApiKey $account, string $symbol): array
    {
        $account->loadMissing('exchange');
        $symbol = strtoupper(trim($symbol));

        if (!$account->exchange || $account->exchange->driverKey() !== Exchange::DRIVER_BYBIT_FUTURES) {
            return [
                'ok' => false,
                'checks' => [
                    $this->failed('exchange_driver', 'Exchange driver', 'The selected API key is not a Bybit Futures account.'),
                ],
            ];
        }

        $adapter = $this->exchangeManager->forAccount($account);
        $mode = $account->is_live ? 'live' : 'testnet';
        $checks = [];

        $connection = $adapter->testConnection($account);
        $checks[] = $this->check(
            'connection',
            'API connection',
            ($connection['ok'] ?? false) === true,
            'Connected to Bybit Futures.',
            $connection['message'] ?? 'Unable to connect to Bybit Futures.'
        );

        if (($connection['ok'] ?? false) !== true) {
            return ['ok' => false, 'checks' => $checks];
        }

        $symbols = $adapter->symbols($mode);
        $hasSymbol = in_array($symbol, array_map('strtoupper', $symbols), true);
        $checks[] = $this->check(
            'symbols',
            'Symbol list',
            $hasSymbol,
            "{$symbol} is available on Bybit Futures {$mode}.",
            "{$symbol} was not found in the Bybit Futures {$mode} symbol list."
        );

        $symbolInfo = $adapter->symbolInfo($symbol, $mode);
        $checks[] = $this->check(
            'symbol_info',
            'Symbol rules',
            !empty($symbolInfo['filters'] ?? []),
            "{$symbol} order filters are readable.",
            "{$symbol} order filters could not be read."
        );

        $price = (float) $adapter->latestPrice($symbol, $mode);
        $checks[] = $this->check(
            'price',
            'Latest price',
            $price > 0,
            "{$symbol} latest price is readable.",
            "{$symbol} latest price is not available."
        );

        $position = $adapter->position($account, $symbol);
        $checks[] = $this->check(
            'position',
            'Position lookup',
            ($position['ok'] ?? true) !== false,
            "{$symbol} position lookup is readable.",
            $position['message'] ?? "{$symbol} position lookup failed."
        );

        $checks[] = $this->skipped(
            'order_execution',
            'Order execution',
            'Open/close order placement is intentionally manual-only for Phase 5 validation.'
        );

        return [
            'ok' => !collect($checks)->contains(fn (array $check): bool => $check['status'] === 'failed'),
            'checks' => $checks,
        ];
    }

    protected function check(string $key, string $label, bool $passes, string $passMessage, string $failMessage): array
    {
        return $passes
            ? $this->passed($key, $label, $passMessage)
            : $this->failed($key, $label, $failMessage);
    }

    protected function passed(string $key, string $label, string $message): array
    {
        return [
            'key' => $key,
            'label' => $label,
            'status' => 'passed',
            'message' => $message,
        ];
    }

    protected function failed(string $key, string $label, string $message): array
    {
        return [
            'key' => $key,
            'label' => $label,
            'status' => 'failed',
            'message' => $message,
        ];
    }

    protected function skipped(string $key, string $label, string $message): array
    {
        return [
            'key' => $key,
            'label' => $label,
            'status' => 'skipped',
            'message' => $message,
        ];
    }
}
