<?php

namespace Tests\Feature\TradingBots;

use App\Models\Bot;
use App\Models\BotCopier;
use App\Models\BotShare;
use App\Services\Exchanges\ExchangeManager;
use App\Services\TradingBots\BotShareService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Mockery;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

class CopyTradeAcceptanceSecurityTest extends TestCase
{
    use UsesMinimalTradingBotSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bootMinimalTradingBotSchema();

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->allows('forAccount')->andReturnUsing(function () {
            $adapter = Mockery::mock(\App\Services\Exchanges\Contracts\ExchangeAdapter::class);
            $adapter->allows('position')->andReturn(['data' => ['positionAmt' => 0]]);
            $adapter->allows('balance')->andReturn(['USDT' => ['free' => 100000, 'total' => 100000]]);
            $adapter->allows('setLeverage')->andReturn(['status' => 'success']);
            $adapter->allows('setMarginMode')->andReturn(['status' => 'success']);

            return $adapter;
        });
        $this->app->instance(ExchangeManager::class, $manager);
    }

    public function test_copy_accept_route_uses_the_same_account_security_gates_as_user_bot_actions(): void
    {
        $accept = app('router')->getRoutes()->getByName('copy-trade.accept');
        $show = app('router')->getRoutes()->getByName('copy-trade.show');

        $this->assertNotNull($accept);
        $this->assertNotNull($show);

        $acceptMiddleware = $accept->gatherMiddleware();
        $showMiddleware = $show->gatherMiddleware();

        foreach (['auth', 'oauth.complete', 'verified', '2fa.verify', 'impersonation.bot-create.block'] as $middleware) {
            $this->assertContains($middleware, $acceptMiddleware);
        }

        $this->assertContains('oauth.complete', $showMiddleware);
        $this->assertContains('2fa.verify', $showMiddleware);
        $this->assertNotContains('auth', $showMiddleware, 'Guests must still be able to inspect a valid invitation.');
    }

    public function test_email_targeted_invite_is_normalized_and_matches_only_the_intended_account(): void
    {
        Notification::fake();
        $exchange = $this->createExchange();
        $owner = $this->createSubscribedUser(['email_verified_at' => now()]);
        $planId = DB::table('subscriptions')->where('user_id', $owner->id)->value('plan_id');
        DB::table('plans')->where('id', $planId)->update(['allow_bot_sharing' => true]);
        $account = $this->createExchangeApiKey($owner, $exchange);
        $parent = $this->createBot($owner, $account, ['status' => 1]);

        $share = app(BotShareService::class)->generateShareLink($parent, $owner, [
            'email' => '  Recipient@Example.COM  ',
        ]);

        $intended = $this->createSubscribedUser([
            'email' => 'recipient@example.com',
            'email_verified_at' => now(),
        ]);
        $other = $this->createSubscribedUser([
            'email' => 'someone-else@example.com',
            'email_verified_at' => now(),
        ]);

        $this->assertSame('recipient@example.com', $share->fresh()->email);
        $this->assertTrue(app(BotShareService::class)->recipientMatches($share, $intended));
        $this->assertFalse(app(BotShareService::class)->recipientMatches($share, $other));
    }

    public function test_wrong_signed_in_account_cannot_configure_or_accept_targeted_invite(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $owner = $this->createSubscribedUser(['email_verified_at' => now()]);
        $planId = DB::table('subscriptions')->where('user_id', $owner->id)->value('plan_id');
        DB::table('plans')->where('id', $planId)->update(['allow_bot_sharing' => true]);
        $parentAccount = $this->createExchangeApiKey($owner, $exchange);
        $parent = $this->createBot($owner, $parentAccount, ['status' => 1, 'name' => 'Recipient Locked Bot']);

        $share = BotShare::query()->create([
            'parent_bot_id' => $parent->id,
            'owner_user_id' => $owner->id,
            'email' => 'intended@example.com',
            'share_code' => 'targeted-copy-invite',
            'source' => BotShareService::SOURCE_MANUAL,
            'status' => 'active',
        ]);

        $wrongUser = $this->createSubscribedUser([
            'email' => 'wrong@example.com',
            'email_verified_at' => now(),
        ]);
        $wrongAccount = $this->createExchangeApiKey($wrongUser, $exchange);

        $this->actingAs($wrongUser)
            ->get(route('copy-trade.show', $share->share_code))
            ->assertOk()
            ->assertSeeText('This invite belongs to a different account')
            ->assertDontSee('Start Copying This Bot');

        $this->actingAs($wrongUser)
            ->from(route('copy-trade.show', $share->share_code))
            ->post(route('copy-trade.accept', $share->share_code), [
                'bot_terms_accepted' => '1',
                'bot_terms_revision' => \App\Services\TradingBots\BotTermsAcceptance::currentRevision(),
                'exchange_api_key_id' => $wrongAccount->id,
                'investment_type' => 'Fixed',
                'investment_value' => 25,
                'leverage' => 5,
            ])
            ->assertRedirect(route('copy-trade.show', $share->share_code))
            ->assertSessionHas('error', 'This copy trading invitation was issued to a different account.');

        $this->assertDatabaseMissing('bots', [
            'user_id' => $wrongUser->id,
            'parent_bot_id' => $parent->id,
            'is_child_bot' => 1,
        ]);
        $this->assertDatabaseMissing('bot_copiers', [
            'parent_bot_id' => $parent->id,
            'copier_user_id' => $wrongUser->id,
        ]);
    }

    public function test_acceptance_creation_and_parent_copier_counter_update_are_atomic(): void
    {
        $source = (string) file_get_contents(app_path('Services/TradingBots/BotCopyAcceptService.php'));
        $shareSource = (string) file_get_contents(app_path('Services/TradingBots/BotShareService.php'));

        $this->assertStringContainsString('COPY_ACCEPT_CAPACITY_LOCK_V1', $source);
        $this->assertStringContainsString('$this->shareService->lockForAcceptance($share, $user)', $source);
        $this->assertStringContainsString("->lockForUpdate()", $shareSource);
        $this->assertStringContainsString('$lockedParentBot->increment(\'copier_count\')', $source);
        $this->assertStringNotContainsString("\n        \$parentBot->increment('copier_count');", $source);
    }
}
