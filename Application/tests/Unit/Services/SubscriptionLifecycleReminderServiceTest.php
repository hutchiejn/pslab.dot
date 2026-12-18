<?php

namespace Tests\Unit\Services;

use App\Models\Plan;
use App\Models\Settings;
use App\Models\Subscription;
use App\Models\TradingviewUsername;
use App\Models\UserPlanPinescriptAccess;
use App\Models\User;
use App\Notifications\Subscriptions\SubscriptionAboutToExpiredNotification;
use App\Notifications\Subscriptions\SubscriptionExpiredNotification;
use App\Services\SubscriptionLifecycleReminderService;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\UsesMinimalBillingSchema;
use Tests\TestCase;

class SubscriptionLifecycleReminderServiceTest extends TestCase
{
    use UsesMinimalBillingSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bootMinimalBillingSchema();
        $this->bootReminderSupportSchema();
        $this->bootTradingviewAccessSchema();
        $this->resetSettingsState();
        $this->seedReminderConfig();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_expired_reminders_are_sent_once_per_user_and_mark_all_matching_subscriptions(): void
    {
        Carbon::setTestNow('2026-04-06 10:00:00');
        Notification::fake();

        [$firstUser, $firstPlan] = $this->createUserPlanContext();
        [$secondUser, $secondPlan] = $this->createUserPlanContext();

        $primaryExpired = $this->createSubscription($firstUser, $firstPlan, [
            'stripe_subscription_id' => null,
            'expiry_at' => now()->subDays(5),
        ]);
        $secondaryExpired = $this->createSubscription($firstUser, $firstPlan, [
            'stripe_subscription_id' => null,
            'expiry_at' => now()->subDays(8),
        ]);
        $futureSubscription = $this->createSubscription($firstUser, $firstPlan, [
            'stripe_subscription_id' => null,
            'expiry_at' => now()->addDay(),
        ]);
        $otherUserExpired = $this->createSubscription($secondUser, $secondPlan, [
            'stripe_subscription_id' => null,
            'expiry_at' => now()->subDays(4),
        ]);

        $sent = app(SubscriptionLifecycleReminderService::class)->sendExpiredReminders();

        $this->assertSame(2, $sent);
        $this->assertSame(1, Notification::sent($firstUser, SubscriptionExpiredNotification::class)->count());
        $this->assertSame(1, Notification::sent($secondUser, SubscriptionExpiredNotification::class)->count());

        $this->assertSame(1, (int) $primaryExpired->fresh()->expired_reminder);
        $this->assertSame(1, (int) $secondaryExpired->fresh()->expired_reminder);
        $this->assertSame(1, (int) $otherUserExpired->fresh()->expired_reminder);
        $this->assertSame(0, (int) $futureSubscription->fresh()->expired_reminder);
    }

    public function test_about_to_expire_reminders_are_sent_once_per_user_and_mark_all_matching_subscriptions(): void
    {
        Carbon::setTestNow('2026-04-06 10:00:00');
        Notification::fake();

        [$user, $plan] = $this->createUserPlanContext();

        $soonSubscription = $this->createSubscription($user, $plan, [
            'stripe_subscription_id' => null,
            'expiry_at' => now()->addDay(),
        ]);
        $laterSubscription = $this->createSubscription($user, $plan, [
            'stripe_subscription_id' => null,
            'expiry_at' => now()->addDays(2),
        ]);
        $wholeDayEdge = $this->createSubscription($user, $plan, [
            'stripe_subscription_id' => null,
            'expiry_at' => now()->addDays(3)->addHours(23),
        ]);
        $notDueYet = $this->createSubscription($user, $plan, [
            'stripe_subscription_id' => null,
            'expiry_at' => now()->addDays(4),
        ]);

        $sent = app(SubscriptionLifecycleReminderService::class)->sendAboutToExpireReminders();

        $this->assertSame(1, $sent);
        $this->assertSame(1, Notification::sent($user, SubscriptionAboutToExpiredNotification::class)->count());

        $this->assertSame(1, (int) $soonSubscription->fresh()->about_to_expire_reminder);
        $this->assertSame(1, (int) $laterSubscription->fresh()->about_to_expire_reminder);
        $this->assertSame(1, (int) $wholeDayEdge->fresh()->about_to_expire_reminder);
        $this->assertSame(0, (int) $notDueYet->fresh()->about_to_expire_reminder);
    }

    public function test_expired_reminder_runs_tradingview_expiry_sync_even_when_the_email_template_is_disabled(): void
    {
        Carbon::setTestNow('2026-04-06 10:00:00');
        Notification::fake();

        DB::table('mail_templates')
            ->where('alias', 'subscription_expired')
            ->update(['status' => false]);

        [$user, $plan] = $this->createUserPlanContext();

        $this->createSubscription($user, $plan, [
            'stripe_subscription_id' => null,
            'expiry_at' => now()->subDay(),
        ]);

        $username = TradingviewUsername::create([
            'user_id' => $user->id,
            'username' => 'expired-sync-user',
            'status' => TradingviewUsername::STATUS_APPROVED,
        ]);

        UserPlanPinescriptAccess::create([
            'user_id' => $user->id,
            'tradingview_username_id' => $username->id,
            'script_id' => 1,
            'status' => UserPlanPinescriptAccess::STATUS_GRANTED,
        ]);

        $sent = app(SubscriptionLifecycleReminderService::class)->sendExpiredReminders(now());

        $this->assertSame(0, $sent);
        Notification::assertNothingSent();
        $this->assertSame(TradingviewUsername::STATUS_EXPIRED, $username->fresh()->status);
    }

    protected function createUserPlanContext(): array
    {
        return [
            User::factory()->create(),
            Plan::factory()->create([
                'price' => 29,
                'stripe_price_id' => 'price_standard_monthly_' . uniqid(),
            ]),
        ];
    }

    protected function createSubscription(User $user, Plan $plan, array $overrides = []): Subscription
    {
        return Subscription::withoutEvents(function () use ($user, $plan, $overrides) {
            return Subscription::factory()->create(array_merge([
                'user_id' => $user->id,
                'plan_id' => $plan->id,
                'status' => Subscription::STATUS_ACTIVE,
                'expiry_at' => now()->addMonth(),
                'about_to_expire_reminder' => false,
                'expired_reminder' => false,
            ], $overrides));
        });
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

    protected function bootTradingviewAccessSchema(): void
    {
        Schema::dropIfExists('user_plan_pinescript_access');
        Schema::dropIfExists('tradingview_usernames');

        Schema::create('tradingview_usernames', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('username');
            $table->integer('status');
            $table->timestamps();
        });

        Schema::create('user_plan_pinescript_access', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('tradingview_username_id');
            $table->unsignedBigInteger('script_id');
            $table->integer('status');
            $table->timestamps();
        });
    }

    protected function seedReminderConfig(): void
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
                'alias' => 'subscription_expired',
                'name' => 'Subscription Expired Reminder',
                'subject' => 'Your subscription has expired',
                'body' => '<p>{{plan}}</p>',
                'shortcodes' => json_encode([
                    'plan' => 'Plan Name',
                ]),
                'status' => true,
            ],
            [
                'lang' => 'en',
                'alias' => 'subscription_about_expired',
                'name' => 'Subscription About To Expire Reminder',
                'subject' => 'Your subscription is about to expire',
                'body' => '<p>{{plan}}</p>',
                'shortcodes' => json_encode([
                    'plan' => 'Plan Name',
                ]),
                'status' => true,
            ],
        ]);
    }

    protected function resetSettingsState(): void
    {
        $reflection = new \ReflectionClass(Settings::class);
        $property = $reflection->getProperty('settingsTableExists');
        $property->setValue(null, null);

        Settings::flushCache();
    }
}
