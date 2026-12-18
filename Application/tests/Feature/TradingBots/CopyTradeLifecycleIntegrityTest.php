<?php

namespace Tests\Feature\TradingBots;

use App\Models\Bot;
use App\Models\BotCopier;
use App\Models\BotPosition;
use App\Models\BotShare;
use App\Services\TradingBots\BotActivationService;
use App\Services\TradingBots\BotCopierLifecycleService;
use App\Services\TradingBots\BotShareService;
use Mockery;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

class CopyTradeLifecycleIntegrityTest extends TestCase
{
    use UsesMinimalTradingBotSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bootMinimalTradingBotSchema();
    }

    public function test_paused_copier_cannot_be_reenabled_past_share_capacity(): void
    {
        [$parent, $share] = $this->parentAndShare(1);

        $target = $this->createCopierForShare($parent, $share, 'paused', 0);
        $this->createCopierForShare($parent, $share, 'active', 1);

        $owner = $parent->user()->firstOrFail();

        $this->actingAs($owner)
            ->from(route('user.bots.shares.index', $parent))
            ->post(route('user.bots.shares.copier.toggle', [$parent, $target]))
            ->assertRedirect(route('user.bots.shares.index', $parent))
            ->assertSessionHasErrors('copier');

        $this->assertStringContainsString(
            'Max Copiers limit',
            collect(session('errors')->get('copier'))->first()
        );

        $this->assertSame('paused', $target->fresh()->status);
        $this->assertSame(0, (int) $target->childBot()->firstOrFail()->status);
        $this->assertSame(1, $share->activeCopiers()->count());
    }

    public function test_paused_copier_can_be_enabled_while_parent_is_paused_when_capacity_is_available(): void
    {
        [$parent, $share] = $this->parentAndShare(1, 0);

        $target = $this->createCopierForShare($parent, $share, 'paused', 0);

        $activation = Mockery::mock(BotActivationService::class);
        $activation->shouldNotReceive('activate');

        $result = (new BotCopierLifecycleService($activation))->toggle($parent, $target);

        $target = $target->fresh();

        $this->assertSame('ignored', $result['status']);
        $this->assertSame('active', $target->status);
        $this->assertNotNull($target->parent_paused_at);
        $this->assertNull($target->stopped_at);
        $this->assertSame(0, (int) $target->childBot()->firstOrFail()->status);
        $this->assertSame(1, $share->activeCopiers()->count());
    }

    public function test_paused_copier_reenable_activates_child_when_parent_is_active(): void
    {
        [$parent, $share] = $this->parentAndShare(1, 1);

        $target = $this->createCopierForShare($parent, $share, 'paused', 0);
        $childId = $target->child_bot_id;

        $activation = Mockery::mock(BotActivationService::class);
        $activation->shouldReceive('activate')
            ->once()
            ->andReturnUsing(function (Bot $child): Bot {
                $child->update(['status' => 1]);

                return $child->fresh();
            });

        $result = (new BotCopierLifecycleService($activation))->toggle($parent, $target);

        $target = $target->fresh();

        $this->assertSame('success', $result['status']);
        $this->assertSame('active', $target->status);
        $this->assertNull($target->parent_paused_at);
        $this->assertNull($target->stopped_at);
        $this->assertSame(1, (int) Bot::query()->findOrFail($childId)->status);
        $this->assertSame(1, $share->activeCopiers()->count());
    }

    public function test_manual_disable_clears_parent_pause_marker_and_preserves_open_position(): void
    {
        [$parent, $share] = $this->parentAndShare();

        $copier = $this->createCopierForShare($parent, $share, 'active', 1, [
            'parent_paused_at' => now()->subMinute(),
        ]);
        $child = $copier->childBot()->firstOrFail();

        $position = BotPosition::query()->create([
            'bot_id' => $child->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 100,
            'price_exit' => null,
            'contracts' => 1,
            'pnl' => 0,
            'opening_data' => ['status' => 'open'],
        ]);

        $activation = Mockery::mock(BotActivationService::class);
        $activation->shouldNotReceive('activate');

        $result = (new BotCopierLifecycleService($activation))->toggle($parent, $copier);

        $copier = $copier->fresh();

        $this->assertSame('success', $result['status']);
        $this->assertSame('paused', $copier->status);
        $this->assertNull($copier->parent_paused_at);
        $this->assertNotNull($copier->stopped_at);
        $this->assertSame(0, (int) $child->fresh()->status);
        $this->assertNull($position->fresh()->price_exit);
    }

    public function test_share_revocation_disables_children_preserves_open_positions_and_resyncs_parent_count(): void
    {
        [$parent, $share] = $this->parentAndShare();
        $otherShare = BotShare::query()->create([
            'parent_bot_id' => $parent->id,
            'owner_user_id' => $parent->user_id,
            'share_code' => 'other-share',
            'status' => 'active',
        ]);

        $active = $this->createCopierForShare($parent, $share, 'active', 1);
        $paused = $this->createCopierForShare($parent, $share, 'paused', 0);
        $other = $this->createCopierForShare($parent, $otherShare, 'active', 1);

        $position = BotPosition::query()->create([
            'bot_id' => $active->child_bot_id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 100,
            'price_exit' => null,
            'contracts' => 1,
            'pnl' => 0,
            'opening_data' => ['status' => 'open'],
        ]);

        $parent->update(['copier_count' => 3]);

        app(BotShareService::class)->revokeShareLink($share);

        $this->assertDatabaseMissing('bot_shares', ['id' => $share->id]);
        $this->assertDatabaseMissing('bot_copiers', ['id' => $active->id]);
        $this->assertDatabaseMissing('bot_copiers', ['id' => $paused->id]);
        $this->assertDatabaseHas('bot_copiers', ['id' => $other->id, 'status' => 'active']);

        $this->assertSame(0, (int) Bot::query()->findOrFail($active->child_bot_id)->status);
        $this->assertSame(0, (int) Bot::query()->findOrFail($paused->child_bot_id)->status);
        $this->assertSame(1, (int) Bot::query()->findOrFail($other->child_bot_id)->status);

        $this->assertNull($position->fresh()->price_exit);
        $this->assertSame(1, (int) $parent->fresh()->copier_count);
    }

    public function test_share_delete_frontend_explains_that_existing_positions_are_not_closed(): void
    {
        foreach ([
            resource_path('views/user/bots/shares.blade.php'),
            resource_path('views/user/bots/show.blade.php'),
        ] as $path) {
            $source = (string) file_get_contents($path);

            $this->assertStringContainsString(
                'does not close positions already open on copier accounts',
                $source
            );
            $this->assertStringContainsString(
                'Max Copiers limit',
                $source
            );
        }
    }

    private function parentAndShare(?int $maxCopiers = null, int $parentStatus = 1): array
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');

        $owner = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($owner, $exchange);
        $parent = $this->createBot($owner, $account, [
            'status' => $parentStatus,
            'symbol' => 'BTCUSDT',
        ]);

        $share = BotShare::query()->create([
            'parent_bot_id' => $parent->id,
            'owner_user_id' => $owner->id,
            'share_code' => 'lifecycle-'.str()->random(8),
            'status' => 'active',
            'max_copiers' => $maxCopiers,
        ]);

        return [$parent, $share];
    }

    private function createCopierForShare(
        Bot $parent,
        BotShare $share,
        string $status,
        int $childStatus,
        array $copierOverrides = []
    ): BotCopier {
        $copierUser = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey(
            $copierUser,
            $parent->exchangeApiKey->exchange
        );
        $child = $this->createBot($copierUser, $account, [
            'parent_bot_id' => $parent->id,
            'is_child_bot' => true,
            'share_id' => $share->id,
            'status' => $childStatus,
            'symbol' => $parent->symbol,
        ]);

        return BotCopier::query()->create(array_merge([
            'share_id' => $share->id,
            'parent_bot_id' => $parent->id,
            'child_bot_id' => $child->id,
            'copier_user_id' => $copierUser->id,
            'status' => $status,
            'initial_margin' => 25,
            'started_at' => now()->subDay(),
            'stopped_at' => $status === 'paused' ? now()->subMinute() : null,
        ], $copierOverrides));
    }
}
