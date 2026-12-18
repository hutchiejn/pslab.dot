<?php

namespace Tests\Unit\TradingBots;

use App\Models\Bot;
use App\Models\BotPosition;
use App\Models\Exchange;
use App\Models\ExchangeApiKey;
use App\Services\Exchanges\Binance\BinanceFuturesDriver;
use App\Services\Exchanges\Binance\BinanceSpotDriver;
use App\Services\Exchanges\Bitget\BitgetFuturesDriver;
use App\Services\Exchanges\Bitget\BitgetSpotDriver;
use App\Services\Exchanges\Bybit\BybitFuturesDriver;
use App\Services\Exchanges\Bybit\BybitSpotDriver;
use App\Services\Exchanges\Contracts\ExchangeAdapter;
use App\Services\Exchanges\ExchangeManager;
use App\Services\Exchanges\ExchangeRegistry;
use App\Services\Exchanges\ExchangeSettingsService;
use App\Services\Exchanges\Kucoin\KucoinFuturesDriver;
use App\Services\Exchanges\Kucoin\KucoinSpotDriver;
use App\Services\Exchanges\Okx\OkxFuturesDriver;
use App\Services\Exchanges\Okx\OkxSpotDriver;
use App\Services\Exchanges\Support\NormalizedExchangeData;
use App\Services\TradingBots\BotCopyTradeExecutionService;
use App\Services\TradingBots\BotOrderExecutionService;
use App\Services\TradingBots\BotSettingsService;
use App\Services\TradingBots\BotSlTpService;
use Mockery;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

class RegisteredExchangeScaleInMatrixTest extends TestCase
{
    use UsesMinimalTradingBotSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootMinimalTradingBotSchema();
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('futuresDriverProvider')]
    public function test_registered_futures_long_scale_in_uses_same_direction_non_reduce_only_order(
        string $driverKey,
        string $vendor
    ): void {
        [$bot, $position, $adapter, $service] = $this->buildScaleInScenario(
            $driverKey,
            $vendor,
            'futures',
            'long'
        );

        $result = $service->executeManualScaleIn($bot, 'matrix-' . $driverKey . '-long', 10);

        $this->assertSame('success', $result['status'], $driverKey);
        $this->assertCount(1, $adapter->orders, $driverKey);
        $this->assertSame('BUY', $adapter->orders[0]['side'], $driverKey);
        $this->assertFalse((bool) $adapter->orders[0]['reduce_only'], $driverKey);
        $this->assertFalse($adapter->orders[0]['configure_position'], $driverKey);
        $this->assertSame(0, $adapter->leverageChanges, $driverKey);
        $this->assertEqualsWithDelta(1.0, (float) $adapter->orders[0]['quantity'], 0.00000001, $driverKey);
        $this->assertEqualsWithDelta(11.0, (float) $position->fresh()->contracts, 0.00000001, $driverKey);
        $this->assertEqualsWithDelta(100.90909091, (float) $position->fresh()->price_entry, 0.00000001, $driverKey);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('futuresDriverProvider')]
    public function test_registered_futures_short_scale_in_uses_same_direction_non_reduce_only_order(
        string $driverKey,
        string $vendor
    ): void {
        [$bot, $position, $adapter, $service] = $this->buildScaleInScenario(
            $driverKey,
            $vendor,
            'futures',
            'short'
        );

        $result = $service->executeManualScaleIn($bot, 'matrix-' . $driverKey . '-short', 10);

        $this->assertSame('success', $result['status'], $driverKey);
        $this->assertCount(1, $adapter->orders, $driverKey);
        $this->assertSame('SELL', $adapter->orders[0]['side'], $driverKey);
        $this->assertFalse((bool) $adapter->orders[0]['reduce_only'], $driverKey);
        $this->assertFalse($adapter->orders[0]['configure_position'], $driverKey);
        $this->assertSame(0, $adapter->leverageChanges, $driverKey);
        $this->assertEqualsWithDelta(1.0, (float) $adapter->orders[0]['quantity'], 0.00000001, $driverKey);
        $this->assertEqualsWithDelta(11.0, (float) $position->fresh()->contracts, 0.00000001, $driverKey);
        $this->assertEqualsWithDelta(99.09090909, (float) $position->fresh()->price_entry, 0.00000001, $driverKey);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('spotDriverProvider')]
    public function test_registered_spot_scale_in_buys_percentage_of_local_position_investment(
        string $driverKey,
        string $vendor
    ): void {
        [$bot, $position, $adapter, $service] = $this->buildScaleInScenario(
            $driverKey,
            $vendor,
            'spot',
            'long'
        );

        $result = $service->executeManualScaleIn($bot, 'matrix-' . $driverKey . '-spot', 10);

        $this->assertSame('success', $result['status'], $driverKey);
        $this->assertCount(1, $adapter->orders, $driverKey);
        $this->assertSame('BUY', $adapter->orders[0]['side'], $driverKey);
        $this->assertFalse((bool) $adapter->orders[0]['reduce_only'], $driverKey);
        $this->assertFalse($adapter->orders[0]['configure_position'], $driverKey);
        $this->assertSame(0, $adapter->leverageChanges, $driverKey);
        $this->assertSame(1, (int) $adapter->orders[0]['leverage'], $driverKey);
        $this->assertNull($adapter->orders[0]['margin_mode'], $driverKey);
        $this->assertEqualsWithDelta(0.1, (float) $adapter->orders[0]['quantity'], 0.00000001, $driverKey);
        $this->assertEqualsWithDelta(1.1, (float) $position->fresh()->contracts, 0.00000001, $driverKey);
        $this->assertEqualsWithDelta(100.90909091, (float) $position->fresh()->price_entry, 0.00000001, $driverKey);
        $this->assertEqualsWithDelta(11.0, (float) data_get($position->fresh()->opening_data, 'scale_in_investment_total'), 0.00000001, $driverKey);
        $this->assertEqualsWithDelta(11.0, (float) data_get(\App\Models\BotScaleInExecution::query()->sole()->request_payload, 'applied_amount'), 0.00000001, $driverKey);
    }

    public function test_spot_scale_in_uses_a_filled_submission_when_the_immediate_order_lookup_is_stale(): void
    {
        [$bot, $position, $adapter, $service] = $this->buildScaleInScenario(
            Exchange::DRIVER_BINANCE_SPOT,
            Exchange::VENDOR_BINANCE,
            'spot',
            'long',
            queryOrderStatus: 'NEW'
        );

        $result = $service->executeManualScaleIn($bot, 'matrix-binance-spot-stale-query', 10);

        $this->assertSame('success', $result['status']);
        $this->assertCount(1, $adapter->orders);
        $this->assertSame('filled', \App\Models\BotScaleInExecution::query()->sole()->status);
        $this->assertEqualsWithDelta(1.1, (float) $position->fresh()->contracts, 0.00000001);
    }

    public function test_spot_terminal_partial_fill_updates_only_actual_quantity_and_investment(): void
    {
        [$bot, $position, $adapter, $service] = $this->buildScaleInScenario(
            Exchange::DRIVER_BINANCE_SPOT,
            Exchange::VENDOR_BINANCE,
            'spot',
            'long',
            0.05,
            110.0,
            'PARTIALLY_FILLED_CANCELED'
        );

        $result = $service->executeManualScaleIn($bot, 'matrix-binance-spot-partial', 10);
        $execution = \App\Models\BotScaleInExecution::query()->sole();

        $this->assertSame('success', $result['status']);
        $this->assertEqualsWithDelta(1.05, (float) $position->fresh()->contracts, 0.00000001);
        $this->assertEqualsWithDelta(100.47619048, (float) $position->fresh()->price_entry, 0.00000001);
        $this->assertEqualsWithDelta(5.5, (float) data_get($position->fresh()->opening_data, 'scale_in_investment_total'), 0.00000001);
        $this->assertEqualsWithDelta(5.5, (float) data_get($execution->request_payload, 'applied_amount'), 0.00000001);
        $this->assertSame('0.050000000000', $execution->filled_quantity);
        $this->assertSame('10.00000000', $execution->requested_margin);
        $this->assertSame('filled', $execution->status);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('spotDriverProvider')]
    public function test_registered_spot_scale_in_deducts_base_asset_fee_for_every_driver(
        string $driverKey,
        string $vendor
    ): void {
        [$bot, $position, $adapter, $service] = $this->buildScaleInScenario(
            $driverKey,
            $vendor,
            'spot',
            'long',
            fees: [['asset' => 'BTC', 'amount' => 0.001]]
        );

        $result = $service->executeManualScaleIn($bot, 'matrix-fee-' . $driverKey, 10);
        $execution = \App\Models\BotScaleInExecution::query()->sole();

        $this->assertSame('success', $result['status'], $driverKey);
        $this->assertEqualsWithDelta(1.099, (float) $position->fresh()->contracts, 0.000000001, $driverKey);
        $this->assertEqualsWithDelta(101.0009099181, (float) $position->fresh()->price_entry, 0.00000001, $driverKey);
        $this->assertSame('0.100000000000', $execution->filled_quantity, $driverKey);
        $this->assertEqualsWithDelta(0.099, (float) data_get($position->fresh()->opening_data, 'scale_ins.0.contracts_added'), 0.000000001, $driverKey);
        $this->assertEqualsWithDelta(0.001, (float) data_get($execution->request_payload, 'spot_accounting.base_fee'), 0.000000001, $driverKey);
    }

    public function test_spot_partial_fill_with_base_fee_uses_net_quantity_and_actual_quote_cost(): void
    {
        [$bot, $position, $adapter, $service] = $this->buildScaleInScenario(
            Exchange::DRIVER_BINANCE_SPOT,
            Exchange::VENDOR_BINANCE,
            'spot',
            'long',
            0.05,
            110.0,
            'PARTIALLY_FILLED_CANCELED',
            [['asset' => 'BTC', 'amount' => 0.0005]]
        );

        $result = $service->executeManualScaleIn($bot, 'matrix-binance-spot-partial-fee', 10);

        $this->assertSame('success', $result['status']);
        $this->assertEqualsWithDelta(1.0495, (float) $position->fresh()->contracts, 0.000000001);
        $this->assertEqualsWithDelta(100.5240590758, (float) $position->fresh()->price_entry, 0.00000001);
        $this->assertEqualsWithDelta(5.5, (float) data_get($position->fresh()->opening_data, 'scale_in_investment_total'), 0.00000001);
    }

    public function test_scheduled_bitget_spot_reconciliation_finalizes_without_submitting_a_duplicate_order(): void
    {
        [$bot, $position, $adapter, $service] = $this->buildScaleInScenario(
            Exchange::DRIVER_BITGET_SPOT,
            Exchange::VENDOR_BITGET,
            'spot',
            'long',
            fillLookupFailures: 1
        );

        $first = $service->executeManualScaleIn($bot, 'matrix-reconcile-same-id', 10);
        $execution = \App\Models\BotScaleInExecution::query()->sole();
        $resolved = $service->reconcilePendingScaleIn($execution->id);

        $this->assertSame('pending', $first['status']);
        $this->assertTrue($resolved);
        $this->assertSame('filled', $execution->fresh()->status);
        $this->assertCount(1, $adapter->orders);
        $this->assertEqualsWithDelta(1.1, (float) $position->fresh()->contracts, 0.00000001);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('allDriverRecoveryProvider')]
    public function test_registered_driver_reconciles_existing_unresolved_scale_in_without_duplicate_order(
        string $driverKey,
        string $vendor,
        string $marketType,
        string $executionStatus
    ): void {
        [$bot, $position, $adapter, $service] = $this->buildScaleInScenario(
            $driverKey,
            $vendor,
            $marketType,
            'long'
        );
        $isSpot = $marketType === Exchange::MARKET_TYPE_SPOT;
        $requestedQuantity = $isSpot ? 0.1 : 1.0;
        $clientOrderId = 'pslsi-recovery-' . substr(hash('sha256', $driverKey . ':' . $executionStatus), 0, 20);
        $adapter->orders[] = [
            'symbol' => 'BTCUSDT',
            'side' => 'BUY',
            'quantity' => (string) $requestedQuantity,
            'reduce_only' => false,
            'client_order_id' => $clientOrderId,
        ];

        $execution = \App\Models\BotScaleInExecution::query()->create([
            'bot_id' => $bot->id,
            'bot_position_id' => $position->id,
            'execution_key' => 'scale:matrix-recovery-' . hash('sha256', $driverKey . ':' . $executionStatus),
            'client_order_id' => $clientOrderId,
            'exchange_order_id' => 'matrix-order-1',
            'source' => BotPosition::CLOSE_SOURCE_MANUAL_UI,
            'position_type' => 'long',
            'status' => $executionStatus,
            'requested_margin' => 10,
            'requested_quantity' => $requestedQuantity,
            'contracts_before' => $isSpot ? 1.0 : 10.0,
            'entry_price_before' => 100.0,
            'submitted_at' => now()->subMinute(),
            'request_payload' => [
                'market_type' => $marketType,
                'side' => 'BUY',
                'quantity' => $requestedQuantity,
                'leverage' => $isSpot ? 1 : 10,
                'margin_mode' => $isSpot ? null : Bot::MARGIN_MODE_ISOLATED,
                'mode' => 'percentage',
                'configured_value' => 10,
                'activity_source' => 'manual',
                'allocated_margin_after' => 110,
                'scale_in_position_ratio' => 0.1,
            ],
        ]);

        $resolved = $service->reconcilePendingScaleIn($execution->id);

        $this->assertTrue($resolved, $driverKey . ' ' . $executionStatus);
        $this->assertSame('filled', $execution->fresh()->status, $driverKey . ' ' . $executionStatus);
        $this->assertCount(1, $adapter->orders, $driverKey . ' ' . $executionStatus);
        $this->assertSame([$clientOrderId], $adapter->queryClientOrderIds, $driverKey . ' ' . $executionStatus);
        if ($isSpot) {
            $this->assertSame([$clientOrderId], $adapter->fillLookupClientOrderIds, $driverKey . ' ' . $executionStatus);
        }
        $this->assertFalse($service->hasDegradedScaleInProtection($bot->fresh(), $position->fresh()));
    }

    public function test_consecutive_spot_scale_ins_apply_each_fill_fee_once(): void
    {
        [$bot, $position, $adapter, $service] = $this->buildScaleInScenario(
            Exchange::DRIVER_BINANCE_SPOT,
            Exchange::VENDOR_BINANCE,
            'spot',
            'long',
            fees: [['asset' => 'BTC', 'amount' => 0.001]]
        );

        $first = $service->executeManualScaleIn($bot, 'matrix-consecutive-1', 10);
        $second = $service->executeManualScaleIn($bot->fresh(), 'matrix-consecutive-2', 10);

        $this->assertSame('success', $first['status']);
        $this->assertSame('success', $second['status']);
        $this->assertCount(2, $adapter->orders);
        $this->assertEqualsWithDelta(1.198, (float) $position->fresh()->contracts, 0.000000001);
        $this->assertEqualsWithDelta(122.0, (float) $position->fresh()->contracts * (float) $position->fresh()->price_entry, 0.0000001);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('spotDriverProvider')]
    public function test_registered_spot_short_scale_in_is_rejected_without_margin_short_capability(
        string $driverKey,
        string $vendor
    ): void {
        [$bot, $position, $adapter, $service] = $this->buildScaleInScenario(
            $driverKey,
            $vendor,
            'spot',
            'short'
        );

        $result = $service->executeManualScaleIn($bot, 'matrix-' . $driverKey . '-spot-short', 10);

        $this->assertSame('ignored', $result['status'], $driverKey);
        $this->assertStringContainsString('long holdings only', $result['message'], $driverKey);
        $this->assertSame([], $adapter->orders, $driverKey);
        $this->assertSame(0, $adapter->leverageChanges, $driverKey);
        $this->assertSame('1.00000000', $position->fresh()->contracts, $driverKey);
    }

    public static function futuresDriverProvider(): array
    {
        return [
            'Binance Futures' => [Exchange::DRIVER_BINANCE_FUTURES, Exchange::VENDOR_BINANCE],
            'Bybit Futures' => [Exchange::DRIVER_BYBIT_FUTURES, Exchange::VENDOR_BYBIT],
            'Bitget Futures' => [Exchange::DRIVER_BITGET_FUTURES, Exchange::VENDOR_BITGET],
            'KuCoin Futures' => [Exchange::DRIVER_KUCOIN_FUTURES, Exchange::VENDOR_KUCOIN],
            'OKX Futures' => [Exchange::DRIVER_OKX_FUTURES, Exchange::VENDOR_OKX],
        ];
    }

    public static function allDriverRecoveryProvider(): array
    {
        $drivers = [
            'Binance Spot' => [Exchange::DRIVER_BINANCE_SPOT, Exchange::VENDOR_BINANCE, Exchange::MARKET_TYPE_SPOT],
            'Bybit Spot' => [Exchange::DRIVER_BYBIT_SPOT, Exchange::VENDOR_BYBIT, Exchange::MARKET_TYPE_SPOT],
            'Bitget Spot' => [Exchange::DRIVER_BITGET_SPOT, Exchange::VENDOR_BITGET, Exchange::MARKET_TYPE_SPOT],
            'KuCoin Spot' => [Exchange::DRIVER_KUCOIN_SPOT, Exchange::VENDOR_KUCOIN, Exchange::MARKET_TYPE_SPOT],
            'OKX Spot' => [Exchange::DRIVER_OKX_SPOT, Exchange::VENDOR_OKX, Exchange::MARKET_TYPE_SPOT],
            'Binance Futures' => [Exchange::DRIVER_BINANCE_FUTURES, Exchange::VENDOR_BINANCE, Exchange::MARKET_TYPE_FUTURES],
            'Bybit Futures' => [Exchange::DRIVER_BYBIT_FUTURES, Exchange::VENDOR_BYBIT, Exchange::MARKET_TYPE_FUTURES],
            'Bitget Futures' => [Exchange::DRIVER_BITGET_FUTURES, Exchange::VENDOR_BITGET, Exchange::MARKET_TYPE_FUTURES],
            'KuCoin Futures' => [Exchange::DRIVER_KUCOIN_FUTURES, Exchange::VENDOR_KUCOIN, Exchange::MARKET_TYPE_FUTURES],
            'OKX Futures' => [Exchange::DRIVER_OKX_FUTURES, Exchange::VENDOR_OKX, Exchange::MARKET_TYPE_FUTURES],
        ];
        $cases = [];

        foreach ($drivers as $label => [$driverKey, $vendor, $marketType]) {
            foreach ([
                \App\Models\BotScaleInExecution::STATUS_SUBMITTED,
                \App\Models\BotScaleInExecution::STATUS_UNKNOWN,
            ] as $status) {
                $cases[$label . ' ' . $status] = [$driverKey, $vendor, $marketType, $status];
            }
        }

        return $cases;
    }

    public static function spotDriverProvider(): array
    {
        return [
            'Binance Spot' => [Exchange::DRIVER_BINANCE_SPOT, Exchange::VENDOR_BINANCE],
            'Bybit Spot' => [Exchange::DRIVER_BYBIT_SPOT, Exchange::VENDOR_BYBIT],
            'Bitget Spot' => [Exchange::DRIVER_BITGET_SPOT, Exchange::VENDOR_BITGET],
            'KuCoin Spot' => [Exchange::DRIVER_KUCOIN_SPOT, Exchange::VENDOR_KUCOIN],
            'OKX Spot' => [Exchange::DRIVER_OKX_SPOT, Exchange::VENDOR_OKX],
        ];
    }

    private function buildScaleInScenario(
        string $driverKey,
        string $vendor,
        string $marketType,
        string $positionType,
        ?float $fillQuantityOverride = null,
        ?float $fillPriceOverride = null,
        string $orderStatus = 'FILLED',
        array $fees = [],
        int $fillLookupFailures = 0,
        ?string $queryOrderStatus = null
    ): array {
        $isSpot = $marketType === Exchange::MARKET_TYPE_SPOT;
        $exchange = $this->createExchange([
            'name' => strtoupper($vendor) . ' ' . ucfirst($marketType),
            'description' => 'Scale-In matrix test',
            'driver' => $driverKey,
            'vendor' => $vendor,
            'market_type' => $marketType,
        ]);
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $kucoinSpot = $driverKey === Exchange::DRIVER_KUCOIN_SPOT;
        if ($kucoinSpot) {
            app(ExchangeSettingsService::class)->update($exchange, ['live_enabled' => true]);
        }
        $account = $this->createExchangeApiKey($user, $exchange, ['is_live' => $kucoinSpot]);
        $bot = $this->createBot($user, $account, [
            'status' => true,
            'symbol' => 'BTCUSDT',
            'order_size' => $isSpot ? 100 : 1000,
            'leverage' => $isSpot ? 1 : 10,
            'margin_mode' => $isSpot ? null : Bot::MARGIN_MODE_ISOLATED,
            'scale_in_enabled' => true,
            'scale_in_mode' => $isSpot ? 'percentage' : 'fixed',
            'scale_in_value' => 10,
            'max_scale_ins' => 3,
            'max_position_margin' => 200,
            'scale_in_min_distance_percent' => 0,
            'scale_in_cooldown_minutes' => 0,
        ]);
        $quantityBefore = $isSpot ? 1.0 : 10.0;
        $entryBefore = 100.0;
        $fillPrice = $fillPriceOverride ?? ($positionType === 'short' ? 90.0 : 110.0);
        $fillQuantity = $fillQuantityOverride ?? ($isSpot ? 0.1 : 1.0);
        $position = BotPosition::query()->create([
            'bot_id' => $bot->id,
            'side' => $positionType === 'short' ? 'sell' : 'buy',
            'type' => $positionType,
            'price_entry' => $entryBefore,
            'contracts' => $quantityBefore,
            'pnl' => 0,
            'opening_data' => ['status' => 'open'],
        ]);

        $adapter = new RecordingScaleInAdapter(
            $isSpot,
            $positionType,
            $quantityBefore,
            $entryBefore,
            100.0,
            $fillQuantity,
            $fillPrice,
            $orderStatus,
            $fees,
            $fillLookupFailures,
            $queryOrderStatus
        );
        $manager = new ExchangeManager(new ExchangeRegistry([$this->driverFor($driverKey, $adapter)]));
        $copyService = Mockery::mock(BotCopyTradeExecutionService::class);
        $copyService->allows('propagateToChildren')->andReturnNull();
        $slTpService = Mockery::mock(BotSlTpService::class);
        $slTpService->allows('hasEffectiveConfiguration')->andReturnFalse();
        $service = new BotOrderExecutionService(
            exchangeManager: $manager,
            settings: app(BotSettingsService::class),
            copyService: $copyService,
            slTpService: $slTpService
        );

        return [$bot, $position, $adapter, $service];
    }

    private function driverFor(string $driverKey, ExchangeAdapter $adapter): object
    {
        return match ($driverKey) {
            Exchange::DRIVER_BINANCE_FUTURES => new BinanceFuturesDriver($adapter),
            Exchange::DRIVER_BINANCE_SPOT => new BinanceSpotDriver($adapter),
            Exchange::DRIVER_BYBIT_FUTURES => new BybitFuturesDriver($adapter),
            Exchange::DRIVER_BYBIT_SPOT => new BybitSpotDriver($adapter),
            Exchange::DRIVER_BITGET_FUTURES => new BitgetFuturesDriver($adapter),
            Exchange::DRIVER_BITGET_SPOT => new BitgetSpotDriver($adapter),
            Exchange::DRIVER_KUCOIN_FUTURES => new KucoinFuturesDriver($adapter),
            Exchange::DRIVER_KUCOIN_SPOT => new KucoinSpotDriver($adapter),
            Exchange::DRIVER_OKX_FUTURES => new OkxFuturesDriver($adapter),
            Exchange::DRIVER_OKX_SPOT => new OkxSpotDriver($adapter),
            default => throw new \InvalidArgumentException('Unknown test driver ' . $driverKey),
        };
    }
}

class RecordingScaleInAdapter implements ExchangeAdapter
{
    public array $orders = [];
    public array $queryClientOrderIds = [];
    public array $fillLookupClientOrderIds = [];
    public int $leverageChanges = 0;
    private int $positionReads = 0;

    public function __construct(
        private bool $spot,
        private string $positionType,
        private float $quantityBefore,
        private float $entryBefore,
        private float $currentPrice,
        private float $fillQuantity,
        private float $fillPrice,
        private string $orderStatus = 'FILLED',
        private array $fees = [],
        private int $fillLookupFailures = 0,
        private ?string $queryOrderStatus = null
    ) {
    }

    public function supportsNativeProtectionOrders(): bool
    {
        return false;
    }

    public function testConnection(ExchangeApiKey $account): array
    {
        return ['ok' => true];
    }

    public function symbols(string $mode = 'testnet'): array
    {
        return [];
    }

    public function symbolInfo(string $symbol, string $mode = 'testnet'): array
    {
        return [
            'filters' => [
                ['filterType' => 'MARKET_LOT_SIZE', 'minQty' => '0.000001', 'maxQty' => '1000000', 'stepSize' => '0.000001'],
                ['filterType' => 'MIN_NOTIONAL', 'notional' => '1'],
            ],
        ];
    }

    public function latestPrice(string $symbol, string $mode = 'testnet'): string
    {
        return (string) $this->currentPrice;
    }

    public function changeLeverage(ExchangeApiKey $account, string $symbol, int $leverage, ?string $marginMode = null): array
    {
        $this->leverageChanges++;

        return ['ok' => true];
    }

    public function addPositionMargin(ExchangeApiKey $account, string $symbol, string $amount, ?string $positionSide = null): array
    {
        throw new \LogicException('Scale-In must never call addPositionMargin().');
    }

    public function position(ExchangeApiKey $account, string $symbol): array
    {
        $this->positionReads++;
        $afterFill = $this->positionReads > 1;
        $absoluteQuantity = $this->quantityBefore + ($afterFill ? $this->fillQuantity : 0.0);
        $signedQuantity = $this->spot
            ? $absoluteQuantity
            : ($this->positionType === 'short' ? -$absoluteQuantity : $absoluteQuantity);
        $averageEntry = $afterFill
            ? (($this->quantityBefore * $this->entryBefore) + ($this->fillQuantity * $this->fillPrice)) / $absoluteQuantity
            : $this->entryBefore;
        $initialMargin = $this->spot ? null : ($absoluteQuantity * $this->currentPrice / 10);

        return [
            'ok' => true,
            'data' => [
                'normalized_position' => NormalizedExchangeData::position(
                    $signedQuantity,
                    $averageEntry,
                    $this->currentPrice,
                    0.0,
                    $initialMargin,
                    $this->spot ? $absoluteQuantity * $averageEntry : null
                ),
            ],
        ];
    }

    public function placeMarketOrder(ExchangeApiKey $account, array $order): array
    {
        $this->orders[] = $order;

        return $this->filledOrder($order);
    }

    public function queryOrder(ExchangeApiKey $account, string $symbol, string $clientOrderId): array
    {
        $this->queryClientOrderIds[] = $clientOrderId;
        $order = collect($this->orders)->first(
            fn (array $row): bool => (string) ($row['client_order_id'] ?? '') === $clientOrderId
        ) ?? ['client_order_id' => $clientOrderId];

        $queryStatus = $this->queryOrderStatus ?? $this->orderStatus;

        return $this->filledOrder($order, $queryStatus, $queryStatus === $this->orderStatus);
    }

    public function closeOrderDetails(
        ExchangeApiKey $account,
        string $symbol,
        ?string $clientOrderId,
        ?string $exchangeOrderId = null
    ): array {
        if ($clientOrderId !== null) {
            $this->fillLookupClientOrderIds[] = $clientOrderId;
        }

        if ($this->fillLookupFailures > 0) {
            $this->fillLookupFailures--;

            return ['ok' => false, 'status' => 'failed', 'message' => 'Temporary read-only fill lookup failure.', 'data' => null];
        }

        $trades = [];
        if ($this->fees === []) {
            $trades[] = [
                'price' => $this->fillPrice,
                'qty' => $this->fillQuantity,
                'commission' => 0.0,
                'commissionAsset' => 'USDT',
            ];
        } else {
            foreach ($this->fees as $index => $fee) {
                $trades[] = [
                    'price' => $this->fillPrice,
                    'qty' => $index === 0 ? $this->fillQuantity : 0.0,
                    'commission' => (float) ($fee['amount'] ?? 0),
                    'commissionAsset' => (string) ($fee['asset'] ?? ''),
                ];
            }
        }

        return [
            'ok' => true,
            'status' => 'success',
            'data' => [
                'order_status' => $this->orderStatus,
                'exchange_order_id' => $exchangeOrderId ?: 'matrix-order-1',
                'client_order_id' => $clientOrderId,
                'executed_qty' => $this->fillQuantity,
                'quote_qty' => $this->fillQuantity * $this->fillPrice,
                'price_exit' => $this->fillPrice,
                'trades' => $trades,
            ],
        ];
    }

    public function placeStopLossOrder(ExchangeApiKey $account, array $params): array
    {
        return ['ok' => false, 'status' => 'not_supported'];
    }

    public function placeTakeProfitOrder(ExchangeApiKey $account, array $params): array
    {
        return ['ok' => false, 'status' => 'not_supported'];
    }

    public function cancelOpenOrders(ExchangeApiKey $account, string $symbol): array
    {
        return ['ok' => true];
    }

    private function filledOrder(array $order, ?string $status = null, bool $includeFill = true): array
    {
        $status = $status ?? $this->orderStatus;
        $filledQuantity = $includeFill ? $this->fillQuantity : 0.0;
        $fillPrice = $includeFill ? $this->fillPrice : null;

        return [
            'ok' => true,
            'data' => [
                'normalized_order' => NormalizedExchangeData::order(
                    $status,
                    $filledQuantity,
                    $fillPrice,
                    'matrix-order-1',
                    (string) ($order['client_order_id'] ?? 'matrix-client-1'),
                    $includeFill ? $this->fillQuantity * $this->fillPrice : null,
                    $this->fees
                ),
            ],
        ];
    }
}
