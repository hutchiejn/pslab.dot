<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Services\Telegram\TelegramConfigurationService;
use App\Services\Telegram\TelegramPairingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TelegramWebhookController extends Controller
{
    public function handle(
        Request $request,
        TelegramPairingService $pairingService,
        TelegramConfigurationService $configuration
    ): JsonResponse
    {
        if (!$configuration->enabled()) {
            return response()->json(['ok' => true]);
        }

        $message = $request->input('message');

        if (!is_array($message)) {
            return response()->json(['ok' => true]);
        }

        $chat = $message['chat'] ?? null;
        $from = $message['from'] ?? null;
        $text = $message['text'] ?? null;

        if (!is_array($chat)
            || !is_array($from)
            || ($chat['type'] ?? null) !== 'private'
            || ($from['is_bot'] ?? false) === true
            || !is_string($text)
            || !preg_match('/^\/start(?:@[A-Za-z0-9_]+)?\s+([A-Za-z0-9_-]{43})$/D', trim($text), $matches)) {
            return response()->json(['ok' => true]);
        }

        $telegramUserId = $this->positiveInteger($from['id'] ?? null);
        $telegramChatId = $this->positiveInteger($chat['id'] ?? null);

        if ($telegramUserId === null || $telegramChatId === null) {
            return response()->json(['ok' => true]);
        }

        $pairingService->consume(
            $matches[1],
            $telegramUserId,
            $telegramChatId,
            is_string($from['username'] ?? null) ? $from['username'] : null
        );

        return response()->json(['ok' => true]);
    }

    protected function positiveInteger(mixed $value): ?int
    {
        if (!is_int($value) && !(is_string($value) && ctype_digit($value))) {
            return null;
        }

        $value = (int) $value;

        return $value > 0 ? $value : null;
    }
}
