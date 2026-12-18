<?php

namespace App\Jobs;

use App\Models\Bot;
use App\Models\BotHistory;
use App\Services\System\SystemOperationsMonitorService;
use App\Services\TradingBots\BotCopyTradeExecutionService;
use App\Services\TradingBots\BotCopyExecutionCoverageService;
use Illuminate\Support\Facades\Log;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class ExecuteChildBotAction implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 20;
    public int $timeout = 120;

    public function __construct(
        public int $childBotId,
        public string $action,
        public array $context = []
    ) {
    }

    public function handle(BotCopyTradeExecutionService $copyService): void
    {
        $operations = app(SystemOperationsMonitorService::class);
        $child = Bot::with(['exchangeApiKey', 'user.subscription', 'parentBot'])
            ->find($this->childBotId);

        if (!$child) {
            return;
        }

        $operations->tagCurrentQueueRun(
            $this->job,
            (int) $child->user_id,
            (int) $child->id,
            'Copy trading execution'
        );

        try {
            $result = $copyService->executeForChild($child, $this->action, $this->context);

            if (($result['status'] ?? null) === 'pending') {
                $this->release(5);

                return;
            }

            // Save a sanitized, per-target result snapshot for the Copy Trading UI.
            // This records an already completed action; it never retries or sizes orders.
            // A display/logging failure must not cause an executed trade to run again.
            if (count($result['target_results'] ?? []) > 1) {
                try {
                    app(BotCopyExecutionCoverageService::class)->record($child, $this->action, $result);
                } catch (\Throwable $exception) {
                    Log::warning('Unable to persist copy execution coverage summary.', [
                        'child_bot_id' => $child->id,
                        'action' => $this->action,
                    ]);
                }
            }

            if (in_array(($result['completion_status'] ?? null), ['partial', 'unsuccessful'], true)
                && !empty($result['target_results'])) {
                // Preserve account-specific failures even when other targets
                // succeed. The master and other copier jobs are unaffected.
                foreach ($result['target_results'] ?? [] as $target) {
                    if (($target['status'] ?? '') !== 'success') {
                        $this->record($child, (string) $target['status'], $target);
                    }
                }
            } elseif (in_array($result['status'] ?? null, ['failed', 'ignored', 'skipped_insufficient_balance', 'skipped_missed_entry'], true)) {
                $this->record($child, $result['status'], $result);
            }
        } catch (\Throwable $exception) {
            $this->record($child, 'error');

            if ($this->action === 'scale_in') {
                throw $exception;
            }
        }
    }

    private function record(Bot $child, string $status, array $result = []): void
    {
        $activityAction = $this->action === 'close_only' ? 'close' : $this->action;
        $action = match ($activityAction) {
            'open' => 'Open position',
            'close', 'close_only' => 'Close position',
            'reverse' => 'Reverse position',
            'scale_in' => 'Scale into position',
            'add_margin' => 'Add margin',
            default => 'Trading',
        };
        $statusMessage = match ($status) {
            'skipped_insufficient_balance' => 'was skipped due to insufficient balance or margin (not automatically retried)',
            'skipped_missed_entry' => 'was skipped because the original copied entry was missed; no late entry was placed',
            'ignored' => 'was safely skipped because the copied bot was not eligible',
            'error' => 'encountered an unexpected execution error',
            default => 'could not be completed',
        };

        BotHistory::create([
            'bot_id' => $child->id,
            'bot_execution_target_id' => isset($result['bot_execution_target_id']) && (int) $result['bot_execution_target_id'] > 0
                ? (int) $result['bot_execution_target_id'] : null,
            'type' => 'trade',
            'configuration_snapshot' => [
                'symbol' => strtoupper((string) $child->symbol),
                'result_code' => (string) ($result['error_code'] ?? $status),
            ],
            'name' => 'copy_' . $activityAction . '_' . $status,
            'description' => $action . ' copy ' . $statusMessage . '.',
            'pnl' => 0,
        ]);

        if ($child->parentBot) {
            BotHistory::create([
                'bot_id' => $child->parentBot->id,
                'type' => 'trade',
                'name' => 'copy_child_' . $activityAction . '_' . $status,
                'description' => 'A copier ' . strtolower($statusMessage) . ' while mirroring the ' . strtolower($action) . ' action.',
                'pnl' => 0,
            ]);
        }
    }
}
