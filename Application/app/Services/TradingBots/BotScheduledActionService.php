<?php

namespace App\Services\TradingBots;

use App\Models\Bot;
use App\Models\BotScheduledAction;
use App\Models\User;
use App\Services\Exchanges\ExchangeCapabilityService;
use App\Services\UserTimezoneService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BotScheduledActionService
{
    private BotScheduledActionHistoryService $history;

    public function __construct(
        private BotMarketPriceService $priceService,
        private UserTimezoneService $timezoneService,
        private ExchangeCapabilityService $exchangeCapabilities,
        ?BotScheduledActionHistoryService $history = null
    ) {
        $this->history = $history ?? app(BotScheduledActionHistoryService::class);
    }

    public function scheduleForBot(Bot $bot, User $user, array $data): BotScheduledAction
    {
        $this->assertParentBot($bot);
        $bot->loadMissing(['exchangeApiKey.exchange', 'activePosition']);

        if (!$bot->exchangeApiKey) {
            throw ValidationException::withMessages([
                'exchange_api_key_id' => 'A connected exchange account is required before scheduling bot actions.',
            ]);
        }

        $action = strtolower(trim((string) ($data['action'] ?? '')));
        $triggerType = strtolower(trim((string) ($data['trigger_type'] ?? '')));
        $positionType = strtolower(trim((string) ($data['position_type'] ?? '')));

        if (!in_array($action, [BotScheduledAction::ACTION_OPEN, BotScheduledAction::ACTION_CLOSE], true)) {
            throw ValidationException::withMessages(['action' => 'Scheduled action must be open or close.']);
        }

        $eligibility = app(BotScheduledActionEligibilityService::class)->forBot($bot);
        $scope = $this->resolveTargetScope($bot, $data, $action, $eligibility);

        $attributes = [
            'target_scope' => $scope['scope'],
            'target_ids' => $scope['ids'],
            'target_position_bindings' => $scope['bindings'],
            'action' => $action,
            'position_type' => $action === BotScheduledAction::ACTION_OPEN ? $positionType : null,
            'trigger_type' => $triggerType,
            // SCHEDULED_ACTION_BROWSER_TIMEZONE_V2
            'user_timezone' => $this->resolveScheduleTimezone($user, $data),
        ];

        if ($action === BotScheduledAction::ACTION_OPEN) {
            $this->assertOpenCanBeScheduled($bot, $positionType);
            if (!$eligibility['can_open']) {
                throw ValidationException::withMessages(['action' => 'Scheduled OPEN requires every exchange position to be closed and all pending orders/reconciliation to finish.']);
            }
            if ($scope['ids'] !== null) {
                if ($positionType === 'short') {
                    foreach ($bot->enabledExecutionTargets()->with('exchangeApiKey.exchange')->whereIn('id', $scope['ids'])->get() as $target) {
                        if (!$target->exchangeApiKey || !$this->exchangeCapabilities->forBot($bot->forExecutionTarget($target))->supportsShortPositions()) {
                            throw ValidationException::withMessages(['position_type' => 'A selected exchange account does not support scheduled short positions.']);
                        }
                    }
                }
            }
            $attributes['sl_tp_config'] = $this->scheduledOpenSlTpConfig($data);
        } else {
            $attributes['sl_tp_config'] = null;
            // CLOSE is always bound to a currently eligible original position.
            $attributes['bot_position_id'] = $scope['ids'] !== null ? null : $eligibility['legacy_close_position_id'];
        }

        if ($triggerType === BotScheduledAction::TRIGGER_DATETIME) {
            $attributes['scheduled_at'] = $this->parseScheduledAt(
                (string) ($data['scheduled_for'] ?? ''),
                $attributes['user_timezone']
            );

            if ($action === BotScheduledAction::ACTION_OPEN && $bot->executionCutoffRestriction($attributes['scheduled_at'])) {
                throw ValidationException::withMessages(['scheduled_for' => 'Choose a time before this bot’s execution cutoff.']);
            }

            return $this->create($bot, $attributes);
        }

        if (!in_array($triggerType, BotScheduledAction::PRICE_TRIGGER_TYPES, true)) {
            throw ValidationException::withMessages(['trigger_type' => 'Unsupported scheduled action trigger.']);
        }

        $referencePrice = $this->priceService->currentPrice($bot);
        $attributes['reference_price'] = $referencePrice;

        if ($triggerType === BotScheduledAction::TRIGGER_TARGET_PRICE) {
            $targetPrice = (float) ($data['target_price'] ?? 0);

            if ($targetPrice <= 0) {
                throw ValidationException::withMessages(['target_price' => 'Target price must be greater than zero.']);
            }

            if (abs($targetPrice - $referencePrice) < 0.00000001) {
                throw ValidationException::withMessages(['target_price' => 'Target price must be different from the current market price.']);
            }

            $attributes['target_price'] = round($targetPrice, 8);
            $attributes['price_condition'] = $targetPrice > $referencePrice
                ? BotScheduledAction::PRICE_CONDITION_GTE
                : BotScheduledAction::PRICE_CONDITION_LTE;

            return $this->create($bot, $attributes);
        }

        $percentage = (float) ($data['percentage'] ?? 0);

        if ($percentage <= 0) {
            throw ValidationException::withMessages(['percentage' => 'Percentage must be greater than zero.']);
        }

        if ($triggerType === BotScheduledAction::TRIGGER_PRICE_DECREASE_PERCENTAGE && $percentage >= 100) {
            throw ValidationException::withMessages(['percentage' => 'Decrease percentage must be less than 100%.']);
        }

        if ($percentage > 1000) {
            throw ValidationException::withMessages(['percentage' => 'Percentage cannot exceed 1000%.']);
        }

        $multiplier = $triggerType === BotScheduledAction::TRIGGER_PRICE_INCREASE_PERCENTAGE
            ? 1 + ($percentage / 100)
            : 1 - ($percentage / 100);

        $attributes['percentage'] = $percentage;
        $attributes['target_price'] = round($referencePrice * $multiplier, 8);
        $attributes['price_condition'] = $triggerType === BotScheduledAction::TRIGGER_PRICE_INCREASE_PERCENTAGE
            ? BotScheduledAction::PRICE_CONDITION_GTE
            : BotScheduledAction::PRICE_CONDITION_LTE;

        return $this->create($bot, $attributes);
    }

    public function create(Bot $bot, array $attributes): BotScheduledAction
    {
        $this->assertParentBot($bot);

        $normalized = $this->normalizeAttributes($attributes);
        $this->validateNormalizedAttributes($normalized);

        return DB::transaction(function () use ($bot, $normalized) {
            if (is_array($normalized['target_ids'])) {
                $lockedBot = Bot::query()->lockForUpdate()->findOrFail($bot->id);
                $enabledIds = $lockedBot->enabledExecutionTargets()->pluck('id')->all();
                $selectedIds = $normalized['target_ids'];
                $allOpen = $normalized['target_scope'] === 'all' && $normalized['action'] === BotScheduledAction::ACTION_OPEN;
                if (array_diff($selectedIds, $enabledIds) || ($allOpen && array_diff($enabledIds, $selectedIds))) {
                    throw ValidationException::withMessages(['target_scope' => 'Execution accounts changed. Refresh the bot page and schedule the action again.']);
                }
            }

            return $bot->scheduledActions()->create($normalized);
        });
    }

    public function cancel(BotScheduledAction $scheduledAction): BotScheduledAction
    {
        return DB::transaction(function () use ($scheduledAction) {
            $locked = BotScheduledAction::query()->lockForUpdate()->findOrFail($scheduledAction->id);

            if ($locked->status !== BotScheduledAction::STATUS_PENDING) {
                throw ValidationException::withMessages([
                    'scheduled_action' => 'Only pending scheduled actions can be cancelled.',
                ]);
            }

            $locked->update([
                'status' => BotScheduledAction::STATUS_CANCELLED,
                'cancelled_at' => now(),
                'queued_at' => null,
            ]);
            $this->history->record($locked, 'cancelled');

            return $locked->fresh();
        });
    }

    public function pendingForBot(Bot $bot): Collection
    {
        return $bot->scheduledActions()
            ->where('status', BotScheduledAction::STATUS_PENDING)
            ->latest()
            ->get();
    }

    public function historyForBot(
        Bot $bot,
        int $perPage = 20,
        string $pageName = 'scheduled_history_page',
        ?\Carbon\CarbonInterface $cutoff = null
    ): LengthAwarePaginator {
        return $bot->scheduledActions()
            ->where('status', '!=', BotScheduledAction::STATUS_PENDING)
            ->when($cutoff, fn ($query) => $query->where('updated_at', '>=', $cutoff))
            ->latest('updated_at')
            ->paginate(max(1, min($perPage, 100)), ['*'], $pageName)
            ->withQueryString();
    }

    protected function assertOpenCanBeScheduled(Bot $bot, string $positionType): void
    {
        if (!$bot->isActive()) {
            throw ValidationException::withMessages(['action' => 'The bot must be active before an open action can be scheduled.']);
        }

        if ($bot->isAwaitingFlat()) {
            throw ValidationException::withMessages(['action' => 'The inherited exchange position must close before scheduling a new open action.']);
        }


        if (!in_array($positionType, ['long', 'short'], true)) {
            throw ValidationException::withMessages(['position_type' => 'Open actions require a long or short direction.']);
        }

        if ($restriction = $bot->entryRestriction($positionType) ?? $bot->entryExecutionLimitRestriction()) {
            throw ValidationException::withMessages(['position_type' => $restriction]);
        }

        if (!$this->exchangeCapabilities->forBot($bot)->supportsShortPositions() && $positionType === 'short') {
            throw ValidationException::withMessages(['position_type' => 'Spot bots can only schedule long entries.']);
        }
    }

    /**
     * Freeze the enabled execution-target identity at creation. Disabled/new targets
     * are NEVER silently added to an already scheduled instruction.
     * Legacy bots without execution-target rows retain the old single-bot path.
     */
    protected function resolveTargetScope(Bot $bot, array $data, string $action, array $eligibility): array
    {
        $targets = $bot->enabledExecutionTargets()->orderBy('id')->get();
        $requestedScope = strtolower(trim((string) ($data['target_scope'] ?? 'all')));
        if (!in_array($requestedScope, ['all', 'selected'], true)) {
            throw ValidationException::withMessages(['target_scope' => 'Choose all accounts or selected accounts.']);
        }

        if ($targets->isEmpty()) {
            if ($bot->executionTargets()->exists()) {
                throw ValidationException::withMessages(['target_scope' => 'This bot has no enabled exchange accounts to schedule.']);
            }
            if ($requestedScope === 'selected') {
                throw ValidationException::withMessages(['target_scope' => 'This bot has no selectable execution targets.']);
            }
            if ($action === BotScheduledAction::ACTION_CLOSE && !$eligibility['legacy_close_position_id']) {
                throw ValidationException::withMessages(['action' => 'There is no open position to schedule for closing.']);
            }
            return ['scope' => null, 'ids' => null, 'bindings' => null];
        }

        $enabledIds = $targets->pluck('id')->map(fn ($id) => (int) $id)->all();
        // CLOSE offers only accounts that have a unique, safe open position right now.
        $availableIds = $action === BotScheduledAction::ACTION_CLOSE
            ? array_values(array_intersect($enabledIds, $eligibility['close_target_ids']))
            : $enabledIds;
        if ($action === BotScheduledAction::ACTION_CLOSE && $availableIds === []) {
            throw ValidationException::withMessages(['target_scope' => 'There are no eligible open positions to schedule for closing.']);
        }
        $inputIds = $data['target_ids'] ?? [];
        if (!is_array($inputIds)) {
            throw ValidationException::withMessages(['target_ids' => 'Choose valid exchange accounts.']);
        }
        if ($requestedScope === 'selected') {
            if ($inputIds === [] || count($inputIds) !== count(array_unique(array_map('intval', $inputIds)))) {
                throw ValidationException::withMessages(['target_ids' => 'Select at least one distinct account.']);
            }
            foreach ($inputIds as $id) {
                if (!is_scalar($id) || !ctype_digit((string) $id) || !in_array((int) $id, $availableIds, true)) {
                    throw ValidationException::withMessages(['target_ids' => 'A selected account is not eligible for this scheduled action. Refresh the bot page and select an available account.']);
                }
            }
            $ids = array_values(array_map('intval', $inputIds));
            sort($ids);
        } else {
            // Ignore target_ids from a forged request when 'all' is selected.
            $ids = $availableIds;
        }

        $bindings = [];
        if ($action === BotScheduledAction::ACTION_CLOSE) {
            foreach ($ids as $id) {
                $bindings[(string) $id] = $eligibility['close_bindings'][$id];
            }
        }

        return ['scope' => $requestedScope, 'ids' => $ids, 'bindings' => $bindings];
    }

    protected function trackedClosePositionId(Bot $bot): ?int
    {
        return $bot->activePosition ? (int) $bot->activePosition->id : null;
    }

    /**
     * Resolve the timezone that gives meaning to a browser datetime-local value.
     * Browser timezone is authoritative when it is a valid IANA identifier.
     * Existing account/country timezone remains the no-JavaScript fallback.
     *
     * SCHEDULED_ACTION_BROWSER_TIMEZONE_V2
     */
    protected function resolveScheduleTimezone(User $user, array $data): string
    {
        $submittedTimezone = trim((string) ($data['scheduled_timezone'] ?? ''));

        if ($submittedTimezone !== ''
            && in_array($submittedTimezone, \DateTimeZone::listIdentifiers(), true)) {
            return $submittedTimezone;
        }

        return $this->timezoneService->resolveForUser($user);
    }

    protected function parseScheduledAt(string $value, string $timezone): Carbon
    {
        $value = trim($value);

        if ($value === '') {
            throw ValidationException::withMessages(['scheduled_for' => 'Choose the date and time for this action.']);
        }

        try {
            $scheduledAt = Carbon::createFromFormat('Y-m-d\\TH:i', $value, $timezone)
                ->seconds(0)
                ->utc();
        } catch (\Throwable $e) {
            throw ValidationException::withMessages(['scheduled_for' => 'Choose a valid date and time.']);
        }

        if ($scheduledAt->lte(now())) {
            throw ValidationException::withMessages(['scheduled_for' => 'Scheduled date and time must be in the future.']);
        }

        return $scheduledAt;
    }

    protected function normalizeAttributes(array $attributes): array
    {
        return [
            'bot_position_id' => isset($attributes['bot_position_id']) ? (int) $attributes['bot_position_id'] : null,
            'target_scope' => $attributes['target_scope'] ?? null,
            'target_ids' => $attributes['target_ids'] ?? null,
            'target_position_bindings' => $attributes['target_position_bindings'] ?? null,
            'action' => strtolower(trim((string) ($attributes['action'] ?? ''))),
            'position_type' => $this->nullableLower($attributes['position_type'] ?? null),
            'trigger_type' => strtolower(trim((string) ($attributes['trigger_type'] ?? ''))),
            'reference_price' => $this->nullablePositiveNumber($attributes['reference_price'] ?? null),
            'percentage' => $this->nullablePositiveNumber($attributes['percentage'] ?? null),
            'target_price' => $this->nullablePositiveNumber($attributes['target_price'] ?? null),
            'price_condition' => $this->nullableLower($attributes['price_condition'] ?? null),
            'scheduled_at' => $attributes['scheduled_at'] ?? null,
            'user_timezone' => isset($attributes['user_timezone']) ? trim((string) $attributes['user_timezone']) : null,
            'sl_tp_config' => $attributes['sl_tp_config'] ?? null,
            'status' => BotScheduledAction::STATUS_PENDING,
            'attempt_count' => 0,
            'triggered_at' => null,
            'queued_at' => null,
            'last_attempt_at' => null,
            'executed_at' => null,
            'cancelled_at' => null,
            'failure_message' => null,
            'execution_result' => null,
        ];
    }

    protected function validateNormalizedAttributes(array $attributes): void
    {
        if (!in_array($attributes['action'], [BotScheduledAction::ACTION_OPEN, BotScheduledAction::ACTION_CLOSE], true)) {
            throw ValidationException::withMessages(['action' => 'Scheduled action must be open or close.']);
        }

        $validTriggers = array_merge(BotScheduledAction::PRICE_TRIGGER_TYPES, [BotScheduledAction::TRIGGER_DATETIME]);
        if (!in_array($attributes['trigger_type'], $validTriggers, true)) {
            throw ValidationException::withMessages(['trigger_type' => 'Unsupported scheduled action trigger.']);
        }

        if ($attributes['action'] === BotScheduledAction::ACTION_OPEN) {
            if (!in_array($attributes['position_type'], ['long', 'short'], true)) {
                throw ValidationException::withMessages(['position_type' => 'Open actions require a long or short direction.']);
            }

            $this->validateScheduledSlTpConfig($attributes['sl_tp_config']);
        } else {
            if ($attributes['position_type'] !== null) {
                throw ValidationException::withMessages(['position_type' => 'Close actions do not accept a position direction.']);
            }

            if ($attributes['sl_tp_config'] !== null) {
                throw ValidationException::withMessages(['sl_tp_enabled' => 'Scheduled close actions do not accept position protection.']);
            }
        }

        if ($attributes['trigger_type'] === BotScheduledAction::TRIGGER_DATETIME) {
            if (!$attributes['scheduled_at']) {
                throw ValidationException::withMessages(['scheduled_at' => 'Date/time scheduled actions require an execution time.']);
            }

            return;
        }

        if (!$attributes['reference_price'] || !$attributes['target_price']) {
            throw ValidationException::withMessages(['target_price' => 'Price-based scheduled actions require a reference and target price.']);
        }

        if (!in_array($attributes['price_condition'], [BotScheduledAction::PRICE_CONDITION_GTE, BotScheduledAction::PRICE_CONDITION_LTE], true)) {
            throw ValidationException::withMessages(['price_condition' => 'Price-based scheduled actions require a valid crossing direction.']);
        }

        if (in_array($attributes['trigger_type'], [
            BotScheduledAction::TRIGGER_PRICE_INCREASE_PERCENTAGE,
            BotScheduledAction::TRIGGER_PRICE_DECREASE_PERCENTAGE,
        ], true) && !$attributes['percentage']) {
            throw ValidationException::withMessages(['percentage' => 'Percentage triggers require a percentage greater than zero.']);
        }
    }

    protected function scheduledOpenSlTpConfig(array $data): ?array
    {
        if (!(bool) ($data['sl_tp_enabled'] ?? false)) {
            return null;
        }

        $stopLoss = $this->nullablePositiveNumber($data['stop_loss_percentage'] ?? null);
        $takeProfit = $this->nullablePositiveNumber($data['take_profit_percentage'] ?? null);

        if ($stopLoss === null && $takeProfit === null) {
            throw ValidationException::withMessages([
                'sl_tp_enabled' => 'Enter a Stop-Loss percentage, a Take-Profit percentage, or both.',
            ]);
        }

        if ($stopLoss !== null && $stopLoss >= 100) {
            throw ValidationException::withMessages([
                'stop_loss_percentage' => 'Stop-Loss percentage must be greater than zero and less than 100%.',
            ]);
        }

        if ($takeProfit !== null && $takeProfit > 1000) {
            throw ValidationException::withMessages([
                'take_profit_percentage' => 'Take-Profit percentage cannot exceed 1000%.',
            ]);
        }

        return [
            'source' => 'scheduled_action',
            'stop_loss' => $stopLoss === null ? null : [
                'type' => 'percentage',
                'value' => $stopLoss,
            ],
            'take_profit' => $takeProfit === null ? null : [
                'type' => 'percentage',
                'value' => $takeProfit,
            ],
        ];
    }

    protected function validateScheduledSlTpConfig(?array $config): void
    {
        if ($config === null) {
            return;
        }

        if (($config['source'] ?? null) !== 'scheduled_action') {
            throw ValidationException::withMessages([
                'sl_tp_enabled' => 'Scheduled position protection has an invalid source.',
            ]);
        }

        $configuredTargets = 0;

        foreach (['stop_loss', 'take_profit'] as $key) {
            $target = $config[$key] ?? null;
            if ($target === null) {
                continue;
            }

            $configuredTargets++;
            if (($target['type'] ?? null) !== 'percentage' || (float) ($target['value'] ?? 0) <= 0) {
                throw ValidationException::withMessages([
                    'sl_tp_enabled' => 'Scheduled position protection supports positive percentage targets only.',
                ]);
            }
        }

        if ($configuredTargets === 0) {
            throw ValidationException::withMessages([
                'sl_tp_enabled' => 'Enter a Stop-Loss percentage, a Take-Profit percentage, or both.',
            ]);
        }
    }

    protected function assertParentBot(Bot $bot): void
    {
        if ($bot->is_child_bot) {
            throw ValidationException::withMessages([
                'scheduled_action' => 'Child bots cannot own scheduled actions. Schedule the parent bot and let copy trading propagate the result.',
            ]);
        }
    }

    protected function nullableLower($value): ?string
    {
        $value = strtolower(trim((string) $value));

        return $value === '' ? null : $value;
    }

    protected function nullablePositiveNumber($value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        $value = (float) $value;

        return $value > 0 ? $value : null;
    }
}
