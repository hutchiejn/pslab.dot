<?php

namespace Tests\Feature\TradingBots;

use App\Models\Bot;
use App\Models\BotPosition;
use App\Models\ExchangeApiKey;
use App\Models\Symbol;
use App\Services\Exchanges\Contracts\ExchangeAdapter;
use App\Services\Exchanges\ExchangeManager;
use App\Services\TradingBots\BotExecutionTargetMembershipService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Mockery;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

class BotExecutionTargetMembershipTest extends TestCase
{
    use UsesMinimalTradingBotSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootMinimalTradingBotSchema();
    }

    private function fixture(bool $paused = true): array
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        DB::table('plans')->where('id', $user->subscription->plan_id)->update([
            'multi_exchange_enabled' => true, 'max_exchanges_per_bot' => 3,
        ]);
        $user->unsetRelation('subscription');

        $first = $this->createExchangeApiKey($user, $exchange);
        $second = $this->createExchangeApiKey($user, $exchange, [
            'name' => 'Another Binance subaccount',
            'key' => 'different-key-12345678',
        ]);
        $bot = $this->createBot($user, $first, [
            'status' => $paused ? 0 : 1,
            'investment_type' => 'Fixed',
            'order_size' => 1000,
            'leverage' => 10,
            // Real bot creation seeds a valid default Scale-In configuration.
            // The minimal test schema defaults (enabled=true, value=0) are invalid.
            'scale_in_enabled' => true,
            'scale_in_mode' => 'percentage',
            'scale_in_value' => 10,
        ]);
        $primary = $bot->executionTargets()->create([
            'exchange_api_key_id' => $first->id,
            'investment_type' => 'Fixed',
            'compounding_percentage' => 0,
            'order_size' => 1000,
            'leverage' => 10,
            'enabled' => true,
            'position_sync_state' => Bot::POSITION_SYNC_READY,
        ]);

        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->allows('position')->andReturn([
            'ok' => true,
            'raw' => ['ok' => true, 'data' => [
                ['symbol' => 'BTCUSDT', 'positionSide' => 'BOTH', 'positionAmt' => '0'],
                ['symbol' => 'BTCUSDT', 'positionSide' => 'LONG', 'positionAmt' => '0'],
                ['symbol' => 'BTCUSDT', 'positionSide' => 'SHORT', 'positionAmt' => '0'],
            ]],
        ]);
        $adapter->allows('symbolInfo')->andReturn([
            'filters' => [['filterType' => 'MIN_NOTIONAL', 'notional' => '5']],
        ]);
        $manager = Mockery::mock(ExchangeManager::class);
        $manager->allows('forAccount')->andReturn($adapter);
        $this->app->instance(ExchangeManager::class, $manager);

        $input = [
            'investment_type' => 'Fixed',
            'investment_value' => 25,
            'leverage' => 4,
        ];
        return compact('user', 'bot', 'first', 'second', 'primary', 'input');
    }

    public function test_paused_flat_parent_adds_disabled_account_without_changing_primary(): void
    {
        $f = $this->fixture();
        $new = app(BotExecutionTargetMembershipService::class)->add(
            $f['user'], $f['bot'], $f['second']->id, $f['input']
        );

        $this->assertFalse((bool) $new->enabled);
        $this->assertSame(Bot::POSITION_SYNC_READY, $new->position_sync_state);
        $this->assertSame(4, (int) $new->leverage);
        $this->assertEqualsWithDelta(100, (float) $new->order_size, 0.000001);
        $this->assertSame($f['second']->id, $new->exchange_api_key_id);
        $this->assertSame(2, $f['bot']->executionTargets()->count());
        $this->assertSame($f['first']->id, (int) $f['bot']->fresh()->exchange_api_key_id);
        $this->assertEqualsWithDelta(1000, (float) $f['primary']->fresh()->order_size, 0.000001);
        $this->assertFalse((bool) $f['bot']->fresh()->status);
        $this->assertTrue((bool) $f['bot']->fresh()->scale_in_enabled);
        $this->assertEqualsWithDelta(10, (float) $f['bot']->fresh()->scale_in_value, 0.000001);
    }

    public function test_active_bot_cannot_add_exchange(): void
    {
        $f = $this->fixture(false);
        $this->assertAdditionDenied($f);
    }

    public function test_account_allowlist_cannot_add_target_for_a_disabled_catalog_symbol(): void
    {
        $f = $this->fixture();
        $f['second']->update(['allowed_symbols' => $f['bot']->symbol]);
        Symbol::query()->update(['is_enabled' => false]);

        $this->assertTrue(app(BotExecutionTargetMembershipService::class)->availableAccounts($f['user'], $f['bot'])->isEmpty());
        $this->assertAdditionDenied($f);
    }

    public function test_open_position_blocks_membership_changes(): void
    {
        $f = $this->fixture();
        BotPosition::query()->create([
            'bot_id' => $f['bot']->id,
            'bot_execution_target_id' => $f['primary']->id,
            'side' => 'buy', 'type' => 'long', 'price_entry' => 50000, 'contracts' => 0.01,
        ]);
        $this->assertAdditionDenied($f);
    }

    public function test_duplicate_account_cannot_be_added(): void
    {
        $f = $this->fixture();
        $this->assertAdditionDenied($f, $f['first']->id);
    }

    public function test_plan_limit_rejects_addition(): void
    {
        $f = $this->fixture();
        DB::table('plans')->where('id', $f['user']->subscription->plan_id)->update([
            'multi_exchange_enabled' => false, 'max_exchanges_per_bot' => 1,
        ]);
        $f['user']->unsetRelation('subscription');
        $this->assertAdditionDenied($f);
    }

    public function test_different_trading_mode_rejects_addition(): void
    {
        $f = $this->fixture();
        $f['second']->update(['is_live' => true]);
        $this->assertAdditionDenied($f);
    }

    public function test_same_underlying_api_key_cannot_be_linked_twice(): void
    {
        $f = $this->fixture();
        $f['second']->key = $f['first']->key;
        $f['second']->save();
        $this->assertAdditionDenied($f);
    }

    public function test_incomplete_position_evidence_rejects_addition(): void
    {
        $f = $this->fixture();
        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->allows('position')->andReturn(['ok' => true, 'data' => ['positionAmt' => '0']]);
        $adapter->allows('symbolInfo')->andReturn(['filters' => []]);
        $manager = Mockery::mock(ExchangeManager::class);
        $manager->allows('forAccount')->andReturn($adapter);
        $this->app->instance(ExchangeManager::class, $manager);
        $this->assertAdditionDenied($f, null, 'Complete exchange position evidence is unavailable');
    }

    public function test_invalid_existing_scale_in_configuration_is_not_silently_accepted(): void
    {
        $f = $this->fixture();
        $f['bot']->update(['scale_in_value' => 0]);
        $this->assertAdditionDenied($f, null, 'Scale-In percentage must be between 0.01 and 100');
    }

    public function test_other_user_exchange_account_cannot_be_added(): void
    {
        $f = $this->fixture();
        $other = $this->createSubscribedUser();
        $foreign = $this->createExchangeApiKey($other, $f['first']->exchange);
        try {
            app(BotExecutionTargetMembershipService::class)->add(
                $f['user'], $f['bot'], $foreign->id, $f['input']
            );
            $this->fail('Foreign exchange account unexpectedly accepted.');
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            $this->assertSame(1, $f['bot']->executionTargets()->count());
        }
    }

    private function assertAdditionDenied(array $f, ?int $accountId = null, ?string $expectedMessage = null): void
    {
        try {
            app(BotExecutionTargetMembershipService::class)->add(
                $f['user'], $f['bot'], $accountId ?? $f['second']->id, $f['input']
            );
            $this->fail('Unsafe account membership change unexpectedly accepted.');
        } catch (ValidationException $e) {
            $this->assertNotEmpty($e->errors());
            if ($expectedMessage !== null) {
                $this->assertStringContainsString(
                    $expectedMessage,
                    collect($e->errors())->flatten()->implode(' ')
                );
            }
        }
        $this->assertSame(1, $f['bot']->executionTargets()->count());
    }
}
