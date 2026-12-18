<?php

namespace App\Services\Exchanges\Support;

/**
 * Exchange-native POST acknowledgement classification. HTTP 2xx / order IDs
 * NEVER establish a fill, a fee, a flat position, or permission to retry.
 * All response bodies are discarded after bounded parsing.
 */
final class ManualCoinDemoOrderAcknowledgement
{
    /** @return array{outcome:string,acknowledged:bool,order_identity_consistent:bool,retry_allowed:bool,position_accounted:bool} */
    public function assess(string $driver, string $clientOrderId, int $status, string $json): array
    {
        $result = [
            'outcome' => 'delivery_uncertain',
            'acknowledged' => false,
            'order_identity_consistent' => false,
            'retry_allowed' => false,
            'position_accounted' => false,
        ];
        if ($status < 200 || $status >= 300 || strlen($json) > 16384 || trim($json) === ''
            || !preg_match('/^[A-Za-z0-9_-]{1,32}$/D', $clientOrderId)) {
            return $result;
        }
        try {
            $response = json_decode($json, true, 12, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            return $result;
        }
        if (!is_array($response) || array_is_list($response)) {
            return $result;
        }
        $nativeOrderId = null;
        $nativeClientId = null;
        $accepted = false;
        switch ($driver) {
            case 'binance_futures':
                $nativeOrderId = $response['orderId'] ?? null;
                $nativeClientId = $response['clientOrderId'] ?? null;
                $accepted = true;
                break;
            case 'bybit_futures':
                $data = $response['result'] ?? null;
                if (!is_array($data) || array_is_list($data)) { break; }
                $nativeOrderId = $data['orderId'] ?? null;
                $nativeClientId = $data['orderLinkId'] ?? null;
                $accepted = ($response['retCode'] ?? null) === 0;
                break;
            case 'bitget_futures':
                $data = $response['data'] ?? null;
                if (!is_array($data) || array_is_list($data)) { break; }
                $nativeOrderId = $data['orderId'] ?? null;
                $nativeClientId = $data['clientOid'] ?? null;
                $accepted = ($response['code'] ?? null) === '00000';
                break;
            case 'okx_futures':
                $rows = $response['data'] ?? null;
                if (!is_array($rows) || count($rows) !== 1 || !is_array($rows[0] ?? null)) { break; }
                $nativeOrderId = $rows[0]['ordId'] ?? null;
                $nativeClientId = $rows[0]['clOrdId'] ?? null;
                $accepted = ($response['code'] ?? null) === '0' && ($rows[0]['sCode'] ?? null) === '0';
                break;
            case 'kucoin_futures':
                $data = $response['data'] ?? null;
                if (!is_array($data) || array_is_list($data)) { break; }
                $nativeOrderId = $data['orderId'] ?? null;
                // A KuCoin order acceptance response may omit clientOid. If so
                // the ACK remains unverified until a separate signed lookup.
                $nativeClientId = $data['clientOid'] ?? null;
                $accepted = ($response['code'] ?? null) === '200000';
                break;
            default:
                return $result;
        }
        if (!$accepted || !(is_string($nativeOrderId) || is_int($nativeOrderId))
            || !preg_match('/^[A-Za-z0-9_-]{1,100}$/D', (string) $nativeOrderId)
            || !is_string($nativeClientId)
            || !hash_equals($clientOrderId, $nativeClientId)) {
            return $result;
        }
        return [
            'outcome' => 'acknowledged_but_unreconciled',
            'acknowledged' => true,
            'order_identity_consistent' => true,
            'retry_allowed' => false,
            'position_accounted' => false,
        ];
    }
}
