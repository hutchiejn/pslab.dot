<?php

namespace App\Http\Middleware;

use App\Services\Impersonation\ImpersonationService;
use Closure;
use Illuminate\Http\Request;

class BlockExchangeAccountAccessForImpersonation
{
    public function __construct(private ImpersonationService $impersonationService)
    {
    }

    public function handle(Request $request, Closure $next)
    {
        if (!$this->impersonationService->isImpersonating($request)) {
            return $next($request);
        }

        toastr()->error('Exchange API access is disabled while impersonating a user.');

        return redirect()->route('user.dashboard.index');
    }
}

