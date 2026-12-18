<?php

namespace Tests\Unit\TradingBots;

use App\Jobs\ExecuteChildBotAction;
use App\Models\BotHistory;
use App\Services\TradingBots\BotCopyTradeExecutionService;
use Mockery;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

class ExecuteChildBotActionHistoryTest extends TestCase
{
    use UsesMinimalTradingBotSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootMinimalTradingBotSchema();
    }


    public function test_pending_copy_action_is_released_for_retry_without_failure_history(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $parentUser = $this->createSubscribedUser();
        $childUser = $this->createSubscribedUser();
        $parentAccount = $this->createExchangeApiKey($parentUser, $exchange);
        $childAccount = $this->createExchangeApiKey($childUser, $exchange);
        $parent = $this->createBot($parentUser, $parentAccount);
        $child = $this->createBot($childUser, $childAccount, [
            'parent_bot_id' => $parent->id,
            'is_child_bot' => true,
        ]);

        $copy = Mockery::mock(BotCopyTradeExecutionService::class);
        $copy->shouldReceive('executeForChild')
            ->once()
            ->andReturn([
                'status' => 'pending',
                'message' => 'A previous Scale-In is awaiting exchange confirmation.',
            ]);

        $job = Mockery::mock(ExecuteChildBotAction::class . '[release]', [$child->id, 'close'])->makePartial();
        $job->shouldReceive('release')->once()->with(5);

        $job->handle($copy);

        $this->assertSame(0, BotHistory::query()->count());
    }

    public function test_copy_failure_records_safe_child_and_parent_semantic_events_without_internal_ids(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $parentUser = $this->createSubscribedUser();
        $childUser = $this->createSubscribedUser();
        $parentAccount = $this->createExchangeApiKey($parentUser, $exchange);
        $childAccount = $this->createExchangeApiKey($childUser, $exchange);
        $parent = $this->createBot($parentUser, $parentAccount);
        $child = $this->createBot($childUser, $childAccount, [
            'parent_bot_id' => $parent->id,
            'is_child_bot' => true,
        ]);
        $copy = Mockery::mock(BotCopyTradeExecutionService::class);
        $copy->shouldReceive('executeForChild')
            ->once()
            ->andReturn([
                'status' => 'failed',
                'message' => 'api_key=secret child_bot_id=' . $child->id,
            ]);

        (new ExecuteChildBotAction($child->id, 'open'))->handle($copy);

        $childHistory = BotHistory::query()
            ->where('bot_id', $child->id)
            ->where('name', 'copy_open_failed')
            ->sole();
        $parentHistory = BotHistory::query()
            ->where('bot_id', $parent->id)
            ->where('name', 'copy_child_open_failed')
            ->sole();

        foreach ([$childHistory->description, $parentHistory->description] as $description) {
            $this->assertStringNotContainsString('api_key', $description);
            $this->assertStringNotContainsString('child_bot_id', $description);
            $this->assertStringNotContainsString((string) $child->id, $description);
        }
    }
}
