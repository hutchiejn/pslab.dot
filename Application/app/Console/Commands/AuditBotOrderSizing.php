<?php

namespace App\Console\Commands;

use App\Models\Bot;
use App\Models\BotPosition;
use App\Services\TradingBots\BotOrderSizingSnapshotService;
use Illuminate\Console\Command;

/**
 * Read-only database evidence: no exchange calls, trades, settings mutations,
 * or assumptions that historic trades used current allocation settings.
 */
class AuditBotOrderSizing extends Command
{
    protected $signature = 'bots:audit-order-sizing
        {--bot= : Restrict to a bot ID}
        {--limit=100 : Maximum bots to inspect when --bot is omitted}
        {--json : Emit a machine-readable report}';

    protected $description = 'Read-only audit of configured margin, notional, fills and historical margin displays';

    public function handle(): int
    {
        $rawId = $this->option('bot');
        if ($rawId !== null && (!ctype_digit((string) $rawId) || (int) $rawId < 1)) {
            $this->error('The --bot option must be a positive numeric ID.');
            return self::FAILURE;
        }

        $limit = max(1, min(1000, (int) $this->option('limit')));
        $query = Bot::query()->with(['executionTargets', 'exchangeApiKey.exchange']);
        if ($rawId !== null) {
            $query->whereKey((int) $rawId);
        }
        $bots = $query->orderBy('id')->limit($rawId !== null ? 1 : $limit)->get();
        if ($bots->isEmpty()) {
            $this->error('No bots matched the query.');
            return self::FAILURE;
        }

        $rows = [];
        $warnings = [];
        foreach ($bots as $bot) {
            $targets = $bot->executionTargets;
            $legacy = $targets->isEmpty();
            // The bot-level baseline may still be shown by older views even
            // when one (or more) execution-target records exist.
            $latestBase = $bot->initialMarginHistories()
                ->latest('created_at')->latest('id')->value('amount');
            $contexts = $legacy ? collect([null]) : $targets;
            $positions = $bot->positions()
                ->whereNull('price_exit')->whereNull('close_source')
                ->orderByDesc('id')->limit(250)->get();

            foreach ($contexts as $target) {
                $notional = (float) ($target?->order_size ?? $bot->order_size);
                $leverage = max(1, (int) ($target?->leverage ?? $bot->leverage));
                $margin = $notional > 0 ? $notional / $leverage : null;
                $key = $target?->id;
                $state = $notional > 0 && is_finite($notional) ? 'OK' : 'INVALID_CONFIG';
                if ($state === 'INVALID_CONFIG') {
                    $warnings[] = 'Bot #' . $bot->id . ' target ' . ($key ?? 'legacy') . ': nonpositive order_size; inspect before any new entry.';
                }

                if (($legacy || $targets->count() === 1)
                    && $latestBase !== null && strtolower((string) $bot->investment_type) !== 'compounding'
                    && abs((float) $latestBase - (float) $margin) > max(0.05, (float) $margin * 0.01)) {
                    $state = 'HISTORY_DIFF';
                    $warnings[] = 'Bot #' . $bot->id . ': historical margin ' . $latestBase
                        . ' differs from current order_size/leverage. The order executor uses current order_size.';
                }

                $rows[] = [
                    'bot_id' => (int) $bot->id,
                    'symbol' => (string) $bot->symbol,
                    'target_id' => $key,
                    'leverage' => $leverage,
                    'configured_notional' => round($notional, 8),
                    'configured_initial_margin' => $margin !== null ? round($margin, 8) : null,
                    'history_baseline_margin' => $latestBase !== null ? (float) $latestBase : null,
                    'status' => $state,
                ];
            }

            foreach ($positions as $position) {
                $this->inspectPosition($bot, $position, $rows, $warnings);
            }
        }

        if ($this->option('json')) {
            $this->line(json_encode([
                'read_only' => true,
                'live_exchange_data' => false,
                'configuration' => $rows,
                'warnings' => $warnings,
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        } else {
            $this->table(['Bot', 'Symbol', 'Target', 'Lev', 'Config margin', 'Config notional', 'Status'],
                array_map(static fn (array $row): array => [
                    $row['bot_id'], $row['symbol'], $row['target_id'] ?? 'legacy',
                    $row['leverage'], $row['configured_initial_margin'] ?? '—',
                    $row['configured_notional'], $row['status'],
                ], $rows));
            foreach ($warnings as $warning) {
                $this->warn($warning);
            }
            $this->line('Read-only database inspection. Existing positions may have been opened with earlier configuration, partial fills or different prices.');
        }

        return count($warnings) > 0 ? self::FAILURE : self::SUCCESS;
    }

    /** @param array<int, array<string, mixed>> $rows
     *  @param array<int, string> $warnings
     */
    private function inspectPosition(Bot $bot, BotPosition $position, array &$rows, array &$warnings): void
    {
        $entryPrice = (float) $position->price_entry;
        $quantity = (float) $position->contracts;
        if ($entryPrice <= 0 || $quantity <= 0) {
            return;
        }

        $data = is_array($position->opening_data) ? $position->opening_data : [];
        $snapshot = $data[BotOrderSizingSnapshotService::KEY] ?? null;
        $notional = round($entryPrice * $quantity, 8);
        $requested = is_array($snapshot) && is_numeric($snapshot['requested_notional'] ?? null)
            ? (float) $snapshot['requested_notional'] : null;
        $leverage = is_array($snapshot) && is_numeric($snapshot['leverage'] ?? null)
            ? max(1, (int) $snapshot['leverage'])
            : (is_numeric($data['pslab_entry_leverage'] ?? null)
                ? max(1, (int) $data['pslab_entry_leverage']) : null);
        $status = $requested !== null && $requested > 0
            ? ($notional < $requested * 0.90 || $notional > $requested * 1.10 ? 'FILL_DIFF' : 'FILL_OK')
            : 'LEGACY_NO_INTENT';

        if ($status === 'LEGACY_NO_INTENT' && strtolower((string) $bot->investment_type) !== 'compounding') {
            $target = $bot->executionTargets->firstWhere('id', $position->bot_execution_target_id);
            $currentNotional = (float) ($target?->order_size ?? $bot->order_size);
            if ($currentNotional > 0 && ($notional < $currentNotional * 0.90 || $notional > $currentNotional * 1.10)) {
                $status = 'REVIEW_LEGACY_FILL';
                $warnings[] = 'Bot #' . $bot->id . ' position #' . $position->id
                    . ': filled notional (' . $notional . ') differs from CURRENT configured exposure (' . $currentNotional
                    . '). No entry sizing snapshot exists; settings may have changed since the trade. Check original order evidence.';
            }
        }

        if ($status === 'FILL_DIFF') {
            $warnings[] = 'Bot #' . $bot->id . ' position #' . $position->id
                . ': recorded fill notional (' . $notional . ') differs >10% from captured requested notional (' . $requested
                . '). May be a partial fill; compare the exchange fill/order history before changing settings.';
        }

        $rows[] = [
            'bot_id' => (int) $bot->id,
            'symbol' => (string) ($position->execution_symbol ?: $bot->symbol),
            'target_id' => $position->bot_execution_target_id,
            'leverage' => $leverage ?? '?',
            'configured_notional' => $requested ?? '—',
            'configured_initial_margin' => $leverage !== null ? round($notional / $leverage, 8) : null,
            'history_baseline_margin' => null,
            'status' => 'Position #' . $position->id . ': ' . $status . ' (fill notional ' . $notional . ')',
        ];
    }
}
