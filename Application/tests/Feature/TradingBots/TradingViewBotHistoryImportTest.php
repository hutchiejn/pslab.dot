<?php

namespace Tests\Feature\TradingBots;

use App\Models\Bot;
use App\Models\BotImportedTrade;
use App\Services\TradingBots\BotPerformanceBreakdownService;
use App\Services\TradingBots\PublicBotPerformanceService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

class TradingViewBotHistoryImportTest extends TestCase
{
    use UsesMinimalTradingBotSchema;

    private array $temporaryFiles = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->bootMinimalTradingBotSchema();
    }

    protected function tearDown(): void
    {
        foreach ($this->temporaryFiles as $path) {
            @unlink($path);
        }

        parent::tearDown();
    }

    public function test_admin_can_import_tradingview_history_for_a_public_parent_bot(): void
    {
        [$admin, $bot] = $this->createAdminAndBot();

        $response = $this
            ->actingAs($admin, 'admin')
            ->post(route('admin.trading-bots.public.tradingview-history.import', $bot), [
                'tradingview_history' => $this->tradingViewWorkbook([
                    $this->trade(1, 'Long', '2026-01-01 10:00:00', '2026-01-02 10:00:00', 65000, 65500, 10),
                    $this->trade(2, 'Short', '2026-01-03 10:00:00', '2026-01-04 10:00:00', 66000, 65750, -2),
                ]),
            ]);

        $response->assertRedirect(route('admin.trading-bots.public.edit', $bot));

        $this->assertSame(2, BotImportedTrade::query()->where('bot_id', $bot->id)->count());

        $first = BotImportedTrade::query()
            ->where('bot_id', $bot->id)
            ->oldest('exit_at')
            ->firstOrFail();

        $this->assertSame(BotImportedTrade::SOURCE_TRADINGVIEW, $first->source);
        $this->assertSame('1', $first->source_trade_number);
        $this->assertSame('long', $first->direction);
        $this->assertSame(10.0, (float) $first->net_pnl_usdt);
        $this->assertSame('BINANCE:BTCUSDT.P', $first->source_symbol);
        $this->assertSame($admin->id, $first->imported_by_admin_id);
    }

    public function test_reupload_replaces_previous_tradingview_history_instead_of_duplicating_it(): void
    {
        [$admin, $bot] = $this->createAdminAndBot();

        $this->actingAs($admin, 'admin')
            ->post(route('admin.trading-bots.public.tradingview-history.import', $bot), [
                'tradingview_history' => $this->tradingViewWorkbook([
                    $this->trade(1, 'Long', '2026-01-01 10:00:00', '2026-01-02 10:00:00', 65000, 65500, 10),
                    $this->trade(2, 'Short', '2026-01-03 10:00:00', '2026-01-04 10:00:00', 66000, 65750, -2),
                ]),
            ])
            ->assertRedirect();

        $bot->syntheticCopiers()->create([
            'exchange_id' => $bot->exchangeApiKey->exchange_id,
            'first_name' => 'Synthetic',
            'email' => 'synthetic@example.com',
            'initial_margin' => 25,
            'leverage' => 10,
            'start_source_trade_number' => '1',
            'started_at' => '2026-01-01 10:00:00',
        ]);

        $this->actingAs($admin, 'admin')
            ->post(route('admin.trading-bots.public.tradingview-history.import', $bot), [
                'tradingview_history' => $this->tradingViewWorkbook([
                    $this->trade(7, 'Long', '2026-01-05 10:00:00', '2026-01-06 10:00:00', 67000, 67500, 4),
                ]),
            ])
            ->assertRedirect();

        $this->assertSame(1, BotImportedTrade::query()->where('bot_id', $bot->id)->count());
        $this->assertDatabaseHas('bot_imported_trades', [
            'bot_id' => $bot->id,
            'source_trade_number' => '7',
        ]);
        $this->assertDatabaseMissing('bot_imported_trades', [
            'bot_id' => $bot->id,
            'source_trade_number' => '1',
        ]);
        $this->assertSame(0, $bot->syntheticCopiers()->count());
    }

    public function test_import_rejects_a_workbook_for_the_wrong_symbol(): void
    {
        [$admin, $bot] = $this->createAdminAndBot();

        $response = $this
            ->from(route('admin.trading-bots.public.edit', $bot))
            ->actingAs($admin, 'admin')
            ->post(route('admin.trading-bots.public.tradingview-history.import', $bot), [
                'tradingview_history' => $this->tradingViewWorkbook([
                    $this->trade(1, 'Long', '2026-01-01 10:00:00', '2026-01-02 10:00:00', 65000, 65500, 10),
                ], 'BINANCE:ETHUSDT.P'),
            ]);

        $response->assertRedirect(route('admin.trading-bots.public.edit', $bot));
        $response->assertSessionHasErrors('tradingview_history');
        $this->assertSame(0, BotImportedTrade::query()->where('bot_id', $bot->id)->count());
    }

    public function test_import_automatically_excludes_tradingview_trades_at_or_after_the_first_real_bot_position(): void
    {
        [$admin, $bot] = $this->createAdminAndBot();

        DB::table('bot_positions')->insert([
            'bot_id' => $bot->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 67000,
            'price_exit' => null,
            'contracts' => 0.001,
            'pnl' => 0,
            'opening_data' => json_encode(['status' => 'open']),
            'closing_data' => null,
            'is_manual_close' => false,
            'close_source' => null,
            'created_at' => '2026-01-04 09:00:00',
            'updated_at' => '2026-01-04 09:00:00',
        ]);

        $response = $this
            ->from(route('admin.trading-bots.public.edit', $bot))
            ->actingAs($admin, 'admin')
            ->post(route('admin.trading-bots.public.tradingview-history.import', $bot), [
                'tradingview_history' => $this->tradingViewWorkbook([
                    $this->trade(1, 'Long', '2026-01-01 10:00:00', '2026-01-02 10:00:00', 64000, 64500, 10),
                    $this->trade(2, 'Long', '2026-01-03 10:00:00', '2026-01-04 10:00:00', 65000, 65500, 10),
                    $this->trade(3, 'Short', '2026-01-04 10:00:00', '2026-01-05 10:00:00', 66000, 65750, -2),
                ]),
            ]);

        $response->assertRedirect(route('admin.trading-bots.public.edit', $bot));
        $response->assertSessionHasNoErrors();

        $this->assertSame(1, BotImportedTrade::query()->where('bot_id', $bot->id)->count());
        $this->assertDatabaseHas('bot_imported_trades', [
            'bot_id' => $bot->id,
            'source_trade_number' => '1',
        ]);
        $this->assertDatabaseMissing('bot_imported_trades', [
            'bot_id' => $bot->id,
            'source_trade_number' => '2',
        ]);
        $this->assertDatabaseMissing('bot_imported_trades', [
            'bot_id' => $bot->id,
            'source_trade_number' => '3',
        ]);
    }

    public function test_import_recalculates_tradingview_money_using_the_parent_original_margin_and_leverage(): void
    {
        [$admin, $bot] = $this->createAdminAndBot();

        DB::table('bot_leverage_histories')->insert([
            'bot_id' => $bot->id,
            'leverage' => 40,
            'created_at' => '2025-12-01 00:00:00',
            'updated_at' => '2025-12-01 00:00:00',
        ]);

        DB::table('bot_order_size_histories')->insert([
            'bot_id' => $bot->id,
            'amount' => 12000,
            'created_at' => '2025-12-01 00:00:00',
            'updated_at' => '2025-12-01 00:00:00',
        ]);

        DB::table('bot_initial_margin_histories')->insert([
            'bot_id' => $bot->id,
            'amount' => 300,
            'created_at' => '2025-12-01 00:00:00',
            'updated_at' => '2025-12-01 00:00:00',
        ]);

        $bot->update([
            'order_size' => 10000,
            'leverage' => 20,
        ]);

        $this->actingAs($admin, 'admin')
            ->post(route('admin.trading-bots.public.tradingview-history.import', $bot), [
                'tradingview_history' => $this->tradingViewWorkbook([
                    $this->trade(1, 'Long', '2026-01-01 10:00:00', '2026-01-02 10:00:00', 65000, 64500, -10),
                ]),
            ])
            ->assertRedirect(route('admin.trading-bots.public.edit', $bot))
            ->assertSessionHasNoErrors();

        $imported = BotImportedTrade::query()
            ->where('bot_id', $bot->id)
            ->firstOrFail();

        // Workbook source: -10 / 5000 = -0.2%.
        // Parent original config: 300 margin * 40x = 12000 position size.
        $this->assertSame(12000.0, (float) $imported->position_size_value);
        $this->assertEqualsWithDelta(0.184616, (float) $imported->position_size_qty, 0.0000001);
        $this->assertSame(-0.2, (float) $imported->net_pnl_percent);
        $this->assertSame(-24.0, (float) $imported->net_pnl_usdt);

        $publicMetrics = app(PublicBotPerformanceService::class)->data($bot);

        $this->assertSame(-24.0, (float) $publicMetrics['summary_cumulative_pnl']);
        $this->assertSame(12000.0, (float) $publicMetrics['trade_breakdown'][0]['position_size_value']);
    }

    public function test_public_performance_includes_imported_history_while_user_metrics_start_with_real_bot_positions(): void
    {
        [$admin, $bot] = $this->createAdminAndBot();

        $this->actingAs($admin, 'admin')
            ->post(route('admin.trading-bots.public.tradingview-history.import', $bot), [
                'tradingview_history' => $this->tradingViewWorkbook([
                    $this->trade(1, 'Long', '2026-01-01 10:00:00', '2026-01-02 10:00:00', 65000, 65500, 10),
                    $this->trade(2, 'Short', '2026-01-03 10:00:00', '2026-01-04 10:00:00', 66000, 65750, -2),
                ]),
            ])
            ->assertRedirect();

        DB::table('bot_positions')->insert([
            'bot_id' => $bot->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 67000,
            'price_exit' => 67500,
            'contracts' => 0.001,
            'pnl' => 5,
            'gross_pnl' => 5,
            'closed_pnl' => 5,
            'opening_data' => json_encode(['status' => 'open']),
            'closing_data' => json_encode(['status' => 'closed']),
            'is_manual_close' => false,
            'close_source' => 'bot_signal',
            'close_status' => 'synced',
            'close_requested_at' => '2026-01-06 10:00:00',
            'close_synced_at' => '2026-01-06 10:01:00',
            'created_at' => '2026-01-05 10:00:00',
            'updated_at' => '2026-01-06 10:01:00',
        ]);

        // Authenticated bot details start at the bot's first real trade.
        $userMetrics = app(BotPerformanceBreakdownService::class)->metricsData($bot);

        $this->assertSame(1, $userMetrics['summary_total_trades']);
        $this->assertSame(5.0, (float) $userMetrics['summary_cumulative_pnl']);
        $this->assertCount(1, $userMetrics['trade_breakdown']);
        $this->assertSame(1, $userMetrics['trade_breakdown'][0]['trade_number']);
        $this->assertSame('bot_execution', $userMetrics['trade_breakdown'][0]['source']);
        $this->assertSame(5.0, (float) $userMetrics['trade_breakdown'][0]['cumulative_pnl_usdt']);

        // The public Marketplace view intentionally keeps the uploaded history.
        $publicMetrics = app(PublicBotPerformanceService::class)->data($bot);

        $this->assertSame(3, $publicMetrics['summary_total_trades']);
        $this->assertSame(13.0, (float) $publicMetrics['summary_cumulative_pnl']);
        $this->assertCount(3, $publicMetrics['trade_breakdown']);
        $this->assertSame(3, $publicMetrics['trade_breakdown'][0]['trade_number']);
        $this->assertSame(13.0, (float) $publicMetrics['trade_breakdown'][0]['cumulative_pnl_usdt']);
        $this->assertSame(2, $publicMetrics['trade_breakdown'][1]['trade_number']);
        $this->assertSame(1, $publicMetrics['trade_breakdown'][2]['trade_number']);
    }
    public function test_admin_can_clear_only_imported_history_without_touching_real_positions(): void
    {
        [$admin, $bot] = $this->createAdminAndBot();

        $this->actingAs($admin, 'admin')
            ->post(route('admin.trading-bots.public.tradingview-history.import', $bot), [
                'tradingview_history' => $this->tradingViewWorkbook([
                    $this->trade(1, 'Long', '2026-01-01 10:00:00', '2026-01-02 10:00:00', 65000, 65500, 10),
                ]),
            ])
            ->assertRedirect();

        $bot->syntheticCopiers()->create([
            'exchange_id' => $bot->exchangeApiKey->exchange_id,
            'first_name' => 'Synthetic',
            'email' => 'synthetic@example.com',
            'initial_margin' => 25,
            'leverage' => 10,
            'start_source_trade_number' => '1',
            'started_at' => '2026-01-01 10:00:00',
        ]);

        DB::table('bot_positions')->insert([
            'bot_id' => $bot->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 67000,
            'price_exit' => 67500,
            'contracts' => 0.001,
            'pnl' => 5,
            'gross_pnl' => 5,
            'closed_pnl' => 5,
            'opening_data' => json_encode(['status' => 'open']),
            'closing_data' => json_encode(['status' => 'closed']),
            'is_manual_close' => false,
            'close_source' => 'bot_signal',
            'close_status' => 'synced',
            'close_requested_at' => '2026-01-04 10:00:00',
            'close_synced_at' => '2026-01-04 10:01:00',
            'created_at' => '2026-01-03 10:00:00',
            'updated_at' => '2026-01-04 10:01:00',
        ]);

        $this->actingAs($admin, 'admin')
            ->delete(route('admin.trading-bots.public.tradingview-history.clear', $bot))
            ->assertRedirect(route('admin.trading-bots.public.edit', $bot));

        $this->assertSame(0, BotImportedTrade::query()->where('bot_id', $bot->id)->count());
        $this->assertSame(0, $bot->syntheticCopiers()->count());
        $this->assertSame(1, DB::table('bot_positions')->where('bot_id', $bot->id)->count());
    }

    public function test_import_uses_real_tradingview_size_headers_for_precise_raw_ratio_recalculation(): void
    {
        [$admin, $bot] = $this->createAdminAndBot();

        DB::table('bot_leverage_histories')->insert([
            'bot_id' => $bot->id,
            'leverage' => 10,
            'created_at' => '2025-12-01 00:00:00',
            'updated_at' => '2025-12-01 00:00:00',
        ]);

        DB::table('bot_order_size_histories')->insert([
            'bot_id' => $bot->id,
            'amount' => 250,
            'created_at' => '2025-12-01 00:00:00',
            'updated_at' => '2025-12-01 00:00:00',
        ]);

        DB::table('bot_initial_margin_histories')->insert([
            'bot_id' => $bot->id,
            'amount' => 25,
            'created_at' => '2025-12-01 00:00:00',
            'updated_at' => '2025-12-01 00:00:00',
        ]);

        // Deliberately change current settings so the test also proves that the
        // original parent history remains authoritative for imported history.
        $bot->update([
            'order_size' => 1000,
            'leverage' => 20,
        ]);

        $this->actingAs($admin, 'admin')
            ->post(route('admin.trading-bots.public.tradingview-history.import', $bot), [
                'tradingview_history' => $this->tradingViewWorkbookWithRealSizeHeaders(
                    rawPositionQty: 0.153846,
                    rawPositionValue: 9999.990744,
                    rawNetPnlUsdt: 19345.19,
                    roundedReturnPercent: 193.26
                ),
            ])
            ->assertRedirect(route('admin.trading-bots.public.edit', $bot))
            ->assertSessionHasNoErrors();

        $imported = BotImportedTrade::query()
            ->where('bot_id', $bot->id)
            ->firstOrFail();

        // Raw TradingView return:
        // 19345.19 / 9999.990744 * 100 = 193.452079059244...
        //
        // Original PSLAB parent position:
        // 25 margin * 10x leverage = 250 USDT.
        //
        // Precise parent-sized P&L:
        // 250 * 193.452079059244% = 483.630197648...
        //
        // If the parser fails to recognize "Size (value)", the calculator would
        // fall back to the rounded 193.26% workbook column and incorrectly store
        // 483.15 USDT instead.
        $this->assertEqualsWithDelta(
            250.0,
            (float) $imported->position_size_value,
            0.00000001
        );
        $this->assertEqualsWithDelta(
            193.45207906,
            (float) $imported->net_pnl_percent,
            0.00000001
        );
        $this->assertEqualsWithDelta(
            483.63019765,
            (float) $imported->net_pnl_usdt,
            0.00000001
        );
        // AnalysisConfig intentionally rounds positive position quantity UP
        // to six decimals, so 250 / 65000 becomes 0.003847 rather than the
        // unrounded 0.003846153846...
        $this->assertEqualsWithDelta(
            0.003847,
            (float) $imported->position_size_qty,
            0.00000001
        );

        $this->assertNotSame(
            193.26,
            round((float) $imported->net_pnl_percent, 8),
            'Importer must not fall back to TradingView rounded Return %.'
        );
        $this->assertNotSame(
            483.15,
            round((float) $imported->net_pnl_usdt, 8),
            'Importer must not calculate parent P&L from the rounded Return %.'
        );
    }

    private function tradingViewWorkbookWithRealSizeHeaders(
        float $rawPositionQty,
        float $rawPositionValue,
        float $rawNetPnlUsdt,
        float $roundedReturnPercent,
        string $symbol = 'BINANCE:BTCUSDT.P'
    ): UploadedFile {
        $spreadsheet = new Spreadsheet();
        $tradeSheet = $spreadsheet->getActiveSheet();
        $tradeSheet->setTitle('List of trades');

        // These are the actual TradingView Strategy Tester headings that
        // normalize to size_qty, size_value, net_pnl_usdt, and return.
        $tradeSheet->fromArray([
            'Trade #',
            'Type',
            'Date and time',
            'Signal',
            'Price USDT',
            'Size (qty)',
            'Size (value)',
            'Net PnL USDT',
            'Return %',
        ], null, 'A1');

        $common = [
            $rawPositionQty,
            $rawPositionValue,
            $rawNetPnlUsdt,
            $roundedReturnPercent,
        ];

        $tradeSheet->fromArray(array_merge([
            14,
            'Exit long',
            '2021-01-24 10:00:00',
            'Long Exit',
            66000,
        ], $common), null, 'A2');

        $tradeSheet->fromArray(array_merge([
            14,
            'Entry long',
            '2021-01-23 10:00:00',
            'Long',
            65000,
        ], $common), null, 'A3');

        $properties = $spreadsheet->createSheet();
        $properties->setTitle('Properties');
        $properties->fromArray([
            ['name', 'value'],
            ['Symbol', $symbol],
            ['Timeframe', '1 hour'],
            ['Currency', 'USDT'],
        ], null, 'A1');

        $path = sys_get_temp_dir()
            . DIRECTORY_SEPARATOR
            . 'psl-tradingview-real-size-headers-'
            . Str::uuid()
            . '.xlsx';

        (new Xlsx($spreadsheet))->save($path);
        $spreadsheet->disconnectWorksheets();

        $this->temporaryFiles[] = $path;

        return new UploadedFile(
            $path,
            basename($path),
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true
        );
    }
    private function createAdminAndBot(): array
    {
        $admin = $this->createAdmin();
        $exchange = $this->createExchange(['name' => 'Binance Futures']);
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);

        $bot = $this->createBot($user, $account, [
            'name' => 'TradingView History Bot',
            'symbol' => 'BTCUSDT',
            'is_public' => true,
            'public_title' => 'TradingView History Bot',
            'public_slug' => 'tradingview-history-bot',
            'order_size' => 5000,
        ]);

        return [$admin, $bot];
    }

    private function trade(
        int $number,
        string $direction,
        string $entryAt,
        string $exitAt,
        float $entryPrice,
        float $exitPrice,
        float $netPnl
    ): array {
        return compact(
            'number',
            'direction',
            'entryAt',
            'exitAt',
            'entryPrice',
            'exitPrice',
            'netPnl'
        );
    }

    private function tradingViewWorkbook(
        array $trades,
        string $symbol = 'BINANCE:BTCUSDT.P'
    ): UploadedFile {
        $spreadsheet = new Spreadsheet();
        $tradeSheet = $spreadsheet->getActiveSheet();
        $tradeSheet->setTitle('List of trades');

        $headers = [
            'Trade #',
            'Type',
            'Date and time',
            'Signal',
            'Price USDT',
            'Position size (qty)',
            'Position size (value)',
            'Net P&L USDT',
            'Net P&L %',
            'Favorable excursion USDT',
            'Favorable excursion %',
            'Adverse excursion USDT',
            'Adverse excursion %',
            'Cumulative P&L USDT',
            'Cumulative P&L %',
        ];

        $tradeSheet->fromArray($headers, null, 'A1');

        $row = 2;
        $cumulativePnl = 0.0;

        foreach ($trades as $trade) {
            $cumulativePnl += (float) $trade['netPnl'];
            $direction = ucfirst(strtolower((string) $trade['direction']));
            $positionValue = 5000.0;
            $netPercent = ((float) $trade['netPnl'] / $positionValue) * 100;

            $common = [
                0.1,
                $positionValue,
                (float) $trade['netPnl'],
                $netPercent,
                0,
                0,
                0,
                0,
                $cumulativePnl,
                ($cumulativePnl / $positionValue) * 100,
            ];

            $tradeSheet->fromArray(array_merge([
                $trade['number'],
                'Exit ' . strtolower($direction),
                $trade['exitAt'],
                $direction . ' Exit',
                $trade['exitPrice'],
            ], $common), null, 'A' . $row++);

            $tradeSheet->fromArray(array_merge([
                $trade['number'],
                'Entry ' . strtolower($direction),
                $trade['entryAt'],
                $direction,
                $trade['entryPrice'],
            ], $common), null, 'A' . $row++);
        }

        $properties = $spreadsheet->createSheet();
        $properties->setTitle('Properties');
        $properties->fromArray([
            ['name', 'value'],
            ['Symbol', $symbol],
            ['Timeframe', '1 hour'],
            ['Currency', 'USDT'],
        ], null, 'A1');

        $path = sys_get_temp_dir()
            . DIRECTORY_SEPARATOR
            . 'psl-tradingview-history-'
            . Str::uuid()
            . '.xlsx';

        (new Xlsx($spreadsheet))->save($path);
        $spreadsheet->disconnectWorksheets();

        $this->temporaryFiles[] = $path;

        return new UploadedFile(
            $path,
            basename($path),
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true
        );
    }
}
