<?php

namespace App\Services\TradingBots;

use App\Models\BotManualCoinDispatchFence;
use App\Models\BotManualCoinTradeIntent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use LogicException;

/**
 * Phase 5: read-only, intentionally non-authoritative release audit.
 * It reports only aggregate DB counts and code-boundary flags; it never reads API keys,
 * makes exchange requests, modifies rows or treats operator-supplied fills as evidence.
 * This is NOT a path to turn on real DEMO or LIVE order submission.
 */
final class BotManualCoinPhase5ReleaseReadinessService
{
    private const REQUIRED_TABLES = [
        'bot_manual_coin_targets',
        'bot_manual_coin_trade_intents',
        'bot_manual_coin_reversal_legs',
        'bot_manual_coin_execution_attempts',
        'bot_manual_coin_dispatch_fences',
        'bot_manual_coin_order_observations',
        'bot_manual_coin_settlement_reviews',
        'bot_manual_coin_demo_executions',
        'bot_manual_coin_fill_bookings',
        'bot_manual_coin_position_accounts',
        'bot_manual_coin_funding_bookings',
        'bot_manual_coin_protection_configs',
        'bot_manual_coin_protection_orders',
        'bot_manual_coin_copy_grants',
        'bot_manual_coin_copy_cycles',
        'bot_manual_coin_copy_deliveries',
        'bot_manual_coin_copy_exits',
    ];

    private const RELEASE_BLOCKERS = [
        'REAL_DEMO_SUBMISSION_NOT_CERTIFIED',
        'KUCOIN_SUPPORTED_DEMO_ENDPOINT_UNAVAILABLE',
        'MYSQL_CONCURRENCY_AND_CRASH_ACCEPTANCE_NOT_RECORDED',
        'REVERSAL_EXCHANGE_ACCEPTANCE_NOT_RECORDED',
        'NATIVE_PROTECTION_EXCHANGE_ACCEPTANCE_NOT_RECORDED',
        'CROSS_EXCHANGE_COPY_ACCEPTANCE_NOT_RECORDED',
        'FIVE_VENUE_DEMO_ACCEPTANCE_NOT_RECORDED',
        'SECURITY_AND_ROLLBACK_SIGNOFF_NOT_RECORDED',
    ];

    /**
     * Independent of the database. The last two categories are explicitly *not*
     * proved safe by source-code checks; they need human DEMO acceptance.
     * @return array<string,mixed>
     */
    public function policy(): array
    {
        $hardGatesClosed =
            BotManualCoinDemoAttemptService::SUBMISSION_ENABLED === false
            && BotManualCoinExecutionEnvelopeService::SUBMISSION_ENABLED === false
            && BotManualCoinRestrictedDemoPost::SUBMISSION_ENABLED === false
            && BotManualCoinOneShotDemoTransport::SUBMISSION_ENABLED === false
            && BotManualCoinSettlementReviewService::AUTHENTICATED_BOOKING_ENABLED === false;

        $blockers = self::RELEASE_BLOCKERS;
        if (!$hardGatesClosed) {
            // If even one existing deny-by-default guard drifts, stop immediately.
            $blockers[] = 'HARD_SUBMISSION_OR_BOOKING_GUARD_REGRESSION';
        }

        return [
            'status' => 'BLOCKED',
            'review_type' => 'manual_multi_coin_release_audit',
            'scope' => ['binance_futures', 'bybit_futures', 'bitget_futures', 'okx_futures', 'kucoin_futures'],
            'implemented_authenticated_demo_drivers' => ['binance_futures', 'bybit_futures', 'bitget_futures', 'okx_futures'],
            'implementation_scope' => 'Four-venue isolated DEMO OPEN, Scale-In, CLOSE, two-step reversal, native mark-price position protection and owner-authorized coin-matched follower execution. Authenticated bounded fills, explicit USDT fees/funding, exact independent ledgers. KuCoin disabled; external exchange and MySQL concurrency acceptance outstanding.',
            'external_demo_acceptance_recorded' => false,
            'existing_submission_and_booking_gates_closed' => $hardGatesClosed,
            'demo_orders_authorized' => false,
            'live_orders_authorized' => false,
            'position_booking_authorized' => false,
            'reversal_open_authorized' => false,
            'sltp_orders_authorized' => false,
            'copy_orders_authorized' => false,
            'rollback_or_retry_authorized' => false,
            'blocker_codes' => $blockers,
        ];
    }

    /**
     * Aggregate read-only DB snapshot. No row IDs, client order IDs, secrets, signed
     * payloads or raw exception messages can be included in this report.
     * @return array<string,mixed>
     */
    public function inspect(): array
    {
        $report = $this->policy();
        $report['read_only'] = true;
        $report['external_requests_made'] = false;
        $report['database_status'] = 'unavailable';
        $report['missing_tables'] = [];
        $report['aggregate_counts'] = [];

        try {
            $missing = [];
            foreach (self::REQUIRED_TABLES as $table) {
                if (!Schema::hasTable($table)) {
                    $missing[] = $table;
                }
            }
            $report['missing_tables'] = $missing;
            if ($missing !== []) {
                $report['database_status'] = 'incomplete';
                $report['blocker_codes'][] = 'REQUIRED_MANUAL_COIN_SCHEMA_INCOMPLETE';
                return $report;
            }

            // Counts only. Never enumerate users, positions, exchange keys, or orders.
            $report['aggregate_counts'] = [
                'target_allocations' => DB::table('bot_manual_coin_targets')->count(),
                'unresolved_trade_intents' => DB::table('bot_manual_coin_trade_intents')
                    ->whereIn('status', BotManualCoinTradeIntent::UNRESOLVED_STATUSES)->count(),
                'reserved_execution_attempts' => DB::table('bot_manual_coin_execution_attempts')
                    ->where('status', 'reserved_unsubmitted')->count(),
                'uncertain_or_review_dispatches' => DB::table('bot_manual_coin_dispatch_fences')
                    ->whereIn('status', [
                        BotManualCoinDispatchFence::STATUS_SEND_UNCERTAIN,
                        BotManualCoinDispatchFence::STATUS_REVIEW,
                        BotManualCoinDispatchFence::STATUS_FILL_EVIDENCE,
                    ])->count(),
                'signed_order_observations' => DB::table('bot_manual_coin_order_observations')->count(),
                'unverified_settlement_reviews' => DB::table('bot_manual_coin_settlement_reviews')
                    ->where('status', 'unverified_review_only')->count(),
                'verified_fill_bookings' => DB::table('bot_manual_coin_fill_bookings')->count(),
                'unresolved_authenticated_demo_executions' => DB::table('bot_manual_coin_demo_executions')
                    ->whereNotIn('status', ['settled', 'rejected_or_canceled'])->count(),
                'staged_reversal_open_legs' => DB::table('bot_manual_coin_reversal_legs')
                    ->where('leg', 'open')->count(),
            ];
            $report['database_status'] = 'inspected';
            if ($report['aggregate_counts']['uncertain_or_review_dispatches'] > 0
                || $report['aggregate_counts']['unresolved_authenticated_demo_executions'] > 0) {
                $report['blocker_codes'][] = 'UNRESOLVED_DISPATCHES_REQUIRE_INDIVIDUAL_RECONCILIATION';
            }
            if ($report['aggregate_counts']['unverified_settlement_reviews'] > 0) {
                $report['blocker_codes'][] = 'UNVERIFIED_SETTLEMENT_REVIEWS_NOT_BOOKABLE';
            }
        } catch (\Throwable) {
            // Do not leak connection information, sensitive data or query exception details.
            $report['database_status'] = 'unavailable';
            $report['missing_tables'] = [];
            $report['aggregate_counts'] = [];
            $report['blocker_codes'][] = 'DATABASE_INSPECTION_FAILED';
        }
        return $report;
    }

    /** Audits cannot promote an account to DEMO/LIVE execution. */
    public function authorizeDemo(): never
    {
        throw new LogicException('Phase 5 readiness inspection cannot authorize Manual Multi-Coin DEMO submission.');
    }

    public function authorizeLive(): never
    {
        throw new LogicException('Phase 5 readiness inspection cannot authorize Manual Multi-Coin LIVE trading.');
    }
}
