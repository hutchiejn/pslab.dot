<?php

namespace App\Services\Exchanges\Support;

use DomainException;

/**
 * Offline, read-only schema/identity inspection for *adapter-normalized* Futures data.
 * A complete snapshot never proves freshness, account mode, endpoint safety, funds,
 * permissions, exchange exposure, or authority to submit an order.
 */
final class ManualCoinFuturesMetadataAssessor
{
    public const SUBMISSION_ENABLED = false;

    public function __construct(private ManualCoinFuturesMarketRules $rules) {}

    /** @return array<string, mixed> */
    public function inspect(string $exchange, string $symbol, array $market): array
    {
        $exchange = strtolower(trim($exchange));
        $symbol = strtoupper(trim($symbol));
        $base = str_ends_with($symbol, 'USDT') ? substr($symbol, 0, -4) : '';
        $failures = [];
        $notionalKnown = false;
        $normalized = null;
        try {
            $normalized = $this->rules->normalize($exchange, $symbol, $market);
        } catch (DomainException $e) {
            $failures[] = $e->getMessage();
        }

        if ($normalized !== null) {
            switch ($exchange) {
                case 'binance':
                    $this->expect($failures, $market, 'baseAsset', $base);
                    $this->expect($failures, $market, 'marginAsset', 'USDT');
                    break;
                case 'bybit':
                    $this->expect($failures, $market, 'baseCoin', $base);
                    $this->expect($failures, $market, 'settleCoin', 'USDT');
                    break;
                case 'bitget':
                    $this->expect($failures, $market, 'baseAsset', $base);
                    $this->expect($failures, $market, 'bitget_raw_quote_coin', 'USDT');
                    $this->expect($failures, $market, 'bitget_symbol_status', 'NORMAL');
                    $this->expect($failures, $market, 'bitget_symbol_type', 'PERPETUAL');
                    $this->expect($failures, $market, 'bitget_product_type', 'USDT-FUTURES');
                    $marginCoins = $market['bitget_support_margin_coins'] ?? null;
                    if (!is_array($marginCoins) || !in_array('USDT', array_map('strtoupper', array_filter($marginCoins, 'is_string')), true)) {
                        $failures[] = 'Bitget margin coin USDT is not explicitly supported by this instrument snapshot.';
                    }
                    break;
                case 'okx':
                    $this->expect($failures, $market, 'okx_raw_quote_ccy', 'USDT');
                    $this->expect($failures, $market, 'okx_state', 'LIVE');
                    $this->expect($failures, $market, 'okx_inst_type', 'SWAP');
                    $this->expect($failures, $market, 'okx_ct_type', 'LINEAR');
                    $this->expect($failures, $market, 'okx_settle_ccy', 'USDT');
                    break;
                case 'kucoin':
                    $expectedBase = $base === 'BTC' ? 'XBT' : $base;
                    $this->expect($failures, $market, 'kucoin_base_currency', $expectedBase);
                    $this->expect($failures, $market, 'kucoin_settle_currency', 'USDT');
                    $this->expect($failures, $market, 'kucoin_status', 'OPEN');
                    if (($market['kucoin_is_inverse'] ?? null) !== false) {
                        $failures[] = 'KuCoin inverse flag must explicitly be false.';
                    }
                    if (!array_key_exists('kucoin_expire_date', $market) || $market['kucoin_expire_date'] !== null) {
                        $failures[] = 'KuCoin expiry must explicitly be null for perpetual contracts.';
                    }
                    break;
            }

            $lot = $normalized['market']['filters'][0] ?? [];
            try {
                $step = $this->positiveUnits((string) ($lot['stepSize'] ?? ''));
                $min = $this->positiveUnits((string) ($lot['minQty'] ?? ''));
                $max = $this->positiveUnits((string) ($lot['maxQty'] ?? ''));
                if ($step > $max || $min > $max) {
                    $failures[] = 'Market lot minimum, maximum and step are inconsistent.';
                }
            } catch (DomainException $e) {
                $failures[] = $e->getMessage();
            }

            foreach ($normalized['market']['filters'] ?? [] as $filter) {
                if (($filter['filterType'] ?? '') === 'MIN_NOTIONAL') {
                    try {
                        $this->positiveUnits((string) ($filter['notional'] ?? ''));
                        $notionalKnown = true;
                    } catch (DomainException $e) {
                        // Some venues do not publish the market minimum in these
                        // metadata responses. Leave unknown; never infer zero is safe.
                    }
                }
            }
        }

        $complete = $normalized !== null && $failures === [];
        return [
            'exchange' => $exchange,
            'symbol' => $symbol,
            'metadata_fields_complete' => $complete,
            'minimum_notional_documented' => $notionalKnown,
            'validation_failures' => array_values(array_unique($failures)),
            'snapshot_sha256' => hash('sha256', json_encode($this->canonicalize($market), JSON_THROW_ON_ERROR)),
            'snapshot_only' => true,
            'market_freshness_verified' => false,
            'account_mode_verified' => false,
            'exchange_endpoint_verified' => false,
            'position_verified' => false,
            'order_submission_authorized' => self::SUBMISSION_ENABLED,
            'orders_submitted' => 0,
            'warnings' => $complete ? array_merge(
                $normalized['warnings'],
                $notionalKnown ? [] : ['Minimum market notional remains unverified.'],
                ['Metadata completeness is not execution certification.']
            ) : ['Invalid or incomplete market snapshot; never use for execution.'],
        ];
    }

    private function expect(array &$failures, array $market, string $key, string $expected): void
    {
        if (strtoupper(trim((string) ($market[$key] ?? ''))) !== $expected) {
            $failures[] = "Market evidence {$key} must explicitly equal {$expected}.";
        }
    }

    private function positiveUnits(string $value): int
    {
        if (!preg_match('/^(?:0|[1-9][0-9]{0,8})(?:\.[0-9]{1,8})?$/D', $value)) {
            throw new DomainException('Market quantity decimal is absent or exceeds eight-digit precision.');
        }
        [$integer, $fraction] = array_pad(explode('.', $value, 2), 2, '');
        $units = (int) $integer * 100000000 + (int) str_pad($fraction, 8, '0');
        if ($units <= 0) {
            throw new DomainException('Market quantity minimum, maximum and step must be positive.');
        }
        return $units;
    }

    private function canonicalize(array $input): array
    {
        if (array_is_list($input)) {
            return array_map(fn ($value) => is_array($value) ? $this->canonicalize($value) : $value, $input);
        }
        ksort($input, SORT_STRING);
        foreach ($input as $key => $value) {
            if (is_array($value)) {
                $input[$key] = $this->canonicalize($value);
            }
        }
        return $input;
    }
}
