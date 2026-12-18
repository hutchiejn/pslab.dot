<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Services\TradingBots\BotWebhookService;
use Illuminate\Http\Request;

class TradingViewBotWebhookController extends Controller
{
    public function handle(string $webhookToken, Request $request, BotWebhookService $webhookService)
    {
        $result = $webhookService->handle($webhookToken, $request);

        return response()->json($result['body'], $result['http_status']);
    }
}
