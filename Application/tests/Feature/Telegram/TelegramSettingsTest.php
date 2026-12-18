<?php

namespace Tests\Feature\Telegram;

use App\Http\Controllers\User\TelegramSettingsController;
use App\Jobs\SendTelegramNotification;
use App\Models\TelegramConnection;
use App\Models\TelegramPairingToken;
use App\Services\Telegram\TelegramNotificationPreferences;
use App\Services\Telegram\TelegramPairingService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\UsesMinimalTelegramSchema;
use Tests\TestCase;

class TelegramSettingsTest extends TestCase
{
    use UsesMinimalTelegramSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootMinimalTelegramSchema();
    }

    public function test_settings_routes_require_authentication(): void
    {
        $this->get(route('user.settings.telegram'))->assertRedirect(route('login'));
        $this->post(route('user.settings.telegram.connect'))->assertRedirect(route('login'));
        $this->post(route('user.settings.telegram.disconnect'))->assertRedirect(route('login'));
        $this->post(route('user.settings.telegram.test'))->assertRedirect(route('login'));
        $this->post(route('user.settings.telegram.preferences'))->assertRedirect(route('login'));
    }

    public function test_settings_controller_reports_authenticated_users_connection_status(): void
    {
        $user = $this->createTelegramTestUser();
        TelegramConnection::query()->create([
            'user_id' => $user->id,
            'telegram_user_id' => 30001,
            'telegram_chat_id' => 30001,
            'telegram_username' => 'settings_user',
            'is_active' => true,
            'connected_at' => now(),
        ]);
        $request = Request::create('/user/settings/telegram');
        $request->setUserResolver(fn () => $user);

        $view = app(TelegramSettingsController::class)->index(
            $request,
            app(TelegramPairingService::class),
            app(TelegramNotificationPreferences::class)
        );

        $this->assertSame('user.settings.telegram', $view->name());
        $this->assertTrue($view->getData()['connection']->is_active);
        $this->assertTrue($view->getData()['telegramAvailable']);
        $this->assertNotContains(false, $view->getData()['notificationPreferences'], true);
    }

    public function test_dark_mode_readability_styles_are_page_scoped_and_available_at_runtime(): void
    {
        $view = file_get_contents(resource_path('views/user/settings/telegram.blade.php'));
        $sourceStyles = file_get_contents(base_path('../assets/extra/css/user-light-mode.css'));
        $runtimeStyles = file_get_contents(public_path('assets/extra/css/user-light-mode.css'));

        $this->assertStringContainsString('settings telegram-settings', $view);
        $this->assertStringContainsString('telegram-preference-label', $view);
        $this->assertStringContainsString('target="_blank" rel="noopener"', $view);

        foreach ([$sourceStyles, $runtimeStyles] as $styles) {
            $this->assertStringContainsString('body.dark.dash .telegram-settings', $styles);
            $this->assertStringContainsString('--telegram-settings-text: #f8fafc;', $styles);
            $this->assertStringContainsString('--telegram-settings-muted: #cbd5e1;', $styles);
            $this->assertStringContainsString('.telegram-preference-label', $styles);
        }
    }

    public function test_bots_page_exposes_the_conditional_telegram_setup_prompt(): void
    {
        $controller = file_get_contents(app_path('Http/Controllers/User/BotController.php'));
        $view = file_get_contents(resource_path('views/user/bots/index.blade.php'));
        $styles = file_get_contents(base_path('../assets/extra/css/extra.css'));

        $this->assertStringContainsString('shouldPromptConnection($user)', $controller);
        $this->assertStringContainsString('@if (!$isImpersonatingSession && $showTelegramSetupPrompt)', $view);
        $this->assertStringContainsString("route('user.settings.telegram')", $view);
        $this->assertStringContainsString('Get bot updates in Telegram', $view);
        $this->assertStringContainsString('Set up Telegram', $view);
        $this->assertStringContainsString('bot-telegram-icon', $view);
        $this->assertStringContainsString('bot-telegram-action', $view);
        $this->assertStringContainsString('.bot-ui .bot-telegram-callout', $styles);
        $this->assertStringContainsString('grid-template-columns: 46px minmax(0, 1fr) auto;', $styles);
    }

    public function test_authenticated_user_updates_only_their_allow_listed_preferences(): void
    {
        $owner = $this->createTelegramTestUser();
        $other = $this->createTelegramTestUser();
        $ownerConnection = $this->connection($owner->id, 30101);
        $otherConnection = $this->connection($other->id, 30102);
        $payload = $this->preferencePayload(false);
        $payload['preferences'][TelegramNotificationPreferences::COPY_TRADING] = true;

        $this->actingAs($owner)
            ->post(route('user.settings.telegram.preferences'), $payload)
            ->assertRedirect(route('user.settings.telegram'));

        $ownerConnection->refresh();
        $otherConnection->refresh();
        $this->assertFalse($ownerConnection->notifications_enabled);
        $this->assertTrue($ownerConnection->preferences[TelegramNotificationPreferences::COPY_TRADING]);
        $this->assertFalse($ownerConnection->preferences[TelegramNotificationPreferences::POSITION_OPENED]);
        $this->assertTrue($otherConnection->notifications_enabled);
        $this->assertNull($otherConnection->preferences);
    }

    public function test_unknown_preference_and_user_id_are_rejected_without_writing(): void
    {
        $user = $this->createTelegramTestUser();
        $connection = $this->connection($user->id, 30103);
        $payload = $this->preferencePayload(false);
        $payload['preferences']['api_credentials'] = true;
        $payload['user_id'] = 999999;

        $this->actingAs($user)
            ->post(route('user.settings.telegram.preferences'), $payload)
            ->assertSessionHasErrors(['preferences', 'user_id']);

        $connection->refresh();
        $this->assertTrue($connection->notifications_enabled);
        $this->assertNull($connection->preferences);
    }

    public function test_connect_route_creates_token_only_for_authenticated_user(): void
    {
        $owner = $this->createTelegramTestUser();
        $other = $this->createTelegramTestUser();

        $response = $this->actingAs($owner)->post(route('user.settings.telegram.connect'));

        $response->assertRedirectContains('https://t.me/PineScriptLabBot?start=');
        $this->assertDatabaseHas('telegram_pairing_tokens', ['user_id' => $owner->id]);
        $this->assertDatabaseMissing('telegram_pairing_tokens', ['user_id' => $other->id]);
    }

    public function test_connected_user_can_queue_a_test_message(): void
    {
        Queue::fake();
        $user = $this->createTelegramTestUser();
        TelegramConnection::query()->create([
            'user_id' => $user->id,
            'telegram_user_id' => 30009,
            'telegram_chat_id' => 30009,
            'telegram_username' => 'test_message_user',
            'is_active' => true,
            'notifications_enabled' => true,
            'connected_at' => now(),
        ]);

        $this->actingAs($user)
            ->post(route('user.settings.telegram.test'))
            ->assertRedirect(route('user.settings.telegram'));

        Queue::assertPushedOn('default', SendTelegramNotification::class, function ($job) use ($user) {
            return $job->connection === 'database'
                && $job->kind === SendTelegramNotification::KIND_TEST
                && $job->recordId === $user->id;
        });
    }

    public function test_inactive_connection_cannot_queue_a_test_message(): void
    {
        Queue::fake();
        $user = $this->createTelegramTestUser();
        TelegramConnection::query()->create([
            'user_id' => $user->id,
            'is_active' => false,
            'notifications_enabled' => true,
        ]);

        $this->actingAs($user)
            ->post(route('user.settings.telegram.test'))
            ->assertRedirect(route('user.settings.telegram'));

        Queue::assertNothingPushed();
    }

    public function test_disconnect_route_only_disconnects_authenticated_user(): void
    {
        $firstUser = $this->createTelegramTestUser();
        $secondUser = $this->createTelegramTestUser();
        $service = app(TelegramPairingService::class);

        foreach ([[$firstUser, 30002], [$secondUser, 30003]] as [$user, $telegramId]) {
            $token = $this->tokenFromTelegramLink($service->createPairingLink($user));
            $service->consume($token, $telegramId, $telegramId, 'user_' . $telegramId);
        }

        $service->createPairingLink($firstUser);
        $this->actingAs($secondUser)
            ->post(route('user.settings.telegram.disconnect'))
            ->assertRedirect(route('user.settings.telegram'));

        $this->assertTrue(TelegramConnection::query()->where('user_id', $firstUser->id)->sole()->is_active);
        $this->assertFalse(TelegramConnection::query()->where('user_id', $secondUser->id)->sole()->is_active);
        $this->assertDatabaseHas('telegram_pairing_tokens', ['user_id' => $firstUser->id]);
        $this->assertDatabaseMissing('telegram_pairing_tokens', ['user_id' => $secondUser->id]);
    }

    private function preferencePayload(bool $enabled = true): array
    {
        return [
            'notifications_enabled' => $enabled,
            'preferences' => array_fill_keys(
                app(TelegramNotificationPreferences::class)->keys(),
                $enabled
            ),
        ];
    }

    private function connection(int $userId, int $telegramId): TelegramConnection
    {
        return TelegramConnection::query()->create([
            'user_id' => $userId,
            'telegram_user_id' => $telegramId,
            'telegram_chat_id' => $telegramId,
            'telegram_username' => 'user_' . $telegramId,
            'is_active' => true,
            'notifications_enabled' => true,
            'connected_at' => now(),
        ]);
    }
}
