<?php

namespace App\Http\Middleware;

use App\Models\Bot;
use App\Models\BotHistory;
use App\Services\TradingBots\BotWebhookTokenService;
use App\Services\TradingBots\BotSettingsService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\IpUtils;

class TradingViewWebhookMiddleware
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $settings = app(BotSettingsService::class);

        if ($settings->bool('webhook_ip_whitelist_enabled')) {
            $clientIp = (string) $request->ip();
            $allowedCidrs = $settings->tradingViewAllowedCidrs();

            if (!empty($allowedCidrs)) {
                $isAllowed = collect($allowedCidrs)->contains(fn ($cidr) => IpUtils::checkIp($clientIp, $cidr));

                if (!$isAllowed) {
                    $this->recordBlockedAttempt($request, $clientIp);

                    Log::warning('TradingView webhook blocked from unauthorized IP.', [
                        'ip' => $clientIp,
                    ]);

                    return response()->json([
                        'success' => false,
                        'status' => 'failed',
                        'message' => 'Unauthorized IP address.',
                    ], 403);
                }
            }
        }

        return $next($request);
    }

    protected function recordBlockedAttempt(Request $request, string $clientIp): void
    {
        $bot = $this->resolveBotFromToken($request);

        if (!$bot) {
            return;
        }

        BotHistory::create([
            'bot_id' => $bot->id,
            'bot_position_id' => null,
            'bot_webhook_event_id' => null,
            'type' => 'alert',
            'name' => 'alert_failed',
            'description' => 'Rejected webhook attempt [request_ip: ' . $clientIp . ']: Unauthorized IP address.',
            'pnl' => null,
        ]);
    }

    protected function resolveBotFromToken(Request $request): ?Bot
    {
        $token = trim((string) $request->route('webhookToken'));

        if ($token === '') {
            return null;
        }

        if ($request->routeIs('tradingview-bots.webhook.legacy')) {
            return Bot::query()->where('hash', $token)->first();
        }

        $hash = app(BotWebhookTokenService::class)->hashToken($token);

        return Bot::query()->where('webhook_token_hash', $hash)->first();
    }
}
