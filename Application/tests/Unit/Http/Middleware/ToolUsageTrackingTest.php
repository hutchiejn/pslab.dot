<?php

namespace Tests\Unit\Http\Middleware;

use App\Http\Middleware\ToolUsageTracking;
use App\Services\FingerprintService;
use App\Services\ToolAuthenticationService;
use App\Services\TradingviewToolDomainService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Tests\TestCase;

class ToolUsageTrackingTest extends TestCase
{
    public function test_admin_bypass_flow_returns_json_without_crashing(): void
    {
        $fingerprintService = $this->createMock(FingerprintService::class);
        $fingerprintService->expects($this->once())
            ->method('logUsage');

        $toolAuthenticationService = $this->createMock(ToolAuthenticationService::class);
        $toolAuthenticationService->expects($this->once())
            ->method('userId')
            ->willReturn(null);
        $toolAuthenticationService->expects($this->once())
            ->method('isAuthenticated')
            ->willReturn(true);
        $toolAuthenticationService->expects($this->once())
            ->method('shouldBypassUsageLimits')
            ->willReturn(true);
        $toolAuthenticationService->expects($this->once())
            ->method('unlimitedUsageInfo')
            ->willReturn([
                'allowed' => true,
                'remaining' => -1,
                'limit' => -1,
                'used' => 0,
                'reason' => 'admin_unlimited',
                'reset_time' => now()->endOfDay()->toIso8601String(),
            ]);

        $toolDomainService = $this->createMock(TradingviewToolDomainService::class);

        $middleware = new ToolUsageTracking(
            $fingerprintService,
            $toolAuthenticationService,
            $toolDomainService
        );

        $request = Request::create('/tools/tradingview-strategy-tester/upload', 'POST');
        $request->setRouteResolver(function () {
            return new Route('POST', 'tools/tradingview-strategy-tester/upload', [
                'uses' => 'GlobalController@tradingviewAnalyzerUpload',
            ]);
        });

        $response = $middleware->handle(
            $request,
            fn () => response()->json(['success' => true]),
            'tradingview-analyzer'
        );

        $this->assertInstanceOf(JsonResponse::class, $response);

        $payload = $response->getData(true);

        $this->assertTrue($payload['success']);
        $this->assertSame(-1, $payload['usage_info']['remaining']);
        $this->assertSame(-1, $payload['usage_info']['limit']);
    }
}
