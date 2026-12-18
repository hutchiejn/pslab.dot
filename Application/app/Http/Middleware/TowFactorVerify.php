<?php

namespace App\Http\Middleware;

use App\Services\Impersonation\ImpersonationService;
use App\Services\TwoFactorTrustedDeviceService;
use Auth;
use Closure;
use Illuminate\Http\Request;

class TowFactorVerify
{
    /**
     * Handle an incoming request.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure(\Illuminate\Http\Request): (\Illuminate\Http\Response|\Illuminate\Http\RedirectResponse)  $next
     * @return \Illuminate\Http\Response|\Illuminate\Http\RedirectResponse
     */
    public function handle(Request $request, Closure $next)
    {
        if (app(ImpersonationService::class)->isImpersonating($request)) {
            return $next($request);
        }

        if (Auth::check() && authUser()->google2fa_status && !$request->session()->has('2fa') &&
            session('2fa') != authUser()->id &&
            !app(TwoFactorTrustedDeviceService::class)->isTrusted($request, authUser())) {
            return redirect()->route('2fa.verify');
        }
        return $next($request);
    }
}
