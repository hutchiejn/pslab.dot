<?php

namespace Tests\Unit\TradingBots;

use App\Models\Bot;
use App\Models\BotHistory;
use App\Models\BotOrderExecution;
use App\Models\BotPosition;
use App\Services\Exchanges\Contracts\ExchangeAdapter;
use App\Services\Exchanges\ExchangeManager;
use App\Services\TradingBots\BotOrderExecutionService;
use App\Services\TradingBots\BotSettingsService;
use Mockery;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

class ReconcileBotPositionCommandTest extends TestCase
{
    use UsesMinimalTradingBotSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bootMinimalTradingBotSchema();
    }

    public function test_confirmed_flat_position_is_reconciled_without_delete_or_close_order(): void
    {
        [$bot, $position] = $this->openPosition();
        $this->bindReconciliationService([
            $this->flatResponse(),
            $this->flatResponse(),
        ]);

        $this->artisan('bots:reconcile-position', ['position_id' => $position->id])
            ->expectsOutputToContain('EXCHANGE_FLAT=YES')
            ->expectsOutputToContain('LOCAL_RECONCILED=YES')
            ->expectsOutputToContain('EXCHANGE_CLOSE_SUBMITTED=NO')
            ->assertExitCode(0);

        $position->refresh();
        $bot->refresh();

        $this->assertSame(BotPosition::CLOSE_SOURCE_EXCHANGE_AUTO_CLOSED, $position->close_source);
        $this->assertSame(BotPosition::CLOSE_STATUS_SYNCED, $position->close_status);
        $this->assertNull($position->price_exit);
        $this->assertNull($bot->bot_opened);
        $this->assertNotNull($bot->bot_closed);
        $this->assertFalse($bot->activePosition()->exists());
        $this->assertDatabaseHas('bot_positions', ['id' => $position->id]);
        $this->assertDatabaseHas('bot_histories', [
            'bot_id' => $bot->id,
            'bot_position_id' => $position->id,
            'name' => 'position_reconciliation_warning',
        ]);
        $this->assertSame(0, BotOrderExecution::query()->count());
    }

    public function test_exchange_open_aborts_without_local_mutation_or_close_order(): void
    {
        [$bot, $position] = $this->openPosition();
        $this->bindReconciliationService([[
            'ok' => true,
            'data' => ['positionAmt' => '0.02', 'markPrice' => '51000'],
        ]]);

        $this->artisan('bots:reconcile-position', ['position_id' => $position->id])
            ->expectsOutputToContain('the position is still OPEN')
            ->expectsOutputToContain('EXCHANGE_FLAT=NO')
            ->expectsOutputToContain('LOCAL_RECONCILED=NO')
            ->expectsOutputToContain('EXCHANGE_CLOSE_SUBMITTED=NO')
            ->assertExitCode(1);

        $this->assertNull($position->fresh()->close_source);
        $this->assertNotNull($bot->fresh()->bot_opened);
        $this->assertSame(0, BotHistory::query()->count());
        $this->assertSame(0, BotOrderExecution::query()->count());
    }

    public function test_exchange_lookup_failure_aborts_without_local_mutation_or_close_order(): void
    {
        [$bot, $position] = $this->openPosition();
        $this->bindReconciliationService([[
            'ok' => false,
            'message' => 'Read-only exchange position lookup failed.',
            'data' => [],
        ]]);

        $this->artisan('bots:reconcile-position', ['position_id' => $position->id])
            ->expectsOutputToContain('Read-only exchange position lookup failed.')
            ->expectsOutputToContain('LOCAL_RECONCILED=NO')
            ->expectsOutputToContain('EXCHANGE_CLOSE_SUBMITTED=NO')
            ->assertExitCode(1);

        $this->assertNull($position->fresh()->close_source);
        $this->assertNotNull($bot->fresh()->bot_opened);
        $this->assertSame(0, BotOrderExecution::query()->count());
    }

    public function test_historical_position_id_cannot_reconcile_replacement_position(): void
    {
        [$bot, $historical] = $this->openPosition();
        $historical->update([
            'price_exit' => 50500,
            'close_source' => BotPosition::CLOSE_SOURCE_MANUAL_UI,
            'close_status' => BotPosition::CLOSE_STATUS_SYNCED,
        ]);
        $replacement = $this->createOpenPosition($bot, 51000);

        $service = Mockery::mock(BotOrderExecutionService::class);
        $service->shouldNotReceive('reconcileAuthoritativeOpenPosition');
        $this->app->instance(BotOrderExecutionService::class, $service);

        $this->artisan('bots:reconcile-position', ['position_id' => $historical->id])
            ->expectsOutputToContain('not the bot current active position')
            ->expectsOutputToContain('EXCHANGE_CLOSE_SUBMITTED=NO')
            ->assertExitCode(1);

        $this->assertNull($replacement->fresh()->close_source);
        $this->assertSame((int) $replacement->id, (int) $bot->activePosition()->value('id'));
        $this->assertSame(0, BotOrderExecution::query()->count());
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('unverifiablePositionResponses')]
    public function test_unverifiable_response_never_reconciles_an_open_position(array $response, bool $onRecheck): void
    {
        [$bot, $position] = $this->openPosition();
        $this->bindReconciliationService($onRecheck
            ? [$this->flatResponse(), $response]
            : [$response]);

        $result = app(BotOrderExecutionService::class)->reconcileAuthoritativeOpenPosition($bot, (int) $position->id);

        $this->assertSame('failed', $result['status']);
        $this->assertNull($position->fresh()->close_source);
        $this->assertNull($position->fresh()->closing_data);
        $this->assertNotNull($bot->fresh()->bot_opened);
        $this->assertSame((int) $position->id, (int) $bot->activePosition()->value('id'));
        $this->assertSame(0, BotHistory::query()->count());
        $this->assertSame(0, BotOrderExecution::query()->count());
    }

    public static function unverifiablePositionResponses(): array
    {
        $cases = [
            'missing success flag' => ['data' => ['positionAmt' => 0]],
            'missing quantity' => ['ok' => true, 'data' => []],
            'null data' => ['ok' => true, 'data' => null],
            'invalid quantity' => ['ok' => true, 'data' => ['positionAmt' => 'unknown']],
            'null normalized quantity' => ['ok' => true, 'data' => ['normalized_position' => ['quantity' => null]]],
            'nonfinite quantity' => ['ok' => true, 'data' => ['normalized_position' => ['quantity' => INF]]],
            'failed response with zero' => ['ok' => false, 'data' => ['positionAmt' => 0]],
        ];
        $result = [];
        foreach ($cases as $name => $response) {
            $result[$name . ' first read'] = [$response, false];
            $result[$name . ' confirmation read'] = [$response, true];
        }

        return $result;
    }

    public function test_service_expected_position_guard_stops_before_exchange_lookup(): void
    {
        [$bot, $position] = $this->openPosition();

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldNotReceive('forAccount');
        $service = new BotOrderExecutionService(
            $manager,
            app(BotSettingsService::class)
        );

        $result = $service->reconcileAuthoritativeOpenPosition(
            $bot,
            (int) $position->id + 1
        );

        $this->assertSame('position_not_active', $result['status']);
        $this->assertSame((int) $position->id, (int) $result['position_id']);
        $this->assertSame((int) $position->id + 1, $result['requested_position_id']);
        $this->assertNull($position->fresh()->close_source);
    }

    public function test_child_position_reconciles_without_modifying_parent(): void
    {
        [$parent, $parentPosition] = $this->openPosition();
        $exchange = $parent->exchangeApiKey->exchange;
        $childUser = $this->createSubscribedUser();
        $childAccount = $this->createExchangeApiKey($childUser, $exchange);
        $child = $this->createBot($childUser, $childAccount, [
            'parent_bot_id' => $parent->id,
            'is_child_bot' => true,
            'bot_opened' => now(),
        ]);
        $childPosition = $this->createOpenPosition($child);

        $this->bindReconciliationService([
            $this->flatResponse(),
            $this->flatResponse(),
        ]);

        $this->artisan('bots:reconcile-position', ['position_id' => $childPosition->id])
            ->expectsOutputToContain('child/copier')
            ->expectsOutputToContain('LOCAL_RECONCILED=YES')
            ->assertExitCode(0);

        $this->assertSame(BotPosition::CLOSE_SOURCE_EXCHANGE_AUTO_CLOSED, $childPosition->fresh()->close_source);
        $this->assertNull($parentPosition->fresh()->close_source);
        $this->assertNotNull($parent->fresh()->bot_opened);
        $this->assertSame((int) $parentPosition->id, (int) $parent->activePosition()->value('id'));
    }

    public function test_dry_run_inspects_flat_exchange_without_mutation(): void
    {
        [$bot, $position] = $this->openPosition();
        $this->bindReconciliationService([
            $this->flatResponse(),
            $this->flatResponse(),
        ]);

        $this->artisan('bots:reconcile-position', [
            'position_id' => $position->id,
            '--dry-run' => true,
        ])
            ->expectsOutputToContain('WOULD_RECONCILE=YES')
            ->expectsOutputToContain('EXCHANGE_FLAT=YES')
            ->expectsOutputToContain('LOCAL_RECONCILED=NO')
            ->expectsOutputToContain('EXCHANGE_CLOSE_SUBMITTED=NO')
            ->assertExitCode(0);

        $this->assertNull($position->fresh()->close_source);
        $this->assertNotNull($bot->fresh()->bot_opened);
        $this->assertSame((int) $position->id, (int) $bot->activePosition()->value('id'));
        $this->assertSame(0, BotHistory::query()->count());
        $this->assertSame(0, BotOrderExecution::query()->count());
    }

    private function openPosition(): array
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'symbol' => 'BTCUSDT',
            'bot_opened' => now(),
        ]);

        return [$bot, $this->createOpenPosition($bot)];
    }

    private function createOpenPosition(Bot $bot, float $entryPrice = 50000): BotPosition
    {
        return BotPosition::query()->create([
            'bot_id' => $bot->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => $entryPrice,
            'price_exit' => null,
            'contracts' => 0.02,
            'pnl' => 0,
            'opening_data' => ['status' => 'open'],
            'closing_data' => null,
            'is_manual_close' => false,
            'close_source' => null,
        ]);
    }

    private function bindReconciliationService(array $positionResponses): void
    {
        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->shouldReceive('position')
            ->times(count($positionResponses))
            ->andReturn(...$positionResponses);
        $adapter->shouldNotReceive('placeMarketOrder');

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldReceive('forAccount')
            ->atLeast()
            ->once()
            ->andReturn($adapter);

        $this->app->instance(
            BotOrderExecutionService::class,
            new BotOrderExecutionService(
                $manager,
                app(BotSettingsService::class)
            )
        );
    }

    private function flatResponse(): array
    {
        return [
            'ok' => true,
            'data' => [
                'positionAmt' => 0,
                'markPrice' => '51000',
            ],
        ];
    }
}
