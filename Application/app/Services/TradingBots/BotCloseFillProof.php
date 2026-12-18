<?php

namespace App\Services\TradingBots;

use App\Models\BotOrderExecution;
use App\Models\BotPosition;

/** Strict identity and accounting proof for recovering an already-submitted CLOSE. */
final class BotCloseFillProof
{
    public static function verify(BotOrderExecution $execution, array $response): ?array
    {
        if (($response['ok'] ?? false) !== true || ($response['status'] ?? null) !== 'success'
            || !is_array($response['data'] ?? null)) {
            return null;
        }

        $data = $response['data'];
        $expectedClient = trim((string) $execution->client_order_id);
        $expectedExchange = trim((string) $execution->exchange_order_id);
        $client = $data['client_order_id'] ?? null;
        $exchange = $data['exchange_order_id'] ?? null;
        $qty = $data['executed_qty'] ?? null;
        $price = $data['price_exit'] ?? null;
        $netPnl = $data['net_pnl'] ?? null;
        $requested = $execution->requested_quantity;

        if ($expectedClient === '' || $expectedExchange === ''
            || !is_string($client) || !hash_equals($expectedClient, $client)
            || !is_scalar($exchange) || !hash_equals($expectedExchange, (string) $exchange)
            || strtoupper(trim((string) ($data['order_status'] ?? ''))) !== 'FILLED'
            || !is_numeric($requested) || !is_numeric($qty)
            || !is_finite((float) $requested) || !is_finite((float) $qty)
            || (float) $requested <= 0 || (float) $qty <= 0
            || number_format((float) $requested, 12, '.', '') !== number_format((float) $qty, 12, '.', '')
            || !is_numeric($price) || !is_finite((float) $price) || (float) $price <= 0
            || !is_numeric($netPnl) || !is_finite((float) $netPnl)) {
            return null;
        }

        return [
            'order_status' => 'FILLED',
            'executed_qty' => (float) $qty,
            'price_exit' => (float) $price,
            'net_pnl' => (float) $netPnl,
            'client_order_id' => $expectedClient,
            'exchange_order_id' => $expectedExchange,
        ];
    }
    /**
     * Require the recovered order AND the recorded position close to match
     * the same filled exchange order, after position-window accounting.
     * This predicate is read-only: never repair totals via direct writes.
     *
     * @param array<string, mixed> $exchangeProof Strict verified fill identity.
     * @param array<string, float> $scopedAccounting Close-sync's window-adjusted preview.
     */
    public static function matchesFinalizedPosition(
        BotPosition $position,
        BotOrderExecution $execution,
        array $exchangeProof,
        array $scopedAccounting
    ): bool {
        $closing = $position->closing_data;
        $stored = is_array($closing) && is_array($closing['final_sync']['data'] ?? null)
            ? $closing['final_sync']['data']
            : null;
        if (!$stored || $position->price_exit === null
            || (string) $position->close_status !== BotPosition::CLOSE_STATUS_SYNCED
            || (string) $position->close_source !== BotPosition::CLOSE_SOURCE_SCHEDULED_ACTION
            || (string) $execution->status !== BotOrderExecution::STATUS_COMPLETED
            || (int) $execution->bot_position_id !== (int) $position->id
            || (string) $position->close_client_order_id !== (string) ($exchangeProof['client_order_id'] ?? '')
            || (string) $position->close_exchange_order_id !== (string) ($exchangeProof['exchange_order_id'] ?? '')
            || (string) $stored['client_order_id'] !== (string) ($exchangeProof['client_order_id'] ?? '')
            || (string) $stored['exchange_order_id'] !== (string) ($exchangeProof['exchange_order_id'] ?? '')
            || strtoupper((string) ($stored['order_status'] ?? '')) !== 'FILLED'
            || !self::sameNumber($execution->requested_quantity, $stored['executed_qty'] ?? null, 12)
            || !self::sameNumber($stored['executed_qty'] ?? null, $exchangeProof['executed_qty'] ?? null, 12)
            || !self::sameNumber($position->price_exit, $scopedAccounting['price_exit'] ?? null, 8)
            || !self::sameNumber($stored['price_exit'] ?? null, $scopedAccounting['price_exit'] ?? null, 8)
            || !self::sameNumber($position->pnl, $scopedAccounting['position_net_pnl'] ?? null, 8)
            || !self::sameNumber($stored['net_pnl'] ?? null, $scopedAccounting['position_net_pnl'] ?? null, 8)
            || !self::sameNumber($exchangeProof['net_pnl'] ?? null, $scopedAccounting['exchange_window_net_pnl'] ?? null, 8)
        ) {
            return false;
        }
        return true;
    }

    private static function sameNumber(mixed $a, mixed $b, int $scale): bool
    {
        return is_numeric($a) && is_numeric($b)
            && is_finite((float) $a) && is_finite((float) $b)
            && number_format((float) $a, $scale, '.', '') === number_format((float) $b, $scale, '.', '');
    }

}
