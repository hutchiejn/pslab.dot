<?php

namespace App\Http\Middleware;

use App\Services\ToolAnalyticsService;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RecordToolAnalytics
{
    public function __construct(private readonly ToolAnalyticsService $analytics) {}

    public function handle(Request $request, Closure $next): Response
    {
        $analytics = $this->analytics;
        $response = $next($request);
        if ($response->getStatusCode() !== 200) {
            return $response;
        }
        $route = $request->route();
        if (!$route) {
            return $response;
        }
        if ($request->isMethod('GET') && str_contains((string) $response->headers->get('Content-Type'), 'text/html')) {
            $purpose = strtolower((string) ($request->header('Sec-Purpose') ?? $request->header('Purpose')));
            if (!str_contains($purpose, 'prefetch') && !str_contains($purpose, 'prerender')) {
                $tool = $analytics->pageTool($route->getName(), $route->parameter('tool'));
                if ($tool !== null) {
                    $analytics->record($tool, ToolAnalyticsService::VIEW);
                }
            }
        } elseif ($request->isMethod('POST') && $response instanceof JsonResponse) {
            $tool = $analytics->actionTool($route->getName());
            if ($tool !== null && ($response->getData(true)['success'] ?? false) === true) {
                $analytics->record($tool, ToolAnalyticsService::ACTION);
            }
        }
        return $response;
    }
}
