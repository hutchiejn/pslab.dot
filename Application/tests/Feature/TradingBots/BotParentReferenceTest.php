<?php

namespace Tests\Feature\TradingBots;

use App\Models\Bot;
use App\Services\TradingBots\BotListService;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

class BotParentReferenceTest extends TestCase
{
    public function test_reference_renders_only_for_child_bots_and_escapes_the_parent_name(): void
    {
        $parent = new Bot(['name' => 'Private name', 'is_public' => true, 'public_title' => '<Strategy>']);
        $child = new Bot(['is_child_bot' => true]);
        $child->setRelation('parentBot', $parent);

        $render = fn (Bot $bot) => view('user.bots.partials.parent-bot-reference', compact('bot'))->render();

        $html = $render($child);
        $this->assertStringContainsString('Parent bot:', $html);
        $this->assertStringContainsString('&lt;Strategy&gt;', $html);
        $this->assertStringNotContainsString('Private name', $html);
        $this->assertStringNotContainsString('<a ', $html);

        $parent->is_public = false;
        $this->assertStringContainsString('Private name', $render($child));

        $child->setRelation('parentBot', null);
        $this->assertStringContainsString('Unavailable', $render($child));

        $this->assertStringNotContainsString('data-parent-bot-reference', $render(new Bot(['is_child_bot' => false])));
    }

    use UsesMinimalTradingBotSchema;

    public function test_list_loads_only_parent_identity_without_listing_another_owners_bot(): void
    {
        $this->bootMinimalTradingBotSchema();
        $exchange = $this->createExchange();
        $owner = $this->createSubscribedUser();
        $copier = $this->createSubscribedUser();
        $parent = $this->createBot($owner, $this->createExchangeApiKey($owner, $exchange), [
            'name' => 'Original strategy',
            'is_public' => true,
            'public_title' => 'Public strategy',
        ]);
        $child = $this->createBot($copier, $this->createExchangeApiKey($copier, $exchange), [
            'parent_bot_id' => $parent->id,
            'is_child_bot' => true,
        ]);

        $bots = app(BotListService::class)->listForUser($copier)->getCollection();
        $this->assertSame([$child->id], $bots->pluck('id')->all());
        $listed = $bots->first();
        $this->assertTrue($listed->relationLoaded('parentBot'));
        $this->assertSame('Public strategy', $listed->parentBot->public_title);
        $this->assertEqualsCanonicalizing(['id', 'name', 'is_public', 'public_title'], array_keys($listed->parentBot->getAttributes()));
    }
}
