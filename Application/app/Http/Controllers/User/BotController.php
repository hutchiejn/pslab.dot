<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\Bot;
use App\Models\BotExecutionTarget;
use App\Models\BotScheduledAction;
use App\Models\Exchange;
use App\Models\ExchangeApiKey;
use App\Services\Exchanges\ExchangeSettingsService;
use App\Services\TradingBots\BotCreationService;
use App\Services\TradingBots\BotTermsAcceptance;
use App\Services\TradingBots\BotExecutionRestrictionsService;
use App\Services\TradingBots\BotExecutionTargetService;
use App\Services\TradingBots\BotExecutionTargetMembershipService;
use App\Services\TradingBots\BotActivationService;
use App\Services\TradingBots\BotActivityDetailService;
use App\Services\TradingBots\BotActivityLogService;
use App\Services\TradingBots\BotDemoVisibilityService;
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
use App\Services\TradingBots\BotDetailPositionPnlService;
use App\Services\TradingBots\BotPositionProtectionViewService;
use App\Services\TradingBots\BotPositionOverviewCountService;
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
use App\Services\TradingBots\SymbolStatusService;
use App\Services\Telegram\TelegramPairingService;
use App\Services\UserTimezoneService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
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

        $this->middleware(function ($request, $next) {
            abort_unless(app(BotSettingsService::class)->allowsExecutionSettingsFor($request->route('bot')), 404);

            return $next($request);
        })->only(['updateEntryDirection', 'updateExecutionEndDate', 'updateEntryExecutionLimit', 'updateExecutionRules']);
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
        $disabledSymbolExchangesByBot = app(SymbolStatusService::class)->disabledExchangesForBots($bots->getCollection());
        $showTelegramSetupPrompt = $telegramPairingService->shouldPromptConnection($user);
        $exchangeSettingsService = $exchangeSettingsService ?? app(ExchangeSettingsService::class);
        // Read-only notices for any configured exchange on a listed bot,
        // including secondary targets. A legacy bot has no target records.
        $exchangeRetirementNotices = $bots->getCollection()
            ->flatMap(function (Bot $bot) {
                if ($bot->executionTargets->isNotEmpty()) {
                    return $bot->executionTargets
                        ->map(fn ($target) => $target->exchangeApiKey?->exchange)
                        ->filter();
                }

                return collect([$bot->exchangeApiKey?->exchange])->filter();
            })
            ->unique('id')
            ->map(function ($exchange) use ($exchangeSettingsService) {
                $context = $exchangeSettingsService->retirementContext($exchange);
                if (($context['state'] ?? ExchangeSettingsService::RETIREMENT_STATE_ACTIVE) === ExchangeSettingsService::RETIREMENT_STATE_ACTIVE) {
                    return null;
                }

                return [
                    'exchange_name' => $exchange->name,
                    'state' => $context['state'],
                    'deadline_at' => $context['deadline_at'],
                    'countdown_days' => $context['countdown_days'],
                ];
            })
            ->filter()
            ->values();

        $pauseRequestIds = $bots->getCollection()
            ->filter(fn (Bot $bot) => (bool) $bot->status)
            ->mapWithKeys(fn (Bot $bot) => [(int) $bot->id => (string) Str::uuid()])
            ->all();

        $viewData = compact(
            'bots',
            'user',
            'botSymbolMetadata',
            'disabledSymbolExchangesByBot',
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
            'exchangeRetirementNotices',
            'pauseRequestIds'
        );

        $viewData['botListRoutingSummary'] = $botListService->routingSummaryForUser($user, [
            'status' => $botStatusFilter, 'market' => $botMarketFilter,
            'position' => $botPositionFilter, 'exchange' => $botExchangeFilter,
            'mode' => $botModeFilter, 'type' => $botTypeFilter,
        ]);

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
        $minParentMargin = $settings->float('min_parent_margin');
        $planAccess = app(BotPlanAccessService::class);
        $planMaxFixedInvestment = $planAccess->marginLimitForUser($user);
        $maxExchangeTargets = $planAccess->maxExchangeTargetsForUser($user);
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
            'minParentMargin',
            'botTypeOptions',
            'user',
            'planMaxFixedInvestment',
            'adminMaxFixedInvestment',
            'effectiveMaxFixedInvestment',
            'maxExchangeTargets',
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

        $termsAcceptance = BotTermsAcceptance::capture($request);
        $data = $this->validatedBotData($request);
        $bot = $botCreationService->createForUser(authUser(), $data, $termsAcceptance);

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

        $bot->load('exchangeApiKey.exchange', 'executionTargets.exchangeApiKey.exchange', 'activePosition');
        $visibility = app(BotDemoVisibilityService::class);
        $demoCutoff = $visibility->cutoff(authUser());
        abort_unless($visibility->allowsBot($bot, $demoCutoff), 404);
        $disabledSymbolExchanges = app(SymbolStatusService::class)->disabledExchangesForBots(collect([$bot]))[$bot->id];
        $positionOverview = app(BotPositionOverviewCountService::class);
        // Global badges and server-side filtered pagination deliberately have different scopes.
        $requestedPositionView = request()->query('position_view', 'open');
        $positionView = is_string($requestedPositionView) ? $requestedPositionView : 'open';
        if (!in_array($positionView, ['open', 'pending', 'history'], true)) {
            $positionView = 'open';
        }
        $requestedPositionExchange = request()->query('position_exchange', 'all');
        $positionExchange = is_string($requestedPositionExchange) ? $requestedPositionExchange : 'all';
        // Only this bot's saved execution targets may be selected. Never trust arbitrary target IDs.
        $allowedPositionTargets = $bot->executionTargets->pluck('id')->map(fn ($id) => (string) $id)->all();
        $targetId = in_array($positionExchange, $allowedPositionTargets, true)
            ? (int) $positionExchange
            : null;
        if ($targetId === null) {
            $positionExchange = 'all';
        }
        $positionCounts = $positionOverview->forBot($bot, $targetId, $demoCutoff);
        $positions = $positionOverview->forBotView($bot, $positionView, $targetId, $demoCutoff)
            ->with('executionTarget.exchangeApiKey.exchange', 'executionExchangeApiKey.exchange')
            ->latest()
            ->paginate(20, ['*'], 'positions_page')
            ->withQueryString();
        // Existing page links/bookmarks can point beyond the filtered result set.
        if ($positions->currentPage() > $positions->lastPage()) {
            return redirect()->to(request()->fullUrlWithQuery(['positions_page' => 1]));
        }
        // Positions tabs/exchange/pagination use this small HTML fragment instead of
        // re-rendering all charts, performance reports and exchange snapshots.
        // Authorization and target allowlisting above apply identically to both paths.
        if (request()->header('X-PSLab-Positions') === 'fragment') {
            $positionProtection = app(BotPositionProtectionViewService::class)
                ->forPositions($bot, $positions->items());
            $positionUnrealizedPnl = []; // Refreshed by the existing read-only snapshot client.
            $isSpotBot = \App\Services\TradingBots\BotMarketTypeResolver::isSpotBot($bot);
            $executionTargets = $bot->executionTargets
                ->sortBy(fn ($target) => (int) $target->exchange_api_key_id === (int) $bot->exchange_api_key_id ? 0 : 1)
                ->values();
            $botTimezoneService = app(UserTimezoneService::class);
            $formatBotDate = fn ($date) => $botTimezoneService->formatDateForUser($date, authUser()) ?? '--';

            return response()->view('user.bots.partials.position-explorer', compact(
                'bot', 'positions', 'positionCounts', 'positionView', 'positionExchange',
                'positionProtection', 'positionUnrealizedPnl', 'isSpotBot',
                'executionTargets', 'formatBotDate'
            ))->header('Cache-Control', 'no-store, private')
                ->header('Vary', 'X-PSLab-Positions');
        }
        $bot->loadCount('activeCopiers');
        $bot->load(['shares' => fn ($q) => $q->withCount('activeCopiers')]);
        $childCopyExecutionSummary = $bot->is_child_bot
            ? (app(\App\Services\TradingBots\BotCopyExecutionCoverageService::class)
                ->latestForBotIds([(int) $bot->id])[(int) $bot->id] ?? null)
            : null;
        $recentActivityLogs = app(BotActivityLogService::class)->recentForBot($bot, cutoff: $demoCutoff);
        app(BotActivityDetailService::class)->hydrate($recentActivityLogs);
        // Render protection from position-specific snapshots (or current bot settings
        // for open positions only); don't make exchange calls for these indicators.
        $positionProtection = app(BotPositionProtectionViewService::class)
            ->forPositions($bot, $positions->items());
        // One read-only P&L pipeline for single- and multi-target bots.
        // A bounded inventory prevents unbounded API reads. When open positions exceed
        // the bound, the projection explicitly withholds an incomplete overall total.
        $totalMonitorOpenPositions = $bot->positions()->whereNull('price_exit')->whereNull('close_source')->count();
        $monitorPositions = $bot->positions()->with('executionTarget.exchangeApiKey.exchange')
            ->whereNull('price_exit')->whereNull('close_source')->latest('id')->limit(50)->get();
        $positionUnrealizedPnl = app(BotDetailPositionPnlService::class)->forPositions($bot, $monitorPositions);
        $botDetailSnapshot = $detailSnapshotService->forBot($bot, positionsPnl: $positionUnrealizedPnl, cutoff: $demoCutoff);
        $botLivePnlMonitor = app(\App\Services\TradingBots\BotDetailLivePnlMonitorService::class)
            ->project($bot, $monitorPositions, $positionUnrealizedPnl, $totalMonitorOpenPositions);
        // A bounded, read-only preview of each exchange's tracked open position.
        // Never obtain a user-entered "reference price" or submit new orders for previews.
        // Exchange names, sides, entries and quantities remain position/target-specific.
        $slTpPreviewPositions = $monitorPositions->values();
        $closedPnlHistory = $closedPnlHistoryService->historyData($bot, cutoff: $demoCutoff);
        $initialMarginChart = $initialMarginHistoryService->chartData($bot, cutoff: $demoCutoff);
        $compoundingMarginChart = $compoundingMarginHistoryService->chartData($bot, cutoff: $demoCutoff);
        $manualInitialMargin = $initialMarginHistoryService->currentAmount($bot);
        $currentPositionMargin = $bot->activePosition && $bot->usesIsolatedMargin()
            ? $initialMarginHistoryService->currentPositionAmount($bot, $bot->activePosition)
            : null;
        $leverageChart = $leverageHistoryService->chartData($bot, cutoff: $demoCutoff);
        $botPerformanceBreakdown = $botPerformanceBreakdownService->metricsData($bot, $demoCutoff);
        $botTargetOverview = app(\App\Services\TradingBots\BotDetailTargetOverviewService::class)->forBot($bot, $demoCutoff);
        $botExchangeAnalytics = $bot->executionTargets->count() > 1
            ? app(\App\Services\TradingBots\BotDetailExchangeAnalyticsService::class)
                ->forBot($bot, $botTargetOverview, $botPerformanceBreakdown, $demoCutoff)
            : [];
        $botSymbolInfo = $symbolService->metadataForBot($bot);
        $canClosePosition = (bool) $bot->activePosition;
        $pauseWillClosePosition = (bool) ($bot->isActive() && $bot->activePosition);
        $tradingDays = $tradingDaysService->totalDays($bot);
        $botSettingsService = $botSettingsService ?? app(BotSettingsService::class);
        $manualTestPayloadsEnabled = $botSettingsService->bool('manual_test_payloads_enabled');
        $executionSettingsEditable = $botSettingsService->allowsExecutionSettingsFor($bot);
        $exchangeSettingsService = $exchangeSettingsService ?? app(ExchangeSettingsService::class);
        $executionAccounts = $bot->executionTargets->isEmpty()
            ? collect([$bot->exchangeApiKey])
            : $bot->executionTargets->where('enabled', true)->pluck('exchangeApiKey');
        $canExecuteOnAccount = $executionAccounts->contains(fn ($account) => $account
            && $exchangeSettingsService->canExecuteInMode($account, $account->is_live
                ? ExchangeSettingsService::MODE_LIVE
                : ExchangeSettingsService::MODE_TESTNET));
        $executionCutoffRestriction = $bot->executionCutoffRestriction();
        $entryExecutionUsage = $bot->entryExecutionUsage();
        $entryExecutionLimitRestriction = $bot->entryExecutionLimitRestriction(usage: $entryExecutionUsage);
        $canOpenPosition = !$bot->is_child_bot
            && $bot->isActive()
            && !$bot->activePosition
            && !$bot->isAwaitingFlat()
            && !app(BotMarginModeService::class)->requiresReview($bot)
            && $canExecuteOnAccount
            && $executionCutoffRestriction === null
            && $entryExecutionLimitRestriction === null;
        $scaleInBaseEligible = !$bot->is_child_bot
            && $bot->isActive()
            && $canClosePosition
            && !$bot->isAwaitingFlat()
            && (!\App\Services\TradingBots\BotMarketTypeResolver::isSpotBot($bot)
                || strtolower((string) $bot->activePosition?->type) === 'long')
            && !app(BotMarginModeService::class)->requiresReview($bot)
            && $canExecuteOnAccount
            && $executionCutoffRestriction === null
            && $entryExecutionLimitRestriction === null;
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
        $scheduledActionHistory = $scheduledActionService->historyForBot($bot, cutoff: $demoCutoff);
        $scheduledAccountEligibility = app(\App\Services\TradingBots\BotScheduledActionEligibilityService::class)->forBot($bot);
        $canScheduleActions = !$bot->is_child_bot
            && (bool) $bot->exchangeApiKey
            && ($scheduledAccountEligibility['can_open'] || $scheduledAccountEligibility['close_target_ids'] !== [] || $scheduledAccountEligibility['legacy_close_position_id'] !== null
                || $bot->positions()->whereNull('price_exit')->whereNull('close_source')->exists());
        $scheduledActionTimezone = app(UserTimezoneService::class)->resolveForUser(authUser());
        $openRequestId = (string) Str::uuid();
        $closeRequestId = (string) Str::uuid();
        $scaleInRequestId = (string) Str::uuid();
        $pauseRequestId = $bot->status ? (string) Str::uuid() : null;
        if ($bot->is_child_bot) {
            $bot->load('parentBot:id,name,is_public,public_title');
        }

        $copierPreferences = $bot->is_child_bot
            ? \App\Models\BotCopier::query()->with('parentBot')
                ->where('child_bot_id', $bot->id)
                ->whereIn('status', ['active', 'paused', 'inactive'])
                ->latest('id')->first()
            : null;
        $parentCoinOptions = $copierPreferences?->parentBot
            ? app(\App\Services\TradingBots\BotCoinSelectionService::class)->parentSymbols($copierPreferences->parentBot)
            : [];

        $additionalExecutionAccounts = !$bot->is_child_bot
            ? app(BotExecutionTargetMembershipService::class)->availableAccounts(authUser(), $bot)
            : collect();
        $maxExecutionAccounts = app(BotPlanAccessService::class)->maxExchangeTargetsForUser(authUser());
        $minParentMargin = app(BotSettingsService::class)->float('min_parent_margin');

        return view('user.bots.show', compact(
            'bot',
            'disabledSymbolExchanges',
            'recentActivityLogs',
            'childCopyExecutionSummary',
            'copierPreferences',
            'parentCoinOptions',
            'positions',
            'positionCounts',
            'positionView',
            'positionExchange',
            'positionProtection',
            'botDetailSnapshot',
            'positionUnrealizedPnl',
            'botLivePnlMonitor',
            'slTpPreviewPositions',
            'totalMonitorOpenPositions',
            'closedPnlHistory',
            'initialMarginChart',
            'compoundingMarginChart',
            'manualInitialMargin',
            'currentPositionMargin',
            'leverageChart',
            'botPerformanceBreakdown',
            'botTargetOverview',
            'additionalExecutionAccounts',
            'maxExecutionAccounts',
            'minParentMargin',
            'botExchangeAnalytics',
            'botSymbolInfo',
            'canOpenPosition',
            'executionSettingsEditable',
            'executionCutoffRestriction',
            'entryExecutionUsage',
            'entryExecutionLimitRestriction',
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
            'scheduledAccountEligibility',
            'scheduledActionTimezone',
            'openRequestId',
            'closeRequestId',
            'scaleInRequestId',
            'pauseRequestId'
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

        $visibility = app(BotDemoVisibilityService::class);
        $demoCutoff = $visibility->cutoff(authUser());
        abort_unless($visibility->allowsBot($bot, $demoCutoff), 404);
        $activityLogs = app(BotActivityLogService::class)->paginateForBot($bot, $logFilter, 20, 'activity_page', $demoCutoff);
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

        $visibility = app(BotDemoVisibilityService::class);
        $demoCutoff = $visibility->cutoff($user);
        abort_unless($visibility->allowsBot($bot, $demoCutoff), 404);
        $openPositions = $bot->positions()
            ->with('executionTarget.exchangeApiKey')
            ->whereNull('price_exit')
            ->whereNull('close_source')
            ->latest('id')
            ->limit(50)
            ->get();
        $positionsPnl = app(BotDetailPositionPnlService::class)->forPositions($bot, $openPositions);
        $snapshot = $detailSnapshotService->forBot($bot, positionsPnl: $positionsPnl, cutoff: $demoCutoff);
        $snapshot['positions_pnl'] = $positionsPnl;
        $bot->loadMissing('exchangeApiKey.exchange', 'executionTargets.exchangeApiKey.exchange');
        $totalMonitorOpenPositions = $bot->positions()->whereNull('price_exit')->whereNull('close_source')->count();
        $snapshot['live_pnl_monitor'] = app(\App\Services\TradingBots\BotDetailLivePnlMonitorService::class)
            ->project($bot, $openPositions, $snapshot['positions_pnl'], $totalMonitorOpenPositions);

        return response()->json([
            'success' => true,
            'data' => $snapshot,
        ])->header('Cache-Control', 'no-store, private');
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
        $bot->loadMissing('executionTargets.exchangeApiKey.exchange');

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
        $minParentMargin = $settings->float('min_parent_margin');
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
            'minParentMargin',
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

    public function updateCopySymbolFilter(Request $request, Bot $bot, \App\Services\TradingBots\BotCoinSelectionService $coinSelection)
    {
        $this->authorizeUserBot($bot);
        abort_unless($bot->is_child_bot, 404);

        $data = $request->validate([
            'symbol_filter' => ['nullable', 'array', 'max:100'],
            'symbol_filter.*' => ['required', 'string', 'max:30', 'distinct'],
        ]);
        $copier = \App\Models\BotCopier::query()->with('parentBot')
            ->where('child_bot_id', $bot->id)
            ->whereIn('status', ['active', 'paused', 'inactive'])
            ->latest('id')->firstOrFail();
        abort_unless($copier->parentBot, 404);

        $selected = $coinSelection->validateCopierSelection($copier->parentBot, $data['symbol_filter'] ?? []);
        $copier->update(['symbol_filter' => $selected ?: null]);

        toastr()->success('Copier coin preferences updated. Existing position closes are unaffected.');
        return back();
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
            'stop_loss_type' => ['nullable', 'string', 'in:percentage,roi_percentage,fixed_usdt,target_price'],
            'stop_loss_value' => ['nullable', 'numeric', 'min:0'],
            'take_profit_type' => ['nullable', 'string', 'in:percentage,roi_percentage,fixed_usdt,target_price'],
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

        $data = $request->validate([
            'pause_request_id' => ['required', 'uuid'],
        ]);

        $result = $pauseService->pause(
            $bot,
            'manual-ui:pause:' . $data['pause_request_id']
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
            'target_scope' => ['nullable', 'in:all,selected'],
            'target_ids' => ['nullable', 'array'],
            'target_ids.*' => ['required', 'integer', 'min:1'],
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

        $data = $request->validate([
            'close_request_id' => ['required', 'uuid'],
        ]);

        $result = $executionService->executeManualClose(
            $bot,
            true,
            'manual-ui:close:' . $data['close_request_id']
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

    public function addExecutionTarget(
        Request $request,
        Bot $bot,
        BotExecutionTargetMembershipService $memberships
    ) {
        if ($redirect = $this->subscriptionRedirect()) {
            return $redirect;
        }

        $this->authorizeUserBot($bot);
        abort_if($bot->is_child_bot, 404);
        $data = $request->validate([
            'exchange_api_key_id' => ['required', 'integer', 'min:1'],
            'investment_type' => ['required', 'in:Fixed,Compounding'],
            'investment_value' => ['required', 'numeric', 'gt:0'],
            'leverage' => ['required', 'integer', 'between:1,125'],
            'compounding_percentage' => ['nullable', 'numeric', 'between:0,100'],
        ]);
        $memberships->add(authUser(), $bot, (int) $data['exchange_api_key_id'], $data);

        toastr()->success('Exchange account added with execution OFF. Review it and turn execution on when ready.');
        return redirect()->to(route('user.bots.show', $bot) . '#botOverviewHeading');
    }

    public function updateExecutionTarget(
        Request $request,
        Bot $bot,
        BotExecutionTarget $target,
        BotExecutionTargetService $executionTargets
    ) {
        if ($redirect = $this->subscriptionRedirect()) {
            return $redirect;
        }

        $this->authorizeUserBot($bot);
        abort_unless((int) $target->bot_id === (int) $bot->id && !$bot->is_child_bot, 404);
        $request->validate(['enabled' => ['required', 'boolean']]);
        $enabled = $request->boolean('enabled');

        try {
            $executionTargets->setEnabled($bot, $target, $enabled);
            toastr()->success($enabled ? 'Exchange execution turned on.' : 'Exchange execution turned off.');
        } catch (ValidationException $exception) {
            toastr()->error(e(Str::squish(collect($exception->errors())->flatten()->first() ?: 'Unable to change exchange execution.')));
        }

        return redirect()->to(route('user.bots.show', $bot) . '#bot-overview-panel-target-' . $target->id);
    }

    public function updateExecutionRules(Request $request, Bot $bot, BotExecutionRestrictionsService $restrictions)
    {
        if ($redirect = $this->subscriptionRedirect()) {
            return $redirect;
        }

        $this->authorizeUserBot($bot);
        $restrictions->update($bot, $request->validate($restrictions->rules($bot)));

        toastr()->success('Execution rules saved. Existing positions can still close.');

        return redirect()->to(route('user.bots.show', $bot) . '#bot-execution-rules');
    }

    public function updateEntryDirection(Request $request, Bot $bot, BotExecutionRestrictionsService $restrictions)
    {
        if ($redirect = $this->subscriptionRedirect()) {
            return $redirect;
        }

        $this->authorizeUserBot($bot);
        abort_unless($restrictions->canSetEntryDirection($bot), 404);

        $restrictions->update($bot, $request->validate(Arr::only($restrictions->rules($bot), 'entry_direction')));

        toastr()->success('Entry direction updated.');

        return redirect()->to(route('user.bots.show', $bot) . '#bot-entry-direction');
    }

    public function updateExecutionEndDate(Request $request, Bot $bot, BotExecutionRestrictionsService $restrictions)
    {
        if ($redirect = $this->subscriptionRedirect()) {
            return $redirect;
        }

        $this->authorizeUserBot($bot);
        $data = $request->validate(Arr::only($restrictions->rules($bot), 'execution_end_date'));
        $restrictions->update($bot, $data);

        toastr()->success($data['execution_end_date'] === null ? 'Execution cutoff cleared.' : 'Execution end date saved.');

        return redirect()->to(route('user.bots.show', $bot) . '#bot-execution-end-date');
    }

    public function updateEntryExecutionLimit(Request $request, Bot $bot, BotExecutionRestrictionsService $restrictions)
    {
        if ($redirect = $this->subscriptionRedirect()) {
            return $redirect;
        }

        $this->authorizeUserBot($bot);
        $data = $request->validate(Arr::only($restrictions->rules($bot), 'entry_execution_limit'));
        $restrictions->update($bot, $data);

        toastr()->success($data['entry_execution_limit'] === null ? 'Entry execution limit cleared.' : 'Entry execution limit saved.');

        return redirect()->to(route('user.bots.show', $bot) . '#bot-entry-execution-limit');
    }

    public function openPosition(Request $request, Bot $bot, BotOrderExecutionService $executionService)
    {
        if ($redirect = $this->subscriptionRedirect()) {
            return $redirect;
        }

        $this->authorizeUserBot($bot);

        $data = $request->validate([
            'position_type' => ['required', 'in:long,short'],
            'open_request_id' => ['required', 'uuid'],
        ]);

        $result = $executionService->executeManualOpen(
            $bot,
            $data['position_type'],
            \App\Models\BotHistory::SOURCE_MANUAL,
            null,
            'manual-ui:open:' . $data['open_request_id']
        );

        $message = e(Str::squish($result['message']));

        if ($request->wantsJson()) {
            return response()->json([
                'status' => $result['status'],
                'message' => $message,
            ]);
        }

        if ($result['status'] === 'success') {
            toastr()->success($message);
        } elseif ($result['status'] === 'ignored') {
            toastr()->info($message);
        } else {
            toastr()->error($message);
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
            'additional_exchange_api_key_ids' => ['nullable', 'array'],
            'additional_exchange_api_key_ids.*' => ['integer', 'distinct', 'exists:exchange_api_keys,id'],
            'symbol' => ['required', 'string', 'max:30'],
            'trade_symbol_allowlist' => ['nullable', 'array', 'max:100'],
            'trade_symbol_allowlist.*' => ['required', 'string', 'max:30', 'distinct'],
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:1000'],
            'bot_type' => ['required', 'in:oneway,reversal'],
            'investment_type' => ['nullable', 'in:Fixed,Compounding'],
            'compounding_percentage' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'investment_value' => ['nullable', 'numeric', 'min:0.01'],
            'order_size' => ['nullable', 'numeric', 'min:0.01'],
            'leverage' => ['nullable', 'integer', 'min:1', 'max:125'],
            'margin_mode' => ['nullable', 'string', 'in:isolated,cross'],
            'execution_target_configs' => ['nullable', 'array'],
            'execution_target_configs.*' => ['required', 'array'],
            'execution_target_configs.*.investment_type' => ['required', 'in:Fixed,Compounding'],
            'execution_target_configs.*.compounding_percentage' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'execution_target_configs.*.investment_value' => ['required', 'numeric', 'min:0.01'],
            'execution_target_configs.*.leverage' => ['required', 'integer', 'min:1', 'max:125'],
        ]);

        $data['exchange_api_key_ids'] = array_merge(
            [(int) $data['exchange_api_key_id']],
            array_map('intval', $data['additional_exchange_api_key_ids'] ?? [])
        );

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
