<?php

namespace Tests\Feature\TradingBots;

use App\Models\Bot;
use App\Models\BotHistory;
use App\Models\BotPosition;
use App\Models\BotOrderExecution;
use App\Models\BotScaleInExecution;
use App\Services\TradingBots\BotExecutionTargetAllocationEditService;
use Illuminate\Support\Str;
use App\Services\Exchanges\Contracts\ExchangeAdapter;
use App\Services\Exchanges\ExchangeManager;
use App\Services\TradingBots\BotCreationService;
use Illuminate\Validation\ValidationException;
use Mockery;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

class BotExecutionTargetAllocationEditTest extends TestCase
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
        $first = $this->createExchangeApiKey($user, $exchange);
        $second = $this->createExchangeApiKey($user, $exchange, ['name' => 'Secondary']);
        $bot = $this->createBot($user, $first, [
            'status' => $paused ? 0 : 1,
            'investment_type' => 'Fixed',
            'order_size' => 1000,
            'leverage' => 10,
        ]);
        foreach ([$first, $second] as $account) {
            $bot->executionTargets()->create([
                'exchange_api_key_id' => $account->id,
                'investment_type' => 'Fixed',
                'compounding_percentage' => 0,
                'order_size' => 1000,
                'leverage' => 10,
                'enabled' => true,
                'position_sync_state' => Bot::POSITION_SYNC_READY,
            ]);
        }
        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->allows('position')->andReturn([
            'ok' => true,
            'data' => ['positionAmt' => '0'],
            'raw' => ['ok' => true, 'data' => [
                ['symbol' => 'BTCUSDT', 'positionSide' => 'BOTH', 'positionAmt' => '0'],
                ['symbol' => 'BTCUSDT', 'positionSide' => 'LONG', 'positionAmt' => '0'],
                ['symbol' => 'BTCUSDT', 'positionSide' => 'SHORT', 'positionAmt' => '0'],
            ]],
        ]);
        $adapter->allows('symbolInfo')->andReturn([
            'filters' => [['filterType' => 'MARKET_LOT_SIZE', 'minQty' => '0.001', 'maxQty' => '1000', 'stepSize' => '0.001']],
        ]);
        $manager = Mockery::mock(ExchangeManager::class);
        $manager->allows('forAccount')->andReturn($adapter);
        $this->app->instance(ExchangeManager::class, $manager);
        $data = [
            'exchange_api_key_id' => $first->id,
            'symbol' => 'BTCUSDT',
            'name' => 'Updated bot',
            'description' => 'Edit target allocations',
            'bot_type' => 'oneway',
            'margin_mode' => Bot::MARGIN_MODE_ISOLATED,
            'investment_type' => 'Fixed',
            'investment_value' => 100,
            'leverage' => 10,
            'order_size' => 1000,
            'execution_target_configs' => [
                $first->id => ['investment_type' => 'Fixed', 'investment_value' => 110, 'leverage' => 10],
                $second->id => [
                    'investment_type' => 'Compounding', 'investment_value' => 80,
                    'compounding_percentage' => 50, 'leverage' => 5,
                ],
            ],
        ];
        return compact('user', 'bot', 'first', 'second', 'data');
    }

    public function test_paused_flat_bot_persists_both_allocations_and_primary_mirror(): void
    {
        $f = $this->fixture();
        $saved = app(BotCreationService::class)->updateForUser($f['user'], $f['bot'], $f['data']);
        $targets = $saved->executionTargets()->get()->keyBy('exchange_api_key_id');
        $this->assertEqualsWithDelta(1100, (float) $targets[$f['first']->id]->order_size, 0.000001);
        $this->assertEqualsWithDelta(400, (float) $targets[$f['second']->id]->order_size, 0.000001);
        $this->assertSame('Compounding', $targets[$f['second']->id]->investment_type);
        $this->assertSame(5, (int) $targets[$f['second']->id]->leverage);
        $this->assertEqualsWithDelta(50, (float) $targets[$f['second']->id]->compounding_percentage, 0.000001);
        $this->assertEqualsWithDelta(1100, (float) $saved->order_size, 0.000001);
        $this->assertFalse((bool) $saved->status);
        $this->assertSame(2, BotHistory::query()->where('bot_id', $saved->id)
            ->where('name', 'bot_execution_target_configuration_changed')->count());
    }

    public function test_edit_without_coin_selection_preserves_the_saved_allowlist(): void
    {
        $f = $this->fixture();
        $f['bot']->update(['trade_symbol_allowlist' => ['BTCUSDT', 'ETHUSDT']]);

        $saved = app(BotCreationService::class)->updateForUser($f['user'], $f['bot'], $f['data']);

        $this->assertSame(['BTCUSDT', 'ETHUSDT'], $saved->trade_symbol_allowlist);
    }

    public function test_legacy_feature_flag_does_not_block_safe_paused_allocation_edit(): void
    {
        $f = $this->fixture();
        // Even an old cached setting must not gate this workflow anymore.
        config()->set('trading_bots.execution_target_allocation_editing_enabled', false);
        $saved = app(BotCreationService::class)->updateForUser($f['user'], $f['bot'], $f['data']);
        $this->assertEqualsWithDelta(400, (float) $saved->executionTargets()->where('exchange_api_key_id', $f['second']->id)->value('order_size'), 0.000001);
        $this->assertFalse((bool) $saved->status);
    }

    public function test_active_bot_cannot_edit_target_investments(): void
    {
        $f = $this->fixture(false);
        try {
            app(BotCreationService::class)->updateForUser($f['user'], $f['bot'], $f['data']);
            $this->fail('Allocation update unexpectedly passed while active.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('execution_target_configs', $e->errors());
        }
        $this->assertEqualsWithDelta(1000, (float) $f['bot']->executionTargets()->where('exchange_api_key_id', $f['second']->id)->value('order_size'), 0.000001);
    }

    public function test_crafted_membership_change_is_rejected(): void
    {
        $f = $this->fixture();
        unset($f['data']['execution_target_configs'][$f['second']->id]);
        $this->expectException(ValidationException::class);
        app(BotCreationService::class)->updateForUser($f['user'], $f['bot'], $f['data']);
    }

    public function test_open_secondary_position_blocks_allocation_update(): void
    {
        $f = $this->fixture();
        $target = $f['bot']->executionTargets()->where('exchange_api_key_id', $f['second']->id)->firstOrFail();
        BotPosition::query()->create([
            'bot_id' => $f['bot']->id,
            'bot_execution_target_id' => $target->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 50000,
            'contracts' => 0.01,
        ]);
        $this->expectException(ValidationException::class);
        app(BotCreationService::class)->updateForUser($f['user'], $f['bot'], $f['data']);
    }
    private function setPositionResponse(array $response): void
    {
        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->allows('position')->andReturn($response);
        $adapter->allows('symbolInfo')->andReturn([
            'filters' => [['filterType' => 'MARKET_LOT_SIZE', 'minQty' => '0.001', 'maxQty' => '1000', 'stepSize' => '0.001']],
        ]);
        $manager = Mockery::mock(ExchangeManager::class);
        $manager->allows('forAccount')->andReturn($adapter);
        $this->app->instance(ExchangeManager::class, $manager);
    }

    private function assertAllocationRejectedWithUnchangedTargets(array $f): void
    {
        try {
            app(BotCreationService::class)->updateForUser($f['user'], $f['bot'], $f['data']);
            $this->fail('Unsafe allocation unexpectedly persisted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('execution_target_configs', $exception->errors());
        }
        $this->assertEqualsWithDelta(1000, (float) $f['bot']->executionTargets()
            ->where('exchange_api_key_id', $f['first']->id)->value('order_size'), 0.000001);
        $this->assertEqualsWithDelta(1000, (float) $f['bot']->executionTargets()
            ->where('exchange_api_key_id', $f['second']->id)->value('order_size'), 0.000001);
        $this->assertSame(0, BotHistory::query()->where('bot_id', $f['bot']->id)
            ->where('name', 'bot_execution_target_configuration_changed')->count());
    }

    public function test_zero_first_position_cannot_hide_open_short_hedge_side(): void
    {
        $f = $this->fixture();
        $this->setPositionResponse([
            'ok' => true, 'data' => ['positionAmt' => '0'],
            'raw' => ['ok' => true, 'data' => [
                ['symbol' => 'BTCUSDT', 'positionSide' => 'LONG', 'positionAmt' => '0'],
                ['symbol' => 'BTCUSDT', 'positionSide' => 'SHORT', 'positionAmt' => '-0.05'],
            ]],
        ]);
        $this->assertAllocationRejectedWithUnchangedTargets($f);
    }

    public function test_sample_zero_without_full_raw_position_rows_is_rejected(): void
    {
        $f = $this->fixture();
        $this->setPositionResponse(['ok' => true, 'data' => ['positionAmt' => '0']]);
        $this->assertAllocationRejectedWithUnchangedTargets($f);
    }

    public function test_missing_hedge_side_or_invalid_amount_is_rejected(): void
    {
        $f = $this->fixture();
        $this->setPositionResponse([
            'ok' => true, 'data' => ['positionAmt' => '0'],
            'raw' => ['ok' => true, 'data' => [
                ['symbol' => 'BTCUSDT', 'positionAmt' => '0'],
            ]],
        ]);
        $this->assertAllocationRejectedWithUnchangedTargets($f);
    }

    public function test_provider_failure_rejects_and_persists_nothing(): void
    {
        $f = $this->fixture();
        $this->setPositionResponse(['ok' => false, 'message' => 'temporary exchange error']);
        $this->assertAllocationRejectedWithUnchangedTargets($f);
    }

    private function bybitResponse(array $rows = [], mixed $cursor = ''): array
    {
        return [
            'ok' => true, 'data' => ['size' => '0'],
            'raw' => ['ok' => true, 'data' => [
                'retCode' => 0,
                'result' => ['category' => 'linear', 'nextPageCursor' => $cursor, 'list' => $rows],
            ]],
        ];
    }

    public function test_bybit_flat_hedge_legs_allow_paused_allocation_update(): void
    {
        $f = $this->fixture();
        $f['bot']->exchangeApiKey->exchange->update(['driver' => 'bybit_futures']);
        $this->setPositionResponse($this->bybitResponse([
            ['symbol' => 'BTCUSDT', 'positionIdx' => 1, 'side' => 'Buy', 'size' => '0'],
            ['symbol' => 'BTCUSDT', 'positionIdx' => 2, 'side' => 'Sell', 'size' => '0.0000'],
        ]));
        $saved = app(BotCreationService::class)->updateForUser($f['user'], $f['bot'], $f['data']);
        $this->assertEqualsWithDelta(1100, (float) $saved->executionTargets()->where('exchange_api_key_id', $f['first']->id)->value('order_size'), 0.000001);
        $this->assertEqualsWithDelta(400, (float) $saved->executionTargets()->where('exchange_api_key_id', $f['second']->id)->value('order_size'), 0.000001);
    }

    public function test_bybit_empty_complete_symbol_inventory_is_flat(): void
    {
        $f = $this->fixture();
        $f['bot']->exchangeApiKey->exchange->update(['driver' => 'bybit_futures']);
        $this->setPositionResponse($this->bybitResponse());
        $saved = app(BotCreationService::class)->updateForUser($f['user'], $f['bot'], $f['data']);
        $this->assertEqualsWithDelta(1100, (float) $saved->executionTargets()->where('exchange_api_key_id', $f['first']->id)->value('order_size'), 0.000001);
    }

    public function test_bybit_nonzero_second_hedge_leg_blocks_allocations(): void
    {
        $f = $this->fixture();
        $f['bot']->exchangeApiKey->exchange->update(['driver' => 'bybit_futures']);
        $this->setPositionResponse($this->bybitResponse([
            ['symbol' => 'BTCUSDT', 'positionIdx' => 1, 'size' => '0'],
            ['symbol' => 'BTCUSDT', 'positionIdx' => 2, 'size' => '0.025'],
        ]));
        $this->assertAllocationRejectedWithUnchangedTargets($f);
    }

    public function test_bybit_paginated_inventory_blocks_allocations(): void
    {
        $f = $this->fixture();
        $f['bot']->exchangeApiKey->exchange->update(['driver' => 'bybit_futures']);
        $this->setPositionResponse($this->bybitResponse([
            ['symbol' => 'BTCUSDT', 'positionIdx' => 0, 'size' => '0'],
        ], 'there-are-more-rows'));
        $this->assertAllocationRejectedWithUnchangedTargets($f);
    }

    public function test_bybit_missing_metadata_or_raw_inventory_blocks_allocations(): void
    {
        $f = $this->fixture();
        $f['bot']->exchangeApiKey->exchange->update(['driver' => 'bybit_futures']);
        $this->setPositionResponse(['ok' => true, 'data' => ['size' => '0']]);
        $this->assertAllocationRejectedWithUnchangedTargets($f);
    }

    public function test_bybit_invalid_row_or_inconsistent_symbol_blocks_allocations(): void
    {
        $f = $this->fixture();
        $f['bot']->exchangeApiKey->exchange->update(['driver' => 'bybit_futures']);
        $this->setPositionResponse($this->bybitResponse([
            ['symbol' => 'ETHUSDT', 'positionIdx' => 0, 'size' => '0'],
        ]));
        $this->assertAllocationRejectedWithUnchangedTargets($f);
    }

    public function test_unverified_bitget_position_sample_cannot_authorize_allocation_edit(): void
    {
        $f = $this->fixture();
        $f['bot']->exchangeApiKey->exchange->update(['driver' => 'bitget_futures']);
        $this->assertAllocationRejectedWithUnchangedTargets($f);
    }

    public function test_unverified_okx_position_sample_cannot_authorize_allocation_edit(): void
    {
        $f = $this->fixture();
        $f['bot']->exchangeApiKey->exchange->update(['driver' => 'okx_futures']);
        $this->assertAllocationRejectedWithUnchangedTargets($f);
    }

    public function test_unverified_kucoin_position_sample_cannot_authorize_allocation_edit(): void
    {
        $f = $this->fixture();
        $f['bot']->exchangeApiKey->exchange->update(['driver' => 'kucoin_futures']);
        $this->assertAllocationRejectedWithUnchangedTargets($f);
    }

    public function test_legacy_position_with_close_source_but_missing_exit_price_blocks_edit(): void
    {
        $f = $this->fixture();
        BotPosition::query()->create([
            'bot_id' => $f['bot']->id,
            'side' => 'sell', 'type' => 'short', 'price_entry' => 50000,
            'price_exit' => null, 'close_source' => BotPosition::CLOSE_SOURCE_MANUAL_UI,
            'contracts' => 0.01,
        ]);
        $this->assertAllocationRejectedWithUnchangedTargets($f);
    }

    public function test_failed_position_close_sync_blocks_edit_even_with_exit_price(): void
    {
        $f = $this->fixture();
        BotPosition::query()->create([
            'bot_id' => $f['bot']->id,
            'side' => 'buy', 'type' => 'long', 'price_entry' => 50000,
            'price_exit' => 50100, 'close_source' => BotPosition::CLOSE_SOURCE_MANUAL_UI,
            'close_status' => BotPosition::CLOSE_STATUS_SYNC_FAILED,
            'contracts' => 0.01,
        ]);
        $this->assertAllocationRejectedWithUnchangedTargets($f);
    }

    public function test_unresolved_close_execution_blocks_edit(): void
    {
        $f = $this->fixture();
        BotOrderExecution::query()->create([
            'bot_id' => $f['bot']->id,
            'execution_key' => 'phase4-close-' . Str::random(12),
            'client_order_id' => 'close-' . Str::random(12),
            'source' => 'test', 'position_type' => 'long', 'side' => 'sell',
            'status' => BotOrderExecution::STATUS_UNKNOWN,
        ]);
        $this->assertAllocationRejectedWithUnchangedTargets($f);
    }

    public function test_unresolved_scale_in_execution_blocks_edit(): void
    {
        $f = $this->fixture();
        BotScaleInExecution::query()->create([
            'bot_id' => $f['bot']->id,
            'execution_key' => 'phase4-scale-' . Str::random(12),
            'client_order_id' => 'scale-' . Str::random(12),
            'source' => 'test', 'position_type' => 'long',
            'requested_margin' => 10, 'contracts_before' => 0.01,
            'entry_price_before' => 50000,
            'status' => BotScaleInExecution::STATUS_SUBMITTED,
        ]);
        $this->assertAllocationRejectedWithUnchangedTargets($f);
    }

    public function test_target_awaiting_flat_sync_blocks_edit(): void
    {
        $f = $this->fixture();
        $f['bot']->executionTargets()->where('exchange_api_key_id', $f['second']->id)
            ->update(['position_sync_state' => Bot::POSITION_SYNC_AWAITING_FLAT]);
        $this->assertAllocationRejectedWithUnchangedTargets($f);
    }

    public function test_a_failed_configuration_audit_rolls_back_both_target_updates(): void
    {
        $f = $this->fixture();
        $secondId = $f['bot']->executionTargets()
            ->where('exchange_api_key_id', $f['second']->id)->value('id');
        BotHistory::creating(function (BotHistory $history) use ($secondId): void {
            if ($history->name === 'bot_execution_target_configuration_changed'
                && str_contains((string) $history->description, "target {$secondId}.")) {
                throw new \RuntimeException('Simulated configuration-audit failure.');
            }
        });
        try {
            app(BotCreationService::class)->updateForUser($f['user'], $f['bot'], $f['data']);
            $this->fail('Expected the transaction to be rolled back.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Simulated configuration-audit failure.', $exception->getMessage());
        }
        $this->assertEqualsWithDelta(1000, (float) $f['bot']->fresh()->order_size, 0.000001);
        $this->assertEqualsWithDelta(1000, (float) $f['bot']->executionTargets()
            ->where('exchange_api_key_id', $f['first']->id)->value('order_size'), 0.000001);
        $this->assertEqualsWithDelta(1000, (float) $f['bot']->executionTargets()
            ->where('exchange_api_key_id', $f['second']->id)->value('order_size'), 0.000001);
        $this->assertSame(0, BotHistory::query()->where('bot_id', $f['bot']->id)
            ->where('name', 'bot_execution_target_configuration_changed')->count());
    }


    public function test_bitget_full_flat_long_and_short_inventory_can_pass_the_mock_contract(): void
    {
        $f = $this->fixture();
        $f['bot']->exchangeApiKey->exchange->update(['driver' => 'bitget_futures']);
        $this->setPositionResponse([
            'ok' => true, 'data' => ['positionAmt' => '0'],
            'raw' => ['ok' => true, 'data' => ['data' => [
                ['symbol' => 'BTCUSDT', 'holdSide' => 'long', 'total' => '0'],
                ['symbol' => 'BTCUSDT', 'holdSide' => 'short', 'total' => '0'],
            ]]],
        ]);
        $saved = app(BotCreationService::class)->updateForUser($f['user'], $f['bot'], $f['data']);
        $this->assertEqualsWithDelta(400, (float) $saved->executionTargets()
            ->where('exchange_api_key_id', $f['second']->id)->value('order_size'), 0.000001);
    }

    public function test_bitget_nonzero_short_hedge_position_blocks_edit(): void
    {
        $f = $this->fixture();
        $f['bot']->exchangeApiKey->exchange->update(['driver' => 'bitget_futures']);
        $this->setPositionResponse([
            'ok' => true, 'data' => ['positionAmt' => '0'],
            'raw' => ['ok' => true, 'data' => ['data' => [
                ['symbol' => 'BTCUSDT', 'holdSide' => 'long', 'total' => '0'],
                ['symbol' => 'BTCUSDT', 'holdSide' => 'short', 'total' => '0.001'],
            ]]],
        ]);
        $this->assertAllocationRejectedWithUnchangedTargets($f);
    }

    public function test_bitget_missing_complete_inventory_rejects_even_with_zero_sample(): void
    {
        $f = $this->fixture();
        $f['bot']->exchangeApiKey->exchange->update(['driver' => 'bitget_futures']);
        $this->setPositionResponse(['ok' => true, 'data' => ['positionAmt' => '0'],
            'raw' => ['ok' => true, 'data' => ['data' => 'not-a-list']]]);
        $this->assertAllocationRejectedWithUnchangedTargets($f);
    }

    public function test_okx_complete_flat_long_short_inventory_can_pass_the_mock_contract(): void
    {
        $f = $this->fixture();
        $f['bot']->exchangeApiKey->exchange->update(['driver' => 'okx_futures']);
        $this->setPositionResponse([
            'ok' => true, 'data' => ['positionAmt' => '0'],
            'raw' => ['ok' => true, 'data' => ['data' => [
                ['instId' => 'BTC-USDT-SWAP', 'posSide' => 'long', 'pos' => '0'],
                ['instId' => 'BTC-USDT-SWAP', 'posSide' => 'short', 'pos' => '0'],
            ]]],
        ]);
        $saved = app(BotCreationService::class)->updateForUser($f['user'], $f['bot'], $f['data']);
        $this->assertEqualsWithDelta(400, (float) $saved->executionTargets()
            ->where('exchange_api_key_id', $f['second']->id)->value('order_size'), 0.000001);
    }

    public function test_okx_nonzero_short_position_blocks_edit(): void
    {
        $f = $this->fixture();
        $f['bot']->exchangeApiKey->exchange->update(['driver' => 'okx_futures']);
        $this->setPositionResponse([
            'ok' => true, 'data' => ['positionAmt' => '0'],
            'raw' => ['ok' => true, 'data' => ['data' => [
                ['instId' => 'BTC-USDT-SWAP', 'posSide' => 'long', 'pos' => '0'],
                ['instId' => 'BTC-USDT-SWAP', 'posSide' => 'short', 'pos' => '3'],
            ]]],
        ]);
        $this->assertAllocationRejectedWithUnchangedTargets($f);
    }

    public function test_okx_malformed_position_quantity_blocks_edit(): void
    {
        $f = $this->fixture();
        $f['bot']->exchangeApiKey->exchange->update(['driver' => 'okx_futures']);
        $this->setPositionResponse([
            'ok' => true, 'data' => ['positionAmt' => '0'],
            'raw' => ['ok' => true, 'data' => ['data' => [
                ['instId' => 'BTC-USDT-SWAP', 'posSide' => 'net', 'pos' => 'unknown'],
            ]]],
        ]);
        $this->assertAllocationRejectedWithUnchangedTargets($f);
    }

    public function test_bot_activated_during_remote_position_checks_cannot_be_overwritten(): void
    {
        $f = $this->fixture();
        $adapter = Mockery::mock(ExchangeAdapter::class);
        $calls = 0;
        $adapter->allows('position')->andReturnUsing(function () use ($f, &$calls) {
            if (++$calls === 1) {
                Bot::query()->whereKey($f['bot']->id)->update(['status' => true]);
            }
            return ['ok' => true, 'data' => ['positionAmt' => '0'],
                'raw' => ['ok' => true, 'data' => [
                    ['symbol' => 'BTCUSDT', 'positionSide' => 'BOTH', 'positionAmt' => '0'],
                ]]];
        });
        $adapter->allows('symbolInfo')->andReturn([
            'filters' => [['filterType' => 'MARKET_LOT_SIZE', 'minQty' => '0.001', 'maxQty' => '1000', 'stepSize' => '0.001']],
        ]);
        $manager = Mockery::mock(ExchangeManager::class);
        $manager->allows('forAccount')->andReturn($adapter);
        $this->app->instance(ExchangeManager::class, $manager);
        $this->assertAllocationRejectedWithUnchangedTargets($f);
        $this->assertTrue((bool) $f['bot']->fresh()->status);
    }

    public function test_shared_bot_settings_changed_during_exchange_get_reject_stale_save(): void
    {
        $f = $this->fixture();
        $adapter = Mockery::mock(ExchangeAdapter::class);
        $calls = 0;
        $adapter->allows('position')->andReturnUsing(function () use ($f, &$calls) {
            if (++$calls === 1) {
                Bot::query()->whereKey($f['bot']->id)->update(['name' => 'Concurrent operator edit']);
            }
            return ['ok' => true, 'data' => ['positionAmt' => '0'],
                'raw' => ['ok' => true, 'data' => [
                    ['symbol' => 'BTCUSDT', 'positionSide' => 'BOTH', 'positionAmt' => '0'],
                ]]];
        });
        $adapter->allows('symbolInfo')->andReturn([
            'filters' => [['filterType' => 'MARKET_LOT_SIZE', 'minQty' => '0.001', 'maxQty' => '1000', 'stepSize' => '0.001']],
        ]);
        $manager = Mockery::mock(ExchangeManager::class);
        $manager->allows('forAccount')->andReturn($adapter);
        $this->app->instance(ExchangeManager::class, $manager);
        $this->assertAllocationRejectedWithUnchangedTargets($f);
        $this->assertSame('Concurrent operator edit', (string) $f['bot']->fresh()->name);
    }

    public function test_position_created_during_remote_get_blocks_allocation_update(): void
    {
        $f = $this->fixture();
        $adapter = Mockery::mock(ExchangeAdapter::class);
        $calls = 0;
        $adapter->allows('position')->andReturnUsing(function () use ($f, &$calls) {
            if (++$calls === 1) {
                BotPosition::query()->create([
                    'bot_id' => $f['bot']->id,
                    'side' => 'buy', 'type' => 'long', 'price_entry' => 50000,
                    'contracts' => 0.01,
                ]);
            }
            return ['ok' => true, 'data' => ['positionAmt' => '0'],
                'raw' => ['ok' => true, 'data' => [
                    ['symbol' => 'BTCUSDT', 'positionSide' => 'BOTH', 'positionAmt' => '0'],
                ]]];
        });
        $adapter->allows('symbolInfo')->andReturn([
            'filters' => [['filterType' => 'MARKET_LOT_SIZE', 'minQty' => '0.001', 'maxQty' => '1000', 'stepSize' => '0.001']],
        ]);
        $manager = Mockery::mock(ExchangeManager::class);
        $manager->allows('forAccount')->andReturn($adapter);
        $this->app->instance(ExchangeManager::class, $manager);
        $this->assertAllocationRejectedWithUnchangedTargets($f);
    }

}
