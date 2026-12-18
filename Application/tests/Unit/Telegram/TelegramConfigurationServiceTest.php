<?php

namespace Tests\Unit\Telegram;

use App\Services\Telegram\TelegramConfigurationService;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\UsesMinimalTelegramSchema;
use Tests\TestCase;

class TelegramConfigurationServiceTest extends TestCase
{
    use UsesMinimalTelegramSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootMinimalTelegramSchema();
    }

    public function test_environment_configuration_is_the_backward_compatible_fallback(): void
    {
        $configuration = app(TelegramConfigurationService::class);

        $this->assertTrue($configuration->enabled());
        $this->assertSame('test-bot-token', $configuration->botToken());
        $this->assertSame('PineScriptLabBot', $configuration->botUsername());
        $this->assertSame('telegram-test_secret', $configuration->webhookSecret());
        $this->assertSame(10, $configuration->pairingTtlMinutes());
    }

    public function test_database_credentials_are_encrypted_and_override_environment_values(): void
    {
        $configuration = app(TelegramConfigurationService::class);
        $secret = $configuration->generateWebhookSecret();

        $this->assertSame(TelegramConfigurationService::WEBHOOK_SECRET_LENGTH, strlen($secret));
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9]+$/D', $secret);

        $configuration->save(true, '123456789:database-token', 'DatabaseBot', 25, $secret);

        $payload = json_decode((string) DB::table('settings')
            ->where('key', TelegramConfigurationService::SETTINGS_KEY)
            ->value('value'), true);

        $this->assertSame(1, $payload['configured']);
        $this->assertSame(1, $payload['enabled']);
        $this->assertNotSame('123456789:database-token', $payload['bot_token']);
        $this->assertNotSame($secret, $payload['webhook_secret']);
        $this->assertSame('123456789:database-token', Crypt::decryptString($payload['bot_token']));
        $this->assertSame($secret, Crypt::decryptString($payload['webhook_secret']));

        $resolved = app(TelegramConfigurationService::class);
        $this->assertSame('123456789:database-token', $resolved->botToken());
        $this->assertSame('DatabaseBot', $resolved->botUsername());
        $this->assertSame($secret, $resolved->webhookSecret());
        $this->assertSame(25, $resolved->pairingTtlMinutes());
    }

    public function test_blank_secret_updates_keep_existing_encrypted_credentials(): void
    {
        $configuration = app(TelegramConfigurationService::class);
        $secret = $configuration->generateWebhookSecret();
        $configuration->save(true, '123456789:database-token', 'DatabaseBot', 10, $secret);
        $configuration->save(false, null, 'DatabaseBot', 15, null);

        $resolved = app(TelegramConfigurationService::class);
        $this->assertFalse($resolved->enabled());
        $this->assertSame('123456789:database-token', $resolved->botToken());
        $this->assertSame($secret, $resolved->webhookSecret());
        $this->assertSame(15, $resolved->pairingTtlMinutes());
    }

    public function test_invalid_database_ciphertext_fails_closed_instead_of_exposing_plaintext(): void
    {
        DB::table('settings')->insert([
            'key' => TelegramConfigurationService::SETTINGS_KEY,
            'value' => json_encode([
                'configured' => 1,
                'enabled' => 1,
                'bot_token' => 'plaintext-token',
                'bot_username' => 'DatabaseBot',
                'webhook_secret' => 'plaintext-secret',
                'pairing_ttl_minutes' => 10,
            ]),
        ]);

        $configuration = app(TelegramConfigurationService::class);

        $this->assertNull($configuration->botToken());
        $this->assertNull($configuration->webhookSecret());
        $this->assertFalse($configuration->isAvailable());
    }
}
