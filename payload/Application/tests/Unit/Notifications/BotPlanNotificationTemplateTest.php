<?php

namespace Tests\Unit\Notifications;

use App\Models\Plan;
use App\Models\Settings;
use App\Models\Subscription;
use App\Models\User;
use App\Notifications\Subscriptions\BotPlanEnforcementAppliedNotification;
use App\Notifications\Subscriptions\BotPlanLimitsScheduledNotification;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\UsesMinimalBillingSchema;
use Tests\TestCase;

class BotPlanNotificationTemplateTest extends TestCase
{
    use UsesMinimalBillingSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bootMinimalBillingSchema();
        $this->bootTemplateSupportSchema();
        $this->seedTemplateSettings();
        (new \ReflectionProperty(Settings::class, 'settingsTableExists'))->setValue(null, null);
        Settings::flushCache();
    }

    public function test_scheduled_bot_plan_email_uses_mail_template(): void
    {
        [$user, $plan] = $this->createUserAndPlan();

        $mail = (new BotPlanLimitsScheduledNotification(
            $plan,
            Carbon::parse('2026-06-15 06:10:17', 'UTC')
        ))->toMail($user);

        $this->assertSame('Template scheduled subject', $mail->subject);
        $this->assertSame('vendor.emails.default', $mail->markdown);
        $this->assertSame('<p>{{active_bot_limit}} {{allowed_exchanges}}</p>', $mail->viewData['body']);
        $this->assertSame('1 Active Bot', $mail->viewData['short_codes']['{{active_bot_limit}}']);
        $this->assertSame('All Exchanges', $mail->viewData['short_codes']['{{allowed_exchanges}}']);
        $this->assertSame(route('user.bots.index'), $mail->viewData['short_codes']['{{bots_page_url}}']);
    }

    public function test_enforcement_applied_email_uses_mail_template(): void
    {
        [$user, $plan] = $this->createUserAndPlan();
        $subscription = Subscription::withoutEvents(function () use ($user, $plan) {
            return Subscription::factory()->create([
                'user_id' => $user->id,
                'plan_id' => $plan->id,
                'status' => Subscription::STATUS_ACTIVE,
                'expiry_at' => now()->addMonth(),
            ]);
        });

        $mail = (new BotPlanEnforcementAppliedNotification(
            $plan,
            collect([
                (object) [
                    'name' => 'ETH Bot',
                    'symbol' => 'ETHUSDT',
                    'exchangeApiKey' => null,
                ],
            ]),
            true,
            $subscription
        ))->toMail($user);

        $this->assertSame('Template applied subject', $mail->subject);
        $this->assertSame('vendor.emails.default', $mail->markdown);
        $this->assertSame('<p>{{paused_bots}} {{open_position_notice}}</p>', $mail->viewData['body']);
        $this->assertStringContainsString('ETH Bot', $mail->viewData['short_codes']['{{paused_bots}}']);
        $this->assertStringContainsString('open positions', $mail->viewData['short_codes']['{{open_position_notice}}']);
    }

    public function test_bot_sharing_removal_email_uses_the_specific_advance_notice_template(): void
    {
        [$user, $plan] = $this->createUserAndPlan();

        $mail = (new BotPlanLimitsScheduledNotification(
            $plan,
            Carbon::parse('2026-06-15 06:10:17', 'UTC'),
            true
        ))->toMail($user);

        $this->assertSame('Bot sharing removal subject', $mail->subject);
        $this->assertSame('<p>Bot sharing stays until {{enforce_after}}</p>', $mail->viewData['body']);
        $this->assertArrayHasKey('{{enforce_after}}', $mail->viewData['short_codes']);
    }

    protected function createUserAndPlan(): array
    {
        $user = User::withoutEvents(fn () => User::factory()->create([
            'firstname' => 'Hutch',
        ]));

        $plan = Plan::factory()->create([
            'name' => 'Standard',
            'max_active_bots' => 1,
            'max_margin_per_bot' => 500,
            'allowed_exchange_ids' => [],
        ]);

        return [$user, $plan];
    }

    protected function bootTemplateSupportSchema(): void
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

    protected function seedTemplateSettings(): void
    {
        DB::table('settings')->insert([
            [
                'key' => 'general',
                'value' => json_encode([
                    'site_name' => 'Pinescript Lab',
                    'date_format' => '10',
                ]),
            ],
        ]);

        DB::table('mail_templates')->insert([
            [
                'lang' => 'en',
                'alias' => 'bot_plan_limits_scheduled',
                'name' => 'Bot Plan Limits Scheduled',
                'subject' => 'Template scheduled subject',
                'body' => '<p>{{active_bot_limit}} {{allowed_exchanges}}</p>',
                'shortcodes' => json_encode([]),
                'status' => true,
            ],
            [
                'lang' => 'en',
                'alias' => 'bot_plan_enforcement_applied',
                'name' => 'Bot Plan Enforcement Applied',
                'subject' => 'Template applied subject',
                'body' => '<p>{{paused_bots}} {{open_position_notice}}</p>',
                'shortcodes' => json_encode([]),
                'status' => true,
            ],
            [
                'lang' => 'en',
                'alias' => 'bot_sharing_removal_scheduled',
                'name' => 'Bot Sharing Removal Scheduled',
                'subject' => 'Bot sharing removal subject',
                'body' => '<p>Bot sharing stays until {{enforce_after}}</p>',
                'shortcodes' => json_encode([]),
                'status' => true,
            ],
        ]);
    }
}
