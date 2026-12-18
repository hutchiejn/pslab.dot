<?php

namespace App\Services\TradingBots;

use App\Models\Exchange;
use App\Services\Exchanges\Contracts\ExchangeAdapter;
use App\Services\Exchanges\ExchangeRegistry;
use ReflectionMethod;
use Throwable;

class BotScheduledActionExchangeCompatibilityService
{
    public const PHASE_MARKER = 'SCHEDULED_ACTION_PHASE5_V2';

    public const REQUIRED_DRIVER_KEYS = [
        Exchange::DRIVER_BINANCE_FUTURES,
        Exchange::DRIVER_BINANCE_SPOT,
        Exchange::DRIVER_BYBIT_FUTURES,
        Exchange::DRIVER_BYBIT_SPOT,
        Exchange::DRIVER_BITGET_FUTURES,
        Exchange::DRIVER_BITGET_SPOT,
        Exchange::DRIVER_KUCOIN_FUTURES,
        Exchange::DRIVER_KUCOIN_SPOT,
        Exchange::DRIVER_OKX_FUTURES,
        Exchange::DRIVER_OKX_SPOT,
    ];

    private const SUPPORTED_VENDORS = [
        Exchange::VENDOR_BINANCE,
        Exchange::VENDOR_BYBIT,
        Exchange::VENDOR_BITGET,
        Exchange::VENDOR_KUCOIN,
        Exchange::VENDOR_OKX,
    ];

    private const SUPPORTED_MARKETS = [
        Exchange::MARKET_TYPE_FUTURES,
        Exchange::MARKET_TYPE_SPOT,
    ];

    public function __construct(private ExchangeRegistry $registry)
    {
    }

    public function matrix(): array
    {
        $keys = array_values(array_unique(array_merge(
            self::REQUIRED_DRIVER_KEYS,
            $this->registry->keys()
        )));
        sort($keys);

        return array_map(fn (string $driverKey) => $this->inspectDriver($driverKey), $keys);
    }

    public function architectureChecks(): array
    {
        $scheduledExecution = $this->methodSource(BotScheduledActionExecutionService::class, 'execute');
        $scheduledOpen = $this->methodSource(BotOrderExecutionService::class, 'executeScheduledOpen');
        $scheduledClose = $this->methodSource(BotOrderExecutionService::class, 'executeScheduledClose');
        $recordOpen = $this->methodSource(BotOrderExecutionService::class, 'placeAndRecordOpen');
        $recordClose = $this->methodSource(BotOrderExecutionService::class, 'placeAndRecordClose');
        $delegatedRecordClose = $this->methodSource(BotOrderExecutionService::class, 'placeAndRecordCloseWithoutOwnershipLock');
        $copyChild = $this->methodSource(BotCopyTradeExecutionService::class, 'executeForChild');
        $parentOnly = $this->methodSource(BotScheduledActionService::class, 'assertParentBot');
        $marketPrice = $this->methodSource(BotMarketPriceService::class, 'currentPrice');
        $priceTrigger = $this->methodSource(BotScheduledActionTriggerService::class, 'markReachedPriceActions');

        return [
            $this->check(
                'scheduled_execution_common_order_path',
                str_contains($scheduledExecution, 'executeScheduledOpen(')
                    && str_contains($scheduledExecution, 'executeScheduledClose('),
                'Scheduled action execution delegates both open and close to BotOrderExecutionService.'
            ),
            $this->check(
                'scheduled_open_reuses_manual_open',
                str_contains($scheduledOpen, 'executeManualOpen('),
                'Scheduled open reuses the existing validated multi-exchange manual-open path.'
            ),
            $this->check(
                'scheduled_close_is_close_only_and_propagates',
                str_contains($scheduledClose, "'action' => 'close_only'")
                    && str_contains($scheduledClose, "'propagate_to_children' => true")
                    && str_contains($scheduledClose, 'expected_position_id'),
                'Scheduled close is close-only, position-bound, and keeps normal parent copy propagation.'
            ),
            $this->check(
                'parent_open_propagates_to_copiers',
                str_contains($recordOpen, 'copyService->propagateToChildren('),
                'Successful parent opens continue through the existing copy-trade propagation service.'
            ),
            $this->check(
                'parent_close_propagates_to_copiers',
                str_contains($recordClose, 'copyService->propagateToChildren(')
                    || (
                        str_contains($recordClose, 'placeAndRecordCloseWithoutOwnershipLock(')
                        && str_contains($delegatedRecordClose, "\$status === 'success'")
                        && str_contains($delegatedRecordClose, 'if ($propagateToChildren)')
                        && str_contains($delegatedRecordClose, 'copyService->propagateToChildren(')
                    ),
                'Successful parent closes continue through the existing copy-trade propagation service.'
            ),
            $this->check(
                'child_copy_reuses_common_order_service',
                str_contains($copyChild, 'executionService()->execute($child, $event)'),
                'Copied child actions reuse BotOrderExecutionService instead of duplicating exchange order logic.'
            ),
            $this->check(
                'child_bots_cannot_own_schedules',
                str_contains($parentOnly, 'Child bots cannot own scheduled actions'),
                'Scheduled Actions remain parent-owned; child bots follow successful parent execution.'
            ),
            $this->check(
                'price_reads_use_exchange_manager',
                str_contains($marketPrice, 'exchangeManager->forAccount(')
                    && str_contains($marketPrice, 'latestPrice('),
                'Schedule reference prices resolve through the exchange registry/manager abstraction.'
            ),
            $this->check(
                'price_triggers_use_normalized_cache',
                str_contains($priceTrigger, 'cachedPriceForBot('),
                'Runtime price triggers use the normalized multi-exchange symbol-price cache.'
            ),
        ];
    }

    public function allExchangesSupported(): bool
    {
        foreach ($this->matrix() as $row) {
            if (($row['supported'] ?? false) !== true) {
                return false;
            }
        }

        return true;
    }

    public function architectureReady(): bool
    {
        foreach ($this->architectureChecks() as $check) {
            if (($check['ready'] ?? false) !== true) {
                return false;
            }
        }

        return true;
    }

    public function allSupported(): bool
    {
        return $this->allExchangesSupported() && $this->architectureReady();
    }

    private function inspectDriver(string $driverKey): array
    {
        if (!$this->registry->has($driverKey)) {
            return [
                'driver' => $driverKey,
                'registered' => false,
                'vendor' => null,
                'market' => null,
                'adapter' => null,
                'supports_price' => false,
                'supports_position' => false,
                'supports_market_order' => false,
                'scheduled_open_long' => false,
                'scheduled_open_short' => 'blocked',
                'scheduled_close' => false,
                'copy_child' => false,
                'supported' => false,
                'note' => 'Required driver is not registered.',
            ];
        }

        try {
            $driver = $this->registry->driver($driverKey);
            $adapter = $driver->adapter();

            $vendor = strtolower(trim($driver->vendor()));
            $market = strtolower(trim($driver->marketType()));
            $driverMatches = strtolower(trim($driver->key())) === strtolower(trim($driverKey));
            $metadataValid = in_array($vendor, self::SUPPORTED_VENDORS, true)
                && in_array($market, self::SUPPORTED_MARKETS, true);
            $adapterContract = $adapter instanceof ExchangeAdapter;
            $supportsPrice = $adapterContract && method_exists($adapter, 'latestPrice');
            $supportsPosition = $adapterContract && method_exists($adapter, 'position');
            $supportsMarketOrder = $adapterContract && method_exists($adapter, 'placeMarketOrder');
            $commonExecution = method_exists(BotOrderExecutionService::class, 'executeScheduledOpen')
                && method_exists(BotOrderExecutionService::class, 'executeScheduledClose');
            $copyChild = method_exists(BotCopyTradeExecutionService::class, 'executeForChild');

            $baseReady = $driverMatches
                && $metadataValid
                && $supportsPrice
                && $supportsPosition
                && $supportsMarketOrder
                && $commonExecution;

            return [
                'driver' => $driverKey,
                'registered' => true,
                'vendor' => $vendor,
                'market' => $market,
                'adapter' => get_class($adapter),
                'supports_price' => $supportsPrice,
                'supports_position' => $supportsPosition,
                'supports_market_order' => $supportsMarketOrder,
                'scheduled_open_long' => $baseReady,
                'scheduled_open_short' => $market === Exchange::MARKET_TYPE_SPOT
                    ? 'blocked_by_policy'
                    : ($baseReady ? 'supported' : 'blocked'),
                'scheduled_close' => $baseReady,
                'copy_child' => $copyChild,
                'supported' => $baseReady && $copyChild,
                'note' => $market === Exchange::MARKET_TYPE_SPOT
                    ? 'Spot scheduled open supports long only; short is intentionally rejected by capability policy.'
                    : null,
            ];
        } catch (Throwable $e) {
            return [
                'driver' => $driverKey,
                'registered' => true,
                'vendor' => null,
                'market' => null,
                'adapter' => null,
                'supports_price' => false,
                'supports_position' => false,
                'supports_market_order' => false,
                'scheduled_open_long' => false,
                'scheduled_open_short' => 'blocked',
                'scheduled_close' => false,
                'copy_child' => false,
                'supported' => false,
                'note' => 'Compatibility inspection failed: ' . $e->getMessage(),
            ];
        }
    }

    private function check(string $key, bool $ready, string $detail): array
    {
        return [
            'key' => $key,
            'ready' => $ready,
            'detail' => $detail,
        ];
    }

    private function methodSource(string $class, string $method): string
    {
        if (!method_exists($class, $method)) {
            return '';
        }

        try {
            $reflection = new ReflectionMethod($class, $method);
            $file = $reflection->getFileName();

            if (!$file || !is_file($file)) {
                return '';
            }

            $lines = file($file);

            if ($lines === false) {
                return '';
            }

            $start = max(0, $reflection->getStartLine() - 1);
            $length = max(1, $reflection->getEndLine() - $reflection->getStartLine() + 1);

            return implode('', array_slice($lines, $start, $length));
        } catch (Throwable) {
            return '';
        }
    }
}