<?php

namespace Tests\Unit\Telegram;

use App\Services\Telegram\TelegramBotApiClient;
use App\Services\Telegram\TelegramConfigurationService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TelegramBotApiClientTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->mock(TelegramConfigurationService::class, function ($mock) {
            $mock->shouldReceive('botToken')->andReturn('test-bot-token');
        });
        Http::preventStrayRequests();
    }

    public function test_200_response_is_sent_to_the_fixed_plain_text_endpoint(): void
    {
        Http::fake(['https://api.telegram.org/*' => Http::response(['ok' => true], 200)]);

        $result = app(TelegramBotApiClient::class)->sendMessage('12345', 'Plain text');

        $this->assertSame(TelegramBotApiClient::STATUS_SENT, $result['status']);
        Http::assertSent(function (Request $request) {
            return $request->url() === 'https://api.telegram.org/bottest-bot-token/sendMessage'
                && $request['chat_id'] === '12345'
                && $request['text'] === 'Plain text'
                && !isset($request['parse_mode']);
        });
    }

    public function test_400_chat_not_found_deactivates_without_exposing_body(): void
    {
        Http::fake(['*' => Http::response([
            'ok' => false,
            'error_code' => 400,
            'description' => 'Bad Request: chat not found',
        ], 400)]);

        $result = app(TelegramBotApiClient::class)->sendMessage('12345', 'Test');

        $this->assertSame(TelegramBotApiClient::STATUS_DEACTIVATE, $result['status']);
        $this->assertSame('telegram_chat_not_found', $result['reason']);
        $this->assertArrayNotHasKey('description', $result);
    }

    public function test_set_webhook_sends_generated_secret_and_message_allow_list(): void
    {
        Http::fake(['https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => true], 200)]);

        $result = app(TelegramBotApiClient::class)->setWebhook(
            'admin-configured-token',
            'https://pscriptlab.test/webhooks/telegram',
            'generated-secret'
        );

        $this->assertSame(TelegramBotApiClient::STATUS_SENT, $result['status']);
        Http::assertSent(function (Request $request) {
            return $request->url() === 'https://api.telegram.org/botadmin-configured-token/setWebhook'
                && $request['url'] === 'https://pscriptlab.test/webhooks/telegram'
                && $request['secret_token'] === 'generated-secret'
                && $request['allowed_updates'] === ['message'];
        });
    }

    public function test_401_is_a_configuration_error(): void
    {
        Http::fake(['*' => Http::response(['ok' => false, 'error_code' => 401], 401)]);

        $result = app(TelegramBotApiClient::class)->sendMessage('12345', 'Test');

        $this->assertSame(TelegramBotApiClient::STATUS_CONFIGURATION_ERROR, $result['status']);
    }

    public function test_403_deactivates_connection(): void
    {
        Http::fake(['*' => Http::response(['ok' => false, 'error_code' => 403], 403)]);

        $result = app(TelegramBotApiClient::class)->sendMessage('12345', 'Test');

        $this->assertSame(TelegramBotApiClient::STATUS_DEACTIVATE, $result['status']);
        $this->assertSame('telegram_forbidden', $result['reason']);
    }

    public function test_429_honors_retry_after(): void
    {
        Http::fake(['*' => Http::response([
            'ok' => false,
            'error_code' => 429,
            'parameters' => ['retry_after' => 37],
        ], 429)]);

        $result = app(TelegramBotApiClient::class)->sendMessage('12345', 'Test');

        $this->assertSame(TelegramBotApiClient::STATUS_RETRY_AFTER, $result['status']);
        $this->assertSame(37, $result['retry_after']);
    }

    public function test_5xx_is_temporary(): void
    {
        Http::fake(['*' => Http::response(['ok' => false], 503)]);

        $result = app(TelegramBotApiClient::class)->sendMessage('12345', 'Test');

        $this->assertSame(TelegramBotApiClient::STATUS_TEMPORARY_FAILURE, $result['status']);
    }

    public function test_network_exception_is_temporary(): void
    {
        Http::fake(function () {
            throw new ConnectionException('simulated timeout');
        });

        $result = app(TelegramBotApiClient::class)->sendMessage('12345', 'Test');

        $this->assertSame(TelegramBotApiClient::STATUS_TEMPORARY_FAILURE, $result['status']);
    }
}
