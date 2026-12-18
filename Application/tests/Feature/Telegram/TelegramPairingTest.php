<?php

namespace Tests\Feature\Telegram;

use App\Models\TelegramConnection;
use App\Models\TelegramPairingToken;
use App\Services\Telegram\TelegramPairingService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\UsesMinimalTelegramSchema;
use Tests\TestCase;

class TelegramPairingTest extends TestCase
{
    use UsesMinimalTelegramSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootMinimalTelegramSchema();
    }

    public function test_pairing_token_is_stored_as_a_hash_and_expires_in_ten_minutes(): void
    {
        $user = $this->createTelegramTestUser();
        $before = now();
        $rawToken = $this->tokenFromTelegramLink(app(TelegramPairingService::class)->createPairingLink($user));
        $pairingToken = TelegramPairingToken::query()->sole();

        $this->assertMatchesRegularExpression('/^[A-Za-z0-9_-]{43}$/D', $rawToken);
        $this->assertSame(hash('sha256', $rawToken), $pairingToken->token_hash);
        $this->assertNotSame($rawToken, $pairingToken->token_hash);
        $this->assertTrue($pairingToken->expires_at->between(
            $before->copy()->addMinutes(9)->addSeconds(59),
            $before->copy()->addMinutes(10)->addSecond()
        ));
    }

    public function test_connection_prompt_requires_a_bot_and_no_active_connection(): void
    {
        Schema::create('bots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
        });

        $user = $this->createTelegramTestUser();
        $service = app(TelegramPairingService::class);

        $this->assertFalse($service->shouldPromptConnection($user));

        DB::table('bots')->insert(['user_id' => $user->id]);
        $this->assertTrue($service->shouldPromptConnection($user));

        $connection = TelegramConnection::query()->create([
            'user_id' => $user->id,
            'is_active' => false,
        ]);
        $user->unsetRelation('telegramConnection');
        $this->assertTrue($service->shouldPromptConnection($user));

        $connection->update(['is_active' => true]);
        $user->unsetRelation('telegramConnection');
        $this->assertFalse($service->shouldPromptConnection($user));
    }

    public function test_expired_token_cannot_be_consumed(): void
    {
        $user = $this->createTelegramTestUser();
        $service = app(TelegramPairingService::class);
        $rawToken = $this->tokenFromTelegramLink($service->createPairingLink($user));
        TelegramPairingToken::query()->update(['expires_at' => now()->subSecond()]);

        $this->assertNull($service->consume($rawToken, 10001, 10001, 'expired_user'));
        $this->assertDatabaseMissing('telegram_connections', ['user_id' => $user->id]);
    }

    public function test_creating_a_new_token_rotates_and_invalidates_the_previous_token(): void
    {
        $user = $this->createTelegramTestUser();
        $service = app(TelegramPairingService::class);
        $first = $this->tokenFromTelegramLink($service->createPairingLink($user));
        $second = $this->tokenFromTelegramLink($service->createPairingLink($user));

        $this->assertNotSame($first, $second);
        $this->assertNull($service->consume($first, 10002, 10002, 'rotated_user'));
        $this->assertNotNull($service->consume($second, 10002, 10002, 'rotated_user'));
    }

    public function test_pairing_token_is_one_time_and_replay_is_rejected(): void
    {
        $user = $this->createTelegramTestUser();
        $service = app(TelegramPairingService::class);
        $rawToken = $this->tokenFromTelegramLink($service->createPairingLink($user));

        $this->assertNotNull($service->consume($rawToken, 10003, 10003, 'one_time_user'));
        $this->assertNull($service->consume($rawToken, 10003, 10003, 'one_time_user'));
        $this->assertNotNull(TelegramPairingToken::query()->sole()->consumed_at);
        $this->assertSame(1, TelegramConnection::query()->count());
    }

    public function test_telegram_identity_cannot_be_bound_to_two_users(): void
    {
        $firstUser = $this->createTelegramTestUser();
        $secondUser = $this->createTelegramTestUser();
        $service = app(TelegramPairingService::class);
        $firstToken = $this->tokenFromTelegramLink($service->createPairingLink($firstUser));
        $secondToken = $this->tokenFromTelegramLink($service->createPairingLink($secondUser));

        $this->assertNotNull($service->consume($firstToken, 10004, 10004, 'shared_identity'));
        $this->assertNull($service->consume($secondToken, 10004, 10004, 'shared_identity'));
        $this->assertDatabaseMissing('telegram_connections', ['user_id' => $secondUser->id]);
        $this->assertNull(TelegramPairingToken::query()->where('user_id', $secondUser->id)->value('consumed_at'));
    }

    public function test_disconnect_invalidates_pending_token_and_clears_routing_identifiers(): void
    {
        $user = $this->createTelegramTestUser();
        $service = app(TelegramPairingService::class);
        $rawToken = $this->tokenFromTelegramLink($service->createPairingLink($user));
        $service->consume($rawToken, 10005, 10005, 'disconnect_user');
        $service->createPairingLink($user);

        $service->disconnect($user);

        $connection = TelegramConnection::query()->where('user_id', $user->id)->sole();
        $this->assertFalse($connection->is_active);
        $this->assertNull($connection->telegram_user_id);
        $this->assertNull($connection->telegram_chat_id);
        $this->assertNull($connection->telegram_username);
        $this->assertNotNull($connection->disconnected_at);
        $this->assertDatabaseMissing('telegram_pairing_tokens', ['user_id' => $user->id]);
    }
}
