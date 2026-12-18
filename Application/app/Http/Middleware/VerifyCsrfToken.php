<?php

namespace App\Http\Middleware;

use Illuminate\Foundation\Http\Middleware\PreventRequestForgery as Middleware;

class VerifyCsrfToken extends Middleware
{
    /**
     * The URIs that should be excluded from CSRF verification.
     *
     * @var array
     */
    protected $except = [
        'stripe/webhook',
        'webhooks/tradingview/*',
        'logout/bridge',
        'tools/tradingview-strategy-tester/upload',
        'tools/tradingview-strategy-tester/calculate',
        'tools/tradingview-strategy-tester/render',
    ];
}
