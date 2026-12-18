<?php

namespace Tests\Feature\TradingBots;

use App\Models\Bot;
use App\Models\BotShare;
use App\Services\Exchanges\Contracts\ExchangeAdapter;
use App\Services\Exchanges\ExchangeManager;
use App\Services\TradingBots\BotCopyTradeExecutionService;
use Illuminate\Support\Facades\DB;
use Mockery;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

class FuturesParentSpotCopyCompatibilityTest extends TestCase
{
    use UsesMinimalTradingBotSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bootMinimalTradingBotSchema();
    }

    public function test_futures_parent_can_be_copied_to_spot_with_destination_safe_settings(): void
    {
        [$parent, $copier, $spotAccount, $share] = $this->scenario([
            'margin_mode' => null,
            'bot_type' => 'reversal',
            'leverage' => 10,
        ]);

        $this->actingAs($copier)
            ->post(route('copy-trade.accept', $share->share_code), [
                'bot_terms_accepted' => '1',
                'bot_terms_revision' => \App\Services\TradingBots\BotTermsAcceptance::currentRevision(),
                'exchange_api_key_id' => $spotAccount->id,
                'investment_type' => 'Fixed',
                'investment_value' => 25,
                'leverage' => 1,
            ])
            ->assertRedirect(route('user.bots.index'));

        $child = Bot::query()
            ->where('user_id', $copier->id)
            ->where('parent_bot_id', $parent->id)
            ->sole();

        $this->assertSame((int) $spotAccount->id, (int) $child->exchange_api_key_id);
        $this->assertSame(1, (int) $child->leverage);
        $this->assertSame(25.0, (float) $child->order_size);
        $this->assertNull($child->margin_mode);
        $this->assertSame('oneway', $child->bot_type);
        $this->assertTrue($child->is_child_bot);
    }

    public function test_spot_destination_rejects_any_backend_leverage_other_than_one(): void
    {
        [$parent, $copier, $spotAccount, $share] = $this->scenario([
            'margin_mode' => Bot::MARGIN_MODE_ISOLATED,
            'leverage' => 10,
        ]);

        $this->actingAs($copier)
            ->from(route('copy-trade.show', $share->share_code))
            ->post(route('copy-trade.accept', $share->share_code), [
                'bot_terms_accepted' => '1',
                'bot_terms_revision' => \App\Services\TradingBots\BotTermsAcceptance::currentRevision(),
                'exchange_api_key_id' => $spotAccount->id,
                'investment_type' => 'Fixed',
                'investment_value' => 25,
                'leverage' => 5,
            ])
            ->assertRedirect(route('copy-trade.show', $share->share_code))
            ->assertSessionHas('error');

        $this->assertStringContainsString(
            'must use 1x leverage',
            session('error') ?? ''
        );

        $this->assertFalse(
            Bot::query()
                ->where('user_id', $copier->id)
                ->where('parent_bot_id', $parent->id)
                ->exists()
        );
    }

    public function test_spot_child_ignores_propagated_futures_short_entry(): void
    {
        [$parent, $copier, $spotAccount] = $this->scenario([
            'margin_mode' => Bot::MARGIN_MODE_ISOLATED,
            'leverage' => 10,
        ]);

        $child = $this->createBot($copier, $spotAccount, [
            'parent_bot_id' => $parent->id,
            'is_child_bot' => true,
            'status' => 1,
            'bot_type' => 'oneway',
            'leverage' => 1,
            'margin_mode' => null,
            'order_size' => 25,
        ]);

        $result = app(BotCopyTradeExecutionService::class)->executeForChild(
            $child,
            'open',
            [
                'side' => 'SELL',
                'position_type' => 'short',
            ]
        );

        $this->assertSame('ignored', $result['status']);
        $this->assertStringContainsString(
            'Spot copy skipped a Futures short entry',
            $result['message']
        );

        $this->assertSame(
            0,
            DB::table('bot_positions')->where('bot_id', $child->id)->count()
        );
    }

    public function test_spot_child_opens_propagated_futures_long_when_account_has_an_untracked_base_balance(): void
    {
        [$parent, $copier, $spotAccount] = $this->scenario([
            'margin_mode' => Bot::MARGIN_MODE_ISOLATED,
            'leverage' => 10,
        ]);

        $child = $this->createBot($copier, $spotAccount, [
            'parent_bot_id' => $parent->id,
            'is_child_bot' => true,
            'status' => 1,
            'bot_type' => 'oneway',
            'leverage' => 1,
            'margin_mode' => null,
            'order_size' => 25,
        ]);

        $submittedOrders = [];
        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->shouldReceive('position')->twice()->andReturn(
            [
                'data' => [
                    'positionAmt' => '0.5',
                    'baseAmount' => '0.5',
                    'quoteAmount' => '100',
                    'baseAsset' => 'BTC',
                    'quoteAsset' => 'USDT',
                ],
            ],
            [
                'data' => [
                    'positionAmt' => '0.75',
                    'baseAmount' => '0.75',
                    'baseAsset' => 'BTC',
                    'quoteAsset' => 'USDT',
                ],
            ]
        );
        $adapter->shouldReceive('symbolInfo')->twice()->andReturn([
            'filters' => [
                [
                    'filterType' => 'MARKET_LOT_SIZE',
                    'minQty' => '0.001',
                    'maxQty' => '1000',
                    'stepSize' => '0.001',
                ],
                [
                    'filterType' => 'MIN_NOTIONAL',
                    'notional' => '5',
                ],
            ],
        ]);
        // OPEN sizing and CLOSE minimum-notional checks each require a price.
        $adapter->shouldReceive('latestPrice')->twice()->andReturn('100', '100');
        $adapter->shouldReceive('placeMarketOrder')
            ->twice()
            ->withArgs(function ($account, array $order) use (&$submittedOrders): bool {
                $submittedOrders[] = $order;

                return true;
            })
            ->andReturn(
                [
                    'ok' => true,
                    'data' => [
                        'executedQty' => '0.25',
                        'cummulativeQuoteQty' => '25',
                        'fills' => [
                            [
                                'price' => '100',
                                'qty' => '0.25',
                                'commission' => '0',
                                'commissionAsset' => 'BTC',
                            ],
                        ],
                    ],
                ],
                [
                    'ok' => true,
                    'data' => [
                        'executedQty' => '0.25',
                        'cummulativeQuoteQty' => '25',
                    ],
                ]
            );

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldReceive('forAccount')->atLeast()->once()->andReturn($adapter);
        $this->app->instance(ExchangeManager::class, $manager);

        $openResult = app(BotCopyTradeExecutionService::class)->executeForChild(
            $child,
            'open',
            [
                'side' => 'BUY',
                'position_type' => 'long',
            ]
        );

        $closeResult = app(BotCopyTradeExecutionService::class)->executeForChild(
            $child->fresh(),
            'close',
            [
                'side' => 'SELL',
                'position_type' => 'long',
            ]
        );

        $position = DB::table('bot_positions')->where('bot_id', $child->id)->sole();

        $this->assertSame('success', $openResult['status']);
        $this->assertSame('success', $closeResult['status']);
        $this->assertSame('BUY', $submittedOrders[0]['side']);
        $this->assertSame('0.25', $submittedOrders[0]['quantity']);
        $this->assertSame('SELL', $submittedOrders[1]['side']);
        $this->assertSame('0.25', $submittedOrders[1]['quantity']);
        $this->assertSame('buy', $position->side);
        $this->assertSame('long', $position->type);
        $this->assertSame(0.25, (float) $position->contracts);
    }

    private function scenario(array $parentOverrides = []): array
    {
        $futures = $this->createExchange([
            'name' => 'Binance Futures',
            'description' => 'Binance Futures',
            'driver' => 'binance_futures',
            'vendor' => 'binance',
            'market_type' => 'futures',
        ]);

        $spot = $this->createExchange([
            'name' => 'Binance Spot',
            'description' => 'Binance Spot',
            'driver' => 'binance_spot',
            'vendor' => 'binance',
            'market_type' => 'spot',
        ]);

        $this->createSymbol($futures, 'BTCUSDT');
        $this->createSymbol($spot, 'BTCUSDT');

        $owner = $this->createSubscribedUser();
        $ownerPlanId = DB::table('subscriptions')
            ->where('user_id', $owner->id)
            ->value('plan_id');

        DB::table('plans')
            ->where('id', $ownerPlanId)
            ->update(['allow_bot_sharing' => true]);

        $parentAccount = $this->createExchangeApiKey($owner, $futures);
        $parent = $this->createBot(
            $owner,
            $parentAccount,
            array_merge([
                'status' => 1,
                'leverage' => 10,
                'margin_mode' => Bot::MARGIN_MODE_ISOLATED,
                'bot_type' => 'oneway',
            ], $parentOverrides)
        );

        $copier = $this->createSubscribedUser();
        $spotAccount = $this->createExchangeApiKey($copier, $spot);

        $share = BotShare::query()->create([
            'parent_bot_id' => $parent->id,
            'owner_user_id' => $owner->id,
            'share_code' => 'futures-to-spot-' . $parent->id . '-' . $copier->id,
            'status' => 'active',
        ]);

        return [$parent, $copier, $spotAccount, $share];
    }
}
