<?php

namespace App\Services\TradingBots;

use DomainException;

/**
 * Fail-closed CLI options for a fixed, supervised Binance/Bitget DEMO acceptance.
 * No Laravel services, exchange adapters, or databases are accessed here.
 */
final class SlTpDemoAcceptanceOptions
{
    public static function parse(array $arguments): array
    {
        $allowed = ['stage', 'reason', 'positions', 'approve', 'duration-seconds', 'interval-seconds', 'confirm-orders-clear', 'confirm-workers-stopped'];
        $options = [];

        foreach ($arguments as $argument) {
            if (!is_string($argument) || !preg_match('/^--([a-z-]+)=(.+)$/D', $argument, $matches)
                || !in_array($matches[1], $allowed, true)
                || array_key_exists($matches[1], $options)) {
                throw new DomainException('Unknown, duplicated, or incomplete DEMO acceptance option.');
            }
            $options[$matches[1]] = $matches[2];
        }

        $stage = $options['stage'] ?? null;
        if (!in_array($stage, ['preflight', 'observe', 'monitor'], true)) {
            throw new DomainException('Specify --stage=preflight|observe|monitor.');
        }

        if ($stage === 'preflight') {
            if (count($options) !== 1) {
                throw new DomainException('Preflight takes only --stage=preflight and never authorizes execution.');
            }
            return ['stage' => 'preflight'];
        }

        $reason = $options['reason'] ?? null;
        if (!in_array($reason, ['stop_loss', 'take_profit'], true)) {
            throw new DomainException('Observe/monitor requires --reason=stop_loss|take_profit.');
        }

        $positionsInput = $options['positions'] ?? '';
        if (!preg_match('/^9:([1-9][0-9]*),10:([1-9][0-9]*)$/D', $positionsInput, $matches)) {
            throw new DomainException('Supply exact position identities as --positions=9:POSITION_ID,10:POSITION_ID.');
        }
        $positions = [9 => (int) $matches[1], 10 => (int) $matches[2]];
        if ($positions[9] <= 0 || $positions[10] <= 0 || $positions[9] === $positions[10]) {
            throw new DomainException('Position IDs must be distinct positive integers.');
        }

        if ($stage === 'observe') {
            if (count($options) !== 3) {
                throw new DomainException('Observe only accepts stage, reason, and expected positions.');
            }
            return compact('stage', 'reason', 'positions');
        }

        $approval = $reason === 'stop_loss' ? 'DEMO_STOP_LOSS_BOT7' : 'DEMO_TAKE_PROFIT_BOT7';
        if (($options['confirm-orders-clear'] ?? '') !== 'YES_BOTH_EXCHANGES'
            || ($options['confirm-workers-stopped'] ?? '') !== 'YES_LOCAL_AND_REMOTE') {
            throw new DomainException('Fresh exchange-order and worker/scheduler confirmations are required.');
        }
        if (($options['approve'] ?? '') !== $approval) {
            throw new DomainException('Explicit reason-specific DEMO-only monitoring approval is required.');
        }
        foreach (['duration-seconds', 'interval-seconds'] as $required) {
            if (!isset($options[$required]) || !ctype_digit($options[$required])) {
                throw new DomainException('Monitoring requires an integer duration and polling interval.');
            }
        }
        $duration = (int) $options['duration-seconds'];
        $interval = (int) $options['interval-seconds'];
        if ($duration < 60 || $duration > 900 || $interval < 15 || $interval > 60 || $interval > $duration) {
            throw new DomainException('Duration must be 60–900 seconds; interval must be 15–60 seconds.');
        }
        if (count($options) !== 8) {
            throw new DomainException('Monitoring requires only the eight documented options.');
        }

        return [
            'stage' => 'monitor',
            'reason' => $reason,
            'positions' => $positions,
            'duration_seconds' => $duration,
            'interval_seconds' => $interval,
        ];
    }
}
