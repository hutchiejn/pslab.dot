<?php

namespace App\Services\Exchanges\Support;

use DomainException;

/** Exchange-specific, read-only metadata mapping for the five USDT Futures venues. */
final class ManualCoinFuturesMarketRules
{
    private const UNIT = 100000000;
    private const EXCHANGES = ['binance', 'bybit', 'bitget', 'okx', 'kucoin'];

    /** @return array{exchange:string,symbol:string,market:array,contract_value:?string,contract_step:?string,base_step:string,warnings:array} */
    public function normalize(string $exchange, string $symbol, array $market): array
    {
        $exchange = strtolower(trim($exchange));
        $symbol = strtoupper(trim($symbol));
        if (!in_array($exchange, self::EXCHANGES, true)) {
            throw new DomainException('Unsupported Futures exchange.');
        }
        if (!preg_match('/^[A-Z0-9]{2,20}USDT$/D', $symbol)
            || strtoupper((string) ($market['symbol'] ?? '')) !== $symbol) {
            throw new DomainException('Market symbol does not exactly match the selected coin.');
        }
        $base = substr($symbol, 0, -4);
        $warnings = ['Offline snapshot does not certify position mode, leverage limits, margin mode, or market-data freshness.'];
        $marketQuote = strtoupper((string) ($market['quoteAsset'] ?? $market['quoteCoin'] ?? ''));
        if ($exchange === 'binance' && ($marketQuote !== 'USDT'
                || strtoupper((string) ($market['status'] ?? '')) !== 'TRADING'
                || strtoupper((string) ($market['contractType'] ?? '')) !== 'PERPETUAL')) {
            throw new DomainException('Binance USD-M perpetual market identity is not verified.');
        }
        if ($exchange === 'bybit' && ($marketQuote !== 'USDT'
                || strtoupper((string) ($market['status'] ?? '')) !== 'TRADING'
                || strtoupper((string) ($market['contractType'] ?? '')) !== 'LINEARPERPETUAL')) {
            throw new DomainException('Bybit linear perpetual market identity is not verified.');
        }
        if ($exchange === 'bitget') {
            if ($marketQuote !== 'USDT') {
                throw new DomainException('Bitget USDT contract quote currency is unverified.');
            }
            // Adapter symbolInfo() currently drops raw trading status and
            // contract kind. Never infer that this market is active.
            $warnings[] = 'Bitget adapter metadata does not certify current market status or contract type.';
        }
        if ($exchange === 'okx') {
            $instrument = strtoupper((string) ($market['okx_inst_id'] ?? ''));
            if ($marketQuote !== 'USDT' || $instrument !== $base . '-USDT-SWAP'
                || strtoupper((string) ($market['okx_ct_val_ccy'] ?? '')) !== $base) {
                throw new DomainException('OKX USDT linear SWAP contract identity is unverified.');
            }
            $warnings[] = 'OKX adapter metadata does not certify trading status or minimum notional.';
        }
        if ($exchange === 'kucoin') {
            $contract = strtoupper((string) ($market['kucoin_contract_symbol'] ?? ''));
            $expected = ($base === 'BTC' ? 'XBT' : $base) . 'USDTM';
            if ($marketQuote !== 'USDT' || $contract !== $expected) {
                throw new DomainException('KuCoin USDT-M contract identity is unverified.');
            }
            $warnings[] = 'KuCoin adapter metadata does not certify active trading or minimum notional.';
        }

        $filters = $market['filters'] ?? null;
        if (!is_array($filters)) {
            throw new DomainException('No market lot filters.');
        }
        $lot = null;
        $minNotional = null;
        foreach ($filters as $filter) {
            if (!is_array($filter)) { continue; }
            if (($filter['filterType'] ?? '') === ($exchange === 'kucoin' ? 'LOT_SIZE' : 'MARKET_LOT_SIZE')) {
                $lot = $filter;
            }
            if (in_array($filter['filterType'] ?? '', ['MIN_NOTIONAL', 'NOTIONAL'], true)) {
                $minNotional = (string) ($filter['notional'] ?? $filter['minNotional'] ?? '');
            }
        }
        if ($lot === null) { throw new DomainException('Exact market lot filter unavailable.'); }
        $step = (string) ($lot['stepSize'] ?? '');
        $minimum = (string) ($lot['minQty'] ?? '');
        $maximum = (string) ($lot['maxQty'] ?? '');
        $contractValue = null;
        $contractStep = null;
        if ($exchange === 'okx') {
            $contractValue = (string) ($market['okx_ct_val'] ?? '');
            $contractStep = (string) ($market['okx_lot_sz'] ?? '');
            $minContracts = (string) ($market['okx_min_sz'] ?? '');
            $maxContracts = (string) ($market['okx_max_mkt_sz'] ?? '');
            [$step, $minimum, $maximum] = $this->contractLimits($contractValue, $contractStep, $minContracts, $maxContracts);
        } elseif ($exchange === 'kucoin') {
            $contractValue = (string) ($market['kucoin_contract_multiplier'] ?? '');
            $contractStep = (string) ($market['kucoin_contract_lot_size'] ?? '');
            $maxContracts = (string) ($market['kucoin_max_market_contracts'] ?? '');
            [$step, $minimum, $maximum] = $this->contractLimits($contractValue, $contractStep, $contractStep, $maxContracts);
        }
        if ($minNotional === null || $minNotional === '' || $this->units($minNotional) === 0) {
            $warnings[] = 'Exchange minimum market notional has not been certified.';
            $minNotional = '0';
        }

        $common = [
            'symbol' => $symbol, 'status' => 'TRADING', 'quoteAsset' => 'USDT',
            'contractType' => 'PERPETUAL',
            'filters' => [
                ['filterType' => 'MARKET_LOT_SIZE', 'stepSize' => $step, 'minQty' => $minimum, 'maxQty' => $maximum],
                ['filterType' => 'MIN_NOTIONAL', 'notional' => $minNotional],
            ],
        ];

        return [
            'exchange' => $exchange,
            'symbol' => $symbol,
            'market' => $common,
            'contract_value' => $contractValue,
            'contract_step' => $contractStep,
            'base_step' => $step,
            'warnings' => $warnings,
        ];
    }

    /** Convert base-asset order size to precise vendor contract units (audit only). */
    public function exactContractCount(string $baseQuantity, string $value, string $lot, bool $wholeContracts): string
    {
        $contracts = $this->ratio($baseQuantity, $value);
        if ($this->units($contracts) % $this->units($lot) !== 0) {
            throw new DomainException('Base quantity cannot be represented by an exact contract lot.');
        }
        if ($wholeContracts && $this->units($contracts) % self::UNIT !== 0) {
            throw new DomainException('KuCoin requires a whole number of contracts.');
        }
        return $contracts;
    }

    /** @return array{string,string,string} */
    private function contractLimits(string $value, string $lot, string $min, string $max): array
    {
        return [
            $this->multiply($value, $lot),
            $this->multiply($value, $min),
            $this->multiply($value, $max),
        ];
    }

    private function multiply(string $first, string $second): string
    {
        $a = $this->units($first);
        $b = $this->units($second);
        if ($a <= 0 || $b <= 0) { throw new DomainException('Contract lot/multiplier must be positive.'); }
        // Long multiplication in decimal fixed-point without an unsafe float.
        if ($a > intdiv(PHP_INT_MAX, $b)) {
            throw new DomainException('Contract multiplication overflows exact range.');
        }
        $product = $a * $b;
        if ($product % self::UNIT !== 0) {
            throw new DomainException('Contract base step requires precision beyond eight decimals.');
        }
        return $this->format(intdiv($product, self::UNIT));
    }

    private function ratio(string $numerator, string $denominator): string
    {
        $n = $this->units($numerator);
        $d = $this->units($denominator);
        if ($d <= 0) { throw new DomainException('Invalid contract value.'); }
        $whole = intdiv($n, $d);
        if ($whole > intdiv(PHP_INT_MAX, self::UNIT)) {
            throw new DomainException('Contract count overflows exact range.');
        }
        $result = $whole * self::UNIT;
        $rem = $n % $d;
        for ($place = 10000000; $place >= 1; $place = intdiv($place, 10)) {
            if ($rem > intdiv(PHP_INT_MAX, 10)) {
                throw new DomainException('Contract division overflows exact range.');
            }
            $rem *= 10;
            $result += intdiv($rem, $d) * $place;
            $rem %= $d;
        }
        if ($rem !== 0) {
            throw new DomainException('Contract conversion requires precision beyond eight decimals.');
        }
        return $this->format($result);
    }

    private function units(string $text): int
    {
        if (!preg_match('/^(?:0|[1-9][0-9]{0,8})(?:\.[0-9]{1,8})?$/D', $text)) {
            throw new DomainException('Invalid fixed-point contract/market decimal.');
        }
        [$a, $b] = array_pad(explode('.', $text, 2), 2, '');
        return (int) $a * self::UNIT + (int) str_pad($b, 8, '0');
    }

    private function format(int $units): string
    {
        return rtrim(rtrim(intdiv($units, self::UNIT) . '.' . str_pad((string) ($units % self::UNIT), 8, '0', STR_PAD_LEFT), '0'), '.') ?: '0';
    }
}
