<?php

namespace App\Services\Telegram;

use App\Models\Settings;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use Throwable;

class TelegramConfigurationService
{
    public const SETTINGS_KEY = 'telegram';
    public const WEBHOOK_SECRET_LENGTH = 64;

    private bool $loaded = false;

    private ?array $stored = null;

    public function enabled(): bool
    {
        $value = $this->value('enabled', config('services.telegram.enabled', false));

        return filter_var($value, FILTER_VALIDATE_BOOL);
    }

    public function botToken(): ?string
    {
        return $this->secret('bot_token', config('services.telegram.token'));
    }

    public function botUsername(): ?string
    {
        $username = ltrim(trim((string) $this->value(
            'bot_username',
            config('services.telegram.username')
        )), '@');

        return $username !== '' ? $username : null;
    }

    public function webhookSecret(): ?string
    {
        return $this->secret('webhook_secret', config('services.telegram.webhook_secret'));
    }

    public function pairingTtlMinutes(): int
    {
        return max(1, min(60, (int) $this->value(
            'pairing_ttl_minutes',
            config('services.telegram.pairing_ttl_minutes', 10)
        )));
    }

    public function isAvailable(): bool
    {
        return $this->enabled()
            && $this->botToken() !== null
            && $this->webhookSecret() !== null
            && $this->botUsername() !== null;
    }

    public function hasStoredBotToken(): bool
    {
        return $this->storedSecret('bot_token') !== null;
    }

    public function hasStoredWebhookSecret(): bool
    {
        return $this->storedSecret('webhook_secret') !== null;
    }

    public function generateWebhookSecret(): string
    {
        return Str::random(self::WEBHOOK_SECRET_LENGTH);
    }

    public function webhookUrl(): string
    {
        return route('telegram.webhook');
    }

    public function adminViewData(): array
    {
        $secret = $this->webhookSecret();

        return [
            'enabled' => $this->enabled(),
            'bot_username' => $this->botUsername() ?? '',
            'pairing_ttl_minutes' => $this->pairingTtlMinutes(),
            'bot_token_configured' => $this->botToken() !== null,
            'bot_token_stored' => $this->hasStoredBotToken(),
            'webhook_secret_configured' => $secret !== null,
            'webhook_secret_stored' => $this->hasStoredWebhookSecret(),
            'webhook_secret_fingerprint' => $secret !== null
                ? substr(hash('sha256', $secret), 0, 12)
                : null,
            'webhook_url' => $this->webhookUrl(),
            'source' => $this->hasDatabaseConfiguration() ? 'database' : 'environment',
        ];
    }

    public function save(
        bool $enabled,
        ?string $botToken,
        string $botUsername,
        int $pairingTtlMinutes,
        ?string $webhookSecret
    ): void {
        $current = $this->storedPayload() ?? [];
        $botToken = $this->clean($botToken);
        $webhookSecret = $this->clean($webhookSecret);

        $payload = [
            'configured' => 1,
            'enabled' => $enabled ? 1 : 0,
            'bot_token' => $botToken !== null
                ? Crypt::encryptString($botToken)
                : $this->validCiphertext($current['bot_token'] ?? null),
            'bot_username' => ltrim(trim($botUsername), '@'),
            'webhook_secret' => $webhookSecret !== null
                ? Crypt::encryptString($webhookSecret)
                : $this->validCiphertext($current['webhook_secret'] ?? null),
            'pairing_ttl_minutes' => max(1, min(60, $pairingTtlMinutes)),
        ];

        $setting = Settings::query()->where('key', self::SETTINGS_KEY)->first() ?? new Settings();
        $setting->key = self::SETTINGS_KEY;
        $setting->value = $payload;
        $setting->save();

        $this->stored = $payload;
        $this->loaded = true;
    }

    private function value(string $key, mixed $fallback): mixed
    {
        $stored = $this->storedPayload();

        return $this->hasDatabaseConfiguration() && array_key_exists($key, $stored ?? [])
            ? $stored[$key]
            : $fallback;
    }

    private function secret(string $key, mixed $fallback): ?string
    {
        $stored = $this->storedPayload();

        if ($this->hasDatabaseConfiguration() && array_key_exists($key, $stored ?? [])) {
            return $this->decrypt($stored[$key]);
        }

        return $this->clean(is_string($fallback) ? $fallback : null);
    }

    private function storedSecret(string $key): ?string
    {
        $stored = $this->storedPayload();

        return $stored !== null && array_key_exists($key, $stored)
            ? $this->decrypt($stored[$key])
            : null;
    }

    private function hasDatabaseConfiguration(): bool
    {
        $stored = $this->storedPayload();

        return $stored !== null
            && filter_var($stored['configured'] ?? false, FILTER_VALIDATE_BOOL);
    }

    private function storedPayload(): ?array
    {
        if ($this->loaded) {
            return $this->stored;
        }

        $this->loaded = true;

        try {
            if (!Settings::tableExists()) {
                return $this->stored = null;
            }

            $setting = Settings::query()->where('key', self::SETTINGS_KEY)->first();

            if (!$setting) {
                return $this->stored = null;
            }

            $value = $setting->value;
            $this->stored = is_object($value)
                ? (array) $value
                : (is_array($value) ? $value : []);
        } catch (Throwable) {
            $this->stored = null;
        }

        return $this->stored;
    }

    private function validCiphertext(mixed $value): ?string
    {
        return $this->decrypt($value) !== null && is_string($value)
            ? $value
            : null;
    }

    private function decrypt(mixed $value): ?string
    {
        if (!is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return $this->clean(Crypt::decryptString($value));
        } catch (DecryptException) {
            return null;
        }
    }

    private function clean(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value !== '' ? $value : null;
    }
}
