<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Methods\ReCaptchaValidation;
use App\Models\Contact;
use App\Models\Bot;
use App\Models\Faq;
use App\Models\Feature;
use App\Models\Page;
use App\Models\Plan;
use App\Models\Script;
use App\Services\PlanDisplayService;
use App\Services\ToolAuthenticationService;
use App\Services\TradingviewToolDomainService;
use App\Services\Trading\DTOs\AnalysisConfig;
use App\Services\Trading\DTOs\TradeDataCollection;
use App\Services\Trading\Exceptions\InvalidFileFormatException;
use App\Services\Trading\Exceptions\MissingColumnsException;
use App\Services\Trading\ExcelFileParserService;
use App\Services\Trading\PerformanceMetricsCalculatorService;
use App\Services\Trading\ScriptUploadFileResolver;
use App\Services\Trading\StrategyPerformanceTableService;
use App\Services\Trading\TradingAnalyzerErrorMessageService;
use App\Services\TradingBots\MarketplaceAvailabilityService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Validator;

class GlobalController extends Controller
{
    public function __construct(
        protected TradingAnalyzerErrorMessageService $tradingAnalyzerErrorMessageService,
        protected StrategyPerformanceTableService $strategyPerformanceTableService,
        protected ScriptUploadFileResolver $scriptUploadFileResolver
    ) {
    }

    public function home(Request $request)
    {
        $toolDomainService = app(TradingviewToolDomainService::class);

        if ($toolDomainService->shouldUseToolOnlyShell($request)) {
            return $this->tradingviewAnalyzer($request);
        }

        return app()->call([app(LandingController::class), 'index']);
    }

    public function features()
    {
        $features = Feature::where('lang', getLang())->get();
        return view('features', ['features' => $features]);
    }

    public function legacyHome(Request $request)
    {
        return redirect()->route('home', $request->query(), 301);
    }

    public function page($slug)
    {
        $page = Page::where([['slug', $slug], ['lang', getLang()]])->first();
        if ($page) {
            $page->increment('views');
            return view('page', ['page' => $page]);
        } else {
            abort(404);
        }
    }

    public function pricing(PlanDisplayService $planDisplayService)
    {
        $dailyPlans = Plan::visible()->daily()->get();
        $monthlyPlans = Plan::visible()->monthly()->get();
        $yearlyPlans = Plan::visible()->yearly()->get();
        $planSavings = $planDisplayService->getYearlySavings($monthlyPlans, $yearlyPlans);

        return view('pricing', [
            'dailyPlans' => $dailyPlans,
            'monthlyPlans' => $monthlyPlans,
            'yearlyPlans' => $yearlyPlans,
            'planSavings' => $planSavings,
        ]);
    }

    public function tools()
    {
        $tradingviewTesterUrl = app(\App\Services\TradingviewToolDomainService::class)->getPublicTesterUrl();

        return view('tools', compact('tradingviewTesterUrl'));
    }

    public function strategyAnalyzer(
        Request $request,
        MarketplaceAvailabilityService $marketplaceAvailability
    )
    {
        $marketplaceBots = $marketplaceAvailability->isEnabledByAdmin()
            ? $marketplaceAvailability->eligibleBotsForRequest($request)
                ->orderByRaw('COALESCE(public_title, name)')
                ->get(['id', 'name', 'public_title', 'public_slug', 'symbol', 'bot_type'])
            : collect();

        $tradingviewTesterUrl = app(\App\Services\TradingviewToolDomainService::class)->getPublicTesterUrl();

        return view('tools.strategy-analyzer', compact('marketplaceBots', 'tradingviewTesterUrl'));
    }

    public function strategyPerformanceTable()
    {
        // Check if this tool should be restricted to specific emails
        if (!canAccessStrategyPerformanceTable()) {
            abort(404);
        }

        $strategies = Bot::publicMarketplace()
            ->orderByRaw('COALESCE(public_title, name)')
            ->get([
                'id',
                'name',
                'public_title',
                'public_slug',
                'public_access_plan_ids',
                'symbol',
                'bot_type',
                'order_size',
                'leverage',
            ]);

        $plans = Plan::visible()
            ->orderBy('interval')
            ->orderBy('price')
            ->get(['id', 'name', 'interval', 'price']);

        $allPlanIds = $plans->pluck('id')
            ->map(fn($id) => (int) $id)
            ->values()
            ->all();

        $strategyPlanIds = $strategies->mapWithKeys(function (Bot $bot) use ($allPlanIds) {
            $planIds = $bot->getPublicAccessPlanIds();

            return [(int) $bot->id => empty($planIds) ? $allPlanIds : $planIds];
        })->all();

        return view('tools.strategy-performance-table', compact('strategies', 'plans', 'strategyPlanIds'));
    }

    public function strategyPerformanceTableCalculate(Request $request)
    {
        // Check if this tool should be restricted to specific emails
        if (!canAccessStrategyPerformanceTable()) {
            abort(404);
        }

        $validator = Validator::make($request->all(), [
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'selected_plan_id' => ['nullable', 'integer'],
            'global_order_size' => ['nullable', 'numeric', 'min:0.01'],
            'strategies' => ['required', 'array', 'min:1'],
            'strategies.*.id' => ['required', 'integer'],
            'strategies.*.order_size' => ['required', 'numeric', 'min:0.01'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Please review the highlighted filters and try again.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $from = $request->filled('from')
            ? CarbonImmutable::parse($request->input('from'))->startOfDay()
            : null;
        $to = $request->filled('to')
            ? CarbonImmutable::parse($request->input('to'))->endOfDay()
            : null;
        $normalizedOrderSize = $request->filled('global_order_size')
            ? (float) $request->input('global_order_size')
            : null;

        if ($from && $to && $from->gt($to)) {
            return response()->json([
                'success' => false,
                'message' => 'The From date must be earlier than or equal to the To date.',
            ], 422);
        }

        $requestedStrategies = collect($request->input('strategies', []));
        $selectedPlanId = (int) $request->input('selected_plan_id', 0);
        $strategyIds = $requestedStrategies
            ->pluck('id')
            ->map(fn($id) => (int) $id)
            ->unique()
            ->values();

        $strategies = Bot::publicMarketplace()
            ->whereIn('id', $strategyIds)
            ->get([
                'id',
                'name',
                'public_title',
                'public_slug',
                'public_access_plan_ids',
                'symbol',
                'bot_type',
                'order_size',
                'leverage',
            ])
            ->keyBy('id');

        $plans = Plan::visible()
            ->orderBy('interval')
            ->orderBy('price')
            ->get(['id', 'name', 'interval', 'price']);
        $allPlanIds = $plans->pluck('id')->map(fn($id) => (int) $id)->values()->all();
        $strategyPlanIds = $strategies->mapWithKeys(function (Bot $bot) use ($allPlanIds) {
            $planIds = $bot->getPublicAccessPlanIds();

            return [(int) $bot->id => empty($planIds) ? $allPlanIds : $planIds];
        })->all();

        if ($selectedPlanId > 0) {
            $plans = $plans->filter(fn(Plan $plan) => (int) $plan->id === $selectedPlanId)
                ->values();
        }

        $dashboardPayload = $this->strategyPerformanceTableService->buildDashboardPayload(
            $requestedStrategies->all(),
            $strategies,
            $plans->all(),
            $from,
            $to,
            $selectedPlanId > 0 ? $selectedPlanId : null,
            $normalizedOrderSize,
            $strategyPlanIds
        );

        return response()->json([
            'success' => true,
            'data' => [
                'rows' => $dashboardPayload['rows'],
                'summary' => $dashboardPayload['summary'],
                'portfolio' => $dashboardPayload['portfolio'],
                'filters' => $dashboardPayload['filters'],
            ],
        ]);
    }

    public function tradingviewAnalyzer(Request $request)
    {
        $toolDomainService = app(TradingviewToolDomainService::class);

        if ($toolDomainService->isEnabled() && !$toolDomainService->matchesCustomDomain($request)) {
            return redirect()->away($toolDomainService->getPublicTesterUrl());
        }

        $toolOnlyShell = $toolDomainService->shouldUseToolOnlyShell($request);
        $usesSharedSessionAuth = $toolDomainService->shouldUseSameOriginToolRequests($request);
        $toolAuthenticationService = app(ToolAuthenticationService::class);
        $initiallyAuthenticated = $toolAuthenticationService->isAuthenticated();
        $authenticatedIdentity = $toolAuthenticationService->authenticatedIdentity();
        $returnTo = $toolOnlyShell
            ? $toolDomainService->getCustomTesterUrl()
            : $toolDomainService->getMainTesterUrl();

        return view('tools.tradingview-analyzer', [
            'toolOnlyShell' => $toolOnlyShell,
            'usesSharedSessionAuth' => $usesSharedSessionAuth,
            'initiallyAuthenticated' => $initiallyAuthenticated,
            'authenticatedIdentity' => $authenticatedIdentity,
            'testerLayout' => $toolOnlyShell ? 'layouts.tradingview-tester' : 'layouts.front',
            'mainHomeUrl' => $toolDomainService->getMainHomeUrl(),
            'mainLoginUrl' => $toolDomainService->buildLoginUrl($returnTo),
            'mainRegisterUrl' => $toolDomainService->buildRegisterUrl($returnTo),
            'testerCurrentUrl' => $toolOnlyShell
                ? $toolDomainService->getCustomTesterUrl()
                : route('tools.tradingview-strategy-tester'),
            'toolUsageInfoUrl' => $usesSharedSessionAuth
                ? route('api.tool-usage-info', 'tradingview-analyzer', false)
                : ($toolOnlyShell
                ? $toolDomainService->buildMainDomainUrl('api/tool-usage-info/tradingview-analyzer')
                : route('api.tool-usage-info', 'tradingview-analyzer')),
            'toolAuthStatusUrl' => $usesSharedSessionAuth
                ? route('api.tool-auth-status', 'tradingview-analyzer', false)
                : ($toolOnlyShell
                ? $toolDomainService->buildMainDomainUrl('api/tool-auth-status/tradingview-analyzer')
                : route('api.tool-auth-status', 'tradingview-analyzer')),
            'uploadUrl' => $usesSharedSessionAuth
                ? route('tools.tradingview-strategy-tester.upload', [], false)
                : ($toolOnlyShell
                ? $toolDomainService->buildMainDomainUrl('tools/tradingview-strategy-tester/upload')
                : route('tools.tradingview-strategy-tester.upload')),
            'calculateUrl' => $usesSharedSessionAuth
                ? route('tools.tradingview-strategy-tester.calculate', [], false)
                : ($toolOnlyShell
                ? $toolDomainService->buildMainDomainUrl('tools/tradingview-strategy-tester/calculate')
                : route('tools.tradingview-strategy-tester.calculate')),
            'renderUrl' => $usesSharedSessionAuth
                ? route('tools.tradingview-strategy-tester.render', [], false)
                : ($toolOnlyShell
                ? $toolDomainService->buildMainDomainUrl('tools/tradingview-strategy-tester/render')
                : route('tools.tradingview-strategy-tester.render')),
        ]);
    }

    public function getToolAuthStatus(Request $request, $toolName)
    {
        $toolDomainService = app(TradingviewToolDomainService::class);
        $fingerprintHash = $request->header('X-Fingerprint');
        $toolAuthenticationService = app(ToolAuthenticationService::class);
        $userId = $toolAuthenticationService->userId();
        $isAuthenticated = $toolAuthenticationService->isAuthenticated();
        $fingerprintService = app(\App\Services\FingerprintService::class);
        $limitCheck = $toolAuthenticationService->shouldBypassUsageLimits()
            ? $toolAuthenticationService->unlimitedUsageInfo()
            : $fingerprintService->checkUsageLimit($toolName, $fingerprintHash, $userId);
        $returnTo = $toolDomainService->getCustomTesterUrl();

        return response()->json([
            'success' => true,
            'authenticated' => $isAuthenticated,
            'auth_guard' => $toolAuthenticationService->guard(),
            'auth_user' => $toolAuthenticationService->authenticatedIdentity(),
            'requires_login' => !$isAuthenticated
                && $toolDomainService->shouldRequireLoginForCustomDomain($request, $toolName),
            'usage_info' => [
                'remaining' => $limitCheck['remaining'] ?? 0,
                'limit' => $limitCheck['limit'] ?? 0,
                'used' => $limitCheck['used'] ?? 0,
                'reset_time' => now()->endOfDay()->toIso8601String(),
            ],
            'auth_urls' => [
                'login' => $toolDomainService->buildLoginUrl($returnTo),
                'register' => $toolDomainService->buildRegisterUrl($returnTo),
                'home' => $toolDomainService->getMainHomeUrl(),
            ],
        ]);
    }

    public function getToolUsageInfo(Request $request, $toolName)
    {
        $fingerprintHash = $request->header('X-Fingerprint');
        $toolAuthenticationService = app(ToolAuthenticationService::class);
        $userId = $toolAuthenticationService->userId();
        $isAuthenticated = $toolAuthenticationService->isAuthenticated();
        $toolDomainService = app(TradingviewToolDomainService::class);

        if (!$isAuthenticated && $toolDomainService->shouldRequireLoginForCustomDomain($request, $toolName)) {
            $returnTo = $toolDomainService->getCustomTesterUrl();

            return response()->json([
                'success' => false,
                'error' => 'login_required',
                'message' => 'Please sign in or create an account on the main site to use the TradingView Strategy Tester.',
                'auth_urls' => [
                    'login' => $toolDomainService->buildLoginUrl($returnTo),
                    'register' => $toolDomainService->buildRegisterUrl($returnTo),
                    'home' => $toolDomainService->getMainHomeUrl(),
                ],
            ], 401);
        }

        $fingerprintService = app(\App\Services\FingerprintService::class);

        $limitCheck = $toolAuthenticationService->shouldBypassUsageLimits()
            ? $toolAuthenticationService->unlimitedUsageInfo()
            : $fingerprintService->checkUsageLimit(
                $toolName,
                $fingerprintHash,
                $userId
            );

        return response()->json([
            'success' => true,
            'usage_info' => [
                'remaining' => $limitCheck['remaining'] ?? 0,
                'limit' => $limitCheck['limit'] ?? 0,
                'used' => $limitCheck['used'] ?? 0,
                'reset_time' => now()->endOfDay()->toIso8601String(),
            ]
        ]);
    }

    public function tradingviewAnalyzerUpload(Request $request)
    {
        $request->validate([
            'excel_file' => [
                'required',
                'file',
                'max:10240',
                function ($attribute, $value, $fail) {
                    if (!$value instanceof UploadedFile) {
                        return;
                    }

                    $extension = strtolower((string) $value->getClientOriginalExtension());
                    if (!in_array($extension, ['xlsx', 'xls', 'csv'], true)) {
                        $fail("The {$attribute} must be a file of type: xlsx, xls, csv.");
                    }
                },
            ],
            'order_size' => 'required|numeric|min:0.01',
            'leverage' => 'required|numeric|min:1|max:125',
        ]);

        try {
            $file = $request->file('excel_file');
            $orderSize = floatval($request->input('order_size'));
            $leverage = floatval($request->input('leverage'));
            
            // Parse the Excel file
            $parser = app(\App\Services\Trading\ExcelFileParserService::class);
            $trades = $parser->parse($file);
            
            // Calculate metrics
            $calculator = app(\App\Services\Trading\PerformanceMetricsCalculatorService::class);
            
            $config = new \App\Services\Trading\DTOs\AnalysisConfig(
                orderSize: $orderSize,
                leverage: $leverage,
                onlyClosedTrades: true,
                preserveSourceTradeBreakdown: false
            );
            
            $metrics = $calculator->calculate($trades, $config);
            
            // Store trades data in session for recalculation
            session(['tradingview_analyzer_trades' => $trades->toArray()]);
            session(['tradingview_analyzer_trade_breakdown' => $trades->getTradeBreakdown()]);
            session(['tradingview_analyzer_file_name' => $file->getClientOriginalName()]);

            return response()->json([
                'success' => true,
                'data' => [
                    'metrics' => $metrics->toArray(),
                    'config' => [
                        'order_size' => $config->orderSize,
                        'leverage' => $config->leverage,
                        'only_closed_trades' => $config->onlyClosedTrades,
                        'position_size' => $config->getPositionSize(),
                        'pnl_values_are_net' => true,
                        'trade_breakdown_uses_source_values' => false,
                    ],
                    'message' => 'File uploaded and analyzed successfully!'
                ]
            ]);
        } catch (InvalidFileFormatException|MissingColumnsException $e) {
            \Log::warning('TradingView analyzer upload validation error: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => $this->tradingAnalyzerErrorMessageService->validationMessage($e),
            ], 422);
        } catch (\Exception $e) {
            \Log::error('TradingView analyzer upload error: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Failed to analyze the uploaded file. Please verify the export and try again.'
            ], 500);
        }
    }

    public function tradingviewAnalyzerCalculate(Request $request)
    {
        $request->validate([
            'order_size' => 'required|numeric|min:0.01',
            'leverage' => 'required|numeric|min:1|max:125',
        ]);

        try {
            // Get cached trades data from session
            $tradesArray = session('tradingview_analyzer_trades');
            
            if (!$tradesArray) {
                return response()->json([
                    'success' => false,
                    'message' => 'No data available. Please upload a file first.'
                ], 400);
            }

            // Reconstruct TradeDataCollection from array
            $trades = \App\Services\Trading\DTOs\TradeDataCollection::fromArray($tradesArray);
            $tradeBreakdown = session('tradingview_analyzer_trade_breakdown', []);
            if (is_array($tradeBreakdown) && !empty($tradeBreakdown)) {
                $trades->setTradeBreakdown($tradeBreakdown);
            }
            
            // Recalculate metrics with new parameters
            $calculator = app(\App\Services\Trading\PerformanceMetricsCalculatorService::class);
            
            $config = new \App\Services\Trading\DTOs\AnalysisConfig(
                orderSize: floatval($request->order_size),
                leverage: floatval($request->leverage),
                onlyClosedTrades: true,
                preserveSourceTradeBreakdown: false
            );
            
            $metrics = $calculator->calculate($trades, $config);

            return response()->json([
                'success' => true,
                'data' => [
                    'metrics' => $metrics->toArray(),
                    'config' => [
                        'order_size' => $config->orderSize,
                        'leverage' => $config->leverage,
                        'only_closed_trades' => $config->onlyClosedTrades,
                        'position_size' => $config->getPositionSize(),
                        'pnl_values_are_net' => true,
                        'trade_breakdown_uses_source_values' => false,
                    ]
                ]
            ]);
        } catch (\Exception $e) {
            \Log::error('TradingView analyzer calculation error: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Failed to recalculate metrics. Please try again.'
            ], 500);
        }
    }

    public function tradingviewAnalyzerRender(Request $request)
    {
        $metrics = $request->input('metrics');
        $config = $request->input('config');
        
        if (!$metrics || !$config) {
            return response()->json([
                'success' => false,
                'message' => 'Missing metrics or config data'
            ], 400);
        }

        try {
            // Extract backtest date range from cumulative P&L data
            $backtestPeriod = '';
            if (isset($metrics['cumulative_pnl']) && count($metrics['cumulative_pnl']) > 0) {
                $firstDate = $metrics['cumulative_pnl'][0]['date'];
                $lastDate = $metrics['cumulative_pnl'][count($metrics['cumulative_pnl']) - 1]['date'];
                $backtestPeriod = date('M d, Y', strtotime($firstDate)) . ' to ' . date('M d, Y', strtotime($lastDate));
            }

            // Render the performance results using the same partials
            $html = view('scripts.partials.performance.results', [
                'metrics' => $metrics,
                'config' => $config,
                'backtestPeriod' => $backtestPeriod
            ])->render();

            return response()->json([
                'success' => true,
                'html' => $html
            ]);
        } catch (\Exception $e) {
            \Log::error('TradingView analyzer render error: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Failed to render results. Please refresh and try again.'
            ], 500);
        }
    }

    public function faqs()
    {
        $faqs = Faq::where('lang', getLang())->paginate(15);
        return view('faqs', ['faqs' => $faqs]);
    }

    public function contact()
    {
        return view('contact');
    }

    public function contactSend(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'subject' => ['required', 'string', 'max:255'],
            'message' => ['required', 'string'],
        ] + app(ReCaptchaValidation::class)->validate());
        
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                toastr()->error($error);
            }
            return back()->withInput();
        }
        
        // Save contact to database
        $contact = Contact::create([
            'name' => $request->name,
            'email' => $request->email,
            'subject' => $request->subject,
            'message' => $request->message,
        ]);
        
        // Send email if SMTP is configured
        if (settings('smtp')->status && settings('general')->contact_email) {
            try {
                $name = $request->name;
                $email = $request->email;
                $subject = $request->subject;
                $msg = allowBr($request->message);
                \Mail::send([], [], function ($message) use ($msg, $email, $subject, $name) {
                    $message->to(settings('general')->contact_email)
                        ->from(env('MAIL_FROM_ADDRESS'), $name)
                        ->replyTo($email)
                        ->subject($subject)
                        ->html($msg);
                });
            } catch (\Exception $e) {
                \Log::error('Contact email send error: ' . $e->getMessage());
            }
        }
        
        toastr()->success(lang('Your message has been sent successfully'));
        return back();
    }

    private function buildStrategyPerformanceTableRow(
        Script $script,
        float $orderSize,
        ?CarbonImmutable $from,
        ?CarbonImmutable $to
    ): array {
        $orderSize = $orderSize > 0 ? $orderSize : (float) ($script->order_size ?? 1000);
        $leverage = (float) ($script->leverage ?? 1);
        $leverage = $leverage > 0 ? $leverage : 1.0;
        $sampleOrderSize = (float) ($script->order_size ?? 0);
        $capitalNeededFallback = $this->calculateCapitalNeededValue($orderSize, $leverage, 0.0);

        $row = [
            'id' => $script->id,
            'name' => $script->name,
            'slug' => $script->slug,
            'timeframe' => $script->timeframe,
            'sample_order_size' => $sampleOrderSize,
            'max_leverage' => $leverage,
            'order_size' => $orderSize,
            'capital_needed' => $capitalNeededFallback,
            'pnl' => 0.0,
            'last_month_pnl' => 0.0,
            'last_2_months_pnl' => 0.0,
            'last_3_months_pnl' => 0.0,
            'monthly_pnl' => 0.0,
            'daily_pnl' => 0.0,
            'winning_rate' => 0.0,
            'profit_factor' => null,
            'dd' => 0.0,
            'trades' => 0,
            'winning_trades' => 0,
            'losing_trades' => 0,
            'gross_profit' => 0.0,
            'gross_loss' => 0.0,
            'status' => 'empty',
            'message' => 'No trades found for the selected date range.',
            'has_source_file' => !empty($script->upload_path),
            'backtest_from_date' => $script->backtest_start,
            'backtest_to_date' => $script->backtest_end,
            'anchor_date' => $to?->toDateString(),
        ];

        if (!$script->upload_path) {
            return $this->buildStrategyPerformanceFallbackRow($script, $orderSize, $from, $to, $row);
        }

        $tempPath = null;

        try {
            $file = $this->createTemporaryScriptUploadFile($script, $tempPath);
            $parser = app(ExcelFileParserService::class);
            $calculator = app(PerformanceMetricsCalculatorService::class);

            $allTrades = $parser->parse($file)->filter(fn($trade) => $trade->isClosed);

            if ($allTrades->isEmpty()) {
                $row['message'] = 'No closed trades were found in the uploaded backtest file.';
                return $row;
            }

            $config = new AnalysisConfig(
                orderSize: $orderSize,
                leverage: $leverage,
                onlyClosedTrades: true,
                preserveSourceTradeBreakdown: false
            );
            $fullHistoryMetrics = $calculator->calculate($allTrades, $config);
            [$availableFrom, $availableTo] = $this->resolveTradeRange($allTrades);
            $anchorDate = $this->resolveAnchorDate($allTrades, $to);
            $filteredTrades = $this->filterTradesByDateRange($allTrades, $from, $to);
            $usesFullHistory = $this->usesFullTradeRange($from, $to, $availableFrom, $availableTo);

            $row['backtest_from_date'] = $fullHistoryMetrics->backtestFromDate ?? $availableFrom?->toDateString();
            $row['backtest_to_date'] = $fullHistoryMetrics->backtestToDate ?? $availableTo?->toDateString();
            $row['anchor_date'] = $anchorDate?->toDateString();
            $row['capital_needed'] = $fullHistoryMetrics->capitalNeeded;

            if ($filteredTrades->isEmpty()) {
                return $row;
            }

            $metrics = $usesFullHistory
                ? $fullHistoryMetrics
                : $calculator->calculate($filteredTrades, $config);
            $profitBreakdown = $this->calculateProfitBreakdown($filteredTrades, $config);

            $row['status'] = 'ready';
            $row['message'] = null;
            $row['pnl'] = $metrics->totalProfit;
            $row['last_month_pnl'] = $this->calculateRollingProfit($allTrades, $config, $from, $anchorDate, 1);
            $row['last_2_months_pnl'] = $this->calculateRollingProfit($allTrades, $config, $from, $anchorDate, 2);
            $row['last_3_months_pnl'] = $this->calculateRollingProfit($allTrades, $config, $from, $anchorDate, 3);
            $row['monthly_pnl'] = $this->calculateAverageMonthlyPnl($metrics->avgRawPnlPerDay, $metrics->totalDays);
            $row['daily_pnl'] = $metrics->avgRawPnlPerDay;
            $row['winning_rate'] = $metrics->winRate;
            $row['profit_factor'] = $this->resolveStrategyTableProfitFactor(
                $script,
                $usesFullHistory,
                $filteredTrades,
                $config
            );
            $row['dd'] = -abs($metrics->maxDrawdown);
            $row['trades'] = $metrics->totalTrades;
            $row['winning_trades'] = $metrics->winningTrades;
            $row['losing_trades'] = $metrics->losingTrades;
            $row['gross_profit'] = $profitBreakdown['gross_profit'];
            $row['gross_loss'] = $profitBreakdown['gross_loss'];

            return $row;
        } catch (\Throwable $e) {
            \Log::warning('Unable to calculate strategy performance table row.', [
                'script_id' => $script->id,
                'error' => $e->getMessage(),
            ]);

            $row['status'] = 'error';
            $row['message'] = 'We could not calculate this strategy right now.';
            $row['capital_needed'] = $capitalNeededFallback;

            return $row;
        } finally {
            if ($tempPath && file_exists($tempPath)) {
                @unlink($tempPath);
            }
        }
    }

    private function filterTradesByDateRange(
        TradeDataCollection $trades,
        ?CarbonImmutable $from,
        ?CarbonImmutable $to
    ): TradeDataCollection {
        return $trades->filter(function ($trade) use ($from, $to) {
            $tradeDate = CarbonImmutable::instance($trade->date);

            if ($from && $tradeDate->lt($from)) {
                return false;
            }

            if ($to && $tradeDate->gt($to)) {
                return false;
            }

            return true;
        });
    }

    private function resolveTradeRange(TradeDataCollection $trades): array
    {
        $availableFrom = null;
        $availableTo = null;

        foreach ($trades as $trade) {
            $tradeFrom = CarbonImmutable::instance($trade->entryDate ?? $trade->date);
            $tradeTo = CarbonImmutable::instance($trade->exitDate ?? $trade->date);

            if ($availableFrom === null || $tradeFrom->lt($availableFrom)) {
                $availableFrom = $tradeFrom;
            }

            if ($availableTo === null || $tradeTo->gt($availableTo)) {
                $availableTo = $tradeTo;
            }
        }

        return [$availableFrom, $availableTo];
    }

    private function resolveAnchorDate(TradeDataCollection $trades, ?CarbonImmutable $requestedTo): ?CarbonImmutable
    {
        [, $availableTo] = $this->resolveTradeRange($trades);

        if ($requestedTo === null) {
            return $availableTo;
        }

        if ($availableTo === null) {
            return $requestedTo;
        }

        return $requestedTo->gt($availableTo) ? $availableTo : $requestedTo;
    }

    private function usesFullTradeRange(
        ?CarbonImmutable $from,
        ?CarbonImmutable $to,
        ?CarbonImmutable $availableFrom,
        ?CarbonImmutable $availableTo
    ): bool {
        if ($availableFrom === null || $availableTo === null) {
            return $from === null && $to === null;
        }

        $effectiveFrom = $from ?? $availableFrom;
        $effectiveTo = $to ?? $availableTo;

        return $effectiveFrom->lte($availableFrom) && $effectiveTo->gte($availableTo);
    }

    private function calculateRollingProfit(
        TradeDataCollection $allTrades,
        AnalysisConfig $config,
        ?CarbonImmutable $globalFrom,
        ?CarbonImmutable $anchorDate,
        int $months
    ): float {
        if ($anchorDate === null || $months <= 0) {
            return 0.0;
        }

        $windowStart = $anchorDate->subMonthsNoOverflow($months)->startOfDay();

        if ($globalFrom && $globalFrom->gt($windowStart)) {
            $windowStart = $globalFrom;
        }

        $windowTrades = $this->filterTradesByDateRange($allTrades, $windowStart, $anchorDate);

        if ($windowTrades->isEmpty()) {
            return 0.0;
        }

        $profit = 0.0;
        foreach ($windowTrades as $trade) {
            $profit += $config->calculateNetProfitLoss($trade->profitLossPercent);
        }

        return $profit;
    }

    private function calculateAverageMonthlyPnl(float $avgRawPnlPerDay, int $totalDays): float
    {
        if ($totalDays <= 0) {
            return 0.0;
        }

        return $avgRawPnlPerDay * 30.4167;
    }

    private function calculateProfitFactor(TradeDataCollection $trades, AnalysisConfig $config): ?float
    {
        $profitBreakdown = $this->calculateProfitBreakdown($trades, $config);
        $grossProfit = $profitBreakdown['gross_profit'];
        $grossLoss = $profitBreakdown['gross_loss'];

        if ($grossLoss <= 0.0) {
            return $grossProfit > 0.0 ? null : 0.0;
        }

        return $grossProfit / $grossLoss;
    }

    private function calculateProfitBreakdown(TradeDataCollection $trades, AnalysisConfig $config): array
    {
        $grossProfit = 0.0;
        $grossLoss = 0.0;

        foreach ($trades as $trade) {
            $netProfitLoss = $config->calculateNetProfitLoss($trade->profitLossPercent);

            if ($netProfitLoss > 0) {
                $grossProfit += $netProfitLoss;
            } elseif ($netProfitLoss < 0) {
                $grossLoss += abs($netProfitLoss);
            }
        }

        return [
            'gross_profit' => $grossProfit,
            'gross_loss' => $grossLoss,
        ];
    }

    private function resolveStrategyTableProfitFactor(
        Script $script,
        bool $usesFullHistory,
        TradeDataCollection $trades,
        AnalysisConfig $config
    ): ?float {
        if (!$usesFullHistory) {
            return $this->calculateProfitFactor($trades, $config);
        }

        return $this->resolveDefaultPerformanceMetricFloat($script, 'profit_factor')
            ?? $this->calculateProfitFactor($trades, $config);
    }

    private function calculateCapitalNeededValue(float $orderSize, float $leverage, float $maxDrawdown): float
    {
        $capitalBaseMultiplier = min(5.0, 1.5 + (0.15 * $leverage));
        $capitalBase = $orderSize * $capitalBaseMultiplier;
        $capitalBackup = abs($maxDrawdown);

        return $capitalBase + $capitalBackup;
    }

    private function buildStrategyPerformanceFallbackRow(
        Script $script,
        float $orderSize,
        ?CarbonImmutable $from,
        ?CarbonImmutable $to,
        array $row
    ): array {
        $sampleOrderSize = (float) ($script->order_size ?? 0);
        $sampleOrderSize = $sampleOrderSize > 0 ? $sampleOrderSize : $orderSize;
        $scaleFactor = $sampleOrderSize > 0 ? ($orderSize / $sampleOrderSize) : 1.0;
        $storedReturnPercent = $this->normalizeNullableFloat($script->return_on_initial_capital);
        $storedTotalProfit = $this->normalizeNullableFloat($script->overall_profit);
        $storedMonthlyProfit = $this->normalizeNullableFloat($script->average_profit);
        $storedWinRate = $this->normalizeNullableFloat($script->win_rate);
        $storedProfitFactor = $this->normalizeNullableFloat($script->profit_factor);
        $storedDrawdownPercent = $this->normalizeNullableFloat($script->max_drawdown_percent)
            ?? $this->normalizeNullableFloat($script->max_equity_dd_pct);
        $storedTrades = (int) ($script->total_trades ?? 0);
        $decodedDefaultPerformance = $this->decodeDefaultPerformanceValue($script->default_performance);
        $availableFrom = $script->backtest_start ? CarbonImmutable::parse($script->backtest_start)->startOfDay() : null;
        $availableTo = $script->backtest_end ? CarbonImmutable::parse($script->backtest_end)->endOfDay() : null;

        if ($storedTotalProfit === null) {
            $storedTotalProfit = $this->normalizeNullableFloat($decodedDefaultPerformance['metrics']['total_profit'] ?? null)
                ?? $this->normalizeNullableFloat($decodedDefaultPerformance['total_profit'] ?? null);
        }

        if ($storedMonthlyProfit === null) {
            $storedMonthlyProfit = $this->normalizeNullableFloat($decodedDefaultPerformance['metrics']['average_profit'] ?? null)
                ?? $this->normalizeNullableFloat($decodedDefaultPerformance['monthly_profit'] ?? null)
                ?? $this->normalizeNullableFloat($decodedDefaultPerformance['average_profit'] ?? null)
                ?? $this->normalizeNullableFloat($decodedDefaultPerformance['monthly_return'] ?? null);
        }

        if ($storedReturnPercent === null) {
            $storedReturnPercent = $this->normalizeNullableFloat($decodedDefaultPerformance['metrics']['return_on_initial_capital'] ?? null)
                ?? $this->normalizeNullableFloat($decodedDefaultPerformance['return_on_initial_capital'] ?? null);
        }

        if ($storedWinRate === null) {
            $storedWinRate = $this->normalizeNullableFloat($decodedDefaultPerformance['metrics']['win_rate'] ?? null)
                ?? $this->normalizeNullableFloat($decodedDefaultPerformance['win_rate'] ?? null);
        }

        if ($storedProfitFactor === null) {
            $storedProfitFactor = $this->normalizeNullableFloat($decodedDefaultPerformance['metrics']['profit_factor'] ?? null)
                ?? $this->normalizeNullableFloat($decodedDefaultPerformance['profit_factor'] ?? null);
        }

        if ($storedTrades <= 0) {
            $storedTrades = (int) ($decodedDefaultPerformance['metrics']['total_trades'] ?? 0);
        }

        if ($storedTotalProfit === null && $storedReturnPercent !== null) {
            $storedTotalProfit = $sampleOrderSize > 0
                ? ($sampleOrderSize * ($storedReturnPercent / 100.0))
                : 0.0;
        }

        if ($storedMonthlyProfit === null && $storedTotalProfit !== null) {
            $storedMonthlyProfit = $storedTotalProfit / 12.0;
        }

        if (
            $storedTotalProfit === null
            && $storedMonthlyProfit === null
            && $storedWinRate === null
            && $storedProfitFactor === null
            && $storedTrades <= 0
        ) {
            $row['status'] = 'unavailable';
            $row['message'] = 'No uploaded backtest file or saved performance summary is available for this strategy.';
            return $row;
        }

        $scaledTotalProfit = $storedTotalProfit !== null ? $storedTotalProfit * $scaleFactor : 0.0;
        $scaledMonthlyProfit = $storedMonthlyProfit !== null ? $storedMonthlyProfit * $scaleFactor : 0.0;
        $absoluteDrawdown = $storedDrawdownPercent !== null
            ? $orderSize * ($storedDrawdownPercent / 100.0)
            : 0.0;
        $estimatedBacktestMonths = $this->estimateFallbackBacktestMonths(
            $availableFrom,
            $availableTo,
            $storedTotalProfit,
            $storedMonthlyProfit
        );
        $selectedRange = $this->resolveFallbackSelectedRange($from, $to, $availableFrom, $availableTo);
        $selectedMonths = $selectedRange['months'];

        if (($from || $to) && $selectedRange['is_empty']) {
            $row['status'] = 'fallback';
            $row['message'] = 'No saved summary data falls inside the selected date range for this strategy.';
            $row['capital_needed'] = $this->calculateCapitalNeededValue($orderSize, (float) ($script->leverage ?? 1), $absoluteDrawdown);
            $row['pnl'] = 0.0;
            $row['last_month_pnl'] = 0.0;
            $row['last_2_months_pnl'] = 0.0;
            $row['last_3_months_pnl'] = 0.0;
            $row['monthly_pnl'] = 0.0;
            $row['winning_rate'] = $storedWinRate ?? 0.0;
            $row['profit_factor'] = $storedProfitFactor;
            $row['dd'] = 0.0;
            $row['trades'] = 0;

            return $row;
        }

        if (($from || $to) && $selectedMonths !== null) {
            $effectiveMonths = max($selectedMonths, 1 / 30.4167);
            $cappedMonths = $estimatedBacktestMonths !== null
                ? min($effectiveMonths, $estimatedBacktestMonths)
                : $effectiveMonths;
            $windowRatio = $estimatedBacktestMonths !== null && $estimatedBacktestMonths > 0
                ? min($cappedMonths / $estimatedBacktestMonths, 1.0)
                : null;
            $filteredTotalProfitBase = $storedMonthlyProfit !== null
                ? $storedMonthlyProfit * $cappedMonths
                : (($storedTotalProfit ?? 0.0) * ($windowRatio ?? 1.0));
            $filteredMonthlyProfitBase = $cappedMonths > 0
                ? ($filteredTotalProfitBase / $cappedMonths)
                : 0.0;
            $filteredTrades = $windowRatio !== null
                ? (int) max(0, round($storedTrades * $windowRatio))
                : $storedTrades;
            $filteredDrawdown = $windowRatio !== null
                ? $absoluteDrawdown * $windowRatio
                : $absoluteDrawdown;

            $row['status'] = 'fallback';
            $row['message'] = 'Showing estimated filtered metrics from saved summary data. Upload a backtest file for exact date-range recalculation.';
            $row['capital_needed'] = $this->calculateCapitalNeededValue($orderSize, (float) ($script->leverage ?? 1), $absoluteDrawdown);
            $row['pnl'] = $filteredTotalProfitBase * $scaleFactor;
            $row['last_month_pnl'] = $filteredMonthlyProfitBase * min(1.0, $cappedMonths) * $scaleFactor;
            $row['last_2_months_pnl'] = $filteredMonthlyProfitBase * min(2.0, $cappedMonths) * $scaleFactor;
            $row['last_3_months_pnl'] = $filteredMonthlyProfitBase * min(3.0, $cappedMonths) * $scaleFactor;
            $row['monthly_pnl'] = $filteredMonthlyProfitBase * $scaleFactor;
            $row['winning_rate'] = $storedWinRate ?? 0.0;
            $row['profit_factor'] = $storedProfitFactor;
            $row['dd'] = -abs($filteredDrawdown);
            $row['trades'] = $filteredTrades;

            return $row;
        }

        $row['status'] = 'fallback';
        $row['message'] = 'Showing saved summary metrics. Upload a backtest file to unlock exact date-range recalculation for this strategy.';
        $row['capital_needed'] = $this->calculateCapitalNeededValue($orderSize, (float) ($script->leverage ?? 1), $absoluteDrawdown);
        $row['pnl'] = $scaledTotalProfit;
        $row['last_month_pnl'] = $scaledMonthlyProfit;
        $row['last_2_months_pnl'] = $scaledMonthlyProfit * 2;
        $row['last_3_months_pnl'] = $scaledMonthlyProfit * 3;
        $row['monthly_pnl'] = $scaledMonthlyProfit;
        $row['daily_pnl'] = $scaledMonthlyProfit / 30.4167;
        $row['winning_rate'] = $storedWinRate ?? 0.0;
        $row['profit_factor'] = $storedProfitFactor;
        $row['dd'] = -abs($absoluteDrawdown);
        $row['trades'] = $storedTrades;
        $row['winning_trades'] = (int) round(($storedWinRate ?? 0.0) * $storedTrades / 100);
        $row['losing_trades'] = max(0, $storedTrades - $row['winning_trades']);

        return $row;
    }

    private function estimateFallbackBacktestMonths(
        ?CarbonImmutable $availableFrom,
        ?CarbonImmutable $availableTo,
        ?float $storedTotalProfit,
        ?float $storedMonthlyProfit
    ): ?float {
        if ($availableFrom && $availableTo && $availableFrom->lte($availableTo)) {
            return max(((int) $availableFrom->diffInDays($availableTo, true) + 1) / 30.4167, 1 / 30.4167);
        }

        if (
            $storedTotalProfit !== null
            && $storedMonthlyProfit !== null
            && abs($storedMonthlyProfit) > 1e-9
        ) {
            return max(abs($storedTotalProfit / $storedMonthlyProfit), 1 / 30.4167);
        }

        return null;
    }

    private function resolveFallbackSelectedRange(
        ?CarbonImmutable $from,
        ?CarbonImmutable $to,
        ?CarbonImmutable $availableFrom,
        ?CarbonImmutable $availableTo
    ): array {
        $effectiveFrom = $from;
        $effectiveTo = $to;

        if ($availableFrom && ($effectiveFrom === null || $effectiveFrom->lt($availableFrom))) {
            $effectiveFrom = $availableFrom;
        }

        if ($availableTo && ($effectiveTo === null || $effectiveTo->gt($availableTo))) {
            $effectiveTo = $availableTo;
        }

        if ($effectiveFrom && $effectiveTo) {
            if ($effectiveFrom->gt($effectiveTo)) {
                return [
                    'is_empty' => true,
                    'months' => 0.0,
                ];
            }

            return [
                'is_empty' => false,
                'months' => max(((int) $effectiveFrom->diffInDays($effectiveTo, true) + 1) / 30.4167, 1 / 30.4167),
            ];
        }

        return [
            'is_empty' => false,
            'months' => null,
        ];
    }

    private function resolveDefaultPerformanceMetricFloat(Script $script, string $metric): ?float
    {
        $decodedDefaultPerformance = $this->decodeDefaultPerformanceValue($script->default_performance);

        return $this->normalizeNullableFloat($decodedDefaultPerformance['metrics'][$metric] ?? null)
            ?? $this->normalizeNullableFloat($decodedDefaultPerformance[$metric] ?? null)
            ?? $this->normalizeNullableFloat($script->{$metric} ?? null);
    }

    private function normalizePlanScriptIds(mixed $scripts): array
    {
        if (!is_array($scripts)) {
            return [];
        }

        return collect($scripts)
            ->map(function ($scriptId) {
                return is_numeric($scriptId) ? (int) $scriptId : null;
            })
            ->filter(fn($scriptId) => $scriptId !== null && $scriptId > 0)
            ->unique()
            ->values()
            ->all();
    }

    private function loadStrategyPerformancePlans(array $visibleStrategyIds, array $columns)
    {
        return Plan::visible()
            ->orderBy('interval')
            ->orderBy('price')
            ->get($columns)
            ->filter(function (Plan $plan) use ($visibleStrategyIds) {
                return !empty(array_intersect(
                    $this->normalizePlanScriptIds($plan->scripts),
                    $visibleStrategyIds
                ));
            })
            ->values();
    }

    private function buildStrategyPerformanceTableSummary(
        array $rows,
        array $plans,
        array $baseSummary,
        ?CarbonImmutable $from = null,
        ?CarbonImmutable $to = null,
        ?int $selectedPlanId = null
    ): array {
        $timeframe = $this->resolveStrategyPerformanceSummaryTimeframe($rows, $from, $to);
        $planComparison = $this->buildStrategyPerformancePlanComparison(
            $rows,
            $plans,
            $timeframe['total_months'],
            $timeframe['total_days']
        );

        $selectedPlanSummary = null;
        if ($selectedPlanId) {
            foreach ($planComparison as $planSummary) {
                if ((int) ($planSummary['id'] ?? 0) === $selectedPlanId) {
                    $selectedPlanSummary = $planSummary;
                    break;
                }
            }
        }

        if (!$selectedPlanSummary && count($planComparison) === 1) {
            $selectedPlanSummary = $planComparison[0];
        }

        $isComparisonMode = !$selectedPlanSummary && count($planComparison) > 1;

        return array_merge($baseSummary, [
            'total_months' => $timeframe['total_months'],
            'total_subscriptions' => $selectedPlanSummary['total_subscriptions'] ?? null,
            'total_subscription_paid' => $selectedPlanSummary['total_subscription_paid'] ?? null,
            'pnl_after_subscription' => $selectedPlanSummary['pnl_after_subscription'] ?? null,
            'comparison_mode' => $isComparisonMode,
            'comparison_message' => $isComparisonMode
                ? 'Multiple plans are included in the current view. Compare their subscription cost impact below.'
                : null,
            'plan_comparison' => $planComparison,
        ]);
    }

    private function aggregateStrategyPerformanceSummaryRows(array $rows): array
    {
        $dailyPnl = 0.0;
        $monthlyPnl = 0.0;
        $overallTrades = 0;
        $overallDrawdown = 0.0;
        $overallPnl = 0.0;
        $winningTrades = 0;
        $grossProfit = 0.0;
        $grossLoss = 0.0;

        foreach ($rows as $row) {
            if (!is_array($row) || ($row['status'] ?? null) === 'unavailable') {
                continue;
            }

            $dailyPnl += (float) ($row['daily_pnl'] ?? 0.0);
            $monthlyPnl += (float) ($row['monthly_pnl'] ?? 0.0);
            $overallTrades += (int) ($row['trades'] ?? 0);
            $overallDrawdown += (float) ($row['dd'] ?? 0.0);
            $overallPnl += (float) ($row['pnl'] ?? 0.0);
            $winningTrades += (int) ($row['winning_trades'] ?? 0);
            $grossProfit += (float) ($row['gross_profit'] ?? 0.0);
            $grossLoss += (float) ($row['gross_loss'] ?? 0.0);
        }

        return [
            'daily_pnl' => $dailyPnl,
            'monthly_pnl' => $monthlyPnl,
            'overall_trades' => $overallTrades,
            'overall_drawdown' => $overallDrawdown,
            'overall_profit_factor' => $grossLoss > 0.0
                ? ($grossProfit / $grossLoss)
                : ($grossProfit > 0.0 ? null : 0.0),
            'overall_winning_rate' => $overallTrades > 0
                ? (($winningTrades / $overallTrades) * 100)
                : 0.0,
            'overall_pnl' => $overallPnl,
        ];
    }

    private function resolveStrategyPerformanceSummaryTimeframe(
        array $rows,
        ?CarbonImmutable $from,
        ?CarbonImmutable $to
    ): array {
        $availableStarts = [];
        $availableEnds = [];

        foreach ($rows as $row) {
            if (!is_array($row) || ($row['status'] ?? null) === 'unavailable') {
                continue;
            }

            if (!empty($row['backtest_from_date'])) {
                try {
                    $availableStarts[] = CarbonImmutable::parse($row['backtest_from_date'])->startOfDay();
                } catch (\Throwable $exception) {
                }
            }

            if (!empty($row['backtest_to_date'])) {
                try {
                    $availableEnds[] = CarbonImmutable::parse($row['backtest_to_date'])->endOfDay();
                } catch (\Throwable $exception) {
                }
            }
        }

        $start = $from;
        if (!$start && !empty($availableStarts)) {
            $start = collect($availableStarts)->sort()->first();
        }

        $end = $to;
        if (!$end && !empty($availableEnds)) {
            $end = collect($availableEnds)->sortDesc()->first();
        }

        if (!$start && $end) {
            $start = $end->startOfDay();
        }

        if ($start && !$end) {
            $end = $start->endOfDay();
        }

        if (!$start || !$end || $start->gt($end)) {
            return [
                'start' => $start,
                'end' => $end,
                'total_months' => 0,
                'total_days' => 0,
            ];
        }

        return [
            'start' => $start,
            'end' => $end,
            'total_months' => max(1, (int) $start->startOfMonth()->diffInMonths($end->startOfMonth(), true) + 1),
            'total_days' => max(1, (int) $start->startOfDay()->diffInDays($end->startOfDay(), true) + 1),
        ];
    }

    private function buildStrategyPerformancePlanComparison(
        array $rows,
        array $plans,
        int $totalMonths,
        int $totalDays
    ): array {
        if (empty($plans)) {
            return [];
        }

        return collect($plans)
            ->filter(fn($plan) => $plan instanceof Plan)
            ->map(function (Plan $plan) use ($rows, $totalMonths, $totalDays) {
                $planStrategyIds = $this->normalizePlanScriptIds($plan->scripts);
                $planRows = array_filter(
                    $rows,
                    function ($row, $strategyId) use ($planStrategyIds) {
                        return in_array((int) $strategyId, $planStrategyIds, true)
                            && is_array($row)
                            && ($row['status'] ?? null) !== 'unavailable';
                    },
                    ARRAY_FILTER_USE_BOTH
                );

                $planSummary = $this->aggregateStrategyPerformanceSummaryRows($planRows);
                $totalSubscriptions = $this->calculateStrategyPerformanceSubscriptionCycles(
                    $plan,
                    $totalMonths,
                    $totalDays
                );
                $price = (float) ($plan->price ?? 0.0);
                $totalSubscriptionPaid = $totalSubscriptions * $price;

                return [
                    'id' => (int) $plan->id,
                    'name' => (string) $plan->name,
                    'interval' => (int) $plan->interval,
                    'interval_label' => ucfirst($plan->interval_label ?? formatInterval((int) $plan->interval)),
                    'price' => $price,
                    'total_months' => $totalMonths,
                    'total_subscriptions' => $totalSubscriptions,
                    'total_subscription_paid' => $totalSubscriptionPaid,
                    'overall_pnl' => (float) ($planSummary['overall_pnl'] ?? 0.0),
                    'pnl_after_subscription' => (float) ($planSummary['overall_pnl'] ?? 0.0) - $totalSubscriptionPaid,
                ];
            })
            ->values()
            ->all();
    }

    private function calculateStrategyPerformanceSubscriptionCycles(
        Plan $plan,
        int $totalMonths,
        int $totalDays
    ): int {
        if ($plan->isDaily()) {
            return $totalDays > 0 ? $totalDays : 0;
        }

        if ($plan->isYearly()) {
            return $totalMonths > 0 ? (int) ceil($totalMonths / 12) : 0;
        }

        return $totalMonths > 0 ? $totalMonths : 0;
    }

    private function decodeDefaultPerformanceValue(mixed $value): array
    {
        if (is_array($value)) {
            return $value;
        }

        if (!is_string($value) || trim($value) === '') {
            return [];
        }

        $decoded = json_decode($value, true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
            return $decoded;
        }

        $trimmed = trim($value, "\" \t\n\r\0\x0B");
        if ($trimmed === '') {
            return [];
        }

        $decoded = json_decode(stripslashes($trimmed), true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
            return $decoded;
        }

        return [];
    }

    private function normalizeNullableFloat(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (!is_numeric($value)) {
            return null;
        }

        return (float) $value;
    }

    private function createTemporaryScriptUploadFile(Script $script, ?string &$tempPath): UploadedFile
    {
        return $this->scriptUploadFileResolver->createTemporaryUploadFile(
            $script,
            $tempPath,
            'strategy_perf_'
        );
    }
}
