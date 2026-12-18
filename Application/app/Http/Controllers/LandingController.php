<?php

namespace App\Http\Controllers;

use App\Models\Bot;
use App\Models\Exchange;
use App\Models\Symbol;
use App\Models\BlogArticle;
use App\Models\Plan;
use App\Models\Script;
use App\Services\FaqContentService;
use App\Services\AffiliateSettingsService;
use App\Services\ReferralCodeService;
use App\Services\PlanDisplayService;
use App\Services\Trading\StrategyPerformanceTableService;
use App\Services\TradingBots\MarketplaceAvailabilityService;
use App\Services\TradingBots\PublicBotPerformanceService;
use App\Services\UserActivationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class LandingController extends Controller
{
    /**
     * Display the landing page
     * 
     * @return \Illuminate\View\View
     */
    public function index(
        Request $request,
        FaqContentService $faqContentService,
        UserActivationService $userActivationService,
        MarketplaceAvailabilityService $marketplaceAvailability,
        PlanDisplayService $planDisplayService
    )
    {
        // Fetch all enabled scripts with eager loading to prevent N+1 queries
        $scripts = Script::query()
            ->enabled()
            ->with(['category', 'market'])
            ->orderByDesc('id')
            ->get();
        
        // Debug: Log the count of scripts found
        \Log::info('Landing page scripts count: ' . $scripts->count());
        
        // Eager load plans for all strategies to avoid N+1 queries
        Script::withIncludedPlans($scripts);
        $userActivationService->appendScriptAccessStates(
            $scripts,
            auth()->check() ? auth()->user() : null
        );
        
        // Build filters from the exact categories and timeframes currently used by enabled scripts.
        $categoryFilters = [];
        $timeframeFilters = [];
        $strategies = $scripts->map(function($script) use (&$categoryFilters, &$timeframeFilters) {
            $filterTags = [];

            if ($script->category) {
                $categoryKey = 'category-' . Str::slug($script->category->name);
                $categoryFilters[$categoryKey] = [
                    'key' => $categoryKey,
                    'label' => $script->category->name,
                ];
                $filterTags[] = $categoryKey;
            }

            $timeframeLabel = $this->normalizeTimeframeLabel($script->timeframe);
            if ($timeframeLabel !== null) {
                $timeframeKey = 'timeframe-' . Str::slug($timeframeLabel);
                $timeframeFilters[$timeframeKey] = [
                    'key' => $timeframeKey,
                    'label' => $timeframeLabel,
                    'sort' => $this->timeframeSortValue($timeframeLabel),
                ];
                $filterTags[] = $timeframeKey;
            }

            // Generate subtitle
            $subtitleParts = [];
            if ($script->category) {
                $subtitleParts[] = $script->category->name;
            }
            if ($timeframeLabel !== null) {
                $subtitleParts[] = 'Built for ' . $timeframeLabel;
            }
            $subtitle = implode(' • ', $subtitleParts) ?: ($script->type === 'strategy' ? 'Trading Strategy' : 'Trading Indicator');
            
            // Add normalized filter tags and subtitle to the script object.
            $script->filter_tags = array_values(array_unique($filterTags));
            $script->subtitle = $subtitle;
            
            return $script;
        });
        
        // Debug: Log strategy names
        \Log::info('Strategies loaded: ' . $strategies->pluck('name')->implode(', '));
        
        $availableFilters = collect($categoryFilters)
            ->sortBy(fn($filter) => Str::lower($filter['label']), SORT_NATURAL)
            ->values()
            ->concat(
                collect($timeframeFilters)
                    ->sortBy('sort')
                    ->values()
                    ->map(function($filter) {
                        unset($filter['sort']);
                        return $filter;
                    })
            )
            ->values();
        
        // Fetch active plans for pricing section (both monthly and yearly)
        $plans = Plan::visible()
            ->orderBy('interval')
            ->orderBy('price')
            ->get();
        $planSavings = $planDisplayService->getYearlySavings(
            $plans->where('interval', Plan::INTERVAL_MONTHLY),
            $plans->where('interval', Plan::INTERVAL_YEARLY)
        );
        
        $faqs = $faqContentService->landingFaqs();
        $homepageFaqs = $faqContentService->automationFaqs();
        
        $selectedUsernameId = request()->integer('tv_username');
        $approvalTimeline = $userActivationService->buildApprovalTimeline(
            auth()->user(),
            null,
            null,
            $selectedUsernameId
        );

        $marketplaceBots = $marketplaceAvailability->isEnabledByAdmin()
            ? $marketplaceAvailability->eligibleBotsForRequest($request)
                ->orderByRaw('COALESCE(public_title, name)')
                ->get(['id', 'name', 'public_title', 'public_slug', 'symbol', 'bot_type'])
            : collect();

        // Editorial content is optional until the learning-hub migrations are installed.
        // Use the same visibility rule as the Learn hub, including unpublished parents.
        $latestGuides = collect();
        $clusters = array_keys(config('guide-clusters', []));
        if ($clusters && Schema::hasColumns('blog_articles', ['silo_path', 'is_published', 'parent_article_id'])) {
            $latestGuides = BlogArticle::published()
                ->where(function ($query) use ($clusters) {
                    foreach ($clusters as $cluster) {
                        $query->orWhere('silo_path', 'like', '/'.$cluster.'/%');
                    }
                })
                ->orderByDesc('created_at')->orderByDesc('id')
                ->limit(2)->get(['id', 'title', 'silo_path', 'image', 'short_description']);
        }

        $homepageLogos = $this->homepageLogos();

        return view('landing.index', compact(
            'strategies',
            'marketplaceBots',
            'plans',
            'planSavings',
            'faqs',
            'homepageFaqs',
            'availableFilters',
            'approvalTimeline',
            'latestGuides',
            'homepageLogos'
        ));
    }

    /** Public catalog metadata only. Never query user accounts or contact an exchange/API here. */
    private function homepageLogos(): array
    {
        $safeLogo = static function (?string $url): ?string {
            if (!$url || !filter_var($url, FILTER_VALIDATE_URL)) {
                return null;
            }
            $parts = parse_url($url);

            return strtolower($parts['scheme'] ?? '') === 'https'
                && !empty($parts['host']) && !isset($parts['user']) && !isset($parts['pass'])
                ? $url : null;
        };

        $exchanges = collect();
        if (Schema::hasColumns('exchanges', ['vendor', 'driver', 'market_type', 'logo_url', 'is_visible'])) {
            $exchanges = collect(Exchange::displayItems())
                ->mapWithKeys(fn (array $item) => [Str::slug($item['label']) => $safeLogo($item['logo_url'])]);
        }

        $coins = [];
        $pairs = ['BTCUSDT' => 'BTC', 'ETHUSDT' => 'ETH', 'SOLUSDT' => 'SOL', 'XRPUSDT' => 'XRP'];
        if (Schema::hasColumns('symbols', ['symbol', 'name', 'logo_url', 'ranking', 'is_enabled'])
            && Schema::hasColumn('exchanges', 'is_visible')) {
            $symbols = Symbol::query()
                ->where('is_enabled', true)
                ->whereHas('exchange', fn ($query) => $query->where('is_visible', true))
                ->where(fn ($query) => $query->whereIn('symbol', array_keys($pairs))->orWhereIn('name', array_keys($pairs)))
                ->whereNotNull('logo_url')
                ->ranked()
                ->get(['name', 'symbol', 'logo_url']);

            foreach ($symbols as $symbol) {
                $ticker = $pairs[$symbol->symbol] ?? $pairs[$symbol->name] ?? null;
                if ($ticker && !isset($coins[$ticker]) && ($url = $safeLogo($symbol->logo_url))) {
                    $coins[$ticker] = $url;
                }
            }
        }

        return ['exchanges' => $exchanges->all(), 'coins' => $coins];
    }

    public function faqs(FaqContentService $faqContentService)
    {
        return view('landing.pages.faq', [
            'faqs' => $faqContentService->automationFaqs(),
        ]);
    }
    
    /**
     * Get strategy details for AJAX modal
     * 
     * @param Request $request
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function getStrategy(Request $request, $id)
    {
        try {
            // Fetch strategy with eager loading
            $strategy = Script::query()
                ->enabled()
                ->where('id', $id)
                ->with(['category', 'market'])
                ->firstOrFail();
            
            // Get included plans
            $plans = $strategy->getIncludedPlans();
            
            return response()->json([
                'success' => true,
                'data' => [
                    'id' => $strategy->id,
                    'name' => $strategy->name,
                    'slug' => $strategy->slug,
                    'description' => $strategy->description,
                    'short_description' => $strategy->short_description,
                    'timeframe' => $strategy->timeframe,
                    'instrument' => $strategy->instrument,
                    'win_rate' => $strategy->win_rate,
                    'total_trades' => $strategy->total_trades,
                    'profit_factor' => $strategy->profit_factor,
                    'overall_profit' => $strategy->overall_profit,
                    'average_profit' => $strategy->average_profit,
                    'thumbnail_url' => $strategy->getThumbnailUrl(),
                    'preview_image_url' => $strategy->getPreviewImageUrl(),
                    'screenshot_urls' => $strategy->getScreenshotUrls(),
                    'category' => $strategy->category ? $strategy->category->name : null,
                    'market' => $strategy->market ? $strategy->market->name : null,
                    'features' => $strategy->getFeaturesList(),
                    'coins' => $strategy->getCoinsList(),
                    'plans' => $plans->map(function($plan) {
                        return [
                            'id' => $plan->id,
                            'name' => $plan->name,
                            'price' => $plan->price,
                            'interval' => $plan->interval,
                        ];
                    }),
                    'url' => $strategy->getUrl(),
                ]
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Strategy not found or unavailable.'
            ], 404);
        }
    }

    /**
     * Check if strategy has performance data available
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function checkStrategyData(
        Request $request,
        MarketplaceAvailabilityService $marketplaceAvailability,
        PublicBotPerformanceService $publicBotPerformance
    )
    {
        $validated = $request->validate([
            'strategy_id' => 'required|integer',
        ]);
        $bot = $this->marketplaceBotForAnalyzer(
            $request,
            $marketplaceAvailability,
            (int) $validated['strategy_id']
        );

        if (!$bot->canShowPublicMetricsTo($request->user())) {
            return response()->json([
                'success' => false,
                'has_data' => false,
                'message' => 'Sign in to view performance metrics for this Marketplace bot.',
            ], 403);
        }

        try {
            $metrics = $publicBotPerformance->data($bot);
            $hasMetrics = (int) ($metrics['summary_total_trades'] ?? 0) > 0;

            $dataInfo = [
                'has_metrics' => $hasMetrics,
                'total_trades' => (int) ($metrics['summary_total_trades'] ?? 0),
                'win_rate' => (float) ($metrics['summary_win_rate'] ?? 0),
            ];
            
            return response()->json([
                'success' => $hasMetrics,
                'has_data' => $hasMetrics,
                'data' => $dataInfo,
                'message' => $hasMetrics
                    ? 'Marketplace performance data is available for analysis.'
                    : 'This Marketplace bot does not have closed performance data yet.',
            ]);
        } catch (\Throwable $e) {
            \Log::error('Marketplace bot data check error: ' . $e->getMessage());
            
            return response()->json([
                'success' => false,
                'has_data' => false,
                'message' => 'Failed to check strategy data.'
            ], 500);
        }
    }

    /**
     * Get strategy metrics for analyzer
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function getStrategyMetrics(
        Request $request,
        MarketplaceAvailabilityService $marketplaceAvailability,
        StrategyPerformanceTableService $performanceService
    )
    {
        $validated = $request->validate([
            'strategy_id' => 'required|integer',
            'order_size' => 'required|numeric|min:10',
            'leverage' => 'required|numeric|min:1|max:125',
        ]);
        $bot = $this->marketplaceBotForAnalyzer(
            $request,
            $marketplaceAvailability,
            (int) $validated['strategy_id']
        );

        if (!$bot->canShowPublicMetricsTo($request->user())) {
            return response()->json([
                'success' => false,
                'message' => 'Sign in to view performance metrics for this Marketplace bot.',
            ], 403);
        }

        $outputBufferStarted = ob_start();

        try {
            $result = $performanceService->calculatePublicBotMetrics(
                $bot,
                (float) $validated['order_size'],
                (float) $validated['leverage']
            );

            $metrics = $result['metrics'] ?? null;
            $config = $result['config'] ?? null;

            if (!$metrics || !$config) {
                throw new \RuntimeException('Failed to calculate metrics.');
            }

            $totalTrades = (int) ($metrics['total_trades'] ?? 0);
            $netProfitPercent = (float) ($metrics['return_on_initial_capital'] ?? 0);
            $mappedMetrics = [
                'net_profit' => (float) ($metrics['total_profit'] ?? 0),
                'gross_profit' => (float) ($metrics['best_year_total'] ?? 0),
                'gross_loss' => (float) ($metrics['worst_year_total'] ?? 0),
                'max_drawdown' => (float) ($metrics['max_drawdown'] ?? 0),
                'avg_winning_trade' => 0,
                'avg_losing_trade' => 0,
                'largest_winning_trade' => (float) ($metrics['best_trade'] ?? 0),
                'largest_losing_trade' => (float) ($metrics['worst_trade'] ?? 0),
                'capital_needed' => (float) ($metrics['capital_needed'] ?? 0),
                'net_profit_percent' => $netProfitPercent,
                'win_rate' => (float) ($metrics['win_rate'] ?? 0),
                'profit_factor' => (float) ($metrics['profit_factor'] ?? 0),
                'max_drawdown_percent' => (float) ($metrics['max_drawdown_percent'] ?? 0),
                'total_trades' => $totalTrades,
                'winning_trades' => (int) ($metrics['winning_trades'] ?? 0),
                'losing_trades' => (int) ($metrics['losing_trades'] ?? 0),
                'max_drawdown_date' => $metrics['max_drawdown_date'] ?? null,
                'avg_trade_percent' => $totalTrades > 0 ? ($netProfitPercent / $totalTrades) : 0.0,
            ];

            return response()->json([
                'success' => true,
                'data' => [
                    'strategy' => [
                        'id' => $bot->id,
                        'name' => $bot->public_title ?: $bot->name,
                        'slug' => $bot->public_slug,
                        'url' => route('public-bots.show', $bot->public_slug),
                        'backtest_start_date' => $metrics['backtest_from_date'] ?? null,
                        'backtest_end_date' => $metrics['backtest_to_date'] ?? null,
                    ],
                    'config' => $config,
                    'metrics' => $mappedMetrics
                ]
            ]);
        } catch (\RuntimeException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        } catch (\Throwable $e) {
            \Log::error('Marketplace bot metrics calculation error: ' . $e->getMessage(), [
                'trace' => $e->getTraceAsString()
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'Failed to calculate Marketplace bot metrics.',
            ], 500);
        } finally {
            if ($outputBufferStarted && ob_get_level() > 0) {
                ob_end_clean();
            }
        }
    }

    /**
     * Get strategy details (slug and name) for info text
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function getStrategyDetails(
        Request $request,
        MarketplaceAvailabilityService $marketplaceAvailability
    )
    {
        $validated = $request->validate([
            'strategy_id' => 'required|integer',
        ]);

        $bot = $this->marketplaceBotForAnalyzer(
            $request,
            $marketplaceAvailability,
            (int) $validated['strategy_id']
        );

        return response()->json([
            'success' => true,
            'data' => [
                'id' => $bot->id,
                'name' => $bot->public_title ?: $bot->name,
                'slug' => $bot->public_slug,
                'url' => route('public-bots.show', $bot->public_slug),
            ],
        ]);
    }

    private function marketplaceBotForAnalyzer(
        Request $request,
        MarketplaceAvailabilityService $marketplaceAvailability,
        int $botId
    ): Bot {
        abort_unless($marketplaceAvailability->isEnabledByAdmin(), 404);

        return $marketplaceAvailability->eligibleBotsForRequest($request)->findOrFail($botId);
    }


    /**
     * Check TradingView username status
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function checkUsername(Request $request)
    {
        $request->validate([
            'username' => ['required', 'string', 'regex:/^[A-Za-z0-9_]{3,30}$/']
        ]);

        // Check if user is authenticated
        if (!auth()->check()) {
            return response()->json([
                'success' => false,
                'message' => 'Please login to check your username status.',
                'action' => 'login'
            ]);
        }

        $user = auth()->user();

        // Check if user is subscribed
        if (!$user->isSubscribed() || !$user->subscription->isActive()) {
            return response()->json([
                'success' => false,
                'message' => 'You need an active subscription to submit your TradingView username.',
                'action' => 'subscribe'
            ]);
        }

        // Check if username exists in database
        $tradingviewUsername = \App\Models\TradingviewUsername::where('username', $request->username)
            ->where('user_id', $user->id)
            ->first();

        if (!$tradingviewUsername) {
            return response()->json([
                'success' => false,
                'message' => 'Username not found. Please submit it first from your dashboard.',
                'action' => 'not_found'
            ]);
        }

        // Return status with user info
        $statusLabels = [
            1 => 'Pending',
            2 => 'Approved',
            3 => 'Declined',
            4 => 'Removed',
            5 => 'Partial',
            6 => 'Expired',
        ];

        $statusMessages = [
            1 => 'Your username is pending admin approval. You will be notified once it is reviewed.',
            2 => 'Your username has been approved! You can now access the strategies included in your plan.',
            3 => 'Your username request was declined. Please contact support for more information.',
            4 => 'Your username access has been removed. Please contact support if you believe this is an error.',
            5 => 'Your username has partial access. Some strategies are available while others are pending approval.',
            6 => 'Your subscription access expired. Restore billing to reactivate this TradingView username.',
        ];

        return response()->json([
            'success' => true,
            'data' => [
                'username' => $tradingviewUsername->username,
                'status' => $tradingviewUsername->status,
                'status_label' => $statusLabels[$tradingviewUsername->status] ?? 'Unknown',
                'status_message' => $statusMessages[$tradingviewUsername->status] ?? 'Status information unavailable.',
                'created_at' => $tradingviewUsername->created_at->format('M d, Y'),
                'user' => [
                    'name' => $user->name,
                    'email' => $user->email,
                    'avatar' => $user->avatar ? asset($user->avatar) : null
                ],
                'subscription' => [
                    'plan_name' => $user->subscription->plan->name ?? 'N/A',
                    'status' => $user->subscription->isActive() ? 'Active' : 'Inactive'
                ]
            ]
        ]);
    }

    /**
     * Get current user's username status for initial page load
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function getUsernameStatus()
    {
        // Check if user is authenticated
        if (!auth()->check()) {
            return response()->json([
                'success' => false,
                'has_username' => false
            ]);
        }

        $user = auth()->user();

        // Check if user is subscribed
        if (!$user->isSubscribed() || !$user->subscription->isActive()) {
            return response()->json([
                'success' => false,
                'has_username' => false,
                'message' => 'No active subscription'
            ]);
        }

        // Get the most recent username
        $tradingviewUsername = \App\Models\TradingviewUsername::where('user_id', $user->id)
            ->whereIn('status', [1, 2, 5, 6]) // Pending, Approved, Partial, or Expired
            ->orderBy('created_at', 'desc')
            ->first();

        if (!$tradingviewUsername) {
            return response()->json([
                'success' => true,
                'has_username' => false
            ]);
        }

        $statusLabels = [
            1 => 'Pending',
            2 => 'Approved',
            3 => 'Declined',
            4 => 'Removed',
            5 => 'Partial',
            6 => 'Expired',
        ];

        return response()->json([
            'success' => true,
            'has_username' => true,
            'data' => [
                'username' => $tradingviewUsername->username,
                'status' => $tradingviewUsername->status,
                'status_label' => $statusLabels[$tradingviewUsername->status] ?? 'Unknown'
            ]
        ]);
    }

    /**
     * Display the public affiliate program page
     *
     * @return \Illuminate\View\View
     */
    public function affiliates(AffiliateSettingsService $affiliateSettingsService, PlanDisplayService $planDisplayService)
    {
        return view('landing.pages.affiliates', [
            'affiliateProgram' => $affiliateSettingsService->all(),
            'estimatorPlans' => $planDisplayService->getAffiliateEstimatorPlans(),
            'payoutMethodLabels' => $affiliateSettingsService->payoutMethodLabels(),
            'referralUrl' => auth()->check()
                ? app(ReferralCodeService::class)->referralUrlForUser(auth()->user())
                : url('/r/example'),
        ]);
    }

    public function affiliateTerms(AffiliateSettingsService $affiliateSettingsService)
    {
        return view('landing.pages.affiliate-terms', [
            'affiliateProgram' => $affiliateSettingsService->all(),
            'payoutMethodLabels' => $affiliateSettingsService->payoutMethodLabels(),
        ]);
    }

    /**
     * Display About Us page
     *
     * @return \Illuminate\View\View
     */
    public function about()
    {
        return view('landing.pages.about');
    }

    /**
     * Display Terms of Service page
     *
     * @return \Illuminate\View\View
     */
    public function terms()
    {
        return view('landing.pages.terms');
    }

    /**
     * Display Privacy Policy page
     *
     * @return \Illuminate\View\View
     */
    public function privacy()
    {
        return view('landing.pages.privacy');
    }

    /**
     * Display Refund Policy page
     *
     * @return \Illuminate\View\View
     */
    public function refund()
    {
        return view('landing.pages.refund');
    }

    /**
     * Display Disclaimer page
     *
     * @return \Illuminate\View\View
     */
    public function disclaimer()
    {
        return view('landing.pages.disclaimer');
    }

    private function normalizeTimeframeLabel(?string $timeframe): ?string
    {
        if (!$timeframe) {
            return null;
        }

        $normalized = strtoupper(preg_replace('/\s+/', '', trim($timeframe)));

        return match ($normalized) {
            'DAILY', 'DAY' => '1D',
            'WEEKLY', 'WEEK' => '1W',
            'MONTHLY', 'MONTH' => '1MO',
            'HOURLY', 'HOUR' => '1H',
            default => $normalized,
        };
    }

    private function timeframeSortValue(string $timeframe): int
    {
        if (preg_match('/^(\d+)(M|H|D|W|MO)$/', strtoupper($timeframe), $matches)) {
            $value = (int) $matches[1];
            $unit = $matches[2];

            $multiplier = match ($unit) {
                'M' => 1,
                'H' => 60,
                'D' => 1440,
                'W' => 10080,
                'MO' => 43200,
                default => PHP_INT_MAX,
            };

            return $value * $multiplier;
        }

        return PHP_INT_MAX;
    }
}
