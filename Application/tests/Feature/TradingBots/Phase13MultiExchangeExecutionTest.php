<?php

namespace Tests\Feature\TradingBots;

use App\Jobs\PropagateParentAction;
use App\Models\Bot;
use App\Models\BotCopier;
use App\Models\BotExecutionTarget;
use App\Models\BotOrderExecution;
use App\Models\BotPosition;
use App\Models\BotShare;
use App\Models\BotWebhookEvent;
use App\Models\ExchangeApiKey;
use App\Models\Symbol;
use App\Models\SymbolPrice;
use App\Services\Exchanges\Bybit\Adapters\BybitFuturesAdapter;
use App\Services\Exchanges\Contracts\ExchangeAdapter;
use App\Services\Exchanges\ExchangeManager;
use App\Services\Exchanges\ExchangeSettingsService;
use App\Services\Exchanges\Kucoin\Adapters\KucoinFuturesAdapter;
use App\Services\TradingBots\BotActivationService;
use App\Services\TradingBots\BotActivityDetailService;
use App\Services\TradingBots\BotActivityLogService;
use App\Services\TradingBots\BotCopierLifecycleService;
use App\Services\TradingBots\BotCopyAcceptService;
use App\Services\TradingBots\BotCopyTradeExecutionService;
use App\Services\TradingBots\BotCreationService;
use App\Services\TradingBots\BotDetailTargetOverviewService;
use App\Services\TradingBots\BotExecutionTargetService;
use App\Services\TradingBots\BotMarketPriceService;
use App\Services\TradingBots\BotOrderExecutionService;
use App\Services\TradingBots\BotPlanAccessService;
use App\Services\TradingBots\BotPositionCloseSyncService;
use App\Services\TradingBots\BotScheduledActionService;
use App\Services\TradingBots\BotSettingsService;
use App\Services\TradingBots\BotSlTpService;
use App\Services\TradingBots\BotSymbolReservationService;
use App\Services\TradingBots\BotWebhookService;
use App\Services\TradingBots\BotWebhookTokenService;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

class Phase13MultiExchangeExecutionTest extends TestCase
{
    use UsesMinimalTradingBotSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootMinimalTradingBotSchema();
    }

    public function test_plan_defaults_and_copier_permission_matrix_are_fail_closed(): void
    {
        $user = $this->createSubscribedUser();
        $plan = $user->subscription->plan;
        $service = app(BotPlanAccessService::class);

        $this->assertFalse($plan->multi_exchange_enabled);
        $this->assertSame(1, $plan->maxExchangeTargetsPerBot());

        $plan->update(['multi_exchange_enabled' => true, 'max_exchanges_per_bot' => 4]);
        $this->assertSame(4, $plan->fresh()->maxExchangeTargetsPerBot());

        $parent = new Bot(['allow_copier_multi_exchange' => false]);
        $this->assertSame(1, $service->maxExchangeTargetsForCopier($user, $parent));

        $parent->allow_copier_multi_exchange = true;
        $this->assertSame(4, $service->maxExchangeTargetsForCopier($user, $parent));

        $plan->update(['multi_exchange_enabled' => false, 'max_exchanges_per_bot' => 4]);
        $this->assertSame(1, $service->maxExchangeTargetsForCopier($user, $parent));
    }

    public function test_backend_rejects_disabled_over_limit_duplicate_and_foreign_target_sets(): void
    {
        $exchange = $this->createExchange();
        $user = $this->createSubscribedUser();
        $other = $this->createSubscribedUser();
        $first = $this->createExchangeApiKey($user, $exchange);
        $second = $this->createExchangeApiKey($user, $exchange, ['name' => 'Second']);
        $foreign = $this->createExchangeApiKey($other, $exchange, ['name' => 'Foreign']);
        $service = app(BotPlanAccessService::class);

        foreach ([collect([$first, $second]), collect([$first, $first]), collect([$first, $foreign])] as $targets) {
            try {
                $service->assertExecutionTargetAccounts($user, $targets);
                $this->fail('Expected execution-target validation to fail.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('exchange_api_key_ids', $exception->errors());
            }
        }

        $user->subscription->plan->update(['multi_exchange_enabled' => true, 'max_exchanges_per_bot' => 2]);
        $third = $this->createExchangeApiKey($user, $exchange, ['name' => 'Third']);

        $this->expectException(ValidationException::class);
        $service->assertExecutionTargetAccounts($user, collect([$first, $second, $third]));
    }

    public function test_backend_rejects_crafted_mixed_market_target_payloads_for_bot_and_copier(): void
    {
        $futures = $this->createExchange(['name' => 'Binance Futures']);
        $spot = $this->createExchange(['name' => 'Binance Spot']);
        $user = $this->createSubscribedUser();
        $user->subscription->plan->update(['multi_exchange_enabled' => true, 'max_exchanges_per_bot' => 2]);
        $futuresAccount = $this->createExchangeApiKey($user, $futures);
        $spotAccount = $this->createExchangeApiKey($user, $spot, ['name' => 'Spot']);
        $payload = [
            'exchange_api_key_ids' => [$futuresAccount->id, $spotAccount->id],
            'execution_target_configs' => [
                $futuresAccount->id => ['investment_type' => 'Fixed', 'investment_value' => 25, 'leverage' => 10],
                $spotAccount->id => ['investment_type' => 'Fixed', 'investment_value' => 25, 'leverage' => 1],
            ],
            'symbol' => 'BTCUSDT',
            'name' => 'Crafted mixed target bot',
            'bot_type' => 'oneway',
            'margin_mode' => Bot::MARGIN_MODE_ISOLATED,
        ];

        try {
            app(BotCreationService::class)->createForUser($user, $payload);
            $this->fail('Expected mixed-market bot creation to fail.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('exchange_api_key_ids', $exception->errors());
        }
        $this->assertSame(0, Bot::query()->where('user_id', $user->id)->count());

        $owner = $this->createSubscribedUser();
        $owner->subscription->plan->update(['allow_bot_sharing' => true]);
        $parent = $this->createBot($owner, $this->createExchangeApiKey($owner, $futures), [
            'allow_copier_multi_exchange' => true,
        ]);
        $share = BotShare::query()->create([
            'parent_bot_id' => $parent->id,
            'owner_user_id' => $owner->id,
            'share_code' => 'mixedmarketcopy',
            'source' => 'manual',
            'status' => 'active',
        ]);

        try {
            app(BotCopyAcceptService::class)->acceptShare($user, $share->share_code, $payload);
            $this->fail('Expected mixed-market copier acceptance to fail.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('exchange_api_key_ids', $exception->errors());
        }
        $this->assertSame(0, Bot::query()->where('user_id', $user->id)->count());
    }

    public function test_target_selectors_expose_structured_market_metadata_and_disable_reasons(): void
    {
        $createView = file_get_contents(resource_path('views/user/bots/create.blade.php'));
        $copyView = file_get_contents(resource_path('views/copy-trade/accept.blade.php'));
        $sourceJs = file_get_contents(base_path('../assets/extra/js/bot-create.js'));

        $this->assertStringContainsString('data-market-type="{{ $marketKind }}"', $createView);
        $this->assertStringContainsString('data-execution-target-reason', $createView);
        $this->assertStringNotContainsString("str_contains(strtolower(\$exchangeName), 'spot')", $createView);
        $this->assertStringContainsString('data-copy-execution-target-reason', $copyView);
        $this->assertStringContainsString('Incompatible market type', $sourceJs);
        $this->assertStringContainsString('Incompatible market type', $copyView);
        $this->assertStringContainsString('refreshExecutionTargetCompatibility', $sourceJs);
        $this->assertStringContainsString('refreshExecutionTargetCompatibility', $copyView);
    }

    public function test_multi_target_review_reads_each_target_configuration_at_render_time(): void
    {
        $createView = file_get_contents(resource_path('views/user/bots/create.blade.php'));
        $sourceJs = file_get_contents(base_path('../assets/extra/js/bot-create.js'));
        $publicJs = file_get_contents(public_path('assets/extra/js/bot-create.js'));

        $this->assertStringContainsString('data-review-targets', $createView);
        $this->assertStringContainsString('data-account-label=', $createView);
        $this->assertStringContainsString('function refreshExecutionTargetReview()', $sourceJs);
        $this->assertStringContainsString('data-target-investment-value', $sourceJs);
        $this->assertStringContainsString("type === 'Compounding'", $sourceJs);
        $this->assertSame($sourceJs, $publicJs);
    }

    public function test_entitled_creation_persists_one_logical_bot_with_multiple_targets(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $user->subscription->plan->update(['multi_exchange_enabled' => true, 'max_exchanges_per_bot' => 2]);
        $first = $this->createExchangeApiKey($user, $exchange);
        $second = $this->createExchangeApiKey($user, $exchange, ['name' => 'Second']);

        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->allows('position')->andReturn(['ok' => true, 'data' => ['positionAmt' => 0]]);
        $adapter->allows('symbolInfo')->andReturn([
            'filters' => [['filterType' => 'MARKET_LOT_SIZE', 'minQty' => '0.001', 'maxQty' => '1000', 'stepSize' => '0.001']],
        ]);
        $manager = Mockery::mock(ExchangeManager::class);
        $manager->allows('forAccount')->andReturn($adapter);
        $this->app->instance(ExchangeManager::class, $manager);

        $bot = app(BotCreationService::class)->createForUser($user, [
            'exchange_api_key_ids' => [$first->id, $second->id],
            'execution_target_configs' => [
                $first->id => ['investment_type' => 'Fixed', 'investment_value' => 100, 'leverage' => 10],
                $second->id => ['investment_type' => 'Fixed', 'investment_value' => 100, 'leverage' => 10],
            ],
            'symbol' => 'BTCUSDT',
            'name' => 'Multi Venue Bot',
            'description' => 'One logical bot',
            'bot_type' => 'oneway',
            'investment_type' => 'Fixed',
            'investment_value' => 100,
            'order_size' => 1000,
            'leverage' => 10,
            'margin_mode' => Bot::MARGIN_MODE_ISOLATED,
        ]);

        $this->assertSame(1, Bot::query()->where('user_id', $user->id)->count());
        $this->assertSame(2, $bot->executionTargets()->count());
        $this->assertSame($first->id, $bot->exchange_api_key_id);
    }

    public function test_forward_migration_backfills_existing_bot_and_position_to_one_target(): void
    {
        $exchange = $this->createExchange();
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account);
        foreach (['bot_histories', 'bot_scale_in_executions', 'bot_order_executions', 'bot_positions'] as $tableName) {
            Schema::drop($tableName);
        }
        Schema::drop('bot_execution_targets');

        Schema::create('bot_positions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bot_id')->constrained('bots')->cascadeOnDelete();
            $table->string('side', 10);
            $table->string('type', 20);
            $table->decimal('price_entry', 24, 8);
            $table->decimal('contracts', 24, 8)->default(0);
            $table->timestamps();
        });
        foreach (['bot_order_executions', 'bot_scale_in_executions', 'bot_histories'] as $tableName) {
            Schema::create($tableName, function (Blueprint $table) {
                $table->id();
                $table->foreignId('bot_id')->constrained('bots')->cascadeOnDelete();
            });
        }
        $positionId = DB::table('bot_positions')->insertGetId([
            'bot_id' => $bot->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 50000,
            'contracts' => 0.01,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Schema::table('bots', fn (Blueprint $table) => $table->dropColumn('allow_copier_multi_exchange'));
        Schema::table('plans', fn (Blueprint $table) => $table->dropColumn(['multi_exchange_enabled', 'max_exchanges_per_bot']));

        $migration = require database_path('migrations/2026_10_02_000001_add_plan_aware_bot_execution_targets.php');
        $migration->up();

        $target = BotExecutionTarget::query()->where('bot_id', $bot->id)->sole();
        $this->assertSame($account->id, $target->exchange_api_key_id);
        $this->assertSame($target->id, DB::table('bot_positions')->where('id', $positionId)->value('bot_execution_target_id'));
        $this->assertFalse((bool) $user->subscription->plan->fresh()->multi_exchange_enabled);
    }

    public function test_plan_downgrade_and_parent_permission_change_preserve_targets_and_positions(): void
    {
        [$bot, $targets] = $this->multiTargetBot();

        foreach ($targets as $target) {
            BotPosition::query()->create([
                'bot_id' => $bot->id,
                'bot_execution_target_id' => $target->id,
                'side' => 'buy',
                'type' => 'long',
                'price_entry' => 50000,
                'contracts' => 0.01,
            ]);
        }

        $bot->user->subscription->plan->update(['multi_exchange_enabled' => false, 'max_exchanges_per_bot' => 1]);
        $bot->update(['allow_copier_multi_exchange' => false]);

        $this->assertSame(2, $bot->executionTargets()->count());
        $this->assertSame(2, $bot->positions()->count());
        $this->assertSame(1, Bot::query()->where('user_id', $bot->user_id)->count());
    }

    public function test_only_parent_owner_can_toggle_permission_and_disabling_does_not_close_or_delete(): void
    {
        $exchange = $this->createExchange();
        $owner = $this->createSubscribedUser();
        $owner->subscription->plan->update(['allow_bot_sharing' => true]);
        $account = $this->createExchangeApiKey($owner, $exchange);
        $parent = $this->createBot($owner, $account);
        $position = BotPosition::query()->create([
            'bot_id' => $parent->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 50000,
            'contracts' => 0.01,
        ]);

        $this->actingAs($owner)
            ->patchJson(route('user.bots.shares.settings.update', $parent), ['allow_copier_multi_exchange' => true])
            ->assertOk();
        $this->assertTrue($parent->fresh()->allow_copier_multi_exchange);

        $this->patchJson(route('user.bots.shares.settings.update', $parent), ['allow_copier_multi_exchange' => false])->assertOk();
        $this->assertFalse($parent->fresh()->allow_copier_multi_exchange);
        $this->assertDatabaseHas('bot_positions', ['id' => $position->id, 'price_exit' => null]);
        $this->assertDatabaseCount('bot_shares', 0);

        $other = $this->createSubscribedUser();
        $this->actingAs($other)
            ->patchJson(route('user.bots.shares.settings.update', $parent), ['allow_copier_multi_exchange' => true])
            ->assertNotFound();
        $this->assertFalse($parent->fresh()->allow_copier_multi_exchange);
    }

    public static function copierCoinPreferenceCases(): array
    {
        return [
            'default copy coin' => [[], ['BTCUSDT']],
            'explicit preferred coin' => [['symbol_filter' => ['ethusdt']], ['ETHUSDT']],
            'explicitly follow all' => [['symbol_filter' => []], null],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('copierCoinPreferenceCases')]
    public function test_copier_acceptance_requires_parent_permission_and_uses_copier_plan_maximum(array $preferences, ?array $expectedCoins): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $owner = $this->createSubscribedUser();
        $owner->subscription->plan->update(['allow_bot_sharing' => true]);
        $ownerAccount = $this->createExchangeApiKey($owner, $exchange);
        $parent = $this->createBot($owner, $ownerAccount, [
            'allow_copier_multi_exchange' => false,
            'margin_mode' => Bot::MARGIN_MODE_ISOLATED,
            'trade_symbol_allowlist' => ['BTCUSDT', 'ETHUSDT'],
        ]);
        $share = BotShare::query()->create([
            'parent_bot_id' => $parent->id,
            'owner_user_id' => $owner->id,
            'share_code' => 'phase13copy',
            'source' => 'manual',
            'status' => 'active',
        ]);
        $copier = $this->createSubscribedUser();
        $copier->subscription->plan->update(['multi_exchange_enabled' => true, 'max_exchanges_per_bot' => 2]);
        $first = $this->createExchangeApiKey($copier, $exchange, ['name' => 'Copier One']);
        $second = $this->createExchangeApiKey($copier, $exchange, ['name' => 'Copier Two']);
        $payload = [
            'exchange_api_key_ids' => [$first->id, $second->id],
            'execution_target_configs' => [
                $first->id => ['investment_type' => 'Fixed', 'investment_value' => 100, 'leverage' => 5],
                $second->id => ['investment_type' => 'Fixed', 'investment_value' => 100, 'leverage' => 5],
            ],
            'investment_value' => 100,
            'leverage' => 5,
            'investment_type' => 'Fixed',
        ] + $preferences;

        try {
            app(BotCopyAcceptService::class)->acceptShare($copier, $share->share_code, $payload);
            $this->fail('Expected parent permission to cap the copier at one target.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('exchange_api_key_ids', $exception->errors());
        }

        $parent->update(['allow_copier_multi_exchange' => true]);
        $child = app(BotCopyAcceptService::class)->acceptShare($copier, $share->share_code, $payload);

        $this->assertTrue($child->is_child_bot);
        $this->assertSame($expectedCoins, BotCopier::query()->where('child_bot_id', $child->id)->firstOrFail()->symbol_filter);
        $this->assertSame(2, $child->executionTargets()->count());
        $this->assertSame(1, Bot::query()->where('user_id', $copier->id)->count());
    }

    public function test_one_logical_open_fans_out_once_per_target_and_retry_is_idempotent(): void
    {
        [$bot, $targets] = $this->multiTargetBot();
        $event = $this->webhookEvent($bot, 'phase13-open');
        $orders = 0;
        $adapters = [];
        $openedAt = [
            $targets->first()->id => '2026-10-07 08:00:00',
            $targets->last()->id => '2026-10-07 08:01:00',
        ];

        foreach ($targets as $target) {
            $adapters[$target->exchange_api_key_id] = $this->openAdapter(function (array $order) use (&$orders, $openedAt, $target): array {
                $orders++;
                Carbon::setTestNow($openedAt[$target->id]);

                return [
                    'ok' => true,
                    'data' => [
                        'status' => 'FILLED',
                        'executedQty' => '0.02',
                        'avgPrice' => '50000',
                        'orderId' => 'phase13-' . $orders,
                        'clientOrderId' => $order['client_order_id'],
                    ],
                ];
            });
        }

        $copy = Mockery::mock(BotCopyTradeExecutionService::class);
        $copy->shouldReceive('propagateToChildren')->once()->with(Mockery::type(Bot::class), 'open', Mockery::type('array'));
        $service = $this->executionService($adapters, $copy);
        $payload = $this->eventPayload($event);

        try {
            $first = $service->execute($bot, $payload);
            $second = $service->execute($bot->fresh(), $this->eventPayload($event));
        } finally {
            Carbon::setTestNow();
        }

        $this->assertSame('success', $first['status']);
        $this->assertSame('success', $second['status']);
        $this->assertSame(2, $orders);
        $this->assertSame(2, BotOrderExecution::query()->count());
        $this->assertSame(2, BotPosition::query()->count());
        $this->assertEqualsCanonicalizing($targets->pluck('id')->all(), BotPosition::query()->pluck('bot_execution_target_id')->all());
        $this->assertSame(2, BotOrderExecution::query()->distinct()->count('execution_key'));
        $this->assertSame($openedAt[$targets->first()->id], $targets->first()->fresh()->bot_opened->format('Y-m-d H:i:s'));
        $this->assertSame($openedAt[$targets->last()->id], $targets->last()->fresh()->bot_opened->format('Y-m-d H:i:s'));
        $this->assertSame($openedAt[$targets->first()->id], $bot->fresh()->bot_opened->format('Y-m-d H:i:s'));
        $this->assertSame(2, (int) $bot->fresh()->total_trades);
    }

    public function test_successful_entry_limit_counts_a_multi_exchange_signal_once_for_the_selected_bot(): void
    {
        [$bot, $targets] = $this->multiTargetBot();
        $other = $this->createBot($bot->user, $bot->exchangeApiKey, ['symbol' => 'ETHUSDT']);
        $url = route('user.bots.entry-execution-limit.update', $bot);
        $this->actingAs($this->createSubscribedUser())->patch($url, ['entry_execution_limit' => 1])->assertNotFound();
        $this->actingAs($bot->user)->patchJson($url, ['entry_execution_limit' => 0])->assertUnprocessable();
        $this->patch($url, ['entry_execution_limit' => 1])
            ->assertRedirect(route('user.bots.show', $bot) . '#bot-entry-execution-limit');

        $adapters = $targets->mapWithKeys(fn ($target) => [
            $target->exchange_api_key_id => $this->openAdapter(fn () => [
                'ok' => true, 'data' => [
                    'status' => 'FILLED', 'executedQty' => '0.02', 'avgPrice' => '50000',
                    'orderId' => 'limited-' . $target->id,
                ],
            ]),
        ])->all();
        $this->app->instance(BotOrderExecutionService::class, $this->executionService($adapters));
        $openUrl = route('user.bots.open-position', $bot);
        $request = ['position_type' => 'long', 'open_request_id' => '33333333-3333-4333-8333-333333333333'];
        $this->postJson($openUrl, $request)->assertOk()->assertJsonPath('status', 'success');
        $this->postJson($openUrl, $request)->assertOk()->assertJsonPath('status', 'success');
        $this->postJson($openUrl, array_replace($request, [
            'open_request_id' => '44444444-4444-4444-8444-444444444444',
        ]))->assertOk()->assertJsonPath('status', 'ignored')->assertSee(Bot::ENTRY_LIMIT_MESSAGE);

        $this->assertSame(2, $bot->positions()->count());
        $this->assertSame(1, BotOrderExecution::query()->where('bot_id', $bot->id)->distinct()->count('entry_batch_key'));
        $this->assertSame(['completed' => 1, 'occupied' => 1], $bot->fresh()->entryExecutionUsage());
        $this->assertNull($other->fresh()->entryExecutionLimitRestriction());

        $this->patch($url, ['entry_execution_limit' => null])->assertRedirect();
        $this->assertNull($bot->fresh()->entryExecutionLimitRestriction());
        $this->patch($url, ['entry_execution_limit' => 1])->assertRedirect();
        $this->assertSame(Bot::ENTRY_LIMIT_MESSAGE, $bot->fresh()->entryExecutionLimitRestriction());
    }

    public function test_execution_end_date_is_inclusive_in_the_saved_timezone_and_scoped_to_the_selected_bot(): void
    {
        [$bot] = $this->multiTargetBot();
        $user = $bot->user->forceFill(['timezone' => 'Asia/Manila']);
        $user->save();
        $otherAccount = $this->createExchangeApiKey($user, $bot->exchangeApiKey->exchange, ['name' => 'Other bot account']);
        $otherBot = $this->createBot($user, $otherAccount);
        $url = route('user.bots.execution-end-date.update', $bot);
        $this->travelTo(Carbon::parse('2026-11-06 15:59:59', 'UTC'));

        $this->actingAs($this->createSubscribedUser())->patch($url, ['execution_end_date' => '2026-11-06'])->assertNotFound();
        $this->actingAs($user)->patchJson($url, ['execution_end_date' => '2026-11-31'])->assertUnprocessable();
        $this->patch($url, ['execution_end_date' => '2026-11-06'])
            ->assertRedirect(route('user.bots.show', $bot) . '#bot-execution-end-date');

        $bot->refresh();
        $this->assertSame('Asia/Manila', $bot->execution_end_timezone);
        $this->assertNull($bot->executionCutoffRestriction());
        try {
            app(BotScheduledActionService::class)->scheduleForBot($bot, $user, [
                'action' => 'open', 'position_type' => 'long', 'trigger_type' => 'datetime',
                'scheduled_for' => '2026-11-07T00:00', 'scheduled_timezone' => 'Asia/Manila',
            ]);
            $this->fail('An entry scheduled for the cutoff should be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('scheduled_for', $exception->errors());
        }

        $this->travelTo(Carbon::parse('2026-11-06 16:00:00', 'UTC'));
        $orders = $this->executionService([
            $otherAccount->id => $this->openAdapter(fn () => [
                'ok' => true, 'data' => ['status' => 'FILLED', 'executedQty' => '0.02', 'avgPrice' => '50000'],
            ]),
        ]);
        $this->app->instance(BotOrderExecutionService::class, $orders);
        $this->postJson(route('user.bots.open-position', $bot), [
            'position_type' => 'long', 'open_request_id' => '33333333-3333-4333-8333-333333333333',
        ])->assertOk()->assertJsonPath('status', 'ignored')->assertSee('execution end date has passed');
        $event = $this->webhookEvent($bot, 'expired-entry');
        $this->assertSame('ignored', $orders->execute($bot, $this->eventPayload($event))['status']);
        $this->assertSame('ignored', $orders->executeScheduledOpen($bot, 'long')['status']);
        $this->assertSame('success', $orders->executeManualOpen($otherBot, 'long')['status']);
        $this->assertSame([$otherBot->id], BotPosition::query()->pluck('bot_id')->all());

        $this->patch($url, ['execution_end_date' => null])->assertRedirect();
        $bot->refresh();
        $this->assertNull($bot->execution_end_date);
        $this->assertNull($bot->execution_end_timezone);
        $this->assertNull($bot->executionCutoffRestriction());
    }

    public function test_entry_direction_blocks_manual_webhook_and_scheduled_entries_on_all_accounts(): void
    {
        [$bot, $targets] = $this->multiTargetBot();
        $this->assertSame('both', $bot->fresh()->entry_direction);
        $url = route('user.bots.entry-direction.update', $bot);
        $this->actingAs($this->createSubscribedUser())->patch($url, ['entry_direction' => 'short'])->assertNotFound();
        $this->actingAs($bot->user)->patchJson($url, ['entry_direction' => 'invalid'])->assertUnprocessable();
        $this->patch($url, ['entry_direction' => 'short'])
            ->assertRedirect(route('user.bots.show', $bot) . '#bot-entry-direction');
        $bot->refresh();
        $this->assertSame('short', $bot->entry_direction);

        $adapters = $targets->mapWithKeys(fn ($target) => [
            $target->exchange_api_key_id => $this->openAdapter(function (array $order) use ($target) {
                $this->assertSame('SELL', strtoupper($order['side']));

                return ['ok' => true, 'data' => [
                    'status' => 'FILLED', 'executedQty' => '0.02', 'avgPrice' => '50000',
                    'orderId' => 'short-' . $target->id,
                ]];
            }),
        ])->all();
        $orders = $this->executionService($adapters);
        $this->app->instance(BotOrderExecutionService::class, $orders);
        $openUrl = route('user.bots.open-position', $bot);
        $this->postJson($openUrl, [
            'position_type' => 'long', 'open_request_id' => '33333333-3333-4333-8333-333333333333',
        ])->assertOk()->assertJsonPath('status', 'ignored')->assertSee('Short only');

        $event = $this->webhookEvent($bot, 'blocked-long');
        $this->assertSame('ignored', $orders->execute($bot, $this->eventPayload($event))['status']);
        $this->assertSame('ignored', $orders->executeScheduledOpen($bot, 'long')['status']);
        try {
            app(BotScheduledActionService::class)->scheduleForBot($bot, $bot->user, [
                'action' => 'open', 'position_type' => 'long', 'trigger_type' => 'datetime',
            ]);
            $this->fail('An opposite-direction schedule should be rejected.');
        } catch (ValidationException $e) {
            $this->assertSame(['This bot is set to Short only.'], $e->errors()['position_type']);
        }
        $this->assertDatabaseCount('bot_positions', 0);

        $this->postJson($openUrl, [
            'position_type' => 'short', 'open_request_id' => '44444444-4444-4444-8444-444444444444',
        ])->assertOk()->assertJsonPath('status', 'success');
        $this->assertSame(['short', 'short'], $bot->positions()->pluck('type')->all());

        $this->patch($url, ['entry_direction' => 'long'])->assertRedirect();
        $scaleIn = $orders->executeManualScaleIn($bot->fresh(), 'manual-scale-restricted', 10.0);
        $this->assertSame('ignored', $scaleIn['status']);
        $this->assertStringContainsString('Long only', $scaleIn['message']);
    }

    public function test_parent_can_turn_off_one_account_and_still_send_copies_from_remaining_accounts(): void
    {
        Queue::fake();
        [$bot, $targets] = $this->multiTargetBot();
        [$primary, $remaining] = $targets->all();
        [$child, $childTargets] = $this->multiTargetBot();
        $child->update(['parent_bot_id' => $bot->id, 'is_child_bot' => true]);
        $share = BotShare::query()->create([
            'parent_bot_id' => $bot->id,
            'owner_user_id' => $bot->user_id,
            'share_code' => 'target-toggle',
            'status' => 'active',
        ]);
        $copier = BotCopier::query()->create([
            'share_id' => $share->id,
            'parent_bot_id' => $bot->id,
            'child_bot_id' => $child->id,
            'copier_user_id' => $child->user_id,
            'status' => 'active',
        ]);
        $service = $this->executionService([
            $remaining->exchange_api_key_id => $this->openAdapter(fn () => [
                'ok' => true,
                'data' => ['status' => 'FILLED', 'executedQty' => '0.02', 'avgPrice' => '50000', 'orderId' => 'remaining-target'],
            ]),
        ]);
        $this->app->instance(BotOrderExecutionService::class, $service);
        $staleContext = $bot->forExecutionTarget($primary);
        $remainingContext = $bot->forExecutionTarget($remaining);
        $lockKey = BotExecutionTargetService::executionLockKey($remainingContext);
        $url = route('user.bots.execution-targets.update', [$bot, $primary]);

        $this->actingAs($bot->user)->patch($url, ['enabled' => '0'])
            ->assertRedirect(route('user.bots.show', $bot) . '#bot-overview-panel-target-' . $primary->id);
        $this->assertFalse($primary->fresh()->enabled);
        $this->assertTrue($bot->fresh()->isActive());
        $this->assertSame($lockKey, BotExecutionTargetService::executionLockKey($remainingContext));
        $this->assertSame('active', $copier->fresh()->status);
        $this->assertSame(2, $child->enabledExecutionTargets()->count());
        Queue::assertNotPushed(PropagateParentAction::class);
        $overview = $this->view('user.bots.partials.target-overview', [
            'bot' => $bot,
            'overview' => app(BotDetailTargetOverviewService::class)->forBot($bot),
        ])->assertSee($url)->assertSeeText('Execution off')->assertSeeText('Turn on');
        $markup = new \DOMDocument();
        $markup->loadHTML((string) $overview, LIBXML_NOERROR | LIBXML_NOWARNING);
        $this->assertStringContainsString('Execution off', $markup->getElementById('bot-overview-tab-target-' . $primary->id)->textContent);
        $this->assertStringNotContainsString('Execution off', $markup->getElementById('bot-overview-tab-target-' . $remaining->id)->textContent);
        $this->assertSame('submit', $markup->getElementById('botExchangeExecutionForm-' . $primary->id)->getElementsByTagName('button')->item(0)->getAttribute('type'));
        $turnOff = $markup->getElementById('botExchangeExecutionForm-' . $remaining->id)->getElementsByTagName('button')->item(0);
        $this->assertSame('button', $turnOff->getAttribute('type'));
        $this->assertSame('#botExchangeExecutionOffModal-' . $remaining->id, $turnOff->getAttribute('data-bs-target'));

        $staleResult = $service->executeManualOpen($staleContext, 'long');
        $this->assertSame('This execution account is turned off.', $staleResult['message']);
        $this->postJson(route('user.bots.open-position', $bot), [
            'position_type' => 'long',
            'open_request_id' => '33333333-3333-4333-8333-333333333333',
        ])->assertOk()->assertJsonPath('status', 'success');

        $this->assertSame([$remaining->id], BotPosition::query()->pluck('bot_execution_target_id')->all());
        Queue::assertPushed(PropagateParentAction::class, 1);
        Queue::assertPushed(PropagateParentAction::class, fn ($job) => $job->parentBotId === $bot->id && $job->action === 'open');
        $this->patch(route('user.bots.execution-targets.update', [$bot, $childTargets->first()]), ['enabled' => '0'])
            ->assertNotFound();
    }

    public function test_queued_open_does_not_fall_back_to_the_original_account_when_all_targets_are_off(): void
    {
        [$bot, $targets] = $this->multiTargetBot();
        $event = $this->webhookEvent($bot, 'all-execution-targets-off');
        $bot->executionTargets()->update(['enabled' => false]);
        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->shouldNotReceive('position', 'placeMarketOrder');
        $this->app->instance(BotOrderExecutionService::class, $this->executionService([
            $targets->first()->exchange_api_key_id => $adapter,
        ]));

        $this->assertSame('processed', app(BotWebhookService::class)->processQueuedEvent($event->id));
        $this->assertSame(BotWebhookEvent::STATUS_IGNORED, $event->fresh()->status);
        $this->assertSame(0, BotOrderExecution::query()->count());
    }

    public function test_open_rechecks_target_after_order_sizing_before_submitting(): void
    {
        [$bot, $targets] = $this->multiTargetBot();
        $target = $targets->first();
        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->shouldReceive('position')->once()->andReturn(['ok' => true, 'data' => ['positionAmt' => 0]]);
        $adapter->shouldReceive('changeLeverage')->once()->andReturn(['ok' => true]);
        $adapter->shouldReceive('latestPrice')->once()->andReturn('50000');
        $adapter->shouldReceive('symbolInfo')->once()->andReturnUsing(function () use ($target): array {
            $target->update(['enabled' => false]);

            return ['filters' => [['filterType' => 'MARKET_LOT_SIZE', 'minQty' => '0.001', 'maxQty' => '1000', 'stepSize' => '0.001']]];
        });
        $adapter->shouldNotReceive('placeMarketOrder');
        $service = $this->executionService([$target->exchange_api_key_id => $adapter]);
        $event = $this->webhookEvent($bot, 'target-turned-off-during-order-sizing');

        $result = $service->execute($bot->forExecutionTarget($target), $this->eventPayload($event));

        $this->assertSame('This execution account is turned off.', $result['message']);
        $this->assertNull(BotOrderExecution::query()->sole()->submitted_at);
        $this->assertFalse($target->fresh()->enabled);
    }

    public function test_execution_toggle_blocks_an_open_position_contention_and_the_last_enabled_account(): void
    {
        [$bot, $targets] = $this->multiTargetBot();
        [$primary, $secondary] = $targets->all();
        $position = $bot->positions()->create([
            'bot_execution_target_id' => $secondary->id, 'side' => 'buy', 'type' => 'long', 'price_entry' => 50000,
        ]);
        $url = route('user.bots.execution-targets.update', [$bot, $secondary]);
        $this->actingAs($bot->user)->patch($url, ['enabled' => '0'])
            ->assertSessionHas('toastr', fn ($toasts) => end($toasts)['type'] === 'error');
        $this->assertTrue($secondary->fresh()->enabled);
        $this->assertDatabaseMissing('bot_histories', ['name' => 'exchange_execution_turned_off']);
        $position->update(['price_exit' => 51000]);

        $lock = Cache::lock(BotExecutionTargetService::executionLockKey($bot->forExecutionTarget($secondary)), 60);
        $this->assertTrue($lock->get());
        try {
            $this->patch($url, ['enabled' => '0'])->assertSessionHas('toastr', fn ($toasts) => end($toasts)['type'] === 'error');
            $this->assertTrue($secondary->fresh()->enabled);
        } finally {
            $lock->release();
        }

        $schedule = $bot->scheduledActions()->create(['action' => 'open', 'trigger_type' => 'datetime']);
        $this->patch($url, ['enabled' => '0'])->assertSessionHas('toastr', fn ($toasts) => end($toasts)['type'] === 'error');
        $this->assertTrue($secondary->fresh()->enabled);
        $schedule->update(['status' => 'cancelled']);

        $this->patch($url, ['enabled' => '0'])->assertSessionHas('toastr', fn ($toasts) => end($toasts)['type'] === 'success');
        $this->assertFalse($secondary->fresh()->enabled);
        $this->patch($url, ['enabled' => '0'])->assertRedirect();
        $this->patch(route('user.bots.execution-targets.update', [$bot, $primary]), ['enabled' => '0'])
            ->assertSessionHas('toastr', fn ($toasts) => end($toasts)['type'] === 'error');
        $this->assertTrue($primary->fresh()->enabled);

        $signal = $this->webhookEvent($bot, 'reenable-in-flight');
        $this->patch($url, ['enabled' => '1'])->assertSessionHas('toastr', fn ($toasts) => end($toasts)['type'] === 'error');
        $this->assertFalse($secondary->fresh()->enabled);
        $signal->update(['status' => BotWebhookEvent::STATUS_SUCCESS]);

        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->shouldReceive('position')->twice()->andReturn(
            ['ok' => true, 'raw' => ['ok' => true, 'data' => [
                ['symbol' => 'BTCUSDT', 'positionSide' => 'LONG', 'positionAmt' => '0'],
                ['symbol' => 'BTCUSDT', 'positionSide' => 'SHORT', 'positionAmt' => '-0.02'],
            ]]],
            ['ok' => true, 'raw' => ['ok' => true, 'data' => []]],
        );
        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldReceive('forAccount')->twice()->andReturn($adapter);
        $this->app->instance(ExchangeManager::class, $manager);
        $this->patch($url, ['enabled' => '1'])->assertSessionHas('toastr', fn ($toasts) => end($toasts)['type'] === 'error');
        $this->assertFalse($secondary->fresh()->enabled);
        $this->patch($url, ['enabled' => '1'])->assertSessionHas('toastr', fn ($toasts) => end($toasts)['type'] === 'success');
        $this->assertTrue($secondary->fresh()->enabled);

        $logs = app(BotActivityLogService::class);
        $recent = $logs->recentForBot($bot);
        $history = $logs->paginateForBot($bot, 'status')->getCollection();
        $this->assertSame($history->modelKeys(), $recent->modelKeys());
        $this->assertSame(['exchange_execution_turned_on', 'exchange_execution_turned_off'], $history->pluck('name')->all());
        $this->assertSame([$secondary->id, $secondary->id], $history->pluck('executionTarget.id')->all());
        $this->assertSame('Account 2', $history->first()->executionTarget->exchangeApiKey->name);
        app(BotActivityDetailService::class)->hydrate($history);
        $this->assertSame(['On', 'Off'], $history->pluck('result_context.label')->all());
    }

    public function test_execution_toggle_requires_all_bybit_position_pages_to_be_flat(): void
    {
        [$bot, $targets] = $this->multiTargetBot();
        $target = $targets->last();
        $exchange = $this->createExchange(['name' => 'Bybit Futures', 'driver' => 'bybit_futures', 'vendor' => 'bybit', 'market_type' => 'futures']);
        $this->createSymbol($exchange, $bot->symbol);
        $target->exchangeApiKey->update(['exchange_id' => $exchange->id]);
        $target->update(['enabled' => false]);

        $page = fn (int $index, string $side, string $size, string $cursor) => [
            'ok' => true, 'data' => ['retCode' => 0, 'result' => [
                'category' => 'linear', 'nextPageCursor' => $cursor,
                'list' => [['symbol' => $bot->symbol, 'positionIdx' => $index, 'side' => $side, 'size' => $size]],
            ]],
        ];
        $adapter = Mockery::mock(BybitFuturesAdapter::class)->makePartial()->shouldAllowMockingProtectedMethods();
        $params = ['category' => 'linear', 'symbol' => $bot->symbol];
        $adapter->shouldReceive('signedRequest')->withArgs(fn ($account, $method, $path, $query) =>
            $account->is($target->exchangeApiKey) && $method === 'GET' && $path === '/v5/position/list' && $query === $params
        )->times(3)->andReturn($page(1, '', '0', 'next'));
        $adapter->shouldReceive('signedRequest')->withArgs(fn ($account, $method, $path, $query) =>
            $account->is($target->exchangeApiKey) && $method === 'GET' && $path === '/v5/position/list' && $query === $params + ['cursor' => 'next']
        )->times(3)->andReturn(['ok' => false], $page(2, 'Sell', '0.02', ''), $page(2, '', '0', ''));
        $this->app->instance(BybitFuturesAdapter::class, $adapter);

        $url = route('user.bots.execution-targets.update', [$bot, $target]);
        $this->actingAs($bot->user)->patch($url, ['enabled' => '1'])
            ->assertSessionHas('toastr', fn ($toasts) => end($toasts)['type'] === 'error');
        $this->assertFalse($target->fresh()->enabled);
        $this->patch($url, ['enabled' => '1'])
            ->assertSessionHas('toastr', fn ($toasts) => str_contains(end($toasts)['message'], 'exchange-side position is open'));
        $this->assertFalse($target->fresh()->enabled);
        $this->patch($url, ['enabled' => '1'])
            ->assertSessionHas('toastr', fn ($toasts) => end($toasts)['type'] === 'success');
        $this->assertTrue($target->fresh()->enabled);
    }

    public function test_execution_toggle_settles_a_confirmed_kucoin_balance_rejection_without_a_position(): void
    {
        [$bot, $targets] = $this->multiTargetBot();
        [$primary, $secondary] = $targets->all();
        $exchange = $this->createExchange(['name' => 'KuCoin Futures', 'driver' => 'kucoin_futures', 'market_type' => 'futures']);
        $secondary->exchangeApiKey->update(['exchange_id' => $exchange->id]);
        $adapter = Mockery::mock(KucoinFuturesAdapter::class)->makePartial();
        $adapter->shouldNotReceive('position', 'placeMarketOrder', 'queryOrder');
        $manager = Mockery::mock(ExchangeManager::class);
        $manager->allows('forAccount')->andReturn($adapter);
        $this->app->instance(ExchangeManager::class, $manager);

        $response = ['submission' => [
            'ok' => false, 'status' => 'failed', 'http_status' => 200,
            'request' => ['clientOid' => 'kucoin-open-1'],
            'data' => ['code' => '300018', 'msg' => 'Repeated clientOid.'],
        ]];
        $execution = BotOrderExecution::query()->create([
            'bot_id' => $bot->id, 'bot_execution_target_id' => $secondary->id,
            'execution_key' => 'kucoin-rejected-open', 'client_order_id' => 'kucoin-open-1',
            'source' => BotPosition::CLOSE_SOURCE_BOT_SIGNAL, 'position_type' => 'long', 'side' => 'BUY',
            'status' => BotOrderExecution::STATUS_UNKNOWN, 'requested_quantity' => 0.02,
            'request_payload' => ['reduce_only' => false], 'response_payload' => $response,
        ]);

        $url = route('user.bots.execution-targets.update', [$bot, $secondary]);
        $this->actingAs($bot->user)->patch($url, ['enabled' => '0'])
            ->assertSessionHas('toastr', fn ($toasts) => str_contains(end($toasts)['message'], 'order awaiting confirmation'));
        $this->assertTrue($secondary->fresh()->enabled);
        $this->assertSame(BotOrderExecution::STATUS_UNKNOWN, $execution->fresh()->status);

        $response['submission']['data'] = ['code' => '300003', 'msg' => 'Insufficient balance.'];
        $execution->update(['response_payload' => $response]);
        $this->patch($url, ['enabled' => '0'])
            ->assertSessionHas('toastr', fn ($toasts) => end($toasts)['type'] === 'success');
        $this->assertSame(BotOrderExecution::STATUS_FAILED, $execution->fresh()->status);
        $this->assertFalse($secondary->fresh()->enabled);
        $this->assertTrue($primary->fresh()->enabled);
        $this->assertFalse($bot->positions()->exists());
    }

    #[DataProvider('manualOpenRejectionOutcomes')]
    public function test_manual_open_flashes_the_failed_account_reason_when_another_account_opens(
        int $httpStatus,
        ?array $lookup,
        string $status,
        string $reasonPrefix,
        string $submissionStatus = 'failed'
    ): void {
        $this->withoutExceptionHandling();
        [$bot, $targets] = $this->multiTargetBot();
        [$openedTarget, $failedTarget] = $targets->all();
        $rejectingAdapter = $this->openAdapter(fn (array $order) => [
            'ok' => false,
            'status' => $submissionStatus,
            'http_status' => $httpStatus,
            'message' => "Insufficient balance.\n<exchange> api_key=private-value",
        ]);
        if ($lookup !== null) {
            $rejectingAdapter->shouldReceive('queryOrder')
                ->times($status === 'pending' ? 2 : 1)
                ->andReturn($lookup);
        }
        $service = $this->executionService([
            $openedTarget->exchange_api_key_id => $this->openAdapter(fn (array $order) => [
                'ok' => true,
                'data' => ['status' => 'FILLED', 'executedQty' => '0.02', 'avgPrice' => '50000', 'orderId' => 'manual-open-ok'],
            ]),
            $failedTarget->exchange_api_key_id => $rejectingAdapter,
        ]);
        $this->app->instance(BotOrderExecutionService::class, $service);

        $detailsUrl = route('user.bots.show', $bot);
        $openUrl = route('user.bots.open-position', $bot);
        $request = ['position_type' => 'long', 'open_request_id' => '33333333-3333-4333-8333-333333333333'];
        $message = 'Position confirmed open on 1 of 2 exchange accounts. '
            . 'Binance (Account 2): ' . $reasonPrefix
            . 'Insufficient balance. &lt;exchange&gt; api_key=[redacted]';

        $this->actingAs($bot->user)->from($detailsUrl)->post($openUrl, $request)
            ->assertRedirect($detailsUrl)
            ->assertSessionHas('toastr', [['type' => 'error', 'title' => null, 'message' => $message]]);

        $this->postJson($openUrl, $request)
            ->assertOk()
            ->assertExactJson(['status' => $status, 'message' => $message]);

        $this->assertSame([$openedTarget->id], BotPosition::query()->pluck('bot_execution_target_id')->all());
    }

    public static function manualOpenRejectionOutcomes(): array
    {
        return [
            'HTTP rejection' => [400, null, 'partial', 'OPEN order rejected by the exchange: '],
            'explicit rejection in HTTP success response' => [200, null, 'partial', 'OPEN order rejected by the exchange: ', 'rejected'],
            'exchange confirms rejection' => [
                200, ['ok' => true, 'data' => ['status' => 'REJECTED']], 'partial',
                'OPEN order was rejected by the exchange. Exchange response: ',
            ],
            'awaiting confirmation' => [
                200, ['ok' => false, 'status' => 'unknown'], 'pending',
                'OPEN order outcome remains unresolved. No replacement order will be submitted. Exchange response: ',
            ],
        ];
    }

    #[DataProvider('unverifiableOpenPositionChecks')]
    public function test_manual_open_reports_an_unverifiable_position_check_per_target(bool $recheck): void
    {
        $this->withoutExceptionHandling();
        [$bot, $targets] = $this->multiTargetBot();
        [$failedTarget, $openedTarget] = $targets->all();
        if ($recheck) {
            $existingPosition = BotPosition::query()->create([
                'bot_id' => $bot->id,
                'bot_execution_target_id' => $failedTarget->id,
                'side' => 'buy',
                'type' => 'long',
                'price_entry' => 50000,
                'contracts' => 0.02,
            ]);
        }

        $adapter = Mockery::mock(ExchangeAdapter::class);
        $invalid = ['ok' => true, 'data' => ['normalized_position' => ['quantity' => null]]];
        if ($recheck) {
            $adapter->shouldReceive('position')->twice()->andReturn(['ok' => true, 'data' => ['positionAmt' => 0]], $invalid);
        } else {
            $adapter->shouldReceive('position')->once()->andReturn($invalid);
        }
        $adapter->shouldNotReceive('changeLeverage', 'placeMarketOrder');
        $this->app->instance(BotOrderExecutionService::class, $this->executionService([
            $failedTarget->exchange_api_key_id => $adapter,
            $openedTarget->exchange_api_key_id => $this->openAdapter(fn (array $order) => [
                'ok' => true,
                'data' => ['status' => 'FILLED', 'executedQty' => '0.02', 'avgPrice' => '50000', 'orderId' => 'manual-open-valid-target'],
            ]),
        ]));

        $this->actingAs($bot->user)->postJson(route('user.bots.open-position', $bot), [
            'position_type' => 'long',
            'open_request_id' => '33333333-3333-4333-8333-333333333333',
        ])->assertOk()->assertJsonPath('status', 'partial')->assertSee('The exchange did not return a verifiable position quantity.');

        $this->assertSame([$openedTarget->id], BotOrderExecution::query()->pluck('bot_execution_target_id')->all());
        $this->assertDatabaseHas('bot_histories', ['bot_execution_target_id' => $failedTarget->id, 'name' => 'open_failed']);
        if ($recheck) {
            $this->assertNull($existingPosition->fresh()->close_source);
        }
    }

    public static function unverifiableOpenPositionChecks(): array
    {
        return ['initial read' => [false], 'flat recheck' => [true]];
    }

    public function test_partial_target_failure_keeps_successful_target_committed(): void
    {
        [$bot, $targets] = $this->multiTargetBot();
        $event = $this->webhookEvent($bot, 'phase13-partial');
        $firstTarget = $targets->first();
        $adapters = [];

        foreach ($targets as $target) {
            $adapters[$target->exchange_api_key_id] = $this->openAdapter(
                fn (array $order): array => $target->is($firstTarget)
                    ? ['ok' => true, 'data' => ['status' => 'FILLED', 'executedQty' => '0.02', 'avgPrice' => '50000', 'orderId' => 'phase13-ok', 'clientOrderId' => $order['client_order_id']]]
                    : ['ok' => false, 'status' => 'failed', 'message' => 'Simulated target rejection']
            );

            if (!$target->is($firstTarget)) {
                $adapters[$target->exchange_api_key_id]
                    ->allows('queryOrder')
                    ->andReturn(['ok' => false, 'status' => 'unknown', 'message' => 'Simulated target remains unresolved']);
            }
        }

        $service = $this->executionService($adapters);
        $result = $service->execute($bot, $this->eventPayload($event));
        $retry = $service->execute($bot->fresh(), $this->eventPayload($event));

        $this->assertSame('pending', $result['status']);
        $this->assertSame('pending', $retry['status']);
        $this->assertSame(1, BotPosition::query()->count());
        $this->assertSame($firstTarget->id, BotPosition::query()->value('bot_execution_target_id'));
        $this->assertSame(1, BotOrderExecution::query()->where('status', BotOrderExecution::STATUS_COMPLETED)->count());
        $this->assertSame(1, BotOrderExecution::query()->where('status', BotOrderExecution::STATUS_UNKNOWN)->count());
    }

    public function test_only_target_with_a_disabled_symbol_is_blocked(): void
    {
        [$bot, $targets] = $this->multiTargetBot();
        $blocked = $targets->last();
        $exchange = $this->createExchange(['name' => 'Bybit Futures', 'driver' => 'bybit_futures', 'market_type' => 'futures']);
        $this->createSymbol($exchange, $bot->symbol, false);
        $blocked->exchangeApiKey->update(['exchange_id' => $exchange->id, 'allowed_symbols' => $bot->symbol]);
        $adapter = $this->openAdapter(fn (array $order) => ['ok' => true, 'data' => [
            'status' => 'FILLED', 'executedQty' => '0.02', 'avgPrice' => '50000',
            'orderId' => 'enabled-catalog-target', 'clientOrderId' => $order['client_order_id'],
        ]]);
        $service = $this->executionService([$targets->first()->exchange_api_key_id => $adapter]);
        $event = $this->webhookEvent($bot, 'phase13-disabled-target');

        $result = $service->execute($bot, $this->eventPayload($event));

        $this->assertSame('partial', $result['completion_status']);
        $this->assertSame(['success', 'failed'], collect($result['target_results'])->pluck('status')->all());
        $this->assertStringContainsString('disabled by the administrator', $result['target_results'][1]['message']);
        $this->assertSame($targets->first()->id, BotPosition::query()->sole()->bot_execution_target_id);
    }

    public function test_three_parent_targets_and_two_copier_targets_produce_two_not_six_copier_orders(): void
    {
        [$parent, $parentTargets] = $this->multiTargetBot(3);
        $parentEvent = $this->webhookEvent($parent, 'phase13-parent-three');
        $parentOrders = 0;
        $logicalCopyActions = 0;
        $parentAdapters = [];

        foreach ($parentTargets as $target) {
            $parentAdapters[$target->exchange_api_key_id] = $this->openAdapter(function (array $order) use (&$parentOrders): array {
                $parentOrders++;

                return ['ok' => true, 'data' => ['status' => 'FILLED', 'executedQty' => '0.02', 'avgPrice' => '50000', 'orderId' => 'parent-' . $parentOrders, 'clientOrderId' => $order['client_order_id']]];
            });
        }

        $copy = Mockery::mock(BotCopyTradeExecutionService::class);
        $copy->shouldReceive('propagateToChildren')->once()->andReturnUsing(function () use (&$logicalCopyActions): void {
            $logicalCopyActions++;
        });
        $parentResult = $this->executionService($parentAdapters, $copy)
            ->execute($parent, $this->eventPayload($parentEvent));

        $exchange = $parent->exchangeApiKey->exchange;
        $copier = $this->createSubscribedUser();
        $first = $this->createExchangeApiKey($copier, $exchange, ['name' => 'Copier One']);
        $second = $this->createExchangeApiKey($copier, $exchange, ['name' => 'Copier Two']);
        $child = $this->createBot($copier, $first, [
            'parent_bot_id' => $parent->id,
            'is_child_bot' => true,
        ]);
        $childTargets = collect([$first, $second])->map(fn (ExchangeApiKey $account) => BotExecutionTarget::query()->create([
            'bot_id' => $child->id,
            'exchange_api_key_id' => $account->id,
            'investment_type' => $child->investment_type,
            'compounding_percentage' => $child->compounding_percentage,
            'order_size' => $child->order_size,
            'leverage' => $child->leverage,
            'enabled' => true,
            'position_sync_state' => Bot::POSITION_SYNC_READY,
        ]));
        $childOrders = 0;
        $childAdapters = [];

        foreach ($childTargets as $target) {
            $childAdapters[$target->exchange_api_key_id] = $this->openAdapter(function (array $order) use (&$childOrders): array {
                $childOrders++;

                return ['ok' => true, 'data' => ['status' => 'FILLED', 'executedQty' => '0.02', 'avgPrice' => '50000', 'orderId' => 'child-' . $childOrders, 'clientOrderId' => $order['client_order_id']]];
            });
        }

        $parentKey = $parentResult['target_results'][0]['execution_key'];
        $childResult = $this->executionService($childAdapters)->execute($child, (object) [
            'action' => 'open',
            'side' => 'buy',
            'position_type' => 'long',
            'source' => BotPosition::CLOSE_SOURCE_COPY_TRADING,
            'activity_source' => 'copy_trading',
            'propagation' => true,
            'open_execution_key' => $parentKey,
        ]);

        $this->assertSame('success', $parentResult['status']);
        $this->assertSame('success', $childResult['status']);
        $this->assertSame(3, $parentOrders);
        $this->assertSame(1, $logicalCopyActions);
        $this->assertSame(2, $childOrders);
        $this->assertSame(2, BotPosition::query()->where('bot_id', $child->id)->count());
    }

    public function test_two_copiers_fan_out_independently_to_their_own_targets(): void
    {
        [$parent] = $this->multiTargetBot(1);
        [$childA, $targetsA] = $this->multiTargetBot(2);
        [$childB, $targetsB] = $this->multiTargetBot(1);
        $childA->update(['parent_bot_id' => $parent->id, 'is_child_bot' => true]);
        $childB->update(['parent_bot_id' => $parent->id, 'is_child_bot' => true]);
        $orders = ['a' => 0, 'b' => 0];
        $adapters = [];

        foreach ([['a', $targetsA], ['b', $targetsB]] as [$copier, $targets]) {
            foreach ($targets as $target) {
                $adapters[$target->exchange_api_key_id] = $this->openAdapter(function (array $order) use (&$orders, $copier): array {
                    $orders[$copier]++;

                    return [
                        'ok' => true,
                        'data' => [
                            'status' => 'FILLED',
                            'executedQty' => '0.02',
                            'avgPrice' => '50000',
                            'orderId' => "copier-{$copier}-{$orders[$copier]}",
                            'clientOrderId' => $order['client_order_id'],
                        ],
                    ];
                });
            }
        }

        $payload = (object) [
            'action' => 'open',
            'side' => 'buy',
            'position_type' => 'long',
            'source' => BotPosition::CLOSE_SOURCE_COPY_TRADING,
            'activity_source' => 'copy_trading',
            'propagation' => true,
            'open_execution_key' => 'phase13-two-independent-copiers',
        ];
        $service = $this->executionService($adapters);

        $this->assertSame('success', $service->execute($childA, clone $payload)['status']);
        $this->assertSame('success', $service->execute($childB, clone $payload)['status']);
        $this->assertSame(['a' => 2, 'b' => 1], $orders);
        $this->assertSame(2, BotPosition::query()->where('bot_id', $childA->id)->count());
        $this->assertSame(1, BotPosition::query()->where('bot_id', $childB->id)->count());
    }

    public function test_active_position_relation_is_scoped_to_execution_target(): void
    {
        [$bot, $targets] = $this->multiTargetBot();
        $positions = $targets->map(fn (BotExecutionTarget $target) => BotPosition::query()->create([
            'bot_id' => $bot->id,
            'bot_execution_target_id' => $target->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 50000,
            'contracts' => 0.01,
        ]));

        foreach ($targets as $index => $target) {
            $context = $bot->forExecutionTarget($target);
            $this->assertSame($positions[$index]->id, $context->activePosition()->value('id'));
        }
    }

    #[DataProvider('restrictedReversalActions')]
    public function test_restricted_reversal_closes_existing_position_and_propagates_close_only(string $action, string $restriction = 'direction'): void
    {
        [$bot, $targets] = $this->multiTargetBot();
        $bot->update([
            'bot_type' => 'reversal',
            'entry_direction' => $restriction === 'direction' ? 'long' : 'both',
            'execution_end_date' => $restriction === 'date' ? '2000-01-01' : null,
        ]);
        $openTarget = $targets->first();
        if ($restriction === 'limit') {
            $bot->update(['entry_execution_limit' => 1, 'entry_execution_tracking_started_at' => now()]);
            BotOrderExecution::query()->create([
                'bot_id' => $bot->id, 'bot_execution_target_id' => $openTarget->id,
                'execution_key' => 'open:previous-success', 'entry_batch_key' => 'open:previous-signal',
                'client_order_id' => 'previous-success', 'source' => BotPosition::CLOSE_SOURCE_BOT_SIGNAL,
                'position_type' => 'long', 'side' => 'BUY', 'requested_quantity' => 0.02,
                'status' => BotOrderExecution::STATUS_COMPLETED,
            ]);
        }
        if ($restriction === 'symbol') {
            Symbol::query()->update(['is_enabled' => false]);
        }
        $message = match ($restriction) {
            'date' => Bot::EXECUTION_CUTOFF_MESSAGE,
            'limit' => Bot::ENTRY_LIMIT_MESSAGE,
            'symbol' => 'disabled by the administrator',
            default => 'Long only',
        };
        $position = $bot->positions()->create([
            'bot_execution_target_id' => $openTarget->id,
            'side' => 'buy', 'type' => 'long', 'price_entry' => 50000, 'contracts' => 0.02,
        ]);
        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->shouldReceive('position')->once()->andReturn(['ok' => true, 'data' => ['positionAmt' => 0.02]]);
        $adapter->shouldReceive('symbolInfo')->once()->andReturn([
            'filters' => [
                ['filterType' => 'MARKET_LOT_SIZE', 'minQty' => '0.001', 'maxQty' => '1000', 'stepSize' => '0.001'],
            ],
        ]);
        $adapter->shouldReceive('placeMarketOrder')->once()
            ->with(Mockery::type(ExchangeApiKey::class), Mockery::on(fn ($order) => $order['reduce_only'] === true))
            ->andReturn(['ok' => true, 'data' => [
                'status' => 'FILLED', 'executedQty' => '0.02', 'avgPrice' => '50500', 'orderId' => 'restricted-close',
            ]]);

        $copy = Mockery::mock(BotCopyTradeExecutionService::class);
        $copy->shouldReceive('propagateToChildren')->once()->with(Mockery::type(Bot::class), 'close', Mockery::type('array'));
        $adapters = [$openTarget->exchange_api_key_id => $adapter];
        if ($action === 'close') {
            $adapters[$targets->last()->exchange_api_key_id] = $this->positionAdapter(0.0);
        }
        $orders = $this->executionService($adapters, $copy);
        if (in_array($restriction, ['date', 'limit'], true)) {
            $scaleIn = $orders->executeManualScaleIn($bot, 'restricted-scale-in', 10.0);
            $this->assertSame('ignored', $scaleIn['status']);
            $this->assertStringContainsString($message, $scaleIn['message']);
        }
        $result = $orders->execute($bot, (object) [
            'action' => $action, 'side' => 'sell', 'position_type' => 'long',
            'source' => BotPosition::CLOSE_SOURCE_BOT_SIGNAL,
        ]);

        $this->assertSame('success', $result['status']);
        $this->assertStringContainsString($message, $result['message']);
        $this->assertSame(BotPosition::CLOSE_SOURCE_BOT_SIGNAL, $position->fresh()->close_source);
        $this->assertFalse($bot->activePosition()->exists());
        $this->assertDatabaseCount('bot_positions', 1);
    }

    public static function restrictedReversalActions(): array
    {
        return [['reverse'], ['close'], ['reverse', 'date'], ['reverse', 'limit'], ['reverse', 'symbol']];
    }

    public function test_reversal_is_target_specific_and_opens_a_flat_target_normally(): void
    {
        [$bot, $targets] = $this->multiTargetBot();
        $bot->update(['bot_type' => 'reversal', 'bot_opened' => now(), 'bot_closed' => null]);
        $openTarget = $targets->first();
        $flatTarget = $targets->last();
        $openTarget->update(['order_size' => 490, 'leverage' => 7]);
        $flatTarget->update(['order_size' => 1000, 'leverage' => 4]);
        $original = BotPosition::query()->create([
            'bot_id' => $bot->id,
            'bot_execution_target_id' => $openTarget->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 50000,
            'contracts' => 0.02,
        ]);
        $openTargetOrders = [];
        $flatTargetOrders = [];
        $rules = [
            'filters' => [
                ['filterType' => 'MARKET_LOT_SIZE', 'minQty' => '0.001', 'maxQty' => '1000', 'stepSize' => '0.001'],
                ['filterType' => 'MIN_NOTIONAL', 'notional' => '5'],
            ],
        ];

        $openAdapter = Mockery::mock(ExchangeAdapter::class);
        $openAdapter->shouldReceive('position')->twice()->andReturn(
            ['ok' => true, 'data' => ['positionAmt' => 0.02]],
            ['ok' => true, 'data' => ['positionAmt' => 0]]
        );
        $openAdapter->shouldReceive('symbolInfo')->twice()->andReturn($rules);
        $openAdapter->shouldReceive('placeMarketOrder')->twice()->andReturnUsing(function ($account, array $order) use (&$openTargetOrders): array {
            $openTargetOrders[] = $order;

            return ['ok' => true, 'data' => ['avgPrice' => count($openTargetOrders) === 1 ? '50500' : '49000']];
        });
        $openAdapter->shouldReceive('changeLeverage')->once()->andReturn(['ok' => true]);
        $openAdapter->shouldReceive('latestPrice')->once()->andReturn('49000');
        $flatAdapter = $this->openAdapter(function (array $order) use (&$flatTargetOrders): array {
            $flatTargetOrders[] = $order;

            return ['ok' => true, 'data' => ['avgPrice' => '49000', 'executedQty' => '0.02']];
        });

        $copy = Mockery::mock(BotCopyTradeExecutionService::class);
        $copy->shouldReceive('propagateToChildren')->once()->with(Mockery::type(Bot::class), 'reverse', Mockery::type('array'));
        $result = $this->executionService([
            $openTarget->exchange_api_key_id => $openAdapter,
            $flatTarget->exchange_api_key_id => $flatAdapter,
        ], $copy)->execute($bot->fresh(), (object) [
            'action' => 'reverse',
            'side' => 'sell',
            'position_type' => 'long',
            'source' => BotPosition::CLOSE_SOURCE_BOT_SIGNAL,
        ]);

        $this->assertSame('success', $result['status']);
        $this->assertCount(2, $openTargetOrders);
        $this->assertCount(1, $flatTargetOrders);
        $this->assertTrue((bool) $openTargetOrders[0]['reduce_only']);
        $this->assertEqualsWithDelta(0.02, (float) $openTargetOrders[0]['quantity'], 0.00000001);
        $this->assertFalse((bool) $openTargetOrders[1]['reduce_only']);
        $this->assertEqualsWithDelta(0.01, (float) $openTargetOrders[1]['quantity'], 0.00000001);
        $this->assertSame(7, (int) $openTargetOrders[1]['leverage']);
        $this->assertEqualsWithDelta(0.02, (float) $flatTargetOrders[0]['quantity'], 0.00000001);
        $this->assertSame(4, (int) $flatTargetOrders[0]['leverage']);
        $this->assertSame(BotPosition::CLOSE_SOURCE_BOT_SIGNAL, $original->fresh()->close_source);
        $this->assertSame('short', $bot->forExecutionTarget($openTarget)->activePosition()->value('type'));
        $this->assertSame('short', $bot->forExecutionTarget($flatTarget)->activePosition()->value('type'));
    }

    public function test_secondary_target_reconciliation_does_not_overwrite_primary_legacy_snapshot(): void
    {
        [$bot, $targets] = $this->multiTargetBot();
        $primaryTarget = $targets->first();
        $secondaryTarget = $targets->last();
        $primarySnapshot = [
            'bot_opened' => '2026-10-07 07:30:00',
            'bot_closed' => '2026-10-07 07:35:25',
            'position_sync_state' => Bot::POSITION_SYNC_AWAITING_FLAT,
            'inherited_position_type' => 'short',
        ];
        $bot->update($primarySnapshot);
        $primaryTarget->update($primarySnapshot);
        $secondaryTarget->update([
            'bot_opened' => '2026-10-07 07:40:00',
            'bot_closed' => null,
            'position_sync_state' => Bot::POSITION_SYNC_READY,
            'inherited_position_type' => null,
        ]);
        $positions = $targets->map(fn (BotExecutionTarget $target) => BotPosition::query()->create([
            'bot_id' => $bot->id,
            'bot_execution_target_id' => $target->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 50000,
            'contracts' => 0.02,
        ]));
        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->shouldReceive('position')->twice()->andReturn(['ok' => true, 'data' => ['positionAmt' => 0]]);

        Carbon::setTestNow('2026-10-07 07:48:17');
        try {
            $result = $this->executionService([
                $secondaryTarget->exchange_api_key_id => $adapter,
            ])->reconcileAuthoritativeOpenPosition(
                $bot->forExecutionTarget($secondaryTarget),
                $positions->last()->id
            );
        } finally {
            Carbon::setTestNow();
        }

        $this->assertSame('reconciled_closed', $result['status'], (string) ($result['message'] ?? ''));
        $this->assertNull($positions->first()->fresh()->close_source);
        $this->assertNotNull($positions->last()->fresh()->close_source);
        $this->assertSame('2026-10-07 07:48:17', $secondaryTarget->fresh()->bot_closed->format('Y-m-d H:i:s'));
        $this->assertNull($secondaryTarget->fresh()->bot_opened);
        $this->assertSame(Bot::POSITION_SYNC_READY, $secondaryTarget->fresh()->position_sync_state);
        $this->assertNull($secondaryTarget->fresh()->inherited_position_type);
        $this->assertSame($primarySnapshot['bot_opened'], $primaryTarget->fresh()->bot_opened->format('Y-m-d H:i:s'));
        $this->assertSame($primarySnapshot['bot_closed'], $primaryTarget->fresh()->bot_closed->format('Y-m-d H:i:s'));
        $this->assertSame($primarySnapshot['position_sync_state'], $primaryTarget->fresh()->position_sync_state);
        $this->assertSame($primarySnapshot['inherited_position_type'], $primaryTarget->fresh()->inherited_position_type);
        $this->assertSame($primarySnapshot['bot_opened'], $bot->fresh()->bot_opened->format('Y-m-d H:i:s'));
        $this->assertSame($primarySnapshot['bot_closed'], $bot->fresh()->bot_closed->format('Y-m-d H:i:s'));
        $this->assertSame($primarySnapshot['position_sync_state'], $bot->fresh()->position_sync_state);
        $this->assertSame($primarySnapshot['inherited_position_type'], $bot->fresh()->inherited_position_type);
        $this->assertSame($positions->first()->id, $bot->forExecutionTarget($primaryTarget)->activePosition()->value('id'));
    }

    public function test_primary_target_reconciliation_updates_legacy_snapshot_only(): void
    {
        [$bot, $targets] = $this->multiTargetBot();
        $primaryTarget = $targets->first();
        $secondaryTarget = $targets->last();
        $secondarySnapshot = [
            'bot_opened' => '2026-10-07 07:40:00',
            'bot_closed' => null,
            'position_sync_state' => Bot::POSITION_SYNC_AWAITING_FLAT,
            'inherited_position_type' => 'short',
        ];
        $bot->update([
            'bot_opened' => '2026-10-07 07:30:00',
            'bot_closed' => null,
            'position_sync_state' => Bot::POSITION_SYNC_READY,
            'inherited_position_type' => null,
        ]);
        $primaryTarget->update([
            'bot_opened' => '2026-10-07 07:30:00',
            'bot_closed' => null,
            'position_sync_state' => Bot::POSITION_SYNC_READY,
            'inherited_position_type' => null,
        ]);
        $secondaryTarget->update($secondarySnapshot);
        $positions = $targets->map(fn (BotExecutionTarget $target) => BotPosition::query()->create([
            'bot_id' => $bot->id,
            'bot_execution_target_id' => $target->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 50000,
            'contracts' => 0.02,
        ]));
        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->shouldReceive('position')->twice()->andReturn(['ok' => true, 'data' => ['positionAmt' => 0]]);

        Carbon::setTestNow('2026-10-07 07:48:17');
        try {
            $result = $this->executionService([
                $primaryTarget->exchange_api_key_id => $adapter,
            ])->reconcileAuthoritativeOpenPosition(
                $bot->forExecutionTarget($primaryTarget),
                $positions->first()->id
            );
        } finally {
            Carbon::setTestNow();
        }

        $this->assertSame('reconciled_closed', $result['status'], (string) ($result['message'] ?? ''));
        $this->assertNotNull($positions->first()->fresh()->close_source);
        $this->assertNull($positions->last()->fresh()->close_source);
        $this->assertSame('2026-10-07 07:48:17', $primaryTarget->fresh()->bot_closed->format('Y-m-d H:i:s'));
        $this->assertSame('2026-10-07 07:48:17', $bot->fresh()->bot_closed->format('Y-m-d H:i:s'));
        $this->assertNull($primaryTarget->fresh()->bot_opened);
        $this->assertNull($bot->fresh()->bot_opened);
        $this->assertSame(Bot::POSITION_SYNC_READY, $bot->fresh()->position_sync_state);
        $this->assertNull($bot->fresh()->inherited_position_type);
        $this->assertSame($secondarySnapshot['bot_opened'], $secondaryTarget->fresh()->bot_opened->format('Y-m-d H:i:s'));
        $this->assertNull($secondaryTarget->fresh()->bot_closed);
        $this->assertSame($secondarySnapshot['position_sync_state'], $secondaryTarget->fresh()->position_sync_state);
        $this->assertSame($secondarySnapshot['inherited_position_type'], $secondaryTarget->fresh()->inherited_position_type);
    }

    public function test_secondary_target_close_does_not_overwrite_primary_legacy_snapshot(): void
    {
        [$bot, $targets] = $this->multiTargetBot();
        $primaryTarget = $targets->first();
        $secondaryTarget = $targets->last();
        $primarySnapshot = [
            'bot_opened' => '2026-10-07 08:00:00',
            'bot_closed' => null,
            'position_sync_state' => Bot::POSITION_SYNC_READY,
            'inherited_position_type' => null,
        ];
        $bot->update($primarySnapshot);
        $primaryTarget->update($primarySnapshot);
        $secondaryTarget->update([
            'bot_opened' => '2026-10-07 08:01:00',
            'bot_closed' => null,
            'position_sync_state' => Bot::POSITION_SYNC_READY,
            'inherited_position_type' => null,
        ]);
        $position = BotPosition::query()->create([
            'bot_id' => $bot->id,
            'bot_execution_target_id' => $secondaryTarget->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 50000,
            'contracts' => 0.02,
        ]);
        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->shouldReceive('position')->once()->andReturn(['ok' => true, 'data' => ['positionAmt' => 0.02]]);
        $adapter->shouldReceive('symbolInfo')->once()->andReturn([
            'filters' => [
                ['filterType' => 'MARKET_LOT_SIZE', 'minQty' => '0.001', 'maxQty' => '1000', 'stepSize' => '0.001'],
            ],
        ]);
        $adapter->shouldReceive('placeMarketOrder')->once()->andReturnUsing(fn ($account, array $order): array => [
            'ok' => true,
            'data' => [
                'status' => 'FILLED',
                'executedQty' => '0.02',
                'avgPrice' => '50000',
                'orderId' => 'secondary-close',
                'clientOrderId' => $order['client_order_id'],
            ],
        ]);

        Carbon::setTestNow('2026-10-07 08:02:00');
        try {
            $result = $this->executionService([
                $secondaryTarget->exchange_api_key_id => $adapter,
            ])->execute(
                $bot->forExecutionTarget($secondaryTarget),
                (object) [
                    'action' => 'close',
                    'side' => null,
                    'position_type' => null,
                    'source' => BotPosition::CLOSE_SOURCE_BOT_SIGNAL,
                    'propagate_to_children' => false,
                    'order_execution_reference' => 'phase13-secondary-close',
                ]
            );
        } finally {
            Carbon::setTestNow();
        }

        $this->assertSame('success', $result['status'], (string) ($result['message'] ?? ''));
        $this->assertSame(BotPosition::CLOSE_SOURCE_BOT_SIGNAL, $position->fresh()->close_source);
        $this->assertSame('2026-10-07 08:02:00', $secondaryTarget->fresh()->bot_closed->format('Y-m-d H:i:s'));
        $this->assertNull($secondaryTarget->fresh()->bot_opened);
        $this->assertSame($primarySnapshot['bot_opened'], $primaryTarget->fresh()->bot_opened->format('Y-m-d H:i:s'));
        $this->assertNull($primaryTarget->fresh()->bot_closed);
        $this->assertSame($primarySnapshot['bot_opened'], $bot->fresh()->bot_opened->format('Y-m-d H:i:s'));
        $this->assertNull($bot->fresh()->bot_closed);
        $this->assertSame($primarySnapshot['position_sync_state'], $bot->fresh()->position_sync_state);
        $this->assertNull($bot->fresh()->inherited_position_type);
    }

    public function test_primary_activation_mirrors_target_state_to_legacy_snapshot(): void
    {
        [$bot, $targets] = $this->multiTargetBot();
        $primaryTarget = $targets->first();
        $service = $this->activationService([
            $primaryTarget->exchange_api_key_id => $this->positionAdapter(0.25),
        ]);

        Carbon::setTestNow('2026-10-07 09:00:00');
        try {
            $service->activate($bot->forExecutionTarget($primaryTarget), false);
        } finally {
            Carbon::setTestNow();
        }

        $expected = [
            'bot_opened' => '2026-10-07 09:00:00',
            'bot_closed' => null,
            'position_sync_state' => Bot::POSITION_SYNC_AWAITING_FLAT,
            'inherited_position_type' => 'long',
        ];

        $this->assertSame($expected, $this->runtimeState($primaryTarget));
        $this->assertSame($expected, $this->runtimeState($bot));
    }

    public function test_secondary_activation_updates_its_local_position_state_without_overwriting_primary_snapshot(): void
    {
        [$bot, $targets] = $this->multiTargetBot();
        $primaryTarget = $targets->first();
        $secondaryTarget = $targets->last();
        $primarySnapshot = [
            'bot_opened' => '2026-10-07 07:30:00',
            'bot_closed' => null,
            'position_sync_state' => Bot::POSITION_SYNC_AWAITING_FLAT,
            'inherited_position_type' => 'short',
        ];
        $bot->update($primarySnapshot);
        $primaryTarget->update($primarySnapshot);
        $secondaryTarget->update([
            'bot_opened' => null,
            'bot_closed' => '2026-10-07 07:15:00',
            'position_sync_state' => Bot::POSITION_SYNC_AWAITING_FLAT,
            'inherited_position_type' => 'long',
        ]);
        BotPosition::query()->create([
            'bot_id' => $bot->id,
            'bot_execution_target_id' => $secondaryTarget->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 50000,
            'contracts' => 0.02,
        ]);

        Carbon::setTestNow('2026-10-07 09:10:00');
        try {
            $this->activationService([])->activate($bot->forExecutionTarget($secondaryTarget), false);
        } finally {
            Carbon::setTestNow();
        }

        $this->assertSame([
            'bot_opened' => '2026-10-07 09:10:00',
            'bot_closed' => null,
            'position_sync_state' => Bot::POSITION_SYNC_READY,
            'inherited_position_type' => null,
        ], $this->runtimeState($secondaryTarget));
        $this->assertSame($primarySnapshot, $this->runtimeState($primaryTarget));
        $this->assertSame($primarySnapshot, $this->runtimeState($bot));
    }

    public function test_multi_target_activation_keeps_primary_flat_when_secondary_has_inherited_position(): void
    {
        [$bot, $targets] = $this->multiTargetBot();
        $primaryTarget = $targets->first();
        $secondaryTarget = $targets->last();
        $primarySnapshot = [
            'bot_opened' => null,
            'bot_closed' => null,
            'position_sync_state' => Bot::POSITION_SYNC_READY,
            'inherited_position_type' => null,
        ];
        $service = $this->activationService([
            $primaryTarget->exchange_api_key_id => $this->positionAdapter(0),
            $secondaryTarget->exchange_api_key_id => $this->positionAdapter(-0.5),
        ]);

        Carbon::setTestNow('2026-10-07 09:20:00');
        try {
            $service->activate($bot, false);
        } finally {
            Carbon::setTestNow();
        }

        $this->assertSame($primarySnapshot, $this->runtimeState($primaryTarget));
        $this->assertSame($primarySnapshot, $this->runtimeState($bot));
        $this->assertSame([
            'bot_opened' => '2026-10-07 09:20:00',
            'bot_closed' => null,
            'position_sync_state' => Bot::POSITION_SYNC_AWAITING_FLAT,
            'inherited_position_type' => 'short',
        ], $this->runtimeState($secondaryTarget));
    }

    public function test_clearing_secondary_inherited_state_preserves_primary_snapshot_and_syncs_projection(): void
    {
        [$bot, $targets] = $this->multiTargetBot();
        $primaryTarget = $targets->first();
        $secondaryTarget = $targets->last();
        $primarySnapshot = [
            'bot_opened' => '2026-10-07 08:00:00',
            'bot_closed' => null,
            'position_sync_state' => Bot::POSITION_SYNC_AWAITING_FLAT,
            'inherited_position_type' => 'long',
        ];
        $bot->update($primarySnapshot);
        $primaryTarget->update($primarySnapshot);
        $secondaryTarget->update([
            'bot_opened' => '2026-10-07 08:10:00',
            'bot_closed' => null,
            'position_sync_state' => Bot::POSITION_SYNC_AWAITING_FLAT,
            'inherited_position_type' => 'short',
        ]);
        $secondaryBot = $bot->forExecutionTarget($secondaryTarget);
        $service = $this->activationService([
            $secondaryTarget->exchange_api_key_id => $this->positionAdapter(0),
        ]);

        Carbon::setTestNow('2026-10-07 09:30:00');
        try {
            $service->syncExistingExchangePosition($secondaryBot);
        } finally {
            Carbon::setTestNow();
        }

        $this->assertSame([
            'bot_opened' => null,
            'bot_closed' => '2026-10-07 09:30:00',
            'position_sync_state' => Bot::POSITION_SYNC_READY,
            'inherited_position_type' => null,
        ], $this->runtimeState($secondaryTarget));
        $this->assertSame(Bot::POSITION_SYNC_READY, $secondaryBot->position_sync_state);
        $this->assertNull($secondaryBot->inherited_position_type);
        $this->assertFalse($secondaryBot->isDirty([
            'bot_opened',
            'bot_closed',
            'position_sync_state',
            'inherited_position_type',
        ]));
        $this->assertSame($primarySnapshot, $this->runtimeState($primaryTarget));
        $this->assertSame($primarySnapshot, $this->runtimeState($bot));
    }

    public function test_base_sync_scopes_active_position_to_primary_target(): void
    {
        [$bot, $targets] = $this->multiTargetBot();
        $primaryTarget = $targets->first();
        $secondaryTarget = $targets->last();
        $awaitingFlat = [
            'bot_opened' => '2026-10-07 10:00:00',
            'bot_closed' => null,
            'position_sync_state' => Bot::POSITION_SYNC_AWAITING_FLAT,
            'inherited_position_type' => 'long',
        ];
        $secondarySnapshot = [
            'bot_opened' => '2026-10-07 10:05:00',
            'bot_closed' => null,
            'position_sync_state' => Bot::POSITION_SYNC_READY,
            'inherited_position_type' => null,
        ];
        $bot->update($awaitingFlat);
        $primaryTarget->update($awaitingFlat);
        $secondaryTarget->update($secondarySnapshot);
        $secondaryPosition = BotPosition::query()->create([
            'bot_id' => $bot->id,
            'bot_execution_target_id' => $secondaryTarget->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 50000,
            'contracts' => 0.02,
        ]);

        Carbon::setTestNow('2026-10-07 10:10:00');
        try {
            $this->activationService([
                $primaryTarget->exchange_api_key_id => $this->positionAdapter(0),
            ])->syncExistingExchangePosition($bot);
        } finally {
            Carbon::setTestNow();
        }

        $expected = [
            'bot_opened' => null,
            'bot_closed' => '2026-10-07 10:10:00',
            'position_sync_state' => Bot::POSITION_SYNC_READY,
            'inherited_position_type' => null,
        ];
        $this->assertSame($expected, $this->runtimeState($primaryTarget));
        $this->assertSame($expected, $this->runtimeState($bot));
        $this->assertSame($secondarySnapshot, $this->runtimeState($secondaryTarget));
        $this->assertNull($secondaryPosition->fresh()->close_source);
    }

    public function test_base_sync_preserves_legacy_bot_only_behavior_without_execution_targets(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'bot_opened' => '2026-10-07 10:20:00',
            'bot_closed' => null,
            'position_sync_state' => Bot::POSITION_SYNC_AWAITING_FLAT,
            'inherited_position_type' => 'long',
        ]);

        Carbon::setTestNow('2026-10-07 10:25:00');
        try {
            $this->activationService([
                $account->id => $this->positionAdapter(0),
            ])->syncExistingExchangePosition($bot);
        } finally {
            Carbon::setTestNow();
        }

        $this->assertSame([
            'bot_opened' => null,
            'bot_closed' => '2026-10-07 10:25:00',
            'position_sync_state' => Bot::POSITION_SYNC_READY,
            'inherited_position_type' => null,
        ], $this->runtimeState($bot));
        $this->assertSame(0, $bot->executionTargets()->count());
    }

    public function test_base_sync_fails_closed_when_canonical_primary_target_is_missing(): void
    {
        [$bot, $targets] = $this->multiTargetBot();
        $primaryTarget = $targets->first();
        $secondaryTarget = $targets->last();
        $botSnapshot = [
            'bot_opened' => '2026-10-07 10:30:00',
            'bot_closed' => null,
            'position_sync_state' => Bot::POSITION_SYNC_AWAITING_FLAT,
            'inherited_position_type' => 'long',
        ];
        $secondarySnapshot = [
            'bot_opened' => null,
            'bot_closed' => '2026-10-07 10:15:00',
            'position_sync_state' => Bot::POSITION_SYNC_READY,
            'inherited_position_type' => null,
        ];
        $bot->update($botSnapshot);
        $secondaryTarget->update($secondarySnapshot);
        $primaryTarget->delete();

        try {
            $this->activationService([])->syncExistingExchangePosition($bot);
            $this->fail('Expected missing canonical primary execution target to fail closed.');
        } catch (ValidationException $exception) {
            $this->assertSame(
                'Unable to verify the exchange position because the primary execution target is missing.',
                $exception->errors()['status'][0] ?? null
            );
        }

        $this->assertSame($botSnapshot, $this->runtimeState($bot));
        $this->assertSame($secondarySnapshot, $this->runtimeState($secondaryTarget));
    }

    public function test_multi_target_copier_reenable_preserves_primary_compatibility_snapshot(): void
    {
        [$child, $targets] = $this->multiTargetBot();
        $primaryTarget = $targets->first();
        $secondaryTarget = $targets->last();
        $exchange = $primaryTarget->exchangeApiKey()->firstOrFail()->exchange()->firstOrFail();
        $owner = $this->createSubscribedUser();
        $parentAccount = $this->createExchangeApiKey($owner, $exchange);
        $parent = $this->createBot($owner, $parentAccount, [
            'status' => 1,
            'allow_copier_multi_exchange' => true,
        ]);
        $share = BotShare::query()->create([
            'parent_bot_id' => $parent->id,
            'owner_user_id' => $owner->id,
            'share_code' => 'activation-isolation',
            'status' => 'active',
        ]);
        $child->update([
            'parent_bot_id' => $parent->id,
            'is_child_bot' => true,
            'share_id' => $share->id,
            'status' => 0,
        ]);
        $primarySnapshot = [
            'bot_opened' => '2026-10-07 08:30:00',
            'bot_closed' => null,
            'position_sync_state' => Bot::POSITION_SYNC_AWAITING_FLAT,
            'inherited_position_type' => 'long',
        ];
        $child->update($primarySnapshot);
        $primaryTarget->update($primarySnapshot);
        $secondarySnapshot = [
            'bot_opened' => null,
            'bot_closed' => '2026-10-07 08:20:00',
            'position_sync_state' => Bot::POSITION_SYNC_READY,
            'inherited_position_type' => null,
        ];
        $secondaryTarget->update($secondarySnapshot);
        $copier = BotCopier::query()->create([
            'share_id' => $share->id,
            'parent_bot_id' => $parent->id,
            'child_bot_id' => $child->id,
            'copier_user_id' => $child->user_id,
            'status' => 'paused',
            'initial_margin' => 25,
            'started_at' => now()->subDay(),
            'stopped_at' => now()->subMinute(),
        ]);

        $result = (new BotCopierLifecycleService($this->activationService([])))
            ->toggle($parent, $copier);

        $this->assertSame('success', $result['status']);
        $this->assertSame(1, (int) $child->fresh()->status);
        $this->assertSame('active', $copier->fresh()->status);
        $this->assertSame($primarySnapshot, $this->runtimeState($primaryTarget));
        $this->assertSame($secondarySnapshot, $this->runtimeState($secondaryTarget));
        $this->assertSame($primarySnapshot, $this->runtimeState($child));
    }

    public function test_legacy_activation_without_execution_target_keeps_bot_state_compatible(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'status' => 0,
            'admin_activated_at' => null,
        ]);
        $service = $this->activationService([
            $account->id => $this->positionAdapter(-0.25),
        ]);

        Carbon::setTestNow('2026-10-07 09:40:00');
        try {
            $activated = $service->activate($bot, false);
        } finally {
            Carbon::setTestNow();
        }

        $this->assertSame(1, (int) $activated->status);
        $this->assertSame(0, $bot->executionTargets()->count());
        $this->assertSame([
            'bot_opened' => '2026-10-07 09:40:00',
            'bot_closed' => null,
            'position_sync_state' => Bot::POSITION_SYNC_AWAITING_FLAT,
            'inherited_position_type' => 'short',
        ], $this->runtimeState($bot));
    }

    public function test_tp_and_sl_evaluation_keep_explicit_target_and_position_context(): void
    {
        [$bot, $targets] = $this->multiTargetBot();
        $bot->update([
            'sl_tp_active' => true,
            'stop_loss_type' => 'percentage',
            'stop_loss_value' => 5,
            'take_profit_type' => 'percentage',
            'take_profit_value' => 10,
        ]);
        $positions = $targets->map(fn (BotExecutionTarget $target) => BotPosition::query()->create([
            'bot_id' => $bot->id,
            'bot_execution_target_id' => $target->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 100,
            'contracts' => 1,
        ]));
        $seen = [];
        $orders = Mockery::mock(BotOrderExecutionService::class);
        $orders->shouldReceive('execute')->twice()->andReturnUsing(function (Bot $candidate, object $event) use (&$seen): array {
            $seen[] = [$candidate->executionTargetId(), $event->expected_position_id, $event->close_reason];

            return ['status' => 'success'];
        });
        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldNotReceive('forAccount');
        $manager->shouldNotReceive('driverForExchangeName');
        $service = new BotSlTpService($manager, $orders);

        $this->assertTrue($service->evaluateSlTpWithPrice($bot->forExecutionTarget($targets->first()), 110));
        $this->assertTrue($service->evaluateSlTpWithPrice($bot->forExecutionTarget($targets->last()), 94));
        $this->assertSame([
            [$targets->first()->id, $positions->first()->id, 'take_profit'],
            [$targets->last()->id, $positions->last()->id, 'stop_loss'],
        ], $seen);
        $this->assertSame(2, BotPosition::query()->whereNull('close_source')->count());
    }

    public function test_scale_in_updates_an_open_target_while_a_flat_target_opens_normally(): void
    {
        [$bot, $targets] = $this->multiTargetBot();
        $bot->update([
            'order_size' => 500,
            'leverage' => 10,
            'scale_in_enabled' => true,
            'scale_in_mode' => 'fixed',
            'scale_in_value' => 20,
        ]);
        $openTarget = $targets->first();
        $flatTarget = $targets->last();
        $position = BotPosition::query()->create([
            'bot_id' => $bot->id,
            'bot_execution_target_id' => $openTarget->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 20,
            'contracts' => 25,
            'opening_data' => ['status' => 'open'],
        ]);
        $rules = [
            'filters' => [
                ['filterType' => 'MARKET_LOT_SIZE', 'minQty' => '0.001', 'maxQty' => '1000', 'stepSize' => '0.001'],
                ['filterType' => 'MIN_NOTIONAL', 'notional' => '5'],
            ],
        ];
        $scaleAdapter = Mockery::mock(ExchangeAdapter::class);
        $scaleAdapter->shouldReceive('position')->twice()->andReturn(
            ['ok' => true, 'data' => ['positionAmt' => '25', 'entryPrice' => '20']],
            ['ok' => true, 'data' => ['positionAmt' => '35', 'entryPrice' => '19.71428571']]
        );
        $scaleAdapter->shouldReceive('latestPrice')->once()->andReturn('20');
        $scaleAdapter->shouldReceive('symbolInfo')->once()->andReturn($rules);
        $scaleAdapter->shouldReceive('placeMarketOrder')->once()->andReturn([
            'ok' => true,
            'data' => ['status' => 'FILLED', 'executedQty' => '10', 'avgPrice' => '19', 'orderId' => 'phase13-scale'],
        ]);
        $scaleAdapter->shouldReceive('queryOrder')->once()->andReturn([
            'ok' => true,
            'data' => ['status' => 'FILLED', 'executedQty' => '10', 'avgPrice' => '19', 'orderId' => 'phase13-scale'],
        ]);
        $flatAdapter = Mockery::mock(ExchangeAdapter::class);
        $flatAdapter->shouldReceive('position')->once()->andReturn(['ok' => true, 'data' => ['positionAmt' => 0]]);
        $flatAdapter->shouldReceive('changeLeverage')->once()->andReturn(['ok' => true]);
        $flatAdapter->shouldReceive('latestPrice')->once()->andReturn('20');
        $flatAdapter->shouldReceive('symbolInfo')->once()->andReturn($rules);
        $flatAdapter->shouldReceive('placeMarketOrder')->once()->andReturn([
            'ok' => true,
            'data' => ['status' => 'FILLED', 'executedQty' => '25', 'avgPrice' => '20'],
        ]);
        $copy = Mockery::mock(BotCopyTradeExecutionService::class);
        $copy->shouldReceive('propagateToChildren')->once()->with(Mockery::type(Bot::class), 'scale_in', Mockery::type('array'));

        $result = $this->executionService([
            $openTarget->exchange_api_key_id => $scaleAdapter,
            $flatTarget->exchange_api_key_id => $flatAdapter,
        ], $copy)->execute($bot->fresh(), (object) [
            'action' => 'scale_in',
            'side' => 'buy',
            'position_type' => 'long',
            'source' => BotPosition::CLOSE_SOURCE_COPY_TRADING,
            'activity_source' => 'copy_trading',
            'propagation' => true,
            'scale_in_execution_key' => 'phase13-parent-scale',
            'scale_in_margin_ratio' => 0.4,
            'min_distance_percent' => 0,
            'cooldown_minutes' => 0,
        ]);

        $this->assertSame('success', $result['status']);
        $this->assertSame('35.00000000', $position->fresh()->contracts);
        $this->assertSame(2, BotPosition::query()->where('bot_id', $bot->id)->count());
        $this->assertSame('25.00000000', $bot->forExecutionTarget($flatTarget)->activePosition()->value('contracts'));
    }

    public function test_minute_pnl_cycle_uses_each_positions_execution_target_market(): void
    {
        [$bot, $targets] = $this->multiTargetBot();
        $positions = $targets->map(fn (BotExecutionTarget $target) => BotPosition::query()->create([
            'bot_id' => $bot->id,
            'bot_execution_target_id' => $target->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 100,
            'contracts' => 1,
        ]));
        $seen = [];
        $priceService = Mockery::mock(BotMarketPriceService::class);
        $priceService->shouldReceive('freshCachedQuoteForBot')->twice()->andReturnUsing(
            function (Bot $candidate, int $ttl) use (&$seen, $targets): SymbolPrice {
                $accountId = $candidate->exchangeApiKey->id;
                $seen[] = [$accountId, $candidate->symbol, $ttl];

                return new SymbolPrice([
                    'current_price' => $accountId === $targets->first()->exchange_api_key_id ? 110 : 90,
                    'current_price_updated_at' => now(),
                ]);
            }
        );
        $this->app->instance(BotMarketPriceService::class, $priceService);

        $this->artisan('bots:update-pnl')->assertExitCode(0);

        $this->assertEqualsCanonicalizing([
            [$targets->first()->exchange_api_key_id, $bot->symbol, 180],
            [$targets->last()->exchange_api_key_id, $bot->symbol, 180],
        ], $seen);
        $this->assertSame(10.0, (float) $positions->first()->fresh()->pnl);
        $this->assertSame(-10.0, (float) $positions->last()->fresh()->pnl);
    }

    public function test_webhook_primary_unavailable_still_executes_secondary_once_and_retry_is_idempotent(): void
    {
        $scenario = $this->webhookAvailabilityScenario([false, true]);

        $this->assertSame('success', $scenario['result']['status']);
        $this->assertSame(['failed', 'success'], collect($scenario['result']['target_results'])->pluck('status')->all());
        $this->assertSame('partial', $scenario['result']['completion_status']);
        $this->assertSame(1, $scenario['result']['successful_target_count']);
        $this->assertSame(1, $scenario['result']['unsuccessful_target_count']);
        $this->assertStringContainsString('Partial execution', $scenario['result']['message']);
        $this->assertSame(1, $scenario['orders']->count);
        $this->assertDatabaseMissing('bot_order_executions', ['bot_execution_target_id' => $scenario['targets']->first()->id]);
        $this->assertDatabaseHas('bot_order_executions', ['bot_execution_target_id' => $scenario['targets']->last()->id]);

        $retry = $this->invokeTradeWebhook($scenario['webhook'], $scenario['bot']->fresh(), $scenario['event']);

        $this->assertSame('success', $retry['status']);
        $this->assertSame(1, $scenario['orders']->count);
    }

    public function test_webhook_single_unavailable_target_preserves_failure_without_order(): void
    {
        $scenario = $this->webhookAvailabilityScenario([false]);

        $this->assertSame('failed', $scenario['result']['status']);
        $this->assertSame(0, $scenario['orders']->count);
        $this->assertSame(0, BotOrderExecution::query()->count());
    }

    public function test_webhook_available_primary_executes_when_secondary_is_unavailable(): void
    {
        $scenario = $this->webhookAvailabilityScenario([true, false]);

        $this->assertSame('success', $scenario['result']['status']);
        $this->assertSame(['success', 'failed'], collect($scenario['result']['target_results'])->pluck('status')->all());
        $this->assertSame(1, $scenario['orders']->count);
    }

    public function test_webhook_all_unavailable_targets_submit_no_orders(): void
    {
        $scenario = $this->webhookAvailabilityScenario([false, false]);

        $this->assertSame('failed', $scenario['result']['status']);
        $this->assertSame(0, $scenario['orders']->count);
        $this->assertSame(0, BotOrderExecution::query()->count());
    }

    public function test_disabled_mode_targeted_manual_close_is_isolated_safe_and_idempotent(): void
    {
        $exchange = $this->createExchange([
            'name' => 'Binance Spot',
            'description' => 'Binance Spot Trading',
        ]);
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $user->subscription->plan->update(['multi_exchange_enabled' => true, 'max_exchanges_per_bot' => 2]);
        $firstAccount = $this->createExchangeApiKey($user, $exchange);
        $secondAccount = $this->createExchangeApiKey($user, $exchange, ['name' => 'Second']);
        $bot = $this->createBot($user, $firstAccount, [
            'leverage' => 1,
            'order_size' => 100,
            'bot_opened' => now()->subMinute(),
        ]);
        $targets = collect([$firstAccount, $secondAccount])->map(fn (ExchangeApiKey $account) => BotExecutionTarget::query()->create([
            'bot_id' => $bot->id,
            'exchange_api_key_id' => $account->id,
            'investment_type' => $bot->investment_type,
            'compounding_percentage' => $bot->compounding_percentage,
            'order_size' => $bot->order_size,
            'leverage' => $bot->leverage,
            'enabled' => true,
            'position_sync_state' => Bot::POSITION_SYNC_READY,
            'bot_opened' => now()->subMinute(),
        ]));
        $positions = $targets->map(fn (BotExecutionTarget $target) => BotPosition::query()->create([
            'bot_id' => $bot->id,
            'bot_execution_target_id' => $target->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 100,
            'contracts' => 1,
            'pnl' => 0,
            'opening_data' => ['status' => 'open'],
            'is_manual_close' => false,
        ]));
        $orders = (object) ['first' => 0, 'second' => 0];
        $adapters = [
            $firstAccount->id => $this->spotCloseAdapter(function (array $order) use ($orders): array {
                $orders->first++;

                return [
                    'ok' => true,
                    'data' => [
                        'status' => 'FILLED',
                        'executedQty' => '1',
                        'cummulativeQuoteQty' => '100',
                        'orderId' => 'target-first-close',
                        'clientOrderId' => $order['client_order_id'],
                        'fills' => [[
                            'price' => '100',
                            'qty' => '1',
                            'commission' => '0',
                            'commissionAsset' => 'USDT',
                        ]],
                    ],
                ];
            }),
            $secondAccount->id => $this->spotCloseAdapter(function () use ($orders): array {
                $orders->second++;

                return ['ok' => false, 'status' => 'failed', 'message' => 'Simulated close rejection.'];
            }),
        ];
        $exchangeSettings = Mockery::mock(ExchangeSettingsService::class);
        $exchangeSettings->shouldNotReceive('canExecuteInMode');
        $this->app->instance(ExchangeSettingsService::class, $exchangeSettings);
        $service = $this->executionService($adapters);
        $firstTargetBot = $bot->forExecutionTarget($targets->first());
        $firstReference = 'manual-ui:11111111-1111-4111-8111-111111111111';

        $first = $service->executeManualClose($firstTargetBot, false, $firstReference);
        $retry = $service->executeManualClose(
            $bot->fresh()->forExecutionTarget($targets->first()->fresh()),
            false,
            $firstReference
        );
        $failed = $service->executeManualClose(
            $bot->fresh()->forExecutionTarget($targets->last()->fresh()),
            false,
            'manual-ui:22222222-2222-4222-8222-222222222222'
        );

        $this->assertSame('success', $first['status']);
        $this->assertSame('success', $retry['status']);
        $this->assertSame('failed', $failed['status']);
        $this->assertSame(1, $orders->first);
        $this->assertSame(1, $orders->second);
        $this->assertTrue($positions->first()->fresh()->is_manual_close);
        $this->assertSame(BotPosition::CLOSE_SOURCE_MANUAL_UI, $positions->first()->fresh()->close_source);
        $this->assertFalse($positions->last()->fresh()->is_manual_close);
        $this->assertNull($positions->last()->fresh()->close_source);
        $this->assertNull($positions->last()->fresh()->price_exit);
    }

    public function test_target_investment_migration_backfills_fixed_compounding_and_spot_bots(): void
    {
        $futures = $this->createExchange();
        $spot = $this->createExchange(['name' => 'Binance Spot']);

        $fixedUser = $this->createSubscribedUser();
        $fixedAccount = $this->createExchangeApiKey($fixedUser, $futures);
        $fixedBot = $this->createBot($fixedUser, $fixedAccount, [
            'investment_type' => 'Fixed',
            'compounding_percentage' => 0,
            'order_size' => 1000,
            'leverage' => 10,
        ]);

        $compoundingUser = $this->createSubscribedUser();
        $compoundingAccount = $this->createExchangeApiKey($compoundingUser, $futures);
        $compoundingBot = $this->createBot($compoundingUser, $compoundingAccount, [
            'investment_type' => 'Compounding',
            'compounding_percentage' => 35,
            'order_size' => 500,
            'leverage' => 5,
        ]);

        $spotUser = $this->createSubscribedUser();
        $spotAccount = $this->createExchangeApiKey($spotUser, $spot);
        $spotBot = $this->createBot($spotUser, $spotAccount, [
            'investment_type' => 'Compounding',
            'compounding_percentage' => 60,
            'order_size' => 75,
            'leverage' => 1,
        ]);

        foreach ([[$fixedBot, $fixedAccount], [$compoundingBot, $compoundingAccount], [$spotBot, $spotAccount]] as [$bot, $account]) {
            BotExecutionTarget::query()->create([
                'bot_id' => $bot->id,
                'exchange_api_key_id' => $account->id,
                'enabled' => true,
                'position_sync_state' => Bot::POSITION_SYNC_READY,
            ]);
        }

        Schema::table('bot_execution_targets', function (Blueprint $table): void {
            $table->dropColumn(['investment_type', 'compounding_percentage', 'order_size', 'leverage']);
        });

        $migration = require database_path('migrations/2026_10_03_000001_add_investment_configuration_to_bot_execution_targets.php');
        $migration->up();

        foreach ([$fixedBot, $compoundingBot, $spotBot] as $bot) {
            $target = BotExecutionTarget::query()->where('bot_id', $bot->id)->sole();
            $this->assertSame($bot->investment_type, $target->investment_type);
            $this->assertSame(number_format((float) $bot->compounding_percentage, 2, '.', ''), number_format((float) $target->compounding_percentage, 2, '.', ''));
            $this->assertSame(number_format((float) $bot->order_size, 8, '.', ''), number_format((float) $target->order_size, 8, '.', ''));
            $this->assertSame((int) $bot->leverage, (int) $target->leverage);
        }

        $this->assertSame(1, (int) BotExecutionTarget::query()->where('bot_id', $spotBot->id)->value('leverage'));
    }

    public function test_target_investment_creation_persists_independent_values_and_primary_snapshot(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $user->subscription->plan->update(['multi_exchange_enabled' => true, 'max_exchanges_per_bot' => 2]);
        $first = $this->createExchangeApiKey($user, $exchange);
        $second = $this->createExchangeApiKey($user, $exchange, ['name' => 'Second']);

        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->allows('position')->andReturn(['ok' => true, 'data' => ['positionAmt' => 0]]);
        $adapter->allows('symbolInfo')->andReturn([
            'filters' => [['filterType' => 'MARKET_LOT_SIZE', 'minQty' => '0.001', 'maxQty' => '1000', 'stepSize' => '0.001']],
        ]);
        $manager = Mockery::mock(ExchangeManager::class);
        $manager->allows('forAccount')->andReturn($adapter);
        $this->app->instance(ExchangeManager::class, $manager);

        $bot = app(BotCreationService::class)->createForUser($user, [
            'exchange_api_key_ids' => [$first->id, $second->id],
            'execution_target_configs' => [
                $first->id => ['investment_type' => 'Fixed', 'investment_value' => 100, 'leverage' => 10],
                $second->id => ['investment_type' => 'Compounding', 'investment_value' => 50, 'compounding_percentage' => 20, 'leverage' => 5],
            ],
            'symbol' => 'BTCUSDT',
            'name' => 'Independent targets',
            'bot_type' => 'oneway',
            'margin_mode' => Bot::MARGIN_MODE_ISOLATED,
        ]);

        $targets = $bot->executionTargets()->get()->keyBy('exchange_api_key_id');
        $primary = $targets->get($first->id);
        $secondary = $targets->get($second->id);

        $this->assertSame('Fixed', $primary->investment_type);
        $this->assertSame('1000.00000000', number_format((float) $primary->order_size, 8, '.', ''));
        $this->assertSame(10, (int) $primary->leverage);
        $this->assertSame('Compounding', $secondary->investment_type);
        $this->assertSame('20.00', number_format((float) $secondary->compounding_percentage, 2, '.', ''));
        $this->assertSame('250.00000000', number_format((float) $secondary->order_size, 8, '.', ''));
        $this->assertSame(5, (int) $secondary->leverage);
        $this->assertSame('Fixed', $bot->investment_type);
        $this->assertSame('1000.00000000', number_format((float) $bot->order_size, 8, '.', ''));
        $this->assertSame(10, (int) $bot->leverage);
        $this->assertSame(1, Bot::query()->where('user_id', $user->id)->count());
        $this->assertFalse(Schema::hasColumn('bot_execution_targets', 'reversal_margin'));
    }

    public function test_target_investment_rejects_missing_or_unselected_account_configuration(): void
    {
        $exchange = $this->createExchange();
        $user = $this->createSubscribedUser();
        $first = $this->createExchangeApiKey($user, $exchange);
        $second = $this->createExchangeApiKey($user, $exchange, ['name' => 'Secondary']);
        $unselected = $this->createExchangeApiKey($user, $exchange, ['name' => 'Not Selected']);
        $service = app(\App\Services\TradingBots\BotExecutionTargetService::class);

        $base = [
            $first->id => ['investment_type' => 'Fixed', 'investment_value' => 100, 'leverage' => 10],
        ];
        try {
            $service->resolveInvestmentConfigurations(collect([$first, $second]), ['execution_target_configs' => $base]);
            $this->fail('An explicit target configuration must include each selected account.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey("execution_target_configs.{$second->id}", $exception->errors());
        }

        try {
            $service->resolveInvestmentConfigurations(collect([$first]), [
                'execution_target_configs' => $base + [
                    $unselected->id => ['investment_type' => 'Fixed', 'investment_value' => 500, 'leverage' => 5],
                ],
            ]);
            $this->fail('Unselected account configuration must not be accepted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('execution_target_configs', $exception->errors());
        }
    }

    public function test_target_investment_restored_migration_does_not_overwrite_existing_per_target_values(): void
    {
        $exchange = $this->createExchange();
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'investment_type' => 'Fixed', 'order_size' => 1000, 'leverage' => 10,
        ]);
        $target = BotExecutionTarget::query()->create([
            'bot_id' => $bot->id,
            'exchange_api_key_id' => $account->id,
            'investment_type' => 'Compounding',
            'compounding_percentage' => 25,
            'order_size' => 200,
            'leverage' => 2,
        ]);

        $migration = require database_path('migrations/2026_10_03_000001_add_investment_configuration_to_bot_execution_targets.php');
        $migration->up();

        $target->refresh();
        $this->assertSame('Compounding', $target->investment_type);
        $this->assertSame('25.00', number_format((float) $target->compounding_percentage, 2, '.', ''));
        $this->assertSame('200.00000000', number_format((float) $target->order_size, 8, '.', ''));
        $this->assertSame(2, $target->leverage);
    }

    public function test_target_investment_open_uses_each_targets_order_size_and_leverage_without_leakage(): void
    {
        [$bot, $targets] = $this->multiTargetBot();
        $primary = $targets->first();
        $secondary = $targets->last();
        $primary->update(['investment_type' => 'Fixed', 'order_size' => 1000, 'leverage' => 10]);
        $secondary->update([
            'investment_type' => 'Compounding',
            'compounding_percentage' => 20,
            'order_size' => 250,
            'leverage' => 5,
        ]);
        $bot->update(['order_size' => 777, 'leverage' => 7]);
        $event = $this->webhookEvent($bot, 'phase13-target-investment-open');
        $orders = [];
        $adapters = [];

        foreach ($targets as $target) {
            $adapters[$target->exchange_api_key_id] = $this->openAdapter(function (array $order) use (&$orders, $target): array {
                $orders[$target->id] = $order;

                return [
                    'ok' => true,
                    'data' => [
                        'status' => 'FILLED',
                        'executedQty' => (string) $order['quantity'],
                        'avgPrice' => '50000',
                        'orderId' => 'target-' . $target->id,
                        'clientOrderId' => $order['client_order_id'],
                    ],
                ];
            });
        }

        $result = $this->executionService($adapters)->execute($bot->fresh(), $this->eventPayload($event));

        $this->assertSame('success', $result['status']);
        $this->assertEqualsWithDelta(0.02, (float) $orders[$primary->id]['quantity'], 0.00000001);
        $this->assertSame(10, (int) $orders[$primary->id]['leverage']);
        $this->assertEqualsWithDelta(0.005, (float) $orders[$secondary->id]['quantity'], 0.00000001);
        $this->assertSame(5, (int) $orders[$secondary->id]['leverage']);
        $this->assertSame('777.00000000', number_format((float) $bot->fresh()->order_size, 8, '.', ''));
        $this->assertSame(7, (int) $bot->fresh()->leverage);
        $this->assertSame('1000.00000000', number_format((float) $primary->fresh()->order_size, 8, '.', ''));
        $this->assertSame('250.00000000', number_format((float) $secondary->fresh()->order_size, 8, '.', ''));
        $executions = BotOrderExecution::query()->get()->keyBy('bot_execution_target_id');
        $this->assertSame(10, (int) $executions->get($primary->id)->request_payload['leverage']);
        $this->assertSame(5, (int) $executions->get($secondary->id)->request_payload['leverage']);
        $this->assertEqualsWithDelta(0.02, (float) $executions->get($primary->id)->requested_quantity, 0.00000001);
        $this->assertEqualsWithDelta(0.005, (float) $executions->get($secondary->id)->requested_quantity, 0.00000001);
    }

    public function test_target_investment_compounding_close_updates_only_its_target_and_primary_snapshot(): void
    {
        [$bot, $targets] = $this->multiTargetBot();
        $primary = $targets->first();
        $secondary = $targets->last();
        $bot->update([
            'investment_type' => 'Compounding',
            'compounding_percentage' => 50,
            'order_size' => 1000,
            'leverage' => 10,
        ]);
        $primary->update([
            'investment_type' => 'Compounding',
            'compounding_percentage' => 50,
            'order_size' => 1000,
            'leverage' => 10,
        ]);
        $secondary->update([
            'investment_type' => 'Compounding',
            'compounding_percentage' => 25,
            'order_size' => 200,
            'leverage' => 2,
        ]);
        $secondaryPosition = BotPosition::query()->create([
            'bot_id' => $bot->id,
            'bot_execution_target_id' => $secondary->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 100,
            'contracts' => 1,
        ]);
        $primaryPosition = BotPosition::query()->create([
            'bot_id' => $bot->id,
            'bot_execution_target_id' => $primary->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 100,
            'contracts' => 1,
        ]);
        $method = new \ReflectionMethod(BotPositionCloseSyncService::class, 'applyFinalBotTotals');
        $service = app(BotPositionCloseSyncService::class);

        $method->invoke($service, $bot->fresh(), $secondaryPosition, 10.0);

        $this->assertSame('205.00000000', number_format((float) $secondary->fresh()->order_size, 8, '.', ''));
        $this->assertSame('1000.00000000', number_format((float) $primary->fresh()->order_size, 8, '.', ''));
        $this->assertSame('1000.00000000', number_format((float) $bot->fresh()->order_size, 8, '.', ''));

        $method->invoke($service, $bot->fresh(), $primaryPosition, 10.0);

        $this->assertSame('1050.00000000', number_format((float) $primary->fresh()->order_size, 8, '.', ''));
        $this->assertSame('205.00000000', number_format((float) $secondary->fresh()->order_size, 8, '.', ''));
        $this->assertSame('1050.00000000', number_format((float) $bot->fresh()->order_size, 8, '.', ''));
    }

    public function test_target_investment_copier_owns_independent_values_and_preserves_parent_leverage_cap(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $owner = $this->createSubscribedUser();
        $owner->subscription->plan->update(['allow_bot_sharing' => true]);
        $ownerAccount = $this->createExchangeApiKey($owner, $exchange);
        $parent = $this->createBot($owner, $ownerAccount, [
            'investment_type' => 'Fixed',
            'order_size' => 1000,
            'leverage' => 10,
            'allow_copier_multi_exchange' => true,
        ]);
        $share = BotShare::query()->create([
            'parent_bot_id' => $parent->id,
            'owner_user_id' => $owner->id,
            'share_code' => 'targetinvestcopy',
            'source' => 'manual',
            'status' => 'active',
        ]);
        $copier = $this->createSubscribedUser();
        $copier->subscription->plan->update(['multi_exchange_enabled' => true, 'max_exchanges_per_bot' => 2]);
        $first = $this->createExchangeApiKey($copier, $exchange, ['name' => 'Copier One']);
        $second = $this->createExchangeApiKey($copier, $exchange, ['name' => 'Copier Two']);
        $activation = Mockery::mock(BotActivationService::class);
        $activation->shouldReceive('activate')->once()->andReturnUsing(fn (Bot $bot): Bot => $bot);
        $this->app->instance(BotActivationService::class, $activation);

        $child = app(BotCopyAcceptService::class)->acceptShare($copier, $share->share_code, [
            'exchange_api_key_ids' => [$first->id, $second->id],
            'execution_target_configs' => [
                $first->id => [
                    'investment_type' => 'Compounding',
                    'investment_value' => 50,
                    'compounding_percentage' => 20,
                    'leverage' => 20,
                ],
                $second->id => [
                    'investment_type' => 'Fixed',
                    'investment_value' => 30,
                    'leverage' => 5,
                ],
            ],
        ]);

        $targets = $child->executionTargets()->get()->keyBy('exchange_api_key_id');
        $firstTarget = $targets->get($first->id);
        $secondTarget = $targets->get($second->id);

        $this->assertSame('Compounding', $firstTarget->investment_type);
        $this->assertSame('20.00', number_format((float) $firstTarget->compounding_percentage, 2, '.', ''));
        $this->assertSame(10, (int) $firstTarget->leverage);
        $this->assertSame('500.00000000', number_format((float) $firstTarget->order_size, 8, '.', ''));
        $this->assertSame('Fixed', $secondTarget->investment_type);
        $this->assertSame(5, (int) $secondTarget->leverage);
        $this->assertSame('150.00000000', number_format((float) $secondTarget->order_size, 8, '.', ''));
        $this->assertSame('Compounding', $child->investment_type);
        $this->assertSame(10, (int) $child->leverage);
        $this->assertSame('500.00000000', number_format((float) $child->order_size, 8, '.', ''));
        $this->assertSame('Fixed', $parent->fresh()->investment_type);
        $this->assertSame(10, (int) $parent->fresh()->leverage);
        $this->assertSame('1000.00000000', number_format((float) $parent->fresh()->order_size, 8, '.', ''));

        $child->update(['status' => true]);
        $orders = [];
        $adapters = [];
        foreach ($targets as $target) {
            $adapters[$target->exchange_api_key_id] = $this->openAdapter(function (array $order) use (&$orders, $target): array {
                $orders[$target->id] = $order;

                return [
                    'ok' => true,
                    'data' => [
                        'status' => 'FILLED',
                        'executedQty' => (string) $order['quantity'],
                        'avgPrice' => '50000',
                        'orderId' => 'copier-target-' . $target->id,
                        'clientOrderId' => $order['client_order_id'],
                    ],
                ];
            });
        }
        $result = $this->executionService($adapters)->execute($child->fresh(), (object) [
            'action' => 'open',
            'side' => 'buy',
            'position_type' => 'long',
            'source' => BotPosition::CLOSE_SOURCE_COPY_TRADING,
            'activity_source' => 'copy_trading',
            'propagation' => true,
            'open_execution_key' => 'parent-target-investment-open',
        ]);

        $this->assertSame('success', $result['status']);
        $this->assertEqualsWithDelta(0.01, (float) $orders[$firstTarget->id]['quantity'], 0.00000001);
        $this->assertSame(10, (int) $orders[$firstTarget->id]['leverage']);
        $this->assertEqualsWithDelta(0.003, (float) $orders[$secondTarget->id]['quantity'], 0.00000001);
        $this->assertSame(5, (int) $orders[$secondTarget->id]['leverage']);
    }

    public function test_target_investment_spot_targets_use_independent_values_and_exactly_one_x_leverage(): void
    {
        $exchange = $this->createExchange(['name' => 'Binance Spot']);
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $user->subscription->plan->update(['multi_exchange_enabled' => true, 'max_exchanges_per_bot' => 2]);
        $first = $this->createExchangeApiKey($user, $exchange);
        $second = $this->createExchangeApiKey($user, $exchange, ['name' => 'Second Spot']);
        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->allows('position')->andReturn(['ok' => true, 'data' => ['positionAmt' => 0]]);
        $adapter->allows('symbolInfo')->andReturn([
            'filters' => [['filterType' => 'MARKET_LOT_SIZE', 'minQty' => '0.001', 'maxQty' => '1000', 'stepSize' => '0.001']],
        ]);
        $manager = Mockery::mock(ExchangeManager::class);
        $manager->allows('forAccount')->andReturn($adapter);
        $this->app->instance(ExchangeManager::class, $manager);

        $bot = app(BotCreationService::class)->createForUser($user, [
            'exchange_api_key_ids' => [$first->id, $second->id],
            'execution_target_configs' => [
                $first->id => ['investment_type' => 'Fixed', 'investment_value' => 50, 'leverage' => 1],
                $second->id => ['investment_type' => 'Compounding', 'investment_value' => 75, 'compounding_percentage' => 30, 'leverage' => 1],
            ],
            'symbol' => 'BTCUSDT',
            'name' => 'Spot targets',
            'bot_type' => 'oneway',
            'margin_mode' => null,
        ]);

        $targets = $bot->executionTargets()->get()->keyBy('exchange_api_key_id');
        $this->assertSame(1, (int) $targets->get($first->id)->leverage);
        $this->assertSame('50.00000000', number_format((float) $targets->get($first->id)->order_size, 8, '.', ''));
        $this->assertSame(1, (int) $targets->get($second->id)->leverage);
        $this->assertSame('75.00000000', number_format((float) $targets->get($second->id)->order_size, 8, '.', ''));
        $this->assertSame('30.00', number_format((float) $targets->get($second->id)->compounding_percentage, 2, '.', ''));
    }

    public function test_target_investment_invalid_config_rejects_the_whole_bot_and_ui_disables_stale_targets(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $user->subscription->plan->update(['multi_exchange_enabled' => true, 'max_exchanges_per_bot' => 2]);
        $first = $this->createExchangeApiKey($user, $exchange);
        $second = $this->createExchangeApiKey($user, $exchange, ['name' => 'Second']);
        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->allows('symbolInfo')->andReturn([
            'filters' => [['filterType' => 'MARKET_LOT_SIZE', 'minQty' => '0.001', 'maxQty' => '1000', 'stepSize' => '0.001']],
        ]);
        $manager = Mockery::mock(ExchangeManager::class);
        $manager->allows('forAccount')->andReturn($adapter);
        $this->app->instance(ExchangeManager::class, $manager);

        try {
            app(BotCreationService::class)->createForUser($user, [
                'exchange_api_key_ids' => [$first->id, $second->id],
                'execution_target_configs' => [
                    $first->id => ['investment_type' => 'Fixed', 'investment_value' => 100, 'leverage' => 10],
                    $second->id => ['investment_type' => 'Compounding', 'investment_value' => 50, 'leverage' => 5],
                ],
                'symbol' => 'BTCUSDT',
                'name' => 'Invalid targets',
                'bot_type' => 'oneway',
                'margin_mode' => Bot::MARGIN_MODE_ISOLATED,
            ]);
            $this->fail('Expected missing target compounding percentage to fail.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey("execution_target_configs.{$second->id}.compounding_percentage", $exception->errors());
        }

        $this->assertSame(0, Bot::query()->where('user_id', $user->id)->count());
        $this->assertSame(0, BotExecutionTarget::query()->count());

        $createView = file_get_contents(resource_path('views/user/bots/create.blade.php'));
        $copyView = file_get_contents(resource_path('views/copy-trade/accept.blade.php'));
        $sourceJs = file_get_contents(base_path('../assets/extra/js/bot-create.js'));
        $publicJs = file_get_contents(public_path('assets/extra/js/bot-create.js'));

        $this->assertStringContainsString('execution_target_configs[{{ $account->id }}][investment_type]', $createView);
        $this->assertStringContainsString('execution_target_configs[{{ $account->id }}][investment_type]', $copyView);
        // The wizard allows configured edit-mode target allocations to be edited.
        // Server-side flat-position safeguards authorize saves; the removed global
        // targetAllocationsEditable flag must not be reintroduced in JavaScript.
        // The copier invitation form remains selection-only, by design.
        $this->assertStringContainsString("card.dataset.configured === 'true'", $sourceJs);
        $this->assertStringContainsString('field.disabled = !selected;', $sourceJs);
        $this->assertStringNotContainsString('targetAllocationsEditable', $sourceJs);
        $this->assertStringContainsString('field.disabled = !selected;', $copyView);
        $this->assertSame($sourceJs, $publicJs);
        $this->assertStringNotContainsString('reversal_margin', $createView . $copyView . $sourceJs);
    }

    private function activationService(array $adapters): BotActivationService
    {
        $manager = Mockery::mock(ExchangeManager::class);

        if ($adapters === []) {
            $manager->shouldNotReceive('forAccount');
        } else {
            $manager->shouldReceive('forAccount')->andReturnUsing(
                fn (ExchangeApiKey $account) => $adapters[$account->id]
            );
        }

        return new BotActivationService(
            $manager,
            app(BotSymbolReservationService::class),
            app(ExchangeSettingsService::class)
        );
    }

    private function positionAdapter(float $positionAmount): ExchangeAdapter
    {
        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->shouldReceive('position')->once()->andReturn([
            'ok' => true,
            'data' => ['positionAmt' => $positionAmount],
        ]);

        return $adapter;
    }

    private function runtimeState(Bot|BotExecutionTarget $model): array
    {
        $fresh = $model->fresh();

        return [
            'bot_opened' => $fresh->getRawOriginal('bot_opened'),
            'bot_closed' => $fresh->getRawOriginal('bot_closed'),
            'position_sync_state' => $fresh->getRawOriginal('position_sync_state'),
            'inherited_position_type' => $fresh->getRawOriginal('inherited_position_type'),
        ];
    }

    private function multiTargetBot(int $targetCount = 2): array
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $user->subscription->plan->update(['multi_exchange_enabled' => true, 'max_exchanges_per_bot' => $targetCount]);
        $first = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $first);
        $accounts = collect([$first]);

        for ($index = 2; $index <= $targetCount; $index++) {
            $accounts->push($this->createExchangeApiKey($user, $exchange, ['name' => 'Account ' . $index]));
        }

        $targets = $accounts->map(fn (ExchangeApiKey $account) => BotExecutionTarget::query()->create([
            'bot_id' => $bot->id,
            'exchange_api_key_id' => $account->id,
            'investment_type' => $bot->investment_type,
            'compounding_percentage' => $bot->compounding_percentage,
            'order_size' => $bot->order_size,
            'leverage' => $bot->leverage,
            'enabled' => true,
            'position_sync_state' => Bot::POSITION_SYNC_READY,
        ]));

        return [$bot, $targets];
    }

    private function webhookAvailabilityScenario(array $availability): array
    {
        [$bot, $targets] = $this->multiTargetBot(count($availability));
        $orders = (object) ['count' => 0];
        $adapters = [];
        $availableAccountIds = [];

        foreach ($targets as $index => $target) {
            if (!($availability[$index] ?? false)) {
                continue;
            }

            $availableAccountIds[] = (int) $target->exchange_api_key_id;
            $adapters[$target->exchange_api_key_id] = $this->openAdapter(function (array $order) use ($orders): array {
                $orders->count++;

                return [
                    'ok' => true,
                    'data' => [
                        'status' => 'FILLED',
                        'executedQty' => '0.02',
                        'avgPrice' => '50000',
                        'orderId' => 'webhook-' . $orders->count,
                        'clientOrderId' => $order['client_order_id'],
                    ],
                ];
            });
        }

        $exchangeSettings = Mockery::mock(ExchangeSettingsService::class);
        $exchangeSettings->shouldReceive('canExecuteInMode')
            ->andReturnUsing(fn (ExchangeApiKey $account): bool => in_array((int) $account->id, $availableAccountIds, true));
        $exchangeSettings->allows('executionDisabledMessage')->andReturn('Execution is unavailable for this target.');
        $this->app->instance(ExchangeSettingsService::class, $exchangeSettings);

        $execution = $this->executionService($adapters);
        $webhook = new BotWebhookService(
            app(BotSettingsService::class),
            $execution,
            app(BotWebhookTokenService::class),
            app(BotActivationService::class),
            $exchangeSettings
        );
        $event = $this->webhookEvent($bot, 'phase13-webhook-target-gate');

        return [
            'bot' => $bot,
            'targets' => $targets,
            'orders' => $orders,
            'webhook' => $webhook,
            'event' => $event,
            'result' => $this->invokeTradeWebhook($webhook, $bot, $event),
        ];
    }

    private function invokeTradeWebhook(BotWebhookService $service, Bot $bot, BotWebhookEvent $event): array
    {
        $method = new \ReflectionMethod($service, 'executeTradeWebhookEvent');

        return $method->invoke($service, $bot, $event);
    }

    private function webhookEvent(Bot $bot, string $alertId): BotWebhookEvent
    {
        return BotWebhookEvent::query()->create([
            'bot_id' => $bot->id,
            'alert_id' => $alertId,
            'webhook_token' => 'phase13-test-token',
            'webhook_id' => $bot->webhook_id,
            'symbol' => $bot->symbol,
            'action' => 'open',
            'side' => 'buy',
            'position_type' => 'long',
            'status' => 'processing',
        ]);
    }

    private function eventPayload(BotWebhookEvent $event): object
    {
        return (object) [
            'action' => 'open',
            'side' => 'buy',
            'position_type' => 'long',
            'source' => BotPosition::CLOSE_SOURCE_BOT_SIGNAL,
            'bot_webhook_event_id' => $event->id,
        ];
    }

    private function openAdapter(callable $response): ExchangeAdapter
    {
        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->shouldReceive('position')->once()->andReturn(['ok' => true, 'data' => ['positionAmt' => 0]]);
        $adapter->shouldReceive('changeLeverage')->once()->andReturn(['ok' => true]);
        $adapter->shouldReceive('latestPrice')->once()->andReturn('50000');
        $adapter->shouldReceive('symbolInfo')->once()->andReturn([
            'filters' => [
                ['filterType' => 'MARKET_LOT_SIZE', 'minQty' => '0.001', 'maxQty' => '1000', 'stepSize' => '0.001'],
                ['filterType' => 'MIN_NOTIONAL', 'notional' => '5'],
            ],
        ]);
        $adapter->shouldReceive('placeMarketOrder')->once()->andReturnUsing(fn ($account, array $order) => $response($order));

        return $adapter;
    }

    private function spotCloseAdapter(callable $response): ExchangeAdapter
    {
        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->shouldReceive('position')->once()->andReturn([
            'ok' => true,
            'data' => [
                'positionAmt' => 1,
                'baseAmount' => 1,
                'baseAsset' => 'BTC',
                'quoteAsset' => 'USDT',
            ],
        ]);
        $adapter->shouldReceive('symbolInfo')->once()->andReturn([
            'filters' => [
                ['filterType' => 'MARKET_LOT_SIZE', 'minQty' => '0.001', 'maxQty' => '1000', 'stepSize' => '0.001'],
            ],
        ]);
        $adapter->allows('supportsNativeProtectionOrders')->andReturn(false);
        $adapter->shouldReceive('placeMarketOrder')
            ->once()
            ->andReturnUsing(fn ($account, array $order): array => $response($order));
        $adapter->allows('queryOrder')->andReturn([
            'ok' => true,
            'data' => ['status' => 'REJECTED', 'executedQty' => '0'],
        ]);

        return $adapter;
    }

    private function executionService(array $adapters, ?BotCopyTradeExecutionService $copy = null): BotOrderExecutionService
    {
        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldReceive('forAccount')->andReturnUsing(
            fn (ExchangeApiKey $account) => $adapters[$account->id]
        );
        $slTp = Mockery::mock(BotSlTpService::class);
        $slTp->allows('retryTrackedProtectionCleanup')->andReturn(['ok' => true]);
        $slTp->allows('hasEffectiveConfiguration')->andReturn(false);
        $slTp->allows('disarmOneTimeTargetPrice')->andReturn(false);
        $slTp->allows('cancelSlTpOrders')->andReturn(['ok' => true]);
        $slTp->allows('resolveCloseReasonForPrice')->andReturn(null);

        return new BotOrderExecutionService(
            $manager,
            app(BotSettingsService::class),
            null,
            null,
            null,
            null,
            $copy,
            $slTp
        );
    }
}
