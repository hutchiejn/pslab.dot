<?php

namespace App\Services\TradingBots;

/**
 * Read-only exchange evidence classifier for a future manually scoped order.
 * The caller MUST independently verify the symbol and order IDs. This helper
 * never turns an exchange response into a local fill or retries an order.
 */
final class BotManualCoinFillEvidenceService
{
    /** @return array<string, mixed> */
    public function assess(array $response, string $expectedClientOrderId, string $expectedSymbol): array
    {
        $normalized = data_get($response, 'data.normalized_order');
        $raw = data_get($response, 'data');
        $blockers = [];
        if (($response['ok'] ?? false) !== true || !is_array($normalized)) {
            $blockers[] = 'Exchange query was unsuccessful or lacked normalized order evidence.';
        }
        $normalized = is_array($normalized) ? $normalized : [];
        $raw = is_array($raw) ? $raw : [];

        $clientId = trim((string) ($normalized['client_order_id'] ?? ''));
        $orderId = trim((string) ($normalized['exchange_order_id'] ?? ''));
        $status = strtoupper(trim((string) ($normalized['status'] ?? '')));
        $quantity = $normalized['filled_quantity'] ?? null;
        $price = $normalized['average_fill_price'] ?? null;
        $symbol = strtoupper(trim((string) ($raw['symbol'] ?? $raw['canonical_symbol'] ?? '')));

        if ($expectedClientOrderId === '' || $clientId === '' || !hash_equals($expectedClientOrderId, $clientId)) {
            $blockers[] = 'Missing or mismatched client order identifier.';
        }
        if ($orderId === '') {
            $blockers[] = 'Missing exchange order identifier.';
        }
        if ($expectedSymbol === '' || $symbol === '' || $symbol !== strtoupper($expectedSymbol)) {
            // Many adapters omit canonical symbol in normalized order data.
            // Never assume the requested symbol equals the returned symbol.
            $blockers[] = 'Explicit matching canonical symbol evidence is missing.';
        }
        if (!is_numeric($quantity) || !is_finite((float) $quantity) || (float) $quantity <= 0) {
            $blockers[] = 'Filled quantity must be positive, finite and independently verified.';
        }
        if (!is_numeric($price) || !is_finite((float) $price) || (float) $price <= 0) {
            $blockers[] = 'Average fill price must be positive, finite and independently verified.';
        }
        if ($status !== 'FILLED') {
            $blockers[] = 'Order is not conclusively FILLED; partial, cancelled, pending and unknown results remain for review.';
        }

        $blockers = array_values(array_unique($blockers));
        return [
            'evidence_consistent' => $blockers === [],
            'read_only' => true,
            'order_submitted' => false,
            'position_recorded' => false,
            'status' => $status ?: 'UNKNOWN',
            'client_order_id_matches' => $clientId !== '' && $expectedClientOrderId !== '' && hash_equals($expectedClientOrderId, $clientId),
            'symbol_matches' => $symbol !== '' && $symbol === strtoupper($expectedSymbol),
            'blockers' => $blockers,
            'notice' => 'Evidence consistency is not position accounting or permission to submit/retry an exchange order.',
        ];
    }
}
