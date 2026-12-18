<?php

namespace App\Services\TradingBots;

use App\Models\Bot;
use App\Models\BotHistory;
use App\Models\BotOrderExecution;
use App\Models\BotPosition;
use App\Models\BotScaleInExecution;
use App\Models\BotExecutionTarget;
use App\Models\User;
use App\Services\Exchanges\ExchangeManager;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Database configuration only. Does not submit orders, adjust exchange leverage,
 * alter execution-target membership, or modify position accounting.
 */
class BotExecutionTargetAllocationEditService
{
    public function __construct(
        private BotExecutionTargetService $targetConfigurations,
        private ExchangeManager $exchangeManager,
    ) {}

    /**
     * @return array{targets:Collection, configurations:array<int,array>, changes:array<int,array>}|null
     */
    public function prepare(User $user, Bot $bot, array $data): ?array
    {
        if (!array_key_exists('execution_target_configs', $data)) {
            return null; // Existing API callers that omit the target matrix retain legacy behavior.
        }

        $targets = $bot->executionTargets()->with('exchangeApiKey.exchange')->orderBy('id')->get();
        if ($targets->isEmpty()) {
            throw ValidationException::withMessages([
                'execution_target_configs' => 'This bot has no saved execution targets. Refresh the bot before editing allocations.',
            ]);
        }

        $accounts = $targets->map(fn (BotExecutionTarget $target) => $target->exchangeApiKey);
        if ($accounts->contains(null) || $accounts->contains(fn ($account) => (int) $account->user_id !== (int) $user->id)) {
            throw ValidationException::withMessages([
                'execution_target_configs' => 'One or more saved execution accounts are no longer owned by this user.',
            ]);
        }

        $storedIds = $targets->pluck('exchange_api_key_id')->map(fn ($id) => (int) $id)->sort()->values()->all();
        $submittedIds = array_map('intval', array_keys((array) $data['execution_target_configs']));
        sort($submittedIds);
        if ($storedIds !== $submittedIds || count($submittedIds) !== count(array_unique($submittedIds))) {
            throw ValidationException::withMessages([
                'execution_target_configs' => 'Allocation edits must include exactly the existing execution accounts. Adding or removing accounts is not allowed.',
            ]);
        }

        $configurations = $this->targetConfigurations->resolveInvestmentConfigurations($accounts, $data);
        $changes = [];
        foreach ($targets as $target) {
            $id = (int) $target->exchange_api_key_id;
            $desired = $configurations[$id];
            if ($this->changed($target, $desired)) {
                $changes[$id] = $desired;
            }
        }

        return compact('targets', 'configurations', 'changes');
    }

    public function assertLocalStateSafe(Bot $bot, Collection $targets): void
    {
        if ((bool) $bot->status) {
            $this->reject('Pause the bot and verify all exchange positions are flat before modifying exchange investments.');
        }
        if ($bot->isAwaitingFlat() || $bot->activePosition()->exists()) {
            $this->reject('Bot position synchronization or an open position prevents changing allocations.');
        }
        foreach ($targets as $target) {
            if ($target->position_sync_state !== Bot::POSITION_SYNC_READY || $target->activePosition()->exists()) {
                $this->reject('Every execution target must be synchronized and flat before allocations can change.');
            }
        }
        // Also check positions without a target identifier (legacy records).
        // Inspect *all* positions, including legacy positions without a target ID.
        // Either a missing exit fill or a pending/failed close sync blocks edits.
        // A close_source alone is not proof that the position was settled.
        if (BotPosition::query()->where('bot_id', $bot->id)
            ->where(function ($query) {
                $query->whereNull('price_exit')
                    ->orWhereIn('close_status', [
                        BotPosition::CLOSE_STATUS_PENDING_SYNC,
                        BotPosition::CLOSE_STATUS_SYNC_FAILED,
                    ]);
            })->exists()) {
            $this->reject('An open or unresolved position prevents allocation edits.');
        }
        if (BotOrderExecution::query()->where('bot_id', $bot->id)->whereIn('status', [
            BotOrderExecution::STATUS_PREPARED,
            BotOrderExecution::STATUS_SUBMITTED,
            BotOrderExecution::STATUS_EXCHANGE_FULFILLED,
            BotOrderExecution::STATUS_UNKNOWN,
            BotOrderExecution::STATUS_FAILED,
        ])->exists()) {
            $this->reject('Unresolved close execution records prevent allocation edits.');
        }
        if (BotScaleInExecution::query()->where('bot_id', $bot->id)->whereIn('status', [
            BotScaleInExecution::STATUS_PREPARED,
            BotScaleInExecution::STATUS_SUBMITTED,
            BotScaleInExecution::STATUS_UNKNOWN,
            BotScaleInExecution::STATUS_FAILED,
        ])->exists()) {
            $this->reject('Unresolved Scale-In records prevent allocation edits.');
        }
    }

    /**
     * Require unchanged bot configuration after the remote GET and after taking
     * the bot row lock. This rejects edits based on an outdated UI snapshot.
     * A row lock alone cannot detect a write completed while the GET was running.
     */
    public function assertBotSnapshotUnchanged(Bot $submittedSnapshot, Bot $lockedBot): void
    {
        foreach ([
            'user_id', 'exchange_api_key_id', 'symbol', 'status', 'bot_opened',
            'position_sync_state', 'name', 'description', 'bot_type', 'margin_mode',
            'investment_type', 'compounding_percentage', 'order_size', 'leverage',
            'updated_at',
        ] as $field) {
            if ((string) $submittedSnapshot->getRawOriginal($field)
                !== (string) $lockedBot->getRawOriginal($field)) {
                $this->reject('Bot configuration changed while exchange positions were being checked. Reload before saving.');
            }
        }
    }

    /**
     * Read-only *complete returned-row* verification for each configured symbol.
     * The normalized position() sample is never accepted on its own, including
     * a sample that reports zero. Do not change trading/order submission methods.
     * An incomplete or uncertain provider response must always reject the edit.
     */
    public function assertExchangesFlat(Bot $bot, Collection $targets): void
    {
        foreach ($targets as $target) {
            $account = $target->exchangeApiKey;
            if (!$account || !$account->exchange) {
                $this->reject('Exchange-account configuration is unavailable.');
            }
            $driver = $account->exchange->driverKey();
            if (!in_array($driver, ['binance_futures', 'bybit_futures', 'bitget_futures', 'okx_futures'], true)) {
                $this->reject('Complete exchange position verification is not supported for this account. No allocation changes were saved.');
            }

            try {
                $result = $this->exchangeManager->forAccount($account)->position($account, $bot->symbol);
                if (!is_array($result) || ($result['ok'] ?? null) !== true) {
                    $this->reject('Could not verify exchange positions as flat. No changes were saved.');
                }
                $raw = $result['raw'] ?? null;
                if (!is_array($raw) || ($raw['ok'] ?? null) !== true) {
                    $this->reject('Complete exchange position evidence is unavailable. No changes were saved.');
                }

                if ($driver === 'binance_futures') {
                    $rows = $raw['data'] ?? null;
                    $this->assertPositionRowsList($rows);
                    foreach ($rows as $row) {
                        if (!is_array($row)
                            || strtoupper((string) ($row['symbol'] ?? '')) !== strtoupper($bot->symbol)
                            || !in_array(strtoupper((string) ($row['positionSide'] ?? '')), ['BOTH', 'LONG', 'SHORT'], true)) {
                            $this->reject('Binance position-side evidence is incomplete or inconsistent.');
                        }
                        $this->assertZeroPositionAmount($row['positionAmt'] ?? null);
                    }
                } elseif ($driver === 'bybit_futures') {
                    // Bybit /v5/position/list can contain BOTH hedge legs (positionIdx
                    // 1 and 2). The adapter normalizes only its first matching row,
                    // so we MUST inspect the complete raw symbol-scoped response.
                    if ((int) data_get($raw, 'data.retCode', -1) !== 0
                        || strtolower((string) data_get($raw, 'data.result.category', '')) !== 'linear') {
                        $this->reject('Bybit position inventory response is incomplete or invalid.');
                    }
                    $cursor = data_get($raw, 'data.result.nextPageCursor');
                    if (!is_string($cursor) || $cursor !== '') {
                        $this->reject('Bybit position inventory is incomplete or paginated.');
                    }
                    $rows = data_get($raw, 'data.result.list');
                    $this->assertPositionRowsList($rows);
                    foreach ($rows as $row) {
                        if (!is_array($row)
                            || !is_string($row['symbol'] ?? null)
                            || strtoupper($row['symbol']) !== strtoupper($bot->symbol)
                            || !in_array((string) ($row['positionIdx'] ?? ''), ['0', '1', '2'], true)) {
                            $this->reject('Bybit position inventory contains an unexpected symbol or position index.');
                        }
                        $this->assertZeroPositionAmount($row['size'] ?? null);
                    }
                } elseif ($driver === 'bitget_futures') {
                    // The adapter queries all-position, not the first matching
                    // long/short row. Every matching holdSide must be flat.
                    $rows = data_get($raw, 'data.data');
                    $this->assertPositionRowsList($rows);
                    foreach ($rows as $row) {
                        if (!is_array($row) || !is_string($row['symbol'] ?? null)) {
                            $this->reject('Bitget position inventory contains malformed rows.');
                        }
                        if (strtoupper($row['symbol']) !== strtoupper($bot->symbol)) {
                            continue;
                        }
                        if (!in_array(strtolower((string) ($row['holdSide'] ?? '')), ['long', 'short', 'net'], true)) {
                            $this->reject('Bitget position side is unknown.');
                        }
                        $this->assertZeroPositionAmount($row['total'] ?? null);
                    }
                } else {
                    // OKX position() requests the SWAP instrument's full set;
                    // the first normalized row is not sufficient in hedge mode.
                    if (!preg_match('/^[A-Z0-9]+USDT$/', strtoupper($bot->symbol))) {
                        $this->reject('OKX instrument mapping could not be verified.');
                    }
                    $instrument = substr(strtoupper($bot->symbol), 0, -4) . '-USDT-SWAP';
                    $rows = data_get($raw, 'data.data');
                    $this->assertPositionRowsList($rows);
                    foreach ($rows as $row) {
                        if (!is_array($row) || !is_string($row['instId'] ?? null)) {
                            $this->reject('OKX position inventory contains malformed rows.');
                        }
                        if (strtoupper($row['instId']) !== $instrument) {
                            // The instrument-scoped GET should never return a
                            // different instrument: treat that as incomplete data.
                            $this->reject('OKX returned an unexpected instrument.');
                        }
                        if (!in_array(strtolower((string) ($row['posSide'] ?? '')), ['net', 'long', 'short'], true)) {
                            $this->reject('OKX position side is unknown.');
                        }
                        $this->assertZeroPositionAmount($row['pos'] ?? null);
                    }
                }
            } catch (ValidationException $exception) {
                throw $exception;
            } catch (\Throwable $exception) {
                $this->reject('Exchange position verification failed. No changes were saved.');
            }
        }
    }

    private function assertPositionRowsList(mixed $rows): void
    {
        if (!is_array($rows) || !array_is_list($rows)) {
            $this->reject('Complete position inventory was not returned as a list.');
        }
    }

    private function assertZeroPositionAmount(mixed $amount): void
    {
        if (!is_numeric($amount) || !is_finite((float) $amount)) {
            $this->reject('Exchange position quantity is missing or invalid.');
        }
        // Do not treat very small numeric strings as zero after float underflow.
        // A true zero may include decimal zeroes and an optional exponent.
        if (!preg_match('/^[+-]?0+(?:\.0+)?(?:[eE][+-]?\d+)?$/D', trim((string) $amount))) {
            $this->reject('An exchange-side position is open. No allocation changes were saved.');
        }
    }

    /** Must be called inside the bot configuration DB transaction after re-locking rows. */
    public function persist(Bot $bot, Collection $targets, array $changes): void
    {
        foreach ($targets as $target) {
            $accountId = (int) $target->exchange_api_key_id;
            if (!array_key_exists($accountId, $changes)) {
                continue;
            }
            $desired = $changes[$accountId];
            $target->update([
                'investment_type' => $desired['investment_type'],
                'compounding_percentage' => $desired['compounding_percentage'],
                'order_size' => $desired['order_size'],
                'leverage' => $desired['leverage'],
            ]);
            BotHistory::query()->create([
                'bot_id' => $bot->id,
                'bot_position_id' => null,
                'bot_webhook_event_id' => null,
                'type' => 'status',
                'name' => 'bot_execution_target_configuration_changed',
                'description' => "Investment settings changed for execution target {$target->id}.",
                'pnl' => 0,
            ]);
        }
    }

    private function changed(BotExecutionTarget $target, array $config): bool
    {
        return (string) $target->investment_type !== (string) $config['investment_type']
            || (int) $target->leverage !== (int) $config['leverage']
            || abs((float) $target->compounding_percentage - (float) $config['compounding_percentage']) > 0.000001
            || abs((float) $target->order_size - (float) $config['order_size']) > 0.00000001;
    }

    private function reject(string $message): never
    {
        throw ValidationException::withMessages(['execution_target_configs' => $message]);
    }
}
