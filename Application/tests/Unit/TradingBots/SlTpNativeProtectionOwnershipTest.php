<?php

namespace Tests\Unit\TradingBots;

use App\Models\Bot;
use App\Models\BotPosition;
use App\Services\Exchanges\Binance\Adapters\BinanceFuturesAdapter;
use App\Services\Exchanges\ExchangeManager;
use App\Services\TradingBots\BotSlTpService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

/**
 * Test-first safety contract for exact ownership of tracked native protection.
 *
 * These tests intentionally exercise the REAL cancellation boundary using an
 * exchange adapter mock. No HTTP request or exchange order can be sent.
 */
class SlTpNativeProtectionOwnershipTest extends TestCase
{
    use UsesMinimalTradingBotSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootMinimalTradingBotSchema();
        Http::preventStrayRequests();
        Queue::fake();
    }

    public function test_correctly_owned_native_protection_can_be_cancelled_by_exact_order_identity(): void
    {
        [$bot, $position] = $this->positionFixture();
        $tracked = $this->trackedProtection($bot, $position);
        $this->storeProtection($position, $tracked);
        $attempts = [];

        $result = $this->cleanupService($attempts)->cancelSlTpOrders($bot, $position);

        $this->assertTrue($result['ok'] ?? false);
        $this->assertCount(1, $attempts);
        $this->assertSame((int) $bot->exchange_api_key_id, $attempts[0]['account_id']);
        $this->assertSame($tracked, $attempts[0]['protection']);
        $this->assertNull($position->fresh()->native_protection);
        Queue::assertNothingPushed();
        Http::assertNothingSent();
    }

    #[DataProvider('unsafeProtectionCases')]
    public function test_tracked_native_protection_must_not_cancel_unverified_order_references(string $case): void
    {
        [$bot, $position] = $this->positionFixture();
        $tracked = $this->trackedProtection($bot, $position);
        $actualBot = $bot;

        switch ($case) {
            case 'wrong_owner_key':
                $tracked['owner_key'] = 'pslp-another-position';
                break;
            case 'missing_owner_key':
                unset($tracked['owner_key']);
                break;
            case 'wrong_client_algo_id':
                $tracked['stop_loss']['client_algo_id'] = 'pslp-another-position-sl-1';
                break;
            case 'wrong_symbol':
                $tracked['symbol'] = 'ETHUSDT';
                break;
            case 'wrong_provider':
                $tracked['provider'] = 'unrecognized-native-provider';
                break;
            case 'missing_order_identity':
                unset($tracked['stop_loss']['algo_id'], $tracked['stop_loss']['client_algo_id']);
                break;
            case 'position_belongs_to_another_bot':
                $exchange = $bot->exchangeApiKey->exchange;
                $user = $this->createSubscribedUser();
                $account = $this->createExchangeApiKey($user, $exchange);
                $actualBot = $this->createBot($user, $account, ['symbol' => 'BTCUSDT']);
                break;
            default:
                $this->fail('Unknown native protection ownership test case.');
        }

        $this->storeProtection($position, $tracked);
        $attempts = [];
        $result = $this->cleanupService($attempts)->cancelSlTpOrders($actualBot, $position);

        $this->assertSame([], $attempts, 'Unverified protection identity reached the mocked cancel endpoint: ' . $case);
        $this->assertFalse($result['ok'] ?? true, 'Unverified protection must remain unresolved: ' . $case);
        $this->assertSame($tracked, $this->storedProtection($position), 'Unsafe cleanup cleared tracked protection: ' . $case);
        Queue::assertNothingPushed();
        Http::assertNothingSent();
    }

    public static function unsafeProtectionCases(): array
    {
        return [
            'wrong owner key' => ['wrong_owner_key'],
            'missing owner key' => ['missing_owner_key'],
            'swapped client Algo order ID' => ['wrong_client_algo_id'],
            'wrong symbol in native state' => ['wrong_symbol'],
            'unknown native provider' => ['wrong_provider'],
            'tracked leg without cancellation identity' => ['missing_order_identity'],
            'foreign position with another bot account' => ['position_belongs_to_another_bot'],
        ];
    }

    private function positionFixture(): array
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'symbol' => 'BTCUSDT',
            'sl_tp_active' => true,
        ]);
        $position = BotPosition::query()->create([
            'bot_id' => $bot->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 50000,
            'contracts' => 0.02,
            'pnl' => 0,
        ]);

        return [$bot, $position];
    }

    private function trackedProtection(Bot $bot, BotPosition $position): array
    {
        $ownerKey = 'pslp-' . substr(hash('sha256', $bot->id . ':' . $position->id), 0, 16);

        return [
            'provider' => 'binance_futures_algo',
            'release' => BinanceFuturesAdapter::NATIVE_PROTECTION_RELEASE,
            'owner_key' => $ownerKey,
            'generation' => 1,
            'symbol' => 'BTCUSDT',
            'status' => 'ok',
            'stop_loss' => [
                'algo_id' => 9101,
                'client_algo_id' => $ownerKey . '-sl-1',
                'type' => 'STOP_MARKET',
            ],
            'take_profit' => null,
        ];
    }

    private function storeProtection(BotPosition $position, array $tracked): void
    {
        $position->setAttribute('native_protection', json_encode($tracked, JSON_UNESCAPED_SLASHES));
        $position->save();
    }

    private function storedProtection(BotPosition $position): array
    {
        return json_decode((string) $position->fresh()->native_protection, true) ?? [];
    }

    private function cleanupService(array &$attempts): BotSlTpService
    {
        $adapter = Mockery::mock(BinanceFuturesAdapter::class);
        $adapter->allows('supportsNativeProtectionOrders')->andReturnTrue();
        $adapter->shouldReceive('cancelProtectionOrders')
            ->zeroOrMoreTimes()
            ->andReturnUsing(function ($account, array $protection) use (&$attempts): array {
                $attempts[] = [
                    'account_id' => (int) $account->getKey(),
                    'protection' => $protection,
                ];

                return ['ok' => true, 'status' => 'fulfilled'];
            });
        $adapter->shouldNotReceive('cancelOpenOrders');
        $adapter->shouldNotReceive('placeMarketOrder');

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->allows('driverForExchangeName')->andReturn($adapter);
        $manager->allows('forAccount')->andReturn($adapter);

        return new BotSlTpService($manager);
    }
}
