<?php

namespace Tests\Feature\TradingBots;

use App\Models\BotHistory;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

class UserBotWebhookTokenRotationTest extends TestCase
{
    use UsesMinimalTradingBotSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bootMinimalTradingBotSchema();
    }

    public function test_user_can_rotate_a_bot_webhook_token_and_invalidate_the_previous_url(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'webhook_url' => 'old-primary-token-1234567890abcdef',
            'webhook_id' => 'ROTATE001',
        ]);

        $oldToken = $bot->webhook_url;
        $oldTokenHash = $bot->webhook_token_hash;

        $response = $this
            ->actingAs($user)
            ->post(route('user.bots.rotate-webhook-token', $bot));

        $response->assertRedirect(route('user.bots.show', $bot));

        $bot->refresh();

        $this->assertNotSame($oldToken, $bot->webhook_url);
        $this->assertNotSame($oldTokenHash, $bot->webhook_token_hash);
        $this->assertSame(hash('sha256', $bot->webhook_url), $bot->webhook_token_hash);
        $this->assertSame(1, (int) $bot->status);
        $this->assertSame(\App\Models\Bot::WEBHOOK_CONNECTION_VERIFIED, $bot->webhook_connection_status);
        $this->assertNotNull($bot->webhook_verified_at);
        $this->assertNotNull($bot->admin_activated_at);
        $this->assertTrue(BotHistory::query()
            ->where('bot_id', $bot->id)
            ->where('type', 'security')
            ->where('name', 'webhook_token_rotated')
            ->exists());

        $oldTokenResponse = $this
            ->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->postJson(route('tradingview-bots.webhook', $oldToken), [
                'symbol' => 'BTCUSDT',
                'message' => 'Action: Long Entry',
                'side' => 'buy',
                'webhook_id' => $bot->webhook_id,
            ]);

        $oldTokenResponse->assertNotFound()
            ->assertJson([
                'success' => false,
                'status' => 'failed',
                'message' => 'Webhook token was not found.',
            ]);
    }
}
