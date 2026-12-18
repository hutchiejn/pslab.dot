<?php

namespace App\Services\Exchanges\Binance;

use App\Models\BotManualCoinExecutionAttempt;
use App\Models\ExchangeApiKey;
use App\Services\Exchanges\Contracts\ManualCoinDemoProtectionClient;
use App\Services\Exchanges\Support\ManualCoinConfigurationReport as Report;
use App\Services\Exchanges\Support\ManualCoinDecimal as Decimal;
use DomainException;

/** Dedicated one-way isolated USD-M DEMO reads. Never invokes a legacy mutation. */
final class BinanceManualCoinDemoClient implements ManualCoinDemoProtectionClient
{
    public const BASE_URL = 'https://demo-fapi.binance.com';
    public function baseUrl(): string { return self::BASE_URL; }

    public function configurationCompatibility(ExchangeApiKey $account, string $symbol, string $leverage): array
    {
        [$permissions, $mode, $assets, $config] = $this->configuration($account, $symbol);
        return Report::make(
            match ($config['marginType'] ?? null) { 'ISOLATED' => 'Isolated', 'CROSSED', 'CROSS' => 'Cross', default => null },
            match ($mode['dualSidePosition'] ?? null) { false => 'One-way', true => 'Hedge', default => null },
            ['shared' => $config['leverage'] ?? null], $leverage,
            [
                'Futures trading permission' => is_bool($permissions['canTrade'] ?? null) ? $permissions['canTrade'] : null,
                'Single-asset mode' => is_bool($assets['multiAssetsMargin'] ?? null) ? !$assets['multiAssetsMargin'] : null,
            ],
        );
    }

    private function configuration(ExchangeApiKey $account, string $symbol): array
    {
        return [
            $this->get($account, '/fapi/v2/account'),
            $this->get($account, '/fapi/v1/positionSide/dual'),
            $this->get($account, '/fapi/v1/multiAssetsMargin'),
            $this->uniqueSymbol($this->get($account, '/fapi/v1/symbolConfig', ['symbol' => $symbol]), $symbol),
        ];
    }

    public function certify(ExchangeApiKey $account, BotManualCoinExecutionAttempt $attempt, array $permittedPending = []): array
    {
        $started = now()->getTimestampMs();
        [$permissions, $mode, $multiAssets, $configuration] = $this->configuration($account, $attempt->symbol);
        if (($permissions['canTrade'] ?? null) !== true || ($mode['dualSidePosition'] ?? null) !== false
            || ($multiAssets['multiAssetsMargin'] ?? null) !== false
            || ($configuration['marginType'] ?? null) !== 'ISOLATED'
            || (string) ($configuration['leverage'] ?? '') !== (string) $attempt->intent->leverage) {
            throw new DomainException('DEMO trading permissions, single-asset one-way mode, isolated margin or leverage do not match. Configure the exchange before trading.');
        }
        $market = $this->uniqueSymbol($this->get($account, '/fapi/v1/exchangeInfo', [], false)['symbols'] ?? [], $attempt->symbol);
        if (($market['marginAsset'] ?? null) !== 'USDT' || ($market['baseAsset'] ?? '') === '') {
            throw new DomainException('Only USDT-settled linear markets are supported.');
        }
        $ticker = $this->get($account, '/fapi/v1/ticker/price', ['symbol' => $attempt->symbol], false);
        if (($ticker['symbol'] ?? null) !== $attempt->symbol) {
            throw new DomainException('Ticker identity mismatch.');
        }
        $position = $this->exposure($account, $attempt->symbol);
        if ($this->get($account, '/fapi/v1/openOrders', ['symbol' => $attempt->symbol]) !== []) {
            throw new DomainException('Existing exchange orders must be reconciled before a manual market order.');
        }
        foreach ($this->get($account, '/fapi/v1/openAlgoOrders', ['symbol' => $attempt->symbol]) as $order) {
            $id = $this->nativeId($order['algoId'] ?? null);
            if (($permittedPending[$id] ?? null) !== ($order['clientAlgoId'] ?? null)
                || ($order['symbol'] ?? null) !== $attempt->symbol || ($order['reduceOnly'] ?? null) !== true) {
                throw new DomainException('An unowned native conditional order blocks this position.');
            }
        }
        $tick = null;
        foreach ($market['filters'] ?? [] as $filter) {
            if (($filter['filterType'] ?? null) === 'PRICE_FILTER') { $tick = $filter['tickSize'] ?? null; }
        }
        $mark = null;
        if ($this->protection($attempt)) {
            $premium = $this->get($account, '/fapi/v1/premiumIndex', ['symbol' => $attempt->symbol], false);
            if (($premium['symbol'] ?? null) !== $attempt->symbol) { throw new DomainException('Mark price symbol mismatch.'); }
            $mark = Decimal::value($premium['markPrice'] ?? null, false, true);
        }
        return [
            'base_url' => self::BASE_URL, 'market' => $market,
            'reference_price' => Decimal::value($ticker['price'] ?? null, false, true),
            'signed_quantity' => $position,
            'available_usdt' => Decimal::value($permissions['availableBalance'] ?? null),
            'max_notional' => Decimal::value($configuration['maxNotionalValue'] ?? null, false, true),
            'certified_at_ms' => $started,
            'reference_mark_price' => $mark, 'tick_size' => $tick,
        ];
    }

    public function evidence(ExchangeApiKey $account, BotManualCoinExecutionAttempt $attempt): array
    {
        $protection = $this->protection($attempt);
        $algo = $protection ? $this->algo($account, $attempt, $protection) : null;
        if ($algo && in_array($algo['actualOrderId'] ?? '', ['', '0'], true)) {
            $status = match ($algo['algoStatus'] ?? null) {
                'NEW' => 'NEW', 'CANCELED' => 'CANCELED', 'EXPIRED' => 'EXPIRED', 'REJECTED' => 'REJECTED',
                default => throw new DomainException('Triggered conditional order has no authenticated execution-order identity.'),
            };
            return ['order_id' => $this->nativeId($algo['algoId']), 'status' => $status,
                'requested_quantity' => Decimal::value($algo['quantity'], false, true), 'filled_quantity' => '0.00000000',
                'signed_quantity' => $this->exposure($account, $attempt->symbol), 'fills' => [], 'observed_at_ms' => now()->getTimestampMs()];
        }
        $params = $algo ? ['symbol' => $attempt->symbol, 'orderId' => $this->nativeId($algo['actualOrderId'])]
            : ['symbol' => $attempt->symbol, 'origClientOrderId' => $attempt->client_order_id];
        $order = $this->get($account, '/fapi/v1/order', $params);
        if (($order['symbol'] ?? null) !== $attempt->symbol
            || (!$algo && ($order['clientOrderId'] ?? null) !== $attempt->client_order_id)
            || ($algo && $this->nativeId($order['orderId'] ?? null) !== (string) $algo['actualOrderId'])
            || ($order['side'] ?? null) !== strtoupper($attempt->order_side)
            || ($order['type'] ?? null) !== 'MARKET' || ($order['positionSide'] ?? null) !== 'BOTH'
            || ($order['reduceOnly'] ?? null) !== (bool) $attempt->reduce_only) {
            throw new DomainException('Authenticated order identity or reduction semantics do not match.');
        }
        $orderId = $this->nativeId($order['orderId'] ?? null);
        $status = $order['status'] ?? null;
        if (!in_array($status, ['NEW', 'PARTIALLY_FILLED', 'FILLED', 'CANCELED', 'REJECTED', 'EXPIRED', 'EXPIRED_IN_MATCH'], true)) {
            throw new DomainException('Unrecognized native order state.');
        }
        $fills = [];
        $cursor = null;
        for ($page = 0; $page < 10; $page++) {
            $rows = $this->get($account, '/fapi/v1/userTrades', array_filter([
                'symbol' => $attempt->symbol, 'orderId' => $orderId, 'limit' => 1000, 'fromId' => $cursor,
            ], fn ($value) => $value !== null));
            if (!array_is_list($rows) || count($rows) > 1000) {
                throw new DomainException('Invalid native fill page.');
            }
            $largest = $cursor === null ? '0' : bcsub($cursor, '1', 0);
            foreach ($rows as $row) {
                if (($row['symbol'] ?? null) !== $attempt->symbol
                    || $this->nativeId($row['orderId'] ?? null) !== $orderId
                    || ($row['side'] ?? null) !== strtoupper($attempt->order_side)
                    || ($row['positionSide'] ?? null) !== 'BOTH'
                    || ($row['commissionAsset'] ?? null) !== 'USDT') {
                    throw new DomainException('Fill identity or fee currency is unsupported; no implicit fee conversion.');
                }
                $id = $this->nativeId($row['id'] ?? null);
                $time = $row['time'] ?? null;
                if (!is_int($time) || $time < (int) ($order['time'] ?? PHP_INT_MAX)
                    || $time > (int) ($order['updateTime'] ?? 0) || $time > now()->getTimestampMs() + 5000) {
                    throw new DomainException('Fill timestamp is outside its authenticated order period.');
                }
                $fill = [
                    'trade_id' => $id, 'order_id' => $orderId,
                    'quantity' => Decimal::value($row['qty'] ?? null, false, true),
                    'price' => Decimal::value($row['price'] ?? null, false, true),
                    'fee_usdt' => Decimal::value($row['commission'] ?? null, true),
                    'realized_pnl_usdt' => Decimal::value($row['realizedPnl'] ?? null, true),
                    'time_ms' => $time,
                ];
                if (isset($fills[$id]) && $fills[$id] !== $fill) {
                    throw new DomainException('Conflicting duplicate native fill.');
                }
                $fills[$id] = $fill;
                if (bccomp($id, $largest, 0) > 0) { $largest = $id; }
            }
            if (count($rows) < 1000) { break; }
            $next = bcadd($largest, '1', 0);
            if ($page === 9 || ($cursor !== null && bccomp($next, $cursor, 0) <= 0)) {
                throw new DomainException('Fill pagination incomplete or did not advance.');
            }
            $cursor = $next;
        }
        usort($fills, fn (array $a, array $b) => $a['time_ms'] <=> $b['time_ms'] ?: bccomp($a['trade_id'], $b['trade_id'], 0));
        // Re-read order after fills: a concurrent fill must leave the snapshot unbookable.
        $after = $this->get($account, '/fapi/v1/order', $params);
        foreach (['orderId', 'clientOrderId', 'symbol', 'status', 'executedQty', 'origQty', 'updateTime'] as $field) {
            if (($after[$field] ?? null) !== ($order[$field] ?? null)) {
                throw new DomainException('Order changed during reconciliation; query again without submitting.');
            }
        }
        if ($algo) {
            if ($this->algo($account, $attempt, $protection) !== $algo) { throw new DomainException('Conditional order changed during reconciliation.'); }
            foreach ($fills as &$fill) {
                $fill['native_execution_order_id'] = $fill['order_id'];
                $fill['order_id'] = $this->nativeId($algo['algoId']);
            }
            unset($fill);
        }
        return [
            'order_id' => $algo ? $this->nativeId($algo['algoId']) : $orderId, 'status' => $status,
            'native_execution_order_id' => $algo ? $orderId : null,
            'requested_quantity' => Decimal::value($order['origQty'] ?? null, false, true),
            'filled_quantity' => Decimal::value($order['executedQty'] ?? null),
            'signed_quantity' => $this->exposure($account, $attempt->symbol),
            'fills' => array_values($fills), 'observed_at_ms' => now()->getTimestampMs(),
        ];
    }

    public function protectionDraft(BotManualCoinExecutionAttempt $attempt, string $quantity, string $kind, string $trigger): array
    {
        if (!$attempt->reduce_only || !in_array($kind, ['sl', 'tp'], true)) { throw new DomainException('Protection requires a position-bound reduction.'); }
        $body = ['algoType' => 'CONDITIONAL', 'symbol' => $attempt->symbol, 'side' => strtoupper($attempt->order_side),
            'positionSide' => 'BOTH', 'type' => $kind === 'sl' ? 'STOP_MARKET' : 'TAKE_PROFIT_MARKET',
            'quantity' => Decimal::value($quantity, false, true), 'reduceOnly' => 'true',
            'workingType' => 'MARK_PRICE', 'triggerPrice' => Decimal::value($trigger, false, true),
            'clientAlgoId' => $attempt->client_order_id];
        return $this->draft($body, 'protection', 'POST');
    }

    public function cancellationDraft(BotManualCoinExecutionAttempt $attempt, string $nativeOrderId): array
    {
        $binding = $this->protection($attempt);
        if ($binding?->execution_order_id !== null) {
            $body = ['symbol' => $attempt->symbol, 'orderId' => $this->nativeId($binding->execution_order_id)];
            $draft = $this->draft($body, 'cancel_protection_child', 'DELETE');
            $draft['path'] = '/fapi/v1/order';
            $draft['payload_digest'] = hash('sha256', json_encode(['binance_futures', $draft['path'], $body], JSON_THROW_ON_ERROR));
            return $draft;
        }
        return $this->draft(['algoId' => $this->nativeId($nativeOrderId), 'clientAlgoId' => $attempt->client_order_id], 'cancel_protection', 'DELETE');
    }

    private function draft(array $body, string $operation, string $method): array
    {
        $path = '/fapi/v1/algoOrder';
        return ['driver' => 'binance_futures', 'operation' => $operation, 'method' => $method, 'path' => $path, 'body' => $body,
            'payload_digest' => hash('sha256', json_encode(['binance_futures', $path, $body], JSON_THROW_ON_ERROR)),
            'submission_enabled' => false, 'quantity_source_verified' => false, 'account_certified' => false, 'position_accounted' => false];
    }

    private function protection(BotManualCoinExecutionAttempt $attempt): ?\App\Models\BotManualCoinProtectionOrder
    {
        return \Illuminate\Support\Facades\Schema::hasTable('bot_manual_coin_protection_orders')
            ? \App\Models\BotManualCoinProtectionOrder::query()->where('attempt_id', $attempt->id)->first() : null;
    }

    private function algo(ExchangeApiKey $account, BotManualCoinExecutionAttempt $attempt, \App\Models\BotManualCoinProtectionOrder $binding): array
    {
        $row = $this->get($account, '/fapi/v1/algoOrder', ['clientAlgoId' => $attempt->client_order_id]);
        if (($row['clientAlgoId'] ?? null) !== $attempt->client_order_id || ($row['symbol'] ?? null) !== $attempt->symbol
            || ($row['side'] ?? null) !== strtoupper($attempt->order_side) || ($row['positionSide'] ?? null) !== 'BOTH'
            || ($row['algoType'] ?? null) !== 'CONDITIONAL' || ($row['workingType'] ?? null) !== 'MARK_PRICE'
            || ($row['reduceOnly'] ?? null) !== true || ($row['closePosition'] ?? null) !== false
            || ($row['orderType'] ?? null) !== ($binding->kind === 'sl' ? 'STOP_MARKET' : 'TAKE_PROFIT_MARKET')
            || bccomp(Decimal::value($row['triggerPrice'] ?? null, false, true), (string) $binding->trigger_price, 8) !== 0) {
            throw new DomainException('Authenticated Binance protection identity or semantics mismatch.');
        }
        $this->nativeId($row['algoId'] ?? null);
        return $row;
    }

    public function funding(ExchangeApiKey $account, string $symbol, int $startMs, int $endMs): array
    {
        if ($startMs < 1 || $endMs < $startMs || $endMs - $startMs > 7 * 86400000) {
            throw new DomainException('Funding requires an explicit bounded settlement period of at most seven days.');
        }
        $events = [];
        for ($page = 1; $page <= 10; $page++) {
            $rows = $this->get($account, '/fapi/v1/income', [
                'symbol' => $symbol, 'incomeType' => 'FUNDING_FEE',
                'startTime' => $startMs, 'endTime' => $endMs, 'page' => $page, 'limit' => 1000,
            ]);
            if (!array_is_list($rows)) { throw new DomainException('Invalid funding page.'); }
            foreach ($rows as $row) {
                if (($row['symbol'] ?? null) !== $symbol || ($row['incomeType'] ?? null) !== 'FUNDING_FEE'
                    || ($row['asset'] ?? null) !== 'USDT' || !is_int($row['time'] ?? null)
                    || $row['time'] < $startMs || $row['time'] > $endMs) {
                    throw new DomainException('Funding scope, asset or period mismatch.');
                }
                $id = $this->nativeId($row['tranId'] ?? null);
                $event = ['id' => $id, 'time_ms' => $row['time'], 'amount_usdt' => Decimal::value($row['income'] ?? null, true)];
                if (isset($events[$id]) && $events[$id] !== $event) { throw new DomainException('Conflicting funding event.'); }
                $events[$id] = $event;
            }
            if (count($rows) < 1000) { return array_values($events); }
        }
        throw new DomainException('Funding pagination incomplete.');
    }

    private function exposure(ExchangeApiKey $account, string $symbol): string
    {
        $row = $this->uniqueSymbol($this->get($account, '/fapi/v2/positionRisk', ['symbol' => $symbol]), $symbol);
        if (($row['positionSide'] ?? null) !== 'BOTH' || ($row['marginType'] ?? null) !== 'isolated') {
            throw new DomainException('Unique isolated one-way exposure is not proven.');
        }
        return Decimal::value($row['positionAmt'] ?? null, true);
    }

    private function uniqueSymbol(array $rows, string $symbol): array
    {
        $matches = array_values(array_filter($rows, fn ($row) => is_array($row) && ($row['symbol'] ?? null) === $symbol));
        if (count($matches) !== 1) { throw new DomainException('Exchange instrument is missing or ambiguous.'); }
        return $matches[0];
    }

    private function nativeId(mixed $id): string
    {
        if ((!is_int($id) && !is_string($id)) || !preg_match('/^[1-9][0-9]{0,19}$/D', (string) $id)) {
            throw new DomainException('Native exchange identity is missing or invalid.');
        }
        return (string) $id;
    }

    private function get(ExchangeApiKey $account, string $path, array $params = [], bool $signed = true): array
    {
        if ($account->is_live !== false || $account->exchange?->driverKey() !== 'binance_futures'
            || !$account->key || !$account->secret || $account->key === 'INVALID_PAYLOAD' || $account->secret === 'INVALID_PAYLOAD') {
            throw new DomainException('Valid Binance DEMO credentials are required; LIVE fallback is forbidden.');
        }
        $headers = ['Accept' => 'application/json'];
        if ($signed) {
            $params += ['timestamp' => (string) now()->getTimestampMs(), 'recvWindow' => 5000];
            $query = http_build_query($params, '', '&', PHP_QUERY_RFC3986);
            $query .= '&signature=' . hash_hmac('sha256', $query, $account->secret);
            $headers['X-MBX-APIKEY'] = $account->key;
        } else { $query = http_build_query($params, '', '&', PHP_QUERY_RFC3986); }
        try {
            $response = \App\Services\Exchanges\Support\ManualCoinAuthenticatedDemoRead::http()->withHeaders($headers)->withoutRedirecting()->timeout(8)->connectTimeout(3)
                ->withOptions(['verify' => true, 'proxy' => '', 'cookies' => false])
                ->get(self::BASE_URL . $path . ($query === '' ? '' : '?' . $query));
            if (!$response->successful() || strlen($response->body()) > 2097152) { throw new DomainException(); }
            $data = json_decode($response->body(), true, 64, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
            if (!is_array($data) || isset($data['code'])) { throw new DomainException(); }
            return $data;
        } catch (\Throwable) {
            throw new DomainException('Authenticated DEMO evidence unavailable. No submission, retry or accounting is authorized by this failure.');
        }
    }
}
