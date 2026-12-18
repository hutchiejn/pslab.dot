<?php

namespace App\Services\TradingBots;

use App\Models\Bot;
use App\Models\BotScheduledAction;

/** Execute a frozen list of accounts. No fallback to an unscoped bot-wide CLOSE. */
class BotScheduledActionTargetExecutionService
{
    public function __construct(private BotOrderExecutionService $orders) {}

    public function execute(BotScheduledAction $action, Bot $bot): array
    {
        $ids = array_values(array_unique(array_map('intval', (array) $action->target_ids)));
        $targets = $bot->enabledExecutionTargets()->with('exchangeApiKey.exchange')
            ->whereIn('id', $ids)->get()->keyBy('id');
        $bindings = (array) $action->target_position_bindings;
        $prior = (array) data_get($action->execution_result, 'target_results', []);
        $results = [];
        $retryable = false;

        if ($action->action === BotScheduledAction::ACTION_OPEN
            && !collect($prior)->contains(fn ($result) => in_array(($result['status'] ?? null), ['success', 'pending'], true))) {
            $eligibility = app(BotScheduledActionEligibilityService::class)->forBot($bot);
            if (!$eligibility['can_open']) {
                return [
                    'status' => 'ignored',
                    'message' => 'Scheduled OPEN skipped: the entire bot must be flat with no pending exchange orders or close reconciliation.',
                    'target_results' => $prior,
                    'scope' => $action->target_scope,
                    'target_count' => count($ids),
                ];
            }
        }

        foreach ($ids as $id) {
            $key = (string) $id;
            $old = (array) ($prior[$key] ?? []);
            if (($old['status'] ?? null) === 'success' || ($old['terminal'] ?? false) === true) {
                $results[$key] = $old;
                continue;
            }

            $target = $targets->get($id);
            $positionId = isset($bindings[$key]) ? (int) $bindings[$key] : null;
            if (!$target || !$target->exchangeApiKey || (int) $target->bot_id !== (int) $bot->id) {
                $result = ['status' => 'ignored', 'message' => 'The scheduled execution target is no longer enabled or connected.', 'terminal' => true];
            } elseif ($action->action === BotScheduledAction::ACTION_CLOSE && !$positionId) {
                $result = ['status' => 'ignored', 'message' => 'No position was bound for this account when the trigger fired.', 'terminal' => true];
            } elseif ($action->action === BotScheduledAction::ACTION_CLOSE
                && !$bot->positions()->whereKey($positionId)
                    ->where('bot_execution_target_id', $id)
                    ->whereNull('price_exit')->whereNull('close_source')
                    ->whereNull('close_status')->whereNull('close_requested_at')->exists()) {
                // The exchange may have filled the ORIGINAL scheduled CLOSE even
                // if a position-flat fallback changed local state. Retry its
                // durable execution only; never prepare a replacement order.
                $context = $bot->forExecutionTarget($target);
                $result = $this->orders->recoverScheduledClose($context, $positionId, $action->id);
                if (($result['status'] ?? null) === 'failed'
                    && str_contains((string) ($result['message'] ?? ''), 'No matching previously submitted scheduled CLOSE')) {
                    $result = ['status' => 'ignored', 'message' => 'The original position has already closed or is closing; no original scheduled order was found.', 'terminal' => true];
                }
                $status = (string) ($result['status'] ?? 'failed');
                $result['terminal'] = $status !== 'pending';
                if ($status === 'pending') $retryable = true;
            } else {
                $context = $bot->forExecutionTarget($target);
                $result = $action->action === BotScheduledAction::ACTION_CLOSE
                    ? $this->orders->executeScheduledClose($context, $positionId, $action->id, false)
                    : $this->orders->executeScheduledOpen($context, (string) $action->position_type, $action->sl_tp_config, $action->id, false);
                $status = (string) ($result['status'] ?? 'failed');
                $message = strtolower((string) ($result['message'] ?? ''));
                $busy = $status === 'pending' || ($status === 'ignored' && (
                    str_contains($message, 'another order is already being processed') ||
                    str_contains($message, 'cooldown active after close')
                ));
                $result['terminal'] = !$busy;
                if ($busy) $retryable = true;
            }
            $result['bot_execution_target_id'] = $id;
            $result['exchange_api_key_id'] = (int) ($target?->exchange_api_key_id ?? 0);
            $result['expected_position_id'] = $action->action === BotScheduledAction::ACTION_CLOSE ? $positionId : null;
            $results[$key] = $result;

            // Save after EACH account. A worker interruption must not replay successful targets.
            $action->update(['execution_result' => ['target_results' => $results + $prior]]);
        }

        $statuses = collect($results)->pluck('status');
        $allSuccess = count($results) === count($ids) && $statuses->every(fn ($v) => $v === 'success');
        $allIgnored = count($results) === count($ids) && $statuses->every(fn ($v) => $v === 'ignored');
        $summary = collect($results)->map(fn ($r, $id) => 'target #' . $id . ': ' . ($r['status'] ?? 'unknown'))->implode(', ');
        $payload = ['target_results' => $results, 'scope' => $action->target_scope, 'target_count' => count($ids)];

        $allEnabledIds = $bot->enabledExecutionTargets()->pluck('id')->map(fn ($id) => (int) $id)->sort()->values()->all();
        $scopedIds = collect($ids)->sort()->values()->all();
        if ($allSuccess && $action->target_scope === 'all' && $scopedIds === $allEnabledIds) {
            // Selected-account actions intentionally do not propagate logical copy trades.
            // For all-account actions, propagate ONLY after every target confirms success.
            $this->orders->propagateScheduledTargetsOnce($bot, array_values($results),
                (string) $action->action, $action->position_type, $action->sl_tp_config);
        }

        if ($allSuccess) return $payload + ['status' => 'success', 'message' => $summary];
        if ($retryable && (int) $action->attempt_count < 20) {
            return $payload + ['status' => 'pending', 'message' => 'Waiting to retry an incomplete account execution. ' . $summary];
        }
        return $payload + [
            'status' => $allIgnored ? 'ignored' : 'failed',
            'message' => ($allIgnored ? 'No scheduled target was executed. ' : 'Scheduled action did not complete on every account. ') . $summary,
        ];
    }
}
