<?php

namespace App\Http\Middleware;

use App\Services\TradingviewToolDomainService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class RedirectIfAuthenticated
{
    /**
     * Handle an incoming request.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure  $next
     * @param  string|null  ...$guards
     * @return mixed
     */
    public function handle(Request $request, Closure $next, ...$guards)
    {
        $guards = empty($guards) ? [null] : $guards;

        foreach ($guards as $guard) {
            if (Auth::guard($guard)->check()) {
                $returnTo = app(TradingviewToolDomainService::class)
                    ->resolveSafeReturnUrl($request->query('return_to'));

                if ($returnTo) {
                    return redirect()->away(
                        app(TradingviewToolDomainService::class)->buildAuthenticatedReturnUrl($returnTo, (int) Auth::id())
                    );
                }

                return redirect()->route('user.dashboard.index');
            }
        }

        return $next($request);
    }
}
