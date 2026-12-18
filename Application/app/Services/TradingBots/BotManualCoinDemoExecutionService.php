<?php

namespace App\Services\TradingBots;

use App\Models\Bot;
use App\Models\BotExecutionTarget;
use App\Models\BotManualCoinDemoExecution;
use App\Models\BotManualCoinExecutionAttempt;
use App\Models\BotManualCoinTradeIntent;
use App\Models\BotPosition;
use App\Models\ExchangeApiKey;
use App\Services\Exchanges\ExchangeManager;
use App\Services\Exchanges\Support\ManualCoinDecimal as Decimal;
use App\Services\Exchanges\Support\ManualCoinOneShotSignedRequestFactory;
use DomainException;
use Illuminate\Support\Facades\DB;

/** Owner/operator-invoked DEMO execution; no queue or scheduler can initiate an order. */
final class BotManualCoinDemoExecutionService
{
    public function __construct(
        private ExchangeManager $exchanges,
        private BotManualCoinDemoAttemptService $attempts,
        private BotManualCoinDispatchFenceService $fences,
        private BotManualCoinDispatchRecoveryService $recovery,
        private BotManualCoinBinanceQuantityService $quantities,
        private BotManualCoinNativeOrderPayloadCompiler $compiler,
        private ManualCoinOneShotSignedRequestFactory $signer,
        private BotManualCoinRestrictedDemoPost $transport,
        private BotManualCoinVerifiedAccountingService $accounting,
    ) {}

    public function execute(BotManualCoinTradeIntent $intent, int $operatorId, bool $authorizeDemoPost = false): array
    {
        $this->authorize($intent->fresh(), $operatorId, $authorizeDemoPost);
        $keys = ['bot_execution_' . $intent->bot_id];
        if ($intent->bot->enabledExecutionTargets()->count() >= 2) {
            foreach ($intent->bot->enabledExecutionTargets()->where('exchange_api_key_id', $intent->exchange_api_key_id)->pluck('id') as $targetId) {
                $keys[] = 'bot_execution_' . $intent->bot_id . ':target:' . $targetId;
            }
        }
        $held = [];
        try {
            foreach ($keys as $key) {
                $lock = \Illuminate\Support\Facades\Cache::lock($key, 120);
                if (!$lock->get()) { throw new DomainException('Another execution is using this bot/account. No request was submitted.'); }
                $held[] = $lock;
            }
            return $this->executeUnderLock($intent, $operatorId, $authorizeDemoPost);
        } finally {
            foreach (array_reverse($held) as $lock) { $lock->release(); }
        }
    }

    private function executeUnderLock(BotManualCoinTradeIntent $intent, int $operatorId, bool $authorizeDemoPost): array
    {
        $intent = $intent->fresh();
        $account = $this->authorize($intent, $operatorId, $authorizeDemoPost);
        if (DB::transactionLevel() !== 0) { throw new DomainException('DEMO dispatch cannot run inside an outer database transaction.'); }
        if (in_array($intent->action, ['open_long', 'open_short', 'scale_in'], true)
            && ($restriction = app(SymbolStatusService::class)->entryRestriction($account, $intent->symbol))) {
            throw new DomainException($restriction);
        }
        $isProtection = \Illuminate\Support\Facades\Schema::hasTable('bot_manual_coin_protection_orders')
            && DB::table('bot_manual_coin_protection_orders as protection')
                ->join('bot_manual_coin_execution_attempts as attempts', 'attempts.id', '=', 'protection.attempt_id')
                ->where('attempts.manual_coin_trade_intent_id', $intent->id)->exists();
        if (!$isProtection && $intent->position
            && DB::table('bot_manual_coin_protection_configs')->where('position_id', $intent->bot_position_id)->exists()) {
            app(BotManualCoinProtectionService::class)->suspendForMutation($intent->position, $operatorId);
            $intent = $intent->fresh();
        }
        $attempt = $this->attempts->reserve($intent, $intent->action === 'reverse' ? 'close' : 'single');
        $fence = $this->fences->prepare($attempt);
        $credentialDigest = BotManualCoinDemoExecution::credentialDigest($account);
        $client = $this->exchanges->manualCoinDemoForAccount($account);
        $protection = \Illuminate\Support\Facades\Schema::hasTable('bot_manual_coin_protection_orders')
            ? \App\Models\BotManualCoinProtectionOrder::query()->where('attempt_id', $attempt->id)->first() : null;
        $permittedPending = [];
        if ($protection) {
            $config = DB::table('bot_manual_coin_protection_configs')->where('id', $protection->config_id)->first();
            if (!$config || !$config->authorized || (int) $config->operator_id !== $operatorId
                || (int) $config->position_id !== (int) $intent->bot_position_id
                || !hash_equals($config->credential_digest, $credentialDigest)
                || !$client instanceof \App\Services\Exchanges\Contracts\ManualCoinDemoProtectionClient) {
                throw new DomainException('Native protection lacks the original owner authorization or venue capability.');
            }
            $permittedPending = DB::table('bot_manual_coin_protection_orders as protection')
                ->join('bot_manual_coin_execution_attempts as attempts', 'attempts.id', '=', 'protection.attempt_id')
                ->where('protection.position_id', $protection->position_id)->where('protection.status', 'live')
                ->whereNotNull('protection.native_order_id')->pluck('attempts.client_order_id', 'protection.native_order_id')->all();
        }
        $certificate = $client->certify($account, $attempt, $permittedPending);
        $prior = $intent->position;
        $priorQuantity = $prior ? Decimal::value((string) $prior->contracts, false, true) : '0.00000000';
        $priorEntry = $prior ? Decimal::value((string) $prior->price_entry, false, true) : '0.00000000';
        $expectedExposure = $intent->position_type === 'short' ? bcsub('0', $priorQuantity, 8) : $priorQuantity;
        if (bccomp($certificate['signed_quantity'], $expectedExposure, 8) !== 0) {
            throw new DomainException('Exchange exposure does not exactly equal the attributed local position.');
        }
        $sizing = $this->quantities->calculate($attempt->symbol, $attempt->action, $attempt->position_type,
            (string) $intent->margin_amount, (int) $intent->leverage,
            $certificate['reference_price'], $certificate['market'], $prior?->contracts, $certificate['signed_quantity'],
            app(BotManualCoinCopyExecutionService::class)->reductionQuantity($intent, $certificate['market'], $priorQuantity));
        if (!$attempt->reduce_only && (bccomp($certificate['available_usdt'], (string) $intent->margin_amount, 8) < 0
            || bccomp(bcmul(bcadd($priorQuantity, $sizing['quantity'], 8), $certificate['reference_price'], 16), $certificate['max_notional'], 16) > 0)) {
            throw new DomainException('Follower/account-specific balance or leverage notional limit is insufficient.');
        }
        $contractValue = $certificate['contract_value'] ?? '1';
        $contractQuantity = isset($certificate['contract_value'])
            ? app(\App\Services\Exchanges\Support\ManualCoinFuturesMarketRules::class)->exactContractCount(
                $sizing['quantity'], $contractValue, $certificate['contract_step'], false) : null;
        $draft = $this->compiler->compile($attempt->exchange_driver, $attempt->symbol, $attempt->client_order_id,
            $attempt->action === 'reverse' ? 'reverse_close' : $attempt->action, $attempt->position_type, $attempt->order_side, $attempt->reduce_only,
            $sizing['quantity'], $contractQuantity, (int) $intent->leverage);
        if ($protection) {
            $mark = Decimal::value($certificate['reference_mark_price'] ?? null, false, true);
            $tick = Decimal::value($certificate['tick_size'] ?? null, false, true);
            $trigger = Decimal::value((string) $protection->trigger_price, false, true);
            if (bccomp(bcmod($trigger, $tick, 8), '0', 8) !== 0) { throw new DomainException('Protective trigger does not match the venue tick size.'); }
            app(ManualCoinPhase3ExactPricePolicy::class)->compile($attempt->position_type, $priorEntry, $priorQuantity,
                $protection->kind === 'sl' ? $trigger : null, $protection->kind === 'tp' ? $trigger : null, $mark);
            $draft = $client->protectionDraft($attempt, $contractQuantity ?? $sizing['quantity'], $protection->kind, $trigger);
        }
        $signed = $this->signer->sign($draft, $certificate['base_url'], $account->key, $account->secret,
            $account->passphrase, (string) now()->getTimestampMs(), now()->utc()->format('Y-m-d\TH:i:s.v\Z'));
        $execution = null;
        $receipt = $this->transport->dispatchCertified($attempt, $operatorId, $signed,
            function () use ($intent, $operatorId, $attempt, $fence, $credentialDigest, $certificate, $sizing, $signed, $contractValue, $protection, $priorQuantity, $priorEntry, &$execution): void {
                DB::transaction(function () use ($intent, $operatorId, $attempt, $fence, $credentialDigest, $certificate, $sizing, $signed, $contractValue, $protection, $priorQuantity, $priorEntry, &$execution): void {
                    Bot::query()->whereKey($intent->bot_id)->lockForUpdate()->firstOrFail();
                    $lockedAccount = ExchangeApiKey::query()->whereKey($attempt->exchange_api_key_id)->lockForUpdate()->firstOrFail();
                    $current = BotManualCoinTradeIntent::query()->whereKey($intent->id)->lockForUpdate()->firstOrFail();
                    $this->authorize($current, $operatorId, true);
                    if (!$attempt->reduce_only && ($restriction = app(SymbolStatusService::class)->entryRestriction($lockedAccount, $attempt->symbol))) {
                        throw new DomainException($restriction);
                    }
                    $this->assertExclusiveAccount($lockedAccount, (int) $current->bot_id);
                    if ($protection) {
                        $grant = DB::table('bot_manual_coin_protection_configs')->where('id', $protection->config_id)->lockForUpdate()->first();
                        if (!$grant || !$grant->authorized || (int) $grant->operator_id !== $operatorId
                            || (int) $grant->position_id !== (int) $current->bot_position_id
                            || !hash_equals($grant->credential_digest, $credentialDigest)) {
                            throw new DomainException('The position-protection authorization was revoked before dispatch.');
                        }
                    }
                    if (!hash_equals($credentialDigest, BotManualCoinDemoExecution::credentialDigest($lockedAccount))
                        || now()->getTimestampMs() - $certificate['certified_at_ms'] > 5000
                        || $certificate['certified_at_ms'] > now()->getTimestampMs()
                        || BotManualCoinDemoExecution::query()->where('attempt_id', $attempt->id)->exists()) {
                        throw new DomainException('Certification expired, credentials changed or execution already claimed. No POST allowed.');
                    }
                    if ($current->position && (bccomp((string) $current->position->contracts, $priorQuantity, 8) !== 0
                        || bccomp((string) $current->position->price_entry, $priorEntry, 8) !== 0)) {
                        throw new DomainException('Position changed during certification.');
                    }
                    $committed = $this->recovery->markSendMayHaveOccurred($attempt);
                    if (!hash_equals($fence->identity_digest, $committed->identity_digest)) {
                        throw new DomainException('Dispatch identity changed.');
                    }
                    $execution = BotManualCoinDemoExecution::query()->create([
                        'attempt_id' => $attempt->id, 'operator_id' => $operatorId,
                        'position_id' => $current->bot_position_id, 'status' => 'send_uncertain',
                        'requested_quantity' => $sizing['quantity'], 'prior_quantity' => $priorQuantity,
                        'contract_value' => $contractValue,
                        'prior_entry' => $priorEntry, 'credential_digest' => $credentialDigest,
                        'fence_digest' => $committed->identity_digest, 'submitted_at' => now(),
                        'signed_request_digest' => hash('sha256', json_encode($signed, JSON_THROW_ON_ERROR)),
                        'certified_at_ms' => $certificate['certified_at_ms'],
                    ]);
                    $current->update(['status' => BotManualCoinTradeIntent::STATUS_UNKNOWN]);
                }, 3);
            });
        // Acknowledgement is only a receipt. Never book or release the intent here.
        return ['execution_id' => (int) $execution->id, 'status' => 'send_uncertain',
            'acknowledged' => ($receipt['acknowledged'] ?? false) === true,
            'order_submitted' => true, 'position_accounted' => false, 'retry_allowed' => false];
    }

    public function reconcile(BotManualCoinTradeIntent $intent, int $operatorId): array
    {
        $intent = $intent->fresh();
        // Recovery is allowed with the submission gate off, an expired subscription,
        // or a disabled allocation. None of those can safely erase an actual fill.
        abort_unless((int) $intent->bot?->user_id === $operatorId, 404);
        $attempt = $intent->executionAttempts()->where('leg', $intent->action === 'reverse' ? 'close' : 'single')->first();
        if (!$attempt) {
            throw new DomainException('No reserved execution attempt exists for this intent. Reconciliation is unavailable; do not submit a replacement order.');
        }
        $execution = BotManualCoinDemoExecution::query()->where('attempt_id', $attempt->id)->first();
        if (!$execution) {
            // A database-only reservation is NOT an exchange execution. Preserve it as-is.
            if ($attempt->status === BotManualCoinExecutionAttempt::STATUS_RESERVED
                && $attempt->dispatchFence?->status === \App\Models\BotManualCoinDispatchFence::STATUS_PREPARED
                && !$attempt->orderObservations()->exists()) {
                throw new DomainException('No submitted DEMO execution exists for this prepared, no-send attempt. Reconciliation is unavailable; do not submit a replacement order.');
            }
            // For any other state, avoid claiming an exchange order was not submitted.
            throw new DomainException('DEMO execution record missing or dispatch state uncertain. Reconciliation requires operator review; do not retry or submit a replacement order.');
        }
        $account = ExchangeApiKey::query()->findOrFail($attempt->exchange_api_key_id);
        if ($account->is_live !== false || (int) $account->user_id !== $operatorId
            || $account->exchange?->driverKey() !== $attempt->exchange_driver
            || !hash_equals($execution->credential_digest, BotManualCoinDemoExecution::credentialDigest($account))) {
            throw new DomainException('Recovery requires the original DEMO account and credential identity.');
        }
        return $this->accounting->reconcile($execution);
    }

    public function openReversal(BotManualCoinTradeIntent $intent, int $operatorId, bool $authorizeDemoPost): array
    {
        $intent = $intent->fresh();
        $this->authorize($intent, $operatorId, $authorizeDemoPost);
        if ($intent->action !== 'reverse' || DB::transactionLevel() !== 0) {
            throw new DomainException('A persisted Futures reversal and a committed transaction boundary are required.');
        }
        $openLeg = $intent->reversalLegs()->where('leg', 'open')->firstOrFail();
        if ($openLeg->continuation_intent_id) {
            // Recovery observes the original opposite OPEN. Never send it again.
            $continuation = BotManualCoinTradeIntent::query()->findOrFail($openLeg->continuation_intent_id);
            return $continuation->status === 'prepared'
                ? $this->execute($continuation, $operatorId, $authorizeDemoPost)
                : $this->reconcile($continuation, $operatorId);
        }
        $close = $this->reconcile($intent, $operatorId);
        $attempt = $intent->executionAttempts()->where('leg', 'close')->firstOrFail();
        $execution = BotManualCoinDemoExecution::query()->where('attempt_id', $attempt->id)->firstOrFail();
        $position = $intent->position?->fresh();
        if ($close['status'] !== 'settled' || !$close['funding_verified'] || !$position
            || $position->close_status !== BotPosition::CLOSE_STATUS_SYNCED || $position->price_exit === null
            || bccomp((string) $execution->accounted_quantity, (string) $execution->prior_quantity, 8) !== 0
            || bccomp((string) $position->contracts, '0', 8) !== 0) {
            throw new DomainException('Opposite OPEN is held: original CLOSE, accounting, funding and independent flat exposure must all be verified.');
        }
        $continuation = DB::transaction(function () use ($intent, $operatorId) {
            Bot::query()->whereKey($intent->bot_id)->lockForUpdate()->firstOrFail();
            $leg = $intent->reversalLegs()->where('leg', 'open')->lockForUpdate()->firstOrFail();
            if ($leg->continuation_intent_id) { return BotManualCoinTradeIntent::query()->findOrFail($leg->continuation_intent_id); }
            $opposite = $intent->position_type === 'long' ? 'open_short' : 'open_long';
            $continuation = app(BotManualCoinTradeIntentService::class)->stage($intent->bot->fresh(),
                $intent->allocation->fresh(), $opposite, (string) \Illuminate\Support\Str::uuid());
            $intent->reversalLegs()->where('leg', 'close')->update(['status' => 'closed_verified']);
            $leg->continuation_intent_id = $continuation->id;
            $leg->status = 'released_to_continuation';
            $leg->save();
            return $continuation;
        }, 3);
        // The opposite order gets its own durable identity and fresh independent
        // account/market/flat certification through exactly the same pipeline.
        return $this->execute($continuation, $operatorId, $authorizeDemoPost);
    }

    private function authorize(BotManualCoinTradeIntent $intent, int $operatorId, bool $consent): ExchangeApiKey
    {
        abort_unless((int) $intent->bot?->user_id === $operatorId, 404);
        $account = $intent->allocation?->exchangeApiKey;
        $policy = app(BotSettingsService::class)->manualCoinDemoSettings();
        if ($intent->bot->is_child_bot) { app(BotManualCoinCopyExecutionService::class)->assertChildIntent($intent); }
        if (!extension_loaded('bcmath') || !$consent || $policy['demo_enabled'] !== true
            || !in_array($operatorId, $policy['operator_ids'], true)
            || !$account || !in_array((int) $account->id, $policy['account_ids'], true)
            || $account->is_live !== false || $intent->bot->is_live
            || (int) $account->user_id !== $operatorId
            || !in_array($account->exchange?->driverKey(), ['binance_futures', 'bybit_futures', 'bitget_futures', 'okx_futures'], true)
            || $intent->bot->margin_mode !== 'isolated' || $intent->bot->bot_type !== 'oneway'
            || !$intent->bot->user?->subscription?->isActive()) {
            throw new DomainException('DEMO execution needs the server feature gate, an allow-listed owner/operator and DEMO account, active subscription, isolated one-way mode, and explicit authorization. LIVE is disabled.');
        }
        return $account;
    }

    private function assertExclusiveAccount(ExchangeApiKey $account, int $botId): void
    {
        if (Bot::query()->where('exchange_api_key_id', $account->id)->where('id', '!=', $botId)->exists()
            || BotExecutionTarget::query()->where('exchange_api_key_id', $account->id)->where('bot_id', '!=', $botId)->exists()
            || BotPosition::query()->where('execution_exchange_api_key_id', $account->id)->where('bot_id', '!=', $botId)->whereNull('price_exit')->exists()) {
            throw new DomainException('Manual DEMO execution requires an account dedicated to this bot; shared net exposure cannot be attributed safely.');
        }
    }

}
