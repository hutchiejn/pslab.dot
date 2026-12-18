<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use App\Services\FingerprintService;
use App\Services\ToolAuthenticationService;
use App\Services\TradingviewToolDomainService;
use Symfony\Component\HttpFoundation\Response;

/**
 * Middleware to track and limit tool usage based on fingerprint
 * 
 * Usage limits (configurable via .env):
 * - Free anonymous: TOOL_GUEST_LIMIT (default: 3 uses per day)
 * - Free authenticated: TOOL_LOGGED_LIMIT (default: 10 uses per day)
 * - Subscribed: Unlimited
 * 
 * Resets daily at midnight
 */
class ToolUsageTracking
{
    protected FingerprintService $fingerprintService;
    protected ToolAuthenticationService $toolAuthenticationService;
    protected TradingviewToolDomainService $toolDomainService;

    public function __construct(
        FingerprintService $fingerprintService,
        ToolAuthenticationService $toolAuthenticationService,
        TradingviewToolDomainService $toolDomainService
    ) {
        $this->fingerprintService = $fingerprintService;
        $this->toolAuthenticationService = $toolAuthenticationService;
        $this->toolDomainService = $toolDomainService;
    }

    public function handle(Request $request, Closure $next, string $toolName): Response
    {
        $fingerprintHash = $request->header('X-Fingerprint');
        $userId = $this->toolAuthenticationService->userId();
        $isAuthenticated = $this->toolAuthenticationService->isAuthenticated();

        // Check if fingerprint is blocked
        if ($fingerprintHash && $this->fingerprintService->isBlocked($fingerprintHash)) {
            return response()->json([
                'success' => false,
                'error' => 'access_blocked',
                'message' => 'Your access has been blocked due to suspicious activity. Please contact support.',
            ], 403);
        }

        if (!$isAuthenticated && $this->toolDomainService->shouldRequireLoginForCustomDomain($request, $toolName)) {
            $returnTo = $this->toolDomainService->getCustomTesterUrl();

            return response()->json([
                'success' => false,
                'error' => 'login_required',
                'message' => 'Please sign in or create an account on the main site to use the TradingView Strategy Tester.',
                'auth_urls' => [
                    'login' => $this->toolDomainService->buildLoginUrl($returnTo),
                    'register' => $this->toolDomainService->buildRegisterUrl($returnTo),
                    'home' => $this->toolDomainService->getMainHomeUrl(),
                ],
            ], 401);
        }

        // Check usage limits
        $limitCheck = $this->toolAuthenticationService->shouldBypassUsageLimits()
            ? $this->toolAuthenticationService->unlimitedUsageInfo()
            : $this->fingerprintService->checkUsageLimit(
                $toolName,
                $fingerprintHash,
                $userId
            );

        if (!($limitCheck['allowed'] ?? false)) {
            $message = $this->getUsageLimitMessage($limitCheck, $userId, $toolName);
            
            return response()->json([
                'success' => false,
                'error' => 'usage_limit_exceeded',
                'message' => $message,
                'remaining_attempts' => $limitCheck['remaining'] ?? 0,
                'limit_info' => [
                    'limit' => $limitCheck['limit'] ?? 0,
                    'used' => $limitCheck['used'] ?? 0,
                    'remaining' => $limitCheck['remaining'] ?? 0,
                    'reset_time' => now()->endOfDay()->toIso8601String(),
                ],
            ], 429);
        }

        // Record fingerprint if provided
        if ($fingerprintHash) {
            $fingerprintData = $request->input('fingerprint_data');
            $this->fingerprintService->recordFingerprint(
                $fingerprintHash,
                $fingerprintData,
                $userId
            );

            // Check for abuse patterns
            $abuseReason = $this->fingerprintService->detectAbusePatterns($fingerprintHash);
            if ($abuseReason) {
                \Log::warning("Potential abuse detected for fingerprint {$fingerprintHash}: {$abuseReason}");
                
                // Auto-block if severe abuse detected
                if (str_contains($abuseReason, 'Systematic')) {
                    $fingerprint = \App\Models\BrowserFingerprint::where('fingerprint_hash', $fingerprintHash)->first();
                    if ($fingerprint) {
                        $fingerprint->block($abuseReason);
                    }
                }
            }
        }

        // Log the usage
        $this->fingerprintService->logUsage(
            $toolName,
            $request->route()->getActionMethod(),
            $fingerprintHash,
            $userId,
            $this->sanitizeRequestData($request)
        );

        // Add usage info to response
        $response = $next($request);
        
        if ($response instanceof \Illuminate\Http\JsonResponse) {
            $data = $response->getData(true);
            $data['usage_info'] = [
                'remaining' => $limitCheck['remaining'] ?? 0,
                'limit' => $limitCheck['limit'] ?? 0,
                'reset_time' => now()->endOfDay()->toIso8601String(),
            ];
            $response->setData($data);
        }

        return $response;
    }

    protected function getUsageLimitMessage(array $limitCheck, ?int $userId, string $toolName): string
    {
        if (!$userId) {
            return sprintf(
                'You have reached your daily limit of %d free uses. Please log in to get %d uses per day, or subscribe for unlimited access.',
                $limitCheck['limit'],
                (int) config('app.tool_logged_limit', 10)
            );
        }

        return sprintf(
            'You have reached your daily limit of %d uses. Upgrade to a subscription for unlimited access. Limit resets at midnight.',
            $limitCheck['limit']
        );
    }

    protected function sanitizeRequestData(Request $request): array
    {
        // Only log non-sensitive data
        return [
            'method' => $request->method(),
            'path' => $request->path(),
            'has_file' => $request->hasFile('excel_file'),
        ];
    }
}
