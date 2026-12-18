<?php

namespace Tests\Isolation;

use App\Http\Controllers\Gateways\MollieController;
use App\Models\Plan;
use App\Models\Settings;
use App\Models\Subscription;
use App\Models\Transaction;
use App\Models\User;
use App\Services\UserTimezoneService;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\UsesMinimalBillingSchema;
use Tests\TestCase;

final class UpgradeCompatibilityTest extends TestCase
{
    use UsesMinimalBillingSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootMinimalBillingSchema();
        Schema::create('settings', static function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->text('value');
        });
        DB::table('settings')->insert([
            ['key' => 'general', 'value' => json_encode(['date_format' => 13])],
            ['key' => 'subscription', 'value' => json_encode(['about_to_expire_reminder' => 3])],
            ['key' => 'currency', 'value' => json_encode(['code' => 'EUR'])],
        ]);
        (new \ReflectionProperty(Settings::class, 'settingsTableExists'))->setValue(null, null);
        Settings::flushCache();
    }

    public function test_localized_datetime_preserves_utc_input_and_destination_timezone(): void
    {
        app()->setLocale('fr');
        $service = app(UserTimezoneService::class);

        $this->assertNull($service->formatDateForTimezone(null));
        $this->assertSame('06 avril, 2026', $service->formatDateForTimezone(
            '7 avril 2026 02:55:00',
            'America/Los_Angeles'
        ));
        $this->assertSame('07 avril, 2026', $service->formatDateForTimezone(
            Carbon::parse('2026-04-07 02:55:00', 'Asia/Singapore')
        ));
    }

    public function test_subscription_reminder_preserves_the_whole_day_threshold(): void
    {
        $this->travelTo(Carbon::parse('2026-04-07 12:00:00', 'UTC'));
        $plan = new Plan(['is_free' => false]);
        $subscription = new Subscription(['status' => Subscription::STATUS_ACTIVE]);
        $subscription->setRelation('plan', $plan);
        $subscription->expiry_at = now()->addDays(3)->addHours(23);
        $this->assertTrue($subscription->isAboutToExpire());
        $subscription->expiry_at = now()->addDays(4);
        $this->assertFalse($subscription->isAboutToExpire());
        $subscription->expiry_at = now();
        $this->assertFalse($subscription->isAboutToExpire());
    }

    public function test_mollie_payment_lookup_checkout_and_duplicate_callback_are_preserved(): void
    {
        Schema::create('payment_gateways', static function (Blueprint $table) {
            $table->id();
            $table->string('alias');
            $table->float('fees');
            $table->text('credentials');
        });
        Schema::create('transactions', static function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('checkout_id');
            $table->string('payment_id')->nullable();
            $table->unsignedBigInteger('payment_gateway_id')->nullable();
            $table->unsignedInteger('status');
            $table->unsignedInteger('type');
            $table->decimal('total', 10, 2);
            $table->decimal('fees', 10, 2)->default(0);
            $table->timestamps();
        });
        $gatewayId = DB::table('payment_gateways')->insertGetId([
            'alias' => 'mollie', 'fees' => 5,
            'credentials' => json_encode(['api_key' => 'test_'.str_repeat('x', 32)]),
        ]);
        $userId = DB::table('users')->insertGetId(['email' => 'gateway@example.invalid']);
        $this->actingAs(User::query()->findOrFail($userId));
        $transaction = Transaction::create([
            'checkout_id' => 'fixture-checkout', 'user_id' => $userId,
            'type' => 0, 'total' => 20, 'status' => Transaction::STATUS_UNPAID,
        ]);
        $transaction->setRelation('plan', new Plan(['name' => 'Fixture', 'interval' => 1]));
        $id = 'tr_upgrade_fixture';
        $response = [
            'resource' => 'payment', 'id' => $id, 'status' => 'open',
            'metadata' => ['order_id' => $transaction->id],
            'amount' => ['currency' => 'EUR', 'value' => '21.00'],
            '_links' => ['checkout' => ['href' => 'https://checkout.example.invalid/payment']],
        ];
        Http::preventStrayRequests();
        Http::fake([
            'https://api.mollie.com/v2/payments' => Http::response($response, 201),
            'https://api.mollie.com/v2/payments/'.$id => Http::sequence()
                ->push($response)
                ->push($response)
                ->push(array_replace($response, ['status' => 'paid', 'metadata' => ['order_id' => 0]]))
                ->push(array_replace($response, ['status' => 'paid'])),
        ]);

        $checkout = json_decode(MollieController::process($transaction), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame(['error' => false, 'redirectUrl' => 'https://checkout.example.invalid/payment'], $checkout);
        $this->assertSame($id, $transaction->fresh()->payment_id);
        $transaction->update(['status' => Transaction::STATUS_PENDING]);
        $controller = new MollieController();
        $request = Request::create('/ipn/mollie', 'GET', ['checkoutId' => 'fixture-checkout']);
        $controller->ipn($request);
        $this->assertTrue($transaction->fresh()->isPending());
        $controller->ipn($request);
        $this->assertTrue($transaction->fresh()->isPending());
        $controller->ipn($request);
        $this->assertTrue($transaction->fresh()->isPaid());
        $this->assertSame($gatewayId, $transaction->fresh()->payment_gateway_id);
        $this->assertSame(21.0, (float) $transaction->fresh()->total);
        $controller->ipn($request);
        $this->assertSame(21.0, (float) $transaction->fresh()->total);
        Http::assertSentCount(5);
    }

    public function test_symbols_migration_preserves_populated_sqlite_rows(): void
    {
        Schema::create('symbols', static function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('exchange_id');
            $table->string('name', 30);
            $table->unique(['exchange_id', 'name']);
        });
        DB::table('symbols')->insert(['exchange_id' => 1, 'name' => 'FIXTURE']);
        $migration = require database_path('migrations/2026_04_14_053227_update_symbols_table_with_metadata_and_logo.php');
        $migration->up();

        $this->assertSame('FIXTURE', DB::table('symbols')->value('symbol'));
        $this->assertFalse(collect(Schema::getColumns('symbols'))->firstWhere('name', 'symbol')['nullable']);
        $this->assertTrue(Schema::hasIndex('symbols', ['exchange_id', 'name'], 'unique'));

        $migration->down();
        $this->assertSame('FIXTURE', DB::table('symbols')->value('name'));
        $this->assertFalse(Schema::hasColumn('symbols', 'symbol'));
    }

    public function test_dormant_manual_coin_maintenance_refuses_an_unavailable_policy(): void
    {
        $settings = app(\App\Services\TradingBots\BotSettingsService::class);
        $this->assertFalse(is_callable([$settings, 'manualCoinDemoSettings']));
        $this->artisan('bots:maintain-manual-coin-demo')
            ->expectsOutput('Manual coin DEMO policy is unavailable. Maintenance did not run.')
            ->assertFailed();
        Http::assertNothingSent();
    }

    public function test_gd_upload_resize_and_webp_conversion_preserve_the_image(): void
    {
        $file = \Illuminate\Http\UploadedFile::fake()->image('fixture.png', 48, 36);
        $location = storage_path('framework/upgrade-image-fixture').DIRECTORY_SEPARATOR;
        $path = imageUpload($file, $location, '24x18', 'fixture');

        try {
            $this->assertSame([24, 18, IMAGETYPE_PNG], array_slice(getimagesize($path), 0, 3));
            $encoded = app(\App\Methods\ImageToWebp::class)->convert($path);
            $this->assertSame([24, 18, IMAGETYPE_WEBP], array_slice(getimagesizefromstring($encoded), 0, 3));
        } finally {
            unlink($path);
            rmdir($location);
        }
    }
}
