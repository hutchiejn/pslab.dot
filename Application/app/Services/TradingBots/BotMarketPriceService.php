<?php

namespace App\Services\TradingBots;

use App\Models\Bot;
use App\Models\Exchange;
use App\Models\SymbolPrice;
use App\Services\Exchanges\ExchangeManager;
use App\Services\Exchanges\ExchangeSettingsService;
use Illuminate\Validation\ValidationException;

class BotMarketPriceService
{
    public const PNL_MAX_AGE_SECONDS = 180;

    public function __construct(private ExchangeManager $exchangeManager)
    {
    }

    public function currentPrice(Bot $bot): float
    {
        $bot->loadMissing('exchangeApiKey.exchange');
        $account = $bot->exchangeApiKey;

        if (!$account || !$account->exchange) {
            throw ValidationException::withMessages([
                'exchange_api_key_id' => 'A connected exchange account is required to read the current market price.',
            ]);
        }

        $identity = $this->identityForBot($bot);
        $adapter = $this->exchangeManager->forAccount($account);
        $price = (float) $adapter->latestPrice($bot->symbol, $identity['mode']);

        if ($price <= 0) {
            throw ValidationException::withMessages([
                'price' => 'The exchange did not return a valid current price for this bot symbol.',
            ]);
        }

        return $price;
    }

    public function refreshCache(Bot $bot): SymbolPrice
    {
        $price = $this->currentPrice($bot);
        $identity = $this->identityForBot($bot);

        return SymbolPrice::updateOrCreate(
            $identity,
            [
                'current_price' => $price,
                'current_price_updated_at' => now(),
            ]
        );
    }

    public function cachedPriceForBot(Bot $bot, int $maxAgeSeconds = 120): ?float
    {
        $quote = $this->freshCachedQuoteForBot($bot, $maxAgeSeconds);

        return $quote ? (float) $quote->current_price : null;
    }

    public function freshCachedQuoteForBot(Bot $bot, int $maxAgeSeconds): ?SymbolPrice
    {
        $identity = $this->identityForBot($bot);
        $cached = SymbolPrice::query()->where($identity)->first();

        if (!$cached || !$cached->current_price_updated_at) {
            return null;
        }

        if ($cached->current_price_updated_at->lt(now()->subSeconds(max(1, $maxAgeSeconds)))) {
            return null;
        }

        $price = (float) $cached->current_price;

        return is_finite($price) && $price > 0 ? $cached : null;
    }

    public function identityForBot(Bot $bot): array
    {
        $bot->loadMissing('exchangeApiKey.exchange');
        $exchange = $bot->exchangeApiKey?->exchange;

        if (!$exchange instanceof Exchange) {
            throw ValidationException::withMessages([
                'exchange_api_key_id' => 'The bot exchange account is missing exchange metadata.',
            ]);
        }

        $driver = $exchange->driverKey();
        $marketType = $exchange->marketType();

        if (!$driver || !$marketType) {
            throw ValidationException::withMessages([
                'exchange_api_key_id' => 'The bot exchange account does not have a supported driver and market type.',
            ]);
        }

        return [
            'exchange' => $driver,
            'symbol' => strtoupper(trim((string) $bot->symbol)),
            'market_type' => $marketType,
            'mode' => $bot->exchangeApiKey->is_live
                ? ExchangeSettingsService::MODE_LIVE
                : ExchangeSettingsService::MODE_TESTNET,
        ];
    }

    public function identityKey(Bot $bot): string
    {
        return implode('|', array_values($this->identityForBot($bot)));
    }
}
