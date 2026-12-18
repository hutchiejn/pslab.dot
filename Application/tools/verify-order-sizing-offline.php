<?php
/**
 * Offline Phase 1 smoke test. Does not bootstrap Laravel, read .env,
 * connect to a database or send an exchange order.
 * Usage: php tools/verify-order-sizing-offline.php
 */
namespace App\Models {
    class Bot
    {
        public string $symbol;
        public float $order_size;
        public int $leverage;
        public function __construct(array $values)
        {
            $this->symbol = $values['symbol'];
            $this->order_size = $values['order_size'];
            $this->leverage = $values['leverage'];
        }
    }
    class ExchangeApiKey {}
}
namespace App\Services\Exchanges {
    class ExchangeCapabilityService
    {
        public function isSpotBot(\App\Models\Bot $bot): bool { return false; }
    }
    class ExchangeLabelService
    {
        public function exchangeLabel(mixed $bot): string { return 'Test Exchange'; }
    }
}
namespace {
    class MinimalCollection
    {
        public function __construct(private array $items) {}
        public function firstWhere(string $key, mixed $value): mixed
        {
            foreach ($this->items as $item) {
                if (($item[$key] ?? null) === $value) return $item;
            }
            return null;
        }
    }
    function collect(array $rows): MinimalCollection { return new MinimalCollection($rows); }

    require __DIR__ . '/../app/Services/Exchanges/ExchangeOrderRulesService.php';
    require __DIR__ . '/../app/Services/TradingBots/BotOrderSizingSnapshotService.php';

    $rules = new \App\Services\Exchanges\ExchangeOrderRulesService(
        new \App\Services\Exchanges\ExchangeCapabilityService(),
        new \App\Services\Exchanges\ExchangeLabelService()
    );
    $snapshot = new \App\Services\TradingBots\BotOrderSizingSnapshotService();
    $passed = 0;
    $assert = static function (bool $condition, string $message) use (&$passed): void {
        if (!$condition) throw new \RuntimeException('FAIL: ' . $message);
        $passed++;
    };
    $info = ['filters' => [[
        'filterType' => 'MARKET_LOT_SIZE', 'stepSize' => '1',
        'minQty' => '1', 'maxQty' => '100000',
    ]]];
    $bot = new \App\Models\Bot(['symbol' => 'AGTUSDT', 'order_size' => 150, 'leverage' => 10]);
    $qty = $rules->calculateOpenQuantity($bot, '0.02462', $info);
    $assert($qty === '6092', '15 USDT initial margin at 10x means ~150 USDT notional');
    $assert($rules->quantityValidationMessage($bot, '0.02462', $info, (float) $qty) === null,
        'valid executable amount');

    $bot->order_size = 0;
    $assert($rules->calculateOpenQuantity($bot, '0.02462', $info) === '0',
        'invalid size must not silently become 10 USDT');

    $bot->order_size = 5;
    $minInfo = ['filters' => [
        ['filterType' => 'MARKET_LOT_SIZE', 'stepSize' => '1', 'minQty' => '1', 'maxQty' => '100000'],
        ['filterType' => 'MIN_NOTIONAL', 'minNotional' => '5'],
    ]];
    $error = $rules->quantityValidationMessage($bot, '3', $minInfo,
        (float) $rules->calculateOpenQuantity($bot, '3', $minInfo));
    $assert(is_string($error) && str_contains($error, '3 USDT'),
        'rounded executable notional must pass exchange minimum');

    $fill = $snapshot->fromFill(['requested_notional' => 15, 'leverage' => 10], [
        'amount' => 609 * 0.02462, 'price_entry' => 0.02462, 'contracts' => 609,
    ]);
    $assert(abs($fill['executed_initial_margin_estimate'] - 1.499358) < 0.0000001,
        'AGT screenshot margin estimate');
    $assert($fill['requested_initial_margin'] === 1.5,
        'requested initial margin from notional and leverage');
    $assert($fill['is_exchange_margin_proof'] === false,
        'estimate not misrepresented as exchange proof');

    echo "PASS: {$passed} isolated sizing smoke checks. No database or exchange accessed.\n";
}
