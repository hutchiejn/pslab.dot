<?php

namespace App\Services\TradingBots;

use DomainException;
use LogicException;

/**
 * Offline, five-venue USDT-linear Futures MARKET payload compiler.
 * No ExchangeManager, credentials, HTTP client, account changes or side effects.
 * Values are already scoped to an immutable attempt but NOT authenticated by
 * this class; an independently certified worker must re-check every input.
 * The returned body MUST NEVER be treated as submission authorization.
 */
final class BotManualCoinNativeOrderPayloadCompiler
{
    public const SUBMISSION_ENABLED = false;

    /**
     * @return array{driver:string,method:string,path:string,body:array<string,mixed>,payload_digest:string,
     *   submission_enabled:bool,quantity_source_verified:bool,account_certified:bool,position_accounted:bool}
     */
    public function compile(
        string $driver,
        string $symbol,
        string $clientOrderId,
        string $action,
        string $direction,
        string $side,
        bool $reduceOnly,
        string $baseQuantity,
        ?string $contractQuantity = null,
        ?int $leverage = null,
        string $marginMode = 'isolated'
    ): array {
        $supported = ['binance_futures', 'bybit_futures', 'bitget_futures', 'okx_futures', 'kucoin_futures'];
        if (!in_array($driver, $supported, true)) {
            throw new DomainException('Only supported USDT-linear Futures drivers may be compiled.');
        }
        if (!preg_match('/^[A-Z0-9]{2,20}USDT$/D', $symbol)
            || !preg_match('/^[A-Za-z0-9_-]{1,32}$/D', $clientOrderId)) {
            throw new DomainException('Invalid canonical symbol or deterministic client order identity.');
        }
        if ($marginMode !== 'isolated') {
            throw new DomainException('Only explicitly isolated-margin order drafts are supported.');
        }
        if (!in_array($direction, ['long', 'short'], true) || !in_array($side, ['buy', 'sell'], true)
            || !in_array($action, ['open_long', 'open_short', 'scale_in', 'close', 'reverse_close'], true)) {
            throw new DomainException('Invalid Manual Multi-Coin order direction or action.');
        }
        $closing = in_array($action, ['close', 'reverse_close'], true);
        $expectedSide = ($direction === 'long') !== $closing ? 'buy' : 'sell';
        if ($side !== $expectedSide || $reduceOnly !== $closing
            || ($action === 'open_long' && $direction !== 'long')
            || ($action === 'open_short' && $direction !== 'short')) {
            throw new DomainException('Side or reduce-only identity does not match the exact intended leg.');
        }
        $base = $this->decimal($baseQuantity, false);
        if ($leverage !== null && ($leverage < 1 || $leverage > 125)) {
            throw new DomainException('Invalid leverage snapshot.');
        }
        $nativeSymbol = $symbol;
        if (in_array($driver, ['okx_futures', 'kucoin_futures'], true)) {
            if ($contractQuantity === null) {
                throw new DomainException('An exact venue contract count is mandatory. No base-quantity fallback.');
            }
            $contract = $this->decimal($contractQuantity, $driver === 'kucoin_futures');
        } else {
            if ($contractQuantity !== null) {
                throw new DomainException('Base-quantity venues must not receive contract counts.');
            }
            $contract = null;
        }
        $body = match ($driver) {
            'binance_futures' => [
                'symbol' => $symbol, 'side' => strtoupper($side), 'type' => 'MARKET',
                'positionSide' => 'BOTH', 'quantity' => $base,
                'newClientOrderId' => $clientOrderId,
            ] + ($reduceOnly ? ['reduceOnly' => 'true'] : []),
            'bybit_futures' => [
                'category' => 'linear', 'symbol' => $symbol,
                'side' => ucfirst($side), 'orderType' => 'Market', 'qty' => $base,
                'positionIdx' => 0, 'reduceOnly' => $reduceOnly, 'orderLinkId' => $clientOrderId,
            ],
            'bitget_futures' => [
                'symbol' => $symbol, 'productType' => 'USDT-FUTURES',
                'marginMode' => $marginMode, 'marginCoin' => 'USDT',
                'size' => $base, 'side' => $side, 'orderType' => 'market',
                'reduceOnly' => $reduceOnly ? 'YES' : 'NO', 'clientOid' => $clientOrderId,
                // In one-way mode tradeSide must NOT be used as a hedge action.
            ],
            'okx_futures' => [
                'instId' => substr($symbol, 0, -4) . '-USDT-SWAP',
                'tdMode' => $marginMode, 'side' => $side, 'posSide' => 'net',
                'ordType' => 'market', 'sz' => $contract,
                'reduceOnly' => $reduceOnly, 'clOrdId' => $clientOrderId,
            ],
            'kucoin_futures' => [
                'clientOid' => $clientOrderId,
                'symbol' => (str_starts_with($symbol, 'BTC') ? 'XBT' . substr($symbol, 3, -4) : substr($symbol, 0, -4)) . 'USDTM',
                'side' => $side, 'type' => 'market', 'size' => (int) $contract,
                'marginMode' => 'ISOLATED', 'positionSide' => 'BOTH',
                'reduceOnly' => $reduceOnly,
                'leverage' => $leverage ?? throw new DomainException('KuCoin contract payload requires explicit leverage.'),
            ],
        };
        $path = match ($driver) {
            'binance_futures' => '/fapi/v1/order',
            'bybit_futures' => '/v5/order/create',
            'bitget_futures' => '/api/v2/mix/order/place-order',
            'okx_futures' => '/api/v5/trade/order',
            'kucoin_futures' => '/api/v1/orders',
        };
        return [
            'driver' => $driver, 'method' => 'POST', 'path' => $path, 'body' => $body,
            'payload_digest' => hash('sha256', json_encode([$driver, $path, $body], JSON_THROW_ON_ERROR)),
            'submission_enabled' => false, 'quantity_source_verified' => false,
            'account_certified' => false, 'position_accounted' => false,
        ];
    }

    public function submit(array $payload): never
    {
        throw new LogicException('Offline compiled order payloads cannot be sent. No manual coin submission transport is enabled.');
    }

    private function decimal(string $value, bool $wholeNumber): string
    {
        if (!preg_match('/^(?:0|[1-9][0-9]{0,8})(?:\.[0-9]{1,8})?$/D', $value)) {
            throw new DomainException('Invalid exact decimal quantity or excess precision.');
        }
        if ($wholeNumber && str_contains($value, '.')) {
            throw new DomainException('Fractional KuCoin contracts are not allowed.');
        }
        if (preg_match('/^0(?:\.0+)?$/D', $value)) {
            throw new DomainException('Zero size cannot be submitted.');
        }
        if ($wholeNumber && (int) $value > PHP_INT_MAX) {
            throw new DomainException('Contract size out of range.');
        }
        return $value;
    }
}
