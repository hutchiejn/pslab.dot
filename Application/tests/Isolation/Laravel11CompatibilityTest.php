<?php

namespace Tests\Isolation;

use App\Http\Middleware\VerifyCsrfToken;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Mollie\Laravel\Facades\Mollie;
use Tests\TestCase;

final class Laravel11CompatibilityTest extends TestCase
{
    public function test_billing_migrations_preserve_the_database_money_definitions(): void
    {
        $this->createUsersTable();
        Schema::create('coupons', static fn (Blueprint $table) => $table->id());

        $this->migrateFixture('create_payment_gateways_table');
        $this->migrateFixture('create_plans_table');
        $this->migrateFixture('create_transactions_table');

        $mysql = DB::connection()->getDriverName() === 'mysql';
        $types = [
            'payment_gateways' => ['min' => $mysql ? 'double(10,2)' : 'float'],
            'plans' => ['price' => $mysql ? 'float(10,2)' : 'float'],
            'transactions' => array_fill_keys(['price', 'tax', 'fees', 'total'], $mysql ? 'float(10,2)' : 'float'),
        ];

        foreach ($types as $table => $columns) {
            foreach ($columns as $name => $type) {
                $this->assertSame($type, Schema::getColumnType($table, $name, true));
            }
        }
    }

    public function test_session_guards_and_sanctum_preserve_authentication_boundaries(): void
    {
        $this->createUsersTable();
        Schema::create('admins', static function (Blueprint $table) {
            $table->id();
            $table->string('email');
            $table->string('password');
        });
        $this->migrateFixture('create_personal_access_tokens_table');

        $email = 'laravel11-fixture@example.invalid';
        $password = 'local-fixture-only';
        config(['hashing.bcrypt.rounds' => 6]);
        $oldHash = Hash::make($password, ['rounds' => 4]);
        DB::table('users')->insert(['email' => $email, 'password' => $oldHash]);
        $this->assertTrue(User::withoutEvents(fn () => Auth::guard('web')->attempt(['email' => $email, 'password' => $password])));
        $this->assertFalse(Auth::guard('admin')->check());
        $this->assertNotSame($oldHash, DB::table('users')->value('password'));
        Auth::guard('web')->logout();

        $this->assertSame(VerifyCsrfToken::class, config('sanctum.middleware.validate_csrf_token'));
        $this->assertNotContains(
            \Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful::class,
            app(\Illuminate\Contracts\Http\Kernel::class)->getMiddlewareGroups()['api']
        );
        $user = User::query()->firstOrFail();
        $token = $user->createToken('local-fixture');
        Auth::forgetGuards();
        $this->withToken($token->plainTextToken)->getJson('/api/user')->assertOk()->assertJsonPath('id', $user->id);
        $token->accessToken->delete();
        Auth::forgetGuards();
        $this->getJson('/api/user')->assertUnauthorized();
    }

    public function test_mollie_wrapper_preserves_payment_lookup_and_checkout_fields(): void
    {
        config(['mollie.key' => 'test_'.str_repeat('x', 32)]);
        $id = 'tr_stagec1';
        $metadata = ['order_id' => 42];
        $response = [
            'resource' => 'payment',
            'id' => $id,
            'status' => 'paid',
            'metadata' => $metadata,
            '_links' => ['checkout' => ['href' => 'https://checkout.example.invalid/payment']],
        ];
        Http::fake([
            'https://api.mollie.com/v2/payments' => Http::response($response, 201),
            'https://api.mollie.com/v2/payments/'.$id => Http::response($response),
        ]);

        $endpoint = Mollie::api()->payments;
        $created = $endpoint->create([
            'amount' => ['currency' => 'EUR', 'value' => '12.35'],
            'description' => 'local fixture',
            'redirectUrl' => 'https://app.example.invalid/return',
            'metadata' => $metadata,
        ]);
        $this->assertSame($id, $created->id);
        $loaded = $endpoint->get($created->id);
        $this->assertSame('paid', $loaded->status instanceof \BackedEnum ? $loaded->status->value : $loaded->status);
        $this->assertSame(42, $loaded->metadata->order_id);
        $this->assertSame('https://checkout.example.invalid/payment', $loaded->getCheckoutUrl());
        Http::assertSentCount(2);
    }

    private function createUsersTable(): void
    {
        Schema::create('users', static function (Blueprint $table) {
            $table->id();
            $table->string('email');
            $table->string('password');
            $table->rememberToken();
            $table->timestamps();
        });
    }

    private function migrateFixture(string $name): void
    {
        $files = glob(database_path('migrations/*_'.$name.'.php'));
        $this->assertCount(1, $files);
        $migration = require $files[0];
        if (!is_object($migration)) {
            $migration = new \CreatePaymentGatewaysTable();
        }
        $migration->up();
    }
}
