<?php

namespace Tests\Unit\TradingBots;

use PScriptLab\Testing\Support\ExistingDemoPositionScope;
use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 3) . '/scripts/testing/Support/ExistingDemoPositionScope.php';

final class ExistingDemoPositionScopeTest extends TestCase
{
    private function validSnapshot(): array
    {
        $rows = [];
        foreach (ExistingDemoPositionScope::TARGET_POSITIONS as $targetId => $positionId) {
            $rows[$targetId] = [
                'target_id' => $targetId,
                'bot_id' => 7,
                'account_id' => ExistingDemoPositionScope::TARGET_ACCOUNTS[$targetId],
                'driver' => ExistingDemoPositionScope::TARGET_DRIVERS[$targetId],
                'market_type' => 'futures',
                'account_is_live' => false,
                'enabled' => true,
                'position_sync_state' => 'ready',
                'position_id' => $positionId,
                'active_position_id' => $positionId,
                'position_bot_id' => 7,
                'position_target_id' => $targetId,
                'side' => 'buy',
                'type' => 'long',
                'contracts' => ExistingDemoPositionScope::TARGET_CONTRACTS[$targetId],
                'price_entry' => '81009.00',
                'price_exit' => null,
                'close_source' => null,
                'native_protection_present' => false,
                'effective_sltp' => [
                    'source' => 'bot',
                    'stop_loss_type' => 'percentage',
                    'stop_loss_value' => '0.01000000',
                    'take_profit_type' => 'fixed_usdt',
                    'take_profit_value' => '10.00000000',
                ],
            ];
        }
        return [
            'bot' => [
                'id' => 7, 'symbol' => 'BTCUSDT', 'status' => true,
                'is_live' => false, 'is_child_bot' => false,
                'sl_tp_active' => true, 'position_sync_state' => 'ready',
                'execution_target_ids' => [9, 10],
                'active_child_count' => 0, 'active_copier_count' => 0,
            ],
            'targets' => $rows,
            'inventory_clear' => true,
            'jobs_classes_safe' => true,
        ];
    }

    public function test_even_a_clean_local_snapshot_never_authorizes_execution(): void
    {
        $report = ExistingDemoPositionScope::assess($this->validSnapshot());
        self::assertTrue($report['local_scope_checks_passed']);
        self::assertSame([], $report['blockers']);
        self::assertFalse($report['execution_authorized']);
        self::assertFalse($report['deployment_authorized']);
        self::assertFalse($report['normal_scheduler_worker_order_submission_verified']);
        self::assertNotEmpty($report['external_verification_required']);
    }

    public function test_disabled_bot_sltp_blocks_readiness_for_existing_positions(): void
    {
        $snapshot = $this->validSnapshot();
        $snapshot['bot']['sl_tp_active'] = false;
        $snapshot['targets'][9]['effective_sltp'] = null;
        $snapshot['targets'][10]['effective_sltp'] = null;
        $report = ExistingDemoPositionScope::assess($snapshot);
        self::assertFalse($report['local_scope_checks_passed']);
        self::assertContains('BOT_SLTP_DISABLED', $report['blockers']);
        self::assertContains('TARGET_9_NO_EFFECTIVE_SLTP', $report['blockers']);
        self::assertContains('TARGET_10_NO_EFFECTIVE_SLTP', $report['blockers']);
    }

    public function test_replacement_position_blocks_exact_position_scope(): void
    {
        $snapshot = $this->validSnapshot();
        $snapshot['targets'][9]['active_position_id'] = 99;
        $report = ExistingDemoPositionScope::assess($snapshot);
        self::assertContains('TARGET_9_POSITION_CHANGED', $report['blockers']);
        self::assertFalse($report['execution_authorized']);
    }

    public function test_live_exchange_or_disabled_target_blocks_scope(): void
    {
        $snapshot = $this->validSnapshot();
        $snapshot['targets'][10]['account_is_live'] = true;
        $snapshot['targets'][9]['enabled'] = false;
        $report = ExistingDemoPositionScope::assess($snapshot);
        self::assertContains('TARGET_9_SCOPE_MISMATCH', $report['blockers']);
        self::assertContains('TARGET_10_SCOPE_MISMATCH', $report['blockers']);
    }

    public function test_unknown_shared_jobs_and_native_protection_block_readiness(): void
    {
        $snapshot = $this->validSnapshot();
        $snapshot['jobs_classes_safe'] = false;
        $snapshot['targets'][10]['native_protection_present'] = true;
        $report = ExistingDemoPositionScope::assess($snapshot);
        self::assertContains('UNREVIEWED_SHARED_QUEUE_JOBS', $report['blockers']);
        self::assertContains('TARGET_10_NATIVE_PROTECTION_REVIEW', $report['blockers']);
    }

    public function test_unexpected_third_target_blocks_readiness(): void
    {
        $snapshot = $this->validSnapshot();
        $snapshot['bot']['execution_target_ids'] = [9, 10, 11];
        $report = ExistingDemoPositionScope::assess($snapshot);
        self::assertContains('BOT_HAS_UNEXPECTED_TARGETS', $report['blockers']);
    }

    public function test_active_copiers_and_unresolved_isolation_block_readiness(): void
    {
        $snapshot = $this->validSnapshot();
        $snapshot['bot']['active_copier_count'] = 1;
        $snapshot['inventory_clear'] = false;
        $report = ExistingDemoPositionScope::assess($snapshot);
        self::assertContains('ACTIVE_COPY_FANOUT', $report['blockers']);
        self::assertContains('ISOLATION_INVENTORY_NOT_CLEAR', $report['blockers']);
    }

    public function test_changed_quantity_requires_new_scoped_review(): void
    {
        $snapshot = $this->validSnapshot();
        $snapshot['targets'][10]['contracts'] = '0.00700000';
        $report = ExistingDemoPositionScope::assess($snapshot);
        self::assertContains('TARGET_10_CONTRACTS_CHANGED', $report['blockers']);
        self::assertFalse($report['local_scope_checks_passed']);
        self::assertFalse($report['execution_authorized']);
    }

    public function test_changed_stop_loss_percentage_blocks_this_acceptance(): void
    {
        $snapshot = $this->validSnapshot();
        $snapshot['targets'][9]['effective_sltp']['stop_loss_value'] = '1.00000000';
        $report = ExistingDemoPositionScope::assess($snapshot);
        self::assertContains('TARGET_9_SLTP_SCOPE_CHANGED', $report['blockers']);
        self::assertFalse($report['execution_authorized']);
    }

    public function test_replacing_fixed_usdt_take_profit_with_percentage_blocks_acceptance(): void
    {
        $snapshot = $this->validSnapshot();
        $snapshot['targets'][10]['effective_sltp']['take_profit_type'] = 'percentage';
        $snapshot['targets'][10]['effective_sltp']['take_profit_value'] = '1.0';
        $report = ExistingDemoPositionScope::assess($snapshot);
        self::assertContains('TARGET_10_SLTP_SCOPE_CHANGED', $report['blockers']);
        self::assertFalse($report['execution_authorized']);
    }


    public function test_removed_fixed_usdt_take_profit_blocks_acceptance(): void
    {
        $snapshot = $this->validSnapshot();
        $snapshot['targets'][9]['effective_sltp']['take_profit_type'] = null;
        $snapshot['targets'][9]['effective_sltp']['take_profit_value'] = null;
        $report = ExistingDemoPositionScope::assess($snapshot);
        self::assertContains('TARGET_9_SLTP_SCOPE_CHANGED', $report['blockers']);
        self::assertFalse($report['local_scope_checks_passed']);
        self::assertFalse($report['execution_authorized']);
    }

    public function test_changed_fixed_usdt_amount_blocks_acceptance(): void
    {
        $snapshot = $this->validSnapshot();
        $snapshot['targets'][10]['effective_sltp']['take_profit_value'] = '11.00000000';
        $report = ExistingDemoPositionScope::assess($snapshot);
        self::assertContains('TARGET_10_SLTP_SCOPE_CHANGED', $report['blockers']);
        self::assertFalse($report['execution_authorized']);
    }

    public function test_non_numeric_or_non_finite_tp_value_never_passes(): void
    {
        foreach (['abc', 'INF', '-10', 'NAN'] as $value) {
            $snapshot = $this->validSnapshot();
            $snapshot['targets'][9]['effective_sltp']['take_profit_value'] = $value;
            $report = ExistingDemoPositionScope::assess($snapshot);
            self::assertContains('TARGET_9_SLTP_SCOPE_CHANGED', $report['blockers'], $value);
            self::assertFalse($report['execution_authorized'], $value);
        }
    }

    public function test_position_specific_override_requires_new_acceptance(): void
    {
        $snapshot = $this->validSnapshot();
        $snapshot['targets'][9]['effective_sltp']['source'] = 'scheduled_action';
        $report = ExistingDemoPositionScope::assess($snapshot);
        self::assertContains('TARGET_9_SLTP_SCOPE_CHANGED', $report['blockers']);
        self::assertFalse($report['execution_authorized']);
    }

    public function test_readiness_never_grants_exchange_execution_even_with_exact_sl_and_tp(): void
    {
        $report = ExistingDemoPositionScope::assess($this->validSnapshot());
        self::assertTrue($report['local_scope_checks_passed']);
        self::assertFalse($report['execution_authorized']);
        self::assertFalse($report['deployment_authorized']);
        self::assertFalse($report['orders_submitted']);
    }

}
