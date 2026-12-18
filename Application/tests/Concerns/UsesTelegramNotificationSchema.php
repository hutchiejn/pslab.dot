<?php

namespace Tests\Concerns;

use App\Models\TelegramConnection;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Schema;

trait UsesTelegramNotificationSchema
{
    use UsesMinimalTradingBotSchema;

    protected function bootTelegramNotificationSchema(): void
    {
        $this->bootMinimalTradingBotSchema();

        Config::set('services.telegram', [
            'enabled' => true,
            'token' => 'test-bot-token',
            'username' => 'PineScriptLabBot',
            'webhook_secret' => 'telegram-test_secret',
            'pairing_ttl_minutes' => 10,
        ]);

        Schema::table('users', function (Blueprint $table) {
            $table->string('timezone')->nullable();
        });
    }

    protected function connectTelegramUser(int $userId, array $overrides = []): TelegramConnection
    {
        return TelegramConnection::query()->create(array_merge([
            'user_id' => $userId,
            'telegram_user_id' => 910000 + $userId,
            'telegram_chat_id' => 910000 + $userId,
            'telegram_username' => 'telegram_user_' . $userId,
            'is_active' => true,
            'notifications_enabled' => true,
            'connected_at' => now(),
        ], $overrides));
    }
}
