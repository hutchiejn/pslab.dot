<?php

namespace App\Services\TradingBots;

use App\Models\Bot;
use App\Models\BotManualCoinDemoExecution;
use App\Models\BotManualCoinExecutionAttempt;
use App\Models\BotManualCoinProtectionOrder;
use App\Models\BotManualCoinTradeIntent;
use App\Models\BotPosition;
use App\Models\ExchangeApiKey;
use App\Services\Exchanges\Contracts\ManualCoinDemoProtectionClient;
use App\Services\Exchanges\ExchangeManager;
use App\Services\Exchanges\Support\ManualCoinDecimal as Decimal;
use App\Services\Exchanges\Support\ManualCoinOneShotSignedRequestFactory;
use DomainException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Native, reduce-only protection for one authenticated position cycle. Never uses legacy bot-level SL/TP. */
final class BotManualCoinProtectionService
{
    public function __construct(
        private ExchangeManager $exchanges,
        private BotManualCoinTradeIntentService $intents,
        private BotManualCoinDemoAttemptService $attempts,
        private BotManualCoinDemoExecutionService $executor,
        private BotManualCoinVerifiedAccountingService $accounting,
        private ManualCoinOneShotSignedRequestFactory $signer,
        private BotManualCoinRestrictedDemoPost $transport,
    ) {}

    public function configure(BotPosition $position, int $operatorId, ?string $stopLoss, ?string $takeProfit, bool $authorizeLifecycle = false): array
    {
        $position = $position->fresh();
        $account = $this->authorizedAccount($position, $operatorId);
        if (!$authorizeLifecycle || $position->price_exit !== null) { throw new DomainException('Explicit authorization for this open position protection lifecycle is required.'); }
        $this->scope($position);
        $stopLoss = $stopLoss === null ? null : Decimal::value($stopLoss, false, true);
        $takeProfit = $takeProfit === null ? null : Decimal::value($takeProfit, false, true);
        app(ManualCoinPhase3ExactPricePolicy::class)->compile($position->type, (string) $position->price_entry,
            (string) $position->contracts, $stopLoss, $takeProfit, (string) $position->price_entry);
        DB::transaction(function () use ($position, $operatorId, $account, $stopLoss, $takeProfit): void {
            Bot::query()->whereKey($position->bot_id)->lockForUpdate()->firstOrFail();
            BotPosition::query()->whereKey($position->id)->lockForUpdate()->firstOrFail();
            DB::table('bot_manual_coin_protection_configs')->updateOrInsert(['position_id' => $position->id], [
                'operator_id' => $operatorId, 'credential_digest' => BotManualCoinDemoExecution::credentialDigest($account),
                'stop_loss_price' => $stopLoss, 'take_profit_price' => $takeProfit, 'authorized' => true,
                'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }, 3);
        return $this->sync((int) $position->id, $operatorId);
    }

    public function disable(BotPosition $position, int $operatorId, bool $authorizeCancellation = false): array
    {
        $this->authorizedAccount($position->fresh(), $operatorId);
        if (!$authorizeCancellation) { throw new DomainException('Explicit authorization is required to cancel native DEMO protection.'); }
        DB::table('bot_manual_coin_protection_configs')->where('position_id', $position->id)->update([
            'authorized' => false, 'status' => 'cancellation_pending', 'updated_at' => now(),
        ]);
        return $this->sync((int) $position->id, $operatorId);
    }

    /** Called before a manual mutation: confirmed cancellation is required before its market POST. */
    public function suspendForMutation(BotPosition $position, int $operatorId): void
    {
        if (!DB::table('bot_manual_coin_protection_configs')->where('position_id', $position->id)->exists()) { return; }
        $this->authorizedAccount($position->fresh(), $operatorId);
        $lock = Cache::lock('manual_coin_protection_' . $position->id, 120);
        if (!$lock->get()) { throw new DomainException('Protection is already being reconciled for this position.'); }
        try {
            DB::table('bot_manual_coin_protection_configs')->where('position_id', $position->id)->update(['status' => 'suspended', 'updated_at' => now()]);
            $this->reconcileActive((int) $position->id);
            if (!$this->cancelAll((int) $position->id, $operatorId)) {
                throw new DomainException('Protection cancellation remains uncertain. The market order is blocked; no cancellation or order may be blindly retried.');
            }
        } finally { $lock->release(); }
    }

    public function sync(int $positionId, int $operatorId): array
    {
        $position = BotPosition::query()->findOrFail($positionId);
        abort_unless((int) $position->bot?->user_id === $operatorId, 404);
        $config = DB::table('bot_manual_coin_protection_configs')->where('position_id', $positionId)->first();
        if (!$config || (int) $config->operator_id !== $operatorId) { throw new DomainException('No owner-authorized protection configuration exists for this position.'); }
        $lock = Cache::lock('manual_coin_protection_' . $positionId, 120);
        if (!$lock->get()) { throw new DomainException('This position protection lifecycle is already running.'); }
        try {
            $this->reconcileActive($positionId);
            $position = $position->fresh();
            $config = DB::table('bot_manual_coin_protection_configs')->where('id', $config->id)->first();
            $active = $this->activeOrders($positionId)->get();
            $replace = !$config->authorized || $position->price_exit !== null;
            foreach ($active as $order) {
                $execution = BotManualCoinDemoExecution::query()->where('attempt_id', $order->attempt_id)->first();
                $desired = $order->kind === 'sl' ? $config->stop_loss_price : $config->take_profit_price;
                if ($desired === null || $order->status === 'partially_filled' || $order->cancel_claimed_at !== null
                    || bccomp((string) $order->trigger_price, (string) $desired, 8) !== 0
                    || ($execution && bccomp((string) $execution->requested_quantity, (string) $position->contracts, 8) !== 0)) {
                    $replace = true;
                }
            }
            if ($replace && !$this->cancelAll($positionId, $operatorId)) { return $this->status($positionId, 'cancellation_pending'); }
            $position = $position->fresh();
            if ($position->price_exit !== null || !$config->authorized) {
                DB::table('bot_manual_coin_protection_configs')->where('id', $config->id)->update([
                    'authorized' => false, 'status' => $position->price_exit !== null ? 'closed' : 'disabled', 'updated_at' => now(),
                ]);
                return $this->status($positionId);
            }
            $this->authorizedAccount($position, $operatorId);
            if (BotManualCoinTradeIntent::query()->where('bot_id', $position->bot_id)
                ->whereIn('status', BotManualCoinTradeIntent::UNRESOLVED_STATUSES)->exists()) {
                return $this->status($positionId, 'degraded_pending_execution');
            }
            foreach (['sl' => $config->stop_loss_price, 'tp' => $config->take_profit_price] as $kind => $price) {
                if ($price === null) { continue; }
                $order = $this->activeOrders($positionId)->where('kind', $kind)->first();
                if (!$order) { $order = $this->stage($position->fresh(), $config, $kind, (string) $price); }
                $execution = BotManualCoinDemoExecution::query()->where('attempt_id', $order->attempt_id)->first();
                if (!$execution) {
                    $intent = BotManualCoinExecutionAttempt::query()->findOrFail($order->attempt_id)->intent;
                    $this->executor->execute($intent, $operatorId, true);
                }
                $this->reconcileActive($positionId);
                $position = $position->fresh();
                if ($position->price_exit !== null) {
                    if (!$this->cancelAll($positionId, $operatorId)) { return $this->status($positionId, 'cancellation_pending'); }
                    DB::table('bot_manual_coin_protection_configs')->where('id', $config->id)->update(['authorized' => false, 'status' => 'closed', 'updated_at' => now()]);
                    return $this->status($positionId);
                }
                if ($this->activeOrders($positionId)->where('status', '!=', 'live')->exists()) {
                    return $this->status($positionId, 'degraded_pending_execution');
                }
            }
            return $this->status($positionId, 'armed');
        } finally { $lock->release(); }
    }

    private function stage(BotPosition $position, object $config, string $kind, string $price): BotManualCoinProtectionOrder
    {
        return DB::transaction(function () use ($position, $config, $kind, $price) {
            Bot::query()->whereKey($position->bot_id)->lockForUpdate()->firstOrFail();
            $position = BotPosition::query()->whereKey($position->id)->lockForUpdate()->firstOrFail();
            $this->scope($position);
            if ($position->price_exit !== null) { throw new DomainException('Protection cannot be staged for a closed position cycle.'); }
            $intent = $position->bot->is_child_bot
                ? app(BotManualCoinCopyExecutionService::class)->prepareOwnedExit($position->bot, $position, (int) $config->operator_id, (string) Str::uuid(), true)
                : $this->intents->stage($position->bot, $position->manualCoinTarget, 'close', (string) Str::uuid(), (int) $position->id);
            $attempt = $this->attempts->reserve($intent);
            $generation = (int) BotManualCoinProtectionOrder::query()->where('position_id', $position->id)->where('kind', $kind)->max('generation') + 1;
            return BotManualCoinProtectionOrder::query()->create(['config_id' => $config->id, 'position_id' => $position->id,
                'attempt_id' => $attempt->id, 'kind' => $kind, 'trigger_price' => $price, 'generation' => $generation, 'status' => 'prepared']);
        }, 3);
    }

    private function reconcileActive(int $positionId): void
    {
        $first = BotManualCoinDemoExecution::query()->whereIn('attempt_id', $this->activeOrders($positionId)->select('attempt_id'))->orderBy('id')->first();
        if ($first) { $this->accounting->reconcile($first); }
    }

    private function cancelAll(int $positionId, int $operatorId): bool
    {
        foreach ($this->activeOrders($positionId)->orderBy('id')->get() as $order) {
            $attempt = BotManualCoinExecutionAttempt::query()->findOrFail($order->attempt_id);
            $execution = BotManualCoinDemoExecution::query()->where('attempt_id', $attempt->id)->first();
            if (!$execution) {
                $this->intents->cancel($attempt->intent->bot, $attempt->intent);
                $order->update(['status' => 'canceled']);
                continue;
            }
            $account = ExchangeApiKey::query()->findOrFail($attempt->exchange_api_key_id);
            $client = $this->exchanges->manualCoinDemoForAccount($account);
            if (!$client instanceof ManualCoinDemoProtectionClient || $order->native_order_id === null) {
                throw new DomainException('Protective cancellation requires an authenticated native order identity.');
            }
            if ($order->cancel_claimed_at === null) {
                $draft = $client->cancellationDraft($attempt, $order->native_order_id);
                $signed = $this->signer->sign($draft, $client->baseUrl(),
                    $account->key, $account->secret, $account->passphrase, (string) now()->getTimestampMs(), now()->utc()->format('Y-m-d\TH:i:s.v\Z'));
                $this->transport->cancelProtection($order, $operatorId, $signed);
            }
            $this->reconcileActive($positionId);
        }
        return !$this->activeOrders($positionId)->exists();
    }

    private function authorizedAccount(BotPosition $position, int $operatorId): ExchangeApiKey
    {
        abort_unless((int) $position->bot?->user_id === $operatorId, 404);
        $account = $position->executionExchangeAccount;
        $policy = app(BotSettingsService::class)->manualCoinDemoSettings();
        if (!$account || $account->is_live !== false || (int) $account->user_id !== $operatorId
            || $policy['demo_enabled'] !== true
            || !in_array($operatorId, $policy['operator_ids'], true)
            || !in_array((int) $account->id, $policy['account_ids'], true)
            || !$this->exchanges->manualCoinDemoForAccount($account) instanceof ManualCoinDemoProtectionClient) {
            throw new DomainException('Owner/operator DEMO authorization and native position-protection capability are required.');
        }
        return $account;
    }

    private function scope(BotPosition $position): void
    {
        if (!$position->manualCoinTarget || !DB::table('bot_manual_coin_position_accounts')->where('position_id', $position->id)->exists()
            || !empty($position->sl_tp_config)) { throw new DomainException('Only authenticated, manually scoped positions without legacy SL/TP can be protected.'); }
        app(BotManualCoinPositionScopeService::class)->assertPositionBelongsTo($position->manualCoinTarget, $position);
    }

    private function activeOrders(int $positionId): \Illuminate\Database\Eloquent\Builder
    {
        return BotManualCoinProtectionOrder::query()->where('position_id', $positionId)->whereNotIn('status', ['canceled', 'filled']);
    }

    private function status(int $positionId, ?string $state = null): array
    {
        if ($state !== null) { DB::table('bot_manual_coin_protection_configs')->where('position_id', $positionId)->update(['status' => $state, 'updated_at' => now()]); }
        $config = DB::table('bot_manual_coin_protection_configs')->where('position_id', $positionId)->first();
        return ['position_id' => $positionId, 'status' => $config->status, 'authorized' => (bool) $config->authorized,
            'stop_loss_price' => $config->stop_loss_price, 'take_profit_price' => $config->take_profit_price,
            'orders' => BotManualCoinProtectionOrder::query()->where('position_id', $positionId)->latest('id')->limit(8)
                ->get(['id', 'kind', 'generation', 'trigger_price', 'status'])->toArray()];
    }
}
