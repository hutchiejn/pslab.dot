<?php

namespace App\Services\Exchanges\Bitget;

use App\Models\BotManualCoinExecutionAttempt;
use App\Models\ExchangeApiKey;
use App\Services\Exchanges\Contracts\ManualCoinDemoProtectionClient;
use App\Services\Exchanges\Support\ManualCoinAuthenticatedDemoRead as Read;
use App\Services\Exchanges\Support\ManualCoinConfigurationReport as Report;
use App\Services\Exchanges\Support\ManualCoinDecimal as Decimal;
use DomainException;

/** Classic USDT-M DEMO only. Every request carries paptrading=1, including reads. */
final class BitgetManualCoinDemoClient implements ManualCoinDemoProtectionClient
{
    private const DRIVER = 'bitget_futures';
    private const PRODUCT = 'USDT-FUTURES';
    public function __construct(private Read $http) {}
    public function baseUrl(): string { return Read::HOSTS[self::DRIVER]; }

    public function configurationCompatibility(ExchangeApiKey $account, string $symbol, string $leverage): array
    {
        $permissions = $this->get($account, '/api/v2/spot/account/info');
        $config = $this->accountConfiguration($account, $symbol);
        // Classic's response can omit symbol. When present it must match the signed query.
        if (array_key_exists('symbol', $config) && $config['symbol'] !== $symbol) {
            throw new DomainException('Bitget returned a different symbol for the configuration check.');
        }
        $permission = BitgetManualCoinPermissionLeverageGuard::diagnose($permissions, $config, $leverage)['futures_order_permission'];
        $report = Report::make(
            match ($config['marginMode'] ?? null) { 'isolated' => 'Isolated', 'crossed' => 'Cross', default => null },
            match ($config['posMode'] ?? null) { 'one_way_mode' => 'One-way', 'hedge_mode' => 'Hedge', default => null },
            ['long' => $config['isolatedLongLever'] ?? null, 'short' => $config['isolatedShortLever'] ?? null], $leverage,
            [
                'Futures trading permission' => match ($permission) { 'PRESENT' => true, 'MISSING' => false, default => null },
                'Single-asset mode' => match ($config['assetMode'] ?? null) { 'single' => true, 'union' => false, default => null },
                'USDT margin coin' => is_string($config['marginCoin'] ?? null) && $config['marginCoin'] !== '' ? $config['marginCoin'] === 'USDT' : null,
            ],
        );
        if ($report['status'] === 'Match') {
            self::assertConfigurationEvidence($permissions, $config, $leverage);
        }
        return $report;
    }

    public function certify(ExchangeApiKey $account, BotManualCoinExecutionAttempt $attempt, array $permittedPending = []): array
    {
        $started = now()->getTimestampMs();
        $permissions = $this->get($account, '/api/v2/spot/account/info');
        $configuration = $this->accountConfiguration($account, $attempt->symbol);
        $leverage = (string) $attempt->intent->leverage;
        // Fail closed on each Classic API permission/leverage requirement separately.
        self::assertConfigurationEvidence($permissions, $configuration, $leverage);
        $market = $this->one($this->get($account, '/api/v2/mix/market/contracts', ['productType' => self::PRODUCT, 'symbol' => $attempt->symbol], false), $attempt->symbol);
        if (($market['quoteCoin'] ?? null) !== 'USDT' || ($market['symbolStatus'] ?? null) !== 'normal'
            || ($market['symbolType'] ?? null) !== 'perpetual' || !in_array('USDT', $market['supportMarginCoins'] ?? [], true)
            || (int) ($market['maxLever'] ?? 0) < (int) $attempt->intent->leverage) {
            throw new DomainException('Bitget active USDT perpetual instrument or leverage capability is unverified.');
        }
        $ticker = $this->one($this->get($account, '/api/v2/mix/market/ticker', ['productType' => self::PRODUCT, 'symbol' => $attempt->symbol], false), $attempt->symbol);
        $price = Decimal::value($ticker['lastPr'] ?? null, false, true);
        $exposure = $this->exposure($account, $attempt->symbol);
        $pending = $this->get($account, '/api/v2/mix/order/orders-pending', ['productType' => self::PRODUCT, 'symbol' => $attempt->symbol]);
        if (($pending['entrustedList'] ?? null) !== []) { throw new DomainException('Existing Bitget orders must be reconciled before trading.'); }
        foreach (['normal_plan', 'profit_loss'] as $planType) {
            $plans = $this->get($account, '/api/v2/mix/order/orders-plan-pending', ['productType' => self::PRODUCT,
                'symbol' => $attempt->symbol, 'planType' => $planType]);
            if (!is_array($plans['entrustedList'] ?? null) || count($plans['entrustedList']) >= 100) { throw new DomainException('Bitget pending protection snapshot is incomplete.'); }
            foreach ($plans['entrustedList'] as $order) {
                $id = Read::identity($order['orderId'] ?? null);
                if ($planType !== 'profit_loss' || ($permittedPending[$id] ?? null) !== ($order['clientOid'] ?? null)
                    || strtoupper((string) ($order['symbol'] ?? '')) !== $attempt->symbol
                    || !in_array($order['planType'] ?? null, ['profit_plan', 'loss_plan'], true)) {
                    throw new DomainException('Existing unowned Bitget trigger/protective orders require reconciliation.');
                }
            }
        }
        $maximum = Decimal::value($market['maxMarketOrderQty'] ?? null, false, true);
        return [
            'base_url' => Read::HOSTS[self::DRIVER], 'signed_quantity' => $exposure, 'reference_price' => $price,
            'available_usdt' => Decimal::value($configuration['isolatedMaxAvailable'] ?? null),
            // The market-order cap is conservative for accumulated exposure as well.
            'max_notional' => bcmul($maximum, $price, 8), 'certified_at_ms' => $started,
            'reference_mark_price' => $ticker['markPrice'] ?? null,
            'tick_size' => isset($market['pricePlace'], $market['priceEndStep'])
                ? bcmul((string) $market['priceEndStep'], bcpow('10', '-' . (int) $market['pricePlace'], 8), 8) : null,
            'market' => ['symbol' => $attempt->symbol, 'status' => 'TRADING', 'quoteAsset' => 'USDT', 'contractType' => 'PERPETUAL',
                'filters' => [['filterType' => 'MARKET_LOT_SIZE', 'stepSize' => $market['sizeMultiplier'] ?? '',
                    'minQty' => $market['minTradeNum'] ?? '', 'maxQty' => $maximum],
                    ['filterType' => 'MIN_NOTIONAL', 'notional' => $market['minTradeUSDT'] ?? '']]],
        ];
    }

    public function evidence(ExchangeApiKey $account, BotManualCoinExecutionAttempt $attempt): array
    {
        $binding = $this->protection($attempt);
        $plan = $binding ? $this->plan($account, $attempt, $binding) : null;
        $child = null;
        if ($plan) {
            $child = $plan['executeOrderId'] ?? '';
            if ($child === '') {
                $state = match ($plan['planStatus'] ?? null) {
                    'live', 'not_trigger' => 'NEW', 'cancelled' => 'CANCELED', 'fail_execute' => 'REJECTED',
                    default => throw new DomainException('Bitget protection lacks its authenticated execution-order identity.'),
                };
                return ['order_id' => Read::identity($plan['orderId']), 'status' => $state,
                    'requested_quantity' => Decimal::value($plan['size'], false, true), 'filled_quantity' => '0.00000000',
                    'signed_quantity' => $this->exposure($account, $attempt->symbol), 'fills' => [], 'observed_at_ms' => now()->getTimestampMs()];
            }
            $child = Read::identity($child);
        }
        $order = $this->order($account, $attempt, $child);
        $id = Read::identity($order['orderId'] ?? null);
        $status = match ($order['state'] ?? null) {
            'live' => 'NEW', 'partially_filled' => 'PARTIALLY_FILLED', 'filled' => 'FILLED', 'canceled' => 'CANCELED',
            default => throw new DomainException('Unrecognized Bitget order state.'),
        };
        $fills = [];
        foreach ($this->pages($account, '/api/v2/mix/order/fills', ['productType' => self::PRODUCT,
            'symbol' => $attempt->symbol, 'orderId' => $id, 'limit' => 100], 'fillList') as $row) {
            if (strtoupper((string) ($row['symbol'] ?? '')) !== $attempt->symbol
                || ($row['orderId'] ?? null) !== $id || ($row['side'] ?? null) !== $attempt->order_side
                || ($row['posMode'] ?? null) !== 'one_way_mode' || !is_array($row['feeDetail'] ?? null)
                || $row['feeDetail'] === []) {
                throw new DomainException('Bitget fill identity, one-way mode or fee evidence is missing.');
            }
            $fee = '0';
            foreach ($row['feeDetail'] as $part) {
                if (($part['feeCoin'] ?? null) !== 'USDT' || ($part['deduction'] ?? null) !== 'no') {
                    throw new DomainException('Bitget coupon/non-USDT fees require explicit conversion and cannot be assumed to be USDT.');
                }
                // Bitget native negative fees are debits; the ledger stores expense-positive fees.
                $fee = bcsub($fee, Decimal::value($part['totalFee'] ?? null, true), 8);
            }
            $time = Read::timestamp($row['cTime'] ?? null);
            if ($time < Read::timestamp($order['cTime'] ?? null) || $time > Read::timestamp($order['uTime'] ?? null)
                || $time > now()->getTimestampMs() + 5000) { throw new DomainException('Bitget fill timestamp is outside its native order.'); }
            $tradeId = Read::identity($row['tradeId'] ?? null);
            $fill = ['trade_id' => $tradeId, 'order_id' => $id,
                'quantity' => Decimal::value($row['baseVolume'] ?? null, false, true),
                'price' => Decimal::value($row['price'] ?? null, false, true), 'fee_usdt' => $fee,
                'realized_pnl_usdt' => Decimal::value($row['profit'] ?? null, true), 'time_ms' => $time];
            if (isset($fills[$tradeId]) && $fills[$tradeId] !== $fill) { throw new DomainException('Conflicting Bitget fill event.'); }
            $fills[$tradeId] = $fill;
        }
        usort($fills, fn ($a, $b) => $a['time_ms'] <=> $b['time_ms'] ?: strcmp($a['trade_id'], $b['trade_id']));
        if ($this->order($account, $attempt, $child) !== $order) { throw new DomainException('Bitget order changed during fill retrieval.'); }
        if ($plan) {
            if ($this->plan($account, $attempt, $binding) !== $plan) { throw new DomainException('Bitget protective execution linkage changed.'); }
            foreach ($fills as &$fill) { $fill['native_execution_order_id'] = $fill['order_id']; $fill['order_id'] = Read::identity($plan['orderId']); }
            unset($fill);
        }
        return ['order_id' => $plan ? Read::identity($plan['orderId']) : $id, 'status' => $status,
            'native_execution_order_id' => $plan ? $id : null, 'requested_quantity' => Decimal::value($order['size'] ?? null, false, true),
            'filled_quantity' => Decimal::value($order['baseVolume'] ?? null),
            'signed_quantity' => $this->exposure($account, $attempt->symbol), 'fills' => array_values($fills),
            'observed_at_ms' => now()->getTimestampMs()];
    }

    public function funding(ExchangeApiKey $account, string $symbol, int $startMs, int $endMs): array
    {
        if ($startMs < 1 || $endMs < $startMs || $endMs - $startMs > 7 * 86400000) { throw new DomainException('A bounded Bitget settlement period is required.'); }
        $events = [];
        foreach ($this->pages($account, '/api/v2/mix/account/bill', ['productType' => self::PRODUCT,
            'businessType' => 'contract_settle_fee', 'startTime' => $startMs, 'endTime' => $endMs, 'limit' => 100], 'bills') as $row) {
            if (strtoupper((string) ($row['symbol'] ?? '')) !== $symbol) { continue; }
            $time = Read::timestamp($row['cTime'] ?? null);
            if (($row['businessType'] ?? null) !== 'contract_settle_fee' || ($row['coin'] ?? null) !== 'USDT'
                || $time < $startMs || $time > $endMs || bccomp(Decimal::value($row['fee'] ?? null, true), '0', 8) !== 0) {
                throw new DomainException('Bitget funding currency, type, period or extra fee is inconsistent.');
            }
            $id = Read::identity($row['billId'] ?? null);
            $event = ['id' => $id, 'time_ms' => $time, 'amount_usdt' => Decimal::value($row['amount'] ?? null, true)];
            if (isset($events[$id]) && $events[$id] !== $event) { throw new DomainException('Conflicting Bitget funding event.'); }
            $events[$id] = $event;
        }
        return array_values($events);
    }

    private function configuration(ExchangeApiKey $account, string $symbol): array
    {
        $data = $this->accountConfiguration($account, $symbol);
        // Keep strict classic USDT-M DEMO certification; report only the failed field,
        // never raw exchange account data or credentials.
        BitgetManualCoinAccountModeGuard::assertCertified($data);
        return $data;
    }

    public static function assertConfigurationEvidence(array $permissions, array $configuration, string $leverage): void
    {
        BitgetManualCoinAccountModeGuard::assertCertified($configuration);
        BitgetManualCoinPermissionLeverageGuard::assertCertified($permissions, $configuration, $leverage);
    }

    private function accountConfiguration(ExchangeApiKey $account, string $symbol): array
    {
        return $this->get($account, '/api/v2/mix/account/account', ['productType' => self::PRODUCT, 'symbol' => $symbol, 'marginCoin' => 'USDT']);
    }

    private function exposure(ExchangeApiKey $account, string $symbol): string
    {
        $this->configuration($account, $symbol);
        $rows = $this->get($account, '/api/v2/mix/position/single-position', ['productType' => self::PRODUCT, 'symbol' => $symbol, 'marginCoin' => 'USDT']);
        if ($rows === []) { return '0.00000000'; } // Successful non-paginated native query with no positions.
        $row = $this->one($rows, $symbol);
        if (($row['marginCoin'] ?? null) !== 'USDT' || ($row['marginMode'] ?? null) !== 'isolated' || ($row['posMode'] ?? null) !== 'one_way_mode') {
            throw new DomainException('Bitget exact one-way position exposure is unverified.');
        }
        $qty = Decimal::value($row['total'] ?? null);
        return match ($row['holdSide'] ?? null) { 'long' => $qty, 'short' => bcsub('0', $qty, 8), default => throw new DomainException('Bitget position direction is missing.') };
    }

    private function order(ExchangeApiKey $account, BotManualCoinExecutionAttempt $attempt, ?string $child = null): array
    {
        $row = $this->get($account, '/api/v2/mix/order/detail', ['productType' => self::PRODUCT, 'symbol' => $attempt->symbol]
            + ($child ? ['orderId' => $child] : ['clientOid' => $attempt->client_order_id]));
        if (strtoupper((string) ($row['symbol'] ?? '')) !== $attempt->symbol || (!$child && ($row['clientOid'] ?? null) !== $attempt->client_order_id)
            || ($child && ($row['orderId'] ?? null) !== $child)
            || ($row['side'] ?? null) !== $attempt->order_side || ($row['orderType'] ?? null) !== 'market'
            || ($row['posMode'] ?? null) !== 'one_way_mode'
            || !in_array($row['posSide'] ?? null, ['net', $attempt->position_type], true)
            || strtoupper((string) ($row['marginCoin'] ?? '')) !== 'USDT'
            || ($row['marginMode'] ?? null) !== 'isolated'
            || strtoupper((string) ($row['reduceOnly'] ?? '')) !== ($attempt->reduce_only ? 'YES' : 'NO')) {
            throw new DomainException('Bitget authenticated native order scope or reduction semantics mismatch.');
        }
        return $row;
    }

    public function protectionDraft(BotManualCoinExecutionAttempt $attempt, string $quantity, string $kind, string $trigger): array
    {
        if (!$attempt->reduce_only || !in_array($kind, ['sl', 'tp'], true)) { throw new DomainException('Only a native reducing TPSL order may protect this position.'); }
        $body = ['marginCoin' => 'USDT', 'productType' => self::PRODUCT, 'symbol' => $attempt->symbol,
            'planType' => $kind === 'sl' ? 'loss_plan' : 'profit_plan', 'triggerPrice' => Decimal::value($trigger, false, true),
            'triggerType' => 'mark_price', 'executePrice' => '0', 'holdSide' => $attempt->position_type === 'long' ? 'buy' : 'sell',
            'size' => Decimal::value($quantity, false, true), 'clientOid' => $attempt->client_order_id];
        return $this->draft($body, 'protection', '/api/v2/mix/order/place-tpsl-order');
    }

    public function cancellationDraft(BotManualCoinExecutionAttempt $attempt, string $nativeOrderId): array
    {
        $binding = $this->protection($attempt);
        if (!$binding) { throw new DomainException('Original protective position binding is required.'); }
        if ($binding->execution_order_id !== null) {
            return $this->draft(['symbol' => $attempt->symbol, 'productType' => self::PRODUCT, 'marginCoin' => 'USDT',
                'orderId' => Read::identity($binding->execution_order_id)], 'cancel_protection_child', '/api/v2/mix/order/cancel-order');
        }
        return $this->draft(['orderIdList' => [['orderId' => Read::identity($nativeOrderId), 'clientOid' => $attempt->client_order_id]],
            'symbol' => $attempt->symbol, 'productType' => self::PRODUCT, 'marginCoin' => 'USDT',
            'planType' => $binding->kind === 'sl' ? 'loss_plan' : 'profit_plan'], 'cancel_protection', '/api/v2/mix/order/cancel-plan-order');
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

    private function plan(ExchangeApiKey $account, BotManualCoinExecutionAttempt $attempt, \App\Models\BotManualCoinProtectionOrder $binding): array
    {
        $params = ['planType' => 'profit_loss', 'productType' => self::PRODUCT, 'symbol' => $attempt->symbol,
            'clientOid' => $attempt->client_order_id, 'limit' => 100];
        $rows = $this->pages($account, '/api/v2/mix/order/orders-plan-pending', $params, 'entrustedList');
        if ($rows === []) { $rows = $this->pages($account, '/api/v2/mix/order/orders-plan-history', $params, 'entrustedList'); }
        if (count($rows) !== 1) { throw new DomainException('Bitget protective evidence is missing or ambiguous.'); }
        $row = $rows[0];
        if (($row['clientOid'] ?? null) !== $attempt->client_order_id || strtoupper((string) ($row['symbol'] ?? '')) !== $attempt->symbol
            || ($row['planType'] ?? null) !== ($binding->kind === 'sl' ? 'loss_plan' : 'profit_plan')
            || ($row['side'] ?? null) !== $attempt->order_side || ($row['posMode'] ?? null) !== 'one_way_mode'
            || ($row['marginMode'] ?? null) !== 'isolated' || strtoupper((string) ($row['marginCoin'] ?? '')) !== 'USDT'
            || ($row['orderType'] ?? null) !== 'market' || ($row['triggerType'] ?? null) !== 'mark_price'
            || bccomp(Decimal::value($row['triggerPrice'] ?? null, false, true), (string) $binding->trigger_price, 8) !== 0) {
            throw new DomainException('Bitget per-position native TPSL identity or trigger semantics mismatch.');
        }
        Read::identity($row['orderId'] ?? null);
        return $row;
    }

    private function one(array $rows, string $symbol): array
    {
        if (!array_is_list($rows) || count($rows) !== 1 || strtoupper((string) ($rows[0]['symbol'] ?? '')) !== $symbol) {
            throw new DomainException('Bitget instrument/position response is missing or ambiguous.');
        }
        return $rows[0];
    }

    private function pages(ExchangeApiKey $account, string $path, array $params, string $field): array
    {
        $all = []; $seen = [];
        for ($page = 0; $page < 10; $page++) {
            $data = $this->get($account, $path, $params); $rows = $data[$field] ?? null;
            if (!is_array($rows) || !array_is_list($rows) || count($rows) > 100) { throw new DomainException('Invalid Bitget evidence page.'); }
            $all = array_merge($all, $rows);
            if (count($rows) < 100) { return $all; }
            $cursor = Read::identity($data['endId'] ?? null);
            if (isset($seen[$cursor])) { throw new DomainException('Repeated Bitget evidence cursor.'); }
            $seen[$cursor] = true; $params['idLessThan'] = $cursor;
        }
        throw new DomainException('Bitget evidence pagination incomplete.');
    }

    private function get(ExchangeApiKey $account, string $path, array $params = [], bool $signed = true): array
    {
        return $this->http->get($account, self::DRIVER, $path, $params, $signed);
    }
}
