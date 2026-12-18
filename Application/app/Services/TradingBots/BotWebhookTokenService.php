<?php

namespace App\Services\TradingBots;

use App\Models\Bot;
use App\Models\BotHistory;
use Illuminate\Support\Str;

class BotWebhookTokenService
{
    public function issuePrimaryToken(): string
    {
        do {
            $token = Str::random(32);
            $hash = $this->hashToken($token);
        } while (Bot::query()->where('webhook_token_hash', $hash)->exists());

        return $token;
    }

    public function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    public function rotate(Bot $bot): Bot
    {
        $bot->forceFill([
            'webhook_url' => $this->issuePrimaryToken(),
            'status' => $bot->status,
            'webhook_connection_status' => $bot->webhook_connection_status,
            'webhook_verified_at' => $bot->webhook_verified_at,
            'admin_activated_at' => $bot->admin_activated_at,
        ])->save();

        BotHistory::query()->create([
            'bot_id' => $bot->id,
            'bot_position_id' => null,
            'bot_webhook_event_id' => null,
            'type' => 'security',
            'name' => 'webhook_token_rotated',
            'description' => 'Webhook token rotated. Previous webhook URL was invalidated immediately. Update TradingView alerts with the new webhook URL before sending more trading alerts.',
            'pnl' => null,
        ]);

        return $bot->fresh(['exchangeApiKey', 'activePosition']);
    }
}
