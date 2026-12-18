<?php

namespace App\Services\TradingBots;

use Carbon\Carbon;
use App\Jobs\ReconcileScaleInProtection;
use App\Jobs\SyncClosedBotPosition;
use App\Models\Bot;
use App\Models\BotCumulativePnl;
use App\Models\BotHistory;
use App\Models\BotOrderExecution;
use App\Models\BotPosition;
use App\Models\BotScaleInExecution;
use App\Services\Exchanges\Contracts\ExchangeAdapter;
use App\Services\Exchanges\ExchangeCapabilityService;
use App\Services\Exchanges\ExchangeLabelService;
use App\Services\Exchanges\ExchangeManager;
use App\Services\Exchanges\ExchangeOrderRulesService;
use App\Services\Exchanges\ExchangeSettingsService;
use App\Services\Exchanges\Support\NormalizedExchangeData;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class BotOrderExecutionService
{
    private const REOPEN_COOLDOWN_SECONDS = 5;

    private ExchangeCapabilityService $exchangeCapabilities;
    private ExchangeOrderRulesService $orderRules;
    private ExchangeLabelService $exchangeLabels;
    private BotSensitiveDataRedactor $redactor;
    private BotCopyTradeExecutionService $copyService;
    private BotSlTpService $slTpService;
    private BotMarginModeService $marginModes;
    private ExchangeSettingsService $exchangeSettings;
    private BotInitialMarginHistoryService $initialMarginHistory;
    private BotPlanAccessService $planAccess;
    private BotPositionMetricsProjectionService $positionMetrics;
    private SpotOrderAccountingService $spotAccounting;
    private BotPositionCloseSyncService $positionCloseSync;

    public function __construct(
        private ExchangeManager $exchangeManager,
        private BotSettingsService $settings,
        ?ExchangeCapabilityService $exchangeCapabilities = null,
        ?ExchangeOrderRulesService $orderRules = null,
        ?ExchangeLabelService $exchangeLabels = null,
        ?BotSensitiveDataRedactor $redactor = null,
        ?BotCopyTradeExecutionService $copyService = null,
        ?BotSlTpService $slTpService = null,
        ?BotMarginModeService $marginModes = null,
        ?ExchangeSettingsService $exchangeSettings = null,
        ?BotInitialMarginHistoryService $initialMarginHistory = null,
        ?BotPlanAccessService $planAccess = null,
        ?BotPositionMetricsProjectionService $positionMetrics = null,
        ?SpotOrderAccountingService $spotAccounting = null,
        ?BotPositionCloseSyncService $positionCloseSync = null
    ) {
        $this->exchangeCapabilities = $exchangeCapabilities ?? new ExchangeCapabilityService();
        $this->exchangeLabels = $exchangeLabels ?? new ExchangeLabelService();
        $this->orderRules = $orderRules ?? new ExchangeOrderRulesService($this->exchangeCapabilities, $this->exchangeLabels);
        $this->redactor = $redactor ?? new BotSensitiveDataRedactor();
        $this->copyService = $copyService ?? app(BotCopyTradeExecutionService::class);
        $this->slTpService = $slTpService ?? app(BotSlTpService::class);
        $this->marginModes = $marginModes ?? new BotMarginModeService($this->exchangeManager, $this->exchangeCapabilities);
        $this->exchangeSettings = $exchangeSettings ?? app(ExchangeSettingsService::class);
        $this->initialMarginHistory = $initialMarginHistory ?? app(BotInitialMarginHistoryService::class);
        $this->planAccess = $planAccess ?? app(BotPlanAccessService::class);
        $this->positionMetrics = $positionMetrics ?? app(BotPositionMetricsProjectionService::class);
        $this->spotAccounting = $spotAccounting ?? app(SpotOrderAccountingService::class);
        $this->positionCloseSync = $positionCloseSync
            ?? new BotPositionCloseSyncService($this->exchangeManager, $this->redactor, $this->spotAccounting);
    }

    public function execute(Bot $bot, object $event): array
    {
        // Phase 9A: an existing durable OPEN must be resumed before a same-direction
        // TradingView retry can be reclassified as a Scale-In.
        $existingOpenExecution = $this->existingOpenExecution($bot, $event);
        if (!$existingOpenExecution) {
            $event = $this->scaleInEventWhenEligible($bot, $event);
        }

        $blockingScaleIn = $this->blockingScaleInExecution($bot, $event);

        if ($blockingScaleIn) {
            $queuedAction = isset($event->bot_webhook_event_id) || !empty($event->propagation);
            $message = 'Another order is already being processed: a Scale-In is awaiting exchange confirmation. '
                . 'Other position mutations are paused until reconciliation completes.';

            return $this->result($queuedAction ? 'pending' : 'ignored', $message, [
                'scale_in_execution_key' => $blockingScaleIn->execution_key,
            ]);
        }

        if ($bot->is_child_bot
            && $event->action !== 'close'
            && $event->action !== 'close_only'
            && empty($event->propagation)
        ) {
            return [
                'status' => 'ignored',
                'message' => 'Child bots cannot open or reverse positions directly. Only propagation from parent bot is allowed.',
            ];
        }

        $lock = Cache::lock('bot_execution_' . $bot->id, 60);

        if (!$lock->get()) {
            return [
                'status' => 'ignored',
                'message' => 'Another order is already being processed for this bot. Retry in a moment.',
            ];
        }

        try {
            if ($event->action === 'close_only' && isset($event->expected_position_id)) {
                $existingCloseExecution = $this->existingCloseExecution($bot, $event);

                if ($existingCloseExecution) {
                    if ($existingCloseExecution->bot_position_id === null
                        || (int) $existingCloseExecution->bot_position_id !== (int) $event->expected_position_id
                    ) {
                        return $this->result(
                            'ignored',
                            'The scheduled close execution does not match the originally selected position.'
                        );
                    }
                } else {
                    $activePositionId = $bot->activePosition()->value('id');

                    if (!$activePositionId
                        || (int) $activePositionId !== (int) $event->expected_position_id
                    ) {
                        return $this->result(
                            'ignored',
                            'The scheduled close position changed before execution.'
                        );
                    }
                }
            }

            if ($event->action === 'close' && isset($event->expected_position_id)) {
                $existingCloseExecution = $this->existingCloseExecution($bot, $event);

                if ($existingCloseExecution) {
                    if ($existingCloseExecution->bot_position_id === null
                        || (int) $existingCloseExecution->bot_position_id !== (int) $event->expected_position_id
                    ) {
                        return $this->result(
                            'ignored',
                            'The system CLOSE execution does not match the originally selected position.'
                        );
                    }
                } else {
                    $activePositionId = $bot->activePosition()->value('id');

                    if (!$activePositionId
                        || (int) $activePositionId !== (int) $event->expected_position_id
                    ) {
                        return $this->result(
                            'ignored',
                            'The system CLOSE position changed before execution.'
                        );
                    }
                }
            }

            return match ($event->action) {
                'close' => $this->executeCloseFlow($bot, $event),
                'close_only' => $this->executeCloseFlow($bot, $event, false),
                'reverse' => $this->executeReverseFlow($bot, $event),
                'scale_in' => $this->executeScaleInFlow($bot, $event),
                default => $this->executeOpenFlow($bot, $event),
            };
        } finally {
            $lock->release();
        }
    }

    /**
     * Reconcile the currently tracked local position against the exchange.
     *
     * The exchange is authoritative for whether the position still exists.
     * Tradeless remains authoritative for TP/SL trigger evaluation and CLOSE
     * execution.
     */
    public function reconcileAuthoritativeOpenPosition(Bot $bot): array
    {
        $position = $bot->activePosition()->first();

        if (!$position) {
            return [
                'status' => 'no_local_position',
                'position_id' => null,
            ];
        }

        if (!$bot->exchangeApiKey) {
            return [
                'status' => 'failed',
                'position_id' => (int) $position->id,
                'message' => 'Connected exchange API key is missing.',
            ];
        }

        try {
            $adapter = $this->adapterForBot($bot);
            $positionResponse = $adapter->position(
                $bot->exchangeApiKey,
                $bot->symbol
            );

            if (($positionResponse['ok'] ?? true) === false) {
                return [
                    'status' => 'failed',
                    'position_id' => (int) $position->id,
                    'message' => $this->exchangeFailureMessage(
                        'Unable to verify the authoritative exchange position.',
                        $positionResponse['message'] ?? null
                    ),
                ];
            }

            $positionAmount = $this->normalizedPositionQuantity(
                $positionResponse
            );

            if ($this->isSpotBot($bot) && $positionAmount !== 0.0) {
                $mode = $this->modeForBot($bot);
                $symbolInfo = $adapter->symbolInfo($bot->symbol, $mode);
                $spotPrice = $this->orderRules->minNotional($symbolInfo) > 0
                    ? $adapter->latestPrice($bot->symbol, $mode)
                    : null;

                $positionAmount = $this->normalizeSpotPositionAmount(
                    $positionAmount,
                    $symbolInfo,
                    is_numeric($spotPrice) ? (float) $spotPrice : null
                );
            }

            // Avoid closing local state from a single transient flat response.
            if ($positionAmount === 0.0) {
                $recheckResponse = $adapter->position(
                    $bot->exchangeApiKey,
                    $bot->symbol
                );

                if (($recheckResponse['ok'] ?? true) === false) {
                    return [
                        'status' => 'failed',
                        'position_id' => (int) $position->id,
                        'message' => $this->exchangeFailureMessage(
                            'Unable to confirm the authoritative exchange position.',
                            $recheckResponse['message'] ?? null
                        ),
                    ];
                }

                $recheckAmount = $this->normalizedPositionQuantity(
                    $recheckResponse
                );

                if ($this->isSpotBot($bot) && $recheckAmount !== 0.0) {
                    $mode = $this->modeForBot($bot);
                    $symbolInfo = $symbolInfo
                        ?? $adapter->symbolInfo($bot->symbol, $mode);

                    if (!isset($spotPrice)
                        && $this->orderRules->minNotional($symbolInfo) > 0
                    ) {
                        $spotPrice = $adapter->latestPrice(
                            $bot->symbol,
                            $mode
                        );
                    }

                    $recheckAmount = $this->normalizeSpotPositionAmount(
                        $recheckAmount,
                        $symbolInfo,
                        isset($spotPrice) && is_numeric($spotPrice)
                            ? (float) $spotPrice
                            : null
                    );
                }

                if ($recheckAmount === 0.0) {
                    $closeSource = $this->detectExchangeCloseSource(
                        $recheckResponse
                    );

                    $closeReason = $this->reconcileLocallyClosedPosition(
                        $bot,
                        $position,
                        $recheckResponse,
                        $closeSource
                    );

                    return [
                        'status' => 'reconciled_closed',
                        'position_id' => (int) $position->id,
                        'close_source' => $closeSource,
                        'close_reason' => $closeReason,
                    ];
                }

                $positionResponse = $recheckResponse;
                $positionAmount = $recheckAmount;
            }

            $exchangePositionType = $this->isSpotBot($bot)
                ? 'long'
                : ($positionAmount < 0 ? 'short' : 'long');

            $localPositionType = strtolower(
                (string) $position->type
            );

            if ($exchangePositionType !== $localPositionType) {
                return [
                    'status' => 'direction_mismatch',
                    'position_id' => (int) $position->id,
                    'local_position_type' => $localPositionType,
                    'exchange_position_type' => $exchangePositionType,
                    'message' => 'Exchange position direction no longer matches the local active position.',
                ];
            }

            return [
                'status' => 'open',
                'position_id' => (int) $position->id,
                'position_type' => $exchangePositionType,
                'quantity' => abs((float) $positionAmount),
            ];
        } catch (\Throwable $exception) {
            return [
                'status' => 'failed',
                'position_id' => (int) $position->id,
                'message' => $exception->getMessage(),
            ];
        }
    }

    public function executeManualClose(
        Bot $bot,
        bool $propagateToChildren = true,
        ?string $executionReference = null
    ): array {
        return $this->execute($bot, (object) [
            'action' => 'close',
            'side' => null,
            'position_type' => null,
            'source' => BotPosition::CLOSE_SOURCE_MANUAL_UI,
            'propagate_to_children' => $propagateToChildren,
            'order_execution_reference' => $executionReference !== null
                ? trim($executionReference)
                : null,
        ]);
    }

    public function executeManualScaleIn(Bot $bot, string $executionReference, float $marginPercentage): array
    {
        $position = $bot->activePosition()->first();
        $positionType = strtolower((string) ($position?->type ?? ''));

        return $this->execute($bot, (object) [
            'action' => 'scale_in',
            'side' => $positionType === 'short' ? 'sell' : 'buy',
            'position_type' => $positionType,
            'source' => BotPosition::CLOSE_SOURCE_MANUAL_UI,
            'activity_source' => BotHistory::SOURCE_MANUAL,
            'manual_scale_in_reference' => trim($executionReference),
            'manual_scale_in_percentage' => $marginPercentage,
        ]);
    }

    public function reconcileScaleInProtection(int $executionId): bool
    {
        $execution = BotScaleInExecution::query()
            ->with(['bot.exchangeApiKey', 'bot.parentBot', 'position'])
            ->find($executionId);

        if (!$execution || !$execution->bot || !$execution->position || $execution->status !== BotScaleInExecution::STATUS_FILLED) {
            return true;
        }

        if (in_array($execution->protection_status, [
            BotScaleInExecution::PROTECTION_OK,
            BotScaleInExecution::PROTECTION_APPLICATION_ONLY,
        ], true)) {
            return true;
        }

        $activePositionId = $execution->bot->activePosition()->value('id');
        if ((int) $activePositionId !== (int) $execution->position->id) {
            $request = (array) $execution->request_payload;
            $request['protection_status'] = BotScaleInExecution::PROTECTION_OK;
            $request['protection_message'] = 'Position is no longer active; SL/TP reconciliation was skipped.';
            $request['protection_checked_at'] = now()->toIso8601String();
            $execution->forceFill([
                'protection_status' => BotScaleInExecution::PROTECTION_OK,
                'request_payload' => $request,
            ])->save();

            return true;
        }

        return $this->applyScaleInProtection($execution->bot, $execution->position, $execution);
    }

    public function reconcilePendingScaleIn(int $executionId): bool
    {
        $execution = BotScaleInExecution::query()
            ->with(['bot.exchangeApiKey.exchange', 'bot.parentBot', 'position'])
            ->find($executionId);

        if (!$execution || in_array($execution->status, [
            BotScaleInExecution::STATUS_FILLED,
            BotScaleInExecution::STATUS_FAILED,
        ], true)) {
            return true;
        }

        $bot = $execution->bot;
        if (!$bot) {
            $execution->forceFill([
                'status_message' => 'Scale-In reconciliation is waiting for its bot record.',
            ])->save();

            return false;
        }

        $lock = Cache::lock('bot_execution_' . $bot->id, 60);
        if (!$lock->get()) {
            return false;
        }

        try {
            $execution = BotScaleInExecution::query()
                ->with(['bot.exchangeApiKey.exchange', 'bot.parentBot', 'position'])
                ->find($executionId);

            if (!$execution || in_array($execution->status, [
                BotScaleInExecution::STATUS_FILLED,
                BotScaleInExecution::STATUS_FAILED,
            ], true)) {
                return true;
            }

            $bot = $execution->bot;
            $position = $execution->position;
            if (!$bot || !$position || !$bot->exchangeApiKey) {
                if ($execution->status === BotScaleInExecution::STATUS_PREPARED
                    && $this->preparedScaleInRecoveryReady($execution)
                ) {
                    $execution->forceFill([
                        'status' => BotScaleInExecution::STATUS_FAILED,
                        'status_message' => 'Prepared Scale-In expired before submission; no exchange order was sent.',
                    ])->save();

                    return true;
                }

                $execution->forceFill([
                    'status_message' => 'Scale-In reconciliation is waiting for its bot, position, and exchange account records.',
                ])->save();

                return false;
            }

            if ($execution->status === BotScaleInExecution::STATUS_PREPARED) {
                if (!$this->preparedScaleInRecoveryReady($execution)) {
                    return false;
                }

                $this->failScaleInExecution(
                    $bot,
                    $position,
                    $execution,
                    'Prepared Scale-In expired before submission; no exchange order was sent.'
                );

                return true;
            }

            $activePositionId = $bot->activePosition()->value('id');
            if ((int) $activePositionId !== (int) $position->id) {
                $execution->forceFill([
                    'status_message' => 'Scale-In exchange outcome remains unresolved after its original position changed. Manual exchange review is required.',
                ])->save();

                return false;
            }

            $request = (array) $execution->request_payload;
            $event = (object) array_filter([
                'action' => 'scale_in',
                'side' => $request['side'] ?? null,
                'position_type' => $execution->position_type,
                'source' => $execution->source,
                'activity_source' => $request['activity_source'] ?? null,
                'bot_webhook_event_id' => $execution->bot_webhook_event_id,
                'propagate_to_children' => true,
            ], static fn ($value) => $value !== null && $value !== '');
            $adapter = $this->adapterForBot($bot);

            // submitted/unknown orders are read-only reconciled by their
            // stable client order ID; never place a replacement order.
            $this->reconcileScaleInExecution($bot, $position, $event, $execution, $adapter);

            return in_array($execution->fresh()->status, [
                BotScaleInExecution::STATUS_FILLED,
                BotScaleInExecution::STATUS_FAILED,
            ], true);
        } finally {
            $lock->release();
        }
    }

    protected function preparedScaleInRecoveryReady(BotScaleInExecution $execution): bool
    {
        // ponytail: The 2-minute grace intentionally exceeds the 60-second bot mutation lock.
        // If the mutation lock/request timeout grows, raise this grace with it.
        return $execution->created_at !== null
            && $execution->created_at->lte(now()->subMinutes(2));
    }

    public function hasDegradedScaleInProtection(Bot $bot, ?BotPosition $position = null): bool
    {
        $position = $position ?? $bot->activePosition()->first();

        if (!$position) {
            return false;
        }

        return BotScaleInExecution::query()
            ->where('bot_id', $bot->id)
            ->where('bot_position_id', $position->id)
            ->where('status', BotScaleInExecution::STATUS_FILLED)
            ->where('protection_status', BotScaleInExecution::PROTECTION_DEGRADED)
            ->exists();
    }

    public function executeScheduledOpen(
        Bot $bot,
        string $positionType,
        ?array $slTpConfig = null,
        ?int $scheduledActionId = null
    ): array {
        return $this->executeManualOpen(
            $bot,
            $positionType,
            BotHistory::SOURCE_SCHEDULED_ACTION,
            $slTpConfig,
            $scheduledActionId !== null && $scheduledActionId > 0
                ? 'scheduled-action:' . $scheduledActionId
                : null
        );
    }

    public function executeScheduledClose(
        Bot $bot,
        int $expectedPositionId,
        ?int $scheduledActionId = null
    ): array {
        return $this->execute($bot, (object) [
            'action' => 'close_only',
            'side' => null,
            'position_type' => null,
            'source' => BotPosition::CLOSE_SOURCE_SCHEDULED_ACTION,
            'propagate_to_children' => true,
            'close_reason' => 'scheduled_action',
            'expected_position_id' => $expectedPositionId,
            'order_execution_reference' => $scheduledActionId !== null && $scheduledActionId > 0
                ? 'scheduled-action:' . $scheduledActionId
                : null,
        ]);
    }

    public function executeManualOpen(
        Bot $bot,
        string $positionType,
        string $activitySource = BotHistory::SOURCE_MANUAL,
        ?array $slTpConfig = null,
        ?string $executionReference = null
    ): array
    {
        $positionType = strtolower(trim($positionType));

        if ($bot->is_child_bot) {
            return $this->result('ignored', 'Child bots cannot open positions directly. They follow the parent bot actions.');
        }

        if (!$bot->isActive()) {
            return $this->result('ignored', 'Bot must be active before opening a position.');
        }

        if ($bot->isAwaitingFlat()) {
            return $this->result('ignored', 'The inherited exchange position must close before this bot can open a new position.');
        }

        if (!in_array($positionType, ['long', 'short'], true)) {
            return $this->result('failed', 'Position type must be long or short.');
        }

        if ($this->isSpotBot($bot) && $positionType === 'short') {
            return $this->result('failed', 'Spot bots can only open long positions.');
        }

        if (!$bot->exchangeApiKey) {
            return $this->result('failed', 'Connected exchange API key is missing.');
        }

        $mode = $bot->exchangeApiKey->is_live
            ? ExchangeSettingsService::MODE_LIVE
            : ExchangeSettingsService::MODE_TESTNET;

        if (!$this->exchangeSettings->canExecuteInMode($bot->exchangeApiKey, $mode)) {
            return $this->result(
                'failed',
                $this->exchangeSettings->executionDisabledMessage($bot->exchangeApiKey, $mode)
            );
        }

        return $this->execute($bot, (object) [
            'action' => 'open',
            'side' => $positionType === 'short' ? 'sell' : 'buy',
            'position_type' => $positionType,
            'source' => $activitySource === BotHistory::SOURCE_SCHEDULED_ACTION
                ? BotPosition::CLOSE_SOURCE_SCHEDULED_ACTION
                : BotPosition::CLOSE_SOURCE_MANUAL_UI,
            'activity_source' => $activitySource,
            'sl_tp_config' => $slTpConfig,
            'order_execution_reference' => $executionReference !== null
                ? trim($executionReference)
                : null,
        ]);
    }

    protected function blockingScaleInExecution(Bot $bot, object $event): ?BotScaleInExecution
    {
        $execution = BotScaleInExecution::query()
            ->where('bot_id', $bot->id)
            ->whereIn('status', [
                BotScaleInExecution::STATUS_PREPARED,
                BotScaleInExecution::STATUS_SUBMITTED,
                BotScaleInExecution::STATUS_UNKNOWN,
            ])
            ->oldest('id')
            ->first();

        if (!$execution || ($event->action ?? null) !== 'scale_in') {
            return $execution;
        }

        $eventExecutionKey = $this->scaleInExecutionKey($bot, $event);

        return $eventExecutionKey !== null && hash_equals($execution->execution_key, $eventExecutionKey)
            ? null
            : $execution;
    }

    protected function scaleInEventWhenEligible(Bot $bot, object $event): object
    {
        if (
            ($event->action ?? null) !== 'open'
            || ($event->source ?? null) !== BotPosition::CLOSE_SOURCE_BOT_SIGNAL
        ) {
            return $event;
        }

        if (isset($event->bot_webhook_event_id)
            && BotScaleInExecution::query()->where('bot_webhook_event_id', (int) $event->bot_webhook_event_id)->exists()
        ) {
            $scaleEvent = clone $event;
            $scaleEvent->action = 'scale_in';

            return $scaleEvent;
        }

        if (
            !(bool) $bot->scale_in_enabled
            || (float) $bot->scale_in_value <= 0
        ) {
            return $event;
        }

        $position = $bot->activePosition()->first();
        $positionType = strtolower((string) ($event->position_type ?? ''));

        if (!$position || strtolower((string) $position->type) !== $positionType) {
            return $event;
        }

        $scaleEvent = clone $event;
        $scaleEvent->action = 'scale_in';

        return $scaleEvent;
    }

    protected function executeScaleInFlow(Bot $bot, object $event): array
    {
        $activitySource = $this->openActivitySource($event);
        $position = $bot->activePosition()->first();
        $isSpot = $this->isSpotBot($bot);

        if (!$bot->isActive() || $bot->isAwaitingFlat()) {
            return $this->scaleInResult($bot, $position, 'ignored', 'Scale-In is unavailable until the bot is active and position reconciliation is complete.', $activitySource);
        }

        if (!$position) {
            return $this->scaleInResult($bot, null, 'ignored', 'Scale-In requires an active local position.', $activitySource);
        }

        $positionType = strtolower((string) ($event->position_type ?? ''));
        if (!in_array($positionType, ['long', 'short'], true) || strtolower((string) $position->type) !== $positionType) {
            return $this->scaleInResult($bot, $position, 'ignored', 'Scale-In requires a same-direction Long or Short signal.', $activitySource);
        }

        if ($isSpot && $positionType === 'short') {
            return $this->scaleInResult($bot, $position, 'ignored', 'Spot Scale-In supports long holdings only. Margin-short Spot execution is not registered.', $activitySource);
        }

        if (!$bot->exchangeApiKey || !$bot->exchangeApiKey->allowsSymbol($bot->symbol)) {
            return $this->scaleInResult($bot, $position, 'failed', 'This symbol is unavailable on the selected Exchange API key.', $activitySource);
        }

        $executionKey = $this->scaleInExecutionKey($bot, $event);
        if ($executionKey === null) {
            return $this->scaleInResult(
                $bot,
                $position,
                'failed',
                'Scale-In requires a durable webhook or copy-trading execution reference.',
                $activitySource
            );
        }

        $existingExecution = BotScaleInExecution::query()->where('execution_key', $executionKey)->first();
        if ($existingExecution) {
            return $this->resumeScaleInExecution($bot, $position, $event, $existingExecution);
        }

        if (BotScaleInExecution::query()
            ->where('bot_id', $bot->id)
            ->where('bot_position_id', $position->id)
            ->whereIn('status', [
                BotScaleInExecution::STATUS_PREPARED,
                BotScaleInExecution::STATUS_SUBMITTED,
                BotScaleInExecution::STATUS_UNKNOWN,
            ])
            ->exists()
        ) {
            return $this->scaleInResult($bot, $position, 'ignored', 'A previous Scale-In is still awaiting exchange confirmation.', $activitySource);
        }

        if ($this->hasDegradedScaleInProtection($bot, $position)) {
            return $this->scaleInResult(
                $bot,
                $position,
                'ignored',
                'Scale-In is temporarily locked while SL/TP protection for the current position is being reconciled.',
                $activitySource
            );
        }

        $reviewMessage = $this->unreviewedMarginModeMessage($bot);
        if ($reviewMessage !== null) {
            return $this->scaleInResult($bot, $position, 'ignored', $reviewMessage, $activitySource);
        }

        $guardConfig = $this->resolveScaleInGuardConfiguration($bot, $event);
        if ($guardConfig === null) {
            return $this->scaleInResult($bot, $position, 'ignored', 'Position Scaling is disabled or incomplete for this bot.', $activitySource);
        }

        $openingData = is_array($position->opening_data) ? $position->opening_data : [];
        $scaleIns = isset($openingData['scale_ins']) && is_array($openingData['scale_ins'])
            ? array_values($openingData['scale_ins'])
            : [];

        $lastScaleIn = $scaleIns === [] ? null : end($scaleIns);
        if ($lastScaleIn && $guardConfig['cooldown_minutes'] > 0) {
            $lastAt = Carbon::parse((string) ($lastScaleIn['created_at'] ?? now()->toIso8601String()));
            $availableAt = $lastAt->copy()->addMinutes($guardConfig['cooldown_minutes']);

            if (now()->lt($availableAt)) {
                return $this->scaleInResult(
                    $bot,
                    $position,
                    'ignored',
                    'Scale-In cooldown is active for another ' . max(1, now()->diffInMinutes($availableAt, false)) . ' minute(s).',
                    $activitySource
                );
            }
        }

        $adapter = $this->adapterForBot($bot);
        $positionResponse = $adapter->position($bot->exchangeApiKey, $bot->symbol);
        if (($positionResponse['ok'] ?? true) === false) {
            return $this->scaleInResult(
                $bot,
                $position,
                'failed',
                $this->exchangeFailureMessage('Unable to verify the open position before Scale-In.', $positionResponse['message'] ?? null),
                $activitySource
            );
        }

        $normalizedPosition = NormalizedExchangeData::positionFromResponse($positionResponse);
        $exchangeQuantity = is_numeric($normalizedPosition['quantity'] ?? null)
            ? (float) $normalizedPosition['quantity']
            : 0.0;
        $exchangeType = $exchangeQuantity < 0 ? 'short' : ($exchangeQuantity > 0 ? 'long' : null);

        if ($exchangeQuantity === 0.0) {
            $closeSource = $this->detectExchangeCloseSource($positionResponse);

            $this->reconcileLocallyClosedPosition(
                $bot,
                $position,
                $positionResponse,
                $closeSource
            );

            return $this->scaleInResult(
                $bot,
                $position,
                'ignored',
                'The exchange position is already flat. The stale local position was reconciled as closed.',
                $activitySource
            );
        }

        if ($isSpot) {
            if ($exchangeQuantity <= 0 || $positionType !== 'long') {
                return $this->scaleInResult($bot, $position, 'ignored', 'The connected Spot account no longer reports a long-compatible holding for this Scale-In.', $activitySource);
            }
        } elseif ($exchangeType !== $positionType) {
            return $this->scaleInResult($bot, $position, 'ignored', 'Exchange position direction no longer matches the Scale-In signal.', $activitySource);
        }

        $mode = $this->modeForBot($bot);
        $price = (string) $adapter->latestPrice($bot->symbol, $mode);
        $priceValue = (float) $price;
        if ($priceValue <= 0) {
            return $this->scaleInResult($bot, $position, 'failed', 'Unable to resolve a valid market price for Scale-In.', $activitySource);
        }

        $currentBasis = $this->positionMetrics->scaleInBasis($bot, $position, $normalizedPosition, $priceValue);
        if ($currentBasis <= 0) {
            return $this->scaleInResult(
                $bot,
                $position,
                'failed',
                $isSpot
                    ? 'Unable to resolve the current Spot position investment before Scale-In.'
                    : 'Unable to resolve the current Futures position margin before Scale-In.',
                $activitySource
            );
        }

        $config = $this->resolveScaleInConfiguration($bot, $position, $event, $currentBasis);
        if ($config === null) {
            return $this->scaleInResult($bot, $position, 'ignored', 'Position Scaling is disabled or incomplete for this bot.', $activitySource);
        }

        $referencePrice = (float) ($lastScaleIn['fill_price'] ?? $position->price_entry);
        $distance = $referencePrice > 0 ? abs($priceValue - $referencePrice) / $referencePrice * 100 : 0;
        if ($config['min_distance_percent'] > 0 && $distance + 0.00000001 < $config['min_distance_percent']) {
            return $this->scaleInResult(
                $bot,
                $position,
                'ignored',
                'Scale-In requires at least ' . $this->plainDecimal($config['min_distance_percent']) . '% price distance; current distance is ' . $this->plainDecimal($distance) . '%.',
                $activitySource
            );
        }

        $allocatedBefore = $isSpot
            ? $currentBasis
            : $this->initialMarginHistory->currentPositionAmount($bot, $position);
        $allocatedMarginAfter = $allocatedBefore + $config['scale_amount'];
        $planLimit = $bot->user ? $this->planAccess->marginLimitForUser($bot->user) : null;
        if (!is_null($planLimit) && $allocatedMarginAfter > $planLimit + 0.00000001) {
            return $this->scaleInResult($bot, $position, 'ignored', $isSpot ? 'Scale-In would exceed the current plan position-investment limit.' : 'Scale-In would exceed the current plan margin limit.', $activitySource);
        }

        $adminLimit = $this->settings->float('max_fixed_investment');
        if ($adminLimit > 0 && $allocatedMarginAfter > $adminLimit + 0.00000001) {
            return $this->scaleInResult($bot, $position, 'ignored', $isSpot ? 'Scale-In would exceed the admin position-investment limit.' : 'Scale-In would exceed the admin margin limit.', $activitySource);
        }

        if ($this->hasReachedDailyOrderLimit($bot)) {
            return $this->scaleInResult($bot, $position, 'failed', 'Bot reached the max daily order limit.', $activitySource);
        }

        $leverage = $isSpot ? 1 : max(1, (int) $bot->leverage);

        $symbolInfo = $adapter->symbolInfo($bot->symbol, $mode);
        $sizingBot = clone $bot;
        $sizingBot->setAttribute('order_size', $config['scale_amount'] * $leverage);
        if ($isSpot) {
            $balanceError = $this->spotQuoteBalanceValidationMessage($sizingBot, $positionResponse);
            if ($balanceError !== null) {
                return $this->scaleInResult($bot, $position, 'failed', $balanceError, $activitySource);
            }
        }
        $quantity = $this->calculateOpenQuantity($sizingBot, $price, $symbolInfo);
        $quantityError = $this->quantityValidationMessage($sizingBot, $price, $symbolInfo, (float) $quantity);
        if ($quantityError) {
            return $this->scaleInResult($bot, $position, 'failed', $quantityError, $activitySource);
        }

        $positionQuantityBefore = $isSpot ? abs((float) $position->contracts) : abs($exchangeQuantity);
        $entryBefore = $isSpot
            ? (float) $position->price_entry
            : (is_numeric($normalizedPosition['average_entry_price'] ?? null)
                ? (float) $normalizedPosition['average_entry_price']
                : (float) $position->price_entry);
        $order = [
            'side' => $isSpot ? 'BUY' : ($positionType === 'short' ? 'SELL' : 'BUY'),
            'quantity' => $quantity,
            'leverage' => $leverage,
            'margin_mode' => $isSpot ? null : $bot->normalizedMarginMode(),
            'reduce_only' => false,
            'configure_position' => false,
            'client_order_id' => $this->scaleInClientOrderId($executionKey),
        ];
        $positionRatio = $config['scale_amount'] / max(0.00000001, $currentBasis);

        $execution = BotScaleInExecution::query()->firstOrCreate(
            ['execution_key' => $executionKey],
            [
                'bot_id' => $bot->id,
                'bot_position_id' => $position->id,
                'bot_webhook_event_id' => isset($event->bot_webhook_event_id) ? (int) $event->bot_webhook_event_id : null,
                'client_order_id' => $order['client_order_id'],
                'source' => (string) ($event->source ?? BotPosition::CLOSE_SOURCE_BOT_SIGNAL),
                'position_type' => $positionType,
                'status' => BotScaleInExecution::STATUS_PREPARED,
                'requested_margin' => $config['scale_amount'],
                'requested_quantity' => $quantity,
                'contracts_before' => $positionQuantityBefore,
                'entry_price_before' => $entryBefore,
                'request_payload' => array_merge($order, [
                    'symbol' => $bot->symbol,
                    'market_type' => $isSpot ? 'spot' : 'futures',
                    'mode' => $config['mode'],
                    'configured_value' => $config['configured_value'],
                    'basis_before' => $currentBasis,
                    'allocated_margin_after' => $allocatedMarginAfter,
                    'scale_in_position_ratio' => $positionRatio,
                    'scale_in_margin_ratio' => $positionRatio,
                    'min_distance_percent' => $config['min_distance_percent'],
                    'cooldown_minutes' => $config['cooldown_minutes'],
                    'activity_source' => $activitySource,
                ]),
            ]
        );

        if (!$execution->wasRecentlyCreated) {
            return $this->resumeScaleInExecution($bot, $position, $event, $execution);
        }

        return $this->submitScaleInExecution($bot, $position, $event, $execution, $adapter);
    }

    protected function resolveScaleInGuardConfiguration(Bot $bot, object $event): ?array
    {
        $isSpot = $this->isSpotBot($bot);
        $isPropagation = !empty($event->propagation);

        if ($isPropagation) {
            $ratio = isset($event->scale_in_position_ratio)
                ? (float) $event->scale_in_position_ratio
                : (float) ($event->scale_in_margin_ratio ?? 0);
            if ($ratio <= 0) {
                return null;
            }

            return [
                'min_distance_percent' => max(0, (float) ($event->min_distance_percent ?? 0)),
                'cooldown_minutes' => max(0, (int) ($event->cooldown_minutes ?? 0)),
            ];
        }

        if (($event->source ?? null) === BotPosition::CLOSE_SOURCE_MANUAL_UI
            && isset($event->manual_scale_in_percentage)
            && (bool) $bot->scale_in_enabled
        ) {
            $percentage = (float) $event->manual_scale_in_percentage;
            if ($percentage <= 0 || $percentage > 100) {
                return null;
            }

            return [
                'min_distance_percent' => max(0, (float) $bot->scale_in_min_distance_percent),
                'cooldown_minutes' => max(0, (int) $bot->scale_in_cooldown_minutes),
            ];
        }

        if (!(bool) $bot->scale_in_enabled) {
            return null;
        }

        $mode = strtolower((string) $bot->scale_in_mode);
        $value = (float) $bot->scale_in_value;
        if (($isSpot && $mode !== 'percentage')
            || $value <= 0
        ) {
            return null;
        }

        return [
            'min_distance_percent' => max(0, (float) $bot->scale_in_min_distance_percent),
            'cooldown_minutes' => max(0, (int) $bot->scale_in_cooldown_minutes),
        ];
    }

    protected function resolveScaleInConfiguration(
        Bot $bot,
        BotPosition $position,
        object $event,
        float $currentBasis
    ): ?array {
        $guardConfig = $this->resolveScaleInGuardConfiguration($bot, $event);
        if ($guardConfig === null || $currentBasis <= 0) {
            return null;
        }

        $initialMargin = $this->initialMarginHistory->currentAmount($bot);
        $isSpot = $this->isSpotBot($bot);
        $isPropagation = !empty($event->propagation);

        if ($isPropagation) {
            $ratio = isset($event->scale_in_position_ratio)
                ? (float) $event->scale_in_position_ratio
                : (float) ($event->scale_in_margin_ratio ?? 0);
            $scaleAmount = $currentBasis * $ratio;

            return array_merge($guardConfig, [
                'mode' => 'copy_ratio',
                'configured_value' => $ratio,
                'scale_amount' => $scaleAmount,
            ]);
        }

        if (($event->source ?? null) === BotPosition::CLOSE_SOURCE_MANUAL_UI
            && isset($event->manual_scale_in_percentage)
        ) {
            $percentage = (float) $event->manual_scale_in_percentage;
            $scaleAmount = round($currentBasis * ($percentage / 100), 8);

            return $scaleAmount > 0 ? array_merge($guardConfig, [
                'mode' => 'manual_percentage',
                'configured_value' => $percentage,
                'scale_amount' => $scaleAmount,
            ]) : null;
        }

        $mode = strtolower((string) $bot->scale_in_mode);
        $value = (float) $bot->scale_in_value;
        $scaleAmount = $isSpot
            ? $currentBasis * ($value / 100)
            : match ($mode) {
                'percentage' => $initialMargin * ($value / 100),
                'multiplier' => $initialMargin * $value,
                default => $value,
            };

        return $scaleAmount > 0 ? array_merge($guardConfig, [
            'mode' => $mode,
            'configured_value' => $value,
            'scale_amount' => $scaleAmount,
        ]) : null;
    }

    protected function scaleInExecutionKey(Bot $bot, object $event): ?string
    {
        if (isset($event->bot_webhook_event_id) && (int) $event->bot_webhook_event_id > 0) {
            $material = 'webhook:' . (int) $event->bot_webhook_event_id . ':bot:' . $bot->id;
        } elseif (!empty($event->propagation) && !empty($event->scale_in_execution_key)) {
            $material = 'copy:' . (string) $event->scale_in_execution_key . ':bot:' . $bot->id;
        } elseif (($event->source ?? null) === BotPosition::CLOSE_SOURCE_MANUAL_UI
            && !empty($event->manual_scale_in_reference)
        ) {
            $material = 'manual:' . (string) $event->manual_scale_in_reference . ':bot:' . $bot->id;
        } else {
            return null;
        }

        return 'scale:' . hash('sha256', $material);
    }

    protected function scaleInClientOrderId(string $executionKey): string
    {
        return 'pslsi' . substr(hash('sha256', $executionKey), 0, 27);
    }

    protected function resumeScaleInExecution(
        Bot $bot,
        BotPosition $position,
        object $event,
        BotScaleInExecution $execution
    ): array {
        if ((int) $execution->bot_id !== (int) $bot->id || (int) $execution->bot_position_id !== (int) $position->id) {
            return $this->result('failed', 'Scale-In execution reference does not match the active position.');
        }

        if ($execution->status === BotScaleInExecution::STATUS_FILLED) {
            return $this->completeScaleInAfterFill($bot, $position, $event, $execution);
        }

        if ($execution->status === BotScaleInExecution::STATUS_FAILED) {
            return $this->result('failed', (string) ($execution->status_message ?: 'Scale-In order failed.'));
        }

        $adapter = $this->adapterForBot($bot);

        if ($execution->status === BotScaleInExecution::STATUS_PREPARED) {
            return $this->submitScaleInExecution($bot, $position, $event, $execution, $adapter);
        }

        return $this->reconcileScaleInExecution($bot, $position, $event, $execution, $adapter);
    }

    protected function submitScaleInExecution(
        Bot $bot,
        BotPosition $position,
        object $event,
        BotScaleInExecution $execution,
        ExchangeAdapter $adapter
    ): array {
        $order = (array) $execution->request_payload;

        $execution->forceFill([
            'status' => BotScaleInExecution::STATUS_SUBMITTED,
            'submitted_at' => $execution->submitted_at ?: now(),
            'status_message' => 'Scale-In order submitted; awaiting authoritative fill confirmation.',
        ])->save();

        try {
            $response = $adapter->placeMarketOrder($bot->exchangeApiKey, [
                'symbol' => $bot->symbol,
                'side' => $order['side'],
                'quantity' => (string) $order['quantity'],
                'leverage' => (int) $order['leverage'],
                'margin_mode' => $order['margin_mode'],
                'reduce_only' => false,
                'configure_position' => false,
                'client_order_id' => $execution->client_order_id,
            ]);
        } catch (\Throwable $exception) {
            $response = [
                'ok' => false,
                'status' => 'unknown',
                'message' => $exception->getMessage(),
                'data' => null,
            ];
        }

        $execution->forceFill([
            'status' => ($response['ok'] ?? false) === true
                ? BotScaleInExecution::STATUS_SUBMITTED
                : BotScaleInExecution::STATUS_UNKNOWN,
            'exchange_order_id' => $this->scaleInExchangeOrderId($response),
            'response_payload' => $this->redactTechnicalData($response),
            'status_message' => ($response['ok'] ?? false) === true
                ? 'Scale-In order accepted; awaiting authoritative fill confirmation.'
                : 'Scale-In order outcome is unknown; reconciling by stable client order ID.',
        ])->save();

        if ($this->scaleInSubmissionWasRejected($response)) {
            return $this->failScaleInExecution(
                $bot,
                $position,
                $execution,
                'Scale-In order rejected by the exchange: ' . (string) ($response['message'] ?? 'Unknown exchange error.')
            );
        }

        return $this->reconcileScaleInExecution($bot, $position, $event, $execution->fresh(), $adapter);
    }

    protected function reconcileScaleInExecution(
        Bot $bot,
        BotPosition $position,
        object $event,
        BotScaleInExecution $execution,
        ExchangeAdapter $adapter
    ): array {
        try {
            $orderResponse = $adapter->queryOrder($bot->exchangeApiKey, $bot->symbol, $execution->client_order_id);
        } catch (\Throwable $exception) {
            $orderResponse = ['ok' => false, 'status' => 'unknown', 'message' => $exception->getMessage(), 'data' => null];
        }

        try {
            $positionResponse = $adapter->position($bot->exchangeApiKey, $bot->symbol);
        } catch (\Throwable $exception) {
            $positionResponse = ['ok' => false, 'status' => 'unknown', 'message' => $exception->getMessage(), 'data' => null];
        }

        $attempts = (int) $execution->reconcile_attempts + 1;
        $storedResponsePayload = is_array($execution->response_payload) ? $execution->response_payload : [];
        $submissionResponse = isset($storedResponsePayload['submission']) && is_array($storedResponsePayload['submission'])
            ? $storedResponsePayload['submission']
            : $storedResponsePayload;

        if ($this->scaleInSubmissionWasRejected($submissionResponse)) {
            return $this->failScaleInExecution(
                $bot,
                $position,
                $execution,
                'Scale-In order rejected by the exchange: ' . (string) ($submissionResponse['message'] ?? 'Unknown exchange error.')
            );
        }

        $execution->forceFill([
            'reconcile_attempts' => $attempts,
            'exchange_order_id' => $this->scaleInExchangeOrderId($orderResponse) ?: $execution->exchange_order_id,
            'response_payload' => $this->redactTechnicalData([
                'submission' => $submissionResponse,
                'order_lookup' => $orderResponse,
                'position_lookup' => $positionResponse,
            ]),
        ])->save();

        $orderData = NormalizedExchangeData::orderFromResponse($orderResponse);
        $submissionOrderData = NormalizedExchangeData::orderFromResponse($submissionResponse);
        if (($orderData['status'] ?? '') === '') {
            $orderData = $submissionOrderData;
        }
        $orderStatus = $this->scaleInOrderStatus($orderData);
        $executedQuantity = $this->scaleInExecutedQuantity($orderData);
        $requestedQuantity = (float) $execution->requested_quantity;
        $beforeContracts = (float) $execution->contracts_before;
        $positionData = NormalizedExchangeData::positionFromResponse($positionResponse);
        $exchangeAmount = is_numeric($positionData['quantity'] ?? null) ? (float) $positionData['quantity'] : 0.0;
        $exchangeType = $exchangeAmount < 0 ? 'short' : ($exchangeAmount > 0 ? 'long' : null);
        $isSpot = data_get($execution->request_payload, 'market_type') === 'spot' || $this->isSpotBot($bot);
        $contractsAfter = !$isSpot && $exchangeType === $execution->position_type ? abs($exchangeAmount) : 0.0;
        $positionDelta = max(0, $contractsAfter - $beforeContracts);
        $tolerance = max(0.00000001, $requestedQuantity * 0.001);
        $terminalStatus = in_array($orderStatus, [
            'CANCELED',
            'CANCELLED',
            'REJECTED',
            'EXPIRED',
            'PARTIALLY_FILLED_CANCELED',
            'PARTIALLY_FILLED_CANCELLED',
        ], true);
        $positionConfirmsFill = !$isSpot && $requestedQuantity > 0
            && ($positionDelta + $tolerance >= $requestedQuantity || ($terminalStatus && $positionDelta > $tolerance));
        $orderConfirmsFill = (in_array($orderStatus, ['FILLED', 'DONE'], true) && $executedQuantity > 0)
            || ($terminalStatus && $executedQuantity > $tolerance);
        $submissionConfirmsSpotFill = $isSpot
            && in_array($this->scaleInOrderStatus($submissionOrderData), ['FILLED', 'DONE'], true)
            && $this->scaleInExecutedQuantity($submissionOrderData) > 0;

        if (!$orderConfirmsFill && !$submissionConfirmsSpotFill && !$positionConfirmsFill) {
            if ($terminalStatus) {
                return $this->failScaleInExecution(
                    $bot,
                    $position,
                    $execution,
                    'Scale-In order was ' . strtolower($orderStatus) . ' by the exchange.'
                );
            }

            $execution->forceFill([
                'status' => BotScaleInExecution::STATUS_UNKNOWN,
                'status_message' => 'Scale-In is awaiting exchange fill confirmation. No additional order will be created.',
            ])->save();

            return $this->result('pending', (string) $execution->status_message, [
                'execution_key' => $execution->execution_key,
                'client_order_id' => $execution->client_order_id,
            ]);
        }

        $spotAccounting = [];

        if ($isSpot) {
            try {
                $fillLookupResponse = $adapter->closeOrderDetails(
                    $bot->exchangeApiKey,
                    $bot->symbol,
                    $execution->client_order_id,
                    $execution->exchange_order_id
                );
            } catch (\Throwable $exception) {
                $fillLookupResponse = [
                    'ok' => false,
                    'status' => 'unknown',
                    'message' => $exception->getMessage(),
                    'data' => null,
                ];
            }

            $storedResponsePayload = is_array($execution->response_payload) ? $execution->response_payload : [];
            $storedResponsePayload['fill_lookup'] = $this->redactTechnicalData($fillLookupResponse);
            $execution->forceFill(['response_payload' => $storedResponsePayload])->save();

            $orderData = $this->spotAccounting->mergedOrderData(
                $submissionResponse,
                $orderResponse,
                $fillLookupResponse
            );
            $filledQuantity = $this->scaleInExecutedQuantity($orderData);

            if ($filledQuantity <= 0) {
                $execution->forceFill([
                    'status' => BotScaleInExecution::STATUS_UNKNOWN,
                    'status_message' => 'Scale-In is filled, but authoritative Spot fill quantity is not available yet.',
                ])->save();

                return $this->result('pending', (string) $execution->status_message);
            }

            if (!$this->spotAccounting->hasAuthoritativeFeeEvidence(
                $submissionResponse,
                $orderResponse,
                $fillLookupResponse
            )) {
                $execution->forceFill([
                    'status' => BotScaleInExecution::STATUS_UNKNOWN,
                    'status_message' => 'Scale-In is filled, but fee-complete Spot fill details are not available yet. No additional order will be created.',
                ])->save();

                return $this->result('pending', (string) $execution->status_message, [
                    'execution_key' => $execution->execution_key,
                    'client_order_id' => $execution->client_order_id,
                ]);
            }

            $spotAccounting = $this->spotAccounting->buyAccounting(
                $bot->symbol,
                $orderData,
                $this->baseAsset($bot, $submissionResponse),
                $this->quoteAsset($bot, $submissionResponse)
            );
            $netQuantity = (float) ($spotAccounting['net_base_quantity'] ?? 0);
            $filledQuantity = (float) ($spotAccounting['gross_filled_quantity'] ?? $filledQuantity);
            $fillPrice = (float) ($spotAccounting['average_fill_price'] ?? 0);
            $appliedMargin = (float) ($spotAccounting['total_quote_cost'] ?? 0);

            if ($netQuantity <= 0 || $appliedMargin <= 0 || $fillPrice <= 0) {
                $execution->forceFill([
                    'status' => BotScaleInExecution::STATUS_UNKNOWN,
                    'status_message' => 'Scale-In fill is confirmed, but fee-adjusted Spot quantity or cost is not available yet.',
                ])->save();

                return $this->result('pending', (string) $execution->status_message);
            }

            $contractsAfter = $beforeContracts + $netQuantity;
            $entryAfter = $contractsAfter > 0
                ? (($beforeContracts * (float) $execution->entry_price_before) + $appliedMargin) / $contractsAfter
                : 0.0;
        } else {
            $filledQuantity = $executedQuantity > 0 ? $executedQuantity : $positionDelta;
            $positionReflectsFill = $exchangeType === $execution->position_type
                && $positionDelta > $tolerance
                && ($executedQuantity <= 0 || $positionDelta + $tolerance >= $filledQuantity);
            $contractsAfter = $positionReflectsFill
                ? $contractsAfter
                : $beforeContracts + $filledQuantity;
            $entryAfter = $positionReflectsFill && is_numeric($positionData['average_entry_price'] ?? null)
                ? (float) $positionData['average_entry_price']
                : 0.0;
            $fillPrice = $this->scaleInFillPrice($orderData);

            if ($fillPrice <= 0 && $entryAfter > 0 && $filledQuantity > 0) {
                $fillPrice = (($entryAfter * $contractsAfter)
                    - ((float) $execution->entry_price_before * $beforeContracts)) / $filledQuantity;
            }

            if ($fillPrice <= 0) {
                $execution->forceFill([
                    'status' => BotScaleInExecution::STATUS_UNKNOWN,
                    'status_message' => 'Scale-In fill quantity is confirmed, but the fill price is not available yet.',
                ])->save();

                return $this->result('pending', (string) $execution->status_message);
            }

            if ($entryAfter <= 0) {
                $entryAfter = $this->positionMetrics->weightedAverageEntry(
                    $beforeContracts,
                    (float) $execution->entry_price_before,
                    $filledQuantity,
                    $fillPrice
                );
            }

            $appliedMargin = $this->scaleInAppliedMargin($execution, $filledQuantity, $fillPrice, $orderData);
        }

        return $this->finalizeScaleInExecution(
            $bot,
            $position,
            $event,
            $execution,
            $filledQuantity,
            $fillPrice,
            $contractsAfter,
            $entryAfter,
            $appliedMargin,
            $spotAccounting
        );
    }

    protected function finalizeScaleInExecution(
        Bot $bot,
        BotPosition $position,
        object $event,
        BotScaleInExecution $execution,
        float $filledQuantity,
        float $fillPrice,
        float $contractsAfter,
        float $entryAfter,
        float $appliedMargin,
        array $spotAccounting = []
    ): array {
        DB::transaction(function () use (
            $bot,
            $position,
            $execution,
            $filledQuantity,
            $fillPrice,
            $contractsAfter,
            $entryAfter,
            $appliedMargin,
            $spotAccounting
        ): void {
            $lockedExecution = BotScaleInExecution::query()->lockForUpdate()->findOrFail($execution->id);
            if ($lockedExecution->status === BotScaleInExecution::STATUS_FILLED) {
                return;
            }

            $lockedPosition = BotPosition::query()->lockForUpdate()->findOrFail($position->id);
            $openingData = is_array($lockedPosition->opening_data) ? $lockedPosition->opening_data : [];
            $scaleIns = isset($openingData['scale_ins']) && is_array($openingData['scale_ins'])
                ? array_values($openingData['scale_ins'])
                : [];

            $alreadyRecorded = collect($scaleIns)->contains(
                fn (array $row): bool => ($row['execution_key'] ?? null) === $lockedExecution->execution_key
            );
            $request = (array) $lockedExecution->request_payload;
            $requestedMargin = (float) $lockedExecution->requested_margin;
            $isSpot = strtolower((string) ($request['market_type'] ?? 'futures')) === 'spot';
            $contractsAdded = $isSpot && $spotAccounting !== []
                ? (float) ($spotAccounting['net_base_quantity'] ?? max(0, $contractsAfter - (float) $lockedExecution->contracts_before))
                : $filledQuantity;
            if ($isSpot && $spotAccounting !== []) {
                $request['spot_accounting'] = $spotAccounting;
            }
            $allocatedBefore = max(
                0,
                (float) data_get($request, 'allocated_margin_after', 0) - $requestedMargin
            );
            $request['applied_amount'] = round($appliedMargin, 8);
            $request['applied_margin'] = round($appliedMargin, 8); // Backward-compatible persisted key.
            $request['allocated_basis_after'] = round($allocatedBefore + $appliedMargin, 8);
            $request['allocated_margin_after'] = round($allocatedBefore + $appliedMargin, 8);
            $requestedScaleInRatio = (float) (
                $request['scale_in_position_ratio']
                ?? $request['scale_in_margin_ratio']
                ?? 0
            );
            if ($requestedMargin > 0 && $requestedScaleInRatio > 0) {
                $appliedRatio = $requestedScaleInRatio
                    * min(1, max(0, $appliedMargin / $requestedMargin));
                $request['applied_scale_in_position_ratio'] = $appliedRatio;
                $request['applied_scale_in_margin_ratio'] = $appliedRatio; // Backward-compatible copy payload key.
            }

            if (!$alreadyRecorded) {
                $scaleIns[] = [
                    'number' => count($scaleIns) + 1,
                    'execution_key' => $lockedExecution->execution_key,
                    'mode' => $request['mode'] ?? null,
                    'configured_value' => $request['configured_value'] ?? null,
                    'amount' => round($appliedMargin, 8),
                    'margin' => round($appliedMargin, 8), // Backward-compatible historical key.
                    'contracts_added' => round($contractsAdded, 8),
                    'gross_filled_quantity' => round($filledQuantity, 8),
                    'base_fee' => $isSpot ? round((float) ($spotAccounting['base_fee'] ?? 0), 12) : null,
                    'quote_fee' => $isSpot ? round((float) ($spotAccounting['quote_fee'] ?? 0), 8) : null,
                    'net_base_quantity' => $isSpot ? round($contractsAdded, 12) : null,
                    'fees' => $isSpot ? ($spotAccounting['fees'] ?? []) : [],
                    'fill_price' => round($fillPrice, 8),
                    'position_contracts_after' => round($contractsAfter, 8),
                    'position_entry_after' => round($entryAfter, 8),
                    'created_at' => now()->toIso8601String(),
                ];
                $openingData['scale_in_amount_total'] = round(
                    (float) ($openingData['scale_in_amount_total'] ?? 0) + $appliedMargin,
                    8
                );
                if ($isSpot) {
                    $openingData['scale_in_investment_total'] = round(
                        (float) ($openingData['scale_in_investment_total'] ?? 0) + $appliedMargin,
                        8
                    );
                } else {
                    $openingData['scale_in_margin_total'] = round(
                        (float) ($openingData['scale_in_margin_total'] ?? 0) + $appliedMargin,
                        8
                    );
                }
                $openingData['scale_ins'] = $scaleIns;
                $lockedPosition->forceFill([
                    'contracts' => $contractsAfter,
                    'price_entry' => $entryAfter,
                    'opening_data' => $openingData,
                ])->save();

                $message = $this->scaleInSuccessMessage($lockedExecution, $appliedMargin);
                $this->recordHistory($bot, [
                    'bot_position_id' => $lockedPosition->id,
                    'bot_webhook_event_id' => $lockedExecution->bot_webhook_event_id,
                    'type' => 'trade',
                    'name' => 'scale_in_success',
                    'description' => $message,
                    'pnl' => (float) $lockedPosition->pnl,
                    'amount' => $appliedMargin,
                    'margin_after' => (float) data_get($request, 'allocated_basis_after', data_get($request, 'allocated_margin_after', 0)),
                    'activity_source' => data_get($request, 'activity_source'),
                ]);
            }

            $lockedExecution->forceFill([
                'status' => BotScaleInExecution::STATUS_FILLED,
                'status_message' => $this->scaleInSuccessMessage($lockedExecution, $appliedMargin),
                'request_payload' => $request,
                'filled_quantity' => $filledQuantity,
                'fill_price' => $fillPrice,
                'contracts_after' => $contractsAfter,
                'entry_price_after' => $entryAfter,
                'filled_at' => now(),
            ])->save();
        });

        return $this->completeScaleInAfterFill($bot, $position->fresh(), $event, $execution->fresh());
    }

    protected function completeScaleInAfterFill(
        Bot $bot,
        BotPosition $position,
        object $event,
        BotScaleInExecution $execution
    ): array {
        $request = (array) $execution->request_payload;

        if (in_array($execution->protection_status, [null, BotScaleInExecution::PROTECTION_DEGRADED], true)
            && !$this->applyScaleInProtection($bot, $position, $execution)
        ) {
            ReconcileScaleInProtection::dispatch($execution->id)
                ->onConnection('database')
                ->onQueue('bot-webhooks');
        }

        if (!$bot->is_child_bot
            && (bool) ($event->propagate_to_children ?? true)
            && $execution->copy_dispatched_at === null
        ) {
            $this->copyService->propagateToChildren($bot, 'scale_in', [
                'side' => $request['side'] ?? null,
                'position_type' => $execution->position_type,
                'scale_in_execution_key' => $execution->execution_key,
                'scale_in_position_ratio' => $request['applied_scale_in_position_ratio']
                    ?? $request['scale_in_position_ratio']
                    ?? $request['applied_scale_in_margin_ratio']
                    ?? $request['scale_in_margin_ratio']
                    ?? null,
                'scale_in_margin_ratio' => $request['applied_scale_in_margin_ratio']
                    ?? $request['scale_in_margin_ratio']
                    ?? $request['applied_scale_in_position_ratio']
                    ?? $request['scale_in_position_ratio']
                    ?? null,
                'min_distance_percent' => $request['min_distance_percent'] ?? null,
                'cooldown_minutes' => $request['cooldown_minutes'] ?? null,
            ]);
            $execution->forceFill(['copy_dispatched_at' => now()])->save();
        }

        return $this->result('success', (string) $execution->fresh()->status_message, [
            'position_type' => $execution->position_type,
            'execution_key' => $execution->execution_key,
            'amount' => (float) ($request['applied_amount'] ?? $request['applied_margin'] ?? $execution->requested_margin),
            'margin' => (float) ($request['applied_margin'] ?? $request['applied_amount'] ?? $execution->requested_margin),
        ]);
    }

    protected function applyScaleInProtection(
        Bot $bot,
        BotPosition $position,
        BotScaleInExecution $execution
    ): bool {
        $wasDegraded = $execution->protection_status === BotScaleInExecution::PROTECTION_DEGRADED;
        $slTpBot = $bot->is_child_bot ? $bot->parentBot : $bot;
        if (!$slTpBot || !$this->slTpService->hasEffectiveConfiguration($slTpBot, $position)) {
            $request = (array) $execution->request_payload;
            $request['protection_status'] = BotScaleInExecution::PROTECTION_OK;
            $request['protection_message'] = 'No SL/TP configuration requires reconciliation.';
            $request['protection_checked_at'] = now()->toIso8601String();
            $execution->forceFill([
                'protection_status' => BotScaleInExecution::PROTECTION_OK,
                'request_payload' => $request,
            ])->save();

            if ($wasDegraded
                && !(bool) $bot->scale_in_enabled
            ) {
                $bot->forceFill(['scale_in_enabled' => true])->save();
            }

            return true;
        }

        $result = $this->slTpService->reconcileAfterPositionScale($slTpBot, $position, $bot);
        $status = match ($result['status'] ?? 'degraded') {
            'ok' => BotScaleInExecution::PROTECTION_OK,
            'application_only' => BotScaleInExecution::PROTECTION_APPLICATION_ONLY,
            default => BotScaleInExecution::PROTECTION_DEGRADED,
        };
        $request = (array) $execution->request_payload;
        $request['protection_status'] = $status;
        $request['protection_message'] = trim((string) ($result['message'] ?? ''));
        $request['protection_checked_at'] = now()->toIso8601String();
        $execution->forceFill([
            'protection_status' => $status,
            'request_payload' => $request,
        ])->save();

        if ($status === BotScaleInExecution::PROTECTION_DEGRADED) {
            if (!$wasDegraded) {
                $this->recordHistory($bot, [
                    'bot_position_id' => $position->id,
                    'bot_webhook_event_id' => $execution->bot_webhook_event_id,
                    'type' => 'trade',
                    'name' => 'scale_in_protection_degraded',
                    'description' => 'Native SL/TP replacement needs retry after Scale-In. Further Scale-Ins are temporarily locked; PineScriptLab price evaluation remains active. '
                        . trim((string) ($result['message'] ?? '')),
                    'pnl' => (float) $position->pnl,
                    'activity_source' => data_get($execution->request_payload, 'activity_source'),
                ]);
            }

            return false;
        }

        if ($wasDegraded
            && !(bool) $bot->scale_in_enabled
        ) {
            // Recover legacy rows created by the previous protection-degraded behavior,
            // which permanently flipped the server-owned Scale-In enable flag off.
            $bot->forceFill(['scale_in_enabled' => true])->save();
        }

        return true;
    }

    protected function failScaleInExecution(
        Bot $bot,
        BotPosition $position,
        BotScaleInExecution $execution,
        string $message
    ): array {
        if ($execution->status !== BotScaleInExecution::STATUS_FAILED) {
            $execution->forceFill([
                'status' => BotScaleInExecution::STATUS_FAILED,
                'status_message' => $message,
            ])->save();
            $this->recordHistory($bot, [
                'bot_position_id' => $position->id,
                'bot_webhook_event_id' => $execution->bot_webhook_event_id,
                'type' => 'trade',
                'name' => 'scale_in_failed',
                'description' => $message,
                'pnl' => (float) $position->pnl,
                'activity_source' => data_get($execution->request_payload, 'activity_source'),
            ]);
        }

        return $this->result('failed', $message);
    }

    protected function scaleInOrderStatus(array $data): string
    {
        return strtoupper((string) ($data['status'] ?? ''));
    }

    protected function scaleInSubmissionWasRejected(array $response): bool
    {
        $httpStatus = (int) ($response['http_status'] ?? 0);

        return ($response['ok'] ?? false) !== true
            && in_array(strtolower((string) ($response['status'] ?? '')), ['failed', 'rejected'], true)
            && $httpStatus >= 400
            && $httpStatus < 500;
    }

    protected function scaleInExecutedQuantity(array $data): float
    {
        return is_numeric($data['filled_quantity'] ?? null)
            ? max(0.0, (float) $data['filled_quantity'])
            : 0.0;
    }

    protected function scaleInFillPrice(array $data): float
    {
        return is_numeric($data['average_fill_price'] ?? null)
            ? max(0.0, (float) $data['average_fill_price'])
            : 0.0;
    }

    protected function scaleInExchangeOrderId(array $response): ?string
    {
        $value = NormalizedExchangeData::orderFromResponse($response)['exchange_order_id'] ?? null;

        return $value !== null && trim((string) $value) !== '' ? (string) $value : null;
    }

    protected function scaleInOrderWasNotFound(array $response): bool
    {
        if (($response['ok'] ?? false) === true) {
            return false;
        }

        $message = strtolower((string) ($response['message'] ?? ''));

        return str_contains($message, 'not found')
            || str_contains($message, 'does not exist')
            || str_contains($message, 'order_not_found');
    }

    protected function scaleInAppliedMargin(
        BotScaleInExecution $execution,
        float $filledQuantity,
        float $fillPrice = 0.0,
        array $orderData = []
    ): float {
        $requestedMargin = max(0, (float) $execution->requested_margin);
        $requestedQuantity = max(0, (float) $execution->requested_quantity);
        $isSpot = strtolower((string) data_get($execution->request_payload, 'market_type', 'futures')) === 'spot';

        if ($isSpot && $filledQuantity > 0) {
            $executedQuote = is_numeric($orderData['executed_quote_quantity'] ?? null)
                ? max(0.0, (float) $orderData['executed_quote_quantity'])
                : 0.0;
            $actualInvestment = $executedQuote > 0
                ? $executedQuote
                : ($fillPrice > 0 ? $filledQuantity * $fillPrice : 0.0);

            if ($actualInvestment > 0) {
                return round($actualInvestment, 8);
            }
        }

        if ($requestedMargin <= 0 || $requestedQuantity <= 0) {
            return $requestedMargin;
        }

        $tolerance = max(0.00000001, $requestedQuantity * 0.001);
        if ($filledQuantity + $tolerance >= $requestedQuantity) {
            return $requestedMargin;
        }

        return round($requestedMargin * min(1, max(0, $filledQuantity / $requestedQuantity)), 8);
    }

    protected function scaleInSuccessMessage(
        BotScaleInExecution $execution,
        ?float $appliedMargin = null
    ): string {
        $amount = $appliedMargin
            ?? (float) data_get(
                $execution->request_payload,
                'applied_amount',
                data_get($execution->request_payload, 'applied_margin', $execution->requested_margin)
            );
        $isSpot = strtolower((string) data_get($execution->request_payload, 'market_type', 'futures')) === 'spot';

        return 'Scaled into the ' . strtoupper($execution->position_type) . ' position with '
            . $this->plainDecimal($amount) . ' USDT additional '
            . ($isSpot ? 'position investment.' : 'position margin.');
    }

    protected function scaleInResult(
        Bot $bot,
        ?BotPosition $position,
        string $status,
        string $message,
        ?string $activitySource = null
    ): array {
        $this->recordHistory($bot, [
            'bot_position_id' => $position?->id,
            'type' => 'trade',
            'name' => 'scale_in_' . $status,
            'description' => trim($message),
            'pnl' => (float) ($position?->pnl ?? 0),
            'activity_source' => $activitySource,
        ]);

        return $this->result($status, trim($message));
    }

    protected function plainDecimal(float $value): string
    {
        return rtrim(rtrim(number_format($value, 8, '.', ''), '0'), '.') ?: '0';
    }

    protected function executeOpenFlow(Bot $bot, object $event, bool $isReversal = false): array
    {
        $activitySource = $this->openActivitySource($event);
        $openExecutionKey = $this->openExecutionKey($bot, $event, $isReversal);

        if ($openExecutionKey !== null) {
            $existingExecution = $isReversal
                ? BotOrderExecution::query()
                    ->where('execution_key', $openExecutionKey)
                    ->first()
                : $this->existingOpenExecution($bot, $event);

            if ($existingExecution) {
                return $this->resumeOpenExecution($bot, $event, $existingExecution);
            }
        }

        $reviewMessage = $this->unreviewedMarginModeMessage($bot);

        if ($reviewMessage !== null) {
            $historyName = $isReversal ? 'reversal_open_failed' : 'open_failed';

            $this->recordHistory($bot, [
                'type' => 'trade',
                'name' => $historyName,
                'description' => $reviewMessage,
                'pnl' => 0,
                'activity_source' => $activitySource,
            ]);

            return $this->result('failed', $reviewMessage);
        }

        $cooldownRemaining = $this->remainingReopenCooldownSeconds($bot);
        if ($cooldownRemaining > 0) {
            $historyName = $isReversal ? 'reversal_open_ignored' : 'open_ignored';
            $message = $this->reopenCooldownMessage($cooldownRemaining);

            $this->recordHistory($bot, [
                'type' => 'trade',
                'name' => $historyName,
                'description' => $message,
                'pnl' => 0,
                'activity_source' => $activitySource,
            ]);

            return $this->result('ignored', $message, [
                'cooldown_remaining_seconds' => $cooldownRemaining,
            ]);
        }

        if (!$bot->exchangeApiKey || !$bot->exchangeApiKey->allowsSymbol($bot->symbol)) {
            $historyName = $isReversal ? 'reversal_open_failed' : 'open_failed';
            $message = 'This symbol is no longer enabled for the selected Exchange API key. New orders are blocked until the symbol is allowed again.';

            $this->recordHistory($bot, [
                'type' => 'trade',
                'name' => $historyName,
                'description' => $message,
                'pnl' => 0,
                'activity_source' => $activitySource,
            ]);

            return $this->result('failed', $message);
        }

        $adapter = $this->adapterForBot($bot);
        $mode = $this->modeForBot($bot);
        $positionResponse = $adapter->position($bot->exchangeApiKey, $bot->symbol);
        if (($positionResponse['ok'] ?? true) === false) {
            $historyName = $isReversal ? 'reversal_open_failed' : 'open_failed';
            $message = $this->exchangeFailureMessage(
                'Unable to check ' . $this->exchangeLabels->exchangeLabel($bot) . ' position for ' . $bot->symbol . '.',
                $positionResponse['message'] ?? null
            );

            $this->recordHistory($bot, [
                'type' => 'trade',
                'name' => $historyName,
                'description' => $message,
                'pnl' => 0,
                'activity_source' => $activitySource,
            ]);

            return $this->result('failed', $message);
        }

        $positionAmt = $this->normalizedPositionQuantity($positionResponse);
        $symbolInfo = null;
        $spotPrice = null;

        if ($this->isSpotBot($bot) && $positionAmt !== 0.0) {
            $symbolInfo = $adapter->symbolInfo($bot->symbol, $mode);

            $spotPrice = $this->orderRules->minNotional($symbolInfo) > 0
                ? $adapter->latestPrice($bot->symbol, $mode)
                : null;

            $positionAmt = $this->normalizeSpotPositionAmount(
                $positionAmt,
                $symbolInfo,
                is_numeric($spotPrice) ? (float) $spotPrice : null
            );
        }

        $activeLocalPosition = $bot->activePosition()->first();

        if ($positionAmt === 0.0 && $activeLocalPosition) {
            $recheckResponse = $adapter->position($bot->exchangeApiKey, $bot->symbol);
            $recheckPositionAmt = $this->normalizedPositionQuantity($recheckResponse);

            if ($this->isSpotBot($bot) && $recheckPositionAmt !== 0.0) {
                $symbolInfo = $symbolInfo ?: $adapter->symbolInfo($bot->symbol, $mode);

                if ($spotPrice === null && $this->orderRules->minNotional($symbolInfo) > 0) {
                    $spotPrice = $adapter->latestPrice($bot->symbol, $mode);
                }

                $recheckPositionAmt = $this->normalizeSpotPositionAmount(
                    $recheckPositionAmt,
                    $symbolInfo,
                    is_numeric($spotPrice) ? (float) $spotPrice : null
                );
            }

            if ($recheckPositionAmt === 0.0) {
                $this->reconcileLocallyClosedPosition(
                    $bot,
                    $activeLocalPosition,
                    $recheckResponse,
                    BotPosition::CLOSE_SOURCE_EXCHANGE_AUTO_CLOSED
                );
            } else {
                $positionResponse = $recheckResponse;
                $positionAmt = $recheckPositionAmt;
            }
        }

        // Spot balances are shared across bots; only this bot's local position marks its balance as already open.
        if (
            $positionAmt !== 0.0
            && (
                !$this->isSpotBot($bot)
                || $activeLocalPosition
                || ($event->expected_previous_position ?? null) === 'flat'
            )
        ) {
            $historyName = $isReversal ? 'reversal_open_ignored' : 'open_ignored';
            $message = 'The exchange already has an open position for this bot symbol.';

            $this->recordHistory($bot, [
                'type' => 'trade',
                'name' => $historyName,
                'description' => $message,
                'pnl' => 0,
                'activity_source' => $activitySource,
            ]);

            return $this->result('ignored', $message);
        }

        $spotBalanceError = $this->spotQuoteBalanceValidationMessage($bot, $positionResponse);
        if ($spotBalanceError) {
            $historyName = $isReversal ? 'reversal_open_failed' : 'open_failed';

            $this->recordHistory($bot, [
                'type' => 'trade',
                'name' => $historyName,
                'description' => $spotBalanceError,
                'pnl' => 0,
                'activity_source' => $activitySource,
            ]);

            return $this->result('failed', $spotBalanceError);
        }

        if ($this->hasReachedDailyOrderLimit($bot)) {
            $historyName = $isReversal ? 'reversal_open_failed' : 'open_failed';
            $message = 'Bot reached the max daily order limit.';

            $this->recordHistory($bot, [
                'type' => 'trade',
                'name' => $historyName,
                'description' => $message,
                'pnl' => 0,
                'activity_source' => $activitySource,
            ]);

            return $this->result('failed', $message);
        }

        $protectionCleanup = $this->slTpService->retryTrackedProtectionCleanup($bot);
        if (($protectionCleanup['ok'] ?? false) !== true) {
            $historyName = $isReversal ? 'reversal_open_failed' : 'open_failed';
            $message = 'Unable to clean up the previous position protection before opening a new trade. '
                . (string) ($protectionCleanup['message'] ?? 'The exchange did not confirm cancellation.');

            $this->recordHistory($bot, [
                'type' => 'trade',
                'name' => $historyName,
                'description' => trim($message),
                'pnl' => 0,
                'activity_source' => $activitySource,
            ]);

            return $this->result('failed', trim($message));
        }

        if ($this->exchangeCapabilities->forBot($bot)->supportsLeverage()) {
            $leverageResponse = $adapter->changeLeverage(
                $bot->exchangeApiKey,
                $bot->symbol,
                (int) $bot->leverage,
                $bot->normalizedMarginMode()
            );

            if (($leverageResponse['ok'] ?? false) === false) {
                $historyName = $isReversal ? 'reversal_open_failed' : 'open_failed';
                $message = 'Unable to set leverage. ' . ($leverageResponse['message'] ?? '');

                $this->recordHistory($bot, [
                    'type' => 'trade',
                    'name' => $historyName,
                    'description' => trim($message),
                    'pnl' => 0,
                    'activity_source' => $activitySource,
                ]);

                return $this->result('failed', trim($message));
            }
        }

        $price = $spotPrice ?? $adapter->latestPrice($bot->symbol, $mode);
        $symbolInfo = $symbolInfo ?: $adapter->symbolInfo($bot->symbol, $mode);
        $quantity = $this->calculateOpenQuantity($bot, $price, $symbolInfo);
        $quantityError = $this->quantityValidationMessage($bot, $price, $symbolInfo, (float) $quantity);

        if ($quantityError) {
            $historyName = $isReversal ? 'reversal_open_failed' : 'open_failed';

            $this->recordHistory($bot, [
                'type' => 'trade',
                'name' => $historyName,
                'description' => $quantityError,
                'pnl' => 0,
                'activity_source' => $activitySource,
            ]);

            return $this->result('failed', $quantityError);
        }

        $positionType = $event->position_type ?? ($event->side === 'sell' ? 'short' : 'long');
        $side = $positionType === 'short' ? 'SELL' : 'BUY';
        $order = [
            'side' => $side,
            'quantity' => $quantity,
            'leverage' => (int) $bot->leverage,
            'margin_mode' => $bot->normalizedMarginMode(),
            'reduce_only' => false,
            'client_order_id' => $openExecutionKey !== null
                ? $this->openClientOrderId($openExecutionKey)
                : $this->clientOrderId($bot->id, $isReversal ? 'reverse_open' : 'open'),
        ];
        $slTpConfig = isset($event->sl_tp_config) && is_array($event->sl_tp_config)
            ? $event->sl_tp_config
            : null;

        if ($openExecutionKey !== null) {
            return $this->prepareOpenExecution(
                $bot,
                $event,
                $openExecutionKey,
                $order,
                $price,
                $activitySource,
                $slTpConfig,
                $isReversal
            );
        }

        return $this->placeAndRecordOpen(
            $bot,
            $order,
            $price,
            $isReversal,
            isset($event->bot_webhook_event_id) ? (int) $event->bot_webhook_event_id : null,
            $activitySource,
            $slTpConfig
        );
    }

    protected function executeCloseFlow(Bot $bot, object $event, bool $shouldAutoReopenReversal = true): array
    {
        $closeSource = $event->source ?? BotPosition::CLOSE_SOURCE_BOT_SIGNAL;
        $closeReason = $event->close_reason ?? null;
        $activitySource = $this->closeActivitySource($event, $closeReason);
        $propagateToChildren = (bool) ($event->propagate_to_children ?? true);
        $existingCloseExecution = $this->existingCloseExecution($bot, $event);
        $hadTrackedLocalPosition = $existingCloseExecution
            ? $existingCloseExecution->bot_position_id !== null
            : $bot->activePosition()->exists();
        $closeResult = $this->closePosition(
            $bot,
            $closeSource,
            $propagateToChildren,
            $closeReason,
            $activitySource,
            $event->expected_previous_position ?? null,
            $event
        );

        if (
            $closeResult['status'] === 'success'
            && $shouldAutoReopenReversal
            && $closeSource === BotPosition::CLOSE_SOURCE_BOT_SIGNAL
            && !in_array((string) $closeReason, ['take_profit', 'stop_loss'], true)
            && $bot->bot_type === 'reversal'
            && $hadTrackedLocalPosition
        ) {
            $this->pauseForReopenCooldown($bot);
            $reverseType = $this->oppositePositionType($event->position_type ?? null, $closeResult['position_type'] ?? null);
            $reverseResult = $this->executeOpenFlow($bot, (object) [
                'action' => 'open',
                'position_type' => $reverseType,
                'side' => $reverseType === 'short' ? 'sell' : 'buy',
                'source' => 'reversal',
                'bot_webhook_event_id' => $event->bot_webhook_event_id ?? null,
                'reversal_close_execution_key' => $closeResult['execution_key'] ?? null,
            ], true);

            if ($reverseResult['status'] !== 'success') {
                return $this->result(
                    $reverseResult['status'],
                    'Closed the position but failed to open the reversal trade. ' . $reverseResult['message']
                );
            }

            return $this->result('success', 'Closed the position and opened the reversal trade successfully.', [
                'close_execution_key' => $closeResult['execution_key'] ?? null,
                'open_execution_key' => $reverseResult['execution_key'] ?? null,
            ]);
        }

        return $closeResult;
    }

    protected function executeReverseFlow(Bot $bot, object $event): array
    {
        $existingCloseExecution = $this->existingCloseExecution($bot, $event);
        $hadTrackedLocalPosition = $existingCloseExecution
            ? $existingCloseExecution->bot_position_id !== null
            : $bot->activePosition()->exists();
        $closeResult = $this->closePosition(
            $bot,
            BotPosition::CLOSE_SOURCE_BOT_SIGNAL,
            true,
            null,
            $this->openActivitySource($event),
            $event->expected_previous_position ?? null,
            $event
        );

        if ($closeResult['status'] !== 'success' || !$hadTrackedLocalPosition) {
            return $closeResult;
        }

        $this->pauseForReopenCooldown($bot);
        $reverseType = $this->oppositePositionType($event->position_type ?? null, $closeResult['position_type'] ?? null);

        return $this->executeOpenFlow($bot, (object) [
            'action' => 'open',
            'position_type' => $reverseType,
            'side' => $reverseType === 'short' ? 'sell' : 'buy',
            'source' => 'reversal',
            'bot_webhook_event_id' => $event->bot_webhook_event_id ?? null,
            'reversal_close_execution_key' => $closeResult['execution_key'] ?? null,
        ], true);
    }

    protected function closePosition(
        Bot $bot,
        string $closeSource,
        bool $propagateToChildren = true,
        ?string $closeReason = null,
        ?string $activitySource = null,
        ?string $expectedPositionType = null,
        ?object $event = null
    ): array {
        if ($event !== null) {
            $existingExecution = $this->existingCloseExecution($bot, $event);
            if ($existingExecution) {
                return $this->resumeCloseExecution($bot, $event, $existingExecution);
            }
        }

        $adapter = $this->adapterForBot($bot);
        $positionResponse = $adapter->position($bot->exchangeApiKey, $bot->symbol);
        $activeLocalPosition = $bot->activePosition()->first();
        if (($positionResponse['ok'] ?? true) === false) {
            $historyName = $closeSource === BotPosition::CLOSE_SOURCE_MANUAL_UI
                ? 'manual_close_failed'
                : 'close_failed';
            $message = $this->closeReasonPrefix($closeReason) . $this->exchangeFailureMessage(
                'Unable to check ' . $this->exchangeLabels->exchangeLabel($bot) . ' position for ' . $bot->symbol . '.',
                $positionResponse['message'] ?? null
            );

            $this->recordHistory($bot, [
                'bot_position_id' => $activeLocalPosition?->id,
                'type' => 'trade',
                'name' => $historyName,
                'description' => $message,
                'pnl' => 0,
                'activity_source' => $activitySource,
            ]);

            return $this->result('failed', $message);
        }

        if ($this->isSpotBot($bot)) {
            return $this->closeSpotPosition(
                $bot,
                $adapter,
                $positionResponse,
                $activeLocalPosition,
                $closeSource,
                $propagateToChildren,
                $closeReason,
                $activitySource,
                $event
            );
        }

        $positionAmt = $this->normalizedPositionQuantity($positionResponse);

        if ($positionAmt === 0.0) {
            $resolvedCloseSource = $this->detectExchangeCloseSource($positionResponse);
            $clearedInheritedOpenState = $this->clearInheritedOpenState($bot, $activeLocalPosition);

            $closeReason = null;

            if ($activeLocalPosition) {
                $closeReason = $this->reconcileLocallyClosedPosition(
                    $bot,
                    $activeLocalPosition,
                    $positionResponse,
                    $resolvedCloseSource
                );
            }

            $historyName = $closeSource === BotPosition::CLOSE_SOURCE_MANUAL_UI
                ? 'manual_close_ignored'
                : 'close_ignored';
            $message = $this->closeReasonPrefix($closeReason) . ($activeLocalPosition
                ? 'No open exchange position was found. The local position was reconciled as already closed by the exchange, and realized PNL was unavailable from the exchange response.'
                : ($clearedInheritedOpenState
                    ? 'The pre-existing exchange position is already closed. The bot is now ready for the next entry signal.'
                    : 'No open exchange position was found to close.'));

            $this->recordHistory($bot, [
                'bot_position_id' => $activeLocalPosition?->id,
                'type' => 'trade',
                'name' => $historyName,
                'description' => $message,
                'pnl' => 0,
                'activity_source' => $activitySource,
            ]);

            return $this->result('ignored', $message, [
                'position_type' => $activeLocalPosition?->type,
                'close_source' => $resolvedCloseSource,
            ]);
        }

        $mode = $bot->is_live ? 'live' : 'testnet';
        $symbolInfo = $adapter->symbolInfo($bot->symbol, $mode);
        $quantity = $this->formatQuantity(abs($positionAmt), $symbolInfo);
        $side = $positionAmt > 0 ? 'SELL' : 'BUY';
        $positionType = $positionAmt > 0 ? 'long' : 'short';

        if ($expectedPositionType !== null && $positionType !== $expectedPositionType) {
            $message = 'The exchange position direction no longer matches the TradingView strategy transition. No close order was created.';

            $this->recordHistory($bot, [
                'bot_position_id' => $activeLocalPosition?->id,
                'type' => 'trade',
                'name' => 'close_ignored',
                'description' => $message,
                'pnl' => 0,
                'activity_source' => $activitySource,
            ]);

            return $this->result('ignored', $message, ['position_type' => $positionType]);
        }

        if ((float) $quantity <= 0) {
            $historyName = $closeSource === BotPosition::CLOSE_SOURCE_MANUAL_UI
                ? 'manual_close_failed'
                : 'close_failed';
            $message = $this->closeReasonPrefix($closeReason) . 'Open position quantity is below ' . $this->exchangeLabels->exchangeLabel($bot) . ' minimum size.';

            $this->recordHistory($bot, [
                'bot_position_id' => $activeLocalPosition?->id,
                'type' => 'trade',
                'name' => $historyName,
                'description' => $message,
                'pnl' => 0,
                'activity_source' => $activitySource,
            ]);

            return $this->result('failed', $message, ['position_type' => $positionType]);
        }

        $closeExecutionKey = $event !== null
            ? $this->closeExecutionKey($bot, $event)
            : null;
        $order = [
            'side' => $side,
            'quantity' => $quantity,
            'leverage' => (int) $bot->leverage,
            'margin_mode' => $bot->normalizedMarginMode(),
            'reduce_only' => true,
            'client_order_id' => $closeExecutionKey !== null
                ? $this->closeClientOrderId($closeExecutionKey)
                : $this->clientOrderId(
                    $bot->id,
                    $closeSource === BotPosition::CLOSE_SOURCE_MANUAL_UI ? 'manual_close' : 'close'
                ),
        ];

        if ($closeExecutionKey !== null && $event !== null) {
            return $this->prepareCloseExecution(
                $bot,
                $event,
                $closeExecutionKey,
                $activeLocalPosition,
                $order,
                $closeSource,
                $positionType,
                $positionResponse,
                $propagateToChildren,
                $closeReason,
                $activitySource
            );
        }

        return $this->placeAndRecordClose(
            $bot,
            $activeLocalPosition,
            $order,
            $closeSource,
            $positionType,
            $positionResponse,
            $propagateToChildren,
            $closeReason,
            $activitySource
        );
    }

    protected function closeSpotPosition(
        Bot $bot,
        ExchangeAdapter $adapter,
        array $positionResponse,
        ?BotPosition $activeLocalPosition,
        string $closeSource,
        bool $propagateToChildren = true,
        ?string $closeReason = null,
        ?string $activitySource = null,
        ?object $event = null
    ): array {
        $baseAmount = max(0.0, $this->normalizedPositionQuantity($positionResponse));

        if ($baseAmount === 0.0) {
            $resolvedCloseSource = $this->detectExchangeCloseSource($positionResponse);
            $clearedInheritedOpenState = $this->clearInheritedOpenState($bot, $activeLocalPosition);

            $closeReason = null;

            if ($activeLocalPosition) {
                $closeReason = $this->reconcileLocallyClosedPosition(
                    $bot,
                    $activeLocalPosition,
                    $positionResponse,
                    $resolvedCloseSource
                );
            }

            $historyName = $closeSource === BotPosition::CLOSE_SOURCE_MANUAL_UI
                ? 'manual_close_ignored'
                : 'close_ignored';
            $message = $this->closeReasonPrefix($closeReason) . ($activeLocalPosition
                ? 'No open Spot balance was found. The local position was reconciled as already closed by the exchange, and realized PNL was unavailable from the exchange response.'
                : ($clearedInheritedOpenState
                    ? 'The pre-existing Spot position is already closed. The bot is now ready for the next entry signal.'
                    : 'No open Spot balance was found to sell for this symbol.'));

            $this->recordHistory($bot, [
                'bot_position_id' => $activeLocalPosition?->id,
                'type' => 'trade',
                'name' => $historyName,
                'description' => $message,
                'pnl' => 0,
                'activity_source' => $activitySource,
            ]);

            return $this->result('ignored', $message, [
                'position_type' => $activeLocalPosition?->type ?? 'long',
                'close_source' => $resolvedCloseSource,
            ]);
        }

        $mode = $this->modeForBot($bot);
        $symbolInfo = $adapter->symbolInfo($bot->symbol, $mode);
        $closeableBaseAmount = $activeLocalPosition
            ? min($baseAmount, abs((float) $activeLocalPosition->contracts))
            : $baseAmount;
        $quantity = $this->formatQuantity($closeableBaseAmount, $symbolInfo);

        if ((float) $quantity > 0 && $this->orderRules->minNotional($symbolInfo) > 0) {
            $spotPrice = $adapter->latestPrice($bot->symbol, $mode);

            if (
                is_numeric($spotPrice)
                && $this->orderRules->isBelowMinimumNotional(
                    (float) $quantity,
                    (float) $spotPrice,
                    $symbolInfo
                )
            ) {
                $quantity = '0';
            }
        }

        if ((float) $quantity <= 0) {
            $dustAmount = $this->displayQuantity($baseAmount);
            $dustAsset = $this->baseAsset($bot, $positionResponse);

            if (!$activeLocalPosition) {
                $historyName = $closeSource === BotPosition::CLOSE_SOURCE_MANUAL_UI
                    ? 'manual_close_ignored'
                    : 'close_ignored';
                $message = 'The Spot position is already closed. Remaining '
                    . $dustAsset
                    . ' dust ('
                    . $dustAmount
                    . ') is below ' . $this->exchangeLabels->exchangeLabel($bot) . ' minimum size and cannot be sold.';

                $this->recordHistory($bot, [
                    'bot_position_id' => null,
                    'type' => 'trade',
                    'name' => $historyName,
                    'description' => $message,
                    'pnl' => 0,
                    'activity_source' => $activitySource,
                ]);

                return $this->result('ignored', $message, ['position_type' => 'long']);
            }

            $historyName = $closeSource === BotPosition::CLOSE_SOURCE_MANUAL_UI
                ? 'manual_close_failed'
                : 'close_failed';
            $message = $this->closeReasonPrefix($closeReason) . 'Remaining Spot balance ('
                . $dustAmount
                . ' '
                . $dustAsset
                . ') is below ' . $this->exchangeLabels->exchangeLabel($bot) . ' minimum size and cannot be sold.';

            $this->recordHistory($bot, [
                'bot_position_id' => $activeLocalPosition?->id,
                'type' => 'trade',
                'name' => $historyName,
                'description' => $message,
                'pnl' => 0,
                'activity_source' => $activitySource,
            ]);

            return $this->result('failed', $message, ['position_type' => 'long']);
        }

        $closeExecutionKey = $event !== null
            ? $this->closeExecutionKey($bot, $event)
            : null;
        $order = [
            'side' => 'SELL',
            'quantity' => $quantity,
            'leverage' => (int) $bot->leverage,
            'reduce_only' => false,
            'client_order_id' => $closeExecutionKey !== null
                ? $this->closeClientOrderId($closeExecutionKey)
                : $this->clientOrderId(
                    $bot->id,
                    $closeSource === BotPosition::CLOSE_SOURCE_MANUAL_UI ? 'manual_close' : 'close'
                ),
        ];

        if ($closeExecutionKey !== null && $event !== null) {
            return $this->prepareCloseExecution(
                $bot,
                $event,
                $closeExecutionKey,
                $activeLocalPosition,
                $order,
                $closeSource,
                'long',
                $positionResponse,
                $propagateToChildren,
                $closeReason,
                $activitySource
            );
        }

        return $this->placeAndRecordClose(
            $bot,
            $activeLocalPosition,
            $order,
            $closeSource,
            'long',
            $positionResponse,
            $propagateToChildren,
            $closeReason,
            $activitySource
        );
    }

    protected function existingCloseExecution(Bot $bot, object $event): ?BotOrderExecution
    {
        $executionKey = $this->closeExecutionKey($bot, $event);
        if ($executionKey === null) {
            return null;
        }

        $exact = BotOrderExecution::query()
            ->where('execution_key', $executionKey)
            ->first();

        if ($exact) {
            return $exact;
        }

        $reference = trim((string) ($event->order_execution_reference ?? ''));

        if (($event->source ?? null) !== BotPosition::CLOSE_SOURCE_MANUAL_UI
            || !str_starts_with($reference, 'manual-ui:')
        ) {
            return null;
        }

        $activePositionId = $bot->activePosition()->value('id');

        $query = BotOrderExecution::query()
            ->where('bot_id', $bot->id)
            ->where('source', BotPosition::CLOSE_SOURCE_MANUAL_UI)
            ->where('execution_key', 'like', 'close:%')
            ->whereIn('status', [
                BotOrderExecution::STATUS_PREPARED,
                BotOrderExecution::STATUS_SUBMITTED,
                BotOrderExecution::STATUS_UNKNOWN,
                BotOrderExecution::STATUS_EXCHANGE_FULFILLED,
            ]);

        if ($activePositionId) {
            $query->where('bot_position_id', (int) $activePositionId);
        } else {
            $query->whereNull('bot_position_id');
        }

        return $query->oldest('id')->first();
    }

    protected function closeExecutionKey(Bot $bot, object $event): ?string
    {
        if (!in_array((string) ($event->action ?? ''), ['close', 'close_only', 'reverse'], true)) {
            return null;
        }

        if (isset($event->bot_webhook_event_id) && (int) $event->bot_webhook_event_id > 0) {
            $material = 'webhook:' . (int) $event->bot_webhook_event_id . ':bot:' . $bot->id . ':leg:close';
        } elseif (!empty($event->propagation) && !empty($event->close_execution_key)) {
            $material = 'copy:' . (string) $event->close_execution_key . ':bot:' . $bot->id . ':leg:close';
        } elseif (isset($event->order_execution_reference)
            && trim((string) $event->order_execution_reference) !== ''
        ) {
            $material = 'reference:' . trim((string) $event->order_execution_reference)
                . ':bot:' . $bot->id . ':leg:close';
        } else {
            return null;
        }

        return 'close:' . hash('sha256', $material);
    }

    protected function closeClientOrderId(string $executionKey): string
    {
        return 'pslcl' . substr(hash('sha256', $executionKey), 0, 27);
    }

    protected function prepareCloseExecution(
        Bot $bot,
        object $event,
        string $executionKey,
        ?BotPosition $localPosition,
        array $order,
        string $closeSource,
        string $positionType,
        array $positionResponse,
        bool $propagateToChildren,
        ?string $closeReason,
        ?string $activitySource
    ): array {
        $existing = BotOrderExecution::query()->where('execution_key', $executionKey)->first();
        if ($existing) {
            return $this->resumeCloseExecution($bot, $event, $existing);
        }

        try {
            $execution = BotOrderExecution::query()->create([
                'bot_id' => $bot->id,
                'bot_position_id' => $localPosition?->id,
                'bot_webhook_event_id' => isset($event->bot_webhook_event_id)
                    ? (int) $event->bot_webhook_event_id
                    : null,
                'execution_key' => $executionKey,
                'client_order_id' => $order['client_order_id'],
                'source' => $closeSource,
                'position_type' => $positionType,
                'side' => strtoupper((string) $order['side']),
                'status' => BotOrderExecution::STATUS_PREPARED,
                'requested_quantity' => $order['quantity'],
                'request_payload' => array_merge($order, [
                    'symbol' => $bot->symbol,
                    'close_reason' => $closeReason,
                    'activity_source' => $activitySource,
                    'propagate_to_children' => $propagateToChildren,
                    'position_response' => $this->redactTechnicalData($positionResponse),
                ]),
                'status_message' => 'CLOSE order prepared before exchange submission.',
            ]);
        } catch (\Illuminate\Database\QueryException $exception) {
            $execution = BotOrderExecution::query()->where('execution_key', $executionKey)->first();
            if (!$execution) {
                throw $exception;
            }
        }

        return $this->resumeCloseExecution($bot, $event, $execution);
    }

    protected function resumeCloseExecution(
        Bot $bot,
        object $event,
        BotOrderExecution $execution
    ): array {
        if ((int) $execution->bot_id !== (int) $bot->id) {
            return $this->result('failed', 'CLOSE execution reference does not match this bot.');
        }

        if ($execution->status === BotOrderExecution::STATUS_COMPLETED) {
            return $this->completeCloseAfterFinalize($bot, $event, $execution);
        }

        if ($execution->status === BotOrderExecution::STATUS_FAILED) {
            return $this->result('failed', (string) ($execution->status_message ?: 'CLOSE order failed.'), [
                'position_type' => $execution->position_type,
                'execution_key' => $execution->execution_key,
                'client_order_id' => $execution->client_order_id,
            ]);
        }

        $adapter = $this->adapterForBot($bot);

        if ($execution->status === BotOrderExecution::STATUS_PREPARED) {
            return $this->submitCloseExecution($bot, $event, $execution, $adapter);
        }

        if ($execution->status === BotOrderExecution::STATUS_EXCHANGE_FULFILLED) {
            return $this->finalizeCloseExecution($bot, $event, $execution);
        }

        return $this->reconcileCloseExecution($bot, $event, $execution, $adapter);
    }

    protected function submitCloseExecution(
        Bot $bot,
        object $event,
        BotOrderExecution $execution,
        ExchangeAdapter $adapter
    ): array {
        $request = (array) $execution->request_payload;
        $exchangeOrder = [
            'symbol' => $bot->symbol,
            'side' => $execution->side,
            'quantity' => (string) $execution->requested_quantity,
            'leverage' => (int) ($request['leverage'] ?? $bot->leverage),
            'reduce_only' => (bool) ($request['reduce_only'] ?? true),
            'client_order_id' => $execution->client_order_id,
        ];

        if (array_key_exists('margin_mode', $request)) {
            $exchangeOrder['margin_mode'] = $request['margin_mode'];
        }

        $execution->forceFill([
            'status' => BotOrderExecution::STATUS_SUBMITTED,
            'submitted_at' => $execution->submitted_at ?: now(),
            'status_message' => 'CLOSE order submitted; awaiting exchange confirmation.',
        ])->save();

        try {
            $response = $adapter->placeMarketOrder($bot->exchangeApiKey, $exchangeOrder);
        } catch (\Throwable $exception) {
            $response = [
                'ok' => false,
                'status' => 'unknown',
                'message' => $exception->getMessage(),
                'data' => null,
            ];
        }

        $execution->forceFill([
            'exchange_order_id' => $this->extractExchangeOrderId($response),
            'response_payload' => $this->redactTechnicalData(['submission' => $response]),
        ])->save();

        if ($this->openSubmissionWasRejected($response)) {
            return $this->failCloseExecution(
                $bot,
                $execution,
                'CLOSE order rejected by the exchange: ' . (string) ($response['message'] ?? 'Unknown exchange error.')
            );
        }

        if ($this->closeResponseConfirmsFinalFill($response, (float) $execution->requested_quantity)) {
            $stored = is_array($execution->response_payload) ? $execution->response_payload : [];
            $stored['authoritative'] = $this->redactTechnicalData($response);
            $execution->forceFill([
                'status' => BotOrderExecution::STATUS_EXCHANGE_FULFILLED,
                'response_payload' => $stored,
                'status_message' => 'CLOSE order fill confirmed by the exchange; finalizing local state.',
                'exchange_fulfilled_at' => now(),
            ])->save();

            return $this->finalizeCloseExecution($bot, $event, $execution->fresh());
        }

        $execution->forceFill([
            'status' => BotOrderExecution::STATUS_UNKNOWN,
            'status_message' => 'CLOSE order requires reconciliation by stable client order ID.',
        ])->save();

        return $this->reconcileCloseExecution($bot, $event, $execution->fresh(), $adapter);
    }

    protected function reconcileCloseExecution(
        Bot $bot,
        object $event,
        BotOrderExecution $execution,
        ExchangeAdapter $adapter
    ): array {
        try {
            $queryResponse = $adapter->queryOrder(
                $bot->exchangeApiKey,
                $bot->symbol,
                $execution->client_order_id
            );
        } catch (\Throwable $exception) {
            $queryResponse = [
                'ok' => false,
                'status' => 'unknown',
                'message' => $exception->getMessage(),
                'data' => null,
            ];
        }

        $stored = is_array($execution->response_payload) ? $execution->response_payload : [];
        $stored['order_lookup'] = $this->redactTechnicalData($queryResponse);
        $attempts = (int) $execution->reconcile_attempts + 1;
        $orderData = $this->normalizedOrderData($queryResponse);
        $orderStatus = strtoupper(trim((string) ($orderData['status'] ?? '')));
        $filledQuantity = is_numeric($orderData['filled_quantity'] ?? null)
            ? max(0.0, (float) $orderData['filled_quantity'])
            : 0.0;
        $terminalStatus = $this->openOrderStatusIsTerminal($orderStatus);
        $requestedQuantity = max(0.0, (float) $execution->requested_quantity);
        $fullyFilled = in_array($orderStatus, ['FILLED', 'DONE'], true)
            && $filledQuantity + 0.000000000001 >= $requestedQuantity;

        $execution->forceFill([
            'reconcile_attempts' => $attempts,
            'exchange_order_id' => $this->extractExchangeOrderId($queryResponse) ?: $execution->exchange_order_id,
            'response_payload' => $stored,
        ])->save();

        if ($fullyFilled && $filledQuantity > 0) {
            $stored['authoritative'] = $this->redactTechnicalData($queryResponse);
            $execution->forceFill([
                'status' => BotOrderExecution::STATUS_EXCHANGE_FULFILLED,
                'response_payload' => $stored,
                'status_message' => 'CLOSE order confirmed by stable client order ID; finalizing local state.',
                'exchange_fulfilled_at' => $execution->exchange_fulfilled_at ?: now(),
            ])->save();

            return $this->finalizeCloseExecution($bot, $event, $execution->fresh());
        }

        if ($terminalStatus && $filledQuantity > 0) {
            $execution->forceFill([
                'status' => BotOrderExecution::STATUS_UNKNOWN,
                'response_payload' => $stored,
                'status_message' => 'CLOSE order ended after a partial fill. No replacement order will be submitted; exchange reconciliation is required.',
            ])->save();

            return $this->result('pending', (string) $execution->fresh()->status_message, [
                'position_type' => $execution->position_type,
                'execution_key' => $execution->execution_key,
                'client_order_id' => $execution->client_order_id,
            ]);
        }

        if ($terminalStatus) {
            return $this->failCloseExecution(
                $bot,
                $execution,
                'CLOSE order was ' . strtolower($orderStatus ?: 'rejected') . ' by the exchange.'
            );
        }

        $execution->forceFill([
            'status' => BotOrderExecution::STATUS_UNKNOWN,
            'response_payload' => $stored,
            'status_message' => 'CLOSE order outcome remains unresolved. No replacement order will be submitted.',
        ])->save();

        return $this->result('pending', (string) $execution->fresh()->status_message, [
            'position_type' => $execution->position_type,
            'execution_key' => $execution->execution_key,
            'client_order_id' => $execution->client_order_id,
        ]);
    }

    protected function closeResponseConfirmsFinalFill(array $response, float $requestedQuantity): bool
    {
        if (($response['ok'] ?? false) !== true) {
            return false;
        }

        $orderData = $this->normalizedOrderData($response);
        $status = strtoupper(trim((string) ($orderData['status'] ?? '')));
        $filledQuantity = is_numeric($orderData['filled_quantity'] ?? null)
            ? max(0.0, (float) $orderData['filled_quantity'])
            : 0.0;

        return in_array($status, ['FILLED', 'DONE'], true)
            && $filledQuantity > 0
            && $filledQuantity + 0.000000000001 >= max(0.0, $requestedQuantity);
    }

    protected function finalizeCloseExecution(
        Bot $bot,
        object $event,
        BotOrderExecution $execution
    ): array {
        DB::transaction(function () use ($bot, $execution): void {
            $lockedExecution = BotOrderExecution::query()->lockForUpdate()->findOrFail($execution->id);
            if ($lockedExecution->status === BotOrderExecution::STATUS_COMPLETED) {
                return;
            }

            if ($lockedExecution->status !== BotOrderExecution::STATUS_EXCHANGE_FULFILLED) {
                return;
            }

            $lockedBot = Bot::query()->lockForUpdate()->findOrFail($bot->id);
            $request = (array) $lockedExecution->request_payload;
            $response = $this->closeExecutionAuthoritativeResponse($lockedExecution);
            $closeSource = (string) $lockedExecution->source;
            $manualClose = $closeSource === BotPosition::CLOSE_SOURCE_MANUAL_UI;
            $closeReason = $request['close_reason'] ?? null;
            $activitySource = $request['activity_source'] ?? null;
            $position = $lockedExecution->bot_position_id !== null
                ? BotPosition::query()->lockForUpdate()->find($lockedExecution->bot_position_id)
                : null;

            $lockedBot->forceFill([
                'bot_closed' => now(),
                'bot_opened' => null,
                'position_sync_state' => Bot::POSITION_SYNC_READY,
                'inherited_position_type' => null,
            ])->save();

            if ($position) {
                $closingData = $this->redactTechnicalData($response);
                $closingData['close_source'] = $closeSource;
                $closingData['semantic_source'] = $activitySource;
                $knownCloseReasons = self::closeReasonPrefixes();

                if (!$manualClose && $closeReason !== null && isset($knownCloseReasons[$closeReason])) {
                    $closingData['close_reason'] = $closeReason;
                    $closingData['close_reason_message'] = rtrim($knownCloseReasons[$closeReason]);
                }

                $positionResponse = isset($request['position_response']) && is_array($request['position_response'])
                    ? $request['position_response']
                    : [];
                $localCloseEstimate = $this->localCloseEstimate($lockedBot, $position, $positionResponse);

                if ($localCloseEstimate !== null) {
                    $closingData['local_close_estimate'] = $localCloseEstimate;
                }

                $position->forceFill([
                    'price_exit' => null,
                    'closing_data' => $closingData,
                    'pnl' => 0,
                    'gross_pnl' => null,
                    'is_manual_close' => $manualClose,
                    'close_source' => $closeSource,
                    'close_status' => BotPosition::CLOSE_STATUS_PENDING_SYNC,
                    'close_client_order_id' => $lockedExecution->client_order_id,
                    'close_exchange_order_id' => $lockedExecution->exchange_order_id,
                    'close_requested_at' => $lockedExecution->submitted_at ?: now(),
                    'close_synced_at' => null,
                    'close_sync_error' => null,
                    'close_fee_amount' => null,
                    'close_fee_asset' => null,
                ])->save();
            }

            $reasonPrefix = $manualClose ? '' : $this->closeReasonPrefix($closeReason);
            $message = $manualClose
                ? 'Closed the position manually.'
                : $reasonPrefix . 'Closed position successfully.';
            $historyName = $manualClose ? 'manual_close_success' : 'close_success';

            $this->recordHistory($lockedBot, [
                'bot_position_id' => $position?->id,
                'bot_webhook_event_id' => $lockedExecution->bot_webhook_event_id,
                'type' => 'trade',
                'name' => $historyName,
                'description' => $message,
                'pnl' => 0,
                'activity_source' => null,
            ]);

            $lockedExecution->forceFill([
                'status' => BotOrderExecution::STATUS_COMPLETED,
                'status_message' => $message,
                'completed_at' => now(),
            ])->save();
        });

        return $this->completeCloseAfterFinalize($bot, $event, $execution->fresh());
    }

    protected function completeCloseAfterFinalize(
        Bot $bot,
        object $event,
        BotOrderExecution $execution
    ): array {
        $execution = $execution->fresh();
        if (!$execution || $execution->status !== BotOrderExecution::STATUS_COMPLETED) {
            return $this->result('pending', 'CLOSE local finalization is still pending.');
        }

        $request = (array) $execution->request_payload;
        $position = $execution->position()->first();
        $closeReason = $request['close_reason'] ?? null;
        $manualClose = $execution->source === BotPosition::CLOSE_SOURCE_MANUAL_UI;

        if ($execution->protection_processed_at === null) {
            $this->slTpService->disarmOneTimeTargetPrice($bot, $closeReason, $position);

            $closeSyncResult = null;
            if ($position && ($manualClose || $this->isSpotBot($bot))) {
                try {
                    $closeSyncResult = $this->positionCloseSync->sync($position->fresh() ?: $position);
                } catch (\Throwable) {
                    $closeSyncResult = null;
                }
            }

            if ($position && !in_array($closeSyncResult, ['synced', 'synced_fallback'], true)) {
                SyncClosedBotPosition::dispatch($position->id)
                    ->onConnection('database');
            }

            if (!$bot->is_child_bot) {
                $this->slTpService->cancelSlTpOrders($bot, $position);
            }

            $execution->forceFill(['protection_processed_at' => now()])->save();
        }

        if (!$bot->is_child_bot && $execution->copy_dispatched_at === null) {
            if ((bool) ($request['propagate_to_children'] ?? true)) {
                $this->copyService->propagateToChildren($bot, 'close', [
                    'side' => null,
                    'position_type' => $execution->position_type,
                    'close_execution_key' => $execution->execution_key,
                ]);
            }

            $execution->forceFill(['copy_dispatched_at' => now()])->save();
        }

        return $this->result('success', (string) ($execution->fresh()->status_message ?: 'Closed position successfully.'), [
            'position_type' => $execution->position_type,
            'bot_position_id' => $execution->bot_position_id,
            'execution_key' => $execution->execution_key,
            'client_order_id' => $execution->client_order_id,
        ]);
    }

    protected function failCloseExecution(
        Bot $bot,
        BotOrderExecution $execution,
        string $message
    ): array {
        DB::transaction(function () use ($bot, $execution, $message): void {
            $lockedExecution = BotOrderExecution::query()->lockForUpdate()->findOrFail($execution->id);
            if ($lockedExecution->status === BotOrderExecution::STATUS_FAILED) {
                return;
            }

            $manualClose = $lockedExecution->source === BotPosition::CLOSE_SOURCE_MANUAL_UI;
            $lockedExecution->forceFill([
                'status' => BotOrderExecution::STATUS_FAILED,
                'status_message' => $message,
            ])->save();

            $this->recordHistory($bot, [
                'bot_position_id' => $lockedExecution->bot_position_id,
                'bot_webhook_event_id' => $lockedExecution->bot_webhook_event_id,
                'type' => 'trade',
                'name' => $manualClose ? 'manual_close_failed' : 'close_failed',
                'description' => $message,
                'pnl' => 0,
                'activity_source' => data_get($lockedExecution->request_payload, 'activity_source'),
            ]);
        });

        return $this->result('failed', $message, [
            'position_type' => $execution->position_type,
            'execution_key' => $execution->execution_key,
            'client_order_id' => $execution->client_order_id,
        ]);
    }

    protected function closeExecutionAuthoritativeResponse(BotOrderExecution $execution): array
    {
        $stored = is_array($execution->response_payload) ? $execution->response_payload : [];

        $authoritative = $stored['authoritative'] ?? null;
        if (is_array($authoritative)) {
            return $authoritative;
        }

        $lookup = $stored['order_lookup'] ?? null;
        if (is_array($lookup) && ($lookup['ok'] ?? false) === true) {
            return $lookup;
        }

        $submission = $stored['submission'] ?? null;
        if (is_array($submission)) {
            return $submission;
        }

        return $stored;
    }

    protected function existingOpenExecution(Bot $bot, object $event): ?BotOrderExecution
    {
        if (($event->action ?? null) !== 'open') {
            return null;
        }

        $executionKey = $this->openExecutionKey($bot, $event, false);
        if ($executionKey === null) {
            return null;
        }

        $exact = BotOrderExecution::query()
            ->where('execution_key', $executionKey)
            ->first();

        if ($exact) {
            return $exact;
        }

        $reference = trim((string) ($event->order_execution_reference ?? ''));

        if (($event->source ?? null) !== BotPosition::CLOSE_SOURCE_MANUAL_UI
            || !str_starts_with($reference, 'manual-ui:')
        ) {
            return null;
        }

        return BotOrderExecution::query()
            ->where('bot_id', $bot->id)
            ->where('source', BotPosition::CLOSE_SOURCE_MANUAL_UI)
            ->where('execution_key', 'like', 'open:%')
            ->whereIn('status', [
                BotOrderExecution::STATUS_PREPARED,
                BotOrderExecution::STATUS_SUBMITTED,
                BotOrderExecution::STATUS_UNKNOWN,
                BotOrderExecution::STATUS_EXCHANGE_FULFILLED,
            ])
            ->oldest('id')
            ->first();
    }

    protected function openExecutionKey(Bot $bot, object $event, bool $isReversal): ?string
    {
        if ($isReversal) {
            if (empty($event->reversal_close_execution_key)) {
                return null;
            }

            $material = 'reversal:' . (string) $event->reversal_close_execution_key
                . ':bot:' . $bot->id . ':leg:open';
        } elseif (isset($event->bot_webhook_event_id) && (int) $event->bot_webhook_event_id > 0) {
            $material = 'webhook:' . (int) $event->bot_webhook_event_id . ':bot:' . $bot->id . ':leg:open';
        } elseif (!empty($event->propagation) && !empty($event->open_execution_key)) {
            $material = 'copy:' . (string) $event->open_execution_key . ':bot:' . $bot->id . ':leg:open';
        } elseif (isset($event->order_execution_reference)
            && trim((string) $event->order_execution_reference) !== ''
        ) {
            $material = 'reference:' . trim((string) $event->order_execution_reference)
                . ':bot:' . $bot->id . ':leg:open';
        } else {
            return null;
        }

        return 'open:' . hash('sha256', $material);
    }

    protected function openClientOrderId(string $executionKey): string
    {
        return 'pslop' . substr(hash('sha256', $executionKey), 0, 27);
    }

    protected function prepareOpenExecution(
        Bot $bot,
        object $event,
        string $executionKey,
        array $order,
        string $price,
        string $activitySource,
        ?array $slTpConfig,
        bool $isReversal = false
    ): array {
        $existing = BotOrderExecution::query()->where('execution_key', $executionKey)->first();
        if ($existing) {
            return $this->resumeOpenExecution($bot, $event, $existing);
        }

        try {
            $execution = BotOrderExecution::query()->create([
                'bot_id' => $bot->id,
                'bot_webhook_event_id' => isset($event->bot_webhook_event_id)
                    ? (int) $event->bot_webhook_event_id
                    : null,
                'execution_key' => $executionKey,
                'client_order_id' => $order['client_order_id'],
                'source' => (string) ($event->source ?? BotPosition::CLOSE_SOURCE_BOT_SIGNAL),
                'position_type' => strtolower((string) ($event->position_type ?? (strtolower((string) $order['side']) === 'sell' ? 'short' : 'long'))),
                'side' => strtoupper((string) $order['side']),
                'status' => BotOrderExecution::STATUS_PREPARED,
                'requested_quantity' => $order['quantity'],
                'request_payload' => array_merge($order, [
                    'symbol' => $bot->symbol,
                    'fallback_price' => $price,
                    'activity_source' => $activitySource,
                    'sl_tp_config' => $slTpConfig,
                    'is_reversal' => $isReversal,
                ]),
                'status_message' => 'OPEN order prepared before exchange submission.',
            ]);
        } catch (\Illuminate\Database\QueryException $exception) {
            // Concurrent workers may race on the unique execution key. Re-read
            // the durable winner; only rethrow if the collision was unrelated.
            $execution = BotOrderExecution::query()->where('execution_key', $executionKey)->first();
            if (!$execution) {
                throw $exception;
            }
        }

        return $this->resumeOpenExecution($bot, $event, $execution);
    }

    protected function resumeOpenExecution(
        Bot $bot,
        object $event,
        BotOrderExecution $execution
    ): array {
        if ((int) $execution->bot_id !== (int) $bot->id) {
            return $this->result('failed', 'OPEN execution reference does not match this bot.');
        }

        if ($execution->status === BotOrderExecution::STATUS_COMPLETED) {
            return $this->completeOpenAfterFinalize($bot, $event, $execution);
        }

        if ($execution->status === BotOrderExecution::STATUS_FAILED) {
            return $this->result('failed', (string) ($execution->status_message ?: 'OPEN order failed.'));
        }

        $adapter = $this->adapterForBot($bot);

        if ($execution->status === BotOrderExecution::STATUS_PREPARED) {
            return $this->submitOpenExecution($bot, $event, $execution, $adapter);
        }

        if ($execution->status === BotOrderExecution::STATUS_EXCHANGE_FULFILLED) {
            return $this->finalizeOpenExecution($bot, $event, $execution);
        }

        return $this->reconcileOpenExecution($bot, $event, $execution, $adapter);
    }

    protected function submitOpenExecution(
        Bot $bot,
        object $event,
        BotOrderExecution $execution,
        ExchangeAdapter $adapter
    ): array {
        $order = (array) $execution->request_payload;

        $execution->forceFill([
            'status' => BotOrderExecution::STATUS_SUBMITTED,
            'submitted_at' => $execution->submitted_at ?: now(),
            'status_message' => 'OPEN order submitted; awaiting exchange confirmation.',
        ])->save();

        try {
            $response = $adapter->placeMarketOrder($bot->exchangeApiKey, [
                'symbol' => $bot->symbol,
                'side' => $execution->side,
                'quantity' => (string) $execution->requested_quantity,
                'leverage' => (int) ($order['leverage'] ?? $bot->leverage),
                'margin_mode' => $order['margin_mode'] ?? $bot->normalizedMarginMode(),
                'reduce_only' => false,
                'client_order_id' => $execution->client_order_id,
            ]);
        } catch (\Throwable $exception) {
            $response = [
                'ok' => false,
                'status' => 'unknown',
                'message' => $exception->getMessage(),
                'data' => null,
            ];
        }

        $execution->forceFill([
            'exchange_order_id' => $this->extractExchangeOrderId($response),
            'response_payload' => $this->redactTechnicalData(['submission' => $response]),
        ])->save();

        if ($this->openSubmissionWasRejected($response)) {
            return $this->failOpenExecution(
                $bot,
                $execution,
                'OPEN order rejected by the exchange: ' . (string) ($response['message'] ?? 'Unknown exchange error.')
            );
        }

        if ($this->openResponseConfirmsFinalFill($response)) {
            if (!$this->isSpotBot($bot) || $this->spotAccounting->hasAuthoritativeFeeEvidence($response)) {
                $execution->forceFill([
                    'status' => BotOrderExecution::STATUS_EXCHANGE_FULFILLED,
                    'status_message' => 'OPEN order fill confirmed by the exchange; finalizing local state.',
                    'exchange_fulfilled_at' => now(),
                ])->save();

                return $this->finalizeOpenExecution($bot, $event, $execution->fresh());
            }
        }

        $execution->forceFill([
            'status' => BotOrderExecution::STATUS_UNKNOWN,
            'status_message' => 'OPEN order requires reconciliation by stable client order ID.',
        ])->save();

        return $this->reconcileOpenExecution($bot, $event, $execution->fresh(), $adapter);
    }

    protected function reconcileOpenExecution(
        Bot $bot,
        object $event,
        BotOrderExecution $execution,
        ExchangeAdapter $adapter
    ): array {
        try {
            $queryResponse = $adapter->queryOrder(
                $bot->exchangeApiKey,
                $bot->symbol,
                $execution->client_order_id
            );
        } catch (\Throwable $exception) {
            $queryResponse = [
                'ok' => false,
                'status' => 'unknown',
                'message' => $exception->getMessage(),
                'data' => null,
            ];
        }

        $stored = is_array($execution->response_payload) ? $execution->response_payload : [];
        $submissionResponse = isset($stored['submission']) && is_array($stored['submission'])
            ? $stored['submission']
            : [];
        $stored['order_lookup'] = $this->redactTechnicalData($queryResponse);
        $attempts = (int) $execution->reconcile_attempts + 1;
        $orderData = $this->normalizedOrderData($queryResponse);
        $orderStatus = strtoupper(trim((string) ($orderData['status'] ?? '')));
        $filledQuantity = is_numeric($orderData['filled_quantity'] ?? null)
            ? max(0.0, (float) $orderData['filled_quantity'])
            : 0.0;
        $averageFillPrice = is_numeric($orderData['average_fill_price'] ?? null)
            ? max(0.0, (float) $orderData['average_fill_price'])
            : 0.0;
        $terminalStatus = $this->openOrderStatusIsTerminal($orderStatus);
        $filledStatus = in_array($orderStatus, ['FILLED', 'DONE'], true)
            || ($terminalStatus && $filledQuantity > 0);

        $execution->forceFill([
            'reconcile_attempts' => $attempts,
            'exchange_order_id' => $this->extractExchangeOrderId($queryResponse) ?: $execution->exchange_order_id,
            'response_payload' => $stored,
        ])->save();

        if ($filledStatus && $filledQuantity > 0 && $averageFillPrice > 0) {
            if ($this->isSpotBot($bot)) {
                try {
                    $fillLookupResponse = $adapter->closeOrderDetails(
                        $bot->exchangeApiKey,
                        $bot->symbol,
                        $execution->client_order_id,
                        $execution->exchange_order_id
                    );
                } catch (\Throwable $exception) {
                    $fillLookupResponse = [
                        'ok' => false,
                        'status' => 'unknown',
                        'message' => $exception->getMessage(),
                        'data' => null,
                    ];
                }

                $stored = is_array($execution->response_payload) ? $execution->response_payload : [];
                $stored['fill_lookup'] = $this->redactTechnicalData($fillLookupResponse);
                $mergedOrderData = $this->spotAccounting->mergedOrderData(
                    $submissionResponse,
                    $queryResponse,
                    $fillLookupResponse
                );

                if ((float) ($mergedOrderData['filled_quantity'] ?? 0) <= 0
                    || (float) ($mergedOrderData['average_fill_price'] ?? 0) <= 0
                    || !$this->spotAccounting->hasAuthoritativeFeeEvidence(
                        $submissionResponse,
                        $queryResponse,
                        $fillLookupResponse
                    )
                ) {
                    $execution->forceFill([
                        'status' => BotOrderExecution::STATUS_UNKNOWN,
                        'response_payload' => $stored,
                        'status_message' => 'OPEN Spot fill is confirmed, but fee-complete fill details are not available yet. No replacement order will be submitted.',
                    ])->save();

                    return $this->result('pending', (string) $execution->fresh()->status_message, [
                        'execution_key' => $execution->execution_key,
                        'client_order_id' => $execution->client_order_id,
                    ]);
                }

                $authoritativeResponse = [
                    'ok' => true,
                    'status' => 'success',
                    'data' => [
                        'normalized_order' => $mergedOrderData,
                    ],
                ];
                $stored['authoritative'] = $this->redactTechnicalData($authoritativeResponse);
            } else {
                $authoritativeResponse = $queryResponse;
                $stored['authoritative'] = $this->redactTechnicalData($authoritativeResponse);
            }

            $execution->forceFill([
                'status' => BotOrderExecution::STATUS_EXCHANGE_FULFILLED,
                'response_payload' => $stored,
                'status_message' => 'OPEN order confirmed by stable client order ID; finalizing local state.',
                'exchange_fulfilled_at' => $execution->exchange_fulfilled_at ?: now(),
            ])->save();

            return $this->finalizeOpenExecution($bot, $event, $execution->fresh());
        }

        if ($terminalStatus) {
            return $this->failOpenExecution(
                $bot,
                $execution,
                'OPEN order was ' . strtolower($orderStatus ?: 'rejected') . ' by the exchange.'
            );
        }

        $execution->forceFill([
            'status' => BotOrderExecution::STATUS_UNKNOWN,
            'response_payload' => $stored,
            'status_message' => 'OPEN order outcome remains unresolved. No replacement order will be submitted.',
        ])->save();

        return $this->result('pending', (string) $execution->fresh()->status_message, [
            'execution_key' => $execution->execution_key,
            'client_order_id' => $execution->client_order_id,
        ]);
    }

    protected function openResponseConfirmsFinalFill(array $response): bool
    {
        if (($response['ok'] ?? false) !== true) {
            return false;
        }

        $orderData = $this->normalizedOrderData($response);
        $status = strtoupper(trim((string) ($orderData['status'] ?? '')));
        $filledQuantity = is_numeric($orderData['filled_quantity'] ?? null)
            ? max(0.0, (float) $orderData['filled_quantity'])
            : 0.0;
        $averageFillPrice = is_numeric($orderData['average_fill_price'] ?? null)
            ? max(0.0, (float) $orderData['average_fill_price'])
            : 0.0;

        return (in_array($status, ['FILLED', 'DONE'], true)
                || ($this->openOrderStatusIsTerminal($status) && $filledQuantity > 0))
            && $filledQuantity > 0
            && $averageFillPrice > 0;
    }

    protected function openOrderStatusIsTerminal(string $status): bool
    {
        return in_array(strtoupper(trim($status)), [
            'CANCELED',
            'CANCELLED',
            'REJECTED',
            'EXPIRED',
            'PARTIALLY_FILLED_CANCELED',
            'PARTIALLY_FILLED_CANCELLED',
        ], true);
    }

    protected function finalizeOpenExecution(
        Bot $bot,
        object $event,
        BotOrderExecution $execution
    ): array {
        DB::transaction(function () use ($bot, $execution): void {
            $lockedExecution = BotOrderExecution::query()->lockForUpdate()->findOrFail($execution->id);
            if ($lockedExecution->status === BotOrderExecution::STATUS_COMPLETED) {
                return;
            }

            if ($lockedExecution->status !== BotOrderExecution::STATUS_EXCHANGE_FULFILLED) {
                return;
            }

            $lockedBot = Bot::query()->lockForUpdate()->findOrFail($bot->id);
            $order = (array) $lockedExecution->request_payload;
            $response = $this->openExecutionAuthoritativeResponse($lockedExecution);
            $fallbackPrice = (float) ($order['fallback_price'] ?? 0);
            $metrics = $this->resolveOpenExecutionMetrics($lockedBot, $response, $order, $fallbackPrice);
            $localSide = strtolower((string) $lockedExecution->side);
            $slTpConfig = isset($order['sl_tp_config']) && is_array($order['sl_tp_config'])
                ? $order['sl_tp_config']
                : null;

            $position = BotPosition::query()->create([
                'bot_id' => $lockedBot->id,
                'side' => $localSide,
                'type' => $lockedExecution->position_type,
                'price_entry' => $metrics['price_entry'],
                'contracts' => $metrics['contracts'],
                'pnl' => 0,
                'opening_data' => $this->redactTechnicalData($response),
                'sl_tp_config' => $slTpConfig,
                'is_manual_close' => false,
                'close_source' => null,
            ]);

            $lockedBot->forceFill([
                'bot_opened' => now(),
                'bot_closed' => null,
                'position_sync_state' => Bot::POSITION_SYNC_READY,
                'inherited_position_type' => null,
                'total_trades' => (int) $lockedBot->total_trades + 1,
            ])->save();

            $isReversal = (bool) ($order['is_reversal'] ?? false);
            $message = $isReversal
                ? 'Opened reversal position successfully.'
                : 'Opened position successfully.';
            $this->recordHistory($lockedBot, [
                'bot_position_id' => $position->id,
                'bot_webhook_event_id' => $lockedExecution->bot_webhook_event_id,
                'type' => 'trade',
                'name' => $isReversal ? 'reversal_open_success' : 'open_success',
                'description' => $message,
                'pnl' => 0,
                'amount' => $metrics['amount'],
                'activity_source' => $order['activity_source'] ?? null,
            ]);

            $lockedExecution->forceFill([
                'bot_position_id' => $position->id,
                'status' => BotOrderExecution::STATUS_COMPLETED,
                'status_message' => $message,
                'completed_at' => now(),
            ])->save();
        });

        return $this->completeOpenAfterFinalize($bot, $event, $execution->fresh());
    }

    protected function completeOpenAfterFinalize(
        Bot $bot,
        object $event,
        BotOrderExecution $execution
    ): array {
        $execution = $execution->fresh();
        if (!$execution || $execution->status !== BotOrderExecution::STATUS_COMPLETED) {
            return $this->result('pending', 'OPEN local finalization is still pending.');
        }

        $position = $execution->position()->first();
        if (!$position) {
            return $this->result('pending', 'OPEN is completed at the exchange but the local position link is unavailable.');
        }

        $request = (array) $execution->request_payload;

        if (!$bot->is_child_bot && $execution->copy_dispatched_at === null) {
            $this->copyService->propagateToChildren($bot, 'open', [
                'side' => $execution->side,
                'position_type' => $execution->position_type,
                'sl_tp_config' => isset($request['sl_tp_config']) && is_array($request['sl_tp_config'])
                    ? $request['sl_tp_config']
                    : null,
                'open_execution_key' => $execution->execution_key,
            ]);
            $execution->forceFill(['copy_dispatched_at' => now()])->save();
        }

        if (!$bot->is_child_bot && $execution->protection_processed_at === null) {
            $fallbackSlTpBot = $bot;
            if ($this->slTpService->hasEffectiveConfiguration($fallbackSlTpBot, $position)) {
                $this->slTpService->placeSlTpOrders($fallbackSlTpBot, $position, $bot);
            }
            $execution->forceFill(['protection_processed_at' => now()])->save();
        }

        return $this->result('success', (string) ($execution->fresh()->status_message ?: 'Opened position successfully.'), [
            'position_type' => $execution->position_type,
            'bot_position_id' => $execution->bot_position_id,
            'execution_key' => $execution->execution_key,
            'client_order_id' => $execution->client_order_id,
        ]);
    }

    protected function failOpenExecution(
        Bot $bot,
        BotOrderExecution $execution,
        string $message
    ): array {
        DB::transaction(function () use ($bot, $execution, $message): void {
            $lockedExecution = BotOrderExecution::query()->lockForUpdate()->findOrFail($execution->id);
            if ($lockedExecution->status === BotOrderExecution::STATUS_FAILED) {
                return;
            }

            $lockedExecution->forceFill([
                'status' => BotOrderExecution::STATUS_FAILED,
                'status_message' => $message,
            ])->save();

            $this->recordHistory($bot, [
                'bot_webhook_event_id' => $lockedExecution->bot_webhook_event_id,
                'type' => 'trade',
                'name' => (bool) data_get($lockedExecution->request_payload, 'is_reversal', false)
                    ? 'reversal_open_failed'
                    : 'open_failed',
                'description' => $message,
                'pnl' => 0,
                'activity_source' => data_get($lockedExecution->request_payload, 'activity_source'),
            ]);
        });

        return $this->result('failed', $message, [
            'execution_key' => $execution->execution_key,
            'client_order_id' => $execution->client_order_id,
        ]);
    }

    protected function openSubmissionWasRejected(array $response): bool
    {
        $httpStatus = (int) ($response['http_status'] ?? 0);

        return ($response['ok'] ?? false) !== true
            && in_array(strtolower((string) ($response['status'] ?? '')), ['failed', 'rejected'], true)
            && $httpStatus >= 400
            && $httpStatus < 500;
    }

    protected function openExecutionAuthoritativeResponse(BotOrderExecution $execution): array
    {
        $stored = is_array($execution->response_payload) ? $execution->response_payload : [];
        $authoritative = $stored['authoritative'] ?? null;
        if (is_array($authoritative) && ($authoritative['ok'] ?? false) === true) {
            return $authoritative;
        }

        $lookup = $stored['order_lookup'] ?? null;
        if (is_array($lookup) && ($lookup['ok'] ?? false) === true) {
            return $lookup;
        }

        $submission = $stored['submission'] ?? null;
        if (is_array($submission)) {
            return $submission;
        }

        return $stored;
    }

    protected function placeAndRecordOpen(
        Bot $bot,
        array $order,
        string $price,
        bool $isReversal = false,
        ?int $webhookEventId = null,
        ?string $activitySource = null,
        ?array $slTpConfig = null
    ): array
    {
        $adapter = $this->adapterForBot($bot);
        $response = $adapter->placeMarketOrder($bot->exchangeApiKey, array_merge($order, [
            'symbol' => $bot->symbol,
        ]));
        $response = $this->resolveUnknownOrder($bot, $order['client_order_id'], $response);

        $status = $this->normalizeExchangeStatus($response);
        $historyName = ($isReversal ? 'reversal_open_' : 'open_') . $status;
        $message = $status === 'success'
            ? ($isReversal ? 'Opened reversal position successfully.' : 'Opened position successfully.')
            : ($response['message'] ?? $this->exchangeLabels->exchangeLabel($bot) . ' order failed.');

        $localPositionId = null;
        $openAmount = null;
        if ($status === 'success') {
            $localSide = strtolower($order['side']);
            $execution = $this->resolveOpenExecutionMetrics($bot, $response, $order, (float) $price);
            $openAmount = $execution['amount'];

            $newPosition = BotPosition::create([
                'bot_id' => $bot->id,
                'side' => $localSide,
                'type' => $localSide === 'buy' ? 'long' : 'short',
                'price_entry' => $execution['price_entry'],
                'contracts' => $execution['contracts'],
                'pnl' => 0,
                'opening_data' => $this->redactTechnicalData($response),
                'sl_tp_config' => $slTpConfig,
                'is_manual_close' => false,
                'close_source' => null,
            ]);

            $localPositionId = $newPosition->id;

            $bot->update([
                'bot_opened' => now(),
                'bot_closed' => null,
                'position_sync_state' => Bot::POSITION_SYNC_READY,
                'inherited_position_type' => null,
                'total_trades' => $bot->total_trades + 1,
            ]);
        }

        $this->recordHistory($bot, [
            'bot_position_id' => $localPositionId,
            'bot_webhook_event_id' => $webhookEventId,
            'type' => 'trade',
            'name' => $historyName,
            'description' => $message,
            'pnl' => 0,
            'amount' => $openAmount,
            'activity_source' => $activitySource,
        ]);

        if ($status === 'success' && !$bot->is_child_bot) {
            $this->copyService->propagateToChildren($bot, $status === 'success' ? 'open' : 'open_failed', [
                'side' => $order['side'] ?? null,
                'position_type' => strtolower($order['side']) === 'buy' ? 'long' : 'short',
                'sl_tp_config' => $slTpConfig,
            ]);

            $newPosition = BotPosition::find($localPositionId);
            $fallbackSlTpBot = $bot->is_child_bot
                ? $bot->parentBot
                : $bot;

            if ($newPosition && $fallbackSlTpBot
                && $this->slTpService->hasEffectiveConfiguration($fallbackSlTpBot, $newPosition)) {
                $this->slTpService->placeSlTpOrders(
                    $fallbackSlTpBot,
                    $newPosition,
                    $bot
                );
            }
        }

        return $this->result($status, $message, [
            'position_type' => strtolower($order['side']) === 'buy' ? 'long' : 'short',
            'bot_position_id' => $localPositionId,
        ]);
    }

    protected function placeAndRecordClose(
        Bot $bot,
        ?BotPosition $localPosition,
        array $order,
        string $closeSource,
        string $positionType,
        array $positionResponse,
        bool $propagateToChildren = true,
        ?string $closeReason = null,
        ?string $activitySource = null
    ): array {
        $adapter = $this->adapterForBot($bot);
        $response = $adapter->placeMarketOrder($bot->exchangeApiKey, array_merge($order, [
            'symbol' => $bot->symbol,
        ]));
        $response = $this->resolveUnknownOrder($bot, $order['client_order_id'], $response);

        $status = $this->normalizeExchangeStatus($response);
        $manualClose = $closeSource === BotPosition::CLOSE_SOURCE_MANUAL_UI;
        $historyName = ($manualClose ? 'manual_close_' : 'close_') . $status;
        $reasonPrefix = $manualClose ? '' : $this->closeReasonPrefix($closeReason);
        $message = $status === 'success'
            ? ($manualClose ? 'Closed the position manually.' : $reasonPrefix . 'Closed position successfully.')
            : $reasonPrefix . ($response['message'] ?? $this->exchangeLabels->exchangeLabel($bot) . ' order failed.');

        $pnl = 0;

        if ($status === 'success') {
            $bot->update([
                'bot_closed' => now(),
                'bot_opened' => null,
                'position_sync_state' => Bot::POSITION_SYNC_READY,
                'inherited_position_type' => null,
            ]);

            if ($localPosition) {
                $closingData = $this->redactTechnicalData($response);
                // SL/TP semantic close reason is stored beside the exchange response.
                $closingData['close_source'] = $closeSource;
                $closingData['semantic_source'] = $activitySource;
                $knownCloseReasons = self::closeReasonPrefixes();

                if (!$manualClose && $closeReason !== null && isset($knownCloseReasons[$closeReason])) {
                    $closingData['close_reason'] = $closeReason;
                    $closingData['close_reason_message'] = rtrim($knownCloseReasons[$closeReason]);
                }
                $localCloseEstimate = $this->localCloseEstimate($bot, $localPosition, $positionResponse);

                if ($localCloseEstimate !== null) {
                    $closingData['local_close_estimate'] = $localCloseEstimate;
                }

                $localPosition->update([
                    'price_exit' => null,
                    'closing_data' => $closingData,
                    'pnl' => 0,
                    'gross_pnl' => null,
                    'is_manual_close' => $manualClose,
                    'close_source' => $closeSource,
                    'close_status' => BotPosition::CLOSE_STATUS_PENDING_SYNC,
                    'close_client_order_id' => $order['client_order_id'] ?? null,
                    'close_exchange_order_id' => $this->extractExchangeOrderId($response),
                    'close_requested_at' => now(),
                    'close_synced_at' => null,
                    'close_sync_error' => null,
                    'close_fee_amount' => null,
                    'close_fee_asset' => null,
                ]);
            }
        }

        if ($status === 'success') {
            $this->slTpService->disarmOneTimeTargetPrice(
                $bot,
                $closeReason,
                $localPosition
            );
        }

        $this->recordHistory($bot, [
            'bot_position_id' => $localPosition?->id,
            'type' => 'trade',
            'name' => $historyName,
            'description' => $message,
            'pnl' => $pnl,
            'activity_source' => $status === 'success' ? null : $activitySource,
        ]);

        $closeSyncResult = null;

        if ($status === 'success'
            && $localPosition
            && ($manualClose || $this->isSpotBot($bot))
        ) {
            try {
                $closeSyncResult = $this->positionCloseSync->sync($localPosition->fresh() ?: $localPosition);
            } catch (\Throwable) {
                // A successful close must remain successful when its read-only
                // result lookup needs the normal queued reconciliation path.
                $closeSyncResult = null;
            }
        }

        if ($status === 'success'
            && $localPosition
            && !in_array($closeSyncResult, ['synced', 'synced_fallback'], true)
        ) {
            SyncClosedBotPosition::dispatch($localPosition->id)
                ->onConnection('database');
        }

        if ($status === 'success' && !$bot->is_child_bot) {
            if ($propagateToChildren) {
                $this->copyService->propagateToChildren($bot, 'close', [
                    'side' => null,
                    'position_type' => $positionType,
                ]);
            }

            $this->slTpService->cancelSlTpOrders($bot, $localPosition);
        }

        return $this->result($status, $message, ['position_type' => $positionType]);
    }

    protected function localCloseEstimate(Bot $bot, BotPosition $position, array $positionResponse): ?array
    {
        $normalizedPosition = $this->normalizedPositionData($positionResponse);
        $priceExit = is_numeric($normalizedPosition['current_price'] ?? null)
            ? (float) $normalizedPosition['current_price']
            : 0.0;
        $netPnl = is_numeric($normalizedPosition['unrealized_pnl'] ?? null)
            ? round((float) $normalizedPosition['unrealized_pnl'], 8)
            : null;

        if ($priceExit <= 0 && $netPnl !== null && (float) $position->contracts > 0) {
            $entry = (float) $position->price_entry;
            $contracts = (float) $position->contracts;
            $priceExit = strtolower((string) $position->side) === 'buy'
                ? $entry + ($netPnl / $contracts)
                : $entry - ($netPnl / $contracts);
        }

        if ($priceExit <= 0 && $netPnl === null) {
            return null;
        }

        return [
            'price_exit' => $priceExit > 0 ? round($priceExit, 8) : null,
            'net_pnl' => $netPnl,
            'source' => 'pre_close_position_snapshot',
            'captured_at' => now()->toIso8601String(),
        ];
    }

    protected function reconcileLocallyClosedPosition(
        Bot $bot,
        BotPosition $position,
        array $positionResponse,
        string $closeSource
    ): ?string {
        $closeReason = $closeSource === BotPosition::CLOSE_SOURCE_EXCHANGE_AUTO_CLOSED
            ? $this->slTpService->resolveCloseReasonForPrice(
                $bot,
                $position,
                (float) ($this->normalizedPositionData($positionResponse)['current_price'] ?? 0)
            )
            : null;

        $closingData = $this->redactTechnicalData(
            $positionResponse
        );

        if ($closeReason !== null) {
            $closingData['close_reason'] = $closeReason;
            $closingData['close_reason_message'] = rtrim(
                self::closeReasonPrefixes()[$closeReason] ?? ''
            );
        }

        $position->update([
            'price_exit' => null,
            'closing_data' => $closingData,
            'pnl' => 0,
            'gross_pnl' => null,
            'is_manual_close' => false,
            'close_source' => $closeSource,
            'close_status' => BotPosition::CLOSE_STATUS_SYNCED,
            'close_client_order_id' => null,
            'close_exchange_order_id' => null,
            'close_requested_at' => now(),
            'close_synced_at' => now(),
            'close_sync_error' => null,
            'close_fee_amount' => null,
            'close_fee_asset' => null,
        ]);

        $bot->update([
            'bot_closed' => now(),
            'bot_opened' => null,
            'position_sync_state' => Bot::POSITION_SYNC_READY,
            'inherited_position_type' => null,
        ]);

        $this->slTpService->disarmOneTimeTargetPrice(
            $bot,
            $closeReason,
            $position
        );
        $this->slTpService->cancelSlTpOrders($bot, $position);

        BotHistory::query()->firstOrCreate([
            'bot_id' => $bot->id,
            'bot_position_id' => $position->id,
            'name' => 'position_reconciliation_warning',
        ], [
            'bot_webhook_event_id' => null,
            'type' => 'trade',
            'description' => 'The exchange was already flat, so the local position was reconciled without authoritative realized PnL.',
            'pnl' => 0,
        ]);

        return $closeReason;
    }

    protected function clearInheritedOpenState(Bot $bot, ?BotPosition $activeLocalPosition): bool
    {
        if ($activeLocalPosition || !$bot->isAwaitingFlat()) {
            return false;
        }

        $bot->update([
            'bot_closed' => now(),
            'bot_opened' => null,
            'position_sync_state' => Bot::POSITION_SYNC_READY,
            'inherited_position_type' => null,
        ]);

        return true;
    }

    protected function recordCumulativePnl(Bot $bot, float $netPnl, float $totalCumulativePnl): void
    {
        $baseOrderSize = (float) $bot->order_size;
        $netPnlPercentage = $baseOrderSize > 0 ? ($netPnl / $baseOrderSize) * 100 : 0;
        $totalPnlPercentage = $baseOrderSize > 0 ? ($totalCumulativePnl / $baseOrderSize) * 100 : 0;

        BotCumulativePnl::create([
            'bot_id' => $bot->id,
            'net_pnl' => $netPnl,
            'net_pnl_percentage' => $netPnlPercentage,
            'total_cumulative_pnl' => $totalCumulativePnl,
            'total_cumulative_pnl_percentage' => $totalPnlPercentage,
        ]);
    }

    protected function hasReachedDailyOrderLimit(Bot $bot): bool
    {
        $limit = $this->settings->int('max_daily_orders');

        if ($limit <= 0) {
            return false;
        }

        $todayOrderCount = BotHistory::query()
            ->where('bot_id', $bot->id)
            ->where('type', 'trade')
            ->whereDate('created_at', today())
            ->whereIn('name', ['open_success', 'reversal_open_success', 'scale_in_success'])
            ->count();

        return $todayOrderCount >= $limit;
    }

    protected function detectExchangeCloseSource(array $positionResponse): string
    {
        $haystack = strtolower(json_encode($positionResponse));

        if (str_contains($haystack, 'liquidat')) {
            return BotPosition::CLOSE_SOURCE_EXCHANGE_LIQUIDATED;
        }

        return BotPosition::CLOSE_SOURCE_EXCHANGE_AUTO_CLOSED;
    }

    protected function resolveUnknownOrder(Bot $bot, string $clientOrderId, array $response): array
    {
        if (($response['status'] ?? null) !== 'unknown') {
            return $response;
        }

        $adapter = $this->adapterForBot($bot);
        $queryResponse = $adapter->queryOrder($bot->exchangeApiKey, $bot->symbol, $clientOrderId);

        if (($queryResponse['ok'] ?? false) === true) {
            $response['status'] = 'success';
            $response['data'] = $queryResponse['data'];
        }

        return $response;
    }

    protected function normalizeExchangeStatus(array $response): string
    {
        if (($response['status'] ?? null) === 'unknown') {
            return 'failed';
        }

        return ($response['ok'] ?? false) ? 'success' : 'failed';
    }

    protected function oppositePositionType(?string $signalPositionType, ?string $actualPositionType = null): string
    {
        $positionType = $signalPositionType ?: $actualPositionType ?: 'long';

        return $positionType === 'short' ? 'long' : 'short';
    }

    protected function pauseForReopenCooldown(Bot $bot): void
    {
        $cooldownRemaining = $this->remainingReopenCooldownSeconds($bot);

        if ($cooldownRemaining > 0) {
            sleep($cooldownRemaining);
        }
    }

    protected function remainingReopenCooldownSeconds(Bot $bot): int
    {
        if (!$bot->bot_closed || $bot->bot_opened) {
            return 0;
        }

        $elapsed = (int) $bot->bot_closed->diffInSeconds(now());
        $remaining = self::REOPEN_COOLDOWN_SECONDS - $elapsed;

        return max(0, $remaining);
    }

    protected function reopenCooldownMessage(int $cooldownRemaining): string
    {
        return 'Cooldown active after close. Wait '
            . $cooldownRemaining
            . ' second(s) before opening a new position.';
    }

    protected function result(string $status, string $message, array $context = []): array
    {
        return array_merge([
            'status' => $status,
            'message' => $message,
        ], $context);
    }

    protected function exchangeFailureMessage(string $prefix, ?string $detail = null): string
    {
        $detail = trim((string) $detail);

        if ($detail === '') {
            return $prefix;
        }

        return $prefix . ' ' . $detail;
    }

    protected function recordHistory(Bot $bot, array $data): BotHistory
    {
        return BotHistory::create([
            'bot_id' => $bot->id,
            'bot_position_id' => $data['bot_position_id'] ?? null,
            'bot_webhook_event_id' => $data['bot_webhook_event_id'] ?? null,
            'type' => $data['type'],
            'name' => $data['name'],
            'description' => BotHistory::descriptionWithSource(
                (string) $data['description'],
                $data['activity_source'] ?? null
            ),
            'pnl' => $data['pnl'] ?? 0,
            'amount' => $data['amount'] ?? null,
            'margin_after' => $data['margin_after'] ?? null,
        ]);
    }

    protected function openActivitySource(object $event): string
    {
        $explicit = $event->activity_source ?? null;

        if (in_array($explicit, [
            BotHistory::SOURCE_MANUAL,
            BotHistory::SOURCE_TRADINGVIEW,
            BotHistory::SOURCE_SCHEDULED_ACTION,
            BotHistory::SOURCE_COPY_TRADING,
            BotHistory::SOURCE_PINESCRIPTLAB,
        ], true)) {
            return $explicit;
        }

        if (!empty($event->bot_webhook_event_id)) {
            return BotHistory::SOURCE_TRADINGVIEW;
        }

        return match ($event->source ?? null) {
            BotPosition::CLOSE_SOURCE_MANUAL_UI => BotHistory::SOURCE_MANUAL,
            BotPosition::CLOSE_SOURCE_SCHEDULED_ACTION => BotHistory::SOURCE_SCHEDULED_ACTION,
            BotPosition::CLOSE_SOURCE_COPY_TRADING => BotHistory::SOURCE_COPY_TRADING,
            default => BotHistory::SOURCE_PINESCRIPTLAB,
        };
    }

    protected function closeActivitySource(object $event, ?string $closeReason): string
    {
        if (in_array($closeReason, ['stop_loss', 'take_profit'], true)) {
            return BotHistory::SOURCE_PINESCRIPTLAB;
        }

        return $this->openActivitySource($event);
    }

    public static function closeReasonPrefixes(): array
    {
        return [
            'take_profit' => 'Take Profit reached. ',
            'stop_loss' => 'Stop Loss triggered. ',
            'scheduled_action' => 'Scheduled action triggered. ',
        ];
    }

    protected function closeReasonPrefix(?string $closeReason): string
    {
        return self::closeReasonPrefixes()[$closeReason] ?? '';
    }

    protected function redactTechnicalData(array $data): array
    {
        return $this->redactor->redact($data);
    }

    protected function calculateOpenQuantity(Bot $bot, string $price, array $symbolInfo): string
    {
        return $this->orderRules->calculateOpenQuantity($bot, $price, $symbolInfo);
    }

    protected function quantityValidationMessage(Bot $bot, string $price, array $symbolInfo, float $quantity): ?string
    {
        return $this->orderRules->quantityValidationMessage($bot, $price, $symbolInfo, $quantity);
    }

    protected function formatQuantity(float $quantity, array $symbolInfo): string
    {
        return $this->orderRules->formatQuantity($quantity, $symbolInfo);
    }

    protected function quantityFilter(array $symbolInfo): array
    {
        return $this->orderRules->quantityFilter($symbolInfo);
    }

    protected function minNotional(array $symbolInfo): float
    {
        return $this->orderRules->minNotional($symbolInfo);
    }

    protected function decimalPlaces(string $stepSize): int
    {
        return $this->orderRules->decimalPlaces($stepSize);
    }

    protected function clientOrderId(int $botId, string $suffix): string
    {
        $suffixCode = match ($suffix) {
            'reverse_open' => 'ro',
            'scale_in' => 'si',
            'manual_close' => 'mc',
            'close' => 'cl',
            default => 'op',
        };

        return substr('psl' . $botId . time() . $suffixCode . Str::random(6), 0, 32);
    }

    protected function displayQuantity(float $quantity): string
    {
        return $this->orderRules->displayQuantity($quantity);
    }

    protected function minimumNotionalValidationMessage(Bot $bot, float $notional, float $minNotional): string
    {
        return $this->orderRules->executionMinimumNotionalMessage($bot, $notional, $minNotional);
    }

    protected function normalizeSpotPositionAmount(
        float $positionAmt,
        array $symbolInfo,
        ?float $price = null
    ): float {
        if ($positionAmt === 0.0) {
            return 0.0;
        }

        $quantity = (float) $this->formatQuantity(abs($positionAmt), $symbolInfo);

        if ($quantity <= 0) {
            return 0.0;
        }

        if (
            $price !== null
            && $this->orderRules->isBelowMinimumNotional($quantity, $price, $symbolInfo)
        ) {
            return 0.0;
        }

        return $quantity;
    }

    protected function spotQuoteBalanceValidationMessage(Bot $bot, array $positionResponse): ?string
    {
        if (!$this->isSpotBot($bot)) {
            return null;
        }

        $quoteAmount = data_get($positionResponse, 'data.quoteAmount');

        if ($quoteAmount === null || $quoteAmount === '') {
            return null;
        }

        $requiredQuote = (float) $bot->order_size;

        if ((float) $quoteAmount + 0.00000001 >= $requiredQuote) {
            return null;
        }

        $quoteAsset = (string) data_get($positionResponse, 'data.quoteAsset', 'USDT');

        return 'Insufficient '
            . $quoteAsset
            . ' balance for '
            . $bot->symbol
            . '. Available: '
            . $this->displayQuantity((float) $quoteAmount)
            . ' '
            . $quoteAsset
            . ', required: '
            . $this->displayQuantity($requiredQuote)
            . ' '
            . $quoteAsset
            . '.';
    }

    protected function adapterForBot(Bot $bot): ExchangeAdapter
    {
        if ($bot->symbolRecord?->exchange) {
            return $this->exchangeManager->driverForExchangeName($bot->symbolRecord->exchange->name);
        }

        return $this->exchangeManager->forAccount($bot->exchangeApiKey);
    }

    protected function modeForBot(Bot $bot): string
    {
        return $bot->is_live ? 'live' : 'testnet';
    }

    protected function isSpotBot(Bot $bot): bool
    {
        return $this->exchangeCapabilities->isSpotBot($bot);
    }

    protected function unreviewedMarginModeMessage(Bot $bot): ?string
    {
        return $this->marginModes->requiresReview($bot)
            ? $this->marginModes->legacyReviewMessage()
            : null;
    }

    protected function resolveOpenExecutionMetrics(Bot $bot, array $response, array $order, float $fallbackPrice): array
    {
        $grossContracts = $this->resolveExecutedQuantity($response, (float) ($order['quantity'] ?? 0));
        $contracts = $grossContracts > 0 ? $grossContracts : (float) ($order['quantity'] ?? 0);
        $priceEntry = $this->resolveAverageFillPrice($response, $fallbackPrice);
        $amount = null;

        if ($this->isSpotBot($bot)) {
            $orderData = $this->normalizedOrderData($response);
            if ((float) ($orderData['filled_quantity'] ?? 0) <= 0 && $grossContracts > 0) {
                $orderData['filled_quantity'] = $grossContracts;
            }
            if ((float) ($orderData['average_fill_price'] ?? 0) <= 0 && $priceEntry > 0) {
                $orderData['average_fill_price'] = $priceEntry;
            }
            if ((float) ($orderData['executed_quote_quantity'] ?? 0) <= 0 && $grossContracts > 0 && $priceEntry > 0) {
                $orderData['executed_quote_quantity'] = $grossContracts * $priceEntry;
            }

            $accounting = $this->spotAccounting->buyAccounting(
                $bot->symbol,
                $orderData,
                $this->baseAsset($bot, $response),
                $this->quoteAsset($bot, $response)
            );

            if ((float) $accounting['net_base_quantity'] > 0) {
                $contracts = (float) $accounting['net_base_quantity'];
            }
            if ((float) $accounting['effective_entry_price'] > 0) {
                $priceEntry = (float) $accounting['effective_entry_price'];
            }
            if ((float) $accounting['total_quote_cost'] > 0) {
                $amount = (float) $accounting['total_quote_cost'];
            }
        }

        if ($priceEntry <= 0) {
            $priceEntry = $fallbackPrice;
        }

        if ($amount === null && $contracts > 0 && $priceEntry > 0) {
            $amount = $contracts * $priceEntry;
        }

        return [
            'price_entry' => $priceEntry,
            'contracts' => $contracts,
            'amount' => $amount !== null ? round($amount, 8) : null,
        ];
    }

    protected function resolveCloseExecutionMetrics(Bot $bot, ?BotPosition $localPosition, array $response, array $order): array
    {
        $executedContracts = $this->resolveExecutedQuantity(
            $response,
            (float) ($order['quantity'] ?? ($localPosition?->contracts ?? 0))
        );
        $pnlContracts = $executedContracts > 0
            ? $executedContracts
            : (float) ($localPosition?->contracts ?? 0);
        $priceExit = $this->resolveAverageFillPrice($response);

        if ($this->isSpotBot($bot)) {
            $quoteAsset = $this->quoteAsset($bot, $response);
            $quoteReceived = $this->resolveExecutedQuoteQuantity($response, $priceExit * max($executedContracts, 0));
            $quoteCommission = $this->commissionTotalForAsset($response, $quoteAsset);

            if ($quoteReceived > 0 && $quoteCommission > 0) {
                $quoteReceived = max(0, $quoteReceived - $quoteCommission);
            }

            if ($quoteReceived > 0 && $executedContracts > 0) {
                $priceExit = $quoteReceived / $executedContracts;
            }
        }

        $pnl = 0;

        if ($localPosition && $priceExit > 0 && $pnlContracts > 0) {
            $entryPrice = (float) $localPosition->price_entry;
            $pnl = strtolower((string) $localPosition->side) === 'buy'
                ? ($priceExit - $entryPrice) * $pnlContracts
                : ($entryPrice - $priceExit) * $pnlContracts;
        }

        return [
            'price_exit' => $priceExit > 0 ? $priceExit : null,
            'pnl' => $pnl,
        ];
    }

    protected function normalizedPositionData(array $response): array
    {
        return NormalizedExchangeData::positionFromResponse($response);
    }

    protected function normalizedPositionQuantity(array $response): float
    {
        $data = $this->normalizedPositionData($response);

        return is_numeric($data['quantity'] ?? null) ? (float) $data['quantity'] : 0.0;
    }

    protected function normalizedOrderData(array $response): array
    {
        return NormalizedExchangeData::orderFromResponse($response);
    }

    protected function extractExchangeOrderId(array $response): ?string
    {
        $value = $this->normalizedOrderData($response)['exchange_order_id'] ?? null;
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    protected function resolveAverageFillPrice(array $response, float $fallbackPrice = 0): float
    {
        $data = $this->normalizedOrderData($response);
        $average = is_numeric($data['average_fill_price'] ?? null)
            ? (float) $data['average_fill_price']
            : 0.0;

        return $average > 0 ? $average : $fallbackPrice;
    }

    protected function resolveExecutedQuantity(array $response, float $fallback = 0): float
    {
        $data = $this->normalizedOrderData($response);
        $quantity = is_numeric($data['filled_quantity'] ?? null)
            ? (float) $data['filled_quantity']
            : 0.0;

        return $quantity > 0 ? $quantity : $fallback;
    }

    protected function resolveExecutedQuoteQuantity(array $response, float $fallback = 0): float
    {
        $data = $this->normalizedOrderData($response);
        $quoteQuantity = is_numeric($data['executed_quote_quantity'] ?? null)
            ? (float) $data['executed_quote_quantity']
            : 0.0;

        if ($quoteQuantity > 0) {
            return $quoteQuantity;
        }

        $quantity = is_numeric($data['filled_quantity'] ?? null)
            ? (float) $data['filled_quantity']
            : 0.0;
        $price = is_numeric($data['average_fill_price'] ?? null)
            ? (float) $data['average_fill_price']
            : 0.0;

        return $quantity > 0 && $price > 0 ? $quantity * $price : $fallback;
    }

    protected function commissionTotalForAsset(array $response, string $asset): float
    {
        $asset = strtoupper($asset);
        $fees = $this->normalizedOrderData($response)['fees'] ?? [];
        if (!is_array($fees)) {
            return 0.0;
        }

        $total = 0.0;
        foreach ($fees as $fee) {
            if (!is_array($fee) || strtoupper((string) ($fee['asset'] ?? '')) !== $asset) {
                continue;
            }

            $total += max(0.0, (float) ($fee['amount'] ?? 0));
        }

        return $total;
    }

    protected function baseAsset(Bot $bot, array $response): string
    {
        $baseAsset = strtoupper((string) data_get($response, 'data.baseAsset', ''));

        if ($baseAsset !== '') {
            return $baseAsset;
        }

        return $this->symbolAssets($bot->symbol)['base'];
    }

    protected function quoteAsset(Bot $bot, array $response): string
    {
        $quoteAsset = strtoupper((string) data_get($response, 'data.quoteAsset', ''));

        if ($quoteAsset !== '') {
            return $quoteAsset;
        }

        return $this->symbolAssets($bot->symbol)['quote'];
    }

    protected function symbolAssets(string $symbol): array
    {
        $symbol = strtoupper($symbol);

        foreach (['USDT', 'BUSD', 'USDC'] as $quoteAsset) {
            if (str_ends_with($symbol, $quoteAsset)) {
                return [
                    'base' => substr($symbol, 0, -strlen($quoteAsset)) ?: $symbol,
                    'quote' => $quoteAsset,
                ];
            }
        }

        return [
            'base' => substr($symbol, 0, -4) ?: $symbol,
            'quote' => 'USDT',
        ];
    }
}
