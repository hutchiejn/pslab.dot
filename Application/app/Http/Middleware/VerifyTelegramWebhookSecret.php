<?php

namespace App\Http\Middleware;

use App\Services\Telegram\TelegramConfigurationService;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerifyTelegramWebhookSecret
{
    public function __construct(private TelegramConfigurationService $configuration)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $expected = $this->configuration->webhookSecret() ?? '';
        $provided = trim((string) $request->header('X-Telegram-Bot-Api-Secret-Token'));

        if ($expected === ''
            || $provided === ''
            || !hash_equals(hash('sha256', $expected), hash('sha256', $provided))) {
            return new JsonResponse(['ok' => false], 403);
        }

        return $next($request);
    }
}
