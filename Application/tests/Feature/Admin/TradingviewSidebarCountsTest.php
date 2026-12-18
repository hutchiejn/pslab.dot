<?php

namespace Tests\Feature\Admin;

use App\Http\Controllers\Admin\TradingviewController;
use App\Models\Settings;
use App\Models\Subscription;
use App\Models\TradingviewUsername;
use App\Services\StripeBillingService;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

class TradingviewSidebarCountsTest extends TestCase
{
    use UsesMinimalTradingBotSchema;

    public function test_sidebar_counts_preserve_visibility_with_one_stripe_lifecycle_lookup(): void
    {
        $this->bootMinimalTradingBotSchema();
        DB::table('settings')->updateOrInsert(
            ['key' => 'subscription'],
            ['value' => json_encode(['tradingview_expired_delay_days' => 7], JSON_THROW_ON_ERROR)]
        );
        Settings::flushCache();

        $pendingUser = $this->createSubscribedUser();
        $partialUser = $this->createSubscribedUser([], [
            'stripe_subscription_id' => 'sub_synthetic_sidebar',
            'stripe_status' => 'canceled',
            'expired_at' => now()->subDay(),
        ]);
        $expiredUser = $this->createSubscribedUser([], [
            'expiry_at' => now()->subDays(8),
        ]);

        TradingviewUsername::create([
            'user_id' => $pendingUser->id,
            'username' => 'pending-count-user',
            'status' => TradingviewUsername::STATUS_PENDING,
        ]);
        TradingviewUsername::create([
            'user_id' => $partialUser->id,
            'username' => 'partial-count-user',
            'status' => TradingviewUsername::STATUS_PARTIAL,
        ]);
        $expiredUsername = TradingviewUsername::create([
            'user_id' => $expiredUser->id,
            'username' => 'expired-count-user',
            'status' => TradingviewUsername::STATUS_PENDING,
        ]);

        $this->mock(StripeBillingService::class)
            ->shouldReceive('resolveLifecycleNowForSubscription')
            ->once()
            ->withArgs(fn (Subscription $candidate) => $candidate->user_id === $partialUser->id)
            ->andReturn(now());

        $this->assertSame([
            'manageTradingviewCount' => 3,
            'pendingTradingviewCount' => 1,
            'partialTradingviewCount' => 1,
            'expiredTradingviewCount' => 1,
        ], TradingviewController::getSidebarCounts());
        $this->assertTrue($expiredUsername->refresh()->isExpired());
    }
}
