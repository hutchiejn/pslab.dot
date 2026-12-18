<?php

namespace PScriptLab\Testing\Support;

/**
 * TEST SUPPORT ONLY: pure, read-only acceptance gate for reviewing the two already-open DEMO
 * positions. This is intentionally NOT an exchange execution authority.
 * It cannot authorize submissions, start workers, or issue queue jobs.
 */
final class ExistingDemoPositionScope
{
    public const BOT_ID = 7;
    public const SYMBOL = 'BTCUSDT';
    public const TARGET_POSITIONS = [9 => 97, 10 => 98];
    public const TARGET_ACCOUNTS = [9 => 9, 10 => 6];
    public const TARGET_DRIVERS = [9 => 'binance_futures', 10 => 'bitget_futures'];
    public const TARGET_CONTRACTS = [9 => '0.00450000', 10 => '0.00680000'];
    public const EXPECTED_STOP_LOSS_PERCENT = '0.01000000';
    public const EXPECTED_TAKE_PROFIT_USDT = '10.00000000';

    public static function assess(array $snapshot): array
    {
        $blockers = [];
        $bot = $snapshot['bot'] ?? [];

        if ((int) ($bot['id'] ?? 0) !== self::BOT_ID
            || strtoupper((string) ($bot['symbol'] ?? '')) !== self::SYMBOL
            || ($bot['status'] ?? null) !== true
            || ($bot['is_live'] ?? null) !== false
            || ($bot['is_child_bot'] ?? null) !== false
        ) {
            $blockers[] = 'BOT_SCOPE_MISMATCH';
        }
        if (($bot['sl_tp_active'] ?? null) !== true) {
            $blockers[] = 'BOT_SLTP_DISABLED';
        }
        if (($bot['execution_target_ids'] ?? null) !== [9, 10]) {
            $blockers[] = 'BOT_HAS_UNEXPECTED_TARGETS';
        }
        if (($bot['position_sync_state'] ?? null) !== 'ready') {
            $blockers[] = 'BOT_POSITION_SYNC_NOT_READY';
        }
        if ((int) ($bot['active_child_count'] ?? 0) !== 0
            || (int) ($bot['active_copier_count'] ?? 0) !== 0
        ) {
            $blockers[] = 'ACTIVE_COPY_FANOUT';
        }
        if (($snapshot['inventory_clear'] ?? null) !== true) {
            $blockers[] = 'ISOLATION_INVENTORY_NOT_CLEAR';
        }
        if (($snapshot['jobs_classes_safe'] ?? null) !== true) {
            $blockers[] = 'UNREVIEWED_SHARED_QUEUE_JOBS';
        }
        $targets = $snapshot['targets'] ?? [];
        if (array_map('intval', array_keys($targets)) !== [9, 10]) {
            $blockers[] = 'TARGET_SET_MISMATCH';
        }

        $briefTargets = [];
        foreach (self::TARGET_POSITIONS as $targetId => $expectedPositionId) {
            $row = $targets[$targetId] ?? [];
            $scopeValid = (int) ($row['target_id'] ?? 0) === $targetId
                && (int) ($row['bot_id'] ?? 0) === self::BOT_ID
                && (int) ($row['account_id'] ?? 0) === self::TARGET_ACCOUNTS[$targetId]
                && ($row['driver'] ?? null) === self::TARGET_DRIVERS[$targetId]
                && ($row['market_type'] ?? null) === 'futures'
                && ($row['account_is_live'] ?? null) === false
                && ($row['enabled'] ?? null) === true;
            if (!$scopeValid) {
                $blockers[] = "TARGET_{$targetId}_SCOPE_MISMATCH";
            }
            if (($row['position_sync_state'] ?? null) !== 'ready') {
                $blockers[] = "TARGET_{$targetId}_POSITION_SYNC_NOT_READY";
            }
            if ((int) ($row['position_id'] ?? 0) !== $expectedPositionId
                || (int) ($row['active_position_id'] ?? 0) !== $expectedPositionId
                || (int) ($row['position_bot_id'] ?? 0) !== self::BOT_ID
                || (int) ($row['position_target_id'] ?? 0) !== $targetId
                || !array_key_exists('price_exit', $row)
                || $row['price_exit'] !== null
                || !array_key_exists('close_source', $row)
                || $row['close_source'] !== null
                || !in_array(strtolower((string) ($row['side'] ?? '')), ['buy', 'long'], true)
                || strtolower((string) ($row['type'] ?? '')) !== 'long'
                || !is_numeric($row['contracts'] ?? null)
                || (float) $row['contracts'] <= 0
                || !is_numeric($row['price_entry'] ?? null)
                || (float) $row['price_entry'] <= 0
            ) {
                $blockers[] = "TARGET_{$targetId}_POSITION_CHANGED";
            }
            // This acceptance scope is bound to the existing quantities; a
            // scale-in, partial close, or external correction requires review.
            if (!is_numeric($row['contracts'] ?? null)
                || !is_finite((float) $row['contracts'])
                || abs((float) $row['contracts'] - (float) self::TARGET_CONTRACTS[$targetId]) > 0.000000001
            ) {
                $blockers[] = "TARGET_{$targetId}_CONTRACTS_CHANGED";
            }
            if (($row['native_protection_present'] ?? null) !== false) {
                $blockers[] = "TARGET_{$targetId}_NATIVE_PROTECTION_REVIEW";
            }
            $config = $row['effective_sltp'] ?? null;
            $hasRule = false;
            if (is_array($config)) {
                foreach (['stop_loss', 'take_profit'] as $reason) {
                    if (in_array($config[$reason . '_type'] ?? null, ['percentage', 'target_price', 'fixed_usdt'], true)
                        && is_numeric($config[$reason . '_value'] ?? null)
                        && (float) $config[$reason . '_value'] > 0
                    ) {
                        $hasRule = true;
                    }
                }
            }
            if (!$hasRule) {
                $blockers[] = "TARGET_{$targetId}_NO_EFFECTIVE_SLTP";
            }
            // Exact operator-reviewed configuration: inherited 0.01% SL AND
            // 10 USDT fixed profit TP per position. This never grants trading
            // authority and must fail closed for any further rule changes.
            if (!is_array($config)
                || ($config['source'] ?? null) !== 'bot'
                || ($config['stop_loss_type'] ?? null) !== 'percentage'
                || !is_numeric($config['stop_loss_value'] ?? null)
                || !is_finite((float) $config['stop_loss_value'])
                || abs((float) $config['stop_loss_value'] - (float) self::EXPECTED_STOP_LOSS_PERCENT) > 0.000000001
                || ($config['take_profit_type'] ?? null) !== 'fixed_usdt'
                || !is_numeric($config['take_profit_value'] ?? null)
                || !is_finite((float) $config['take_profit_value'])
                || abs((float) $config['take_profit_value'] - (float) self::EXPECTED_TAKE_PROFIT_USDT) > 0.000000001
            ) {
                $blockers[] = "TARGET_{$targetId}_SLTP_SCOPE_CHANGED";
            }
            $briefTargets[] = [
                'target_id' => $targetId,
                'expected_position_id' => $expectedPositionId,
                'actual_active_position_id' => $row['active_position_id'] ?? null,
                'local_contracts' => $row['contracts'] ?? null,
                'entry_price' => $row['price_entry'] ?? null,
                'trigger_prices' => $row['trigger_prices'] ?? null,
                'effective_sltp' => $config,
                'position_matches' => !in_array("TARGET_{$targetId}_POSITION_CHANGED", $blockers, true),
            ];
        }

        return [
            'purpose' => 'existing_position_sltp_read_only_acceptance',
            'bot_id' => self::BOT_ID,
            'symbol' => self::SYMBOL,
            'targets' => $briefTargets,
            'local_scope_checks_passed' => $blockers === [],
            'blockers' => array_values(array_unique($blockers)),
            'external_verification_required' => [
                'fresh_exchange_wide_positions_and_hedged_legs',
                'regular_and_conditional_order_inventory',
                'independent_demo_credential_and_endpoint_confirmation',
                'local_and_remote_worker_scheduler_state',
                'approved_trigger_and_risk_limits',
                'separate_trading_execution_authorization',
            ],
            'normal_scheduler_worker_order_submission_verified' => false,
            'execution_authorized' => false,
            'deployment_authorized' => false,
            'orders_submitted' => false,
        ];
    }
}
