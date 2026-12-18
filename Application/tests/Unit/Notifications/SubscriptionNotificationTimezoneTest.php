<?php

namespace Tests\Unit\Notifications;

use App\Models\Plan;
use App\Models\Settings;
use App\Models\Subscription;
use App\Models\User;
use App\Notifications\Subscriptions\SubscriptionAboutToExpiredNotification;
use App\Notifications\Subscriptions\SubscriptionExpiredNotification;
use App\Notifications\Subscriptions\SubscriptionSuccessfulNotification;
use App\Services\StripeBillingService;
use App\Services\SubscriptionBillingRecoveryReminderService;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Mockery;
use Tests\Concerns\UsesMinimalBillingSchema;
use Tests\TestCase;

class SubscriptionNotificationTimezoneTest extends TestCase
{
    use UsesMinimalBillingSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bootMinimalBillingSchema();
        $this->bootUserTimezoneSchema();
        $this->bootReminderSupportSchema();
        $this->seedMailSettings();
        (new \ReflectionProperty(Settings::class, 'settingsTableExists'))->setValue(null, null);
        Settings::flushCache();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        Mockery::close();

        parent::tearDown();
    }

    public function test_subscription_emails_use_the_users_saved_timezone_for_expiry_dates(): void
    {
        config(['app.timezone' => 'Asia/Manila']);

        [$user, $subscription] = $this->createSubscriptionContext([
            'timezone' => 'Asia/Singapore',
        ], [
            'expiry_at' => Carbon::parse('2026-04-07 02:55:00', 'UTC'),
        ]);

        $expected = 'Apr 07, 2026 10:55 AM';

        $this->assertSame(
            $expected,
            (new SubscriptionAboutToExpiredNotification($subscription))
                ->toMail($user)
                ->viewData['short_codes']['{{expiry_date}}']
        );

        $this->assertSame(
            $expected,
            (new SubscriptionExpiredNotification($subscription))
                ->toMail($user)
                ->viewData['short_codes']['{{expiry_date}}']
        );

        $this->assertSame(
            $expected,
            (new SubscriptionSuccessfulNotification($subscription))
                ->toMail($user)
                ->viewData['short_codes']['{{expiry_date}}']
        );
    }

    public function test_billing_recovery_context_uses_the_users_saved_timezone_for_dates(): void
    {
        config(['app.timezone' => 'Asia/Manila']);

        [$user, $subscription] = $this->createSubscriptionContext([
            'timezone' => 'America/Los_Angeles',
        ], [
            'grace_ends_at' => Carbon::parse('2026-04-07 02:55:00', 'UTC'),
            'expired_at' => Carbon::parse('2026-04-08 02:55:00', 'UTC'),
            'stripe_subscription_id' => 'sub_timezone_test',
            'stripe_status' => 'past_due',
        ]);

        $service = new SubscriptionBillingRecoveryReminderService(
            Mockery::mock(StripeBillingService::class)
        );

        $context = $service->buildNotificationContext($subscription);

        $this->assertSame('Apr 06, 2026 07:55 PM', $context['grace_end_date']);
        $this->assertSame('Apr 07, 2026 07:55 PM', $context['expiry_date']);
    }

    protected function createSubscriptionContext(array $userOverrides = [], array $subscriptionOverrides = []): array
    {
        $user = User::factory()->create(array_merge([
            'timezone' => 'UTC',
        ], $userOverrides));

        $plan = Plan::factory()->create([
            'price' => 29,
            'stripe_price_id' => 'price_standard_monthly_' . uniqid(),
        ]);

        $subscription = Subscription::withoutEvents(function () use ($user, $plan, $subscriptionOverrides) {
            return Subscription::factory()->create(array_merge([
                'user_id' => $user->id,
                'plan_id' => $plan->id,
                'status' => Subscription::STATUS_ACTIVE,
                'expiry_at' => Carbon::parse('2026-04-07 02:55:00', 'UTC'),
            ], $subscriptionOverrides));
        });

        $subscription->setRelation('user', $user);
        $subscription->setRelation('plan', $plan);

        return [$user, $subscription];
    }

    protected function bootReminderSupportSchema(): void
    {
        Schema::dropIfExists('mail_templates');
        Schema::dropIfExists('settings');

        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->text('value');
        });

        Schema::create('mail_templates', function (Blueprint $table) {
            $table->id();
            $table->string('lang');
            $table->string('alias');
            $table->string('name');
            $table->string('subject');
            $table->text('body');
            $table->text('shortcodes')->nullable();
            $table->boolean('status')->default(true);
        });
    }

    protected function bootUserTimezoneSchema(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('timezone', 150)->nullable()->after('address');
        });
    }

    protected function seedMailSettings(): void
    {
        DB::table('settings')->delete();
        DB::table('mail_templates')->delete();

        DB::table('settings')->insert([
            [
                'key' => 'general',
                'value' => json_encode([
                    'site_name' => 'Pinescript Lab',
                    'date_format' => '10',
                ]),
            ],
            [
                'key' => 'smtp',
                'value' => json_encode([
                    'status' => 1,
                ]),
            ],
            [
                'key' => 'subscription',
                'value' => json_encode([
                    'about_to_expire_reminder' => 3,
                    'expired_reminder' => 3,
                    'tradingview_expired_delay_days' => 0,
                    'delete_expired' => 7,
                    'stripe_grace_period' => 7,
                    'billing_recovery_reminder_enabled' => 1,
                    'billing_recovery_reminder_interval_days' => 7,
                ]),
            ],
        ]);

        DB::table('mail_templates')->insert([
            [
                'lang' => 'en',
                'alias' => 'subscription_about_expired',
                'name' => 'Subscription About To Expire Reminder',
                'subject' => 'Your subscription is about to expire',
                'body' => '<p>{{expiry_date}}</p>',
                'shortcodes' => json_encode([
                    'expiry_date' => 'Expiry Date',
                ]),
                'status' => true,
            ],
            [
                'lang' => 'en',
                'alias' => 'subscription_expired',
                'name' => 'Subscription Expired Reminder',
                'subject' => 'Your subscription expired',
                'body' => '<p>{{expiry_date}}</p>',
                'shortcodes' => json_encode([
                    'expiry_date' => 'Expiry Date',
                ]),
                'status' => true,
            ],
            [
                'lang' => 'en',
                'alias' => 'subscription_successful',
                'name' => 'Subscription Successful',
                'subject' => 'Your subscription is active',
                'body' => '<p>{{expiry_date}}</p>',
                'shortcodes' => json_encode([
                    'expiry_date' => 'Expiry Date',
                ]),
                'status' => true,
            ],
        ]);
    }
}
