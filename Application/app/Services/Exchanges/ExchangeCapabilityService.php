<?php

namespace App\Services\Exchanges;

use App\Models\Bot;
use App\Models\Exchange;
use App\Models\ExchangeApiKey;
use App\Services\Exchanges\Support\ExchangeCapabilities;

class ExchangeCapabilityService
{
    public function forBot(Bot $bot): ExchangeCapabilities
    {
        return $this->forAccount($bot->exchangeApiKey);
    }

    public function forAccount(?ExchangeApiKey $account): ExchangeCapabilities
    {
        $exchange = $account?->exchange;

        if ($exchange instanceof Exchange && $exchange->marketType() === Exchange::MARKET_TYPE_SPOT) {
            return ExchangeCapabilities::spot();
        }

        return ExchangeCapabilities::futures();
    }

    public function isSpotBot(Bot $bot): bool
    {
        return $this->forBot($bot)->isSpot();
    }

    public function isSpotAccount(?ExchangeApiKey $account): bool
    {
        return $this->forAccount($account)->isSpot();
    }

    public function normalizeLeverage(ExchangeApiKey $account, int $leverage): int
    {
        return $this->forAccount($account)->supportsLeverage()
            ? max(1, $leverage)
            : 1;
    }

    public function botTypeValidationMessage(ExchangeApiKey $account, string $botType): ?string
    {
        if ($botType !== 'reversal') {
            return null;
        }

        if ($this->forAccount($account)->supportsReverseSignals()) {
            return null;
        }

        return 'Spot bots must use the Oneway behavior. Short/reversal execution is a futures-only flow.';
    }

    public function leverageValidationMessage(ExchangeApiKey $account, int $leverage): ?string
    {
        if ($this->forAccount($account)->supportsLeverage() || $leverage === 1) {
            return null;
        }

        return 'Spot bots must use 1x sizing because spot exchanges do not support futures leverage.';
    }

    public function signalCompatibilityMessage(Bot $bot, string $action, ?string $positionType): ?string
    {
        $capabilities = $this->forBot($bot);

        if ($action === 'reverse' && !$capabilities->supportsReverseSignals()) {
            return 'Webhook Error: Spot bots only accept long-entry and long-exit signals.';
        }

        if ($positionType === 'short' && !$capabilities->supportsShortPositions()) {
            return 'Webhook Error: Spot bots only accept long-entry and long-exit signals.';
        }

        return null;
    }
}
