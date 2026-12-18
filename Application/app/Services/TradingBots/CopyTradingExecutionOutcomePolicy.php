<?php

namespace App\Services\TradingBots;

/**
 * Copy-trading outcome normalization. No external calls and no retries.
 * An exchange rejecting funds is definitive for this signal; a later deposit
 * must not replay the old market order.
 */
class CopyTradingExecutionOutcomePolicy
{
    public const INSUFFICIENT_BALANCE = 'insufficient_balance';

    public function forCopyAction(string $action, array $result): array
    {
        if (!in_array($action, ['open', 'scale_in', 'reverse', 'add_margin'], true)) {
            return $result;
        }

        if (isset($result['target_results']) && is_array($result['target_results'])) {
            $result['target_results'] = array_map(
                fn (array $target) => $this->forFailedTarget($target),
                $result['target_results']
            );
            $result += $this->coverage($result['target_results']);
        } else {
            $result = $this->forFailedTarget($result);
        }

        return $result;
    }

    /** @param array<int, array<string, mixed>> $targets */
    public function coverage(array $targets): array
    {
        $total = count($targets);
        $successful = count(array_filter($targets, fn ($row) => ($row['status'] ?? null) === 'success'));
        $pending = count(array_filter($targets, fn ($row) => ($row['status'] ?? null) === 'pending'));
        $rejected = $total - $successful - $pending;

        return [
            'completion_status' => $pending > 0 ? 'pending' : ($rejected > 0 && $successful > 0 ? 'partial' : ($successful === $total && $total > 0 ? 'complete' : 'unsuccessful')),
            'successful_target_count' => $successful,
            'pending_target_count' => $pending,
            'unsuccessful_target_count' => $rejected,
            'target_count' => $total,
        ];
    }

    private function forFailedTarget(array $result): array
    {
        if (($result['status'] ?? null) === 'ignored'
            && (($result['error_code'] ?? null) === 'missed_entry_no_position'
                || str_contains((string) ($result['message'] ?? ''), 'Scale-In requires an active local position.'))) {
            return array_merge($result, [
                'status' => 'skipped_missed_entry',
                'error_code' => 'missed_entry_no_position',
                'message' => 'Copy Scale-In skipped: the original entry was missed and no active position exists; no new OPEN submitted.',
            ]);
        }

        if (($result['status'] ?? null) !== 'failed') {
            return $result;
        }

        $message = (string) ($result['message'] ?? '');
        $fundsSignal = preg_match('/\b(?:insufficient|not\s+enough)\b.{0,65}\b(?:balance|funds|margin)\b|\b(?:balance|margin)\s+(?:is\s+)?(?:not\s+sufficient|insufficient)\b|\b(?:available\s+)?(?:balance|margin)\s+(?:is\s+)?too\s+low\b/i', $message) === 1;
        $exchangeFundsCode = preg_match('/(?<![A-Za-z0-9])(?:-2019|110007|40762|51008)(?![A-Za-z0-9])/', $message) === 1;
        if (!$fundsSignal && !$exchangeFundsCode) {
            return $result;
        }

        // Never copy exchange error details or credentials into the new activity.
        return array_merge($result, [
            'status' => 'skipped_insufficient_balance',
            'error_code' => self::INSUFFICIENT_BALANCE,
            'message' => 'Copy entry skipped: insufficient available balance or margin on this account. A later deposit will not replay this signal.',
        ]);
    }
}
