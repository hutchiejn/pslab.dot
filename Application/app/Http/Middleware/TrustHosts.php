<?php

namespace App\Http\Middleware;

use App\Services\TradingviewToolDomainService;
use Illuminate\Http\Middleware\TrustHosts as Middleware;

class TrustHosts extends Middleware
{
    /**
     * Get the host patterns that should be trusted.
     *
     * @return array
     */
    public function hosts()
    {
        $hosts = [
            $this->allSubdomainsOfApplicationUrl(),
        ];

        $customHost = app(TradingviewToolDomainService::class)->getCustomHost();
        if ($customHost) {
            $hosts[] = '^' . preg_quote($customHost, '/') . '$';
        }

        return $hosts;
    }
}
