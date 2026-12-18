<?php

namespace App\Services\TradingBots;

use App\Models\Bot;
use App\Models\BotManualCoinExecutionAttempt;
use App\Models\BotManualCoinTradeIntent;
use App\Models\Exchange;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * Persist an exclusive, venue-independent order identity BEFORE a possible future send.
 * This is database-only. There are NO adapter calls, order sends, workers,
 * automatic retries, status promotion, or accounting in this service.
 */
final class BotManualCoinDemoAttemptService
{
    public const SUBMISSION_ENABLED = false;

    /** Only explicit USDT-M Futures drivers; Spot and unknown drivers remain refused. */
    private const FUTURES_VENUES = [
        Exchange::DRIVER_BINANCE_FUTURES => 'binance',
        Exchange::DRIVER_BYBIT_FUTURES => 'bybit',
        Exchange::DRIVER_BITGET_FUTURES => 'bitget',
        Exchange::DRIVER_OKX_FUTURES => 'okx',
        Exchange::DRIVER_KUCOIN_FUTURES => 'kucoin',
    ];

    public function __construct(private BotManualCoinExecutionEnvelopeService $envelopes) {}

    /** @return array<string, mixed> */
    public function inspect(BotManualCoinTradeIntent $intent, string $leg = 'single'): array
    {
        $envelope = $this->envelopes->inspect($intent);
        $row = BotManualCoinTradeIntent::query()->findOrFail($intent->id);
        $allocation = $row->allocation;
        $account = $allocation?->exchangeApiKey;
        $exchange = $account?->exchange;
        $blockers = $envelope['blockers'];

        if (!$envelope['pre_submission_checks_passed']) {
            $blockers[] = 'Intent identity/readiness checks did not pass.';
        }
        if (!$account || (int) $account->id !== (int) $row->exchange_api_key_id
            || (int) $account->user_id !== (int) ($row->bot?->user_id ?? 0)) {
            $blockers[] = 'Exchange account identity or ownership is not verified.';
        }
        if (!$account || $account->is_live !== false) {
            $blockers[] = 'LIVE or unknown account modes cannot reserve a DEMO execution attempt.';
        }
        $driver = $exchange?->driverKey();
        $venue = $driver ? (self::FUTURES_VENUES[$driver] ?? null) : null;
        if (!$venue || $exchange->marketType() !== Exchange::MARKET_TYPE_FUTURES) {
            $blockers[] = 'Only explicitly registered DEMO Futures accounts at the five supported venues may reserve attempts.';
        }
        if ($venue && $exchange->vendorKey() !== $venue) {
            $blockers[] = 'Exchange driver and vendor identity disagree; reservation refused.';
        }
        if ($row->action === 'reverse') {
            if ($leg !== 'close') {
                $blockers[] = 'Reversal OPEN remains held until authoritative exchange-flat reconciliation is implemented.';
            }
        } elseif ($leg !== 'single') {
            $blockers[] = 'Non-reversal intents must use the SINGLE leg.';
        }

        $side = match ((string) $row->action) {
            'open_long' => 'buy',
            'open_short' => 'sell',
            'scale_in' => $row->position_type === 'long' ? 'buy' : 'sell',
            'close', 'reverse' => $row->position_type === 'long' ? 'sell' : 'buy',
            default => null,
        };
        if ($side === null) {
            $blockers[] = 'Unsupported action for execution attempt.';
        }
        $clientId = $row->action === 'reverse'
            ? $this->envelopes->reversalClientOrderId($row, 'close')
            : $this->envelopes->clientOrderId($row);

        return [
            'intent_id' => (int) $row->id,
            'bot_id' => (int) $row->bot_id,
            'allocation_id' => (int) $row->manual_coin_target_id,
            'exchange_account_id' => (int) $row->exchange_api_key_id,
            'position_id' => $row->bot_position_id === null ? null : (int) $row->bot_position_id,
            'symbol' => (string) $row->symbol,
            'venue' => $venue,
            'exchange_driver' => $driver,
            'action' => (string) $row->action,
            'position_type' => (string) $row->position_type,
            'leg' => $leg,
            'order_side' => $side,
            'reduce_only' => in_array($row->action, ['close', 'reverse'], true),
            'client_order_id' => $clientId,
            'can_reserve_database_only' => $blockers === [],
            'blockers' => array_values(array_unique($blockers)),
            'exchange_submission_enabled' => self::SUBMISSION_ENABLED,
            'order_submitted' => false,
            'execution_status' => 'NOT_SUBMITTED',
            'notice' => 'Database-only attempt reservation. This is NOT an exchange order, a retry permission, or proof of fill.',
        ];
    }

    /**
     * Idempotent, serialized DB reservation. No exchange methods anywhere in this path.
     * @throws ValidationException
     */
    public function reserve(BotManualCoinTradeIntent $intent, string $leg = 'single'): BotManualCoinExecutionAttempt
    {
        return DB::transaction(function () use ($intent, $leg): BotManualCoinExecutionAttempt {
            $botId = (int) $intent->bot_id;
            Bot::query()->whereKey($botId)->lockForUpdate()->firstOrFail();
            $locked = BotManualCoinTradeIntent::query()->where('bot_id', $botId)
                ->whereKey($intent->id)->lockForUpdate()->firstOrFail();
            $plan = $this->inspect($locked, $leg);
            if (!$plan['can_reserve_database_only']) {
                throw ValidationException::withMessages(['intent' => implode(' ', $plan['blockers'])]);
            }

            $existing = BotManualCoinExecutionAttempt::query()
                ->where('manual_coin_trade_intent_id', $locked->id)
                ->lockForUpdate()->get();
            if ($existing->isNotEmpty()) {
                $row = $existing->firstWhere('leg', $leg);
                // An existing reserved row may be returned only if every immutable
                // field still matches. Any foreign/different leg fails closed.
                if ($existing->count() !== 1 || !$row || !$this->matchesPlan($row, $plan)) {
                    throw ValidationException::withMessages(['intent' => 'The existing attempt is inconsistent; operator review required.']);
                }
                return $row;
            }

            return BotManualCoinExecutionAttempt::query()->create([
                'manual_coin_trade_intent_id' => $locked->id,
                'bot_id' => $plan['bot_id'],
                'manual_coin_target_id' => $plan['allocation_id'],
                'exchange_api_key_id' => $plan['exchange_account_id'],
                'exchange_driver' => $plan['exchange_driver'],
                'bot_position_id' => $plan['position_id'],
                'symbol' => $plan['symbol'],
                'action' => $plan['action'],
                'position_type' => $plan['position_type'],
                'leg' => $leg,
                'order_side' => $plan['order_side'],
                'reduce_only' => $plan['reduce_only'],
                'client_order_id' => $plan['client_order_id'],
                'status' => BotManualCoinExecutionAttempt::STATUS_RESERVED,
            ]);
        }, 3);
    }

    private function matchesPlan(BotManualCoinExecutionAttempt $row, array $p): bool
    {
        foreach ([
            'manual_coin_trade_intent_id' => 'intent_id',
            'bot_id' => 'bot_id',
            'manual_coin_target_id' => 'allocation_id',
            'exchange_api_key_id' => 'exchange_account_id',
            'exchange_driver' => 'exchange_driver',
            'symbol' => 'symbol', 'action' => 'action', 'leg' => 'leg',
            'position_type' => 'position_type', 'order_side' => 'order_side',
            'client_order_id' => 'client_order_id',
        ] as $field => $key) {
            if ((string) $row->{$field} !== (string) $p[$key]) {
                return false;
            }
        }
        return ($row->bot_position_id === null ? null : (int) $row->bot_position_id) === $p['position_id']
            && (bool) $row->reduce_only === $p['reduce_only']
            && $row->status === BotManualCoinExecutionAttempt::STATUS_RESERVED;
    }

    public function submit(BotManualCoinExecutionAttempt $attempt): never
    {
        throw new LogicException('TESTNET/LIVE order submission is not implemented. Reserved attempts must never be dispatched or replayed.');
    }
}
