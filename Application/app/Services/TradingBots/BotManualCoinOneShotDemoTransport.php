<?php

namespace App\Services\TradingBots;

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use LogicException;

/**
 * A single HTTP dispatch primitive with absolutely no retry, fallback, redirect
 * or alternate POST. The production gate is deliberately closed until signed
 * market/position certification and authenticated fill booking exist.
 */
final class BotManualCoinOneShotDemoTransport
{
    public const SUBMISSION_ENABLED = false;

    /**
     * No production route, command, scheduler, or queue may send a manual coin
     * order through this service. Test-only simulation requires Guzzle MockHandler.
     */
    public function submit(array $signedRequest): never
    {
        throw new LogicException('Manual Multi-Coin TESTNET submission is not enabled: certified evidence and fill accounting are incomplete.');
    }

    /**
     * @internal PHPUnit-only: a real network client cannot be passed here.
     * @return array{attempted:bool,http_status:int|null,outcome:string,retry_allowed:bool}
     */
    public function simulateWithMockHandler(array $signedRequest, MockHandler $handler): array
    {
        if (!function_exists('app') || !app()->environment('testing')
            || ($signedRequest['submission_enabled'] ?? null) !== false
            || ($signedRequest['automatic_retry'] ?? null) !== false
            || ($signedRequest['allow_redirects'] ?? null) !== false
            || ($signedRequest['verify_tls'] ?? null) !== true
            || ($signedRequest['method'] ?? null) !== 'POST'
            || !is_array($signedRequest['headers'] ?? null)
            || !is_string($signedRequest['url'] ?? null)
            || !is_string($signedRequest['body'] ?? null)) {
            throw new LogicException('One-shot mock transport is only available with safe test inputs.');
        }
        $client = new Client([
            'handler' => $handler, 'http_errors' => false,
            'allow_redirects' => false, 'timeout' => 10, 'connect_timeout' => 5,
        ]);
        try {
            $response = $client->request('POST', $signedRequest['url'], [
                'headers' => $signedRequest['headers'],
                'body' => $signedRequest['body'],
                'verify' => true, 'allow_redirects' => false,
                'http_errors' => false,
            ]);
            // Even a 2xx response is not a fill confirmation and never a retry permit.
            return [
                'attempted' => true, 'http_status' => $response->getStatusCode(),
                'outcome' => 'submission_result_unreconciled', 'retry_allowed' => false,
            ];
        } catch (\Throwable $e) {
            // Do not expose raw transport errors: they may contain credentials.
            return [
                'attempted' => true, 'http_status' => null,
                'outcome' => 'delivery_uncertain', 'retry_allowed' => false,
            ];
        }
    }
}
