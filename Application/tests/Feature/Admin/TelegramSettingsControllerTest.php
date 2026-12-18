<?php

namespace Tests\Feature\Admin;

use App\Models\Admin;
use App\Models\Settings;
use App\Services\Telegram\TelegramConfigurationService;
use Database\Seeders\SettingsTableSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class TelegramSettingsControllerTest extends TestCase
{
    use RefreshDatabase;

    protected Admin $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(SettingsTableSeeder::class);
        Settings::flushCache();
        Config::set('services.telegram', [
            'enabled' => false,
            'token' => null,
            'username' => null,
            'webhook_secret' => null,
            'pairing_ttl_minutes' => 10,
        ]);
        URL::forceRootUrl('https://pscriptlab.test');
        URL::forceScheme('https');
        Http::preventStrayRequests();

        $this->admin = Admin::factory()->create();
    }

    protected function tearDown(): void
    {
        URL::forceRootUrl(null);
        URL::forceScheme(null);
        Settings::flushCache();

        parent::tearDown();
    }

    public function test_admin_can_save_encrypted_credentials_and_register_generated_webhook_secret(): void
    {
        $token = '123456789:ABCDEFGHIJKLMNOPQRSTUVWXYZabcdef_123456';
        Http::fake(['https://api.telegram.org/*' => Http::response([
            'ok' => true,
            'result' => true,
        ], 200)]);

        $response = $this->actingAs($this->admin, 'admin')
            ->post(route('admin.settings.telegram.update'), [
                'telegram' => [
                    'enabled' => 1,
                    'bot_token' => $token,
                    'bot_username' => 'pscriptlab_bot',
                    'pairing_ttl_minutes' => 20,
                    'regenerate_webhook_secret' => 0,
                ],
            ]);

        $response->assertRedirect();
        $payload = $this->storedPayload();
        $secret = Crypt::decryptString($payload['webhook_secret']);

        $this->assertSame(1, $payload['configured']);
        $this->assertSame(1, $payload['enabled']);
        $this->assertSame('pscriptlab_bot', $payload['bot_username']);
        $this->assertSame(20, $payload['pairing_ttl_minutes']);
        $this->assertNotSame($token, $payload['bot_token']);
        $this->assertSame($token, Crypt::decryptString($payload['bot_token']));
        $this->assertSame(64, strlen($secret));
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9]+$/D', $secret);

        Http::assertSent(function (Request $request) use ($token, $secret) {
            return $request->url() === 'https://api.telegram.org/bot' . $token . '/setWebhook'
                && $request['url'] === 'https://pscriptlab.test/webhooks/telegram'
                && $request['secret_token'] === $secret
                && $request['allowed_updates'] === ['message'];
        });
    }

    public function test_rejected_webhook_does_not_persist_candidate_credentials(): void
    {
        Http::fake(['https://api.telegram.org/*' => Http::response([
            'ok' => false,
            'error_code' => 401,
        ], 401)]);

        $this->actingAs($this->admin, 'admin')
            ->post(route('admin.settings.telegram.update'), [
                'telegram' => [
                    'enabled' => 1,
                    'bot_token' => '123456789:ABCDEFGHIJKLMNOPQRSTUVWXYZabcdef_123456',
                    'bot_username' => 'pscriptlab_bot',
                    'pairing_ttl_minutes' => 10,
                    'regenerate_webhook_secret' => 0,
                ],
            ])
            ->assertRedirect();

        $payload = $this->storedPayload();
        $this->assertSame(0, $payload['configured']);
        $this->assertSame(0, $payload['enabled']);
        $this->assertNull($payload['bot_token']);
        $this->assertNull($payload['webhook_secret']);
    }

    public function test_existing_environment_values_are_migrated_without_reentering_the_token(): void
    {
        Config::set('services.telegram', [
            'enabled' => true,
            'token' => '123456789:ENVIRONMENTtoken_ABCDEFGHIJKLMNOPQRSTUVWXYZ',
            'username' => 'environment_bot',
            'webhook_secret' => 'legacy-environment-secret',
            'pairing_ttl_minutes' => 10,
        ]);
        Http::fake(['https://api.telegram.org/*' => Http::response([
            'ok' => true,
            'result' => true,
        ], 200)]);

        $this->actingAs($this->admin, 'admin')
            ->post(route('admin.settings.telegram.update'), [
                'telegram' => [
                    'enabled' => 1,
                    'bot_token' => '',
                    'bot_username' => 'environment_bot',
                    'pairing_ttl_minutes' => 10,
                    'regenerate_webhook_secret' => 0,
                ],
            ])
            ->assertRedirect();

        $payload = $this->storedPayload();
        $this->assertSame(
            '123456789:ENVIRONMENTtoken_ABCDEFGHIJKLMNOPQRSTUVWXYZ',
            Crypt::decryptString($payload['bot_token'])
        );
        $this->assertNotSame(
            'legacy-environment-secret',
            Crypt::decryptString($payload['webhook_secret'])
        );
        $this->assertSame(1, $payload['configured']);
    }

    public function test_admin_page_never_displays_saved_token_or_webhook_secret(): void
    {
        $configuration = app(TelegramConfigurationService::class);
        $token = '123456789:ABCDEFGHIJKLMNOPQRSTUVWXYZabcdef_123456';
        $secret = $configuration->generateWebhookSecret();
        $configuration->save(true, $token, 'pscriptlab_bot', 10, $secret);

        $response = $this->actingAs($this->admin, 'admin')
            ->get(route('admin.settings.telegram.index'));

        $response->assertOk();
        $response->assertDontSee($token);
        $response->assertDontSee($secret);
        $response->assertSee('type="password"', false);
        $response->assertSee(substr(hash('sha256', $secret), 0, 12));
        $response->assertSee('Telegram details');
        $response->assertSee('Webhook security');
        $response->assertDontSee('telegram-overview');
        $response->assertSee('Generate a new secret when settings are saved');
        $response->assertSee('Rotation requires Telegram to remain enabled. Telegram receives the new secret first; Tradeless stores it only after Telegram accepts the webhook update.');
        $response->assertSee('id="telegram-rotate-secret" class="form-check-input"', false);
    }

    public function test_admin_can_rotate_webhook_secret_and_only_the_new_secret_is_accepted(): void
    {
        $configuration = app(TelegramConfigurationService::class);
        $token = '123456789:ABCDEFGHIJKLMNOPQRSTUVWXYZabcdef_123456';
        $oldSecret = str_repeat('a', TelegramConfigurationService::WEBHOOK_SECRET_LENGTH);
        $configuration->save(true, $token, 'pscriptlab_bot', 10, $oldSecret);
        Settings::flushCache();

        Http::fake(['https://api.telegram.org/*' => Http::response([
            'ok' => true,
            'result' => true,
        ], 200)]);

        $this->actingAs($this->admin, 'admin')
            ->post(route('admin.settings.telegram.update'), [
                'telegram' => [
                    'enabled' => 1,
                    'bot_token' => '',
                    'bot_username' => 'pscriptlab_bot',
                    'pairing_ttl_minutes' => 10,
                    'regenerate_webhook_secret' => 1,
                ],
            ])
            ->assertRedirect();

        $newSecret = Crypt::decryptString($this->storedPayload()['webhook_secret']);

        $this->assertNotSame($oldSecret, $newSecret);
        $this->assertSame(TelegramConfigurationService::WEBHOOK_SECRET_LENGTH, strlen($newSecret));
        Http::assertSent(function (Request $request) use ($newSecret, $token) {
            return $request->url() === 'https://api.telegram.org/bot' . $token . '/setWebhook'
                && $request['secret_token'] === $newSecret;
        });

        $this->withHeader('X-Telegram-Bot-Api-Secret-Token', $oldSecret)
            ->postJson(route('telegram.webhook'), ['unexpected' => true])
            ->assertForbidden();

        $this->withHeader('X-Telegram-Bot-Api-Secret-Token', $newSecret)
            ->postJson(route('telegram.webhook'), ['unexpected' => true])
            ->assertOk()
            ->assertJson(['ok' => true]);
    }

    public function test_rejected_rotation_keeps_the_current_webhook_secret_active(): void
    {
        $configuration = app(TelegramConfigurationService::class);
        $token = '123456789:ABCDEFGHIJKLMNOPQRSTUVWXYZabcdef_123456';
        $currentSecret = str_repeat('b', TelegramConfigurationService::WEBHOOK_SECRET_LENGTH);
        $configuration->save(true, $token, 'pscriptlab_bot', 10, $currentSecret);
        Settings::flushCache();

        Http::fake(['https://api.telegram.org/*' => Http::response([
            'ok' => false,
            'error_code' => 500,
        ], 500)]);

        $this->actingAs($this->admin, 'admin')
            ->post(route('admin.settings.telegram.update'), [
                'telegram' => [
                    'enabled' => 1,
                    'bot_token' => '',
                    'bot_username' => 'pscriptlab_bot',
                    'pairing_ttl_minutes' => 10,
                    'regenerate_webhook_secret' => 1,
                ],
            ])
            ->assertRedirect();

        $this->assertSame(
            $currentSecret,
            Crypt::decryptString($this->storedPayload()['webhook_secret'])
        );
        Http::assertSent(fn (Request $request) => $request['secret_token'] !== $currentSecret);

        $this->withHeader('X-Telegram-Bot-Api-Secret-Token', $currentSecret)
            ->postJson(route('telegram.webhook'), ['unexpected' => true])
            ->assertOk()
            ->assertJson(['ok' => true]);
    }

    public function test_admin_can_rotate_webhook_secret_without_reentering_bot_token(): void
    {
        $configuration = app(TelegramConfigurationService::class);
        $token = '123456789:ABCDEFGHIJKLMNOPQRSTUVWXYZabcdef_123456';
        $oldSecret = $configuration->generateWebhookSecret();
        $configuration->save(true, $token, 'pscriptlab_bot', 10, $oldSecret);
        $oldFingerprint = $configuration->adminViewData()['webhook_secret_fingerprint'];

        Http::fake(['https://api.telegram.org/*' => Http::response([
            'ok' => true,
            'result' => true,
        ], 200)]);

        $this->actingAs($this->admin, 'admin')
            ->post(route('admin.settings.telegram.update'), [
                'telegram' => [
                    'enabled' => 1,
                    'bot_token' => '',
                    'bot_username' => 'pscriptlab_bot',
                    'pairing_ttl_minutes' => 10,
                    'regenerate_webhook_secret' => 1,
                ],
            ])
            ->assertRedirect();

        $payload = $this->storedPayload();
        $newSecret = Crypt::decryptString($payload['webhook_secret']);
        $newFingerprint = app(TelegramConfigurationService::class)
            ->adminViewData()['webhook_secret_fingerprint'];

        $this->assertNotSame($oldSecret, $newSecret);
        $this->assertSame(TelegramConfigurationService::WEBHOOK_SECRET_LENGTH, strlen($newSecret));
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9]+$/D', $newSecret);
        $this->assertNotSame($newSecret, $payload['webhook_secret']);
        $this->assertSame($token, Crypt::decryptString($payload['bot_token']));
        $this->assertNotSame($oldFingerprint, $newFingerprint);

        Http::assertSent(function (Request $request) use ($token, $newSecret) {
            return $request->url() === 'https://api.telegram.org/bot' . $token . '/setWebhook'
                && $request['secret_token'] === $newSecret;
        });
    }

    public function test_successful_rotation_replaces_the_webhook_trust_boundary(): void
    {
        $configuration = app(TelegramConfigurationService::class);
        $token = '123456789:ABCDEFGHIJKLMNOPQRSTUVWXYZabcdef_123456';
        $oldSecret = $configuration->generateWebhookSecret();
        $configuration->save(true, $token, 'pscriptlab_bot', 10, $oldSecret);

        Http::fake(['https://api.telegram.org/*' => Http::response([
            'ok' => true,
            'result' => true,
        ], 200)]);

        $this->actingAs($this->admin, 'admin')
            ->post(route('admin.settings.telegram.update'), [
                'telegram' => [
                    'enabled' => 1,
                    'bot_token' => '',
                    'bot_username' => 'pscriptlab_bot',
                    'pairing_ttl_minutes' => 10,
                    'regenerate_webhook_secret' => 1,
                ],
            ])
            ->assertRedirect();

        $newSecret = Crypt::decryptString($this->storedPayload()['webhook_secret']);

        $this->withHeader('X-Telegram-Bot-Api-Secret-Token', $oldSecret)
            ->postJson(route('telegram.webhook'), ['unexpected' => true])
            ->assertForbidden();

        $this->withHeader('X-Telegram-Bot-Api-Secret-Token', $newSecret)
            ->postJson(route('telegram.webhook'), ['unexpected' => true])
            ->assertOk()
            ->assertJson(['ok' => true]);
    }

    public function test_rejected_rotation_keeps_previous_secret_and_fingerprint(): void
    {
        $configuration = app(TelegramConfigurationService::class);
        $token = '123456789:ABCDEFGHIJKLMNOPQRSTUVWXYZabcdef_123456';
        $oldSecret = $configuration->generateWebhookSecret();
        $configuration->save(true, $token, 'pscriptlab_bot', 10, $oldSecret);
        $oldFingerprint = $configuration->adminViewData()['webhook_secret_fingerprint'];

        Http::fake(['https://api.telegram.org/*' => Http::response([
            'ok' => false,
            'error_code' => 401,
        ], 401)]);

        $this->actingAs($this->admin, 'admin')
            ->post(route('admin.settings.telegram.update'), [
                'telegram' => [
                    'enabled' => 1,
                    'bot_token' => '',
                    'bot_username' => 'pscriptlab_bot',
                    'pairing_ttl_minutes' => 10,
                    'regenerate_webhook_secret' => 1,
                ],
            ])
            ->assertRedirect();

        $payload = $this->storedPayload();
        $this->assertSame($oldSecret, Crypt::decryptString($payload['webhook_secret']));
        $this->assertSame(
            $oldFingerprint,
            app(TelegramConfigurationService::class)->adminViewData()['webhook_secret_fingerprint']
        );

        Http::assertSent(function (Request $request) use ($oldSecret) {
            return $request['secret_token'] !== $oldSecret;
        });
    }

    public function test_rotation_requires_telegram_to_remain_enabled(): void
    {
        $configuration = app(TelegramConfigurationService::class);
        $token = '123456789:ABCDEFGHIJKLMNOPQRSTUVWXYZabcdef_123456';
        $oldSecret = $configuration->generateWebhookSecret();
        $configuration->save(true, $token, 'pscriptlab_bot', 10, $oldSecret);
        Http::fake();

        $this->actingAs($this->admin, 'admin')
            ->post(route('admin.settings.telegram.update'), [
                'telegram' => [
                    'enabled' => 0,
                    'bot_token' => '',
                    'bot_username' => 'pscriptlab_bot',
                    'pairing_ttl_minutes' => 10,
                    'regenerate_webhook_secret' => 1,
                ],
            ])
            ->assertRedirect();

        Http::assertNothingSent();
        $payload = $this->storedPayload();
        $this->assertSame(1, $payload['enabled']);
        $this->assertSame($oldSecret, Crypt::decryptString($payload['webhook_secret']));
    }

    public function test_invalid_bot_token_is_rejected_without_calling_telegram(): void
    {
        Http::fake();

        $this->actingAs($this->admin, 'admin')
            ->post(route('admin.settings.telegram.update'), [
                'telegram' => [
                    'enabled' => 1,
                    'bot_token' => 'not-a-telegram-token',
                    'bot_username' => 'pscriptlab_bot',
                    'pairing_ttl_minutes' => 10,
                ],
            ])
            ->assertRedirect();

        Http::assertNothingSent();
        $this->assertSame(0, $this->storedPayload()['configured']);
    }

    private function storedPayload(): array
    {
        return json_decode((string) DB::table('settings')
            ->where('key', TelegramConfigurationService::SETTINGS_KEY)
            ->value('value'), true);
    }
}
