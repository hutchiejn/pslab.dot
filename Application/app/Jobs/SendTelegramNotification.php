<?php

namespace App\Jobs;

use App\Models\BotHistory;
use App\Models\BotPosition;
use App\Models\TelegramConnection;
use App\Models\User;
use App\Services\Telegram\TelegramActivityMessageFormatter;
use App\Services\Telegram\TelegramBotApiClient;
use App\Services\Telegram\TelegramNotificationRouter;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class SendTelegramNotification implements ShouldQueueAfterCommit
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public const KIND_ACTIVITY = 'activity';
    public const KIND_FINALIZED_CLOSE = 'finalized_close';
    public const KIND_TEST = 'test';

    public int $tries = 4;
    public int $timeout = 15;

    public function __construct(public string $kind, public int $recordId)
    {
        $this->onConnection('database');
        $this->onQueue('default');
        $this->afterCommit();
    }

    public function backoff(): array
    {
        return [10, 60, 300];
    }

    public function handle(
        TelegramNotificationRouter $router,
        TelegramActivityMessageFormatter $formatter,
        TelegramBotApiClient $client
    ): void {
        if (!$router->isEnabled()) {
            return;
        }

        $notification = $this->resolveNotification($router, $formatter);

        if ($notification === null) {
            return;
        }

        [$userId, $message, $category] = $notification;
        $connection = TelegramConnection::query()
            ->where('user_id', $userId)
            ->where('is_active', true)
            ->whereNotNull('telegram_chat_id')
            ->first();

        if (!$connection || !$router->allowsConnection($connection, $category)) {
            return;
        }

        $chatId = (string) $connection->telegram_chat_id;
        $result = $client->sendMessage($chatId, $message);

        if ($result['status'] === TelegramBotApiClient::STATUS_SENT) {
            return;
        }

        if ($result['status'] === TelegramBotApiClient::STATUS_RETRY_AFTER) {
            $this->release(max(1, min(3600, (int) ($result['retry_after'] ?? 10))));

            return;
        }

        if ($result['status'] === TelegramBotApiClient::STATUS_TEMPORARY_FAILURE) {
            throw new RuntimeException('Telegram delivery is temporarily unavailable.');
        }

        if ($result['status'] === TelegramBotApiClient::STATUS_DEACTIVATE) {
            TelegramConnection::query()
                ->whereKey($connection->id)
                ->where('telegram_chat_id', $chatId)
                ->update([
                    'is_active' => false,
                    'disabled_at' => now(),
                    'disabled_reason' => $result['reason'],
                    'updated_at' => now(),
                ]);

            return;
        }

        if ($result['status'] === TelegramBotApiClient::STATUS_CONFIGURATION_ERROR) {
            Log::critical('Telegram Bot API authorization failed. Verify the server-side bot token.');
        }
    }

    private function resolveNotification(
        TelegramNotificationRouter $router,
        TelegramActivityMessageFormatter $formatter
    ): ?array {
        if ($this->kind === self::KIND_ACTIVITY) {
            $activity = BotHistory::query()
                ->with([
                    'bot.user',
                    'bot.exchangeApiKey.exchange',
                    'position.executionTarget.exchangeApiKey.exchange',
                    'webhookEvent',
                    'executionTarget.exchangeApiKey.exchange',
                ])
                ->find($this->recordId);
            $type = $activity
                ? $router->notificationTypeForActivity($activity)
                : null;

            if (!$activity || !$activity->bot || $type === null) {
                return null;
            }

            $message = $formatter->formatActivity($activity, $type);

            return $message !== null
                ? [
                    (int) $activity->bot->user_id,
                    $message,
                    $router->notificationCategoryForType($type),
                ]
                : null;
        }

        if ($this->kind === self::KIND_FINALIZED_CLOSE) {
            $position = BotPosition::query()
                ->with(['bot.user', 'bot.exchangeApiKey.exchange', 'executionTarget.exchangeApiKey.exchange'])
                ->find($this->recordId);

            if (!$position
                || !$position->bot
                || $position->close_status !== BotPosition::CLOSE_STATUS_SYNCED) {
                return null;
            }

            return [
                (int) $position->bot->user_id,
                $formatter->formatFinalizedClose($position),
                $router->notificationCategoryForFinalizedClose($position),
            ];
        }

        if ($this->kind === self::KIND_TEST) {
            $user = User::query()->find($this->recordId);

            return $user
                ? [(int) $user->id, $formatter->formatTest($user), null]
                : null;
        }

        return null;
    }
}
