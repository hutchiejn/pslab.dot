<?php

namespace App\Services\Exchanges;

use App\Models\Bot;
use App\Models\Exchange;
use App\Models\ExchangeApiKey;
use Illuminate\Container\Container;

class ExchangeLabelService
{
    public function exchangeLabel(Bot|ExchangeApiKey|Exchange|null $subject): string
    {
        $exchange = $this->resolveExchange($subject);
        $name = trim((string) ($exchange?->name ?? ''));

        return $name !== '' ? $name : 'exchange';
    }

    public function accountDescriptor(Bot|ExchangeApiKey|Exchange|null $subject): string
    {
        $exchange = $this->resolveExchange($subject);

        if ($exchange?->vendorKey() === Exchange::VENDOR_BINANCE) {
            return 'Binance account/sub-account';
        }

        return $this->exchangeLabel($exchange) . ' account';
    }

    protected function resolveExchange(Bot|ExchangeApiKey|Exchange|null $subject): ?Exchange
    {
        if ($subject instanceof Exchange) {
            return $subject;
        }

        if ($subject instanceof ExchangeApiKey) {
            if (!$subject->relationLoaded('exchange') && $this->canLoadRelations()) {
                $subject->loadMissing('exchange');
            }

            if (!$subject->relationLoaded('exchange')) {
                return null;
            }

            $exchange = $subject->getRelation('exchange');

            return $exchange instanceof Exchange ? $exchange : null;
        }

        if ($subject instanceof Bot) {
            if (!$subject->relationLoaded('exchangeApiKey') && $this->canLoadRelations()) {
                $subject->loadMissing('exchangeApiKey.exchange');
            }

            if (!$subject->relationLoaded('exchangeApiKey')) {
                return null;
            }

            $account = $subject->getRelation('exchangeApiKey');

            if (!$account instanceof ExchangeApiKey) {
                return null;
            }

            if (!$account->relationLoaded('exchange') && $this->canLoadRelations()) {
                $account->loadMissing('exchange');
            }

            if (!$account->relationLoaded('exchange')) {
                return null;
            }

            $exchange = $account->getRelation('exchange');

            return $exchange instanceof Exchange ? $exchange : null;
        }

        return null;
    }

    protected function canLoadRelations(): bool
    {
        return Container::getInstance()->bound('config');
    }
}
