<?php

namespace App\Services\TradingBots;

use App\Models\ExchangeApiKey;
use App\Models\User;
use App\Models\Bot;
use App\Models\BotInitialMarginHistory;
use App\Models\BotLeverageHistory;
use App\Models\BotOrderSizeHistory;
use App\Services\Exchanges\ExchangeCapabilityService;
use App\Services\Exchanges\ExchangeManager;
use App\Services\Exchanges\ExchangeOrderRulesService;
use App\Services\Exchanges\ExchangeSettingsService;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BotCreationService
{
    protected const WEBHOOK_ID_PREFIX = 'tv_prod_';
    protected const WEBHOOK_ID_SUFFIX_LENGTH = 32;
    protected const DEFAULT_SCALE_IN_PERCENTAGE = 10.0;

    private ExchangeCapabilityService $exchangeCapabilities;
    private ExchangeOrderRulesService $orderRules;
    private BotPlanAccessService $planAccess;
    private BotMarginModeService $marginModes;
    private BotConfigurationHistoryService $configurationHistory;
    private BotExecutionTargetService $executionTargets;

    public function __construct(
        private BotSettingsService $settings,
        private BotWebhookTokenService $webhookTokens,
        private BotActivationService $activation,
        private ExchangeManager $exchangeManager,
        private BotSymbolReservationService $symbolReservations,
        private ExchangeSettingsService $exchangeSettings,
        ?BotMarginModeService $marginModes = null,
        ?BotPlanAccessService $planAccess = null,
        ?ExchangeCapabilityService $exchangeCapabilities = null,
        ?ExchangeOrderRulesService $orderRules = null,
        ?BotConfigurationHistoryService $configurationHistory = null,
        ?BotExecutionTargetService $executionTargets = null
    ) {
        $this->planAccess = $planAccess ?? new BotPlanAccessService();
        $this->exchangeCapabilities = $exchangeCapabilities ?? new ExchangeCapabilityService();
        $this->orderRules = $orderRules ?? new ExchangeOrderRulesService($this->exchangeCapabilities);
        $this->marginModes = $marginModes ?? new BotMarginModeService($this->exchangeManager, $this->exchangeCapabilities);
        $this->configurationHistory = $configurationHistory ?? app(BotConfigurationHistoryService::class);
        $this->executionTargets = $executionTargets ?? app(BotExecutionTargetService::class);
    }

    public function createForUser(User $user, array $data, ?BotTermsAcceptance $termsAcceptance = null): Bot
    {
        $this->ensureSubscribed($user);
        $this->planAccess->assertCanRunAdditionalBot($user);

        $data['trade_symbol_allowlist'] = app(BotCoinSelectionService::class)
            ->validateParentSelection($data['trade_symbol_allowlist'] ?? [], (string) ($data['symbol'] ?? ''));
        $accounts = $this->resolveAccounts($user, $data);
        $this->planAccess->assertExecutionTargetAccounts($user, $accounts);
        $this->executionTargets->assertCompatibleSet($accounts);
        $account = $accounts->first();
        $data = $this->applyDefaultScaleInConfiguration($data);
        // Resolved target settings always contain a calculated investment_value.
        // Keep the original request's margin-mode requirement so legacy callers
        // supplying order_size alone are not misidentified as modern form submissions.
        $requestRequiresMarginMode = $this->shouldRequireMarginMode($data);
        $targetConfigurations = $this->executionTargets->resolveInvestmentConfigurations($accounts, $data);
        $data = array_merge($data, $targetConfigurations[(int) $account->id]);
        foreach ($accounts as $targetAccount) {
            $targetData = array_merge($data, $targetConfigurations[(int) $targetAccount->id]);
            $this->validateAgainstSettings($targetData, $targetAccount, $user, $requestRequiresMarginMode);
        }
        $data = $this->normalizeBotData($data, $account);
        $data['compounding_percentage'] = $this->normalizeCompoundingPercentage($data);
        foreach ($accounts as $targetAccount) {
            $this->symbolReservations->assertSymbolAvailable($user, $targetAccount, $data['symbol'], null, true);
            $this->validateExchangeMinimumOrderSize(
                array_merge($data, $targetConfigurations[(int) $targetAccount->id]),
                $targetAccount
            );
        }

        $bot = DB::transaction(function () use ($user, $account, $accounts, $data, $targetConfigurations, $termsAcceptance) {
            $bot = Bot::create([
                ...($termsAcceptance?->attributes() ?? []),
                'user_id' => $user->id,
                'exchange_api_key_id' => $account->id,
                'hash' => $this->newHash(),
                'symbol' => strtoupper($data['symbol']),
                'trade_symbol_allowlist' => $data['trade_symbol_allowlist'] ?: null,
                'name' => $data['name'],
                'description' => $data['description'] ?? null,
                'bot_type' => $data['bot_type'],
                'investment_type' => $data['investment_type'] ?? 'Fixed',
                'compounding_percentage' => $data['compounding_percentage'],
                'order_size' => $data['order_size'], // This is investment * leverage
                'leverage' => $data['leverage'],
                'margin_mode' => $data['margin_mode'],
                'scale_in_enabled' => $data['scale_in_enabled'],
                'scale_in_mode' => $data['scale_in_mode'],
                'scale_in_value' => $data['scale_in_value'],
                'max_scale_ins' => $data['max_scale_ins'],
                'max_position_margin' => $data['max_position_margin'],
                'scale_in_min_distance_percent' => $data['scale_in_min_distance_percent'],
                'scale_in_cooldown_minutes' => $data['scale_in_cooldown_minutes'],
                'total_trades' => 0,
                'total_wins' => 0,
                'total_losses' => 0,
                'cumulative_pnl' => 0,
                'webhook_id' => $this->newWebhookId(),
                'webhook_url' => $this->webhookTokens->issuePrimaryToken(),
                'status' => 0,
                'is_live' => $account->is_live, // Takes from account
                'webhook_connection_status' => Bot::WEBHOOK_CONNECTION_VERIFIED,
                'webhook_verified_at' => now(),
                'admin_activated_at' => null,
            ]);

            $this->recordConfigHistories($bot);
            $this->executionTargets->createForBot($bot, $accounts, $targetConfigurations);

            return $bot;
        });

        return $this->activation->activate($bot);
    }

    public function updateForUser(User $user, Bot $bot, array $data): Bot
    {
        $this->ensureSubscribed($user);

        if ((int) $bot->user_id !== (int) $user->id) {
            abort(404);
        }

        // Execution targets are read-only after creation in this MVP. Changing
        // an account safely requires an explicit open-position/history lifecycle.
        $account = ExchangeApiKey::query()
            ->where('user_id', $user->id)
            ->where('id', $bot->exchange_api_key_id)
            ->firstOrFail();

        $this->planAccess->assertExchangeAllowed($user, $account);
        if (isset($data['exchange_api_key_id']) && (int) $data['exchange_api_key_id'] !== (int) $bot->exchange_api_key_id) {
            throw ValidationException::withMessages([
                'exchange_api_key_id' => 'Existing bot execution accounts cannot be changed during allocation edits.',
            ]);
        }
        $allocationEditor = app(BotExecutionTargetAllocationEditService::class);
        $targetEdit = $allocationEditor->prepare($user, $bot, $data);
        if ($targetEdit !== null) {
            // Keep the legacy Bot fields synchronized with its primary target.
            $primary = $targetEdit['configurations'][(int) $bot->exchange_api_key_id] ?? null;
            if (!$primary) {
                throw ValidationException::withMessages([
                    'execution_target_configs' => 'The primary execution target is missing from the requested allocations.',
                ]);
            }
            $data = array_merge($data, $primary);
            if ($targetEdit['changes'] !== []) {
                // No global feature flag: every real allocation change must pass
                // local state, per-account limits and read-only exchange checks.
                $allocationEditor->assertLocalStateSafe($bot, $targetEdit['targets']);
                foreach ($targetEdit['targets'] as $target) {
                    $accountId = (int) $target->exchange_api_key_id;
                    if (!isset($targetEdit['changes'][$accountId])) {
                        continue;
                    }
                    $targetData = array_merge($data, $targetEdit['configurations'][$accountId]);
                    $this->validateAgainstSettings($targetData, $target->exchangeApiKey, $user);
                    $this->validateExchangeMinimumOrderSize($targetData, $target->exchangeApiKey);
                }
                // A read-only position GET is mandatory; failure blocks saving.
                $allocationEditor->assertExchangesFlat($bot, $targetEdit['targets']);
            }
        }
        // Symbols are fixed after creation; ignore any attempted edits from the request.
        $data['symbol'] = (string) $bot->symbol;
        if (array_key_exists('trade_symbol_allowlist', $data)) {
            $data['trade_symbol_allowlist'] = app(BotCoinSelectionService::class)
                ->validateParentSelection($data['trade_symbol_allowlist'] ?? [], $bot->symbol) ?: null;
        }

        // Scale-In is server-owned. Bot Edit no longer submits these fields, so preserve
        // the current server/safety state instead of normalizing omitted values to disabled.
        $serverOwnedScaleIn = [
            'scale_in_enabled' => (bool) $bot->scale_in_enabled,
            'scale_in_mode' => (string) $bot->scale_in_mode,
            'scale_in_value' => $bot->scale_in_value,
            'max_scale_ins' => (int) $bot->max_scale_ins,
            'max_position_margin' => $bot->max_position_margin,
            'scale_in_min_distance_percent' => $bot->scale_in_min_distance_percent,
            'scale_in_cooldown_minutes' => (int) $bot->scale_in_cooldown_minutes,
        ];
        $data = array_merge($data, $serverOwnedScaleIn);

        // Apply the existing legacy investment resolver before checking margin
        // limits, but preserve the original request's margin-mode contract.
        $validationData = $data;
        if (!array_key_exists('investment_value', $data)) {
            $resolved = $this->executionTargets->resolveInvestmentConfigurations(
                collect([$account]), Arr::except($data, 'execution_target_configs')
            );
            $validationData = array_merge($data, $resolved[(int) $account->id]);
        }
        $this->validateAgainstSettings($validationData, $account, $user, $this->shouldRequireMarginMode($data));
        $data = $this->normalizeBotData($data, $account);
        $data = array_merge($data, $serverOwnedScaleIn);
        $this->marginModes->assertCanChange($bot, $data['margin_mode'] ?? null);
        $data['compounding_percentage'] = $this->normalizeCompoundingPercentage($data, (float) $bot->compounding_percentage);
        $reservationScopeChanged = $this->reservationScopeChanged($bot, $account, $data['symbol']);

        if ($reservationScopeChanged) {
            $this->symbolReservations->assertSymbolAvailable($user, $account, $data['symbol'], $bot, true);
        }

        $this->validateExchangeMinimumOrderSize($data, $account);

        $originalLeverage = (int) $bot->leverage;
        $originalOrderSize = (string) $bot->order_size;
        $configurationBefore = $this->configurationHistory->captureBot($bot);
        $wasActive = $bot->isActive();

        $bot = DB::transaction(function () use ($bot, $account, $data, $originalLeverage, $originalOrderSize, $configurationBefore, $targetEdit, $allocationEditor) {
            $writeBot = $bot;
            if ($targetEdit !== null && $targetEdit['changes'] !== []) {
                $lockedBot = Bot::query()->whereKey($bot->id)->lockForUpdate()->firstOrFail();
                $allocationEditor->assertBotSnapshotUnchanged($bot, $lockedBot);
                $lockedTargets = $lockedBot->executionTargets()->with('exchangeApiKey.exchange')
                    ->orderBy('id')->lockForUpdate()->get();
                $allocationEditor->assertLocalStateSafe($lockedBot, $lockedTargets);
                if ($lockedTargets->count() !== $targetEdit['targets']->count()) {
                    throw ValidationException::withMessages([
                        'execution_target_configs' => 'Execution-target membership changed during the edit. Reload the page.',
                    ]);
                }
                foreach ($lockedTargets as $target) {
                    $old = $targetEdit['targets']->firstWhere('id', $target->id);
                    if (!$old || (int) $target->exchange_api_key_id !== (int) $old->exchange_api_key_id
                        || (string) $target->order_size !== (string) $old->order_size
                        || (int) $target->leverage !== (int) $old->leverage
                        || (string) $target->investment_type !== (string) $old->investment_type
                        || (string) $target->compounding_percentage !== (string) $old->compounding_percentage) {
                        throw ValidationException::withMessages([
                            'execution_target_configs' => 'Exchange allocation was changed elsewhere. Reload before saving.',
                        ]);
                    }
                }
                $allocationEditor->persist($lockedBot, $lockedTargets, $targetEdit['changes']);
                $writeBot = $lockedBot;
            }
            $writeBot->update([
                'exchange_api_key_id' => $account->id,
                'symbol' => strtoupper($data['symbol']),
                ...Arr::only($data, 'trade_symbol_allowlist'),
                'name' => $data['name'],
                'description' => $data['description'] ?? null,
                'bot_type' => $data['bot_type'],
                'investment_type' => $data['investment_type'] ?? 'Fixed',
                'compounding_percentage' => $data['compounding_percentage'],
                'order_size' => $data['order_size'],
                'leverage' => $data['leverage'],
                'margin_mode' => $data['margin_mode'],
                // Scale-In belongs to server-side protection logic. A bot edit must
                // never rewrite those columns from a potentially partial/stale model;
                // database defaults and previously persisted safety state stay intact.
                'is_live' => $account->is_live,
            ]);

            $this->recordConfigHistories(
                $writeBot,
                $originalLeverage !== (int) $writeBot->leverage,
                number_format((float) $originalOrderSize, 8, '.', '') !== number_format((float) $writeBot->order_size, 8, '.', '')
            );
            $this->configurationHistory->recordBotChanges($writeBot, $configurationBefore);

            return $writeBot;
        });

        if ($wasActive) {
            return $this->activation->activate($bot, $reservationScopeChanged, $reservationScopeChanged);
        }

        return $bot->fresh();
    }

    public function ensureSubscribed(User $user): void
    {
        if (!$user->isSubscribed() || !$user->subscription->isActive()) {
            throw ValidationException::withMessages([
                'subscription' => 'An active subscription is required to use trading bots.',
            ]);
        }
    }

    protected function resolveAccounts(User $user, array $data)
    {
        $ids = collect($data['exchange_api_key_ids'] ?? [$data['exchange_api_key_id'] ?? null])
            ->filter(fn ($id) => is_numeric($id))
            ->map(fn ($id) => (int) $id)
            ->values();

        $accounts = ExchangeApiKey::query()
            ->with('exchange')
            ->whereIn('id', $ids->unique())
            ->get()
            ->keyBy('id');

        $resolved = $ids->map(fn (int $id) => $accounts->get($id));

        if ($resolved->contains(null)) {
            throw ValidationException::withMessages([
                'exchange_api_key_ids' => 'One or more selected execution exchange accounts are invalid.',
            ]);
        }

        return $resolved->values();
    }

    /**
     * Validate a new exchange target using the same limits and symbol rules as
     * bot creation. Does not mutate the bot, target, or exchange account.
     */
    public function validateAdditionalExecutionTarget(
        User $user,
        Bot $bot,
        ExchangeApiKey $account,
        array $configuration
    ): void {
        $data = array_merge($bot->only([
            'symbol', 'bot_type', 'margin_mode', 'scale_in_enabled',
            'scale_in_mode', 'scale_in_value', 'max_scale_ins',
            'max_position_margin', 'scale_in_min_distance_percent',
            'scale_in_cooldown_minutes',
        ]), $configuration);

        $this->validateAgainstSettings($data, $account, $user, true);
        $this->validateExchangeMinimumOrderSize($data, $account);
    }

    protected function validateAgainstSettings(
        array $data,
        ExchangeApiKey $account,
        ?User $user = null,
        ?bool $requestRequiresMarginMode = null
    ): void
    {
        $account->loadMissing('exchange');
        $mode = $account->is_live
            ? ExchangeSettingsService::MODE_LIVE
            : ExchangeSettingsService::MODE_TESTNET;
        $symbol = strtoupper($data['symbol']);
        $allowedSymbols = $this->settings->allowedSymbols();
        $enabledBotTypes = $this->settings->enabledBotTypes();

        if (
            $account->exchange
            && !$this->exchangeSettings->isExchangeAccessibleToUser($account->exchange, $user)
        ) {
            throw ValidationException::withMessages([
                'exchange_api_key_id' => 'This exchange is currently in development stage and is not available for your account.',
            ]);
        }

        if (!$this->exchangeSettings->canCreateInMode($account, $mode)) {
            throw ValidationException::withMessages([
                'exchange_api_key_id' => $this->exchangeSettings->creationDisabledMessage($account, $mode),
            ]);
        }

        if ($allowedSymbols && !in_array($symbol, $allowedSymbols, true)) {
            throw ValidationException::withMessages([
                'symbol' => 'This symbol is not allowed by admin settings.',
            ]);
        }

        if (!$account->allowsSymbol($symbol)) {
            throw ValidationException::withMessages([
                'symbol' => 'This symbol is not enabled for the selected Exchange API key.',
            ]);
        }

        if ($enabledBotTypes && !in_array($data['bot_type'], $enabledBotTypes, true)) {
            throw ValidationException::withMessages([
                'bot_type' => 'This bot type is not allowed by admin settings.',
            ]);
        }

        $botTypeMessage = $this->exchangeCapabilities->botTypeValidationMessage($account, (string) $data['bot_type']);

        if ($botTypeMessage !== null) {
            throw ValidationException::withMessages([
                'bot_type' => $botTypeMessage,
            ]);
        }

        $investmentValue = (float) ($data['investment_value'] ?? 0);
        $minimumMargin = $this->settings->float('min_parent_margin');
        if ($investmentValue + 0.00000001 < $minimumMargin) {
            throw ValidationException::withMessages([
                'investment_value' => 'Minimum parent margin is ' . number_format($minimumMargin, 2, '.', ',') . ' USDT.',
            ]);
        }
        if ($user) {
            $this->planAccess->assertMarginWithinPlanLimit($user, $investmentValue);
        }

        $adminMaxFixedInvestment = $this->settings->float('max_fixed_investment');
        if ($adminMaxFixedInvestment > 0 && $investmentValue > $adminMaxFixedInvestment + 0.00000001) {
            throw ValidationException::withMessages([
                'investment_value' => 'Initial margin exceeds the admin backup limit of '
                    . number_format($adminMaxFixedInvestment, 2, '.', ',')
                    . ' USDT.',
            ]);
        }

        $maxLeverage = $this->settings->int('max_leverage');

        if ((int) $data['leverage'] > $maxLeverage) {
            throw ValidationException::withMessages([
                'leverage' => "Leverage exceeds the admin limit of {$maxLeverage}x.",
            ]);
        }

        $leverageMessage = $this->exchangeCapabilities->leverageValidationMessage($account, (int) $data['leverage']);

        if ($leverageMessage !== null) {
            throw ValidationException::withMessages([
                'leverage' => $leverageMessage,
            ]);
        }

        if (
            $this->marginModes->requiresSelectionForAccount($account)
            && (($requestRequiresMarginMode ?? $this->shouldRequireMarginMode($data))
                || $this->marginModes->normalize($data['margin_mode'] ?? null) !== null)
            && $this->marginModes->normalizeForAccount($data['margin_mode'] ?? null, $account) === null
        ) {
            throw ValidationException::withMessages([
                'margin_mode' => 'Select isolated or cross margin for futures bots.',
            ]);
        }

        $this->validateScaleInSettings($data, $account);

    }

    protected function normalizeBotData(array $data, ExchangeApiKey $account): array
    {
        $isSpot = $this->exchangeCapabilities->isSpotAccount($account);
        $hasInvestmentValue = array_key_exists('investment_value', $data)
            && $data['investment_value'] !== null
            && $data['investment_value'] !== '';
        $rawOrderSize = (float) ($data['order_size'] ?? 0);
        $investmentValue = $hasInvestmentValue
            ? (float) $data['investment_value']
            : $rawOrderSize;
        $leverage = $this->exchangeCapabilities->normalizeLeverage($account, (int) ($data['leverage'] ?? 1));

        $data['symbol'] = strtoupper((string) $data['symbol']);
        $data['leverage'] = $leverage;
        $data['margin_mode'] = $this->marginModes->normalizeForAccount($data['margin_mode'] ?? null, $account);
        $data['order_size'] = $isSpot
            ? $investmentValue
            : ($hasInvestmentValue ? $investmentValue * $leverage : $rawOrderSize);
        $data['scale_in_enabled'] = (bool) ($data['scale_in_enabled'] ?? false);
        $data['scale_in_mode'] = $data['scale_in_enabled']
            ? ($isSpot ? 'percentage' : strtolower((string) ($data['scale_in_mode'] ?? 'fixed')))
            : 'fixed';
        $data['scale_in_value'] = $data['scale_in_enabled'] ? (float) ($data['scale_in_value'] ?? 0) : 0;
        $data['max_scale_ins'] = $data['scale_in_enabled'] ? (int) ($data['max_scale_ins'] ?? 0) : 0;
        $data['max_position_margin'] = $data['scale_in_enabled'] && isset($data['max_position_margin'])
            ? (float) $data['max_position_margin']
            : null;
        $data['scale_in_min_distance_percent'] = $data['scale_in_enabled']
            ? (float) ($data['scale_in_min_distance_percent'] ?? 0)
            : 0;
        $data['scale_in_cooldown_minutes'] = $data['scale_in_enabled']
            ? (int) ($data['scale_in_cooldown_minutes'] ?? 0)
            : 0;

        return $data;
    }

    protected function validateScaleInSettings(
        array $data,
        ExchangeApiKey $account
    ): void {
        if (!(bool) ($data['scale_in_enabled'] ?? false)) {
            return;
        }

        $isSpot = $this->exchangeCapabilities->isSpotAccount($account);
        $mode = strtolower((string) ($data['scale_in_mode'] ?? ''));

        if ($isSpot && $mode !== 'percentage') {
            throw ValidationException::withMessages([
                'scale_in_mode' => 'Spot Scale-In uses a percentage of the current position investment.',
            ]);
        }

        $value = (float) ($data['scale_in_value'] ?? 0);
        $distance = (float) ($data['scale_in_min_distance_percent'] ?? 0);
        $cooldown = (int) ($data['scale_in_cooldown_minutes'] ?? 0);

        if (!in_array($mode, ['fixed', 'percentage', 'multiplier'], true)) {
            throw ValidationException::withMessages(['scale_in_mode' => 'Select a valid Scale-In mode.']);
        }

        if ($value <= 0 || ($mode === 'percentage' && $value > 100) || ($mode === 'multiplier' && $value > 10)) {
            throw ValidationException::withMessages([
                'scale_in_value' => $mode === 'percentage'
                    ? 'Scale-In percentage must be between 0.01 and 100.'
                    : ($mode === 'multiplier'
                        ? 'Scale-In multiplier must be between 0.01 and 10.'
                        : 'Scale-In amount must be greater than zero.'),
            ]);
        }

        if ($distance < 0 || $distance > 100 || $cooldown < 0 || $cooldown > 10080) {
            throw ValidationException::withMessages([
                'scale_in_min_distance_percent' => 'Scale-In distance or cooldown is outside the allowed range.',
            ]);
        }

    }

    protected function applyDefaultScaleInConfiguration(array $data): array
    {
        return array_merge($data, [
            'scale_in_enabled' => true,
            'scale_in_mode' => 'percentage',
            'scale_in_value' => self::DEFAULT_SCALE_IN_PERCENTAGE,
            'max_scale_ins' => 0,
            'max_position_margin' => null,
            'scale_in_min_distance_percent' => 0,
            'scale_in_cooldown_minutes' => 0,
            '_scale_in_system_defaults' => true,
        ]);
    }

    protected function isSpotAccount(ExchangeApiKey $account): bool
    {
        return $this->exchangeCapabilities->isSpotAccount($account);
    }

    protected function normalizeCompoundingPercentage(array $data, ?float $fallback = null): float
    {
        $investmentType = strtolower((string) ($data['investment_type'] ?? 'Fixed'));

        if ($investmentType !== 'compounding') {
            return 0.0;
        }

        $raw = $data['compounding_percentage'] ?? $fallback ?? 100;
        $value = (float) $raw;

        if (!is_finite($value)) {
            $value = 100.0;
        }

        return round(max(0.0, min(100.0, $value)), 2);
    }

    protected function reservationScopeChanged(Bot $bot, ExchangeApiKey $account, string $symbol): bool
    {
        return (int) $account->id !== (int) $bot->exchange_api_key_id
            || strtoupper($symbol) !== strtoupper((string) $bot->symbol);
    }

    protected function validateExchangeMinimumOrderSize(array $data, ExchangeApiKey $account): void
    {
        $adapter = $this->exchangeManager->forAccount($account);
        $mode = $account->is_live ? 'live' : 'testnet';
        $symbolInfo = $adapter->symbolInfo($data['symbol'], $mode);

        if ($symbolInfo === []) {
            throw ValidationException::withMessages([
                'symbol' => 'Unable to load exchange trading rules for ' . strtoupper((string) $data['symbol']) . '. Please try again.',
            ]);
        }

        $minNotional = $this->orderRules->minNotional($symbolInfo);

        if ($minNotional <= 0) {
            return;
        }

        $orderSize = (float) ($data['order_size'] ?? 0);

        if ($orderSize + 0.00000001 >= $minNotional) {
            return;
        }

        throw ValidationException::withMessages([
            'investment_value' => $this->orderRules->creationMinimumNotionalMessage($data, $account, $minNotional),
        ]);
    }

    protected function shouldRequireMarginMode(array $data): bool
    {
        return array_key_exists('investment_value', $data)
            || array_key_exists('margin_mode', $data);
    }

    protected function minNotional(array $symbolInfo): float
    {
        return $this->orderRules->minNotional($symbolInfo);
    }

    protected function formatUsdtAmount(float $amount): string
    {
        return $this->orderRules->displayQuantity($amount);
    }

    protected function newHash(): string
    {
        do {
            $hash = Str::random(15);
        } while (Bot::where('hash', $hash)->exists());

        return $hash;
    }

    protected function newWebhookId(): string
    {
        do {
            $webhookId = self::WEBHOOK_ID_PREFIX . Str::lower(Str::random(self::WEBHOOK_ID_SUFFIX_LENGTH));
        } while (Bot::where('webhook_id', $webhookId)->exists());

        return $webhookId;
    }

    protected function recordConfigHistories(Bot $bot, bool $recordLeverage = true, bool $recordOrderSize = true): void
    {
        if ($recordLeverage) {
            BotLeverageHistory::create([
                'bot_id' => $bot->id,
                'leverage' => $bot->leverage,
            ]);
        }

        if ($recordOrderSize) {
            BotOrderSizeHistory::create([
                'bot_id' => $bot->id,
                'amount' => $bot->order_size,
            ]);
        }

        if ($recordLeverage || $recordOrderSize) {
            BotInitialMarginHistory::create([
                'bot_id' => $bot->id,
                'amount' => $this->resolveInitialMargin($bot),
            ]);
        }
    }

    protected function resolveInitialMargin(Bot $bot): float
    {
        return round((float) $bot->order_size / max(1, (int) $bot->leverage), 8);
    }
}
