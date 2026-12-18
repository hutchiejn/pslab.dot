<?php

namespace App\Console\Commands;

use App\Services\TradingBots\BotScheduledActionExchangeCompatibilityService;
use Illuminate\Console\Command;

class CheckBotScheduledActionCompatibility extends Command
{
    private const PHASE_MARKER = 'SCHEDULED_ACTION_PHASE5_V2';

    protected $signature = 'bots:scheduled-actions-compatibility';
    protected $description = 'Verify all registered exchange drivers and copy-trade architecture are compatible with Scheduled Actions';

    public function handle(BotScheduledActionExchangeCompatibilityService $compatibility): int
    {
        $exchangeRows = collect($compatibility->matrix())->map(function (array $row) {
            $short = $row['scheduled_open_short'] ?? 'blocked';

            return [
                'Driver' => $row['driver'],
                'Registered' => ($row['registered'] ?? false) ? 'YES' : 'NO',
                'Market' => strtoupper((string) ($row['market'] ?? '--')),
                'Price' => ($row['supports_price'] ?? false) ? 'YES' : 'NO',
                'Position' => ($row['supports_position'] ?? false) ? 'YES' : 'NO',
                'Market order' => ($row['supports_market_order'] ?? false) ? 'YES' : 'NO',
                'Open Long' => ($row['scheduled_open_long'] ?? false) ? 'YES' : 'NO',
                'Open Short' => match ($short) {
                    'supported' => 'YES',
                    'blocked_by_policy' => 'POLICY',
                    default => 'NO',
                },
                'Close' => ($row['scheduled_close'] ?? false) ? 'YES' : 'NO',
                'Copy child' => ($row['copy_child'] ?? false) ? 'YES' : 'NO',
                'Scheduled Actions' => ($row['supported'] ?? false) ? 'READY' : 'BLOCKED',
            ];
        })->all();

        $this->newLine();
        $this->info('Exchange compatibility');
        $this->table(
            ['Driver', 'Registered', 'Market', 'Price', 'Position', 'Market order', 'Open Long', 'Open Short', 'Close', 'Copy child', 'Scheduled Actions'],
            $exchangeRows
        );

        $architectureRows = collect($compatibility->architectureChecks())->map(fn (array $check) => [
            'Check' => $check['key'],
            'Status' => ($check['ready'] ?? false) ? 'PASS' : 'FAIL',
            'Detail' => $check['detail'],
        ])->all();

        $this->newLine();
        $this->info('Scheduled Actions architecture / copy-trade invariants');
        $this->table(['Check', 'Status', 'Detail'], $architectureRows);

        if (!$compatibility->allSupported()) {
            $this->newLine();
            $this->error('Scheduled Actions Phase 5 compatibility is BLOCKED. Do not proceed to release hardening.');

            return self::FAILURE;
        }

        $this->newLine();
        $this->info('Scheduled Actions Phase 5 compatibility: PASS for all 10 registered Spot/Futures drivers and the shared copy-trade execution path.');

        return self::SUCCESS;
    }
}