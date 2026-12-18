<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class LegacyScriptsFrontendDisabled
{
    /**
     * Keep legacy named routes available to backend code while retiring their public frontend.
     */
    public function handle(Request $request, Closure $next)
    {
        abort(404);
    }
}
