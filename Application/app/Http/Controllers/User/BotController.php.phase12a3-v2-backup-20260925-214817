<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\Bot;
use App\Models\BotScheduledAction;
use App\Models\Exchange;
use App\Models\ExchangeApiKey;
use App\Services\Exchanges\ExchangeSettingsService;
use App\Services\TradingBots\BotCreationService;
use App\Services\TradingBots\BotActivationService;
use App\Services\TradingBots\BotActivityDetailService;
use App\Services\TradingBots\BotActivityLogService;
use App\Services\TradingBots\BotClosedPnlHistoryService;
use App\Services\TradingBots\BotCompoundingMarginHistoryService;
use App\Services\TradingBots\BotInitialMarginHistoryService;
use App\Services\TradingBots\BotLeverageHistoryService;
use App\Services\TradingBots\BotListService;
use App\Services\TradingBots\BotMarginModeService;
use App\Services\TradingBots\BotMarginAdjustmentService;
use App\Services\TradingBots\BotOrderExecutionService;
use App\Services\TradingBots\BotPerformanceBreakdownService;
use App\Services\TradingBots\BotPauseService;
use App\Services\TradingBots\BotResumeService;
use App\Services\TradingBots\BotDetailSnapshotService;
use App\Services\TradingBots\BotSettingsService;
use App\Services\TradingBots\BotScheduledActionService;
use App\Services\TradingBots\BotMarketPriceService;
use App\Services\TradingBots\BotSlTpService;
use App\Services\TradingBots\BotShareService;
use App\Services\TradingBots\BotStatusHistoryService;
use App\Services\TradingBots\BotTradingDaysService;
use App\Services\TradingBots\BotPlanAccessService;
use App\Services\TradingBots\BotWebhookTokenService;
use App\Services\TradingBots\SymbolService;
use App\Services\Telegram\TelegramPairingService;
use App\Services\UserTimezoneService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\Cookie;

class BotController extends Controller
{
    protected const BOT_FILTERS_COOKIE_PREFIX = 'user_bot_list_filters';

    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            $this->abortIfBotAccessRestricted();

            return $next($request);
        });
    }

    public function index(
        Request $request,
        SymbolService $symbolService,
        BotListService $botListService,
        TelegramPairingService $telegramPairingService,
        ?ExchangeSettingsService $exchangeSettingsService = null
    )
    {
        // Check if bot pages should be restricted to specific email
        if ($restrictedEmail = env('BOT_SHOW_ONLY_EMAIL')) {
            $user = authUser();
            if (!$user || $user->email !== $restrictedEmail) {
                abort(404);
            }
        }

        if ($redirect = $this->subscriptionRedirect()) {
            return $redirect;
        }

        $user = authUser();
        $storedFilters = $request->boolean('clear_filters')
            ? []
            : $this->readPersistedBotFilters($request, $user);

        $botOrderFilter = $botListService->normalizeOrder((string) $request->query('order', data_get($storedFilters, 'order', BotListService::DEFAULT_ORDER)));
        $botStatusFilter = $botListService->normalizeStatus((string) $request->query('status', data_get($storedFilters, 'status', BotListService::DEFAULT_STATUS)));
        $botMarketFilter = $botListService->normalizeMarket((string) $request->query('market', data_get($storedFilters, 'market', BotListService::DEFAULT_MARKET)));
        $botPositionFilter = $botListService->normalizePosition((string) $request->query('position', data_get($storedFilters, 'position', BotListService::DEFAULT_POSITION)));
        $botExchangeFilter = $botListService->normalizeExchangeForUser($user, (string) $request->query('exchange', data_get($storedFilters, 'exchange', BotListService::DEFAULT_EXCHANGE)));
        $showBotModeFilter = $botListService->shouldShowModeFilterForUser($user);
        $botModeFilter = $botListService->normalizeModeForUser($user, (string) $request->query('mode', data_get($storedFilters, 'mode', BotListService::DEFAULT_MODE)));
        $showBotTypeFilter = $botListService->shouldShowTypeFilterForUser($user);
        $botTypeFilter = $botListService->normalizeTypeForUser($user, (string) $request->query('type', data_get($storedFilters, 'type', BotListService::DEFAULT_TYPE)));
        $botOrderOptions = $botListService->orderOptions();
        $botStatusOptions = $botListService->statusOptions();
        $botMarketOptions = $botListService->marketOptions();
        $botPositionOptions = $botListService->positionOptions();
        $botExchangeOptions = $botListService->exchangeOptionsForUser($user);
        $botModeOptions = $showBotModeFilter ? $botListService->modeOptions() : [];
        $botTypeOptions = $showBotTypeFilter ? $botListService->typeOptions() : [];
        $bots = $botListService->listForUser($user, [
            'order' => $botOrderFilter,
            'status' => $botStatusFilter,
            'market' => $botMarketFilter,
            'position' => $botPositionFilter,
            'exchange' => $botExchangeFilter,
            'mode' => $botModeFilter,
            'type' => $botTypeFilter,
        ]);
        $botListSummary = $botListService->summaryForUser($user, [
            'status' => $botStatusFilter,
            'market' => $botMarketFilter,
            'position' => $botPositionFilter,
            'exchange' => $botExchangeFilter,
            'mode' => $botModeFilter,
            'type' => $botTypeFilter,
        ]);

        $botSymbolMetadata = $symbolService->metadataForBots($bots->getCollection());
        $showTelegramSetupPrompt = $telegramPairingService->shouldPromptConnection($user);
        $exchangeSettingsService = $exchangeSettingsService ?? app(ExchangeSettingsService::class);
        $exchangeRetirementNotices = $bots->getCollection()
            ->filter(fn (Bot $bot) => $bot->exchangeApiKey && $bot->exchangeApiKey->exchange)
            ->groupBy(fn (Bot $bot) => (int) $bot->exchangeApiKey->exchange->id)
            ->map(function ($group) use ($exchangeSettingsService) {
                /** @var Bot $firstBot */
                $firstBot = $group->first();
                $context = $exchangeSettingsService->retirementContext($firstBot->exchangeApiKey->exchange);

                if (($context['state'] ?? ExchangeSettingsService::RETIREMENT_STATE_ACTIVE) === ExchangeSettingsService::RETIREMENT_STATE_ACTIVE) {
                    return null;
                }

                return [
                    'exchange_name' => $firstBot->exchangeApiKey->exchange->name,
                    'state' => $context['state'],
                    'deadline_at' => $context['deadline_at'],
                    'countdown_days' => $context['countdown_days'],
                ];
            })
            ->filter()
            ->values();

        $viewData = compact(
            'bots',
            'user',
            'botSymbolMetadata',
            'botListSummary',
            'botOrderFilter',
            'botStatusFilter',
            'botMarketFilter',
            'botPositionFilter',
            'botExchangeFilter',
            'botModeFilter',
            'botTypeFilter',
            'botOrderOptions',
            'botStatusOptions',
            'botMarketOptions',
            'botPositionOptions',
            'botExchangeOptions',
            'botModeOptions',
            'botTypeOptions',
            'showBotModeFilter',
            'showBotTypeFilter',
            'showTelegramSetupPrompt',
            'exchangeRetirementNotices'
        );

        if ($request->boolean('clear_filters')) {
            Cookie::queue(Cookie::forget($this->botFiltersCookieName($user)));
            Cookie::queue(Cookie::forget(self::BOT_FILTERS_COOKIE_PREFIX));
        } else {
            Cookie::queue(cookie(
                $this->botFiltersCookieName($user),
                json_encode([
                    'order' => $botOrderFilter,
                    'status' => $botStatusFilter,
                    'market' => $botMarketFilter,
                    'position' => $botPositionFilter,
                    'exchange' => $botExchangeFilter,
                    'mode' => $botModeFilter,
                    'type' => $botTypeFilter,
                ]),
                60 * 24 * 30
            ));
        }

        return view('user.bots.index', $viewData);
    }

    public function create(
        SymbolService $symbolService,
        BotSettingsService $settings,
        ExchangeSettingsService $exchangeSettingsService
    )
    {
        // Check if bot pages should be restricted to specific email
        if ($restrictedEmail = env('BOT_SHOW_ONLY_EMAIL')) {
            $user = authUser();
            if (!$user || $user->email !== $restrictedEmail) {
                abort(404);
            }
        }

        if ($redirect = $this->subscriptionRedirect()) {
            return $redirect;
        }

        $user = authUser();
        $accounts = $this->filterAccessibleAccounts(
            ExchangeApiKey::with('exchange')->where('user_id', $user->id)->get(),
            $user,
            $exchangeSettingsService
        );
        $hasEnabledExchangeForBots = $this->hasCreatableExchangeAccount($accounts, $exchangeSettingsService);
        $hasEnabledExchangePlatformsForBots = $this->hasCreatableExchangePlatform($user, $exchangeSettingsService);
        $symbolOptions = $symbolService->enabledOptions();
        $symbols = $symbolOptions->pluck('value')->all();
        $botSettings = $settings;
        $planAccess = app(BotPlanAccessService::class);
        $planMaxFixedInvestment = $planAccess->marginLimitForUser($user);
        $adminMaxFixedInvestment = $settings->float('max_fixed_investment');
        $effectiveMaxFixedInvestment = !is_null($planMaxFixedInvestment)
            ? ($adminMaxFixedInvestment > 0 ? min($planMaxFixedInvestment, $adminMaxFixedInvestment) : $planMaxFixedInvestment)
            : $adminMaxFixedInvestment;
        $botTypeOptions = $settings->botTypeOptions();
        $accountRetirementNotices = $accounts
            ->filter(fn (ExchangeApiKey $account) => $account->exchange)
            ->groupBy(fn (ExchangeApiKey $account) => (int) $account->exchange->id)
            ->map(function ($group) use ($exchangeSettingsService) {
                /** @var ExchangeApiKey $firstAccount */
                $firstAccount = $group->first();
                $context = $exchangeSettingsService->retirementContext($firstAccount->exchange);

                if (($context['state'] ?? ExchangeSettingsService::RETIREMENT_STATE_ACTIVE) === ExchangeSettingsService::RETIREMENT_STATE_ACTIVE) {
                    return null;
                }

                return [
                    'exchange_name' => $firstAccount->exchange->name,
                    'state' => $context['state'],
                    'deadline_at' => $context['deadline_at'],
                    'countdown_days' => $context['countdown_days'],
                ];
            })
            ->filter()
            ->values();

        return view('user.bots.create', compact(
            'accounts',
            'symbols',
            'symbolOptions',
            'botSettings',
            'botTypeOptions',
            'user',
            'planMaxFixedInvestment',
            'adminMaxFixedInvestment',
            'effectiveMaxFixedInvestment',
            'accountRetirementNotices',
            'hasEnabledExchangeForBots',
            'hasEnabledExchangePlatformsForBots'
        ));
    }

    public function store(Request $request, BotCreationService $botCreationService)
    {
        // Check if bot pages should be restricted to specific email
        if ($restrictedEmail = env('BOT_SHOW_ONLY_EMAIL')) {
            $user = authUser();
            if (!$user || $user->email !== $restrictedEmail) {
                abort(404);
            }
        }

        if ($redirect = $this->subscriptionRedirect()) {
            return $redirect;
        }

        $data = $this->validatedBotData($request);
        $bot = $botCreationService->createForUser(authUser(), $data);

        toastr()->success('Bot saved and enabled. Trading alerts can now be processed.');

        return redirect()->route('user.bots.show', $bot);
    }

    public function show(
        Bot $bot,
        BotDetailSnapshotService $detailSnapshotService,
        BotClosedPnlHistoryService $closedPnlHistoryService,
        BotInitialMarginHistoryService $initialMarginHistoryService,
        BotCompoundingMarginHistoryService $compoundingMarginHistoryService,
        BotLeverageHistoryService $leverageHistoryService,
        BotPerformanceBreakdownService $botPerformanceBreakdownService,
        SymbolService $symbolService,
        BotTradingDaysService $tradingDaysService,
        ?ExchangeSettingsService $exchangeSettingsService = null,
        ?BotSettingsService $botSettingsService = null
    )
    {
        // Check if bot pages should be restricted to specific email
        if ($restrictedEmail = env('BOT_SHOW_ONLY_EMAIL')) {
            $user = authUser();
            if (!$user || $user->email !== $restrictedEmail) {
                abort(404);
            }
        }

        if ($redirect = $this->subscriptionRedirect()) {
            return $redirect;
        }

        $this->authorizeUserBot($bot);

        $bot->load('exchangeApiKey', 'activePosition');
        $bot->loadCount('activeCopiers');
        $bot->load(['shares' => fn ($q) => $q->withCount('activeCopiers')]);
        $recentActivityLogs = app(BotActivityLogService::class)->recentForBot($bot, 'all', 5);
        app(BotActivityDetailService::class)->hydrate($recentActivityLogs);
        $positions = $bot->positions()
            ->latest()
            ->paginate(20, ['*'], 'positions_page')
            ->withQueryString();
        $botDetailSnapshot = $detailSnapshotService->forBot($bot);
        $closedPnlHistory = $closedPnlHistoryService->historyData($bot);
        $initialMarginChart = $initialMarginHistoryService->chartData($bot);
        $compoundingMarginChart = $compoundingMarginHistoryService->chartData($bot);
        $manualInitialMargin = $initialMarginHistoryService->currentAmount($bot);
        $currentPositionMargin = $bot->activePosition && $bot->usesIsolatedMargin()
            ? $initialMarginHistoryService->currentPositionAmount($bot, $bot->activePosition)
            : null;
        $leverageChart = $leverageHistoryService->chartData($bot);
        $botPerformanceBreakdown = $botPerformanceBreakdownService->metricsData($bot);
        $botSymbolInfo = $symbolService->metadataForBot($bot);
        $canClosePosition = (bool) $bot->activePosition;
        $pauseWillClosePosition = (bool) ($bot->isActive() && $bot->activePosition);
        $tradingDays = $tradingDaysService->totalDays($bot);
        $botSettingsService = $botSettingsService ?? app(BotSettingsService::class);
        $manualTestPayloadsEnabled = $botSettingsService->bool('manual_test_payloads_enabled');
        $exchangeSettingsService = $exchangeSettingsService ?? app(ExchangeSettingsService::class);
        $exchangeMode = $bot->exchangeApiKey?->is_live
            ? ExchangeSettingsService::MODE_LIVE
            : ExchangeSettingsService::MODE_TESTNET;
        $canOpenPosition = !$bot->is_child_bot
            && $bot->isActive()
            && !$bot->activePosition
            && !$bot->isAwaitingFlat()
            && !app(BotMarginModeService::class)->requiresReview($bot)
            && $bot->exchangeApiKey
            && $exchangeSettingsService->canExecuteInMode($bot->exchangeApiKey, $exchangeMode);
        $scaleInBaseEligible = !$bot->is_child_bot
            && $bot->isActive()
            && $canClosePosition
            && !$bot->isAwaitingFlat()
            && (!\App\Services\TradingBots\BotMarketTypeResolver::isSpotBot($bot)
                || strtolower((string) $bot->activePosition?->type) === 'long')
            && !app(BotMarginModeService::class)->requiresReview($bot)
            && $bot->exchangeApiKey
            && $exchangeSettingsService->canExecuteInMode($bot->exchangeApiKey, $exchangeMode);
        $scaleInProtectionLocked = $scaleInBaseEligible
            && app(BotOrderExecutionService::class)->hasDegradedScaleInProtection($bot, $bot->activePosition);
        $canScaleIn = $scaleInBaseEligible
            && (bool) $bot->scale_in_enabled
            && !$scaleInProtectionLocked;
        $showScaleInAction = $canScaleIn || $scaleInProtectionLocked;
        $exchangeRetirementContext = $bot->exchangeApiKey && $bot->exchangeApiKey->exchange
            ? $exchangeSettingsService->retirementContext($bot->exchangeApiKey->exchange)
            : null;
        $canShareBots = app(BotPlanAccessService::class)->allowsBotSharingForUser(authUser());
        $scheduledActionService = app(BotScheduledActionService::class);
        $pendingScheduledActions = $scheduledActionService->pendingForBot($bot);
        $scheduledActionHistory = $scheduledActionService->historyForBot($bot);
        $canScheduleActions = !$bot->is_child_bot
            && (bool) $bot->exchangeApiKey
            && ($canOpenPosition || $canClosePosition);
        $scheduledActionTimezone = app(UserTimezoneService::class)->resolveForUser(authUser());

        return view('user.bots.show', compact(
            'bot',
            'recentActivityLogs',
            'positions',
            'botDetailSnapshot',
            'closedPnlHistory',
            'initialMarginChart',
            'compoundingMarginChart',
            'manualInitialMargin',
            'currentPositionMargin',
            'leverageChart',
            'botPerformanceBreakdown',
            'botSymbolInfo',
            'canOpenPosition',
            'canClosePosition',
            'canScaleIn',
            'showScaleInAction',
            'scaleInProtectionLocked',
            'pauseWillClosePosition',
            'tradingDays',
            'manualTestPayloadsEnabled',
            'exchangeRetirementContext',
            'canShareBots',
            'pendingScheduledActions',
            'scheduledActionHistory',
            'canScheduleActions',
            'scheduledActionTimezone'
        ));
    }

    public function logs(Request $request, Bot $bot)
    {
        if ($restrictedEmail = env('BOT_SHOW_ONLY_EMAIL')) {
            $user = authUser();
            if (!$user || $user->email !== $restrictedEmail) {
                abort(404);
            }
        }

        if ($redirect = $this->subscriptionRedirect()) {
            return $redirect;
        }

        $this->authorizeUserBot($bot);

        $logFilter = $this->resolveLogFilter((string) $request->query('log_filter', 'all'));

        $activityLogs = app(BotActivityLogService::class)->paginateForBot($bot, $logFilter, 20, 'activity_page');
        app(BotActivityDetailService::class)->hydrate($activityLogs->getCollection());

        return view('user.bots.logs', compact('bot', 'activityLogs', 'logFilter'));
    }

    public function snapshot(Bot $bot, BotDetailSnapshotService $detailSnapshotService): JsonResponse
    {
        if ($restrictedEmail = env('BOT_SHOW_ONLY_EMAIL')) {
            $user = authUser();
            if (!$user || $user->email !== $restrictedEmail) {
                abort(404);
            }
        }

        $user = authUser();

        if (!$user || !$user->isSubscribed() || !$user->subscription->isActive()) {
            return response()->json([
                'success' => false,
                'message' => 'An active subscription is required to use trading bots.',
            ], 403);
        }

        $this->authorizeUserBot($bot);

        return response()->json([
            'success' => true,
            'data' => $detailSnapshotService->forBot($bot),
        ]);
    }

    public function edit(
        Bot $bot,
        SymbolService $symbolService,
        BotSettingsService $settings,
        ExchangeSettingsService $exchangeSettingsService,
        BotInitialMarginHistoryService $initialMarginHistoryService,
        BotMarginModeService $marginModeService
    )
    {
        // Check if bot pages should be restricted to specific email
        if ($restrictedEmail = env('BOT_SHOW_ONLY_EMAIL')) {
            $user = authUser();
            if (!$user || $user->email !== $restrictedEmail) {
                abort(404);
            }
        }

        if ($redirect = $this->subscriptionRedirect()) {
            return $redirect;
        }

        $this->authorizeUserBot($bot);

        $user = authUser();
        $accounts = $this->filterAccessibleAccounts(
            ExchangeApiKey::with('exchange')->where('user_id', $user->id)->get(),
            $user,
            $exchangeSettingsService
        );
        $hasEnabledExchangeForBots = $this->hasCreatableExchangeAccount($accounts, $exchangeSettingsService);
        $hasEnabledExchangePlatformsForBots = $this->hasCreatableExchangePlatform($user, $exchangeSettingsService);
        $symbolOptions = $symbolService->enabledOptions();
        $symbols = $symbolOptions->pluck('value')->all();
        $botSettings = $settings;
        $planAccess = app(BotPlanAccessService::class);
        $planMaxFixedInvestment = $planAccess->marginLimitForUser($user);
        $adminMaxFixedInvestment = $settings->float('max_fixed_investment');
        $effectiveMaxFixedInvestment = !is_null($planMaxFixedInvestment)
            ? ($adminMaxFixedInvestment > 0 ? min($planMaxFixedInvestment, $adminMaxFixedInvestment) : $planMaxFixedInvestment)
            : $adminMaxFixedInvestment;
        $botTypeOptions = $settings->botTypeOptions();
        $manualInitialMargin = $initialMarginHistoryService->currentAmount($bot);
        $marginModeEditState = $marginModeService->editabilityState($bot);

        return view('user.bots.create', compact(
            'bot',
            'manualInitialMargin',
            'marginModeEditState',
            'accounts',
            'symbols',
            'symbolOptions',
            'botSettings',
            'botTypeOptions',
            'user',
            'planMaxFixedInvestment',
            'adminMaxFixedInvestment',
            'effectiveMaxFixedInvestment',
            'hasEnabledExchangeForBots',
            'hasEnabledExchangePlatformsForBots'
        ));
    }

    public function update(Request $request, Bot $bot, BotCreationService $botCreationService)
    {
        // Check if bot pages should be restricted to specific email
        if ($restrictedEmail = env('BOT_SHOW_ONLY_EMAIL')) {
            $user = authUser();
            if (!$user || $user->email !== $restrictedEmail) {
                abort(404);
            }
        }

        if ($redirect = $this->subscriptionRedirect()) {
            return $redirect;
        }

        $this->authorizeUserBot($bot);

        $data = $this->validatedBotData($request, $bot);
        $bot = $botCreationService->updateForUser(authUser(), $bot, $data);

        toastr()->success('Bot updated.');

        return redirect()->route('user.bots.show', $bot);
    }

    public function updateSlTp(Request $request, Bot $bot, BotSlTpService $slTpService)
    {
        if ($restrictedEmail = env('BOT_SHOW_ONLY_EMAIL')) {
            $user = authUser();
            if (!$user || $user->email !== $restrictedEmail) {
                abort(404);
            }
        }

        if ($redirect = $this->subscriptionRedirect()) {
            return $redirect;
        }

        $this->authorizeUserBot($bot);

        $data = $request->validate([
            'sl_tp_active' => ['nullable', 'boolean'],
            'stop_loss_type' => ['nullable', 'string', 'in:percentage,fixed_usdt,target_price'],
            'stop_loss_value' => ['nullable', 'numeric', 'min:0'],
            'take_profit_type' => ['nullable', 'string', 'in:percentage,fixed_usdt,target_price'],
            'take_profit_value' => ['nullable', 'numeric', 'min:0'],
        ]);

        $data['sl_tp_active'] = $request->boolean(
            'sl_tp_active',
            false
        );

        // SL/TP configuration safety: normalize pairs and validate against the active position.
        foreach ([
            'stop_loss',
            'take_profit',
        ] as $prefix) {
            $typeKey = $prefix . '_type';
            $valueKey = $prefix . '_value';

            $type = trim(
                (string) ($data[$typeKey] ?? '')
            );

            if ($type === '') {
                $data[$typeKey] = null;
                $data[$valueKey] = null;

                continue;
            }

            $data[$typeKey] = $type;

            $data[$valueKey] = isset($data[$valueKey])
                ? (float) $data[$valueKey]
                : null;
        }

        $slTpService->updateConfiguration($bot, $data);

        $usesOneTimeTargetPrice = $data['sl_tp_active']
            && (
                ($data['stop_loss_type'] ?? null) === 'target_price'
                || ($data['take_profit_type'] ?? null) === 'target_price'
            );

        $successMessage = $usesOneTimeTargetPrice
            ? 'SL/TP settings updated. Target Price is one-time: after it closes the current position, SL/TP turns off automatically. Set a new target and re-enable SL/TP before the next position.'
            : 'SL/TP settings updated.';

        if ($request->wantsJson()) {
            return response()->json([
                'status' => 'success',
                'message' => $successMessage,
            ]);
        }

        toastr()->success($successMessage);

        return redirect()->route('user.bots.show', $bot);
    }

    public function pause(Request $request, Bot $bot, BotPauseService $pauseService)
    {
        // Check if bot pages should be restricted to specific email
        if ($restrictedEmail = env('BOT_SHOW_ONLY_EMAIL')) {
            $user = authUser();
            if (!$user || $user->email !== $restrictedEmail) {
                abort(404);
            }
        }

        if ($redirect = $this->subscriptionRedirect()) {
            return $redirect;
        }

        $this->authorizeUserBot($bot);

        $result = $pauseService->pause($bot);

        if ($request->wantsJson()) {
            return response()->json([
                'status' => $result['status'],
                'message' => $result['message'],
            ]);
        }

        if ($result['status'] === 'success') {
            toastr()->success($result['message']);
        } elseif ($result['status'] === 'ignored') {
            toastr()->info($result['message']);
        } else {
            toastr()->error($result['message']);
        }

        return back();
    }

    public function resume(Request $request, Bot $bot, BotResumeService $resumeService)
    {
        // Check if bot pages should be restricted to specific email
        if ($restrictedEmail = env('BOT_SHOW_ONLY_EMAIL')) {
            $user = authUser();
            if (!$user || $user->email !== $restrictedEmail) {
                abort(404);
            }
        }

        if ($redirect = $this->subscriptionRedirect()) {
            return $redirect;
        }

        $this->authorizeUserBot($bot);

        try {
            $result = $resumeService->resume($bot);
        } catch (ValidationException $e) {
            if ($request->wantsJson()) {
                return response()->json([
                    'status' => 'error',
                    'message' => collect($e->errors())->flatten()->first() ?: 'Unable to enable the bot.',
                ], 422);
            }

            toastr()->error(collect($e->errors())->flatten()->first() ?: 'Unable to enable the bot.');

            return back()->withErrors($e->errors());
        }

        if ($request->wantsJson()) {
            return response()->json([
                'status' => $result['status'],
                'message' => $result['message'],
            ]);
        }

        if ($result['status'] === 'success') {
            toastr()->success($result['message']);
        } elseif ($result['status'] === 'ignored') {
            toastr()->info($result['message']);
        } else {
            toastr()->error($result['message']);
        }

        return back();
    }

    public function confirmExchangeFlat(Request $request, Bot $bot, BotActivationService $activationService)
    {
        if ($redirect = $this->subscriptionRedirect()) {
            return $redirect;
        }

        $this->authorizeUserBot($bot);

        try {
            $activationService->syncExistingExchangePosition($bot);
            $bot->refresh();
        } catch (ValidationException $e) {
            $message = collect($e->errors())->flatten()->first() ?: 'Unable to verify the exchange position.';

            if ($request->wantsJson()) {
                return response()->json(['status' => 'error', 'message' => $message], 422);
            }

            toastr()->error($message);

            return back()->withErrors($e->errors());
        }

        $isStillAwaitingFlat = $bot->isAwaitingFlat();
        $message = $isStillAwaitingFlat
            ? 'The connected exchange still reports an open position for ' . $bot->symbol . '. The bot remains blocked.'
            : 'The connected exchange confirms ' . $bot->symbol . ' is flat. The bot can process new entry alerts.';

        if ($request->wantsJson()) {
            return response()->json([
                'status' => $isStillAwaitingFlat ? 'ignored' : 'success',
                'message' => $message,
            ]);
        }

        if ($isStillAwaitingFlat) {
            toastr()->info($message);
        } else {
            toastr()->success($message);
        }

        return back();
    }

    public function scheduledActionPrice(Request $request, Bot $bot, BotMarketPriceService $priceService): JsonResponse
    {
        if ($redirect = $this->subscriptionRedirect()) {
            return response()->json([
                'success' => false,
                'message' => 'An active subscription is required to use trading bots.',
            ], 403);
        }

        $this->authorizeUserBot($bot);

        if ($bot->is_child_bot) {
            return response()->json([
                'success' => false,
                'message' => 'Child bots cannot own scheduled actions.',
            ], 422);
        }

        try {
            return response()->json([
                'success' => true,
                'price' => $priceService->currentPrice($bot),
                'symbol' => $bot->symbol,
                'mode' => $bot->exchangeApiKey?->is_live ? 'live' : 'testnet',
            ]);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => collect($e->errors())->flatten()->first() ?: 'Unable to read the current market price.',
            ], 422);
        }
    }

    public function scheduleAction(Request $request, Bot $bot, BotScheduledActionService $scheduledActionService)
    {
        if ($redirect = $this->subscriptionRedirect()) {
            return $redirect;
        }

        $this->authorizeUserBot($bot);

        $data = $request->validate([
            'action' => ['required', 'in:open,close'],
            'position_type' => ['nullable', 'in:long,short'],
            'trigger_type' => ['required', 'in:price_increase_percentage,price_decrease_percentage,datetime,target_price'],
            'percentage' => ['nullable', 'numeric', 'gt:0', 'max:1000'],
            'target_price' => ['nullable', 'numeric', 'gt:0'],
            'scheduled_for' => ['nullable', 'date_format:Y-m-d\\TH:i'],
            // SCHEDULED_ACTION_BROWSER_TIMEZONE_V2
            'scheduled_timezone' => ['nullable', 'timezone'],
            'sl_tp_enabled' => ['nullable', 'boolean'],
            'stop_loss_percentage' => ['nullable', 'numeric', 'gt:0', 'lt:100'],
            'take_profit_percentage' => ['nullable', 'numeric', 'gt:0', 'max:1000'],
        ]);

        try {
            $scheduledAction = $scheduledActionService->scheduleForBot($bot, authUser(), $data);
        } catch (ValidationException $e) {
            if ($request->wantsJson()) {
                return response()->json([
                    'status' => 'failed',
                    'message' => collect($e->errors())->flatten()->first() ?: 'Unable to schedule this action.',
                    'errors' => $e->errors(),
                ], 422);
            }

            throw $e;
        }

        $message = 'Scheduled action created successfully.';

        if ($request->wantsJson()) {
            return response()->json([
                'status' => 'success',
                'message' => $message,
                'scheduled_action_id' => $scheduledAction->id,
            ]);
        }

        toastr()->success($message);

        return back();
    }

    public function cancelScheduledAction(
        Request $request,
        Bot $bot,
        BotScheduledAction $scheduledAction,
        BotScheduledActionService $scheduledActionService
    ) {
        if ($redirect = $this->subscriptionRedirect()) {
            return $redirect;
        }

        $this->authorizeUserBot($bot);

        if ((int) $scheduledAction->bot_id !== (int) $bot->id) {
            abort(404);
        }

        try {
            $scheduledActionService->cancel($scheduledAction);
        } catch (ValidationException $e) {
            if ($request->wantsJson()) {
                return response()->json([
                    'status' => 'failed',
                    'message' => collect($e->errors())->flatten()->first() ?: 'Unable to cancel this scheduled action.',
                ], 422);
            }

            throw $e;
        }

        $message = 'Scheduled action cancelled.';

        if ($request->wantsJson()) {
            return response()->json(['status' => 'success', 'message' => $message]);
        }

        toastr()->success($message);

        return back();
    }

    public function closePosition(Request $request, Bot $bot, BotOrderExecutionService $executionService)
    {
        // Check if bot pages should be restricted to specific email
        if ($restrictedEmail = env('BOT_SHOW_ONLY_EMAIL')) {
            $user = authUser();
            if (!$user || $user->email !== $restrictedEmail) {
                abort(404);
            }
        }

        if ($redirect = $this->subscriptionRedirect()) {
            return $redirect;
        }

        $this->authorizeUserBot($bot);

        $result = $executionService->executeManualClose($bot);

        if ($request->wantsJson()) {
            return response()->json([
                'status' => $result['status'],
                'message' => $result['message'],
            ]);
        }

        if ($result['status'] === 'success') {
            toastr()->success($result['message']);
        } elseif ($result['status'] === 'ignored') {
            toastr()->info($result['message']);
        } else {
            toastr()->error($result['message']);
        }

        return back();
    }

    public function openPosition(Request $request, Bot $bot, BotOrderExecutionService $executionService)
    {
        if ($redirect = $this->subscriptionRedirect()) {
            return $redirect;
        }

        $this->authorizeUserBot($bot);

        $data = $request->validate([
            'position_type' => ['required', 'in:long,short'],
        ]);

        $result = $executionService->executeManualOpen($bot, $data['position_type']);

        if ($request->wantsJson()) {
            return response()->json([
                'status' => $result['status'],
                'message' => $result['message'],
            ]);
        }

        if ($result['status'] === 'success') {
            toastr()->success($result['message']);
        } elseif ($result['status'] === 'ignored') {
            toastr()->info($result['message']);
        } else {
            toastr()->error($result['message']);
        }

        return back();
    }

    public function scaleIn(Request $request, Bot $bot, BotOrderExecutionService $executionService)
    {
        // Check if bot pages should be restricted to specific email
        if ($restrictedEmail = env('BOT_SHOW_ONLY_EMAIL')) {
            $user = authUser();
            if (!$user || $user->email !== $restrictedEmail) {
                abort(404);
            }
        }

        if ($redirect = $this->subscriptionRedirect()) {
            return $redirect;
        }

        $this->authorizeUserBot($bot);

        $data = $request->validate([
            'scale_in_request_id' => ['required', 'uuid'],
            'margin_percentage' => ['required', 'numeric', 'min:0.01', 'max:100'],
        ]);

        $result = $executionService->executeManualScaleIn(
            $bot,
            $data['scale_in_request_id'],
            (float) $data['margin_percentage']
        );

        if ($request->wantsJson()) {
            return response()->json([
                'status' => $result['status'],
                'message' => $result['message'],
            ]);
        }

        if ($result['status'] === 'success') {
            toastr()->success($result['message']);
        } elseif ($result['status'] === 'ignored') {
            toastr()->info($result['message']);
        } else {
            toastr()->error($result['message']);
        }

        return back();
    }

    public function addMargin(Request $request, Bot $bot, BotMarginAdjustmentService $marginAdjustmentService)
    {
        // Kept for compatibility with existing clients; the Bot Details UI now uses Scale-In.
        if ($restrictedEmail = env('BOT_SHOW_ONLY_EMAIL')) {
            $user = authUser();
            if (!$user || $user->email !== $restrictedEmail) {
                abort(404);
            }
        }

        if ($redirect = $this->subscriptionRedirect()) {
            return $redirect;
        }

        $this->authorizeUserBot($bot);

        $data = $request->validate([
            'margin_percentage' => ['required', 'numeric', 'min:0.01', 'max:100'],
        ]);

        $result = $marginAdjustmentService->addByPercentage($bot, (float) $data['margin_percentage']);

        if ($request->wantsJson()) {
            return response()->json([
                'status' => $result['status'],
                'message' => $result['message'],
            ]);
        }

        if ($result['status'] === 'success') {
            toastr()->success($result['message']);
        } elseif ($result['status'] === 'ignored') {
            toastr()->info($result['message']);
        } else {
            toastr()->error($result['message']);
        }

        return back();
    }

    public function duplicate(Request $request, Bot $bot, BotShareService $shareService)
    {
        if ($restrictedEmail = env('BOT_SHOW_ONLY_EMAIL')) {
            $user = authUser();
            if (!$user || $user->email !== $restrictedEmail) {
                abort(404);
            }
        }

        if ($redirect = $this->subscriptionRedirect()) {
            return $redirect;
        }

        $this->authorizeUserBot($bot);

        if ($bot->is_child_bot) {
            if ($request->wantsJson()) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Child bots cannot be duplicated.',
                ]);
            }

            toastr()->error('Child bots cannot be duplicated.');
            return back();
        }

        try {
            $share = $shareService->generateShareLink($bot, authUser(), []);
        } catch (ValidationException $e) {
            if ($request->wantsJson()) {
                return response()->json([
                    'status' => 'error',
                    'message' => collect($e->errors())->flatten()->first() ?: 'Failed to create duplicate link.',
                ], 422);
            }

            toastr()->error(collect($e->errors())->flatten()->first() ?: 'Failed to create duplicate link.');
            return back();
        } catch (\Throwable $e) {
            if ($request->wantsJson()) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Failed to create duplicate link: ' . $e->getMessage(),
                ], 500);
            }

            toastr()->error('Failed to create duplicate link: ' . $e->getMessage());
            return back();
        }

        if ($request->wantsJson()) {
            return response()->json([
                'status' => 'success',
                'message' => 'Bot duplicated.',
                'redirect' => route('copy-trade.show', ['shareCode' => $share->share_code]),
            ]);
        }

        return redirect()->route('copy-trade.show', ['shareCode' => $share->share_code]);
    }

    public function rotateWebhookToken(Request $request, Bot $bot, BotWebhookTokenService $tokenService)
    {
        if ($restrictedEmail = env('BOT_SHOW_ONLY_EMAIL')) {
            $user = authUser();
            if (!$user || $user->email !== $restrictedEmail) {
                abort(404);
            }
        }

        if ($redirect = $this->subscriptionRedirect()) {
            return $redirect;
        }

        $this->authorizeUserBot($bot);

        $tokenService->rotate($bot);

        if ($request->wantsJson()) {
            return response()->json([
                'status' => 'success',
                'message' => 'Webhook token rotated. Update TradingView alerts with the new webhook URL.',
            ]);
        }

        toastr()->success('Webhook token rotated. Update TradingView alerts with the new webhook URL.');

        return redirect()->route('user.bots.show', $bot);
    }

    protected function validatedBotData(Request $request, ?Bot $bot = null): array
    {
        $data = $request->validate([
            'exchange_api_key_id' => ['required', 'integer', 'exists:exchange_api_keys,id'],
            'symbol' => ['required', 'string', 'max:30'],
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:1000'],
            'bot_type' => ['required', 'in:oneway,reversal'],
            'investment_type' => ['required', 'in:Fixed,Compounding'],
            'compounding_percentage' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'investment_value' => ['required', 'numeric', 'min:1'],
            'order_size' => ['required', 'numeric', 'min:0.01'],
            'leverage' => ['required', 'integer', 'min:1', 'max:125'],
            'margin_mode' => ['nullable', 'string', 'in:isolated,cross'],
        ]);

        if ($bot) {
            foreach ([
                'scale_in_enabled',
                'scale_in_mode',
                'scale_in_value',
                'max_scale_ins',
                'max_position_margin',
                'scale_in_min_distance_percent',
                'scale_in_cooldown_minutes',
            ] as $field) {
                $data[$field] = $bot->{$field};
            }
        }

        return $data;
    }

    protected function authorizeUserBot(Bot $bot): void
    {
        abort_unless((int) $bot->user_id === (int) authUser()->id, 404);
    }

    protected function resolveLogFilter(string $logFilter): string
    {
        $normalizedFilter = strtolower(trim($logFilter));

        return in_array($normalizedFilter, ['all', 'trade', 'alert', 'status'], true)
            ? $normalizedFilter
            : 'all';
    }

    protected function subscriptionRedirect()
    {
        $user = authUser();

        if ($user->isSubscribed() && $user->subscription->isActive()) {
            return null;
        }

        toastr()->error('An active subscription is required to use trading bots.');

        return redirect()->route('pricing');
    }

    protected function hasCreatableExchangeAccount($accounts, ExchangeSettingsService $exchangeSettingsService): bool
    {
        return $accounts->contains(function (ExchangeApiKey $account) use ($exchangeSettingsService) {
            $mode = $account->is_live
                ? ExchangeSettingsService::MODE_LIVE
                : ExchangeSettingsService::MODE_TESTNET;

            return $exchangeSettingsService->canCreateInMode($account, $mode);
        });
    }

    protected function hasCreatableExchangePlatform($user, ExchangeSettingsService $exchangeSettingsService): bool
    {
        $planAccess = app(BotPlanAccessService::class);

        return Exchange::query()
            ->selectable()
            ->where('is_visible', true)
            ->get()
            ->contains(function (Exchange $exchange) use ($exchangeSettingsService, $user, $planAccess) {
                if (!$planAccess->allowsExchangeForUser($user, (int) $exchange->id)) {
                    return false;
                }

                if (!$exchangeSettingsService->isExchangeAccessibleToUser($exchange, $user)) {
                    return false;
                }

                return !empty($exchangeSettingsService->availableCreationModesForExchange($exchange));
            });
    }

    protected function filterAccessibleAccounts($accounts, $user, ExchangeSettingsService $exchangeSettingsService)
    {
        $planAccess = app(BotPlanAccessService::class);

        return $accounts
            ->filter(function (ExchangeApiKey $account) use ($user, $exchangeSettingsService, $planAccess) {
                return $account->exchange
                    && $planAccess->allowsExchangeForUser($user, (int) $account->exchange_id)
                    && $exchangeSettingsService->isExchangeAccessibleToUser($account->exchange, $user);
            })
            ->values();
    }

    protected function abortIfBotAccessRestricted(): void
    {
        $user = authUser();

        if ($restrictedEmail = env('BOT_SHOW_ONLY_EMAIL')) {
            if (!$user || strcasecmp((string) $user->email, (string) $restrictedEmail) !== 0) {
                abort(404);
            }
        }

        $settings = app(BotSettingsService::class);
        if (!$settings->bool('testing_user_allowlist_enabled')) {
            return;
        }

        $allowedIds = $settings->testingUserAllowlistIds();

        if (!$user || !in_array((int) $user->id, $allowedIds, true)) {
            abort(404);
        }
    }

    protected function readPersistedBotFilters(Request $request, $user): array
    {
        $rawFilters = $request->cookie($this->botFiltersCookieName($user));

        if (!is_string($rawFilters) || trim($rawFilters) === '') {
            return [];
        }

        $decoded = json_decode($rawFilters, true);

        return is_array($decoded) ? $decoded : [];
    }

    protected function botFiltersCookieName($user): string
    {
        return self::BOT_FILTERS_COOKIE_PREFIX . '_' . (int) $user->id;
    }
}
