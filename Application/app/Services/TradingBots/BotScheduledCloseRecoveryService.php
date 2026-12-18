<?php

namespace App\Services\TradingBots;

use App\Models\BotHistory;
use App\Models\BotOrderExecution;
use App\Models\BotPosition;
use App\Models\BotScheduledAction;
use App\Services\Exchanges\ExchangeManager;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Operator-authorized read-only diagnosis or explicit repair of a FAILED scheduled CLOSE. */
class BotScheduledCloseRecoveryService
{
    public function __construct(
        private ExchangeManager $exchanges,
        private BotOrderExecutionService $orders,
        private BotPositionCloseSyncService $closeSync
    ) {}

    /** @return array<string, mixed> */
    public function recover(int $scheduleId, int $orderExecutionId, bool $apply = false): array
    {
        $action = BotScheduledAction::query()->findOrFail($scheduleId);
        $order = BotOrderExecution::query()->findOrFail($orderExecutionId);
        $position = BotPosition::query()->findOrFail((int) $order->bot_position_id);
        $targetId = (int) $order->bot_execution_target_id;
        $bindings = (array) $action->target_position_bindings;
        $targetResult = (array) data_get($action->execution_result, 'target_results.' . $targetId, []);

        if ($action->action !== BotScheduledAction::ACTION_CLOSE
            || !in_array($action->status, [BotScheduledAction::STATUS_FAILED, BotScheduledAction::STATUS_EXECUTED], true)
            || (int) $action->bot_id !== (int) $order->bot_id
            || (int) $position->bot_id !== (int) $action->bot_id
            || (int) $position->bot_execution_target_id !== $targetId
            || !in_array($targetId, array_map('intval', (array) $action->target_ids), true)
            || (int) ($bindings[(string) $targetId] ?? 0) !== (int) $position->id
            || !in_array($order->status, [
                BotOrderExecution::STATUS_UNKNOWN,
                BotOrderExecution::STATUS_SUBMITTED,
                BotOrderExecution::STATUS_EXCHANGE_FULFILLED,
                BotOrderExecution::STATUS_COMPLETED,
            ], true)
            || (string) $order->source !== BotPosition::CLOSE_SOURCE_SCHEDULED_ACTION
            || !$order->submitted_at
            || !in_array(($targetResult['status'] ?? null), ['ignored', 'failed', 'pending', 'success'], true)
        ) {
            throw new RuntimeException('The schedule, frozen binding, submitted order, and position do not match. No changes made.');
        }

        $bot = $action->bot;
        $target = $bot?->executionTargets()->with('exchangeApiKey.exchange')->find($targetId);
        if (!$bot || !$target || !$target->exchangeApiKey) {
            throw new RuntimeException('Original bot execution target or account is unavailable.');
        }
        // Recovering an old close must not reset the execution state of a
        // newer open position on the same exchange account.
        if ($bot->positions()->where('bot_execution_target_id', $targetId)
            ->whereKeyNot($position->id)->whereNull('price_exit')->whereNull('close_source')->exists()) {
            throw new RuntimeException('A replacement position is currently open on this account. Stop and review before historical recovery.');
        }
        $context = $bot->forExecutionTarget($target);
        $reference = 'reference:scheduled-action:' . $scheduleId . ':bot:' . $bot->id . ':leg:close';
        $reference .= BotExecutionTargetService::executionKeySuffix($context);
        $expectedExecutionKey = 'close:' . hash('sha256', $reference);
        if (!hash_equals($expectedExecutionKey, (string) $order->execution_key)
            || !hash_equals('pslcl' . substr(hash('sha256', $expectedExecutionKey), 0, 27), (string) $order->client_order_id)
            || !$order->exchange_order_id
            || number_format((float) $position->contracts, 12, '.', '')
                !== number_format((float) $order->requested_quantity, 12, '.', '')) {
            throw new RuntimeException('The original order key, client identity, or full position quantity did not match.');
        }

        $response = $this->exchanges->forAccount($target->exchangeApiKey)->closeOrderDetails(
            $target->exchangeApiKey,
            $bot->symbol,
            (string) $order->client_order_id,
            (string) $order->exchange_order_id
        );
        $proof = BotCloseFillProof::verify($order, $response);
        if ($proof === null) {
            throw new RuntimeException('The exchange did not prove a full fill with matching order IDs, quantity, exit price and net PnL. Nothing changed.');
        }
        // The adapter's net PnL may contain fees/funding from a broader
        // account history window. Closing a bot position narrows these rows
        // to that position's lifetime before storing finalized PnL. Compare
        // the same normalized accounting, not the unfiltered adapter value.
        $positionAccounting = $this->closeSync->previewPositionScopedCloseAccounting(
            $position,
            (array) $response['data']
        );
        if ($positionAccounting === null
            || number_format($positionAccounting['price_exit'], 8, '.', '')
                !== number_format((float) $proof['price_exit'], 8, '.', '')) {
            throw new RuntimeException('The verified fill could not produce valid position-scoped close accounting. Nothing changed.');
        }

        $output = [
            'schedule_id' => $scheduleId,
            'target_id' => $targetId,
            'position_id' => (int) $position->id,
            'order_execution_id' => $orderExecutionId,
            'environment' => $target->exchangeApiKey->is_live ? 'LIVE' : 'TESTNET',
            'exchange_proof' => $proof,
            'position_scoped_accounting' => $positionAccounting,
            'applied' => false,
        ];

        if (!$apply) {
            return $output;
        }

        if ($action->status === BotScheduledAction::STATUS_EXECUTED
            && $order->status === BotOrderExecution::STATUS_COMPLETED
            && $position->price_exit !== null && (string) $position->close_status === BotPosition::CLOSE_STATUS_SYNCED) {
            return $output + ['already_recovered' => true];
        }
        if ($action->status !== BotScheduledAction::STATUS_FAILED) {
            throw new RuntimeException('The original failed action is no longer eligible for recovery.');
        }

        // A prior interrupted repair may already have finalized the close.
        // In that case verify the same accounting below and only repair the
        // schedule audit record; never count the PnL a second time.
        $alreadyFinalized = $order->status === BotOrderExecution::STATUS_COMPLETED
            && $position->price_exit !== null
            && $position->close_status === BotPosition::CLOSE_STATUS_SYNCED;
        if (!$alreadyFinalized) {
            // Recovery ONLY: this function refuses to submit any replacement order.
            $result = $this->orders->recoverScheduledClose($context, (int) $position->id, $scheduleId);
            if (($result['status'] ?? null) !== 'success') {
                throw new RuntimeException('Original CLOSE did not recover: ' . (string) ($result['message'] ?? 'unknown result'));
            }
        }

        $position->refresh();
        if ($position->price_exit === null || (string) $position->close_status !== BotPosition::CLOSE_STATUS_SYNCED) {
            $syncResult = $this->closeSync->sync($position);
            if (!in_array($syncResult, ['synced', 'skipped'], true)) {
                throw new RuntimeException('Close fill recovered, but realized PnL synchronization remains pending: ' . $syncResult);
            }
        }
        $position->refresh();
        $order->refresh();
        if (!BotCloseFillProof::matchesFinalizedPosition($position, $order, $proof, $positionAccounting)) {
            throw new RuntimeException('Recovery did not leave verified position-scoped close accounting. Schedule remains unchanged.');
        }

        DB::transaction(function () use ($action, $targetId, $position, $order, $output): void {
            $locked = BotScheduledAction::query()->lockForUpdate()->findOrFail($action->id);
            if ($locked->status !== BotScheduledAction::STATUS_FAILED) {
                throw new RuntimeException('Schedule status changed during recovery.');
            }
            $original = (array) $locked->execution_result;
            $targetResults = (array) ($original['target_results'] ?? []);
            $targetResults[(string) $targetId] = [
                'status' => 'success',
                'terminal' => true,
                'message' => 'Original scheduled CLOSE verified filled; authoritative position accounting recovered.',
                'bot_position_id' => $position->id,
                'bot_execution_target_id' => $targetId,
                'expected_position_id' => $position->id,
                'execution_key' => $order->execution_key,
                'client_order_id' => $order->client_order_id,
            ];
            $allSuccess = count($targetResults) === count((array) $locked->target_ids)
                && collect($targetResults)->every(fn ($r) => ($r['status'] ?? null) === 'success');
            $payload = $original;
            $payload['target_results'] = $targetResults;
            $payload['status'] = $allSuccess ? 'success' : 'failed';
            $payload['message'] = $allSuccess ? 'All original scheduled CLOSE orders confirmed filled after audited recovery.'
                : 'Recovered one original CLOSE; other targets are not yet fully verified.';
            $payload['recovery'] = [
                'recovered_at' => now()->toIso8601String(),
                'order_execution_id' => $order->id,
                'position_id' => $position->id,
                'original_schedule_status' => $locked->status,
                'original_failure_message' => $locked->failure_message,
                'original_target_result' => $original['target_results'][(string) $targetId] ?? null,
                'exchange_window_net_pnl' => $output['position_scoped_accounting']['exchange_window_net_pnl'],
                'position_net_pnl' => $output['position_scoped_accounting']['position_net_pnl'],
                'accounting_basis' => 'position_lifetime_fee_and_funding_window',
            ];
            $locked->forceFill([
                'status' => $allSuccess ? BotScheduledAction::STATUS_EXECUTED : BotScheduledAction::STATUS_FAILED,
                'executed_at' => $allSuccess ? now() : null,
                'failure_message' => $allSuccess ? null : $payload['message'],
                'execution_result' => $payload,
            ])->save();
            BotHistory::query()->create([
                'bot_id' => $locked->bot_id,
                'bot_position_id' => $position->id,
                'bot_execution_target_id' => $targetId,
                'type' => 'status',
                'name' => 'scheduled_close_recovered',
                'description' => 'Original scheduled CLOSE exchange fill and realized PnL recovered from submitted order #'.$order->id.'. No new order submitted.',
                'pnl' => 0,
            ]);
        });

        $output['applied'] = true;
        $output['schedule_status'] = $action->fresh()->status;
        $output['position_pnl'] = (float) $position->pnl;
        return $output;
    }
}
