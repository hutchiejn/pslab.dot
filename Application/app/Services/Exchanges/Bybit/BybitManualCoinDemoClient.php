<?php

namespace App\Services\Exchanges\Bybit;

use App\Models\BotManualCoinExecutionAttempt;
use App\Models\ExchangeApiKey;
use App\Services\Exchanges\Contracts\ManualCoinDemoProtectionClient;
use App\Services\Exchanges\Support\ManualCoinAuthenticatedDemoRead as Read;
use App\Services\Exchanges\Support\ManualCoinConfigurationReport as Report;
use App\Services\Exchanges\Support\ManualCoinDecimal as Decimal;
use DomainException;

final class BybitManualCoinDemoClient implements ManualCoinDemoProtectionClient
{
    private const DRIVER = 'bybit_futures';
    public function __construct(private Read $http) {}
    public function baseUrl(): string { return Read::HOSTS[self::DRIVER]; }

    public function configurationCompatibility(ExchangeApiKey $account, string $symbol, string $leverage): array
    {
        [$permission, $config] = $this->accountConfiguration($account);
        $rows = array_column($this->positionInventory($account, $symbol, 2)['list'], null, 'positionIdx');
        $oneWay = isset($rows[0]) && count($rows) === 1 && $rows[0]['positionIdx'] === 0;
        $hedge = !isset($rows[0]) && (isset($rows[1]) || isset($rows[2]));
        $orders = $permission['permissions']['ContractTrade'] ?? null;
        return Report::make(
            match ($config['marginMode'] ?? null) { 'ISOLATED_MARGIN' => 'Isolated', 'REGULAR_MARGIN' => 'Cross', 'PORTFOLIO_MARGIN' => 'Portfolio', default => null },
            $oneWay ? 'One-way' : ($hedge ? 'Hedge' : null),
            $hedge ? ['long' => $rows[1]['leverage'] ?? null, 'short' => $rows[2]['leverage'] ?? null] : ['shared' => $rows[0]['leverage'] ?? null],
            $leverage,
            [
                'Futures trading permission' => is_int($permission['readOnly'] ?? null) && is_array($orders)
                    ? $permission['readOnly'] === 0 && ($permission['apiKey'] ?? null) === $account->key && in_array('Order', $orders, true) : null,
                'Normal one-way position record' => $oneWay && isset($rows[0]['positionStatus']) ? $rows[0]['positionStatus'] === 'Normal' : null,
            ],
        );
    }

    private function accountConfiguration(ExchangeApiKey $account): array
    {
        return [$this->get($account, '/v5/user/query-api'), $this->get($account, '/v5/account/info')];
    }

    public function certify(ExchangeApiKey $account, BotManualCoinExecutionAttempt $attempt, array $permittedPending = []): array
    {
        $started = now()->getTimestampMs();
        [$permission, $config] = $this->accountConfiguration($account);
        $position = $this->position($account, $attempt->symbol);
        if (($permission['readOnly'] ?? null) !== 0 || ($permission['apiKey'] ?? null) !== $account->key
            || !in_array('Order', $permission['permissions']['ContractTrade'] ?? [], true)
            || ($config['marginMode'] ?? null) !== 'ISOLATED_MARGIN'
            || (string) ($position['leverage'] ?? '') !== (string) $attempt->intent->leverage) {
            throw new DomainException('Bybit DEMO permissions, isolated margin or leverage are not certified.');
        }
        $market = $this->one($this->get($account, '/v5/market/instruments-info', ['category' => 'linear', 'symbol' => $attempt->symbol], false), $attempt->symbol);
        if (($market['settleCoin'] ?? null) !== 'USDT' || ($market['quoteCoin'] ?? null) !== 'USDT'
            || ($market['status'] ?? null) !== 'Trading' || ($market['contractType'] ?? null) !== 'LinearPerpetual') {
            throw new DomainException('Bybit active USDT linear perpetual instrument is not verified.');
        }
        $price = $this->one($this->get($account, '/v5/market/tickers', ['category' => 'linear', 'symbol' => $attempt->symbol], false), $attempt->symbol);
        $wallets = $this->get($account, '/v5/account/wallet-balance', ['accountType' => 'UNIFIED', 'coin' => 'USDT']);
        $wallet = $wallets['list'][0] ?? null;
        if (count($wallets['list'] ?? []) !== 1 || ($wallet['accountType'] ?? null) !== 'UNIFIED') { throw new DomainException('Bybit account balance is ambiguous.'); }
        $coins = array_values(array_filter($wallet['coin'] ?? [], fn ($row) => ($row['coin'] ?? null) === 'USDT'));
        if (count($coins) !== 1) { throw new DomainException('Bybit USDT collateral evidence is missing.'); }
        $coin = $coins[0];
        $balance = Decimal::value($coin['walletBalance'] ?? null);
        $equity = Decimal::value($coin['equity'] ?? null, true);
        $available = bccomp($balance, $equity, 8) < 0 ? $balance : $equity;
        foreach (['totalPositionIM', 'totalOrderIM', 'locked', 'bonus', 'borrowAmount'] as $field) {
            $available = bcsub($available, Decimal::value($coin[$field] ?? null), 8);
        }
        if (bccomp($available, '0', 8) < 0) { throw new DomainException('Bybit free USDT collateral is unavailable.'); }
        $pending = $this->get($account, '/v5/order/realtime', ['category' => 'linear', 'symbol' => $attempt->symbol, 'openOnly' => 0]);
        if (!is_array($pending['list'] ?? null) || ($pending['nextPageCursor'] ?? '') !== '') { throw new DomainException('Bybit pending-order discovery is incomplete.'); }
        foreach ($pending['list'] as $order) {
            if (($order['symbol'] ?? null) !== $attempt->symbol || ($order['reduceOnly'] ?? null) !== true
                || ($permittedPending[$order['orderId'] ?? ''] ?? null) !== ($order['orderLinkId'] ?? null)) {
                throw new DomainException('An unrelated Bybit order requires reconciliation first.');
            }
        }
        $lot = $market['lotSizeFilter'] ?? [];
        return [
            'base_url' => Read::HOSTS[self::DRIVER], 'signed_quantity' => $this->signedQuantity($position),
            'reference_price' => Decimal::value($price['lastPrice'] ?? null, false, true),
            'available_usdt' => $available, 'max_notional' => Decimal::value($position['riskLimitValue'] ?? null, false, true),
            'certified_at_ms' => $started,
            'reference_mark_price' => $price['markPrice'] ?? null,
            'tick_size' => $market['priceFilter']['tickSize'] ?? null,
            'market' => ['symbol' => $attempt->symbol, 'status' => 'TRADING', 'quoteAsset' => 'USDT', 'contractType' => 'PERPETUAL',
                'filters' => [['filterType' => 'MARKET_LOT_SIZE', 'stepSize' => $lot['qtyStep'] ?? '', 'minQty' => $lot['minOrderQty'] ?? '', 'maxQty' => $lot['maxMktOrderQty'] ?? ''],
                    ['filterType' => 'MIN_NOTIONAL', 'notional' => $lot['minNotionalValue'] ?? '']]],
        ];
    }

    public function evidence(ExchangeApiKey $account, BotManualCoinExecutionAttempt $attempt): array
    {
        $order = $this->order($account, $attempt);
        $id = Read::identity($order['orderId'] ?? null);
        $status = match ($order['orderStatus'] ?? null) {
            'New', 'Created', 'Untriggered' => 'NEW', 'PartiallyFilled' => 'PARTIALLY_FILLED', 'Filled' => 'FILLED',
            'Cancelled', 'PartiallyFilledCanceled', 'Deactivated' => 'CANCELED', 'Rejected' => 'REJECTED',
            default => throw new DomainException('Unknown Bybit order state.'),
        };
        $fills = [];
        foreach ($this->pages($account, '/v5/execution/list', ['category' => 'linear', 'symbol' => $attempt->symbol, 'orderId' => $id, 'limit' => 100]) as $row) {
            if (($row['symbol'] ?? null) !== $attempt->symbol || ($row['orderId'] ?? null) !== $id
                || ($row['orderLinkId'] ?? null) !== $attempt->client_order_id || ($row['side'] ?? null) !== ucfirst($attempt->order_side)
                || ($row['orderType'] ?? null) !== 'Market' || ($row['execType'] ?? null) !== 'Trade'
                || ($row['feeCurrency'] ?? null) !== 'USDT' || !in_array($row['extraFees'] ?? '', ['', '0'], true)) {
                throw new DomainException('Bybit fill identity, units or fee currency is not verified.');
            }
            $qty = Decimal::value($row['execQty'] ?? null, false, true);
            if ($attempt->reduce_only && bccomp(Decimal::value($row['closedSize'] ?? null), $qty, 8) !== 0) {
                throw new DomainException('Bybit reduction did not close exactly its authenticated fill quantity.');
            }
            $tradeId = Read::identity($row['execId'] ?? null);
            $time = Read::timestamp($row['execTime'] ?? null);
            if ($time < Read::timestamp($order['createdTime'] ?? null) || $time > Read::timestamp($order['updatedTime'] ?? null)
                || $time > now()->getTimestampMs() + 5000) { throw new DomainException('Bybit fill timestamp is outside the native order period.'); }
            $fill = ['trade_id' => $tradeId, 'order_id' => $id, 'quantity' => $qty,
                'price' => Decimal::value($row['execPrice'] ?? null, false, true),
                'fee_usdt' => Decimal::value($row['execFee'] ?? null, true),
                'realized_pnl_usdt' => $attempt->reduce_only ? null : '0.00000000',
                'time_ms' => $time];
            if (isset($fills[$tradeId]) && $fills[$tradeId] !== $fill) { throw new DomainException('Conflicting Bybit execution event.'); }
            $fills[$tradeId] = $fill;
        }
        usort($fills, fn ($a, $b) => $a['time_ms'] <=> $b['time_ms'] ?: strcmp($a['trade_id'], $b['trade_id']));
        if ($this->order($account, $attempt) !== $order) { throw new DomainException('Bybit order changed during reconciliation.'); }
        return ['order_id' => $id, 'status' => $status, 'requested_quantity' => Decimal::value($order['qty'] ?? null, false, true),
            'filled_quantity' => Decimal::value($order['cumExecQty'] ?? null),
            'signed_quantity' => $this->signedQuantity($this->position($account, $attempt->symbol)),
            'fills' => array_values($fills), 'observed_at_ms' => now()->getTimestampMs()];
    }

    public function funding(ExchangeApiKey $account, string $symbol, int $startMs, int $endMs): array
    {
        if ($startMs < 1 || $endMs < $startMs || $endMs - $startMs > 7 * 86400000) { throw new DomainException('Explicit bounded funding period required.'); }
        $events = [];
        foreach ($this->pages($account, '/v5/account/transaction-log', ['accountType' => 'UNIFIED', 'category' => 'linear',
            'currency' => 'USDT', 'type' => 'SETTLEMENT', 'startTime' => $startMs, 'endTime' => $endMs, 'limit' => 50]) as $row) {
            if (($row['symbol'] ?? null) !== $symbol) { continue; }
            $time = Read::timestamp($row['transactionTime'] ?? null);
            if (($row['category'] ?? null) !== 'linear' || ($row['currency'] ?? null) !== 'USDT'
                || ($row['type'] ?? null) !== 'SETTLEMENT' || $time < $startMs || $time > $endMs) { throw new DomainException('Bybit funding scope mismatch.'); }
            $id = Read::identity($row['id'] ?? null);
            $event = ['id' => $id, 'time_ms' => $time, 'amount_usdt' => Decimal::value($row['funding'] ?? null, true)];
            if (isset($events[$id]) && $events[$id] !== $event) { throw new DomainException('Conflicting Bybit funding event.'); }
            $events[$id] = $event;
        }
        return array_values($events);
    }

    private function order(ExchangeApiKey $account, BotManualCoinExecutionAttempt $attempt): array
    {
        $params = ['category' => 'linear', 'symbol' => $attempt->symbol, 'orderLinkId' => $attempt->client_order_id];
        $data = $this->get($account, '/v5/order/realtime', $params);
        if (($data['list'] ?? null) === []) { $data = $this->get($account, '/v5/order/history', $params); }
        $order = $this->one($data, $attempt->symbol);
        if (($order['orderLinkId'] ?? null) !== $attempt->client_order_id || ($order['side'] ?? null) !== ucfirst($attempt->order_side)
            || ($order['orderType'] ?? null) !== 'Market' || ($order['positionIdx'] ?? null) !== 0
            || ($order['reduceOnly'] ?? null) !== (bool) $attempt->reduce_only) { throw new DomainException('Bybit native order identity mismatch.'); }
        $protection = \Illuminate\Support\Facades\Schema::hasTable('bot_manual_coin_protection_orders')
            ? \App\Models\BotManualCoinProtectionOrder::query()->where('attempt_id', $attempt->id)->first() : null;
        if ($protection) {
            $rises = ($attempt->position_type === 'long') === ($protection->kind === 'tp');
            if (($order['triggerBy'] ?? null) !== 'MarkPrice' || ($order['triggerDirection'] ?? null) !== ($rises ? 1 : 2)
                || ($order['closeOnTrigger'] ?? null) !== true
                || bccomp(Decimal::value($order['triggerPrice'] ?? null, false, true), (string) $protection->trigger_price, 8) !== 0) {
                throw new DomainException('Bybit protective trigger identity does not match this position generation.');
            }
        }
        return $order;
    }

    public function protectionDraft(BotManualCoinExecutionAttempt $attempt, string $quantity, string $kind, string $trigger): array
    {
        if (!$attempt->reduce_only || !in_array($kind, ['sl', 'tp'], true)) { throw new DomainException('Only an exact reduction can protect a position.'); }
        $draft = app(\App\Services\TradingBots\BotManualCoinNativeOrderPayloadCompiler::class)->compile(self::DRIVER,
            $attempt->symbol, $attempt->client_order_id, 'close', $attempt->position_type, $attempt->order_side, true, $quantity);
        $rises = ($attempt->position_type === 'long') === ($kind === 'tp');
        $draft['body'] += ['triggerPrice' => Decimal::value($trigger, false, true), 'triggerDirection' => $rises ? 1 : 2,
            'triggerBy' => 'MarkPrice', 'closeOnTrigger' => true];
        $draft['payload_digest'] = hash('sha256', json_encode([self::DRIVER, $draft['path'], $draft['body']], JSON_THROW_ON_ERROR));
        return $draft;
    }

    public function cancellationDraft(BotManualCoinExecutionAttempt $attempt, string $nativeOrderId): array
    {
        $body = ['category' => 'linear', 'symbol' => $attempt->symbol, 'orderId' => Read::identity($nativeOrderId), 'orderLinkId' => $attempt->client_order_id];
        $path = '/v5/order/cancel';
        return ['driver' => self::DRIVER, 'operation' => 'cancel_protection', 'method' => 'POST', 'path' => $path, 'body' => $body,
            'payload_digest' => hash('sha256', json_encode([self::DRIVER, $path, $body], JSON_THROW_ON_ERROR)),
            'submission_enabled' => false, 'quantity_source_verified' => false, 'account_certified' => false, 'position_accounted' => false];
    }

    private function position(ExchangeApiKey $account, string $symbol): array
    {
        $position = $this->one($this->positionInventory($account, $symbol), $symbol);
        if (($position['positionIdx'] ?? null) !== 0 || ($position['positionStatus'] ?? null) !== 'Normal') { throw new DomainException('Bybit one-way position is unverified.'); }
        return $position;
    }

    private function positionInventory(ExchangeApiKey $account, string $symbol, int $maxPages = 10): array
    {
        $params = ['category' => 'linear', 'symbol' => $symbol];
        return BybitPositionInventory::collect($symbol, $this->get($account, '/v5/position/list', $params),
            fn (string $cursor) => $this->get($account, '/v5/position/list', $params + ['cursor' => $cursor]), $maxPages);
    }

    private function signedQuantity(array $position): string
    {
        $qty = Decimal::value($position['size'] ?? null);
        if (bccomp($qty, '0', 8) === 0) { return $qty; }
        return match ($position['side'] ?? null) { 'Buy' => $qty, 'Sell' => bcsub('0', $qty, 8), default => throw new DomainException('Bybit exposure direction missing.') };
    }

    private function one(array $data, string $symbol): array
    {
        $rows = $data['list'] ?? null;
        if (!is_array($rows) || count($rows) !== 1 || ($rows[0]['symbol'] ?? null) !== $symbol || ($data['nextPageCursor'] ?? '') !== '') {
            throw new DomainException('Bybit instrument/order page is missing, ambiguous or incomplete.');
        }
        return $rows[0];
    }

    private function pages(ExchangeApiKey $account, string $path, array $params): array
    {
        $all = []; $seen = [];
        for ($page = 0; $page < 10; $page++) {
            $result = $this->get($account, $path, $params);
            if (!is_array($result['list'] ?? null)) { throw new DomainException('Bybit evidence page missing.'); }
            $all = array_merge($all, $result['list']);
            $cursor = $result['nextPageCursor'] ?? null;
            if ($cursor === '') { return $all; }
            if (!is_string($cursor) || isset($seen[$cursor])) { throw new DomainException('Bybit cursor missing or repeated.'); }
            $seen[$cursor] = true; $params['cursor'] = $cursor;
        }
        throw new DomainException('Bybit evidence pagination incomplete.');
    }

    private function get(ExchangeApiKey $account, string $path, array $params = [], bool $signed = true): array
    {
        return $this->http->get($account, self::DRIVER, $path, $params, $signed);
    }
}
