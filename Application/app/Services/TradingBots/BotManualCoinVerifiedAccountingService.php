<?php

namespace App\Services\TradingBots;

use App\Models\Bot;
use App\Models\BotManualCoinDemoExecution;
use App\Models\BotManualCoinExecutionAttempt;
use App\Models\BotManualCoinProtectionOrder;
use App\Models\BotPosition;
use App\Models\ExchangeApiKey;
use App\Services\Exchanges\Support\ManualCoinDecimal as Decimal;
use DomainException;
use Illuminate\Support\Facades\DB;

/** Retrieves its own authenticated evidence. No API accepts a review, estimated fill or request body for booking. */
final class BotManualCoinVerifiedAccountingService
{
    public function __construct(private \App\Services\Exchanges\ExchangeManager $exchanges) {}

    public function reconcile(BotManualCoinDemoExecution $execution): array
    {
        $protection = \Illuminate\Support\Facades\Schema::hasTable('bot_manual_coin_protection_orders')
            ? BotManualCoinProtectionOrder::query()->where('attempt_id', $execution->attempt_id)->first() : null;
        $result = $protection ? $this->reconcileProtectionPosition($execution, $protection)
            : $this->bookEvidence($execution, $this->authenticatedEvidence($execution));
        try {
            $copies = app(BotManualCoinCopyExecutionService::class);
            if ($protection) {
                foreach (BotManualCoinDemoExecution::query()->where('position_id', $protection->position_id)->where('status', 'settled')->orderBy('id')->get() as $settled) {
                    $copies->collect($settled);
                }
            } else { $copies->collect($execution); }
        }
        catch (\Throwable) { $result['copy_delivery_status'] = 'collection_pending'; }
        return $result;
    }

    private function authenticatedEvidence(BotManualCoinDemoExecution $execution, bool $includeFunding = true): array
    {
        $execution = $execution->fresh();
        $attempt = BotManualCoinExecutionAttempt::query()->findOrFail($execution->attempt_id);
        $account = ExchangeApiKey::query()->findOrFail($attempt->exchange_api_key_id);
        if ($account->is_live !== false || (int) $account->user_id !== (int) $attempt->intent?->bot?->user_id
            || $account->exchange?->driverKey() !== $attempt->exchange_driver
            || !hash_equals($execution->credential_digest, BotManualCoinDemoExecution::credentialDigest($account))) {
            throw new DomainException('Accounting requires the original authenticated DEMO account identity.');
        }
        $client = $this->exchanges->manualCoinDemoForAccount($account);
        $evidence = $client->evidence($account, $attempt);
        $positionAccount = $execution->position_id
            ? DB::table('bot_manual_coin_position_accounts')->where('position_id', $execution->position_id)->first() : null;
        $start = $positionAccount ? (int) $positionAccount->opened_at_ms : ($evidence['fills'][0]['time_ms'] ?? null);
        if ($start !== null && $includeFunding) {
            // A final close owns funding only through its last confirmed execution.
            $end = $attempt->reduce_only && $evidence['fills'] !== [] && bccomp($evidence['signed_quantity'], '0', 8) === 0
                ? max(array_column($evidence['fills'], 'time_ms')) : $evidence['observed_at_ms'];
            $events = [];
            if ($end - $start > 70 * 86400000) { throw new DomainException('Position funding history exceeds the bounded recovery window; operator review required.'); }
            for ($cursor = $start; $cursor <= $end; $cursor = $until + 1) {
                $until = min($cursor + 7 * 86400000 - 1, $end);
                $events = array_merge($events, $client->funding($account, $attempt->symbol, $cursor, $until));
            }
            $evidence['funding_period'] = [$start, $end];
            $evidence['funding_events'] = $events;
        }
        return $evidence;
    }

    private function reconcileProtectionPosition(BotManualCoinDemoExecution $requested, BotManualCoinProtectionOrder $binding): array
    {
        $position = BotPosition::query()->findOrFail($binding->position_id);
        $before = DB::table('bot_manual_coin_position_accounts')->where('position_id', $position->id)->first();
        if (!$before) { throw new DomainException('Protection cannot infer an unverified position cost basis.'); }
        $orders = BotManualCoinProtectionOrder::query()->where('position_id', $position->id)
            ->whereNotIn('status', ['canceled', 'filled'])->orderBy('id')->limit(9)->get();
        if ($orders->count() > 8) { throw new DomainException('Protection history has too many unresolved generations.'); }
        if ($orders->isEmpty()) {
            $requested = $requested->fresh();
            return ['execution_id' => (int) $requested->id, 'position_id' => (int) $position->id,
                'status' => $requested->status, 'accounted_quantity' => (string) $requested->accounted_quantity,
                'new_fills_booked' => 0, 'retry_allowed' => false, 'funding_verified' => $before->funding_through_ms !== null];
        }
        $bundles = []; $totalDelta = '0'; $last = null; $lastFill = 0;
        foreach ($orders as $order) {
            $execution = BotManualCoinDemoExecution::query()->where('attempt_id', $order->attempt_id)->first();
            if (!$execution) { continue; } // An unclaimed prepared order has never crossed the dispatch fence.
            $evidence = $this->authenticatedEvidence($execution, false);
            $delta = bcsub($evidence['filled_quantity'], (string) $execution->accounted_quantity, 8);
            if (bccomp($delta, '0', 8) < 0) { throw new DomainException('Protective execution quantity moved backwards.'); }
            $totalDelta = bcadd($totalDelta, $delta, 8);
            foreach ($evidence['fills'] as $fill) { $lastFill = max($lastFill, $fill['time_ms']); }
            $bundles[] = [$order, $execution, $evidence, $delta]; $last = $evidence;
        }
        if (!$last) { throw new DomainException('No submitted protective execution is available to reconcile.'); }
        $remaining = bcsub($before->quantity, $totalDelta, 8);
        $signed = $position->type === 'short' ? bcsub('0', $remaining, 8) : $remaining;
        if (bccomp($remaining, '0', 8) < 0 || bccomp($signed, $last['signed_quantity'], 8) !== 0) {
            throw new DomainException('Combined protective fills do not reconcile to independent exchange exposure. No position writes performed.');
        }
        $attempt = BotManualCoinExecutionAttempt::query()->findOrFail($requested->attempt_id);
        $account = ExchangeApiKey::query()->findOrFail($attempt->exchange_api_key_id);
        $client = $this->exchanges->manualCoinDemoForAccount($account);
        $start = (int) $before->opened_at_ms;
        $end = bccomp($remaining, '0', 8) === 0 && $lastFill > 0 ? $lastFill : $last['observed_at_ms'];
        if ($end < $start || $end - $start > 70 * 86400000) { throw new DomainException('Protective funding period is outside the bounded recovery window.'); }
        $funding = [];
        for ($cursor = $start; $cursor <= $end; $cursor = $until + 1) {
            $until = min($cursor + 7 * 86400000 - 1, $end);
            $funding = array_merge($funding, $client->funding($account, $attempt->symbol, $cursor, $until));
        }
        return DB::transaction(function () use ($requested, $position, $before, $bundles, $start, $end, $funding): array {
            Bot::query()->whereKey($position->bot_id)->lockForUpdate()->firstOrFail();
            ExchangeApiKey::query()->whereKey($position->execution_exchange_api_key_id)->lockForUpdate()->firstOrFail();
            $current = DB::table('bot_manual_coin_position_accounts')->where('position_id', $position->id)->lockForUpdate()->first();
            if (!$current || bccomp($current->quantity, $before->quantity, 8) !== 0
                || bccomp($current->entry_notional, $before->entry_notional, 16) !== 0) {
                throw new DomainException('Position changed during batch protective reconciliation.');
            }
            $running = $current->quantity; $results = []; $count = 0;
            foreach ($bundles as [$order, $execution, $evidence, $delta]) {
                $running = bcsub($running, $delta, 8);
                // Each intermediate state is derived from authenticated fills;
                // the independently queried exposure was checked for the whole batch.
                $evidence['signed_quantity'] = $position->type === 'short' ? bcsub('0', $running, 8) : $running;
                $evidence['funding_period'] = [$start, $end]; $evidence['funding_events'] = $funding;
                $result = $this->bookEvidence($execution, $evidence, true); $count += $result['new_fills_booked'];
                $state = match ($evidence['status']) {
                    'FILLED' => 'filled', 'CANCELED', 'REJECTED', 'EXPIRED', 'EXPIRED_IN_MATCH' => 'canceled',
                    default => bccomp($evidence['filled_quantity'], '0', 8) > 0 ? 'partially_filled' : 'live',
                };
                if ($order->execution_order_id !== null && ($evidence['native_execution_order_id'] ?? null) !== $order->execution_order_id) {
                    throw new DomainException('Original protective execution-order linkage changed.');
                }
                if ($order->execution_order_ids !== null && ($evidence['native_execution_order_ids'] ?? null) !== $order->execution_order_ids) {
                    throw new DomainException('Original protective split execution-order linkage changed.');
                }
                $order->update(['native_order_id' => $evidence['order_id'],
                    'execution_order_id' => $evidence['native_execution_order_id'] ?? null,
                    'execution_order_ids' => $evidence['native_execution_order_ids'] ?? null, 'status' => $state]);
                $results[$execution->id] = $result;
            }
            $result = $results[$requested->id] ?? end($results);
            foreach ($bundles as [$order, $execution]) { $execution->fresh()->update(['post_quantity' => $running]); }
            return array_merge($result, ['new_fills_booked' => $count]);
        }, 3);
    }

    private function bookEvidence(BotManualCoinDemoExecution $execution, array $evidence, bool $protectiveBatch = false): array
    {
        return DB::transaction(function () use ($execution, $evidence, $protectiveBatch): array {
            $attempt = BotManualCoinExecutionAttempt::query()->findOrFail($execution->attempt_id);
            Bot::query()->whereKey($attempt->bot_id)->lockForUpdate()->firstOrFail();
            $lockedAccount = ExchangeApiKey::query()->whereKey($attempt->exchange_api_key_id)->lockForUpdate()->firstOrFail();
            $execution = BotManualCoinDemoExecution::query()->whereKey($execution->id)->lockForUpdate()->firstOrFail();
            $intent = $attempt->intent()->lockForUpdate()->firstOrFail();
            $fence = $attempt->dispatchFence()->lockForUpdate()->firstOrFail();
            if ($lockedAccount->is_live !== false
                || (int) $lockedAccount->user_id !== (int) $intent->bot?->user_id
                || $lockedAccount->exchange?->driverKey() !== $attempt->exchange_driver
                || !hash_equals($execution->credential_digest, BotManualCoinDemoExecution::credentialDigest($lockedAccount))
                || !hash_equals($execution->fence_digest, app(BotManualCoinDispatchFenceService::class)->identityDigest($attempt))
                || !hash_equals($execution->fence_digest, $fence->identity_digest)
                || !in_array($fence->status, ['send_uncertain', 'partially_accounted', 'accounted_terminal'], true)
                || (int) $fence->bot_id !== (int) $attempt->bot_id
                || (int) $fence->exchange_api_key_id !== (int) $attempt->exchange_api_key_id
                || $fence->client_order_id !== $attempt->client_order_id || $fence->symbol !== $attempt->symbol
                || $fence->exchange_driver !== $attempt->exchange_driver
                || ($execution->exchange_order_id !== null && $execution->exchange_order_id !== $evidence['order_id'])
                || (!$protectiveBatch && bccomp((string) $execution->requested_quantity, $evidence['requested_quantity'], 8) !== 0)
                || ($protectiveBatch && bccomp($evidence['requested_quantity'], (string) $execution->requested_quantity, 8) > 0)
                || bccomp((string) $execution->contract_value, $evidence['contract_value'] ?? '1', 8) !== 0
                || $evidence['observed_at_ms'] < now()->getTimestampMs() - 30000
                || $evidence['observed_at_ms'] > now()->getTimestampMs() + 5000) {
                throw new DomainException('Authenticated order does not match the committed execution identity.');
            }
            $quantity = Decimal::value($evidence['filled_quantity']);
            if (bccomp($quantity, (string) $execution->requested_quantity, 8) > 0
                || bccomp($quantity, (string) $execution->accounted_quantity, 8) < 0
                || bccomp($quantity, $evidence['requested_quantity'], 8) > 0
                || ($evidence['status'] === 'FILLED' && bccomp($quantity, $evidence['requested_quantity'], 8) !== 0)) {
                throw new DomainException('Exchange cumulative quantity is inconsistent with the immutable order.');
            }
            $priorQuantity = (string) $execution->prior_quantity;
            if ($protectiveBatch) {
                $binding = BotManualCoinProtectionOrder::query()->where('attempt_id', $attempt->id)->lockForUpdate()->firstOrFail();
                $cost = DB::table('bot_manual_coin_position_accounts')->where('position_id', $execution->position_id)->lockForUpdate()->first();
                if (!$cost || !$attempt->reduce_only || (int) $binding->position_id !== (int) $execution->position_id
                    || (int) $attempt->bot_position_id !== (int) $execution->position_id) {
                    throw new DomainException('Protective batch is not bound to the original reduction position.');
                }
                $priorQuantity = bcadd($cost->quantity, (string) $execution->accounted_quantity, 8);
            }
            $expectedQuantity = $attempt->reduce_only ? bcsub($priorQuantity, $quantity, 8) : bcadd($priorQuantity, $quantity, 8);
            $expectedSigned = $attempt->position_type === 'short' ? bcsub('0', $expectedQuantity, 8) : $expectedQuantity;
            if (bccomp($expectedQuantity, '0', 8) < 0 || bccomp($expectedSigned, $evidence['signed_quantity'], 8) !== 0) {
                throw new DomainException('Independent exchange exposure does not reconcile to the attributed execution. Existing accounting preserved.');
            }
            $fills = $evidence['fills'];
            $sum = '0';
            $seen = [];
            foreach ($fills as $fill) {
                if (isset($seen[$fill['trade_id']]) || $fill['order_id'] !== $evidence['order_id']
                    || $fill['time_ms'] < $execution->submitted_at->getTimestampMs() - 5000
                    || $fill['time_ms'] > $evidence['observed_at_ms'] + 5000) {
                    throw new DomainException('Duplicate, misattributed or out-of-period fill evidence.');
                }
                $seen[$fill['trade_id']] = true;
                $sum = bcadd($sum, Decimal::value($fill['quantity'], false, true), 8);
                Decimal::value($fill['price'], false, true);
                Decimal::value($fill['fee_usdt'], true);
                if ($fill['realized_pnl_usdt'] !== null) { Decimal::value($fill['realized_pnl_usdt'], true); }
                if (!$attempt->reduce_only && bccomp($fill['realized_pnl_usdt'], '0', 8) !== 0) {
                    throw new DomainException('An opening execution unexpectedly realized P&L.');
                }
            }
            if (bccomp($sum, $quantity, 8) !== 0) {
                throw new DomainException('Individual fills are incomplete or do not sum to the authenticated order quantity.');
            }
            $position = $execution->position_id ? BotPosition::query()->whereKey($execution->position_id)->lockForUpdate()->firstOrFail() : null;
            $account = $position ? DB::table('bot_manual_coin_position_accounts')->where('position_id', $position->id)->lockForUpdate()->first() : null;
            if ($position) {
                app(BotManualCoinPositionScopeService::class)->assertPositionBelongsTo($intent->allocation, $position);
                $expectedLocal = $attempt->reduce_only
                    ? bcsub($priorQuantity, (string) $execution->accounted_quantity, 8)
                    : bcadd($priorQuantity, (string) $execution->accounted_quantity, 8);
                if (!$account || bccomp($account->quantity, $expectedLocal, 8) !== 0
                    || bccomp((string) $position->contracts, $account->quantity, 8) !== 0
                    || $position->type !== $attempt->position_type) {
                    throw new DomainException('Exact local cost basis or position ownership is unavailable or changed.');
                }
            } elseif ($attempt->bot_position_id !== null || $attempt->reduce_only || $attempt->action === 'scale_in') {
                throw new DomainException('A mutation cannot create or infer its original position.');
            }
            $booked = 0;
            foreach ($fills as $fill) {
                $digest = hash('sha256', json_encode($fill, JSON_THROW_ON_ERROR));
                $existing = DB::table('bot_manual_coin_fill_bookings')->where('exchange_api_key_id', $attempt->exchange_api_key_id)
                    ->where('symbol', $attempt->symbol)->where('trade_id', $fill['trade_id'])->first();
                if ($existing) {
                    if ((int) $existing->execution_id !== (int) $execution->id || !hash_equals($existing->evidence_digest, $digest)) {
                        throw new DomainException('Native fill identity conflicts with previously booked evidence.');
                    }
                    continue;
                }
                if (!$position) {
                    if (BotPosition::query()->where('manual_coin_target_id', $intent->manual_coin_target_id)->whereNull('price_exit')->exists()) {
                        throw new DomainException('Another open position already occupies this allocation.');
                    }
                    $position = BotPosition::query()->create([
                        'bot_id' => $attempt->bot_id, 'manual_coin_target_id' => $attempt->manual_coin_target_id,
                        'execution_exchange_api_key_id' => $attempt->exchange_api_key_id, 'execution_symbol' => $attempt->symbol,
                        'side' => $attempt->order_side, 'type' => $attempt->position_type,
                        'price_entry' => $fill['price'], 'contracts' => '0',
                        'opening_data' => ['source' => 'authenticated_manual_coin_demo', 'client_order_id' => $attempt->client_order_id],
                    ]);
                    DB::table('bot_manual_coin_position_accounts')->insert([
                        'position_id' => $position->id, 'opened_at_ms' => $fill['time_ms'],
                        'created_at' => now(), 'updated_at' => now(),
                    ]);
                    $execution->position_id = $position->id;
                    $account = DB::table('bot_manual_coin_position_accounts')->where('position_id', $position->id)->first();
                }
                $oldQty = $account->quantity;
                $grossPnl = $fill['realized_pnl_usdt'];
                if ($attempt->reduce_only) {
                    if (bccomp($fill['quantity'], $oldQty, 8) > 0) { throw new DomainException('Close fill exceeds remaining local exposure.'); }
                    if ($grossPnl === null) {
                        // Bybit fills carry prices and closed size, not per-fill P&L.
                        // Derive it only from our verified remaining linear cost basis.
                        $entry = bcdiv($account->entry_notional, $oldQty, 24);
                        $difference = $attempt->position_type === 'long'
                            ? bcsub($fill['price'], $entry, 24) : bcsub($entry, $fill['price'], 24);
                        $grossPnl = bcmul($difference, $fill['quantity'], 8);
                    }
                    $remaining = bcsub($oldQty, $fill['quantity'], 8);
                    $account->entry_notional = bccomp($remaining, '0', 8) === 0 ? '0'
                        : bcdiv(bcmul($account->entry_notional, $remaining, 24), $oldQty, 16);
                    $account->quantity = $remaining;
                } else {
                    $account->entry_notional = bcadd($account->entry_notional, bcmul($fill['quantity'], $fill['price'], 16), 16);
                    $account->quantity = bcadd($oldQty, $fill['quantity'], 8);
                }
                $account->fees_usdt = bcadd($account->fees_usdt, $fill['fee_usdt'], 8);
                $account->gross_pnl_usdt = bcadd($account->gross_pnl_usdt, $grossPnl, 8);
                DB::table('bot_manual_coin_fill_bookings')->insert([
                    'execution_id' => $execution->id, 'position_id' => $position->id,
                    'exchange_api_key_id' => $attempt->exchange_api_key_id, 'symbol' => $attempt->symbol,
                        'trade_id' => $fill['trade_id'], 'exchange_order_id' => $fill['native_execution_order_id'] ?? $fill['order_id'],
                    'quantity' => $fill['quantity'], 'price' => $fill['price'],
                    'fee_usdt' => $fill['fee_usdt'], 'realized_pnl_usdt' => $grossPnl,
                    'executed_at_ms' => $fill['time_ms'], 'evidence_digest' => $digest,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                $booked++;
            }
            if ($position && $account) {
                if (bccomp($account->quantity, $expectedQuantity, 8) !== 0) {
                    throw new DomainException('The cumulative fill set changed identity; incremental accounting cannot reconcile.');
                }
                $this->bookFunding($attempt, $position, $account, $evidence);
                DB::table('bot_manual_coin_position_accounts')->where('position_id', $position->id)->update([
                    'quantity' => $account->quantity, 'entry_notional' => $account->entry_notional,
                    'fees_usdt' => $account->fees_usdt, 'gross_pnl_usdt' => $account->gross_pnl_usdt,
                    'funding_usdt' => $account->funding_usdt, 'funding_through_ms' => $account->funding_through_ms,
                    'updated_at' => now(),
                ]);
                $position->contracts = $account->quantity;
                $position->gross_pnl = $account->gross_pnl_usdt;
                $position->pnl = bcadd(bcsub($account->gross_pnl_usdt, $account->fees_usdt, 8), $account->funding_usdt, 8);
                if (bccomp($account->quantity, '0', 8) > 0) {
                    $position->price_entry = bcdiv($account->entry_notional, $account->quantity, 8);
                } elseif ($attempt->reduce_only && ($booked > 0 || $position->price_exit === null)) {
                    $notional = '0'; $closedQty = '0';
                    foreach (DB::table('bot_manual_coin_fill_bookings as fills')
                        ->join('bot_manual_coin_demo_executions as executions', 'executions.id', '=', 'fills.execution_id')
                        ->join('bot_manual_coin_execution_attempts as attempts', 'attempts.id', '=', 'executions.attempt_id')
                        ->where('fills.position_id', $position->id)->where('attempts.reduce_only', true)
                        ->get(['fills.quantity', 'fills.price']) as $row) {
                        $notional = bcadd($notional, bcmul($row->quantity, $row->price, 16), 16);
                        $closedQty = bcadd($closedQty, $row->quantity, 8);
                    }
                    $position->price_exit = bcdiv($notional, $closedQty, 8);
                    $position->closed_pnl = $position->pnl;
                    $position->close_source = $protectiveBatch ? 'manual_coin_protection' : BotPosition::CLOSE_SOURCE_MANUAL_UI;
                    $position->is_manual_close = !$protectiveBatch;
                    if ($protectiveBatch) {
                        $position->closing_data = ['source' => 'authenticated_manual_coin_protection',
                            'reason' => $binding->kind === 'sl' ? 'stop_loss' : 'take_profit', 'generation' => $binding->generation];
                    }
                    $position->close_status = $account->funding_through_ms === null ? BotPosition::CLOSE_STATUS_PENDING_SYNC : BotPosition::CLOSE_STATUS_SYNCED;
                    $position->close_client_order_id = $attempt->client_order_id;
                    $position->close_exchange_order_id = $evidence['order_id'];
                    $position->close_synced_at = $account->funding_through_ms === null ? null : now();
                }
                if ($position->price_exit !== null) { $position->closed_pnl = $position->pnl; }
                $position->save();
            }
            $terminal = in_array($evidence['status'], ['FILLED', 'CANCELED', 'REJECTED', 'EXPIRED', 'EXPIRED_IN_MATCH'], true);
            $execution->exchange_order_id = $evidence['order_id'];
            $execution->post_quantity = $expectedQuantity;
            $execution->accounted_quantity = $quantity;
            $execution->status = $terminal ? (bccomp($quantity, '0', 8) > 0 ? 'settled' : 'rejected_or_canceled')
                : (bccomp($quantity, '0', 8) > 0 ? 'partially_filled' : 'pending');
            $execution->reconciled_at = now();
            $execution->save();
            $fence->update(['status' => $terminal ? 'accounted_terminal' : (bccomp($quantity, '0', 8) > 0 ? 'partially_accounted' : 'send_uncertain')]);
            $intent->update(['status' => $terminal ? 'completed' : ($protectiveBatch && bccomp($quantity, '0', 8) === 0 ? 'protecting' : 'unknown')]);
            return ['execution_id' => (int) $execution->id, 'status' => $execution->status,
                'position_id' => $position?->id, 'new_fills_booked' => $booked,
                'accounted_quantity' => $quantity, 'retry_allowed' => false,
                'funding_verified' => $account?->funding_through_ms !== null];
        }, 3);
    }

    private function bookFunding(BotManualCoinExecutionAttempt $attempt, BotPosition $position, object $account, array $evidence): void
    {
        if (!isset($evidence['funding_period'])) { return; }
        [$start, $end] = $evidence['funding_period'];
        if ($start !== (int) $account->opened_at_ms || $end < $start || $end > $evidence['observed_at_ms']) {
            throw new DomainException('Funding period does not match this position.');
        }
        foreach ($evidence['funding_events'] as $event) {
            if ($event['time_ms'] < $start || $event['time_ms'] > $end) { throw new DomainException('Funding event outside settlement period.'); }
            $existing = DB::table('bot_manual_coin_funding_bookings')->where('exchange_api_key_id', $attempt->exchange_api_key_id)
                ->where('symbol', $attempt->symbol)->where('native_id', $event['id'])->first();
            if ($existing) {
                if ((int) $existing->position_id !== (int) $position->id || (int) $existing->settled_at_ms !== $event['time_ms']
                    || bccomp($existing->amount_usdt, $event['amount_usdt'], 8) !== 0) {
                    throw new DomainException('Funding identity conflicts with a prior booking.');
                }
                continue;
            }
            $amount = Decimal::value($event['amount_usdt'], true);
            DB::table('bot_manual_coin_funding_bookings')->insert([
                'position_id' => $position->id, 'exchange_api_key_id' => $attempt->exchange_api_key_id,
                'symbol' => $attempt->symbol, 'native_id' => $event['id'], 'amount_usdt' => $amount,
                'settled_at_ms' => $event['time_ms'], 'created_at' => now(), 'updated_at' => now(),
            ]);
            $account->funding_usdt = bcadd($account->funding_usdt, $amount, 8);
        }
        $account->funding_through_ms = max((int) $account->funding_through_ms, $end);
    }
}
