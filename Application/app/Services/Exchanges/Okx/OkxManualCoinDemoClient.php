<?php

namespace App\Services\Exchanges\Okx;

use App\Models\BotManualCoinExecutionAttempt;
use App\Models\ExchangeApiKey;
use App\Services\Exchanges\Contracts\ManualCoinDemoProtectionClient;
use App\Services\Exchanges\Support\ManualCoinAuthenticatedDemoRead as Read;
use App\Services\Exchanges\Support\ManualCoinConfigurationReport as Report;
use App\Services\Exchanges\Support\ManualCoinDecimal as Decimal;
use DomainException;

/** USDT-linear SWAP contracts on the fixed OKX DEMO host, simulation header mandatory. */
final class OkxManualCoinDemoClient implements ManualCoinDemoProtectionClient
{
    private const DRIVER = 'okx_futures';
    public function __construct(private Read $http) {}
    public function baseUrl(): string { return Read::HOSTS[self::DRIVER]; }

    public function configurationCompatibility(ExchangeApiKey $account, string $symbol, string $leverage): array
    {
        $accountConfig = $this->accountConfiguration($account);
        $mode = match ($accountConfig['posMode'] ?? null) { 'net_mode' => 'Net', 'long_short_mode' => 'Hedge', default => null };
        $instId = $this->nativeSymbol($symbol);
        $config = $mode === 'Net' ? $this->leverageConfiguration($account, $instId) : [];
        $exact = ($config['instId'] ?? null) === $instId && ($config['posSide'] ?? null) === 'net';
        $perm = $accountConfig['perm'] ?? null;
        return Report::make(
            $exact && ($config['mgnMode'] ?? null) === 'isolated' ? 'Isolated' : null,
            $mode, ['shared' => $exact ? ($config['lever'] ?? null) : null], $leverage,
            [
                'Futures account mode' => in_array($accountConfig['acctLv'] ?? null, ['1', '2', '3', '4'], true) ? $accountConfig['acctLv'] === '2' : null,
                'Futures trading permission' => is_string($perm) ? in_array('trade', explode(',', $perm), true) : null,
            ],
        );
    }

    private function leverageConfiguration(ExchangeApiKey $account, string $instId): array
    {
        return $this->one($this->get($account, '/api/v5/account/leverage-info', ['instId' => $instId, 'mgnMode' => 'isolated']));
    }

    public function certify(ExchangeApiKey $account, BotManualCoinExecutionAttempt $attempt, array $permittedPending = []): array
    {
        $started = now()->getTimestampMs();
        if (!preg_match('/^[A-Za-z0-9]{1,32}$/D', $attempt->client_order_id)) {
            throw new DomainException('OKX requires a staged alphanumeric native order identity. An old unsubmitted intent must be canceled and staged again, never rewritten.');
        }
        $this->configuration($account);
        $instrument = $this->instrument($account, $attempt->symbol);
        $instId = $instrument['instId'];
        $leverage = $this->leverageConfiguration($account, $instId);
        if (($leverage['instId'] ?? null) !== $instId || ($leverage['mgnMode'] ?? null) !== 'isolated'
            || ($leverage['posSide'] ?? null) !== 'net' || (string) ($leverage['lever'] ?? '') !== (string) $attempt->intent->leverage) {
            throw new DomainException('OKX isolated net-position leverage does not match the allocation.');
        }
        $ticker = $this->one($this->get($account, '/api/v5/market/ticker', ['instId' => $instId], false));
        if (($ticker['instId'] ?? null) !== $instId) { throw new DomainException('OKX ticker instrument mismatch.'); }
        $price = Decimal::value($ticker['last'] ?? null, false, true);
        $balance = $this->one($this->get($account, '/api/v5/account/balance', ['ccy' => 'USDT']));
        $coins = array_values(array_filter($balance['details'] ?? [], fn ($coin) => ($coin['ccy'] ?? null) === 'USDT'));
        if (count($coins) !== 1) { throw new DomainException('OKX USDT free collateral is missing or ambiguous.'); }
        $maximum = $this->one($this->get($account, '/api/v5/account/max-size', ['instId' => $instId, 'tdMode' => 'isolated']));
        if (($maximum['instId'] ?? null) !== $instId) { throw new DomainException('OKX maximum-size instrument mismatch.'); }
        $value = $instrument['base_per_contract'];
        $maxOpen = Decimal::product(Decimal::value($maximum[$attempt->order_side === 'buy' ? 'maxBuy' : 'maxSell'] ?? null), $value);
        $exposure = $this->exposure($account, $attempt->symbol, $value);
        if ($this->get($account, '/api/v5/trade/orders-pending', ['instType' => 'SWAP', 'instId' => $instId]) !== []) {
            throw new DomainException('Existing OKX orders require reconciliation before trading.');
        }
        foreach (['conditional', 'oco', 'trigger', 'move_order_stop'] as $type) {
            foreach ($this->get($account, '/api/v5/trade/orders-algo-pending', ['ordType' => $type, 'instId' => $instId]) as $order) {
                $id = Read::identity($order['algoId'] ?? null);
                if ($type !== 'conditional' || ($permittedPending[$id] ?? null) !== ($order['algoClOrdId'] ?? null)
                    || ($order['instId'] ?? null) !== $instId || !in_array($order['reduceOnly'] ?? null, ['true', true], true)) {
                    throw new DomainException('Existing unowned OKX trigger/protection orders require reconciliation.');
                }
            }
        }
        $mark = null;
        if ($this->protection($attempt)) {
            $row = $this->one($this->get($account, '/api/v5/public/mark-price', ['instType' => 'SWAP', 'instId' => $instId], false));
            if (($row['instId'] ?? null) !== $instId) { throw new DomainException('OKX mark-price identity mismatch.'); }
            $mark = Decimal::value($row['markPx'] ?? null, false, true);
        }
        $maxMarket = Decimal::product($instrument['maxMktSz'], $value);
        $maxTotal = bcadd(ltrim($exposure, '-'), $maxOpen, 8);
        if (bccomp($maxTotal, $maxMarket, 8) > 0) { $maxTotal = $maxMarket; }
        return [
            'base_url' => Read::HOSTS[self::DRIVER], 'signed_quantity' => $exposure, 'reference_price' => $price,
            'available_usdt' => Decimal::value($coins[0]['availBal'] ?? null),
            'max_notional' => bcmul($maxTotal, $price, 8), 'certified_at_ms' => $started,
            'contract_value' => $value, 'contract_step' => Decimal::value($instrument['lotSz'], false, true),
            'reference_mark_price' => $mark, 'tick_size' => $instrument['tickSz'] ?? null,
            'market' => ['symbol' => $attempt->symbol, 'status' => 'TRADING', 'quoteAsset' => 'USDT', 'contractType' => 'PERPETUAL',
                'filters' => [['filterType' => 'MARKET_LOT_SIZE', 'stepSize' => Decimal::product($instrument['lotSz'], $value),
                    'minQty' => Decimal::product($instrument['minSz'], $value), 'maxQty' => $maxMarket],
                    // Native SWAP instruments specify minSz contracts, not a separate USDT floor.
                    ['filterType' => 'MIN_NOTIONAL', 'notional' => '0'],
                    ['filterType' => 'PRICE_FILTER', 'tickSize' => $instrument['tickSz'] ?? '']]],
        ];
    }

    public function evidence(ExchangeApiKey $account, BotManualCoinExecutionAttempt $attempt): array
    {
        $instrument = $this->instrument($account, $attempt->symbol);
        $value = $instrument['base_per_contract'];
        $instId = $instrument['instId'];
        $binding = $this->protection($attempt);
        $algo = $binding ? $this->algo($account, $attempt, $binding) : null;
        $child = null;
        if ($algo) {
            $children = $algo['ordIdList'] ?? null;
            if (!is_array($children) || !array_is_list($children) || count($children) > 20 || count(array_unique($children)) !== count($children)) {
                throw new DomainException('OKX protective execution linkage is incomplete or exceeds the bounded 20-order aggregate.');
            }
            if ($children === []) {
                $state = match ($algo['state'] ?? null) {
                    'live' => 'NEW', 'canceled' => 'CANCELED', 'order_failed' => 'REJECTED',
                    default => throw new DomainException('OKX triggered protection has no verified execution-order identity.'),
                };
                return ['order_id' => Read::identity($algo['algoId']), 'status' => $state,
                    'requested_quantity' => Decimal::product(Decimal::value($algo['sz'], false, true), $value),
                    'filled_quantity' => '0.00000000', 'contract_value' => $value,
                    'signed_quantity' => $this->exposure($account, $attempt->symbol, $value),
                    'fills' => [], 'observed_at_ms' => now()->getTimestampMs()];
            }
            if (count($children) > 1) {
                $fills = []; $quantity = '0'; $terminal = true;
                foreach ($children as $id) {
                    $part = $this->regularEvidence($account, $attempt, $instId, $value, Read::identity($id), $algo, $binding);
                    $fills = array_merge($fills, $part['fills']);
                    $quantity = bcadd($quantity, $part['filled_quantity'], 8);
                    $terminal = $terminal && in_array($part['status'], ['FILLED', 'CANCELED'], true);
                }
                usort($fills, fn ($a, $b) => $a['time_ms'] <=> $b['time_ms'] ?: strcmp($a['trade_id'], $b['trade_id']));
                $requested = Decimal::product(Decimal::value($algo['sz'], false, true), $value);
                return ['order_id' => Read::identity($algo['algoId']), 'native_execution_order_ids' => $children,
                    'status' => $terminal ? (bccomp($quantity, $requested, 8) === 0 ? 'FILLED' : 'CANCELED') : (bccomp($quantity, '0', 8) > 0 ? 'PARTIALLY_FILLED' : 'NEW'),
                    'requested_quantity' => $requested, 'filled_quantity' => $quantity, 'contract_value' => $value,
                    'signed_quantity' => $this->exposure($account, $attempt->symbol, $value), 'fills' => $fills, 'observed_at_ms' => now()->getTimestampMs()];
            }
            $child = Read::identity($children[0]);
        }
        return $this->regularEvidence($account, $attempt, $instId, $value, $child, $algo, $binding);
    }

    private function regularEvidence(ExchangeApiKey $account, BotManualCoinExecutionAttempt $attempt, string $instId,
        string $value, ?string $child, ?array $algo, ?\App\Models\BotManualCoinProtectionOrder $binding): array
    {
        $order = $this->order($account, $attempt, $instId, $child);
        $orderId = Read::identity($order['ordId'] ?? null);
        $status = match ($order['state'] ?? null) {
            'live' => 'NEW', 'partially_filled' => 'PARTIALLY_FILLED', 'filled' => 'FILLED',
            'canceled', 'mmp_canceled' => 'CANCELED', default => throw new DomainException('Unknown OKX order state.'),
        };
        $fills = [];
        foreach ($this->pages($account, '/api/v5/trade/fills-history', ['instType' => 'SWAP', 'instId' => $instId,
            'ordId' => $orderId, 'limit' => 100]) as $row) {
            if (($row['instType'] ?? null) !== 'SWAP' || ($row['instId'] ?? null) !== $instId || ($row['ordId'] ?? null) !== $orderId
                || (!$algo && ($row['clOrdId'] ?? null) !== $attempt->client_order_id) || ($row['side'] ?? null) !== $attempt->order_side
                || ($row['posSide'] ?? null) !== 'net' || ($row['feeCcy'] ?? null) !== 'USDT') {
                throw new DomainException('OKX fill identity, net side or explicit USDT fee currency is unverified.');
            }
            $time = Read::timestamp($row['fillTime'] ?? null);
            if ($time < Read::timestamp($order['cTime'] ?? null) || $time > Read::timestamp($order['uTime'] ?? null)
                || $time > now()->getTimestampMs() + 5000) { throw new DomainException('OKX fill timestamp is outside its order period.'); }
            $id = Read::identity($row['tradeId'] ?? null);
            $fill = ['trade_id' => $id, 'order_id' => $orderId,
                'quantity' => Decimal::product(Decimal::value($row['fillSz'] ?? null, false, true), $value),
                'price' => Decimal::value($row['fillPx'] ?? null, false, true),
                'fee_usdt' => bcsub('0', Decimal::value($row['fee'] ?? null, true), 8),
                'realized_pnl_usdt' => Decimal::value($row['fillPnl'] ?? null, true), 'time_ms' => $time];
            if (isset($fills[$id]) && $fills[$id] !== $fill) { throw new DomainException('Conflicting OKX fill event.'); }
            $fills[$id] = $fill;
        }
        usort($fills, fn ($a, $b) => $a['time_ms'] <=> $b['time_ms'] ?: strcmp($a['trade_id'], $b['trade_id']));
        if ($this->order($account, $attempt, $instId, $child) !== $order) { throw new DomainException('OKX order changed while fills were retrieved.'); }
        if ($algo) {
            if ($this->algo($account, $attempt, $binding) !== $algo) { throw new DomainException('OKX protective linkage changed during retrieval.'); }
            foreach ($fills as &$fill) { $fill['native_execution_order_id'] = $fill['order_id']; $fill['order_id'] = Read::identity($algo['algoId']); }
            unset($fill);
        }
        return ['order_id' => $algo ? Read::identity($algo['algoId']) : $orderId, 'status' => $status,
            'native_execution_order_id' => $algo ? $orderId : null,
            'requested_quantity' => Decimal::product(Decimal::value($order['sz'] ?? null, false, true), $value),
            'filled_quantity' => Decimal::product(Decimal::value($order['accFillSz'] ?? null), $value),
            'contract_value' => $value, 'signed_quantity' => $this->exposure($account, $attempt->symbol, $value),
            'fills' => array_values($fills), 'observed_at_ms' => now()->getTimestampMs()];
    }

    public function funding(ExchangeApiKey $account, string $symbol, int $startMs, int $endMs): array
    {
        if ($startMs < 1 || $endMs < $startMs || $endMs - $startMs > 7 * 86400000) { throw new DomainException('An explicit bounded OKX funding period is required.'); }
        $instId = $this->nativeSymbol($symbol); $events = [];
        foreach ($this->pages($account, '/api/v5/account/bills-archive', ['instType' => 'SWAP', 'ccy' => 'USDT',
            'type' => '8', 'begin' => $startMs, 'end' => $endMs, 'limit' => 100]) as $row) {
            if (($row['instId'] ?? null) !== $instId) { continue; }
            $time = Read::timestamp($row['ts'] ?? null);
            if (($row['ccy'] ?? null) !== 'USDT' || ($row['type'] ?? null) !== '8'
                || !in_array($row['subType'] ?? null, ['173', '174'], true) || $time < $startMs || $time > $endMs
                || bccomp(Decimal::value($row['fee'] ?? null, true), '0', 8) !== 0) {
                throw new DomainException('OKX funding type, settlement currency, fee or period is inconsistent.');
            }
            $id = Read::identity($row['billId'] ?? null);
            // In isolated mode the funding P&L may debit position balance, not wallet balChg.
            $event = ['id' => $id, 'time_ms' => $time, 'amount_usdt' => Decimal::value($row['pnl'] ?? null, true)];
            if (isset($events[$id]) && $events[$id] !== $event) { throw new DomainException('Conflicting OKX funding bill.'); }
            $events[$id] = $event;
        }
        return array_values($events);
    }

    private function configuration(ExchangeApiKey $account): void
    {
        $row = $this->accountConfiguration($account);
        if (($row['posMode'] ?? null) !== 'net_mode' || ($row['acctLv'] ?? null) !== '2'
            || !in_array('trade', explode(',', (string) ($row['perm'] ?? '')), true)) {
            throw new DomainException('OKX requires authenticated Futures account mode, net positions and trade permission.');
        }
    }

    private function accountConfiguration(ExchangeApiKey $account): array
    {
        return $this->one($this->get($account, '/api/v5/account/config'));
    }

    private function instrument(ExchangeApiKey $account, string $symbol): array
    {
        $instId = $this->nativeSymbol($symbol);
        $row = $this->one($this->get($account, '/api/v5/public/instruments', ['instType' => 'SWAP', 'instId' => $instId], false));
        if (($row['instId'] ?? null) !== $instId || ($row['instType'] ?? null) !== 'SWAP' || ($row['ctType'] ?? null) !== 'linear'
            || ($row['settleCcy'] ?? null) !== 'USDT' || ($row['ctValCcy'] ?? null) !== substr($symbol, 0, -4)
            || ($row['state'] ?? null) !== 'live') { throw new DomainException('OKX active USDT linear contract identity is not verified.'); }
        $row['base_per_contract'] = Decimal::product(Decimal::value($row['ctVal'] ?? null, false, true), Decimal::value($row['ctMult'] ?? null, false, true));
        return $row;
    }

    private function exposure(ExchangeApiKey $account, string $symbol, string $value): string
    {
        $this->configuration($account); $instId = $this->nativeSymbol($symbol);
        $rows = $this->get($account, '/api/v5/account/positions', ['instType' => 'SWAP', 'instId' => $instId]);
        if ($rows === []) { return '0.00000000'; }
        $row = $this->one($rows);
        if (($row['instId'] ?? null) !== $instId || ($row['posSide'] ?? null) !== 'net' || ($row['mgnMode'] ?? null) !== 'isolated') {
            throw new DomainException('OKX isolated net exposure is missing or ambiguous.');
        }
        $native = Decimal::value($row['pos'] ?? null, true);
        $base = Decimal::product(ltrim($native, '-'), $value);
        return bccomp($native, '0', 8) < 0 ? bcsub('0', $base, 8) : $base;
    }

    private function order(ExchangeApiKey $account, BotManualCoinExecutionAttempt $attempt, string $instId, ?string $child = null): array
    {
        $row = $this->one($this->get($account, '/api/v5/trade/order', ['instId' => $instId] + ($child ? ['ordId' => $child] : ['clOrdId' => $attempt->client_order_id])));
        if (($row['instId'] ?? null) !== $instId || (!$child && ($row['clOrdId'] ?? null) !== $attempt->client_order_id)
            || ($child && ($row['ordId'] ?? null) !== $child)
            || ($row['side'] ?? null) !== $attempt->order_side || ($row['ordType'] ?? null) !== 'market'
            || ($row['posSide'] ?? null) !== 'net' || ($row['tdMode'] ?? null) !== 'isolated'
            || !in_array($row['reduceOnly'] ?? null, ['true', 'false', true, false], true)
            || filter_var($row['reduceOnly'], FILTER_VALIDATE_BOOLEAN) !== (bool) $attempt->reduce_only) {
            throw new DomainException('OKX authenticated native order identity or reduction semantics mismatch.');
        }
        return $row;
    }

    public function protectionDraft(BotManualCoinExecutionAttempt $attempt, string $quantity, string $kind, string $trigger): array
    {
        if (!$attempt->reduce_only || !in_array($kind, ['sl', 'tp'], true)) { throw new DomainException('OKX protection must reduce an exact position.'); }
        $body = ['instId' => $this->nativeSymbol($attempt->symbol), 'tdMode' => 'isolated', 'posSide' => 'net',
            'side' => $attempt->order_side, 'ordType' => 'conditional', 'sz' => Decimal::value($quantity, false, true),
            'reduceOnly' => true, 'algoClOrdId' => $attempt->client_order_id,
            $kind . 'TriggerPx' => Decimal::value($trigger, false, true), $kind . 'TriggerPxType' => 'mark', $kind . 'OrdPx' => '-1'];
        return $this->draft($body, 'protection', '/api/v5/trade/order-algo');
    }

    public function cancellationDraft(BotManualCoinExecutionAttempt $attempt, string $nativeOrderId): array
    {
        $binding = $this->protection($attempt);
        if (count($binding?->execution_order_ids ?? []) > 1) {
            return $this->draft(array_map(fn ($id) => ['instId' => $this->nativeSymbol($attempt->symbol), 'ordId' => Read::identity($id)],
                $binding->execution_order_ids), 'cancel_protection_children', '/api/v5/trade/cancel-batch-orders');
        }
        if ($binding?->execution_order_id !== null) {
            return $this->draft(['instId' => $this->nativeSymbol($attempt->symbol), 'ordId' => Read::identity($binding->execution_order_id)],
                'cancel_protection_child', '/api/v5/trade/cancel-order');
        }
        return $this->draft([['algoId' => Read::identity($nativeOrderId), 'instId' => $this->nativeSymbol($attempt->symbol)]],
            'cancel_protection', '/api/v5/trade/cancel-algos');
    }

    private function draft(array $body, string $operation, string $path): array
    {
        return ['driver' => self::DRIVER, 'operation' => $operation, 'method' => 'POST', 'path' => $path, 'body' => $body,
            'payload_digest' => hash('sha256', json_encode([self::DRIVER, $path, $body], JSON_THROW_ON_ERROR)),
            'submission_enabled' => false, 'quantity_source_verified' => false, 'account_certified' => false, 'position_accounted' => false];
    }

    private function protection(BotManualCoinExecutionAttempt $attempt): ?\App\Models\BotManualCoinProtectionOrder
    {
        return \Illuminate\Support\Facades\Schema::hasTable('bot_manual_coin_protection_orders')
            ? \App\Models\BotManualCoinProtectionOrder::query()->where('attempt_id', $attempt->id)->first() : null;
    }

    private function algo(ExchangeApiKey $account, BotManualCoinExecutionAttempt $attempt, \App\Models\BotManualCoinProtectionOrder $binding): array
    {
        $row = $this->one($this->get($account, '/api/v5/trade/order-algo', ['algoClOrdId' => $attempt->client_order_id]));
        $kind = $binding->kind;
        $other = $kind === 'sl' ? 'tp' : 'sl';
        if (($row['algoClOrdId'] ?? null) !== $attempt->client_order_id || ($row['instId'] ?? null) !== $this->nativeSymbol($attempt->symbol)
            || ($row['side'] ?? null) !== $attempt->order_side || ($row['posSide'] ?? null) !== 'net'
            || ($row['tdMode'] ?? null) !== 'isolated' || ($row['ordType'] ?? null) !== 'conditional'
            || !in_array($row['reduceOnly'] ?? null, [true, 'true'], true) || ($row['closeFraction'] ?? '') !== ''
            || ($row[$kind . 'OrdPx'] ?? null) !== '-1' || ($row[$kind . 'TriggerPxType'] ?? null) !== 'mark'
            || !in_array($row[$other . 'TriggerPx'] ?? '', ['', '0'], true)
            || bccomp(Decimal::value($row[$kind . 'TriggerPx'] ?? null, false, true), (string) $binding->trigger_price, 8) !== 0) {
            throw new DomainException('OKX authenticated per-position protective identity mismatch.');
        }
        Read::identity($row['algoId'] ?? null);
        return $row;
    }

    private function pages(ExchangeApiKey $account, string $path, array $params): array
    {
        $all = []; $seen = [];
        for ($page = 0; $page < 10; $page++) {
            $rows = $this->get($account, $path, $params);
            if (!array_is_list($rows) || count($rows) > 100) { throw new DomainException('Invalid OKX evidence page.'); }
            $all = array_merge($all, $rows);
            if (count($rows) < 100) { return $all; }
            $cursor = Read::identity($rows[count($rows) - 1]['billId'] ?? null);
            if (isset($seen[$cursor])) { throw new DomainException('Repeated OKX evidence cursor.'); }
            $seen[$cursor] = true; $params['after'] = $cursor;
        }
        throw new DomainException('OKX evidence pagination incomplete.');
    }

    private function one(array $rows): array
    {
        if (!array_is_list($rows) || count($rows) !== 1 || !is_array($rows[0])) { throw new DomainException('OKX native evidence is missing or ambiguous.'); }
        return $rows[0];
    }

    private function nativeSymbol(string $symbol): string
    {
        if (!preg_match('/^[A-Z0-9]{2,20}USDT$/D', $symbol)) { throw new DomainException('Invalid canonical OKX USDT symbol.'); }
        return substr($symbol, 0, -4) . '-USDT-SWAP';
    }

    private function get(ExchangeApiKey $account, string $path, array $params = [], bool $signed = true): array
    {
        return $this->http->get($account, self::DRIVER, $path, $params, $signed);
    }
}
