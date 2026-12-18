<?php

namespace Tests\Concerns;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

trait UsesMinimalTelegramSchema
{
    protected function bootMinimalTelegramSchema(): void
    {
        Config::set('database.default', 'sqlite');
        Config::set('database.connections.sqlite.database', ':memory:');
        Config::set('cache.default', 'array');
        Config::set('services.telegram', [
            'enabled' => true,
            'token' => 'test-bot-token',
            'username' => 'PineScriptLabBot',
            'webhook_secret' => 'telegram-test_secret',
            'pairing_ttl_minutes' => 10,
        ]);

        DB::purge('sqlite');
        DB::reconnect('sqlite');
        DB::statement('PRAGMA foreign_keys=ON');

        foreach (['telegram_pairing_tokens', 'telegram_connections', 'settings', 'users'] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('firstname')->nullable();
            $table->string('lastname')->nullable();
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password')->nullable();
            $table->rememberToken();
            $table->string('avatar')->nullable();
            $table->text('address')->nullable();
            $table->string('timezone')->nullable();
            $table->boolean('google2fa_status')->default(false);
            $table->text('google2fa_secret')->nullable();
            $table->boolean('status')->default(true);
            $table->timestamps();
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->longText('value')->nullable();
        });

        Schema::create('telegram_connections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->unsignedBigInteger('telegram_user_id')->nullable()->unique();
            $table->bigInteger('telegram_chat_id')->nullable()->unique();
            $table->string('telegram_username', 64)->nullable();
            $table->boolean('is_active')->default(false);
            $table->boolean('notifications_enabled')->default(true);
            $table->json('preferences')->nullable();
            $table->timestamp('connected_at')->nullable();
            $table->timestamp('last_verified_at')->nullable();
            $table->timestamp('disconnected_at')->nullable();
            $table->timestamp('disabled_at')->nullable();
            $table->string('disabled_reason', 40)->nullable();
            $table->timestamps();
        });

        Schema::create('telegram_pairing_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->char('token_hash', 64)->unique();
            $table->timestamp('expires_at')->index();
            $table->timestamp('consumed_at')->nullable();
            $table->timestamps();
        });

    }

    protected function createTelegramTestUser(array $overrides = []): User
    {
        static $sequence = 0;
        $sequence++;

        return User::withoutEvents(fn () => User::query()->create(array_merge([
            'firstname' => 'Telegram',
            'lastname' => 'User',
            'email' => "telegram-user-{$sequence}@example.test",
            'email_verified_at' => now(),
            'password' => 'test-password-hash',
            'google2fa_status' => false,
            'status' => true,
        ], $overrides)));
    }

    protected function tokenFromTelegramLink(string $link): string
    {
        parse_str((string) parse_url($link, PHP_URL_QUERY), $query);

        return (string) ($query['start'] ?? '');
    }
}
