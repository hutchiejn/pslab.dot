<?php

namespace Tests\Unit\Services;

use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Notifications\Subscriptions\SubscriptionBillingRecoveryNotification;
use App\Services\SubscriptionBillingRecoveryReminderService;
use App\Services\StripeBillingService;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Mockery;
use Tests\Concerns\UsesMinimalBillingSchema;
use Tests\TestCase;

class SubscriptionBillingRecoveryReminderServiceTest extends TestCase
{
    use UsesMinimalBillingSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bootMinimalBillingSchema();
        $this->bootReminderSupportSchema();
        $this->seedReminderConfig();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_first_reminder_sends_immediately_for_overdue_stripe_subscriptions(): void
    {
        Carbon::setTestNow('2026-04-01 10:00:00');
        Notification::fake();

        [$user, $subscription] = $this->createBillingContext();

        $sent = app(SubscriptionBillingRecoveryReminderService::class)->sendDueReminders();

        $this->assertSame(1, $sent);

        $subscription->refresh();

        $this->assertTrue($subscription->billing_recovery_reminder_last_sent_at->equalTo(now()));
        $this->assertSame(1, $subscription->billing_recovery_reminder_count);

        Notification::assertSentTo($user, SubscriptionBillingRecoveryNotification::class);
    }

    public function test_scheduler_does_not_send_again_before_the_repeat_interval(): void
    {
        Carbon::setTestNow('2026-04-08 10:00:00');
        Notification::fake();

        [, $subscription] = $this->createBillingContext([
            'billing_recovery_reminder_last_sent_at' => now()->subDays(6),
            'billing_recovery_reminder_count' => 1,
        ]);

        $sent = app(SubscriptionBillingRecoveryReminderService::class)->sendDueReminders();

        $this->assertSame(0, $sent);

        $subscription->refresh();

        $this->assertSame(1, $subscription->billing_recovery_reminder_count);
        Notification::assertNothingSent();
    }

    public function test_reminder_repeats_for_locally_expired_failed_payments_after_interval(): void
    {
        Carbon::setTestNow('2026-04-09 10:00:00');
        Notification::fake();

        [$user, $subscription] = $this->createBillingContext([
            'stripe_status' => 'unpaid',
            'expired_at' => now()->subDay(),
            'expired_reason' => Subscription::EXPIRED_REASON_PAYMENT_GRACE,
            'billing_recovery_reminder_last_sent_at' => now()->subDays(7),
            'billing_recovery_reminder_count' => 1,
        ]);

        $sent = app(SubscriptionBillingRecoveryReminderService::class)->sendDueReminders();

        $this->assertSame(1, $sent);

        $subscription->refresh();

        $this->assertSame(2, $subscription->billing_recovery_reminder_count);
        Notification::assertSentTo($user, SubscriptionBillingRecoveryNotification::class);
    }

    public function test_disabled_recovery_reminders_do_not_send_or_update_tracking(): void
    {
        Carbon::setTestNow('2026-04-01 10:00:00');
        Notification::fake();
        $this->seedReminderConfig([
            'billing_recovery_reminder_enabled' => 0,
        ]);

        [, $subscription] = $this->createBillingContext();

        $sent = app(SubscriptionBillingRecoveryReminderService::class)->sendDueReminders();

        $this->assertSame(0, $sent);

        $subscription->refresh();

        $this->assertNull($subscription->billing_recovery_reminder_last_sent_at);
        $this->assertSame(0, $subscription->billing_recovery_reminder_count);
        Notification::assertNothingSent();
    }

    public function test_missing_smtp_or_template_requirements_skip_the_reminder_run(): void
    {
        Carbon::setTestNow('2026-04-01 10:00:00');
        Notification::fake();
        $this->seedReminderConfig([], false, false);

        [, $subscription] = $this->createBillingContext();

        $sent = app(SubscriptionBillingRecoveryReminderService::class)->sendDueReminders();

        $this->assertSame(0, $sent);

        $subscription->refresh();

        $this->assertNull($subscription->billing_recovery_reminder_last_sent_at);
        $this->assertSame(0, $subscription->billing_recovery_reminder_count);
        Notification::assertNothingSent();
    }

    public function test_due_reminders_refresh_stale_local_stripe_state_before_filtering_in_local_mode(): void
    {
        Carbon::setTestNow('2026-04-01 10:00:00');
        Notification::fake();

        [$user, $subscription] = $this->createBillingContext([
            'stripe_status' => 'active',
            'overdue_started_at' => null,
            'grace_ends_at' => null,
        ]);

        $mock = Mockery::mock(StripeBillingService::class);
        $mock->shouldReceive('refreshLocalSubscriptionState')
            ->once()
            ->with(Mockery::on(fn ($passed) => (int) $passed->id === (int) $subscription->id), true)
            ->andReturnUsing(function () use ($subscription) {
                $subscription->forceFill([
                    'stripe_status' => 'past_due',
                    'overdue_started_at' => now(),
                    'grace_ends_at' => now()->addDays(7),
                ])->save();

                return $subscription->fresh(['user', 'plan']);
            });

        $this->app->instance(StripeBillingService::class, $mock);

        $sent = app(SubscriptionBillingRecoveryReminderService::class)->sendDueReminders();

        $this->assertSame(1, $sent);

        $subscription->refresh();

        $this->assertSame('past_due', $subscription->stripe_status);
        $this->assertSame(1, $subscription->billing_recovery_reminder_count);
        Notification::assertSentTo($user, SubscriptionBillingRecoveryNotification::class);
    }

    protected function createBillingContext(array $subscriptionOverrides = []): array
    {
        $user = User::factory()->create();
        $plan = Plan::factory()->create([
            'price' => 29,
            'stripe_price_id' => 'price_standard_monthly_' . uniqid(),
        ]);

        $subscription = Subscription::withoutEvents(function () use ($user, $plan, $subscriptionOverrides) {
            return Subscription::factory()->create(array_merge([
                'user_id' => $user->id,
                'plan_id' => $plan->id,
                'status' => Subscription::STATUS_ACTIVE,
                'expiry_at' => now()->addMonth(),
                'stripe_subscription_id' => 'sub_' . uniqid(),
                'stripe_status' => 'past_due',
                'cancel_at_period_end' => false,
                'grace_ends_at' => now()->addDays(7),
                'billing_recovery_reminder_count' => 0,
            ], $subscriptionOverrides));
        });

        $user->setRelation('subscription', $subscription);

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

    protected function seedReminderConfig(array $subscriptionOverrides = [], bool $smtpEnabled = true, bool $templateEnabled = true): void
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
                    'status' => $smtpEnabled ? 1 : 0,
                ]),
            ],
            [
                'key' => 'subscription',
                'value' => json_encode(array_merge([
                    'about_to_expire_reminder' => 3,
                    'expired_reminder' => 3,
                    'tradingview_expired_delay_days' => 0,
                    'delete_expired' => 7,
                    'stripe_grace_period' => 7,
                    'billing_recovery_reminder_enabled' => 1,
                    'billing_recovery_reminder_interval_days' => 7,
                ], $subscriptionOverrides)),
            ],
        ]);

        DB::table('mail_templates')->insert([
            'lang' => 'en',
            'alias' => 'subscription_billing_recovery',
            'name' => 'Subscription Billing Recovery Reminder',
            'subject' => 'Action needed to restore your subscription',
            'body' => '<p>{{billing_url}}</p>',
            'shortcodes' => json_encode([
                'billing_url' => 'Billing Center URL',
            ]),
            'status' => $templateEnabled ? 1 : 0,
        ]);

        $this->resetSettingsCache();
    }
}
