<?php

namespace App\Http\Middleware;

use App\Services\TradingviewToolDomainService;
use Closure;
use Illuminate\Http\Request;

class AllowTradingviewToolOrigin
{
    public function __construct(
        protected TradingviewToolDomainService $toolDomainService
    ) {
    }

    public function handle(Request $request, Closure $next)
    {
        $origin = $request->headers->get('Origin');

        if (!$origin || !$this->toolDomainService->requestOriginMatchesCustomDomain($request)) {
            return $next($request);
        }

        $headers = [
            'Access-Control-Allow-Origin' => $origin,
            'Access-Control-Allow-Credentials' => 'true',
            'Access-Control-Allow-Methods' => 'GET, POST, OPTIONS',
            'Access-Control-Allow-Headers' => 'Content-Type, X-Fingerprint, X-Tool-Auth-Token, X-Requested-With, X-CSRF-TOKEN, Accept, Origin',
            'Vary' => 'Origin',
        ];

        if ($request->isMethod('OPTIONS')) {
            return response('', 204)->withHeaders($headers);
        }

        $response = $next($request);

        foreach ($headers as $key => $value) {
            $response->headers->set($key, $value);
        }

        return $response;
    }
}
