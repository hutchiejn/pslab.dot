<?php

namespace App\Services\TradingBots;

use App\Services\Exchanges\Support\ManualCoinFuturesMarketRules;
use App\Services\Exchanges\Support\ManualCoinFuturesMetadataAssessor;
use DomainException;

/**
 * Offline-only multi-exchange sizing. No credentials, DB, network or orders.
 * The normalized market snapshot is operator-supplied, never authoritative.
 */
final class BotManualCoinMultiExchangeSizingService
{
    public const SUBMISSION_ENABLED = false;

    public function __construct(
        private BotManualCoinBinanceQuantityService $calculator,
        private ManualCoinFuturesMarketRules $rules
    ) {}

    /** @return array<string,mixed> */
    public function preview(
        string $exchange,
        string $symbol,
        string $action,
        string $direction,
        string $margin,
        int $leverage,
        string $referencePrice,
        array $market,
        ?string $localPositionQuantity,
        ?string $exchangeSignedQuantity
    ): array {
        $evidence = (new ManualCoinFuturesMetadataAssessor($this->rules))->inspect($exchange, $symbol, $market);
        $normalized = $this->rules->normalize($exchange, $symbol, $market);
        $calculated = $this->calculator->calculate(
            $normalized['symbol'], $action, $direction, $margin, $leverage,
            $referencePrice, $normalized['market'], $localPositionQuantity, $exchangeSignedQuantity
        );
        $contracts = null;
        if ($normalized['contract_value'] !== null) {
            $contracts = $this->rules->exactContractCount(
                $calculated['quantity'], $normalized['contract_value'],
                (string) $normalized['contract_step'], $normalized['exchange'] === 'kucoin'
            );
        }
        if (!in_array($direction, ['long', 'short'], true)) {
            throw new DomainException('Invalid position direction.');
        }
        $closing = (bool) $calculated['reduce_only'];
        return [
            'exchange' => $normalized['exchange'],
            'symbol' => $normalized['symbol'],
            'action' => $action,
            'side' => $closing ? ($direction === 'long' ? 'SELL' : 'BUY') : ($direction === 'long' ? 'BUY' : 'SELL'),
            'reduce_only' => $closing,
            'base_quantity' => $calculated['quantity'],
            'adapter_quantity_unit' => 'base_asset',
            'adapter_quantity' => $calculated['quantity'],
            'contract_quantity_for_audit' => $contracts,
            'contract_multiplier' => $normalized['contract_value'],
            'base_step' => $normalized['base_step'],
            'reference_price' => $calculated['reference_price'],
            'requested_notional' => $calculated['requested_notional'],
            'unverified_market_warnings' => $normalized['warnings'],
            'metadata_fields_complete' => $evidence['metadata_fields_complete'],
            'metadata_validation_failures' => $evidence['validation_failures'],
            'metadata_snapshot_sha256' => $evidence['snapshot_sha256'],
            'minimum_notional_documented' => $evidence['minimum_notional_documented'],
            'offline_preview_only' => true,
            'market_evidence_verified' => false,
            'submission_enabled' => self::SUBMISSION_ENABLED,
            'orders_submitted' => 0,
        ];
    }
}
