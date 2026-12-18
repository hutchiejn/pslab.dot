<?php

namespace Tests\Unit\Telegram;

use App\Jobs\SendTelegramNotification;
use App\Models\BotHistory;
use App\Models\BotWebhookEvent;
use App\Services\Telegram\TelegramActivityMessageFormatter;
use App\Services\Telegram\TelegramBotApiClient;
use App\Services\Telegram\TelegramNotificationRouter;
use App\Services\Telegram\TelegramNotificationPreferences;
use Illuminate\Contracts\Queue\Job as QueueJob;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Http;
use Mockery;
use RuntimeException;
use Tests\Concerns\UsesTelegramNotificationSchema;
use Tests\TestCase;

class SendTelegramNotificationTest extends TestCase
{
    use UsesTelegramNotificationSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootTelegramNotificationSchema();
        Http::preventStrayRequests();
    }

    public function test_job_uses_default_database_queue_after_commit_and_expected_retries(): void
    {
        $job = new SendTelegramNotification(SendTelegramNotification::KIND_TEST, 1);

        $this->assertInstanceOf(ShouldQueue::class, $job);
        $this->assertSame('database', $job->connection);
        $this->assertSame('default', $job->queue);
        $this->assertTrue($job->afterCommit);
        $this->assertSame(4, $job->tries);
        $this->assertSame(15, $job->timeout);
        $this->assertSame([10, 60, 300], $job->backoff());
    }

    public function test_serialized_job_contains_only_stable_notification_identifiers(): void
    {
        $payload = serialize(new SendTelegramNotification(
            SendTelegramNotification::KIND_ACTIVITY,
            123
        ));

        foreach ([
            'telegram_chat_id',
            'chat_id',
            'test-bot-token',
            'webhook_secret',
            'webhook_payload',
            'exchange_response',
            'opening_data',
            'closing_data',
            'exchange_api_key_id',
            'passphrase',
        ] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $payload);
        }
    }

    public function test_job_rechecks_connection_after_disconnect_and_makes_no_http_call(): void
    {
        [$job, $connection] = $this->activityJob();
        $connection->update([
            'is_active' => false,
            'telegram_chat_id' => null,
            'telegram_user_id' => null,
        ]);
        Http::fake();

        $this->handle($job);

        Http::assertNothingSent();
    }

    public function test_job_rechecks_master_and_category_preferences_before_http(): void
    {
        [$job, $connection] = $this->activityJob();
        $connection->update(['notifications_enabled' => false]);
        Http::fake();

        $this->handle($job);
        Http::assertNothingSent();

        [$job, $connection] = $this->activityJob();
        $connection->update([
            'preferences' => [TelegramNotificationPreferences::BOT_STATUS => false],
        ]);

        $this->handle($job);
        Http::assertNothingSent();
    }

    public function test_failed_tradingview_signal_sends_its_persisted_reason(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser(['timezone' => 'UTC']);
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account);
        $this->connectTelegramUser($user->id);
        $event = BotWebhookEvent::query()->create([
            'bot_id' => $bot->id,
            'webhook_token' => 'webhook-token',
            'symbol' => 'BTCUSDT',
            'action' => 'open',
            'side' => 'buy',
            'position_type' => 'long',
            'payload' => ['message' => 'Action: Long Entry'],
            'status' => BotWebhookEvent::STATUS_FAILED,
            'status_message' => 'Maximum Scale-Ins reached for the current position.',
        ]);
        $activity = BotHistory::withoutEvents(fn () => BotHistory::query()->create([
            'bot_id' => $bot->id,
            'bot_webhook_event_id' => $event->id,
            'type' => 'alert',
            'name' => 'alert_failed',
            'description' => 'Webhook event failed.',
        ]));
        Http::fake(['*' => Http::response(['ok' => true], 200)]);

        $this->handle(new SendTelegramNotification(
            SendTelegramNotification::KIND_ACTIVITY,
            $activity->id
        ));

        Http::assertSent(fn ($request) => str_contains(
            (string) $request['text'],
            'Reason: Maximum Scale-Ins reached for the current position.'
        ));
    }

    public function test_permanent_forbidden_response_deactivates_current_connection(): void
    {
        [$job, $connection] = $this->activityJob();
        Http::fake(['*' => Http::response(['ok' => false, 'error_code' => 403], 403)]);

        $this->handle($job);

        $connection->refresh();
        $this->assertFalse($connection->is_active);
        $this->assertSame('telegram_forbidden', $connection->disabled_reason);
    }

    public function test_429_releases_job_for_telegram_retry_after(): void
    {
        [$job] = $this->activityJob();
        $queueJob = Mockery::mock(QueueJob::class);
        $queueJob->shouldReceive('release')->once()->with(41);
        $job->setJob($queueJob);
        Http::fake(['*' => Http::response([
            'ok' => false,
            'error_code' => 429,
            'parameters' => ['retry_after' => 41],
        ], 429)]);

        $this->handle($job);
    }

    public function test_temporary_failure_throws_only_for_queue_retry(): void
    {
        [$job] = $this->activityJob();
        Http::fake(['*' => Http::response(['ok' => false], 502)]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Telegram delivery is temporarily unavailable.');

        $this->handle($job);
    }

    private function activityJob(): array
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser(['timezone' => 'UTC']);
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account);
        $connection = $this->connectTelegramUser($user->id);
        $activity = BotHistory::withoutEvents(fn () => BotHistory::query()->create([
            'bot_id' => $bot->id,
            'type' => 'status',
            'name' => 'bot_paused',
            'description' => 'Paused.',
            'pnl' => 0,
        ]));

        return [
            new SendTelegramNotification(SendTelegramNotification::KIND_ACTIVITY, $activity->id),
            $connection,
        ];
    }

    private function handle(SendTelegramNotification $job): void
    {
        $job->handle(
            app(TelegramNotificationRouter::class),
            app(TelegramActivityMessageFormatter::class),
            app(TelegramBotApiClient::class),
        );
    }
}
