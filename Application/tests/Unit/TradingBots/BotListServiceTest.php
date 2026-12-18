<?php

namespace Tests\Unit\TradingBots;

use App\Models\Bot;
use App\Models\BotPosition;
use App\Models\BotExecutionTarget;
use App\Services\TradingBots\BotListTargetPresentationService;
use App\Services\TradingBots\BotListService;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

class BotListServiceTest extends TestCase
{
    use UsesMinimalTradingBotSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bootMinimalTradingBotSchema();
    }

    public function test_list_for_user_filters_by_status_and_orders_by_profit(): void
    {
        $exchange = $this->createExchange();
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);

        $pausedWinner = $this->createBot($user, $account, [
            'name' => 'Paused Winner',
            'status' => false,
            'cumulative_pnl' => 80,
            'created_at' => '2026-04-20 00:00:00',
        ]);
        $activeWinner = $this->createBot($user, $account, [
            'name' => 'Active Winner',
            'status' => true,
            'cumulative_pnl' => 50,
            'created_at' => '2026-04-21 00:00:00',
        ]);
        $activeLoser = $this->createBot($user, $account, [
            'name' => 'Active Loser',
            'status' => true,
            'cumulative_pnl' => -10,
            'created_at' => '2026-04-22 00:00:00',
        ]);

        $bots = app(BotListService::class)
            ->listForUser($user, ['status' => 'active', 'order' => 'profit'], 12)
            ->getCollection();

        $this->assertSame([$activeWinner->id, $activeLoser->id], $bots->pluck('id')->all());
        $this->assertFalse($bots->contains('id', $pausedWinner->id));
    }

    public function test_list_for_user_orders_by_win_rate(): void
    {
        $exchange = $this->createExchange();
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);

        $this->createBot($user, $account, [
            'name' => 'Lower Win Rate',
            'total_trades' => 10,
            'total_wins' => 6,
            'created_at' => '2026-04-21 00:00:00',
        ]);
        $bestBot = $this->createBot($user, $account, [
            'name' => 'Best Win Rate',
            'total_trades' => 4,
            'total_wins' => 4,
            'created_at' => '2026-04-20 00:00:00',
        ]);

        $bots = app(BotListService::class)
            ->listForUser($user, ['order' => 'win_rate'], 12)
            ->getCollection();

        $this->assertSame($bestBot->id, $bots->first()->id);
    }

    public function test_list_for_user_filters_by_exchange_market_type(): void
    {
        $spotExchange = $this->createExchange([
            'name' => 'Binance Spot',
        ]);
        $futuresExchange = $this->createExchange([
            'name' => 'Binance Futures',
        ]);
        $user = $this->createSubscribedUser();
        $spotAccount = $this->createExchangeApiKey($user, $spotExchange);
        $futuresAccount = $this->createExchangeApiKey($user, $futuresExchange);

        $spotBot = $this->createBot($user, $spotAccount, [
            'name' => 'Spot Bot',
        ]);
        $futuresBot = $this->createBot($user, $futuresAccount, [
            'name' => 'Futures Bot',
        ]);

        $spotBots = app(BotListService::class)
            ->listForUser($user, ['market' => 'spot'], 12)
            ->getCollection();

        $futuresBots = app(BotListService::class)
            ->listForUser($user, ['market' => 'futures'], 12)
            ->getCollection();

        $this->assertSame([$spotBot->id], $spotBots->pluck('id')->all());
        $this->assertSame([$futuresBot->id], $futuresBots->pluck('id')->all());
    }

    public function test_list_for_user_filters_by_exchange(): void
    {
        $firstExchange = $this->createExchange([
            'name' => 'Binance Futures',
        ]);
        $secondExchange = $this->createExchange([
            'name' => 'Bybit Futures',
            'driver' => 'bybit_futures',
            'vendor' => 'bybit',
        ]);
        $user = $this->createSubscribedUser();
        $firstAccount = $this->createExchangeApiKey($user, $firstExchange);
        $secondAccount = $this->createExchangeApiKey($user, $secondExchange);

        $firstBot = $this->createBot($user, $firstAccount, [
            'name' => 'Binance Bot',
        ]);
        $this->createBot($user, $secondAccount, [
            'name' => 'Bybit Bot',
        ]);

        $bots = app(BotListService::class)
            ->listForUser($user, ['exchange' => (string) $firstExchange->id], 12)
            ->getCollection();

        $this->assertSame([$firstBot->id], $bots->pluck('id')->all());
    }

    public function test_summary_for_user_aggregates_filtered_bot_metrics(): void
    {
        $spotExchange = $this->createExchange([
            'name' => 'Binance Spot',
        ]);
        $futuresExchange = $this->createExchange([
            'name' => 'Binance Futures',
        ]);
        $user = $this->createSubscribedUser();
        $spotAccount = $this->createExchangeApiKey($user, $spotExchange);
        $futuresAccount = $this->createExchangeApiKey($user, $futuresExchange);

        $this->createBot($user, $spotAccount, [
            'name' => 'Spot Winner',
            'cumulative_pnl' => 12.50,
            'total_trades' => 5,
            'total_wins' => 3,
            'total_losses' => 2,
        ]);
        $this->createBot($user, $futuresAccount, [
            'name' => 'Futures Loser',
            'cumulative_pnl' => -2.50,
            'total_trades' => 4,
            'total_wins' => 1,
            'total_losses' => 3,
        ]);

        $summary = app(BotListService::class)->summaryForUser($user, ['market' => 'spot']);

        $this->assertSame(12.5, (float) $summary['cumulative_pnl']);
        $this->assertSame(5, $summary['total_trades']);
        $this->assertSame(3, $summary['total_wins']);
        $this->assertSame(2, $summary['total_losses']);
        $this->assertSame(60.0, (float) $summary['win_rate']);
    }

    public function test_list_for_user_filters_by_open_and_no_open_positions(): void
    {
        $exchange = $this->createExchange();
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);

        $withOpenPosition = $this->createBot($user, $account, [
            'name' => 'With Open Position',
        ]);
        BotPosition::query()->create([
            'bot_id' => $withOpenPosition->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 42100,
            'contracts' => 0.1,
            'pnl' => 0,
        ]);

        $awaitingFlat = $this->createBot($user, $account, [
            'name' => 'Awaiting Flat',
            'position_sync_state' => Bot::POSITION_SYNC_AWAITING_FLAT,
            'bot_opened' => now(),
        ]);

        $withoutOpenPosition = $this->createBot($user, $account, [
            'name' => 'Flat Bot',
        ]);

        $openPositionBots = app(BotListService::class)
            ->listForUser($user, ['position' => 'open'], 12)
            ->getCollection();

        $noOpenPositionBots = app(BotListService::class)
            ->listForUser($user, ['position' => 'no_open'], 12)
            ->getCollection();

        $this->assertTrue($openPositionBots->contains('id', $withOpenPosition->id));
        $this->assertTrue($openPositionBots->contains('id', $awaitingFlat->id));
        $this->assertFalse($openPositionBots->contains('id', $withoutOpenPosition->id));

        $this->assertFalse($noOpenPositionBots->contains('id', $withOpenPosition->id));
        $this->assertFalse($noOpenPositionBots->contains('id', $awaitingFlat->id));
        $this->assertTrue($noOpenPositionBots->contains('id', $withoutOpenPosition->id));
    }

    public function test_multi_exchange_bot_filters_through_either_enabled_target_only_once(): void
    {
        $binance = $this->createExchange(['name' => 'Binance Futures']);
        $bitget = $this->createExchange([
            'name' => 'Bitget Futures', 'driver' => 'bitget_futures',
            'vendor' => 'bitget', 'market_type' => 'futures',
        ]);
        $user = $this->createSubscribedUser();
        $binanceAccount = $this->createExchangeApiKey($user, $binance);
        $bitgetAccount = $this->createExchangeApiKey($user, $bitget);
        $bot = $this->createBot($user, $binanceAccount, ['cumulative_pnl' => 12.5, 'total_trades' => 2]);
        foreach ([$binanceAccount, $bitgetAccount] as $account) {
            BotExecutionTarget::query()->create([
                'bot_id' => $bot->id,
                'exchange_api_key_id' => $account->id,
                'enabled' => true,
            ]);
        }
        $service = app(BotListService::class);
        $this->assertArrayHasKey((string) $bitget->id, $service->exchangeOptionsForUser($user));
        $this->assertSame([$bot->id], $service->listForUser($user, [
            'exchange' => (string) $bitget->id,
        ])->getCollection()->pluck('id')->all());
        $this->assertSame([$bot->id], $service->listForUser($user, [
            'exchange' => (string) $binance->id,
        ])->getCollection()->pluck('id')->all());
        $this->assertSame(12.5, $service->summaryForUser($user, [
            'exchange' => (string) $bitget->id,
        ])['cumulative_pnl']);
    }

    public function test_disabled_secondary_target_cannot_make_a_bot_match_exchange_filter(): void
    {
        $binance = $this->createExchange(['name' => 'Binance Futures']);
        $bitget = $this->createExchange(['name' => 'Bitget Futures', 'driver' => 'bitget_futures', 'market_type' => 'futures']);
        $user = $this->createSubscribedUser();
        $binanceAccount = $this->createExchangeApiKey($user, $binance);
        $bitgetAccount = $this->createExchangeApiKey($user, $bitget);
        $bot = $this->createBot($user, $binanceAccount);
        BotExecutionTarget::query()->create(['bot_id' => $bot->id, 'exchange_api_key_id' => $binanceAccount->id, 'enabled' => true]);
        BotExecutionTarget::query()->create(['bot_id' => $bot->id, 'exchange_api_key_id' => $bitgetAccount->id, 'enabled' => false]);
        $service = app(BotListService::class);
        $this->assertArrayNotHasKey((string) $bitget->id, $service->exchangeOptionsForUser($user));
        $this->assertSame([$bot->id], $service->listForUser($user, ['exchange' => (string) $binance->id])
            ->getCollection()->pluck('id')->all());
    }

    public function test_market_exchange_and_mode_filters_must_match_the_same_target(): void
    {
        $binance = $this->createExchange(['name' => 'Binance Futures']);
        $bitget = $this->createExchange(['name' => 'Bitget Futures', 'driver' => 'bitget_futures', 'market_type' => 'futures']);
        $user = $this->createSubscribedUser();
        $liveBinance = $this->createExchangeApiKey($user, $binance, ['is_live' => true]);
        $demoBitget = $this->createExchangeApiKey($user, $bitget, ['is_live' => false]);
        $bot = $this->createBot($user, $liveBinance);
        BotExecutionTarget::query()->create(['bot_id' => $bot->id, 'exchange_api_key_id' => $liveBinance->id]);
        BotExecutionTarget::query()->create(['bot_id' => $bot->id, 'exchange_api_key_id' => $demoBitget->id]);
        $service = app(BotListService::class);
        $this->assertSame([], $service->listForUser($user, [
            'exchange' => (string) $binance->id, 'mode' => 'testnet',
        ])->getCollection()->pluck('id')->all());
        $this->assertSame([$bot->id], $service->listForUser($user, [
            'exchange' => (string) $bitget->id, 'mode' => 'testnet',
        ])->getCollection()->pluck('id')->all());
    }

    public function test_awaiting_flat_on_secondary_target_is_not_shown_as_flat(): void
    {
        $exchange = $this->createExchange();
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account);
        BotExecutionTarget::query()->create([
            'bot_id' => $bot->id, 'exchange_api_key_id' => $account->id,
            'position_sync_state' => Bot::POSITION_SYNC_AWAITING_FLAT,
            'bot_opened' => now(),
        ]);
        $service = app(BotListService::class);
        $this->assertSame([$bot->id], $service->listForUser($user, ['position' => 'open'])
            ->getCollection()->pluck('id')->all());
        $this->assertSame([], $service->listForUser($user, ['position' => 'no_open'])
            ->getCollection()->pluck('id')->all());
    }

    public function test_routing_summary_reuses_margin_projection_and_respects_filters_and_ownership(): void
    {
        $user = $this->createSubscribedUser();
        $futures = $this->createExchange();
        $spot = $this->createExchange(['name' => 'Binance Spot', 'driver' => 'binance_spot', 'market_type' => 'spot']);
        $futuresAccount = $this->createExchangeApiKey($user, $futures);
        $spotAccount = $this->createExchangeApiKey($user, $spot);
        $disabledAccount = $this->createExchangeApiKey($user, $futures);
        $bot = $this->createBot($user, $futuresAccount, ['status' => true]);
        foreach ([[$futuresAccount, 250, 10, true], [$spotAccount, 75, 5, true], [$disabledAccount, 900, 10, false]] as [$account, $size, $leverage, $enabled]) {
            $bot->executionTargets()->create([
                'exchange_api_key_id' => $account->id, 'order_size' => $size,
                'leverage' => $leverage, 'enabled' => $enabled,
            ]);
        }
        $foreignUser = $this->createSubscribedUser();
        $foreignAccount = $this->createExchangeApiKey($foreignUser, $futures);
        $invalidLegacyBot = $this->createBot($user, $foreignAccount, ['status' => true, 'order_size' => 9000]);
        $bot->executionTargets()->create(['exchange_api_key_id' => $foreignAccount->id, 'order_size' => 900, 'leverage' => 10]);
        $this->createBot($user, $futuresAccount, ['status' => false, 'order_size' => 200, 'leverage' => 10]);
        $this->createBot($foreignUser, $foreignAccount, ['order_size' => 9999]);

        $service = app(BotListService::class);
        $this->assertSame(['capital' => 120.0, 'count' => 3, 'unavailable' => 0, 'multi' => 1, 'single' => 1, 'pair_allocations' => [['symbol' => 'BTCUSDT', 'value' => 120.0]]], $service->routingSummaryForUser($user));
        $this->assertSame(['capital' => 100.0, 'count' => 2, 'unavailable' => 0, 'multi' => 1, 'single' => 0, 'pair_allocations' => [['symbol' => 'BTCUSDT', 'value' => 100.0]]], $service->routingSummaryForUser($user, ['status' => 'active']));
        $this->assertSame(100.0, $service->routingSummaryForUser($user, ['exchange' => (string) $spot->id])['capital']);
        $this->assertSame(250.0, (float) $bot->executionTargets()->oldest('id')->first()->order_size);
        $this->assertNull(app(BotListTargetPresentationService::class)->forBot($invalidLegacyBot)[0]['account_label']);
    }

    public function test_target_presenter_uses_independent_investments_without_mutating_bot(): void
    {
        $binance = $this->createExchange(['name' => 'Binance Futures']);
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $binance);
        $bot = $this->createBot($user, $account, ['order_size' => 250, 'leverage' => 5]);
        $target = BotExecutionTarget::query()->create([
            'bot_id' => $bot->id, 'exchange_api_key_id' => $account->id,
        ]);
        $target->forceFill([
            'investment_type' => 'Compounding', 'compounding_percentage' => 50,
            'order_size' => 376.25, 'leverage' => 5,
        ]);
        $target->load('exchangeApiKey.exchange');
        $target->setRelation('activePosition', null);
        $bot->setRelation('executionTargets', collect([$target]));
        $presentation = app(BotListTargetPresentationService::class)->forBot($bot);
        $this->assertCount(1, $presentation);
        $this->assertSame(75.25, $presentation[0]['initial_margin']);
        $this->assertSame(5, $presentation[0]['leverage']);
        $this->assertSame('Compounding', $presentation[0]['investment_type']);
        $this->assertSame(250.0, (float) $bot->order_size);
    }

}
