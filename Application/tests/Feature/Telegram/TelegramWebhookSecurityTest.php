<?php

namespace Tests\Feature\Telegram;

use App\Models\TelegramConnection;
use App\Models\TelegramPairingToken;
use App\Services\Telegram\TelegramPairingService;
use Tests\Concerns\UsesMinimalTelegramSchema;
use Tests\TestCase;

class TelegramWebhookSecurityTest extends TestCase
{
    use UsesMinimalTelegramSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootMinimalTelegramSchema();
    }

    public function test_webhook_rejects_missing_secret(): void
    {
        $this->postJson(route('telegram.webhook'), [])->assertForbidden();
    }

    public function test_webhook_rejects_wrong_secret(): void
    {
        $this->withHeader('X-Telegram-Bot-Api-Secret-Token', 'wrong-secret')
            ->postJson(route('telegram.webhook'), [])
            ->assertForbidden();
    }

    public function test_webhook_accepts_correct_secret_and_malformed_update_without_mutation(): void
    {
        $this->telegramWebhook(['unexpected' => true])->assertOk()->assertJson(['ok' => true]);
        $this->assertSame(0, TelegramConnection::query()->count());
    }

    public function test_webhook_requires_private_chat(): void
    {
        [$user, $token] = $this->pairingToken();

        $this->telegramWebhook($this->startPayload($token, ['type' => 'group']))
            ->assertOk()
            ->assertJson(['ok' => true]);

        $this->assertDatabaseMissing('telegram_connections', ['user_id' => $user->id]);
        $this->assertNull(TelegramPairingToken::query()->where('user_id', $user->id)->value('consumed_at'));
    }

    public function test_webhook_rejects_bot_sender(): void
    {
        [$user, $token] = $this->pairingToken();
        $payload = $this->startPayload($token);
        $payload['message']['from']['is_bot'] = true;

        $this->telegramWebhook($payload)->assertOk()->assertJson(['ok' => true]);
        $this->assertDatabaseMissing('telegram_connections', ['user_id' => $user->id]);
    }

    public function test_webhook_returns_ok_without_pairing_an_expired_token(): void
    {
        [$user, $token] = $this->pairingToken();
        TelegramPairingToken::query()->where('user_id', $user->id)->update([
            'expires_at' => now()->subSecond(),
        ]);

        $this->telegramWebhook($this->startPayload($token))->assertOk()->assertJson(['ok' => true]);
        $this->assertDatabaseMissing('telegram_connections', ['user_id' => $user->id]);
        $this->assertNull(TelegramPairingToken::query()->where('user_id', $user->id)->value('consumed_at'));
    }

    public function test_valid_start_command_pairs_token_owner(): void
    {
        [$user, $token] = $this->pairingToken();

        $this->telegramWebhook($this->startPayload($token))
            ->assertOk()
            ->assertJson(['ok' => true]);

        $this->assertDatabaseHas('telegram_connections', [
            'user_id' => $user->id,
            'telegram_user_id' => 20001,
            'telegram_chat_id' => 20001,
            'telegram_username' => 'telegram_webhook_user',
            'is_active' => true,
        ]);
        $this->assertNotNull(TelegramPairingToken::query()->where('user_id', $user->id)->value('consumed_at'));
    }

    public function test_replayed_start_command_is_safe_and_does_not_rebind(): void
    {
        [$user, $token] = $this->pairingToken();
        $payload = $this->startPayload($token);

        $this->telegramWebhook($payload)->assertOk();
        $firstConnection = TelegramConnection::query()->where('user_id', $user->id)->sole();
        $this->telegramWebhook($payload)->assertOk()->assertJson(['ok' => true]);

        $this->assertSame(1, TelegramConnection::query()->count());
        $this->assertSame($firstConnection->id, TelegramConnection::query()->sole()->id);
    }

    protected function pairingToken(): array
    {
        $user = $this->createTelegramTestUser();
        $token = $this->tokenFromTelegramLink(app(TelegramPairingService::class)->createPairingLink($user));

        return [$user, $token];
    }

    protected function startPayload(string $token, array $chatOverrides = []): array
    {
        return [
            'update_id' => 999001,
            'message' => [
                'message_id' => 1,
                'text' => '/start ' . $token,
                'chat' => array_merge([
                    'id' => 20001,
                    'type' => 'private',
                ], $chatOverrides),
                'from' => [
                    'id' => 20001,
                    'is_bot' => false,
                    'username' => 'telegram_webhook_user',
                ],
            ],
        ];
    }

    protected function telegramWebhook(array $payload)
    {
        return $this->withHeader('X-Telegram-Bot-Api-Secret-Token', 'telegram-test_secret')
            ->postJson(route('telegram.webhook'), $payload);
    }
}
