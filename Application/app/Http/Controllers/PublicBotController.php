<?php

namespace App\Http\Controllers;

use App\Models\Bot;
use App\Models\Exchange;
use App\Models\Plan;
use App\Services\TradingBots\BotPlanAccessService;
use App\Services\TradingBots\BotShareService;
use App\Services\TradingBots\MarketplaceAvailabilityService;
use App\Services\TradingBots\PublicBotCopierService;
use App\Services\TradingBots\PublicBotPerformanceService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class PublicBotController extends Controller
{
    public function index(Request $request, MarketplaceAvailabilityService $marketplaceAvailability)
    {
        $activePlanId = $marketplaceAvailability->activePlanIdForRequest($request);

        $bots = $marketplaceAvailability->listedBotsForRequest($request)
            ->with(['user', 'exchangeApiKey.exchange', 'activePosition'])
            ->withCount(['activeCopiers', 'syntheticCopiers'])
            ->withSum('importedTrades as tradingview_imported_pnl', 'net_pnl_usdt')
            ->withCount([
                'importedTrades as tradingview_imported_trades_count',
                'importedTrades as tradingview_imported_wins_count' => fn ($query) => $query->where('net_pnl_usdt', '>', 0),
                'importedTrades as tradingview_imported_losses_count' => fn ($query) => $query->where('net_pnl_usdt', '<', 0),
            ])            ->when($request->filled('search'), function ($query) use ($request) {
                $search = trim((string) $request->query('search'));
                $query->where(function ($query) use ($search) {
                    $query->where('public_title', 'like', "%{$search}%")
                        ->orWhere('name', 'like', "%{$search}%")
                        ->orWhere('symbol', 'like', "%{$search}%")
                        ->orWhere('public_description', 'like', "%{$search}%");
                });
            })
            ->when($request->filled('exchange'), function ($query) use ($request) {
                $query->whereHas('exchangeApiKey', fn ($query) => $query->where('exchange_id', $request->integer('exchange')));
            })
            ->when($request->filled('bot_type'), fn ($query) => $query->where('bot_type', $request->query('bot_type')))
            ->when(
                $request->query('sort') === 'top_performance',
                fn ($query) => $query->orderByRaw(
                    '(COALESCE(bots.cumulative_pnl, 0) + COALESCE(tradingview_imported_pnl, 0)) DESC'
                )
            )
            ->when(
                $request->query('sort') === 'most_copied',
                fn ($query) => $query->orderByRaw(
                    '(COALESCE(active_copiers_count, 0) + COALESCE(synthetic_copiers_count, 0)) DESC'
                )
            )
            ->when(!in_array($request->query('sort'), ['top_performance', 'most_copied'], true), fn ($query) => $query->latest('id'))
            ->paginate(12);

        $exchanges = Exchange::query()
            ->whereHas('apiKeys.bots', fn ($query) => $query->marketplaceListedForPlan($activePlanId))
            ->orderBy('name')
            ->get();

        $botTypes = $marketplaceAvailability->listedBotsForRequest($request)
            ->select('bot_type')
            ->distinct()
            ->orderBy('bot_type')
            ->pluck('bot_type')
            ->filter()
            ->values();

        return view('public-bots.index', compact('bots', 'exchanges', 'botTypes'));
    }

    public function show(
        Request $request,
        string $slug,
        PublicBotPerformanceService $publicBotPerformanceService,
        PublicBotCopierService $publicBotCopierService,
        MarketplaceAvailabilityService $marketplaceAvailability
    ) {
        $bot = $this->publicBot($slug, $request, $marketplaceAvailability);

        
        $canViewPublicMetrics = $bot->canShowPublicMetricsTo($request->user());
        $publicBotPerformance = $canViewPublicMetrics
            ? $publicBotPerformanceService->data($bot)
            : [];
        $publicCopierSummary = $publicBotCopierService->summaryForParent($bot);
        $publicAccessPlanIds = $bot->getPublicAccessPlanIds();
        $publicAccessAllPlans = $bot->isPublicAccessAvailableToAllPlans();

        $publicAccessPlans = Plan::visible()
            ->when(
                !$publicAccessAllPlans,
                fn ($query) => $query->whereIn('id', $publicAccessPlanIds)
            )
            ->orderBy('price')
            ->orderBy('interval')
            ->orderBy('name')
            ->get();

        $relatedBots = $marketplaceAvailability->listedBotsForRequest($request)
            ->with(['exchangeApiKey.exchange'])
            ->withCount(['activeCopiers', 'syntheticCopiers'])
            ->whereKeyNot($bot->id)
            ->where('symbol', $bot->symbol)
            ->latest('id')
            ->limit(3)
            ->get();

        return view('public-bots.show', compact(
            'bot',
            'relatedBots',
            'publicBotPerformance',
            'publicCopierSummary',
            'publicAccessPlans',
            'publicAccessAllPlans'
        ));
    }

    /**
     * Return a privacy-safe, non-cacheable fragment for the public Copiers tab.
     * Raw User and BotCopier models never leave PublicBotCopierService.
     */
    public function copiers(
        Request $request,
        string $slug,
        PublicBotCopierService $publicBotCopierService,
        MarketplaceAvailabilityService $marketplaceAvailability
    ) {
        $bot = $this->publicBot($slug, $request, $marketplaceAvailability);
        $copiers = $publicBotCopierService->paginateForParent($bot);

        return response()
            ->view('public-bots.partials.copiers-list', compact('copiers'))
            ->withHeaders([
                'Cache-Control' => 'private, no-store, max-age=0',
                'Pragma' => 'no-cache',
                'X-Robots-Tag' => 'noindex, nofollow',
                'Referrer-Policy' => 'no-referrer',
            ]);
    }

    public function copy(
        Request $request,
        string $slug,
        BotShareService $shareService,
        BotPlanAccessService $planAccess,
        MarketplaceAvailabilityService $marketplaceAvailability
    ) {
        $user = $request->user();
        $bot = $this->publicBot($slug, $request, $marketplaceAvailability, requireActive: true);

        if (!$user->isSubscribed() || !$user->subscription->isActive()) {
            toastr()->error('An active subscription is required to copy trades.');

            return redirect()->route('pricing');
        }

        try {
            $planAccess->assertPublicBotAccessAllowed($user, $bot);
            $planAccess->assertCanRunAdditionalBot($user);
            $share = $shareService->marketplaceShare($bot);
        } catch (ValidationException $e) {
            toastr()->error(collect($e->errors())->flatten()->first() ?: 'Unable to copy this bot.');

            return back()
                ->withErrors($e->errors())
                ->with('error', collect($e->errors())->flatten()->first());
        }

        return redirect()->route('copy-trade.show', $share->share_code);
    }

    // Legacy /bots/public URLs redirect to the canonical Marketplace URLs.
    public function redirectLegacyIndex()
    {
        return redirect()->route('public-bots.index', [], 301);
    }

    public function redirectLegacyShow(string $slug)
    {
        return redirect()->route('public-bots.show', ['slug' => $slug], 301);
    }
    private function publicBot(
        string $slug,
        Request $request,
        MarketplaceAvailabilityService $marketplaceAvailability,
        bool $requireActive = false
    ): Bot {
        $query = $requireActive
            ? $marketplaceAvailability->eligibleBotsForRequest($request)
            : $marketplaceAvailability->listedBotsForRequest($request);

        return $query
            ->with(['user', 'exchangeApiKey.exchange', 'activePosition'])
            ->withCount(['activeCopiers', 'syntheticCopiers'])
            ->where('public_slug', $slug)
            ->firstOrFail();
    }
}
