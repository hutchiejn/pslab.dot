<?php

namespace Tests\Unit\TradingBots;

use App\Jobs\RetryBotSlTpProtectionCleanup;
use App\Models\Bot;
use App\Models\BotExecutionTarget;
use App\Models\BotPosition;
use App\Services\Exchanges\Binance\Adapters\BinanceFuturesAdapter;
use App\Services\Exchanges\ExchangeManager;
use App\Services\TradingBots\BotSlTpService;
use Mockery;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

class RetryBotSlTpProtectionCleanupTest extends TestCase
{
    use UsesMinimalTradingBotSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootMinimalTradingBotSchema();
    }

    public function test_recovery_uses_positions_execution_target_and_clears_only_tracked_protection(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $primaryAccount = $this->createExchangeApiKey($user, $exchange, ['name' => 'Primary']);
        $secondaryAccount = $this->createExchangeApiKey($user, $exchange, ['name' => 'Secondary']);
        $bot = $this->createBot($user, $primaryAccount);
        $target = BotExecutionTarget::query()->create([
            'bot_id' => $bot->id,
            'exchange_api_key_id' => $secondaryAccount->id,
            'order_size' => 1000,
            'leverage' => 10,
            'enabled' => true,
            'position_sync_state' => Bot::POSITION_SYNC_READY,
        ]);
        $position = BotPosition::query()->create([
            'bot_id' => $bot->id,
            'bot_execution_target_id' => $target->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 50000,
            'contracts' => 0.02,
            'close_source' => BotPosition::CLOSE_SOURCE_BOT_SIGNAL,
            'close_status' => BotPosition::CLOSE_STATUS_PENDING_SYNC,
        ]);
        $ownerKey = 'pslp-' . substr(hash('sha256', $bot->id . ':' . $position->id), 0, 16);
        $tracked = [
            'provider' => 'binance_futures_algo',
            'owner_key' => $ownerKey,
            'generation' => 1,
            'stop_loss' => [
                'algo_id' => 9910,
                'client_algo_id' => $ownerKey . '-sl-1',
            ],
            'take_profit' => null,
        ];
        $position->setAttribute('native_protection', $tracked);
        $position->save();

        $adapter = Mockery::mock(BinanceFuturesAdapter::class);
        $adapter->shouldReceive('supportsNativeProtectionOrders')->once()->andReturnTrue();
        $adapter->shouldReceive('cancelProtectionOrders')
            ->once()
            ->with(
                Mockery::on(fn ($account): bool => (int) $account->id === (int) $secondaryAccount->id),
                $tracked
            )
            ->andReturn(['ok' => true, 'status' => 'fulfilled']);
        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldReceive('forAccount')
            ->once()
            ->with(Mockery::on(fn ($account): bool => (int) $account->id === (int) $secondaryAccount->id))
            ->andReturn($adapter);

        (new RetryBotSlTpProtectionCleanup((int) $position->id))->handle(
            new BotSlTpService($manager)
        );

        $this->assertNull($position->fresh()->native_protection);
        $this->assertSame(BotPosition::CLOSE_SOURCE_BOT_SIGNAL, $position->fresh()->close_source);
        $this->assertSame(BotPosition::CLOSE_STATUS_PENDING_SYNC, $position->fresh()->close_status);
    }
}
