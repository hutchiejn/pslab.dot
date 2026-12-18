<?php

namespace App\Console\Commands;

use App\Models\BotPosition;
use App\Services\TradingBots\BotOrderExecutionService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class ReconcileBotPosition extends Command
{
    protected $signature = 'bots:reconcile-position
        {position_id : Local bot position ID}
        {--dry-run : Verify authoritative exchange state without changing local data}';

    protected $description = 'Reconcile an active local bot position only when the exchange is already flat.';

    public function handle(BotOrderExecutionService $orderExecutionService): int
    {
        $positionId = filter_var(
            $this->argument('position_id'),
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );

        if ($positionId === false) {
            $this->error('Position ID must be a positive integer.');
            $this->reportOutcome('UNKNOWN', 'NO');

            return self::FAILURE;
        }

        $position = BotPosition::query()
            ->with('bot.exchangeApiKey.exchange')
            ->find($positionId);

        if (!$position || !$position->bot) {
            $this->error("Position {$positionId} was not found with an owning bot.");
            $this->reportOutcome('UNKNOWN', 'NO');

            return self::FAILURE;
        }

        $bot = $position->bot;
        $activePositionId = $bot->activePosition()->value('id');

        $this->table(['Field', 'Value'], [
            ['Position ID', $position->id],
            ['Bot ID', $bot->id],
            ['Bot', $bot->name],
            ['Symbol', $bot->symbol],
            ['Bot role', $bot->is_child_bot ? 'child/copier' : 'parent'],
            ['Local state', (int) $activePositionId === (int) $position->id ? 'OPEN / active' : 'not current active position'],
            ['Mode', $this->option('dry-run') ? 'DRY-RUN' : 'APPLY'],
        ]);

        if ((int) $activePositionId !== (int) $position->id
            || $position->price_exit !== null
            || $position->close_source !== null
        ) {
            $this->error('The requested position is not the bot current active position. No action was taken.');
            $this->reportOutcome('UNKNOWN', 'NO');

            return self::FAILURE;
        }

        if (!$bot->exchangeApiKey) {
            $this->error('The bot does not have a valid exchange account. No action was taken.');
            $this->reportOutcome('UNKNOWN', 'NO');

            return self::FAILURE;
        }

        $lock = Cache::lock('bot_execution_' . $bot->id, 120);

        if (!$lock->get()) {
            $this->error('Another operation is already processing this bot. Retry after it finishes.');
            $this->reportOutcome('UNKNOWN', 'NO');

            return self::FAILURE;
        }

        try {
            $result = $orderExecutionService->reconcileAuthoritativeOpenPosition(
                $bot,
                (int) $position->id,
                (bool) $this->option('dry-run')
            );
        } finally {
            $lock->release();
        }

        $status = (string) ($result['status'] ?? 'failed');

        if (in_array($status, ['open', 'direction_mismatch'], true)) {
            $message = $status === 'direction_mismatch'
                ? 'Authoritative exchange result: a position is still OPEN with a direction mismatch. No local reconciliation was performed.'
                : 'Authoritative exchange result: the position is still OPEN. No local reconciliation was performed.';

            $this->error($message);
            $this->line('EXCHANGE_QUANTITY=' . (string) ($result['quantity'] ?? 'unknown'));
            $this->reportOutcome('NO', 'NO');

            return self::FAILURE;
        }

        if ($status === 'would_reconcile_closed') {
            $this->info('Authoritative exchange result: FLAT. Dry-run only; local reconciliation would occur.');
            $this->line('WOULD_RECONCILE=YES');
            $this->line('WOULD_CLOSE_SOURCE=' . (string) ($result['close_source'] ?? 'unknown'));
            $this->reportOutcome('YES', 'NO');

            return self::SUCCESS;
        }

        if ($status === 'reconciled_closed') {
            $this->info('Authoritative exchange result: FLAT. The local position was reconciled as closed.');
            $this->line('CLOSE_SOURCE=' . (string) ($result['close_source'] ?? 'unknown'));
            $this->reportOutcome('YES', 'YES');

            return self::SUCCESS;
        }

        $message = (string) ($result['message'] ?? match ($status) {
            'position_not_active', 'no_local_position' => 'The requested position is no longer the current active position.',
            default => 'The authoritative exchange position could not be safely reconciled.',
        });

        $this->error("Reconciliation aborted ({$status}): {$message}");
        $this->reportOutcome('UNKNOWN', 'NO');

        return self::FAILURE;
    }

    private function reportOutcome(string $exchangeFlat, string $localReconciled): void
    {
        $this->line("EXCHANGE_FLAT={$exchangeFlat}");
        $this->line("LOCAL_RECONCILED={$localReconciled}");
        $this->line('EXCHANGE_CLOSE_SUBMITTED=NO');
    }
}
