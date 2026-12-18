<?php

namespace Tests\Feature;

use App\Models\Settings;
use App\Models\User;
use App\Notifications\VerifyEmailNotification;
use Illuminate\Auth\Events\Verified;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\URL;
use Tests\Concerns\UsesMinimalAffiliateSchema;
use Tests\TestCase;

class EmailVerificationRateLimitTest extends TestCase
{
    use UsesMinimalAffiliateSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootMinimalAffiliateSchema();
        (new \ReflectionProperty(Settings::class, 'settingsTableExists'))->setValue(null, null);
        DB::table('settings')->updateOrInsert(['key' => 'actions'], [
            'value' => json_encode(['email_verification_status' => true, 'language_type' => false]),
        ]);
        Settings::flushCache();
        Notification::fake();
        Event::fake([Verified::class]);
    }

    protected function tearDown(): void
    {
        (new \ReflectionProperty(Settings::class, 'settingsTableExists'))->setValue(null, null);
        parent::tearDown();
    }

    public function test_other_throttled_requests_do_not_block_email_confirmation(): void
    {
        $user = User::create(['status' => true, 'email' => 'verify@example.com']);
        $this->actingAs($user);
        $request = Request::create('/unrelated-throttled-route');
        $request->setUserResolver(fn () => $user);
        for ($i = 0; $i < 6; $i++) {
            app(ThrottleRequests::class)->handle($request, fn () => response()->noContent(), 60, 1);
        }

        $this->getJson($this->signedLink($user))->assertNoContent();
        $this->assertNotNull($user->fresh()->email_verified_at);
        Event::assertDispatched(Verified::class, 1);
    }

    public function test_resending_cannot_consume_the_confirmation_limit(): void
    {
        $user = User::create(['status' => true, 'email' => 'verify@example.com']);
        $this->actingAs($user);
        for ($i = 0; $i < 6; $i++) {
            $this->postJson(route('verification.resend'))->assertStatus(202);
        }
        $this->postJson(route('verification.resend'))->assertStatus(429)->assertHeader('Retry-After');
        Notification::assertSentToTimes($user, VerifyEmailNotification::class, 6);
        $this->getJson($this->signedLink($user))->assertNoContent();
        $this->assertNotNull($user->fresh()->email_verified_at);
    }

    public function test_confirmation_stays_rate_limited_and_repeated_links_are_idempotent(): void
    {
        $user = User::create(['status' => true, 'email' => 'verify@example.com']);
        $this->actingAs($user);
        $link = $this->signedLink($user);
        for ($i = 0; $i < 6; $i++) {
            $this->getJson($link)->assertNoContent();
        }
        $this->getJson($link)->assertStatus(429)->assertHeader('Retry-After');
        Event::assertDispatched(Verified::class, 1);
        $this->travel(61)->seconds();
        $this->getJson($link)->assertNoContent();
        $this->travelBack();
    }

    public function test_resend_limits_are_isolated_between_users(): void
    {
        $user = User::create(['status' => true, 'email' => 'first@example.com']);
        $other = User::create(['status' => true, 'email' => 'second@example.com']);
        $this->actingAs($user);
        for ($i = 0; $i < 6; $i++) {
            $this->postJson(route('verification.resend'))->assertStatus(202);
        }
        $this->actingAs($other)->postJson(route('verification.resend'))->assertStatus(202);
        Notification::assertSentToTimes($other, VerifyEmailNotification::class, 1);
    }

    public function test_confirmation_rejects_unsigned_expired_wrong_user_and_wrong_email_links(): void
    {
        $user = User::create(['status' => true, 'email' => 'verify@example.com']);
        $other = User::create(['status' => true, 'email' => 'other@example.com']);
        $this->actingAs($user);
        $this->getJson(route('verification.verify', ['id' => $user->id, 'hash' => sha1($user->email)]))->assertForbidden();
        $this->getJson(URL::temporarySignedRoute('verification.verify', now()->subMinute(), ['id' => $user->id, 'hash' => sha1($user->email)]))->assertForbidden();
        $this->getJson($this->signedLink($other))->assertForbidden();
        $this->getJson(URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $user->id, 'hash' => sha1('wrong@example.com')]))->assertForbidden();
        $this->assertNull($user->fresh()->email_verified_at);
        $this->assertNull($other->fresh()->email_verified_at);
        Event::assertNotDispatched(Verified::class);
    }

    public function test_guest_cannot_confirm_or_resend(): void
    {
        $user = User::create(['status' => true, 'email' => 'verify@example.com']);
        $this->getJson($this->signedLink($user))->assertUnauthorized();
        $this->postJson(route('verification.resend'))->assertUnauthorized();
        Notification::assertNothingSent();
        $this->assertNull($user->fresh()->email_verified_at);
    }

    private function signedLink(User $user): string
    {
        return URL::temporarySignedRoute('verification.verify', now()->addHour(), [
            'id' => $user->id, 'hash' => sha1($user->getEmailForVerification()),
        ]);
    }
}
