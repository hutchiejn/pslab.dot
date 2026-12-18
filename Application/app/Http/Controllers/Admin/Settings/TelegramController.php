<?php

namespace App\Http\Controllers\Admin\Settings;

use App\Http\Controllers\Controller;
use App\Services\Telegram\TelegramBotApiClient;
use App\Services\Telegram\TelegramConfigurationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Validator;

class TelegramController extends Controller
{
    public function index(TelegramConfigurationService $configuration): View
    {
        return view('admin.settings.telegram', [
            'telegramSettings' => $configuration->adminViewData(),
        ]);
    }

    public function update(
        Request $request,
        TelegramConfigurationService $configuration,
        TelegramBotApiClient $client
    ): RedirectResponse {
        $enabled = $request->boolean('telegram.enabled');
        $tokenInput = trim((string) $request->input('telegram.bot_token', ''));
        $botToken = $tokenInput !== '' ? $tokenInput : $configuration->botToken();
        $botUsername = ltrim(trim((string) $request->input('telegram.bot_username', '')), '@');
        $rotateWebhookSecret = $request->boolean('telegram.regenerate_webhook_secret');

        $validator = Validator::make($request->all(), [
            'telegram.enabled' => ['required', 'boolean'],
            'telegram.bot_token' => [
                'nullable',
                'string',
                'max:255',
                'regex:/^\d+:[A-Za-z0-9_-]{20,}$/D',
            ],
            'telegram.bot_username' => [
                'nullable',
                'string',
                'max:32',
                'regex:/^@?[A-Za-z][A-Za-z0-9_]{1,28}[Bb][Oo][Tt]$/D',
            ],
            'telegram.pairing_ttl_minutes' => ['required', 'integer', 'min:1', 'max:60'],
            'telegram.regenerate_webhook_secret' => ['nullable', 'boolean'],
        ]);

        $validator->after(function ($validator) use ($enabled, $botToken, $botUsername, $rotateWebhookSecret) {
            if ($enabled && $botToken === null) {
                $validator->errors()->add('telegram.bot_token', 'A Telegram bot token is required when Telegram is enabled.');
            }

            if ($enabled && $botUsername === '') {
                $validator->errors()->add('telegram.bot_username', 'A Telegram bot username is required when Telegram is enabled.');
            }

            if ($rotateWebhookSecret && !$enabled) {
                $validator->errors()->add(
                    'telegram.regenerate_webhook_secret',
                    'Webhook secret rotation requires Telegram to remain enabled.'
                );
            }
        });

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                toastr()->error($error);
            }

            return back();
        }

        $webhookSecret = $configuration->webhookSecret();

        if ($enabled && (
            !$configuration->hasStoredWebhookSecret()
            || $rotateWebhookSecret
            || $webhookSecret === null
        )) {
            $webhookSecret = $configuration->generateWebhookSecret();
        }

        if ($enabled) {
            $webhookUrl = $configuration->webhookUrl();

            if (parse_url($webhookUrl, PHP_URL_SCHEME) !== 'https') {
                toastr()->error('Telegram requires the application webhook URL to use HTTPS.');

                return back();
            }

            $result = $client->setWebhook($botToken, $webhookUrl, $webhookSecret);

            if ($result['status'] !== TelegramBotApiClient::STATUS_SENT) {
                toastr()->error($this->webhookErrorMessage($result['reason'] ?? null));

                return back();
            }
        }

        $configuration->save(
            $enabled,
            $botToken,
            $botUsername,
            (int) $request->input('telegram.pairing_ttl_minutes'),
            $webhookSecret
        );

        toastr()->success($enabled
            ? 'Telegram settings saved and the webhook was configured.'
            : 'Telegram settings saved.');

        return back();
    }

    private function webhookErrorMessage(?string $reason): string
    {
        return match ($reason) {
            'unauthorized', 'telegram_forbidden' => 'Telegram rejected the bot token.',
            'rate_limited' => 'Telegram rate-limited the webhook request. Please try again shortly.',
            'network_error', 'server_error' => 'Telegram could not be reached. The previous settings were kept.',
            default => 'Telegram rejected the webhook configuration. The previous settings were kept.',
        };
    }
}
