<?php

namespace App\Services\TradingBots;

use App\Models\Bot;
use App\Models\BotCopier;
use App\Models\BotManualCoinDemoExecution;
use App\Models\BotManualCoinExecutionAttempt;
use App\Models\BotManualCoinTarget;
use App\Models\BotManualCoinTradeIntent;
use App\Models\BotPosition;
use App\Services\Exchanges\Support\ManualCoinDecimal as Decimal;
use DomainException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/** Durable follower outbox. The legacy copier never receives these signals. */
final class BotManualCoinCopyExecutionService
{
    public function configure(BotCopier $copier, int $operatorId, string $margin, int $leverage, bool $consent, bool $crossExchange = false): array
    {
        $copier = $copier->fresh();
        $child = $copier->childBot;
        abort_unless($child && (int) $child->user_id === $operatorId && (int) $copier->copier_user_id === $operatorId, 404);
        $this->relationship($copier);
        $account = $child->exchangeApiKey;
        $this->gate($operatorId, (int) $account->id);
        $margin = Decimal::value($margin, false, true);
        $accounts = app(BotManualCoinTargetService::class)->eligibleAccounts($child);
        $symbols = app(BotManualCoinTargetService::class)->availableSymbolsForAccounts($accounts);
        if (!$consent || $account->is_live !== false || $child->is_live || $child->bot_type !== 'oneway' || $child->margin_mode !== 'isolated'
            || !in_array($child->symbol, $symbols[$account->id] ?? [], true)
            || bccomp($margin, '1', 8) < 0 || bccomp($margin, '100000000', 8) > 0 || $leverage < 1 || $leverage > 125
            || (int) $account->user_id !== $operatorId || !$child->user?->subscription?->isActive()) {
            throw new DomainException('A subscribed owner must authorize its own isolated DEMO coin allocation and account.');
        }
        // Resolve capability without any network call; unsupported DEMO venues remain disabled.
        app(\App\Services\Exchanges\ExchangeManager::class)->manualCoinDemoForAccount($account);
        return DB::transaction(function () use ($copier, $child, $account, $operatorId, $margin, $leverage, $crossExchange): array {
            Bot::query()->whereKey($child->id)->lockForUpdate()->firstOrFail();
            $existingGrant = DB::table('bot_manual_coin_copy_grants')->where('copier_id', $copier->id)->lockForUpdate()->first();
            $existingTarget = $existingGrant ? BotManualCoinTarget::query()->find($existingGrant->allocation_id) : null;
            $unchanged = $existingTarget && (int) $existingTarget->bot_id === (int) $child->id
                && (int) $existingTarget->exchange_api_key_id === (int) $account->id && $existingTarget->symbol === $child->symbol
                && bccomp((string) $existingTarget->margin_amount, $margin, 8) === 0 && (int) $existingTarget->leverage === $leverage
                && (bool) $existingGrant->cross_exchange_authorized === $crossExchange
                && hash_equals($existingGrant->credential_digest, BotManualCoinDemoExecution::credentialDigest($account));
            if (!$unchanged && (BotPosition::query()->where('bot_id', $child->id)->whereNull('price_exit')->exists()
                || BotManualCoinTradeIntent::query()->where('bot_id', $child->id)->whereIn('status', BotManualCoinTradeIntent::UNRESOLVED_STATUSES)->exists()
                || DB::table('bot_manual_coin_copy_deliveries')->where('copier_id', $copier->id)->whereNotIn('status', ['settled', 'no_fill', 'canceled'])->exists())) {
                throw new DomainException('Reconcile all existing follower exposure and pending deliveries before changing copy authorization.');
            }
            $target = BotManualCoinTarget::query()->firstOrNew(['bot_id' => $child->id, 'exchange_api_key_id' => $account->id, 'symbol' => $child->symbol]);
            $target->fill(['margin_amount' => $margin, 'leverage' => $leverage, 'enabled' => true])->save();
            DB::table('bot_manual_coin_copy_grants')->updateOrInsert(['copier_id' => $copier->id], [
                'operator_id' => $operatorId, 'allocation_id' => $target->id,
                'credential_digest' => BotManualCoinDemoExecution::credentialDigest($account), 'enabled' => true,
                'cross_exchange_authorized' => $crossExchange, 'created_at' => now(), 'updated_at' => now(),
            ]);
            return ['copier_id' => (int) $copier->id, 'status' => 'authorized', 'symbol' => $child->symbol, 'orders_submitted' => false];
        }, 3);
    }

    public function disable(BotCopier $copier, int $operatorId): array
    {
        abort_unless((int) $copier->copier_user_id === $operatorId && (int) $copier->childBot?->user_id === $operatorId, 404);
        DB::table('bot_manual_coin_copy_grants')->where('copier_id', $copier->id)->where('operator_id', $operatorId)
            ->update(['enabled' => false, 'updated_at' => now()]);
        return ['copier_id' => (int) $copier->id, 'status' => 'disabled', 'notice' => 'New follower orders are disabled. Existing uncertain orders still require reconciliation.'];
    }

    /** Called after authenticated settlement; uniqueness makes crash/repeated parent events harmless. */
    public function collect(BotManualCoinDemoExecution $parent): void
    {
        if (!Schema::hasTable('bot_manual_coin_copy_grants')) { return; }
        $parent = $parent->fresh();
        $source = BotManualCoinExecutionAttempt::query()->findOrFail($parent->attempt_id)->intent;
        if ($source->bot->is_child_bot || $parent->status !== 'settled' || !$parent->reconciled_at || !$parent->wire_claimed_at
            || !$parent->position_id || bccomp((string) $parent->accounted_quantity, '0', 8) <= 0) { return; }
        $grants = DB::table('bot_manual_coin_copy_grants as grants')->join('bot_copiers as copiers', 'copiers.id', '=', 'grants.copier_id')
            ->where('copiers.parent_bot_id', $source->bot_id)->where('grants.enabled', true)
            ->where('grants.created_at', '<=', $parent->submitted_at)->orderBy('grants.id')->limit(201)->get(['grants.*']);
        if ($grants->count() > 200) { throw new DomainException('Copy fanout exceeds the bounded subscriber limit.'); }
        foreach ($grants as $grant) {
            $target = BotManualCoinTarget::query()->find($grant->allocation_id);
            if (!$target || $target->symbol !== $source->symbol) { continue; }
            DB::transaction(function () use ($parent, $source, $grant): void {
                BotCopier::query()->whereKey($grant->copier_id)->lockForUpdate()->firstOrFail();
                if (DB::table('bot_manual_coin_copy_deliveries')->where('parent_execution_id', $parent->id)->where('copier_id', $grant->copier_id)->exists()) { return; }
                $action = $source->action === 'reverse' ? 'close' : $source->action;
                $cycle = DB::table('bot_manual_coin_copy_cycles')->where('copier_id', $grant->copier_id)->where('parent_position_id', $parent->position_id)->lockForUpdate()->first();
                if (!$cycle && str_starts_with($action, 'open_')) {
                    $id = DB::table('bot_manual_coin_copy_cycles')->insertGetId(['copier_id' => $grant->copier_id,
                        'parent_position_id' => $parent->position_id, 'parent_quantity_seen' => '0.00000000', 'created_at' => now(), 'updated_at' => now()]);
                    $cycle = DB::table('bot_manual_coin_copy_cycles')->where('id', $id)->first();
                }
                $post = Decimal::value((string) $parent->post_quantity);
                $numerator = $action === 'close' && $cycle ? bcsub($cycle->parent_quantity_seen, $post, 8) : null;
                if ($numerator !== null && bccomp($numerator, '0', 8) < 0) { throw new DomainException('Parent reductions arrived out of order; no follower order authorized.'); }
                DB::table('bot_manual_coin_copy_deliveries')->insert([
                    'parent_execution_id' => $parent->id, 'copier_id' => $grant->copier_id, 'grant_id' => $grant->id,
                    'cycle_id' => $cycle?->id, 'request_id' => (string) Str::uuid(), 'action' => $action,
                    'reduction_numerator' => $numerator, 'reduction_denominator' => $action === 'close' ? $cycle?->parent_quantity_seen : null,
                    'status' => $numerator !== null && bccomp($numerator, '0', 8) === 0 ? 'no_fill' : 'pending',
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                if ($cycle) { DB::table('bot_manual_coin_copy_cycles')->where('id', $cycle->id)->update(['parent_quantity_seen' => $post, 'updated_at' => now()]); }
            }, 3);
        }
    }

    public function process(int $deliveryId): array
    {
        $delivery = DB::table('bot_manual_coin_copy_deliveries')->where('id', $deliveryId)->first();
        if (!$delivery) { throw new DomainException('Copy delivery does not exist.'); }
        $copier = BotCopier::query()->findOrFail($delivery->copier_id);
        $lock = Cache::lock('manual_coin_copy_child_' . $copier->child_bot_id, 120);
        if (!$lock->get()) { return ['delivery_id' => $deliveryId, 'status' => 'busy']; }
        try {
            $delivery = DB::table('bot_manual_coin_copy_deliveries')->where('id', $deliveryId)->first();
            if (in_array($delivery->status, ['settled', 'no_fill', 'canceled'], true)) {
                return ['delivery_id' => $deliveryId, 'status' => $delivery->status, 'failure_code' => $delivery->failure_code];
            }
            $intent = $delivery->intent_id ? BotManualCoinTradeIntent::query()->findOrFail($delivery->intent_id) : null;
            $parent = BotManualCoinDemoExecution::query()->findOrFail($delivery->parent_execution_id);
            $source = BotManualCoinExecutionAttempt::query()->findOrFail($parent->attempt_id)->intent;
            if (!$intent) {
                $cycle = $delivery->cycle_id ? DB::table('bot_manual_coin_copy_cycles')->where('id', $delivery->cycle_id)->first() : null;
                if ($cycle?->child_position_id && BotPosition::query()->whereKey($cycle->child_position_id)->whereNotNull('price_exit')->exists()
                    && DB::table('bot_manual_coin_copy_exits as exits')->join('bot_manual_coin_trade_intents as intents', 'intents.id', '=', 'exits.intent_id')
                        ->join('bot_manual_coin_execution_attempts as attempts', 'attempts.manual_coin_trade_intent_id', '=', 'intents.id')
                        ->join('bot_manual_coin_demo_executions as executions', 'executions.attempt_id', '=', 'attempts.id')
                        ->where('exits.cycle_id', $cycle->id)->where('intents.status', 'completed')->where('executions.status', 'settled')
                        ->whereIn('executions.post_quantity', ['0', '0.00000000'])->exists()) {
                    return $this->state($deliveryId, 'no_fill'); // The owner independently closed this exact follower cycle.
                }
                $grant = $this->validate($delivery, $copier, $source);
                if (DB::table('bot_manual_coin_copy_deliveries')->where('copier_id', $copier->id)->where('id', '<', $deliveryId)
                    ->whereNotIn('status', ['settled', 'no_fill', 'canceled'])->exists()) {
                    return $this->state($deliveryId, 'waiting_prior_delivery');
                }
                $intent = DB::transaction(function () use ($delivery, $parent, $copier, $grant): BotManualCoinTradeIntent {
                    Bot::query()->whereKey($copier->child_bot_id)->lockForUpdate()->firstOrFail();
                    $current = DB::table('bot_manual_coin_copy_deliveries')->where('id', $delivery->id)->lockForUpdate()->first();
                    if ($current->intent_id) { return BotManualCoinTradeIntent::query()->findOrFail($current->intent_id); }
                    $cycle = DB::table('bot_manual_coin_copy_cycles')->where('id', $current->cycle_id)->where('copier_id', $copier->id)
                        ->where('parent_position_id', $parent->position_id)->first();
                    if (str_starts_with($delivery->action, 'open_')) {
                        if (!$cycle || $cycle->child_position_id) { throw new DomainException('Parent OPEN lacks its original empty follower position cycle.'); }
                    } elseif (!$cycle || !$cycle->child_position_id) { throw new DomainException('No authenticated follower position maps to this parent cycle.'); }
                    DB::table('bot_manual_coin_copy_deliveries')->where('id', $delivery->id)->update(['status' => 'staging', 'cycle_id' => $cycle->id, 'updated_at' => now()]);
                    $target = BotManualCoinTarget::query()->findOrFail($grant->allocation_id);
                    $intent = app(BotManualCoinTradeIntentService::class)->stage($copier->childBot->fresh(), $target,
                        $delivery->action, $delivery->request_id, $cycle->child_position_id ? (int) $cycle->child_position_id : null);
                    DB::table('bot_manual_coin_copy_deliveries')->where('id', $delivery->id)->update(['intent_id' => $intent->id, 'status' => 'prepared', 'updated_at' => now()]);
                    return $intent;
                }, 3);
            }
            if ($intent->status === 'cancelled') { return $this->state($deliveryId, 'canceled'); }
            $execution = BotManualCoinDemoExecution::query()->whereIn('attempt_id', $intent->executionAttempts()->select('id'))->first();
            if (!$execution) {
                $this->assertChildIntent($intent);
                app(BotManualCoinDemoExecutionService::class)->execute($intent, (int) $copier->copier_user_id, true);
            }
            // Existing orders are queried even if a grant/subscription/server gate was revoked.
            $result = app(BotManualCoinDemoExecutionService::class)->reconcile($intent, (int) $copier->copier_user_id);
            if ($result['position_id']) {
                DB::table('bot_manual_coin_copy_cycles')->where('id', DB::table('bot_manual_coin_copy_deliveries')->where('id', $deliveryId)->value('cycle_id'))
                    ->where(function ($query) use ($result) { $query->whereNull('child_position_id')->orWhere('child_position_id', $result['position_id']); })
                    ->update(['child_position_id' => $result['position_id'], 'updated_at' => now()]);
            }
            return $this->state($deliveryId, $result['status'] === 'rejected_or_canceled' ? 'no_fill' : $result['status']);
        } catch (\Throwable) {
            // One follower's failure cannot roll back a settled parent or another follower.
            return $this->state($deliveryId, 'blocked', 'validation_or_evidence_pending');
        } finally { $lock->release(); }
    }

    public function hasChildProvenance(Bot $bot, BotManualCoinTarget $allocation, ?int $intentId): bool
    {
        if (!Schema::hasTable('bot_manual_coin_copy_deliveries')) { return false; }
        if ($this->hasOwnerExitProvenance($bot, $allocation, $intentId)) { return true; }
        return DB::table('bot_manual_coin_copy_deliveries as deliveries')->join('bot_manual_coin_copy_grants as grants', 'grants.id', '=', 'deliveries.grant_id')
            ->join('bot_copiers as copiers', 'copiers.id', '=', 'deliveries.copier_id')
            ->where('copiers.child_bot_id', $bot->id)->where('grants.allocation_id', $allocation->id)
            ->where('grants.enabled', true)->where('grants.operator_id', $bot->user_id)
            ->when($intentId !== null, fn ($query) => $query->where('deliveries.intent_id', $intentId),
                fn ($query) => $query->whereNull('deliveries.intent_id')->where('deliveries.status', 'staging'))
            ->exists();
    }

    public function assertChildIntent(BotManualCoinTradeIntent $intent): void
    {
        if ($this->isOwnerExit($intent)) {
            $exit = DB::table('bot_manual_coin_copy_exits')->where('intent_id', $intent->id)->first();
            $grant = DB::table('bot_manual_coin_copy_grants')->where('id', $exit->grant_id)->first();
            $cycle = DB::table('bot_manual_coin_copy_cycles')->where('id', $exit->cycle_id)->first();
            $account = $intent->allocation?->exchangeApiKey;
            if ($intent->action !== 'close' || $intent->idempotency_key !== $exit->request_id
                || (int) $exit->operator_id !== (int) $intent->bot->user_id || (int) $grant?->operator_id !== (int) $exit->operator_id
                || (int) $grant?->allocation_id !== (int) $intent->manual_coin_target_id || !$account
                || (int) $cycle?->child_position_id !== (int) $intent->bot_position_id
                || !hash_equals($grant->credential_digest, BotManualCoinDemoExecution::credentialDigest($account))) {
                throw new DomainException('Owner exit authorization does not match the original follower position/account.');
            }
            return;
        }
        $delivery = DB::table('bot_manual_coin_copy_deliveries')->where('intent_id', $intent->id)->first();
        if (!$delivery || $delivery->action !== $intent->action || $delivery->request_id !== $intent->idempotency_key) {
            throw new DomainException('Child manual orders require durable settled-parent copy provenance.');
        }
        $copier = BotCopier::query()->findOrFail($delivery->copier_id);
        $parent = BotManualCoinDemoExecution::query()->findOrFail($delivery->parent_execution_id);
        $source = BotManualCoinExecutionAttempt::query()->findOrFail($parent->attempt_id)->intent;
        $grant = $this->validate($delivery, $copier, $source, (int) $intent->id);
        $cycle = DB::table('bot_manual_coin_copy_cycles')->where('id', $delivery->cycle_id)->first();
        if ((int) $intent->bot_id !== (int) $copier->child_bot_id || (int) $intent->manual_coin_target_id !== (int) $grant->allocation_id
            || !$cycle || (int) $cycle->parent_position_id !== (int) $parent->position_id
            || (!str_starts_with($intent->action, 'open_') && (int) $cycle->child_position_id !== (int) $intent->bot_position_id)) {
            throw new DomainException('Copy intent does not match its independent follower position cycle.');
        }
    }

    public function reductionQuantity(BotManualCoinTradeIntent $intent, array $market, string $remaining): ?string
    {
        if (!$intent->bot->is_child_bot || $intent->action !== 'close') { return null; }
        $this->assertChildIntent($intent);
        if ($this->isOwnerExit($intent)) { return null; } // Explicit owner exit reduces the full verified remainder.
        $delivery = DB::table('bot_manual_coin_copy_deliveries')->where('intent_id', $intent->id)->first();
        $numerator = Decimal::value($delivery->reduction_numerator, false, true);
        $denominator = Decimal::value($delivery->reduction_denominator, false, true);
        if (bccomp($denominator, '0', 8) <= 0 || bccomp($numerator, $denominator, 8) > 0) { throw new DomainException('Parent reduction ratio is unverified.'); }
        $step = null;
        foreach ($market['filters'] ?? [] as $filter) { if (($filter['filterType'] ?? null) === 'MARKET_LOT_SIZE') { $step = Decimal::value($filter['stepSize'] ?? null, false, true); } }
        if ($step === null) { throw new DomainException('Follower-specific quantity step is required.'); }
        $raw = bcdiv(bcmul($remaining, $numerator, 16), $denominator, 16);
        return bcmul(bcdiv($raw, $step, 0), $step, 8);
    }

    public function hasOwnerExitProvenance(Bot $bot, BotManualCoinTarget $allocation, ?int $intentId): bool
    {
        if (!Schema::hasTable('bot_manual_coin_copy_exits')) { return false; }
        return DB::table('bot_manual_coin_copy_exits as exits')->join('bot_manual_coin_copy_grants as grants', 'grants.id', '=', 'exits.grant_id')
            ->join('bot_manual_coin_copy_cycles as cycles', 'cycles.id', '=', 'exits.cycle_id')->join('bot_positions as positions', 'positions.id', '=', 'cycles.child_position_id')
            ->where('positions.bot_id', $bot->id)->where('positions.manual_coin_target_id', $allocation->id)
            ->where('grants.allocation_id', $allocation->id)->where('grants.operator_id', $bot->user_id)->where('exits.operator_id', $bot->user_id)
            ->when($intentId !== null, fn ($query) => $query->where('exits.intent_id', $intentId), fn ($query) => $query->whereNull('exits.intent_id'))
            ->exists();
    }

    public function isOwnerExit(BotManualCoinTradeIntent $intent): bool
    {
        return Schema::hasTable('bot_manual_coin_copy_exits') && DB::table('bot_manual_coin_copy_exits')->where('intent_id', $intent->id)->exists();
    }

    /** Persist owner consent for a reducing exit; caller may bind native per-position protection before dispatch. */
    public function prepareOwnedExit(Bot $bot, BotPosition $position, int $operatorId, string $requestId, bool $consent): BotManualCoinTradeIntent
    {
        abort_unless((int) $bot->user_id === $operatorId && (int) $position->bot_id === (int) $bot->id && $bot->is_child_bot, 404);
        if (!$consent || !Str::isUuid($requestId)) { throw new DomainException('Explicit consent and a stable UUID are required for this owner DEMO reduction.'); }
        $cycle = DB::table('bot_manual_coin_copy_cycles')->where('child_position_id', $position->id)->first();
        $grant = $cycle ? DB::table('bot_manual_coin_copy_grants')->where('copier_id', $cycle->copier_id)->where('operator_id', $operatorId)->first() : null;
        if (!$grant || !DB::table('bot_manual_coin_position_accounts')->where('position_id', $position->id)->exists()) {
            throw new DomainException('Only an authenticated, independently mapped follower position may use owner exit.');
        }
        return DB::transaction(function () use ($bot, $position, $operatorId, $requestId, $cycle, $grant): BotManualCoinTradeIntent {
            Bot::query()->whereKey($bot->id)->lockForUpdate()->firstOrFail();
            $exit = DB::table('bot_manual_coin_copy_exits')->where('request_id', $requestId)->first();
            if ($exit) {
                if ((int) $exit->operator_id !== $operatorId || (int) $exit->cycle_id !== (int) $cycle->id || !$exit->intent_id) {
                    throw new DomainException('Owner exit request identity was already used for another position.');
                }
                return BotManualCoinTradeIntent::query()->findOrFail($exit->intent_id);
            }
            $this->gate($operatorId, (int) $position->execution_exchange_api_key_id);
            $id = DB::table('bot_manual_coin_copy_exits')->insertGetId(['grant_id' => $grant->id, 'cycle_id' => $cycle->id,
                'operator_id' => $operatorId, 'request_id' => $requestId, 'created_at' => now(), 'updated_at' => now()]);
            $allocation = BotManualCoinTarget::query()->findOrFail($grant->allocation_id);
            $intent = app(BotManualCoinTradeIntentService::class)->stage($bot->fresh(), $allocation, 'close', $requestId, (int) $position->id);
            DB::table('bot_manual_coin_copy_exits')->where('id', $id)->update(['intent_id' => $intent->id, 'updated_at' => now()]);
            return $intent;
        }, 3);
    }

    public function closeOwnedPosition(Bot $bot, BotPosition $position, int $operatorId, string $requestId, bool $consent): array
    {
        $intent = $this->prepareOwnedExit($bot, $position, $operatorId, $requestId, $consent);
        if ($intent->status === 'prepared') { app(BotManualCoinDemoExecutionService::class)->execute($intent, $operatorId, true); }
        return app(BotManualCoinDemoExecutionService::class)->reconcile($intent, $operatorId);
    }

    private function validate(object $delivery, BotCopier $copier, BotManualCoinTradeIntent $source, ?int $childIntentId = null): object
    {
        $this->relationship($copier);
        $grant = DB::table('bot_manual_coin_copy_grants')->where('id', $delivery->grant_id)->where('copier_id', $copier->id)->first();
        $target = $grant ? BotManualCoinTarget::query()->find($grant->allocation_id) : null;
        $account = $target?->exchangeApiKey;
        if (!$grant || !$grant->enabled || !$account || !$target->enabled || (int) $target->bot_id !== (int) $copier->child_bot_id
            || (int) $grant->operator_id !== (int) $copier->copier_user_id || $target->symbol !== $source->symbol
            || (int) $target->exchange_api_key_id !== (int) $copier->childBot->exchange_api_key_id
            || !hash_equals($grant->credential_digest, BotManualCoinDemoExecution::credentialDigest($account))
            || ($account->exchange?->driverKey() !== $source->allocation?->exchangeApiKey?->exchange?->driverKey() && !$grant->cross_exchange_authorized)) {
            throw new DomainException('Original follower allocation/credentials or explicit cross-exchange consent changed.');
        }
        $this->gate((int) $grant->operator_id, (int) $account->id);
        $review = app(BotManualCoinPhase4CopyIsolationReviewService::class)->inspectSettled($source, $childIntentId);
        $route = collect($review['routes'])->firstWhere('copier_id', (int) $copier->id);
        if (!$route || !$route['structurally_matched']) { throw new DomainException('Current parent/follower route validation failed.'); }
        return $grant;
    }

    private function relationship(BotCopier $copier): void
    {
        $child = $copier->childBot; $parent = $copier->parentBot;
        if (!$child || !$parent || !$child->is_child_bot || $parent->is_child_bot || !$copier->isActive() || $copier->stopped_at
            || !$copier->share?->isActive() || (int) $copier->share->parent_bot_id !== (int) $parent->id
            || (int) $child->parent_bot_id !== (int) $parent->id || (int) $child->share_id !== (int) $copier->share_id
            || (int) $child->user_id !== (int) $copier->copier_user_id || !$child->status
            || BotCopier::query()->where('child_bot_id', $child->id)->count() !== 1) {
            throw new DomainException('The active copier/share/child ownership relationship is invalid.');
        }
    }

    private function gate(int $operatorId, int $accountId): void
    {
        $policy = app(BotSettingsService::class)->manualCoinDemoSettings();
        if ($policy['demo_enabled'] !== true || !in_array($operatorId, $policy['operator_ids'], true)
            || !in_array($accountId, $policy['account_ids'], true)) {
            throw new DomainException('Follower requires its own server-side DEMO operator/account allowlists.');
        }
    }

    private function state(int $id, string $status, ?string $failure = null): array
    {
        DB::table('bot_manual_coin_copy_deliveries')->where('id', $id)->update(['status' => $status, 'failure_code' => $failure, 'updated_at' => now()]);
        return ['delivery_id' => $id, 'status' => $status, 'failure_code' => $failure];
    }
}
