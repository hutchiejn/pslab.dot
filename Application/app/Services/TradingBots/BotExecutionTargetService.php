<?php

namespace App\Services\TradingBots;

use App\Models\Bot;
use App\Models\BotExecutionTarget;
use App\Models\BotOrderExecution;
use App\Models\BotPosition;
use App\Models\BotScaleInExecution;
use App\Models\BotScheduledAction;
use App\Models\BotWebhookEvent;
use App\Models\Exchange;
use App\Models\ExchangeApiKey;
use App\Services\Exchanges\ExchangeSettingsService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BotExecutionTargetService
{
    public static function executionKeySuffix(Bot $bot): string
    {
        $targetId = $bot->executionTargetId();

        // Switching an account off must not change durable order identities.
        return $targetId && $bot->executionTargets()->limit(2)->count() >= 2 ? ':target:' . $targetId : '';
    }

    public static function executionLockKey(Bot $bot): string
    {
        return 'bot_execution_' . $bot->id . self::executionKeySuffix($bot);
    }

    public function setEnabled(Bot $bot, BotExecutionTarget $target, bool $enabled): void
    {
        abort_if($bot->is_child_bot || (int) $target->bot_id !== (int) $bot->id, 404);

        $lock = Cache::lock(self::executionLockKey($bot->forExecutionTarget($target)), 120);
        if (!$lock->get()) {
            $this->rejectToggle('An order is being processed on this account. Try again after it settles.');
        }

        try {
            DB::transaction(function () use ($bot, $target, $enabled) {
                $bot = Bot::query()->lockForUpdate()->findOrFail($bot->id);
                $targets = $bot->executionTargets()->with('exchangeApiKey.exchange')->orderBy('id')->lockForUpdate()->get();
                $target = $targets->find($target->id);
                abort_if(!$target || $targets->count() < 2 || $bot->is_child_bot, 404);

                if ($target->enabled === $enabled) {
                    return;
                }

                $enabledTargets = $targets->where('enabled', true);
                if (!$enabled && $enabledTargets->count() <= 1) {
                    $this->rejectToggle('Keep at least one exchange account enabled for this bot.');
                }

                if ($bot->scheduledActions()->whereIn('status', [BotScheduledAction::STATUS_PENDING, BotScheduledAction::STATUS_EXECUTING])->exists()) {
                    $this->rejectToggle('Wait for scheduled actions to finish or cancel them before changing execution accounts.');
                }

                $this->assertTargetSettled($bot, $target, turningOff: !$enabled);

                if ($enabled) {
                    $this->validateReenable($bot, $target, $enabledTargets);
                }

                $target->update(['enabled' => $enabled]);
                app(BotStatusHistoryService::class)->recordExchangeExecutionChanged($bot, $target, $enabled);
            });
        } finally {
            $lock->release();
        }
    }

    private function assertTargetSettled(Bot $bot, BotExecutionTarget $target, bool $turningOff): void
    {
        // An unattributed legacy position or order could belong to this account.
        $scope = fn ($query) => $query->where('bot_execution_target_id', $target->id)->orWhereNull('bot_execution_target_id');
        $unsettledPosition = $bot->positions()->where($scope)->where(fn ($query) => $query
            ->whereNull('price_exit')->orWhereIn('close_status', [
                BotPosition::CLOSE_STATUS_PENDING_SYNC, BotPosition::CLOSE_STATUS_SYNC_FAILED,
            ]))->exists();
        if ($target->position_sync_state !== Bot::POSITION_SYNC_READY || $unsettledPosition) {
            $this->rejectToggle('Close this exchange account’s position and wait for its orders and reconciliation to settle before changing its status.');
        }

        $openOrders = BotOrderExecution::query()->where('bot_id', $bot->id)->where($scope)->whereIn('status', [
            BotOrderExecution::STATUS_PREPARED, BotOrderExecution::STATUS_SUBMITTED,
            BotOrderExecution::STATUS_EXCHANGE_FULFILLED, BotOrderExecution::STATUS_UNKNOWN,
        ]);
        $openOrder = $openOrders->exists();
        if ($openOrder && $turningOff) {
            app(BotOrderExecutionService::class)->settleRejectedTargetOpens($bot->forExecutionTarget($target));
            $openOrder = $openOrders->exists();
        }

        $scaleIn = BotScaleInExecution::query()->where('bot_id', $bot->id)->where($scope)->whereIn('status', [
            BotScaleInExecution::STATUS_PREPARED, BotScaleInExecution::STATUS_SUBMITTED, BotScaleInExecution::STATUS_UNKNOWN,
        ])->exists();

        if ($openOrder || $scaleIn) {
            $this->rejectToggle('This exchange account has an order awaiting confirmation. Wait for reconciliation before changing its status.');
        }
    }

    private function validateReenable(Bot $bot, BotExecutionTarget $target, Collection $enabledTargets): void
    {
        if ($bot->webhookEvents()->whereIn('status', [BotWebhookEvent::STATUS_PENDING, BotWebhookEvent::STATUS_PROCESSING])->exists()) {
            $this->rejectToggle('Wait for queued trading signals to finish before turning this account back on.');
        }

        $account = $target->exchangeApiKey;
        $accounts = $enabledTargets->push($target)->pluck('exchangeApiKey');
        if (!$account?->exchange || $accounts->contains(null) || !$account->allowsSymbol($bot->symbol)) {
            $this->rejectToggle('The exchange account or its symbol is unavailable.');
        }

        app(BotPlanAccessService::class)->assertExecutionTargetAccounts($bot->user, $accounts);
        $this->assertCompatibleSet($accounts);
        $settings = app(ExchangeSettingsService::class);
        $mode = $account->is_live ? ExchangeSettingsService::MODE_LIVE : ExchangeSettingsService::MODE_TESTNET;
        if (!$settings->isExchangeAccessibleToUser($account, $bot->user) || !$settings->canExecuteInMode($account, $mode)) {
            $this->rejectToggle('Trading execution is unavailable for this exchange account.');
        }

        $reservations = app(BotSymbolReservationService::class);
        $reservations->lockMatchingAccountScope($bot->user, $account);
        $reservations->assertSymbolAvailable($bot->user, $account, $bot->symbol, $bot, true);
        if (!$account->exchange->isSpotMarket() && $account->exchange->driverKey() !== Exchange::DRIVER_KUCOIN_FUTURES) {
            app(BotExecutionTargetAllocationEditService::class)->assertExchangesFlat($bot, collect([$target]));

            return;
        }

        app(BotActivationService::class)->syncExistingExchangePosition($bot->forExecutionTarget($target), requirePositionEvidence: true);
        if ($target->position_sync_state !== Bot::POSITION_SYNC_READY) {
            $this->rejectToggle('Close the exchange-side position before turning this account back on.');
        }
    }

    private function rejectToggle(string $message): never
    {
        throw ValidationException::withMessages(['enabled' => $message]);
    }

    public function contextsFor(Bot $bot): Collection
    {
        $targets = $bot->enabledExecutionTargets()
            ->with('exchangeApiKey.exchange')
            ->orderByRaw('exchange_api_key_id = ? desc', [(int) $bot->exchange_api_key_id])
            ->orderBy('id')
            ->get();

        if ($targets->isEmpty()) {
            return $bot->executionTargets()->exists() ? collect() : collect([$bot]);
        }

        return $targets
            ->filter(fn (BotExecutionTarget $target) => $target->exchangeApiKey !== null)
            ->map(fn (BotExecutionTarget $target) => $bot->forExecutionTarget($target))
            ->values();
    }

    /**
     * Resolve investment settings per selected account before creating a bot.
     * An explicit set must cover every account and cannot contain extra accounts.
     * Older, single-target callers may omit the set; their Bot fields are retained.
     *
     * @return array<int, array{investment_type:string,compounding_percentage:float,investment_value:float,order_size:float,leverage:int}>
     */
    public function resolveInvestmentConfigurations(Collection $accounts, array $data, ?int $copierLeverageCap = null): array
    {
        $raw = $data['execution_target_configs'] ?? [];
        if (!is_array($raw)) {
            throw ValidationException::withMessages(['execution_target_configs' => 'Invalid execution-target investment settings.']);
        }

        $accountIds = $accounts->map(fn (ExchangeApiKey $account) => (int) $account->id)->all();
        if ($raw !== [] && array_diff(array_map('intval', array_keys($raw)), $accountIds) !== []) {
            throw ValidationException::withMessages(['execution_target_configs' => 'Investment settings include an unselected exchange account.']);
        }

        $minimumMargin = app(BotSettingsService::class)->float(
            $copierLeverageCap !== null ? 'min_copier_margin' : 'min_parent_margin'
        );
        $resolved = [];
        foreach ($accounts as $account) {
            $id = (int) $account->id;
            $field = "execution_target_configs.{$id}";
            if ($raw !== [] && (!array_key_exists($id, $raw) || !is_array($raw[$id]))) {
                throw ValidationException::withMessages([$field => 'Investment settings are required for each selected exchange account.']);
            }

            $explicit = $raw !== [];
            $settings = $explicit ? $raw[$id] : $data;
            if ($explicit) {
                foreach (['investment_type', 'investment_value', 'leverage'] as $required) {
                    if (!array_key_exists($required, $settings) || $settings[$required] === null || $settings[$required] === '') {
                        throw ValidationException::withMessages(["{$field}.{$required}" => 'This investment setting is required.']);
                    }
                }
            }
            $type = (string) ($settings['investment_type'] ?? 'Fixed');
            if (!in_array($type, ['Fixed', 'Compounding'], true)) {
                throw ValidationException::withMessages(["{$field}.investment_type" => 'Choose Fixed or Compounding.']);
            }

            $account->loadMissing('exchange');
            $spot = (bool) $account->exchange?->isSpotMarket();
            $requestedLeverage = $settings['leverage'] ?? 1;
            if (!is_numeric($requestedLeverage) || (float) $requestedLeverage !== (float) (int) $requestedLeverage
                || (int) $requestedLeverage < 1 || (int) $requestedLeverage > 125) {
                throw ValidationException::withMessages(["{$field}.leverage" => 'Choose a valid leverage between 1 and 125.']);
            }
            $leverage = (int) $requestedLeverage;
            if ($spot && $leverage !== 1) {
                throw ValidationException::withMessages(["{$field}.leverage" => 'Spot execution targets must use 1x leverage.']);
            }
            if ($copierLeverageCap !== null && !$spot) {
                $leverage = min($leverage, max(1, $copierLeverageCap));
            }

            // Legacy callers supply order_size rather than an initial-margin field.
            $value = $settings['investment_value'] ?? null;
            if (!$explicit && ($value === null || $value === '')) {
                $value = (float) ($settings['order_size'] ?? 0) / ($spot ? 1 : $leverage);
            }
            if (!is_numeric($value) || !is_finite((float) $value) || (float) $value + 0.00000001 < $minimumMargin) {
                throw ValidationException::withMessages([
                    "{$field}.investment_value" => 'Initial margin must be at least '
                        . number_format($minimumMargin, 2, '.', ',') . ' USDT.',
                ]);
            }

            $percentage = $settings['compounding_percentage'] ?? null;
            if ($type === 'Compounding') {
                if ($explicit && ($percentage === null || $percentage === '')) {
                    throw ValidationException::withMessages(["{$field}.compounding_percentage" => 'Compounding percentage is required.']);
                }
                $percentage ??= 100;
                if (!is_numeric($percentage) || !is_finite((float) $percentage)
                    || (float) $percentage < 0 || (float) $percentage > 100) {
                    throw ValidationException::withMessages(["{$field}.compounding_percentage" => 'Compounding percentage must be between 0 and 100.']);
                }
            }

            $investmentValue = (float) $value;
            $resolved[$id] = [
                'investment_type' => $type,
                'compounding_percentage' => $type === 'Compounding' ? round((float) $percentage, 2) : 0.0,
                'investment_value' => $investmentValue,
                'order_size' => round($investmentValue * ($spot ? 1 : $leverage), 8),
                'leverage' => $leverage,
            ];
        }

        return $resolved;
    }

    /** @param array<int, array<string, mixed>> $configurations */
    public function createForBot(Bot $bot, Collection $accounts, array $configurations = []): void
    {
        foreach ($accounts as $account) {
            $investment = $configurations[(int) $account->id] ?? [
                'investment_type' => $bot->investment_type,
                'compounding_percentage' => $bot->compounding_percentage,
                'order_size' => $bot->order_size,
                'leverage' => $bot->leverage,
            ];
            $bot->executionTargets()->create([
                'exchange_api_key_id' => $account->id,
                'investment_type' => $investment['investment_type'],
                'compounding_percentage' => $investment['compounding_percentage'],
                'order_size' => $investment['order_size'],
                'leverage' => $investment['leverage'],
                'enabled' => true,
                'position_sync_state' => Bot::POSITION_SYNC_READY,
            ]);
        }
    }

    public function assertCompatibleSet(Collection $accounts): void
    {
        $modes = $accounts
            ->map(fn (ExchangeApiKey $account) => $account->is_live ? 'live' : 'testnet')
            ->unique();

        $markets = $accounts
            ->map(fn (ExchangeApiKey $account) => $account->exchange?->isSpotMarket() ? 'spot' : 'futures')
            ->unique();

        if ($modes->count() > 1 || $markets->count() > 1) {
            throw ValidationException::withMessages([
                'exchange_api_key_ids' => 'All execution accounts for one bot must use the same environment and market type.',
            ]);
        }
    }
}
