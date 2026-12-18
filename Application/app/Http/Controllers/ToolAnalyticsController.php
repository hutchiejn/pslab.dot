<?php

namespace App\Http\Controllers;

use App\Services\ToolAnalyticsService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class ToolAnalyticsController extends Controller
{
    public function store(Request $request, ToolAnalyticsService $analytics): Response
    {
        $tool = $request->input('tool');
        abort_unless(is_string($tool) && array_key_exists($tool, config('crypto-tools', [])), 422);
        // Only client-side tool actions use this endpoint. No input values are accepted or stored.
        abort_unless($request->input('event') === 'completed', 422);
        return response()->noContent($analytics->record($tool, ToolAnalyticsService::ACTION) ? 204 : 503);
    }
}
