<?php

namespace App\Http\Middleware;

use App\Services\TradingBots\MarketplaceAvailabilityService;
use Closure;
use Illuminate\Http\Request;

class EnsureMarketplaceAvailable
{
    public function __construct(private MarketplaceAvailabilityService $marketplaceAvailability)
    {
    }

    public function handle(Request $request, Closure $next)
    {
        abort_unless($this->marketplaceAvailability->isAvailableForRequest($request), 404);

        return $next($request);
    }
}
