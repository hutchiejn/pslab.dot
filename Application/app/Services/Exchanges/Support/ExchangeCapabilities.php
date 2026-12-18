<?php

namespace App\Services\Exchanges\Support;

class ExchangeCapabilities
{
    public function __construct(
        private string $marketType,
        private bool $supportsLeverage,
        private bool $supportsShortPositions,
        private bool $supportsReverseSignals
    ) {
    }

    public static function spot(): self
    {
        return new self('spot', false, false, false);
    }

    public static function futures(): self
    {
        return new self('futures', true, true, true);
    }

    public function marketType(): string
    {
        return $this->marketType;
    }

    public function isSpot(): bool
    {
        return $this->marketType === 'spot';
    }

    public function supportsLeverage(): bool
    {
        return $this->supportsLeverage;
    }

    public function supportsShortPositions(): bool
    {
        return $this->supportsShortPositions;
    }

    public function supportsReverseSignals(): bool
    {
        return $this->supportsReverseSignals;
    }
}
