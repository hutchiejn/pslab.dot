<?php

namespace App\Services\TradingBots;

use App\Models\Bot;
use App\Models\BotPosition;
use App\Models\BotHistory;
use App\Services\Exchanges\Binance\Adapters\BinanceFuturesAdapter;
use App\Services\Exchanges\ExchangeManager;
use App\Services\Exchanges\ExchangeOrderRulesService;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class BotSlTpService
{
    private BotConfigurationHistoryService $configurationHistory;
    private ExchangeOrderRulesService $orderRules;

    /** The most recent exchange CLOSE result from an SL/TP evaluation, if any. */
    private ?array $lastCloseOutcome = null;

    public function lastCloseOutcome(): ?array
    {
        return $this->lastCloseOutcome;
    }

    public function __construct(
        private ExchangeManager $exchangeManager,
        private $executionService = null,
        ?BotConfigurationHistoryService $configurationHistory = null,
        ?ExchangeOrderRulesService $orderRules = null,
    ) {
        $this->configurationHistory = $configurationHistory ?? app(BotConfigurationHistoryService::class);
        $this->orderRules = $orderRules ?? app(ExchangeOrderRulesService::class);
    }

    public function updateConfiguration(Bot $bot, array $data): bool
    {
        $this->validateConfiguration($bot, $data);
        // PHASE8_DISABLE_NATIVE_PROTECTION_CLEANUP_V3
        // A disabled configuration must not be persisted while PSLAB-owned
        // tracked native protection remains active at the exchange.
        //
        // Cleanup runs before persistence. On cancellation failure the
        // current enabled state remains authoritative.
        if (!(bool) ($data['sl_tp_active'] ?? false)) {
            $cleanup = $this->retryTrackedProtectionCleanup($bot);

            if (($cleanup['ok'] ?? false) !== true) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'sl_tp_active' => (string) (
                        $cleanup['message']
                        ?? 'Unable to cancel tracked native SL/TP protection. SL/TP was not disabled.'
                    ),
                ]);
            }
        }
        $before = $this->configurationHistory->captureSlTp($bot);

        $bot->update($data);
        // Keep this separate from a bot+position locking transaction: close
        // reconciliation takes the position lock first, then the bot lock.
        // Only display metadata is touched; live SL/TP remains inherited.
        app(BotPositionSlTpDisplaySnapshotService::class)
            ->recordBotSettingsChange($bot);

        return $this->configurationHistory->recordSlTpChanges($bot, $before) !== null;
    }

    /**
     * SL/TP directional safety: one rule set for live triggering and close-reason resolution.
     */
    public function validateConfiguration(
        Bot $bot,
        array $data
    ): void {
        if (!(bool) ($data['sl_tp_active'] ?? false)) {
            return;
        }

        $errors = [];
        $configuredTargets = 0;

        foreach ([
            'stop_loss' => 'Stop Loss',
            'take_profit' => 'Take Profit',
        ] as $prefix => $label) {
            $type = trim(
                (string) ($data[$prefix . '_type'] ?? '')
            );

            $value = (float) (
                $data[$prefix . '_value'] ?? 0
            );

            if ($type === '') {
                continue;
            }

            $configuredTargets++;

            if ($value <= 0) {
                $errors[$prefix . '_value'] =
                    $label . ' value must be greater than zero.';
            }
        }

        if ($configuredTargets === 0) {
            $errors['sl_tp_active'] =
                'Configure at least one Stop Loss or Take Profit target before enabling SL/TP.';
        }

        $positions = $this->inheritingOpenPositions($bot);

        if ($positions === []) {
            // No position establishes a safe direction yet. Be conservative
            // across the configured exchange accounts (Spot always means 1x).
            $minimumLeverage = $this->configuredMinimumLeverage($bot);
            foreach (['stop_loss', 'take_profit'] as $prefix) {
                $type = $data[$prefix . '_type'] ?? null;
                $value = (float) ($data[$prefix . '_value'] ?? 0);
                if ($type === 'percentage' && $value >= 100) {
                    $errors[$prefix . '_value'] = 'Market price percentage must be less than 100 when no open position establishes a safe direction.';
                }
                if ($type === 'roi_percentage' && $value >= 100 * $minimumLeverage) {
                    $errors[$prefix . '_value'] = 'ROI percentage is too large for the lowest configured exchange leverage (' . $minimumLeverage . 'x).';
                }
            }
        }

        foreach ($positions as $position) {
            $entryPrice = (float) $position->price_entry;
            $isLong = $this->isLongPosition($position);

            if ($entryPrice > 0) {
                $stopType = trim(
                    (string) ($data['stop_loss_type'] ?? '')
                );

                $stopValue = (float) (
                    $data['stop_loss_value'] ?? 0
                );

                if (
                    $stopType === 'target_price'
                    && $stopValue > 0
                    && !$this->isTargetPriceDirectionallyValid(
                        $stopValue,
                        $entryPrice,
                        $isLong,
                        true
                    )
                ) {
                    $errors['stop_loss_value'] = $isLong
                        ? 'For a Long position, Stop Loss target price must be below the entry price.'
                        : 'For a Short position, Stop Loss target price must be above the entry price.';
                }

                if ($stopType === 'percentage'
                    && $stopValue >= 100
                    && $isLong
                ) {
                    $errors['stop_loss_value'] = 'For a Long position, Stop Loss market price percentage must be less than 100.';
                }
                if ($stopType === 'roi_percentage' && $isLong
                    && $stopValue >= 100 * $this->effectiveLeverage($bot, $position)) {
                    $errors['stop_loss_value'] = 'Stop Loss ROI would produce a non-positive market trigger price for this position.';
                }

                $takeProfitType = trim(
                    (string) ($data['take_profit_type'] ?? '')
                );

                $takeProfitValue = (float) (
                    $data['take_profit_value'] ?? 0
                );

                if (
                    $takeProfitType === 'target_price'
                    && $takeProfitValue > 0
                    && !$this->isTargetPriceDirectionallyValid(
                        $takeProfitValue,
                        $entryPrice,
                        $isLong,
                        false
                    )
                ) {
                    $errors['take_profit_value'] = $isLong
                        ? 'For a Long position, Take Profit target price must be above the entry price.'
                        : 'For a Short position, Take Profit target price must be below the entry price.';
                }

                if ($takeProfitType === 'percentage'
                    && $takeProfitValue >= 100
                    && !$isLong
                ) {
                    $errors['take_profit_value'] = 'For a Short position, Take Profit market price percentage must be less than 100.';
                }
                if ($takeProfitType === 'roi_percentage' && !$isLong
                    && $takeProfitValue >= 100 * $this->effectiveLeverage($bot, $position)) {
                    $errors['take_profit_value'] = 'Take Profit ROI would produce a non-positive market trigger price for this position.';
                }
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages(
                $errors
            );
        }
    }
    /**
     * True means the exchange CLOSE engine returned success after local finalization.
     * A matched threshold with a pending/ignored/failed CLOSE returns false.
     */
    public function evaluateSlTp(Bot $bot): bool
    {
        $this->lastCloseOutcome = null;
        $position = $bot->activePosition;

        if (!$position || !$this->positionIsInExecutionScope($bot, $position)) {
            return false;
        }

        $slTpBot = $bot->is_child_bot ? $bot->parentBot : $bot;

        if (!$slTpBot || !$this->hasEffectiveConfiguration($slTpBot, $position)) {
            return false;
        }

        if (!$this->prepareApplicationOwnedProtection($slTpBot, $position, $bot)) {
            return false;
        }

        if ($this->closeIfFixedUsdtTargetReached($bot, $slTpBot, $position)) {
            return true;
        }

        return false;
    }

    public function evaluateSlTpWithPrice(Bot $bot, float $currentPrice): bool
    {
        $this->lastCloseOutcome = null;
        $position = $bot->activePosition;

        if (!$position || !$this->positionIsInExecutionScope($bot, $position)) {
            return false;
        }

        $slTpBot = $bot->is_child_bot ? $bot->parentBot : $bot;

        if (!$slTpBot || !$this->hasEffectiveConfiguration($slTpBot, $position)) {
            return false;
        }

        if (!$this->prepareApplicationOwnedProtection($slTpBot, $position, $bot)) {
            return false;
        }

        if ($this->closeIfPriceMeetsTarget($bot, $slTpBot, $position, $currentPrice)) {
            return true;
        }

        return false;
    }

    /**
     * Resolve a price-triggered close without modifying native protection or
     * invoking the exchange. The same threshold selector is used by the
     * ordinary production evaluation below.
     */
    public function resolveIsolatedCloseReasonForPrice(Bot $bot, BotPosition $position, float $currentPrice): ?string
    {
        if (!is_finite($currentPrice) || $currentPrice <= 0) {
            throw new DomainException('An isolated SL/TP evaluation requires a finite positive market price.');
        }

        if (
            $bot->is_child_bot
            || !$this->positionIsInExecutionScope($bot, $position)
            || $bot->executionTargetId() === null
            || (int) $position->bot_execution_target_id !== (int) $bot->executionTargetId()
            || !in_array(strtolower(trim((string) $position->side)), ['buy', 'sell', 'long', 'short'], true)
            || $position->price_exit !== null
            || $position->close_source !== null
        ) {
            throw new DomainException('The isolated SL/TP position is not the exact active parent execution target.');
        }

        // Do not call prepareApplicationOwnedProtection(): it can cancel
        // exchange orders and persist native-protection state.
        $rawProtection = $position->getAttribute('native_protection');
        if ($rawProtection !== null && $rawProtection !== '' && $rawProtection !== []) {
            if ($this->nativeProtectionState($position) !== []) {
                throw new DomainException('Tracked native protection requires a separately authorized cleanup.');
            }
            if (!is_array($rawProtection) && !in_array($rawProtection, ['[]', '{}'], true)) {
                throw new DomainException('Ambiguous native protection cannot be ignored during isolated evaluation.');
            }
        }

        if (!$this->hasEffectiveConfiguration($bot, $position)) {
            return null;
        }

        if (!$this->effectiveConfigurationHasValidTriggerPrices($bot, $position)) {
            throw new DomainException('The isolated SL/TP trigger prices are invalid.');
        }

        $entryPrice = (float) $position->price_entry;
        $contracts = (float) $position->contracts;
        if ($entryPrice <= 0 || $contracts <= 0 || !is_finite($entryPrice) || !is_finite($contracts)) {
            throw new DomainException('The isolated SL/TP position has an invalid entry or contract quantity.');
        }

        $pnl = $this->isLongPosition($position)
            ? ($currentPrice - $entryPrice) * $contracts
            : ($entryPrice - $currentPrice) * $contracts;

        if (!is_finite($pnl)) {
            throw new DomainException('The isolated SL/TP unrealized PNL is invalid.');
        }

        return $this->resolveCloseReasonForPnlAndPrice($bot, $position, $pnl, $currentPrice);
    }

    protected function closeIfFixedUsdtTargetReached(Bot $bot, Bot $slTpConfig, BotPosition $position): bool
    {
        $pnl = (float) $position->pnl;

        return $this->checkAndCloseIfTargetReached($bot, $slTpConfig, $position, $pnl);
    }

    protected function closeIfPriceMeetsTarget(Bot $bot, Bot $slTpConfig, BotPosition $position, float $currentPrice): bool
    {
        $entryPrice = (float) $position->price_entry;
        $contracts = (float) $position->contracts;

        if ($entryPrice <= 0 || $contracts <= 0) {
            return false;
        }

        $isLong = $this->isLongPosition(
            $position
        );

        $pnl = $isLong
            ? ($currentPrice - $entryPrice) * $contracts
            : ($entryPrice - $currentPrice) * $contracts;

        return $this->checkAndCloseIfTargetReached(
            $bot,
            $slTpConfig,
            $position,
            $pnl,
            $currentPrice
        );
    }

    protected function checkAndCloseIfTargetReached(Bot $bot, Bot $slTpConfig, BotPosition $position, float $pnl, ?float $currentPrice = null): bool
    {
        if (!$this->positionIsInExecutionScope($bot, $position)) {
            return false;
        }

        $reason = $this->resolveCloseReasonForPnlAndPrice($slTpConfig, $position, $pnl, $currentPrice);

        if ($reason === null) {
            return false;
        }

        try {
            $executionResult = $this->executeClose($bot, $position, $reason);
        } catch (\Throwable $exception) {
            $this->lastCloseOutcome = [
                'status' => 'close_exception',
                'close_reason' => $reason,
                'position_id' => (int) $position->id,
            ];

            // An exception can occur after an uncertain submission. Keep the
            // durable order/worker retry path authoritative; never assume flat.
            throw $exception;
        }

        $executionStatus = strtolower(trim((string) ($executionResult['status'] ?? '')));
        $outcomeStatus = match ($executionStatus) {
            'success' => 'close_completed',
            'pending' => 'close_pending',
            'failed' => 'close_failed',
            'ignored' => 'close_ignored',
            default => 'close_unknown',
        };
        $this->lastCloseOutcome = [
            'status' => $outcomeStatus,
            'close_reason' => $reason,
            'position_id' => (int) $position->id,
        ];

        if ($outcomeStatus !== 'close_completed') {
            // No raw exchange responses or credentials in operational logs.
            Log::warning('SL/TP threshold reached but CLOSE was not confirmed completed.', [
                'bot_id' => (int) $bot->getKey(),
                'execution_target_id' => $bot->executionTargetId(),
                'position_id' => (int) $position->id,
                'close_reason' => $reason,
                'execution_status' => $outcomeStatus,
            ]);
        }

        // Callers such as ProcessSymbolBotsJob use this boolean to decide
        // whether to dispatch downstream child checks. A pending/rejected
        // exchange close must never be treated as a completed parent close.
        return $outcomeStatus === 'close_completed';
    }

    /**
     * Defensive scope check before any SL/TP exchange-side preparation or close.
     * The order executor also validates expected_position_id under its own lock.
     * This adds a fail-closed check at the SL/TP entry point for multi-account bots.
     */
    protected function positionIsInExecutionScope(Bot $bot, BotPosition $position): bool
    {
        if ((int) $position->bot_id !== (int) $bot->getKey()
            || $position->price_exit !== null
            || $position->close_source !== null
        ) {
            return false;
        }

        // The ordinary executor uses the execution-context bot symbol/account.
        // A position explicitly stamped with another symbol/account must never
        // be closed via this bot context; multi-coin execution needs its own
        // symbol-scoped close route instead of borrowing the legacy bot symbol.
        $positionSymbol = strtoupper(trim((string) ($position->execution_symbol ?? '')));
        if ($positionSymbol !== '' && $positionSymbol !== strtoupper(trim((string) $bot->symbol))) {
            return false;
        }
        $positionAccountId = (int) ($position->execution_exchange_api_key_id ?? 0);
        if ($positionAccountId > 0 && $positionAccountId !== (int) $bot->exchange_api_key_id) {
            return false;
        }

        $targetId = $bot->executionTargetId();
        return $targetId === null
            || (int) $position->bot_execution_target_id === (int) $targetId;
    }

    /** Shared, side-effect-free trigger precedence for normal and isolated evaluation. */
    protected function resolveCloseReasonForPnlAndPrice(
        Bot $slTpConfig,
        BotPosition $position,
        float $pnl,
        ?float $currentPrice = null
    ): ?string {
        $effective = $this->resolveEffectiveConfiguration($slTpConfig, $position);

        if (!$effective) {
            return null;
        }

        if (($effective['take_profit_type'] ?? null) === 'fixed_usdt'
            && (float) ($effective['take_profit_value'] ?? 0) > 0
            && $pnl >= (float) $effective['take_profit_value']
        ) {
            return 'take_profit';
        }

        if (($effective['stop_loss_type'] ?? null) === 'fixed_usdt'
            && (float) ($effective['stop_loss_value'] ?? 0) > 0
            && $pnl <= -1 * (float) $effective['stop_loss_value']
        ) {
            return 'stop_loss';
        }

        return $currentPrice !== null
            ? $this->resolvePriceCloseReason($slTpConfig, $position, $currentPrice)
            : null;
    }

    protected function executeClose(Bot $bot, BotPosition $position, string $closeReason): array
    {
        return $this->orderExecutionService()->execute($bot, (object) [
            'action' => 'close',
            'side' => null,
            'position_type' => $position->type,
            'source' => BotPosition::CLOSE_SOURCE_BOT_SIGNAL,
            'close_reason' => $closeReason,
            'expected_position_id' => (int) $position->id,
            'propagate_to_children' => false,
            'order_execution_reference' => 'system-sltp:position:' . (int) $position->id . ':' . $closeReason,
        ]);
    }

    public function resolveCloseReasonForPrice(Bot $bot, BotPosition $position, float $exitPrice): ?string
    {
        $slTpBot = $bot->is_child_bot ? $bot->parentBot : $bot;

        if (!$slTpBot || !$this->hasEffectiveConfiguration($slTpBot, $position) || $exitPrice <= 0) {
            return null;
        }

        return $this->resolvePriceCloseReason(
            $slTpBot,
            $position,
            $exitPrice
        );
    }

    protected function resolvePriceCloseReason(
        Bot $slTpConfig,
        BotPosition $position,
        float $currentPrice
    ): ?string {
        if ($currentPrice <= 0) {
            return null;
        }

        $isLong = $this->isLongPosition(
            $position
        );

        $slPrice = $this->calculateSlTriggerPrice(
            $slTpConfig,
            $position
        );

        $tpPrice = $this->calculateTpTriggerPrice(
            $slTpConfig,
            $position
        );

        $slHit = $slPrice !== null
            && (
                $isLong
                    ? $currentPrice <= $slPrice
                    : $currentPrice >= $slPrice
            );

        $tpHit = $tpPrice !== null
            && (
                $isLong
                    ? $currentPrice >= $tpPrice
                    : $currentPrice <= $tpPrice
            );

        if ($slHit && $tpHit) {
            return abs($currentPrice - $slPrice)
                <= abs($currentPrice - $tpPrice)
                    ? 'stop_loss'
                    : 'take_profit';
        }

        if ($slHit) {
            return 'stop_loss';
        }

        if ($tpHit) {
            return 'take_profit';
        }

        return null;
    }

    protected function isLongPosition(
        BotPosition $position
    ): bool {
        $side = strtolower(
            trim((string) $position->side)
        );

        if (in_array(
            $side,
            ['sell', 'short'],
            true
        )) {
            return false;
        }

        if (in_array(
            $side,
            ['buy', 'long'],
            true
        )) {
            return true;
        }

        return strtolower(
            trim((string) $position->type)
        ) !== 'short';
    }

    protected function isTargetPriceDirectionallyValid(
        float $targetPrice,
        float $entryPrice,
        bool $isLong,
        bool $isStopLoss
    ): bool {
        if (
            $targetPrice <= 0
            || $entryPrice <= 0
        ) {
            return false;
        }

        if ($isStopLoss) {
            return $isLong
                ? $targetPrice < $entryPrice
                : $targetPrice > $entryPrice;
        }

        return $isLong
            ? $targetPrice > $entryPrice
            : $targetPrice < $entryPrice;
    }
    /**
     * Target Price is an absolute price for the current position only.
     * Once that Target Price actually closes a position, disarm the shared
     * SL/TP configuration so it cannot leak into the next position.
     *
     * Child bots intentionally consume the parent configuration because
     * runtime SL/TP evaluation already treats the parent as the config owner.
     */
    public function disarmOneTimeTargetPrice(
        Bot $bot,
        ?string $closeReason,
        ?BotPosition $position = null
    ): bool {
        if ($position?->sl_tp_config !== null) {
            return false;
        }

        $slTpConfig = $bot->is_child_bot
            ? $bot->parentBot
            : $bot;

        if (!$slTpConfig || !$slTpConfig->sl_tp_active) {
            return false;
        }

        $configuredType = match ($closeReason) {
            'stop_loss' => $slTpConfig->stop_loss_type,
            'take_profit' => $slTpConfig->take_profit_type,
            default => null,
        };

        if ($configuredType !== 'target_price') {
            return false;
        }

        DB::transaction(function () use ($slTpConfig, $position): void {
            $lockedBot = Bot::query()->lockForUpdate()->findOrFail($slTpConfig->id);
            $botIds = Bot::query()
                ->whereKey($lockedBot->id)
                ->orWhere('parent_bot_id', $lockedBot->id)
                ->pluck('id');
            $snapshot = [
                'source' => 'bot_target_price_snapshot',
                'stop_loss' => $lockedBot->stop_loss_type ? [
                    'type' => $lockedBot->stop_loss_type,
                    'value' => (float) $lockedBot->stop_loss_value,
                ] : null,
                'take_profit' => $lockedBot->take_profit_type ? [
                    'type' => $lockedBot->take_profit_type,
                    'value' => (float) $lockedBot->take_profit_value,
                ] : null,
            ];

            BotPosition::query()
                ->whereIn('bot_id', $botIds)
                ->when($position, fn ($query) => $query->whereKeyNot($position->id))
                ->whereNull('price_exit')
                ->whereNull('close_source')
                ->whereNull('sl_tp_config')
                ->lockForUpdate()
                ->get()
                ->each(fn (BotPosition $openPosition) => $openPosition->forceFill([
                    'sl_tp_config' => $snapshot,
                ])->save());

            $lockedBot->forceFill(['sl_tp_active' => false])->save();
        });

        $slTpConfig->forceFill(['sl_tp_active' => false]);

        return true;
    }

    public function hasEffectiveConfiguration(Bot $fallbackBot, BotPosition $position): bool
    {
        return $this->resolveEffectiveConfiguration($fallbackBot, $position) !== null;
    }

    public function resolveEffectiveConfiguration(Bot $fallbackBot, BotPosition $position): ?array
    {
        if ($position->sl_tp_config !== null) {
            $positionConfig = is_array($position->sl_tp_config) ? $position->sl_tp_config : [];

            return [
                'source' => (string) ($positionConfig['source'] ?? 'scheduled_action'),
                'stop_loss_type' => data_get($positionConfig, 'stop_loss.type'),
                'stop_loss_value' => data_get($positionConfig, 'stop_loss.value'),
                'take_profit_type' => data_get($positionConfig, 'take_profit.type'),
                'take_profit_value' => data_get($positionConfig, 'take_profit.value'),
            ];
        }

        if (!$fallbackBot->sl_tp_active) {
            return null;
        }

        return [
            'source' => 'bot',
            'stop_loss_type' => $fallbackBot->stop_loss_type,
            'stop_loss_value' => $fallbackBot->stop_loss_value,
            'take_profit_type' => $fallbackBot->take_profit_type,
            'take_profit_value' => $fallbackBot->take_profit_value,
        ];
    }

    protected function orderExecutionService(): BotOrderExecutionService
    {
        return $this->executionService ?? app(BotOrderExecutionService::class);
    }

    public function placeSlTpOrders(Bot $slTpConfig, BotPosition $position, ?Bot $targetBot = null): void
    {
        $this->prepareApplicationOwnedProtection($slTpConfig, $position, $targetBot);
    }

    protected function prepareApplicationOwnedProtection(
        Bot $slTpConfig,
        BotPosition $position,
        ?Bot $targetBot = null
    ): bool {
        $executeBot = $targetBot ?? $slTpConfig;

        if (!$this->effectiveConfigurationHasValidTriggerPrices($slTpConfig, $position)) {
            Log::warning('SL/TP evaluation was blocked because the configuration cannot produce a valid trigger price.', [
                'bot_id' => $executeBot->id,
                'bot_execution_target_id' => $position->bot_execution_target_id,
                'bot_position_id' => $position->id,
            ]);

            return false;
        }

        $tracked = $this->nativeProtectionState($position);

        if ($tracked === []) {
            return true;
        }

        if (!$executeBot->exchangeApiKey) {
            Log::warning(
                'Unable to clean tracked legacy native SL/TP protection for bot #'
                . $executeBot->id
                . ': connected exchange API key is missing.'
            );

            return false;
        }

        try {
            $adapter = $this->adapterForBot($executeBot);

            $ownershipError = $this->nativeProtectionOwnershipError($executeBot, $position, $adapter, $tracked);
            if ($ownershipError !== null) {
                throw new DomainException($ownershipError);
            }

            if (!method_exists($adapter, 'cancelProtectionOrders')) {
                Log::warning(
                    'Unable to clean tracked legacy native SL/TP protection for bot #'
                    . $executeBot->id
                    . ': targeted cancellation is unavailable.'
                );

                return false;
            }

            $response = $adapter->cancelProtectionOrders(
                $executeBot->exchangeApiKey,
                $tracked
            );

            if (($response['ok'] ?? false) !== true) {
                Log::warning(
                    'Tracked legacy native SL/TP cleanup failed for bot #'
                    . $executeBot->id
                    . ': '
                    . (string) ($response['message'] ?? 'Unknown cancellation error.')
                );

                return false;
            }

            $this->persistNativeProtectionState($position, []);

            return true;
        } catch (\Throwable $e) {
            Log::warning(
                'Tracked legacy native SL/TP cleanup failed for bot #'
                . $executeBot->id
                . ': '
                . $e->getMessage()
            );

            return false;
        }
    }
    /**
     * Only cancel Binance native Algo orders that are cryptographically
     * attributable by our deterministic client IDs to this exact position.
     * Do not trust arbitrary stored exchange Algo IDs as proof of ownership.
     *
     * Legacy/incomplete native state deliberately requires manual review.
     */
    protected function nativeProtectionOwnershipError(
        Bot $bot,
        ?BotPosition $position,
        object $adapter,
        array $protection
    ): ?string {
        $denied = 'Tracked native SL/TP protection identity cannot be verified; no exchange orders were cancelled.';

        if (!$position || !$position->exists || !$bot->exists
            || (int) $position->bot_id !== (int) $bot->getKey()
            || !$bot->exchangeApiKey
            || (int) $bot->exchangeApiKey->getKey() !== (int) $bot->exchange_api_key_id
        ) {
            return $denied;
        }

        $targetId = $position->bot_execution_target_id;
        if ($targetId !== null) {
            $target = $position->executionTarget;
            if (!$target
                || (int) $target->bot_id !== (int) $bot->getKey()
                || (int) $target->exchange_api_key_id !== (int) $bot->exchange_api_key_id
                || (int) ($bot->executionTargetId() ?? 0) !== (int) $targetId
            ) {
                return $denied;
            }
        } elseif ($bot->executionTargetId() !== null) {
            return $denied;
        }

        if (!$adapter instanceof BinanceFuturesAdapter
            || ($protection['provider'] ?? null) !== 'binance_futures_algo'
            || (isset($protection['release'])
                && $protection['release'] !== BinanceFuturesAdapter::NATIVE_PROTECTION_RELEASE)
            || (isset($protection['symbol'])
                && strtoupper((string) $protection['symbol']) !== strtoupper((string) $bot->symbol))
        ) {
            return $denied;
        }

        $ownerKey = 'pslp-' . substr(
            hash('sha256', (string) $bot->getKey() . ':' . (string) $position->getKey()),
            0,
            16
        );
        $storedOwnerKey = $protection['owner_key'] ?? null;
        if (!is_string($storedOwnerKey) || !hash_equals($ownerKey, $storedOwnerKey)) {
            return $denied;
        }

        $generation = $protection['generation'] ?? null;
        if (!is_int($generation) || $generation < 1) {
            return $denied;
        }

        $hasTrackedLeg = false;
        foreach (['stop_loss' => ['sl', 'STOP_MARKET'], 'take_profit' => ['tp', 'TAKE_PROFIT_MARKET']] as $kind => [$suffix, $expectedType]) {
            $leg = $protection[$kind] ?? null;
            if ($leg === null) {
                continue;
            }
            if (!is_array($leg)) {
                return $denied;
            }

            $hasTrackedLeg = true;
            $expectedClientId = substr(
                $ownerKey . '-' . $suffix . '-' . base_convert((string) $generation, 10, 36),
                0,
                36
            );
            $actualClientId = $leg['client_algo_id'] ?? null;
            if (!is_string($actualClientId)
                || !hash_equals($expectedClientId, $actualClientId)
                || (isset($leg['type']) && strtoupper((string) $leg['type']) !== $expectedType)
            ) {
                return $denied;
            }
        }

        return $hasTrackedLeg ? null : $denied;
    }

    public function cancelSlTpOrders(Bot $bot, ?BotPosition $position = null): array
    {
        if (!$bot->exchangeApiKey) {
            return [
                'ok' => false,
                'status' => 'failed',
                'message' => 'Connected exchange API key is missing.',
            ];
        }

        $adapter = $this->adapterForBot($bot);
        $position ??= BotPosition::query()
            ->where('bot_id', $bot->id)
            ->when($bot->executionTargetId(), fn ($query, $id) => $query->where('bot_execution_target_id', $id))
            ->whereNull('price_exit')
            ->whereNull('close_source')
            ->latest('id')
            ->first();
        $protection = $position ? $this->nativeProtectionState($position) : [];

        if ($protection !== []) {
            $ownershipError = $this->nativeProtectionOwnershipError($bot, $position, $adapter, $protection);
            if ($ownershipError !== null) {
                return [
                    'ok' => false,
                    'status' => 'failed',
                    'message' => $ownershipError,
                ];
            }
        }

        if (!$adapter->supportsNativeProtectionOrders() && $protection === []) {
            return [
                'ok' => true,
                'status' => 'application_only',
                'message' => 'This exchange uses Tradeless-managed SL/TP protection.',
            ];
        }

        try {
            if (method_exists($adapter, 'cancelProtectionOrders')) {
                if (!$position) {
                    return [
                        'ok' => true,
                        'status' => 'fulfilled',
                        'message' => 'No tracked native SL/TP protection requires cancellation.',
                    ];
                }

                if ($protection === []) {
                    // Untracked legacy exchange orders cannot be cancelled safely
                    // without risking unrelated/manual orders on the same symbol.
                    return [
                        'ok' => true,
                        'status' => 'fulfilled',
                        'message' => 'No tracked native SL/TP protection requires cancellation.',
                    ];
                }

                $response = $adapter->cancelProtectionOrders(
                    $bot->exchangeApiKey,
                    $protection
                );

                if (($response['ok'] ?? false) === true) {
                    $this->persistNativeProtectionState($position, []);
                } else {
                    Log::warning(
                        'Failed to cancel tracked native SL/TP orders for bot #' . $bot->id . ': '
                        . (string) ($response['message'] ?? 'Unknown native protection cancellation error.')
                    );
                }

                return $response;
            }

            // Legacy native protection cleanup must always be targeted.
            // Never cancel every order on the symbol because unrelated or
            // manually-created exchange orders may also exist there.
            if ($position && $this->nativeProtectionState($position) !== []) {
                return [
                    'ok' => false,
                    'status' => 'failed',
                    'message' => 'Tracked legacy native SL/TP protection cannot be cancelled safely because targeted cancellation is unavailable.',
                ];
            }

            return [
                'ok' => true,
                'status' => 'fulfilled',
                'message' => 'No tracked legacy native SL/TP protection requires cancellation.',
            ];
        } catch (\Throwable $e) {
            Log::warning('Failed to cancel SL/TP orders for bot #' . $bot->id . ': ' . $e->getMessage());

            return [
                'ok' => false,
                'status' => 'failed',
                'message' => $e->getMessage(),
            ];
        }

        return [
            'ok' => false,
            'status' => 'failed',
            'message' => 'The exchange does not provide a native SL/TP cancellation operation.',
        ];
    }

    public function retryTrackedProtectionCleanup(Bot $bot): array
    {
        $positions = BotPosition::query()
            ->with('executionTarget.exchangeApiKey.exchange')
            ->where('bot_id', $bot->id)
            ->when($bot->executionTargetId(), fn ($query, $id) => $query->where('bot_execution_target_id', $id))
            ->whereNotNull('native_protection')
            ->oldest('id')
            ->get();

        $failures = [];

        foreach ($positions as $position) {
            $executeBot = $bot;

            if ($position->bot_execution_target_id !== null) {
                $target = $position->executionTarget;

                if (!$target || (int) $target->bot_id !== (int) $bot->id) {
                    $failures[] = 'Protection position #' . $position->id . ' has no valid execution target.';
                    continue;
                }

                $executeBot = $bot->forExecutionTarget($target);
            }

            $cleanup = $this->cancelSlTpOrders($executeBot, $position);

            if (($cleanup['ok'] ?? false) !== true) {
                $failures[] = 'Position #' . $position->id . ': '
                    . (string) ($cleanup['message'] ?? 'Tracked protection cleanup failed.');
            }
        }

        if ($failures !== []) {
            return [
                'ok' => false,
                'status' => 'failed',
                'message' => implode(' ', $failures),
            ];
        }

        return [
            'ok' => true,
            'status' => 'fulfilled',
            'message' => 'No tracked native SL/TP protection requires cleanup.',
        ];
    }

    public function reconcileAfterPositionScale(Bot $slTpConfig, BotPosition $position, ?Bot $targetBot = null): array
    {
        $executeBot = $targetBot ?? $slTpConfig;

        if (!$this->resolveEffectiveConfiguration($slTpConfig, $position)) {
            return [
                'status' => 'ok',
                'message' => 'No SL/TP configuration requires reconciliation.',
            ];
        }

        if (!$this->effectiveConfigurationHasValidTriggerPrices($slTpConfig, $position)) {
            return [
                'status' => 'degraded',
                'message' => 'SL/TP configuration cannot produce a valid trigger price for the scaled position.',
            ];
        }

        if (!$this->prepareApplicationOwnedProtection($slTpConfig, $position, $executeBot)) {
            return [
                'status' => 'degraded',
                'message' => 'Tracked legacy exchange-native SL/TP protection could not be removed safely.',
            ];
        }

        return [
            'status' => 'application_only',
            'message' => 'Tradeless-managed SL/TP remains active after Scale-In. No exchange-native TP/SL orders were created.',
        ];
    }
    protected function syncTrackedNativeProtection(
        object $adapter,
        Bot $executeBot,
        BotPosition $position,
        bool $forceReplace,
        array $protection
    ): ?array {
        if (!method_exists($adapter, 'syncProtectionOrders')) {
            return null;
        }

        $existing = $this->nativeProtectionState($position);
        if ($existing !== []) {
            $ownershipError = $this->nativeProtectionOwnershipError($executeBot, $position, $adapter, $existing);
            if ($ownershipError !== null) {
                return [
                    'ok' => false,
                    'status' => 'failed',
                    'message' => $ownershipError,
                ];
            }
        }

        $result = $adapter->syncProtectionOrders($executeBot->exchangeApiKey, [
            'symbol' => $executeBot->symbol,
            'owner_key' => 'pslp-' . substr(
                hash('sha256', (string) $executeBot->id . ':' . (string) $position->id),
                0,
                16
            ),
            'existing' => $existing,
            'stop_loss' => $protection['stop_loss'],
            'take_profit' => $protection['take_profit'],
            'force_replace' => $forceReplace,
        ]);

        $state = data_get($result, 'data.protection');
        if (is_array($state)) {
            $this->persistNativeProtectionState($position, $state);
            $this->recordNativeProtectionSynchronization(
                $executeBot,
                $position,
                $existing,
                $state,
                $result
            );
        }

        return $result;
    }

    protected function recordNativeProtectionSynchronization(
        Bot $bot,
        BotPosition $position,
        array $before,
        array $after,
        array $result
    ): void {
        if (($result['ok'] ?? false) !== true
            || ($after['status'] ?? null) !== 'ok'
            || !$this->nativeProtectionStateChanged($before, $after)
        ) {
            return;
        }

        $httpStatuses = [];
        foreach ((array) data_get($result, 'data.responses', []) as $response) {
            if (!is_array($response)) {
                continue;
            }

            $httpStatus = (int) ($response['http_status'] ?? 0);
            if ($httpStatus > 0) {
                $httpStatuses[] = $httpStatus;
            }
        }

        $httpStatuses = array_values(array_unique($httpStatuses));
        $httpSuffix = $httpStatuses !== []
            ? ' Exchange response' . (count($httpStatuses) > 1 ? 's' : '')
                . ': HTTP ' . implode('/', $httpStatuses) . '.'
            : '';

        $legs = [];
        if (is_array($after['stop_loss'] ?? null)) {
            $legs[] = 'Stop Loss';
        }
        if (is_array($after['take_profit'] ?? null)) {
            $legs[] = 'Take Profit';
        }

        $label = $legs === []
            ? 'SL/TP'
            : implode(' + ', $legs);

        BotHistory::create([
            'bot_id' => $bot->id,
            'bot_execution_target_id' => $position->bot_execution_target_id,
            'bot_position_id' => $position->id,
            'type' => 'status',
            'name' => 'sl_tp_native_protection_synchronized',
            'description' => 'Native ' . $label . ' protection synchronized successfully.' . $httpSuffix,
            'pnl' => 0,
        ]);
    }

    protected function nativeProtectionStateChanged(array $before, array $after): bool
    {
        return (string) ($before['provider'] ?? '') !== (string) ($after['provider'] ?? '')
            || (string) ($before['fingerprint'] ?? '') !== (string) ($after['fingerprint'] ?? '')
            || (int) ($before['generation'] ?? 0) !== (int) ($after['generation'] ?? 0)
            || (string) ($before['status'] ?? '') !== (string) ($after['status'] ?? '');
    }

    protected function nativeProtectionOrderParams(
        object $adapter,
        Bot $executeBot,
        Bot $slTpConfig,
        BotPosition $position
    ): array {
        $effective = $this->resolveEffectiveConfiguration($slTpConfig, $position);
        $stopLossPrice = (($effective['stop_loss_type'] ?? null)
            && (float) ($effective['stop_loss_value'] ?? 0) > 0)
            ? $this->calculateSlTriggerPrice($slTpConfig, $position)
            : null;
        $takeProfitPrice = (($effective['take_profit_type'] ?? null)
            && (float) ($effective['take_profit_value'] ?? 0) > 0)
            ? $this->calculateTpTriggerPrice($slTpConfig, $position)
            : null;

        if ($stopLossPrice === null && $takeProfitPrice === null) {
            return ['ok' => true, 'stop_loss' => null, 'take_profit' => null];
        }

        $symbolInfo = $adapter->symbolInfo(
            $executeBot->symbol,
            $executeBot->exchangeApiKey->is_live ? 'live' : 'testnet'
        );
        $quantityFilter = $this->orderRules->quantityFilter($symbolInfo);
        $priceFilter = $this->orderRules->priceFilter($symbolInfo);

        if ((float) ($quantityFilter['stepSize'] ?? 0) <= 0
            || (float) ($priceFilter['tickSize'] ?? 0) <= 0
        ) {
            return [
                'ok' => false,
                'message' => 'Unable to load exchange quantity and price rules before replacing native SL/TP protection.',
            ];
        }

        $quantity = $this->orderRules->formatQuantity((float) $position->contracts, $symbolInfo);
        $stopLossPrice = $stopLossPrice !== null
            ? $this->orderRules->formatPrice($stopLossPrice, $symbolInfo)
            : null;
        $takeProfitPrice = $takeProfitPrice !== null
            ? $this->orderRules->formatPrice($takeProfitPrice, $symbolInfo)
            : null;

        if ((float) $quantity <= 0
            || ($stopLossPrice !== null && (float) $stopLossPrice <= 0)
            || ($takeProfitPrice !== null && (float) $takeProfitPrice <= 0)
        ) {
            return [
                'ok' => false,
                'message' => 'Native SL/TP quantity or trigger price is below the exchange symbol minimum after precision formatting.',
            ];
        }

        $side = $position->side === 'buy' ? 'SELL' : 'BUY';
        $order = fn (string $stopPrice): array => [
            'symbol' => $executeBot->symbol,
            'side' => $side,
            'quantity' => $quantity,
            'stopPrice' => $stopPrice,
        ];

        return [
            'ok' => true,
            'stop_loss' => $stopLossPrice !== null ? $order($stopLossPrice) : null,
            'take_profit' => $takeProfitPrice !== null ? $order($takeProfitPrice) : null,
        ];
    }

    protected function nativeProtectionState(BotPosition $position): array
    {
        $raw = $position->getAttribute('native_protection');

        if (is_array($raw)) {
            return $raw;
        }

        if (!is_string($raw) || trim($raw) === '') {
            return [];
        }

        $decoded = json_decode($raw, true);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * Return only open positions that inherit the shared bot configuration.
     */
    protected function inheritingOpenPositions(Bot $bot): array
    {
        if (!$bot->exists) {
            $position = $bot->relationLoaded('activePosition')
                ? $bot->getRelation('activePosition')
                : null;

            return $position && $position->sl_tp_config === null ? [$position] : [];
        }

        if ($bot->executionTargets()->exists()) {
            return $bot->executionTargets()
                ->with('activePosition')
                ->get()
                ->pluck('activePosition')
                ->filter(fn ($position) => $position && $position->sl_tp_config === null)
                ->values()
                ->all();
        }

        $position = $bot->activePosition()->first();

        return $position && $position->sl_tp_config === null ? [$position] : [];
    }

    protected function effectiveConfigurationHasValidTriggerPrices(Bot $bot, BotPosition $position): bool
    {
        $effective = $this->resolveEffectiveConfiguration($bot, $position);

        if (!$effective) {
            return false;
        }

        foreach ([
            'stop_loss' => fn () => $this->calculateSlTriggerPrice($bot, $position),
            'take_profit' => fn () => $this->calculateTpTriggerPrice($bot, $position),
        ] as $prefix => $calculate) {
            if (($effective[$prefix . '_type'] ?? null) !== null
                && (float) ($effective[$prefix . '_value'] ?? 0) > 0
                && $calculate() === null
            ) {
                return false;
            }
        }

        return true;
    }

    protected function persistNativeProtectionState(BotPosition $position, array $state): void
    {
        $position->setAttribute(
            'native_protection',
            $state === [] ? null : json_encode($state, JSON_UNESCAPED_SLASHES)
        );
        $position->save();
    }

    /**
     * ROI estimates are based on initial margin leverage, not market-price percent.
     * Use the leverage recorded at entry, then the position's exchange target,
     * then the position's own bot (important for children), never the parent
     * configuration's leverage when the copier has its own account settings.
     */
    public function effectiveLeverage(Bot $bot, BotPosition $position): int
    {
        // An old/inconsistent snapshot must not turn Spot ROI into a
        // leveraged Futures calculation. Spot is always treated as 1x.
        $positionAccount = $position->executionTarget?->exchangeApiKey
            ?? $position->bot?->exchangeApiKey
            ?? $bot->exchangeApiKey;
        if ($positionAccount && BotMarketTypeResolver::isSpotAccount($positionAccount)) {
            return 1;
        }

        $entryLeverage = data_get($position->opening_data,
            BotPositionSlTpDisplaySnapshotService::ENTRY_LEVERAGE_KEY);
        if (is_numeric($entryLeverage) && (float) $entryLeverage >= 1) {
            return max(1, (int) $entryLeverage);
        }

        $target = $position->executionTarget;
        if ($target) {
            return $this->normalizedAccountLeverage($target->exchangeApiKey, (int) $target->leverage);
        }

        $positionBot = $position->bot;
        $reference = $positionBot ?? $bot;
        return $this->normalizedAccountLeverage($reference->exchangeApiKey, (int) $reference->leverage);
    }

    private function normalizedAccountLeverage(?\App\Models\ExchangeApiKey $account, int $leverage): int
    {
        return BotMarketTypeResolver::isSpotAccount($account) ? 1 : max(1, $leverage);
    }

    private function configuredMinimumLeverage(Bot $bot): int
    {
        $minimum = $this->normalizedAccountLeverage($bot->exchangeApiKey, (int) $bot->leverage);
        if (!$bot->exists) {
            return $minimum;
        }

        foreach ($bot->enabledExecutionTargets()->with('exchangeApiKey.exchange')->get() as $target) {
            $minimum = min($minimum, $this->normalizedAccountLeverage(
                $target->exchangeApiKey, (int) $target->leverage));
        }

        return $minimum;
    }

    public function calculateSlTriggerPrice(Bot $bot, BotPosition $position): ?float
    {
        $entryPrice = (float) $position->price_entry;
        if ($entryPrice <= 0) {
            return null;
        }

        $effective = $this->resolveEffectiveConfiguration($bot, $position);
        $slValue = (float) ($effective['stop_loss_value'] ?? 0);
        if ($slValue <= 0) {
            return null;
        }

        $contracts = (float) $position->contracts;
        $isLong = $this->isLongPosition($position);

        $triggerPrice = match ($effective['stop_loss_type'] ?? null) {
            'percentage' => $isLong
                ? round($entryPrice * (1 - $slValue / 100), 8)
                : round($entryPrice * (1 + $slValue / 100), 8),
            'roi_percentage' => $isLong
                ? round($entryPrice * (1 - $slValue / (100 * $this->effectiveLeverage($bot, $position))), 8)
                : round($entryPrice * (1 + $slValue / (100 * $this->effectiveLeverage($bot, $position))), 8),

            'fixed_usdt' => $contracts > 0
                ? (
                    $isLong
                        ? round($entryPrice - ($slValue / $contracts), 8)
                        : round($entryPrice + ($slValue / $contracts), 8)
                )
                : null,

            'target_price' => $this->isTargetPriceDirectionallyValid(
                $slValue,
                $entryPrice,
                $isLong,
                true
            )
                ? round($slValue, 8)
                : null,

            default => null,
        };

        return $triggerPrice !== null && $triggerPrice > 0
            ? $triggerPrice
            : null;
    }

    public function calculateTpTriggerPrice(Bot $bot, BotPosition $position): ?float
    {
        $entryPrice = (float) $position->price_entry;
        if ($entryPrice <= 0) {
            return null;
        }

        $effective = $this->resolveEffectiveConfiguration($bot, $position);
        $tpValue = (float) ($effective['take_profit_value'] ?? 0);
        if ($tpValue <= 0) {
            return null;
        }

        $contracts = (float) $position->contracts;
        $isLong = $this->isLongPosition($position);

        $triggerPrice = match ($effective['take_profit_type'] ?? null) {
            'percentage' => $isLong
                ? round($entryPrice * (1 + $tpValue / 100), 8)
                : round($entryPrice * (1 - $tpValue / 100), 8),
            'roi_percentage' => $isLong
                ? round($entryPrice * (1 + $tpValue / (100 * $this->effectiveLeverage($bot, $position))), 8)
                : round($entryPrice * (1 - $tpValue / (100 * $this->effectiveLeverage($bot, $position))), 8),

            'fixed_usdt' => $contracts > 0
                ? (
                    $isLong
                        ? round($entryPrice + ($tpValue / $contracts), 8)
                        : round($entryPrice - ($tpValue / $contracts), 8)
                )
                : null,

            'target_price' => $this->isTargetPriceDirectionallyValid(
                $tpValue,
                $entryPrice,
                $isLong,
                false
            )
                ? round($tpValue, 8)
                : null,

            default => null,
        };

        return $triggerPrice !== null && $triggerPrice > 0
            ? $triggerPrice
            : null;
    }

    protected function adapterForBot(Bot $bot)
    {
        if ($bot->executionTargetId() === null && $bot->symbolRecord?->exchange) {
            return $this->exchangeManager->driverForExchangeName($bot->symbolRecord->exchange->name);
        }

        return $this->exchangeManager->forAccount($bot->exchangeApiKey);
    }
}
