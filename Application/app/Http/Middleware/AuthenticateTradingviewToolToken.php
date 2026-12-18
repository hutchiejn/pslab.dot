<?php

namespace App\Http\Middleware;

use App\Services\TradingviewToolDomainService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AuthenticateTradingviewToolToken
{
    public function __construct(
        protected TradingviewToolDomainService $toolDomainService
    ) {
    }

    public function handle(Request $request, Closure $next)
    {
        if (!Auth::check()) {
            $token = $request->headers->get('X-Tool-Auth-Token')
                ?: $request->query('tv_auth')
                ?: $request->input('tv_auth');

            $userId = $this->toolDomainService->resolveAuthBridgeUserId($token, $request);

            if ($userId) {
                Auth::onceUsingId($userId);
            }
        }

        return $next($request);
    }
}
