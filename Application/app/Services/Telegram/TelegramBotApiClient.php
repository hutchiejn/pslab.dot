<?php

namespace App\Services\Telegram;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class TelegramBotApiClient
{
    public const STATUS_SENT = 'sent';
    public const STATUS_RETRY_AFTER = 'retry_after';
    public const STATUS_TEMPORARY_FAILURE = 'temporary_failure';
    public const STATUS_DEACTIVATE = 'deactivate';
    public const STATUS_CONFIGURATION_ERROR = 'configuration_error';
    public const STATUS_PERMANENT_FAILURE = 'permanent_failure';

    public function __construct(private TelegramConfigurationService $configuration)
    {
    }

    public function sendMessage(string $chatId, string $message): array
    {
        $token = $this->configuration->botToken();

        if ($token === null) {
            return $this->result(self::STATUS_CONFIGURATION_ERROR, 'missing_token');
        }

        return $this->request($token, 'sendMessage', [
            'chat_id' => $chatId,
            'text' => $message,
        ], true);
    }

    public function setWebhook(string $token, string $url, string $secret): array
    {
        $token = trim($token);

        if ($token === '' || trim($url) === '' || trim($secret) === '') {
            return $this->result(self::STATUS_CONFIGURATION_ERROR, 'missing_webhook_configuration');
        }

        return $this->request($token, 'setWebhook', [
            'url' => $url,
            'secret_token' => $secret,
            'allowed_updates' => ['message'],
        ]);
    }

    private function request(
        string $token,
        string $method,
        array $data,
        bool $deactivateMissingChat = false
    ): array {
        try {
            $response = Http::acceptJson()
                ->asJson()
                ->connectTimeout(3)
                ->timeout(8)
                ->post('https://api.telegram.org/bot' . $token . '/' . $method, $data);
        } catch (ConnectionException) {
            return $this->result(self::STATUS_TEMPORARY_FAILURE, 'network_error');
        }

        $payload = $response->json();
        $payload = is_array($payload) ? $payload : [];
        $errorCode = (int) ($payload['error_code'] ?? $response->status());

        if ($response->successful() && ($payload['ok'] ?? true) === true) {
            return $this->result(self::STATUS_SENT, 'sent');
        }

        if ($response->status() === 429 || $errorCode === 429) {
            return [
                'status' => self::STATUS_RETRY_AFTER,
                'reason' => 'rate_limited',
                'retry_after' => max(1, (int) data_get($payload, 'parameters.retry_after', 10)),
            ];
        }

        if ($response->status() === 401 || $errorCode === 401) {
            return $this->result(self::STATUS_CONFIGURATION_ERROR, 'unauthorized');
        }

        if ($response->status() === 403 || $errorCode === 403) {
            return $this->result(self::STATUS_DEACTIVATE, 'telegram_forbidden');
        }

        if ($response->status() === 400 || $errorCode === 400) {
            $description = strtolower((string) ($payload['description'] ?? ''));

            return $deactivateMissingChat && str_contains($description, 'chat not found')
                ? $this->result(self::STATUS_DEACTIVATE, 'telegram_chat_not_found')
                : $this->result(self::STATUS_PERMANENT_FAILURE, 'bad_request');
        }

        if ($response->serverError() || $errorCode >= 500) {
            return $this->result(self::STATUS_TEMPORARY_FAILURE, 'server_error');
        }

        return $this->result(self::STATUS_PERMANENT_FAILURE, 'api_rejected');
    }

    private function result(string $status, string $reason): array
    {
        return compact('status', 'reason');
    }
}
