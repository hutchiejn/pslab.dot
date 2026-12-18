<?php

namespace Tests\Feature\TradingBots;

use App\Models\Bot;
use App\Models\BotCopier;
use App\Models\BotImportedTrade;
use App\Models\BotShare;
use App\Models\Exchange;
use App\Models\PublicBotSyntheticCopier;
use App\Services\TradingBots\PublicBotCopierService;
use App\Services\TradingBots\PublicBotSyntheticCopierService;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

class PublicBotSyntheticCopierTest extends TestCase
{
    use UsesMinimalTradingBotSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bootMinimalTradingBotSchema();
    }

    public function test_synthetic_copier_starts_at_selected_trade_and_uses_only_later_tradingview_pnl(): void
    {
        [$bot, $exchange] = $this->createPublicBot();
        $this->createImportedTrade($bot, '1', '2026-01-01 10:00:00', 1.0);
        $this->createImportedTrade($bot, '2', '2026-01-02 10:00:00', -0.5);
        $this->createImportedTrade($bot, '3', '2026-01-03 10:00:00', 2.0);

        $syntheticService = app(PublicBotSyntheticCopierService::class);
        $copier = $syntheticService->createFromImportedTrade($bot, [
            'first_name' => 'Joanna',
            'email' => 'joanna@example.com',
            'exchange_id' => $exchange->id,
            'initial_margin' => 100,
            'leverage' => 5,
            'start_source_trade_number' => '2',
        ]);

        $this->assertSame('2026-01-02 10:00:00', $copier->started_at?->toDateTimeString());
        $this->assertSame(7.5, $syntheticService->totalCopiedPnl($copier));

        $copier->setRelation('exchange', $exchange);
        $public = app(PublicBotCopierService::class)->presentSynthetic(
            $copier,
            $bot->importedTrades()->get()
        );

        $this->assertSame([
            'masked_username',
            'masked_email',
            'exchange_name',
            'exchange_logo_url',
            'market_type',
            'initial_margin',
            'leverage',
            'total_copied_pnl',
            'started_at',
        ], array_keys($public));
        $this->assertSame('Jo***', $public['masked_username']);
        $this->assertSame('jo**@example.com', $public['masked_email']);
        $this->assertSame(7.5, $public['total_copied_pnl']);

        $serialized = json_encode($public, JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString('Joanna', $serialized);
        $this->assertStringNotContainsString('joanna@example.com', $serialized);

        $paginator = app(PublicBotCopierService::class)->paginateForParent($bot);
        $this->assertSame(1, $paginator->total());
        $this->assertSame('Jo***', $paginator->items()[0]['masked_username']);
    }

    public function test_synthetic_copiers_cannot_share_a_copying_start_date(): void
    {
        [$bot, $exchange] = $this->createPublicBot();
        $this->createImportedTrade($bot, '10', '2026-02-01 09:00:00', 1.0);
        $this->createImportedTrade($bot, '11', '2026-02-01 16:00:00', 2.0);

        $service = app(PublicBotSyntheticCopierService::class);
        $this->assertCount(1, $service->startTradeOptions($bot));
        $service->createFromImportedTrade($bot, $this->copierData($exchange, '10', 'Ana'));

        try {
            $service->createFromImportedTrade($bot, $this->copierData($exchange, '11', 'Bea'));
            $this->fail('A duplicate synthetic copying start date should be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('start_source_trade_number', $exception->errors());
        }

        $this->assertSame(1, $bot->syntheticCopiers()->count());
    }

    public function test_synthetic_start_dates_follow_reimported_trade_numbers_and_missing_starts_are_removed(): void
    {
        [$bot, $exchange] = $this->createPublicBot();
        $this->createImportedTrade($bot, '1', '2026-03-01 08:00:00', 1.0);
        $this->createImportedTrade($bot, '2', '2026-03-02 08:00:00', 1.0);

        $service = app(PublicBotSyntheticCopierService::class);
        $service->createFromImportedTrade($bot, $this->copierData($exchange, '1', 'Cara'));
        $service->createFromImportedTrade($bot, $this->copierData($exchange, '2', 'Dana'));

        $bot->importedTrades()->delete();
        $this->createImportedTrade($bot, '1', '2026-04-10 12:30:00', 3.0);

        $service->synchronizeWithImportedTrades($bot);

        $remaining = $bot->syntheticCopiers()->sole();
        $this->assertSame('1', $remaining->start_source_trade_number);
        $this->assertSame('2026-04-10 12:30:00', $remaining->started_at?->toDateTimeString());
    }

    public function test_marketplace_count_combines_real_and_synthetic_copiers(): void
    {
        $bot = new Bot();
        $bot->setAttribute('active_copiers_count', 2);
        $bot->setAttribute('synthetic_copiers_count', 3);

        $this->assertSame(5, $bot->marketplace_copiers_count);
    }

    public function test_copier_summary_combines_real_child_pnl_and_tradingview_aligned_synthetic_pnl(): void
    {
        [$bot, $exchange] = $this->createPublicBot();
        $this->createImportedTrade($bot, '1', '2026-06-01 10:00:00', 1.0);

        $syntheticService = app(PublicBotSyntheticCopierService::class);
        $syntheticService->createFromImportedTrade($bot, [
            'first_name' => 'Faye',
            'email' => 'faye@example.com',
            'exchange_id' => $exchange->id,
            'initial_margin' => 100,
            'leverage' => 5,
            'start_source_trade_number' => '1',
        ]);

        $copierUser = $this->createSubscribedUser();
        $copierAccount = $this->createExchangeApiKey($copierUser, $exchange);
        $childBot = $this->createBot($copierUser, $copierAccount, [
            'name' => 'Real Copier Child',
            'symbol' => 'BTCUSDT',
            'parent_bot_id' => $bot->id,
            'is_child_bot' => true,
            'cumulative_pnl' => -2.25,
        ]);
        $share = BotShare::create([
            'parent_bot_id' => $bot->id,
            'owner_user_id' => $bot->user_id,
            'share_code' => 'summary-share-code',
            'source' => 'marketplace',
            'status' => 'active',
        ]);
        BotCopier::create([
            'share_id' => $share->id,
            'parent_bot_id' => $bot->id,
            'child_bot_id' => $childBot->id,
            'copier_user_id' => $copierUser->id,
            'status' => 'active',
            'initial_margin' => 25,
            'started_at' => '2026-06-02 10:00:00',
        ]);

        $summary = app(PublicBotCopierService::class)->summaryForParent($bot);

        $this->assertSame(2, $summary['active_count']);
        $this->assertSame(2.75, $summary['total_copier_pnl']);

        $this->get(route('public-bots.show', $bot->public_slug))
            ->assertOk()
            ->assertSee('Total Copier PNL')
            ->assertSee('+2.75 USDT');
    }

    public function test_admin_can_add_and_remove_a_synthetic_copier_for_an_imported_trade(): void
    {
        $admin = $this->createAdmin();
        [$bot, $exchange] = $this->createPublicBot();
        $this->createImportedTrade($bot, '20', '2026-05-05 14:00:00', 1.25);

        $this->actingAs($admin, 'admin')
            ->post(route('admin.trading-bots.public.synthetic-copiers.store', $bot), [
                'first_name' => 'Ella',
                'email' => 'ella@example.com',
                'exchange_id' => $exchange->id,
                'initial_margin' => 30,
                'leverage' => 8,
                'start_source_trade_number' => '20',
            ])
            ->assertRedirect(route('admin.trading-bots.public.edit', $bot));

        $copier = PublicBotSyntheticCopier::query()->sole();
        $this->assertSame($bot->id, $copier->bot_id);
        $this->assertSame('2026-05-05 14:00:00', $copier->started_at?->toDateTimeString());

        $this->actingAs($admin, 'admin')
            ->get(route('admin.trading-bots.public.edit', $bot))
            ->assertOk()
            ->assertSee('Synthetic Marketplace Copiers')
            ->assertSee('Ella');

        $this->actingAs($admin, 'admin')
            ->delete(route('admin.trading-bots.public.synthetic-copiers.destroy', [$bot, $copier]))
            ->assertRedirect(route('admin.trading-bots.public.edit', $bot));

        $this->assertDatabaseCount('public_bot_synthetic_copiers', 0);
    }

    public function test_admin_can_generate_fifty_random_marketplace_only_copiers_from_the_modal_flow(): void
    {
        $admin = $this->createAdmin();
        [$bot, $exchange] = $this->createPublicBot();
        $firstEntry = new \DateTimeImmutable('2026-01-01 10:00:00');

        foreach (range(1, 50) as $tradeNumber) {
            $this->createImportedTrade(
                $bot,
                (string) $tradeNumber,
                $firstEntry->modify('+' . ($tradeNumber - 1) . ' days')->format('Y-m-d H:i:s'),
                1.0
            );
        }

        $this->actingAs($admin, 'admin')
            ->post(route('admin.trading-bots.public.synthetic-copiers.random', $bot), [
                'copier_count' => 50,
            ])
            ->assertRedirect(route('admin.trading-bots.public.edit', $bot));

        $copiers = PublicBotSyntheticCopier::query()->get();

        $this->assertCount(50, $copiers);
        $this->assertSame(50, $copiers->pluck('start_source_trade_number')->unique()->count());
        $this->assertSame(50, $copiers->map(
            fn (PublicBotSyntheticCopier $copier): string => $copier->started_at->toDateString()
        )->unique()->count());
        $this->assertTrue($copiers->every(
            fn (PublicBotSyntheticCopier $copier): bool => $copier->exchange_id === $exchange->id
                && preg_match('/@(gmail\.com|yahoo\.com|outlook\.com|hotmail\.com|icloud\.com)$/', $copier->email) === 1
                && (float) $copier->initial_margin > 0
                && $copier->leverage >= 1
                && $copier->leverage <= 50
        ));
        $this->assertSame(1, Bot::query()->count());
        $this->assertSame(0, Bot::query()->where('is_child_bot', true)->count());
        $this->assertSame(0, app(PublicBotSyntheticCopierService::class)->availableStartTradeCount($bot));

        $this->actingAs($admin, 'admin')
            ->get(route('admin.trading-bots.public.edit', $bot))
            ->assertOk()
            ->assertSee('Generate Random Copiers')
            ->assertSee('randomSyntheticCopiersModal', false)
            ->assertSee('Number of Copiers')
            ->assertSee('Start Year (Optional)')
            ->assertSee('Random across all available years');
    }

    public function test_random_copier_generation_can_be_limited_to_a_specific_year(): void
    {
        $admin = $this->createAdmin();
        [$bot] = $this->createPublicBot();
        $this->createImportedTrade($bot, '1', '2024-02-01 10:00:00', 1.0);
        $this->createImportedTrade($bot, '2', '2024-03-01 10:00:00', 1.0);
        $this->createImportedTrade($bot, '3', '2025-02-01 10:00:00', 1.0);

        $this->actingAs($admin, 'admin')
            ->post(route('admin.trading-bots.public.synthetic-copiers.random', $bot), [
                'copier_count' => 2,
                'start_year' => 2024,
            ])
            ->assertRedirect(route('admin.trading-bots.public.edit', $bot));

        $copiers = PublicBotSyntheticCopier::query()->get();

        $this->assertCount(2, $copiers);
        $this->assertSame([2024], $copiers->map(
            fn (PublicBotSyntheticCopier $copier): int => (int) $copier->started_at->year
        )->unique()->values()->all());
    }

    public function test_blank_start_year_randomizes_across_every_available_imported_year(): void
    {
        $admin = $this->createAdmin();
        [$bot] = $this->createPublicBot();
        $this->createImportedTrade($bot, '1', '2024-02-01 10:00:00', 1.0);
        $this->createImportedTrade($bot, '2', '2025-02-01 10:00:00', 1.0);

        $this->actingAs($admin, 'admin')
            ->post(route('admin.trading-bots.public.synthetic-copiers.random', $bot), [
                'copier_count' => 2,
                'start_year' => '',
            ])
            ->assertRedirect(route('admin.trading-bots.public.edit', $bot));

        $years = PublicBotSyntheticCopier::query()
            ->get()
            ->map(fn (PublicBotSyntheticCopier $copier): int => (int) $copier->started_at->year)
            ->sort()
            ->values()
            ->all();

        $this->assertSame([2024, 2025], $years);
    }

    public function test_random_copier_generation_rejects_more_than_the_unused_start_dates_without_partial_rows(): void
    {
        $admin = $this->createAdmin();
        [$bot] = $this->createPublicBot();
        $this->createImportedTrade($bot, '1', '2026-07-01 10:00:00', 1.0);
        $this->createImportedTrade($bot, '2', '2026-07-02 10:00:00', 1.0);

        $this->actingAs($admin, 'admin')
            ->from(route('admin.trading-bots.public.edit', $bot))
            ->post(route('admin.trading-bots.public.synthetic-copiers.random', $bot), [
                'copier_count' => 3,
            ])
            ->assertRedirect(route('admin.trading-bots.public.edit', $bot))
            ->assertSessionHasErrors('copier_count');

        $this->assertDatabaseCount('public_bot_synthetic_copiers', 0);
    }

    private function createPublicBot(): array
    {
        $exchange = $this->createExchange([
            'name' => 'Binance Futures',
            'driver' => Exchange::DRIVER_BINANCE_FUTURES,
            'vendor' => Exchange::VENDOR_BINANCE,
            'market_type' => Exchange::MARKET_TYPE_FUTURES,
        ]);
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'name' => 'Synthetic Copier Bot',
            'symbol' => 'BTCUSDT',
            'is_public' => true,
            'public_title' => 'Synthetic Copier Bot',
            'public_slug' => 'synthetic-copier-bot',
            'order_size' => 100,
            'leverage' => 1,
        ]);

        return [$bot, $exchange];
    }

    private function createImportedTrade(
        Bot $bot,
        string $tradeNumber,
        string $entryAt,
        float $netPnlUsdt
    ): BotImportedTrade {
        return BotImportedTrade::create([
            'bot_id' => $bot->id,
            'source' => BotImportedTrade::SOURCE_TRADINGVIEW,
            'source_trade_number' => $tradeNumber,
            'direction' => 'long',
            'entry_at' => $entryAt,
            'exit_at' => date('Y-m-d H:i:s', strtotime($entryAt . ' +1 hour')),
            'entry_price' => 100,
            'exit_price' => 101,
            'position_size_qty' => 1,
            'position_size_value' => 100,
            'net_pnl_usdt' => $netPnlUsdt,
            'net_pnl_percent' => $netPnlUsdt,
            'source_file_name' => 'history.xlsx',
            'source_file_hash' => str_repeat('a', 64),
            'source_symbol' => 'BINANCE:BTCUSDT.P',
        ]);
    }

    private function copierData(
        Exchange $exchange,
        string $tradeNumber,
        string $firstName
    ): array {
        return [
            'first_name' => $firstName,
            'email' => mb_strtolower($firstName) . '@example.com',
            'exchange_id' => $exchange->id,
            'initial_margin' => 25,
            'leverage' => 10,
            'start_source_trade_number' => $tradeNumber,
        ];
    }
}
