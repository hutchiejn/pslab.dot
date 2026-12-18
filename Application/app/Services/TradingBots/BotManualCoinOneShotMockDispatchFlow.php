<?php

namespace App\Services\TradingBots;

use App\Models\BotManualCoinDispatchFence;
use App\Models\BotManualCoinExecutionAttempt;
use App\Services\Exchanges\Support\ManualCoinOneShotSignedRequestFactory;
use GuzzleHttp\Handler\MockHandler;
use LogicException;

/**
 * An end-to-end TEST-ONLY integration rehearsal. No account credentials are read
 * from storage, no real HTTP handler can be provided, and no position is booked.
 *
 * Order of operations is intentional:
 *   validate offline worksheet -> validate/sign DEMO request -> COMMIT immutable
 *   write-ahead uncertainty -> invoke exactly one mock POST -> return redacted status.
 *
 * Re-running after a timeout/success is forbidden. Neither the signed request nor
 * this mock receipt is authority to retry, reconcile as filled, or trade LIVE.
 */
final class BotManualCoinOneShotMockDispatchFlow
{
    public const SUBMISSION_ENABLED = false;

    public function __construct(
        private BotManualCoinNativeOrderDraftService $drafts,
        private ManualCoinOneShotSignedRequestFactory $signer,
        private BotManualCoinDispatchRecoveryService $recovery,
        private BotManualCoinRestrictedDemoPost $transport
    ) {}

    /**
     * @param array<string,mixed> $worksheet Offline, operator-supplied worksheet (not certified market data).
     * @return array{attempt_id:int,fence_id:int,dispatch_state:string,attempted:bool,http_status:int|null,outcome:string,acknowledged:bool,order_identity_consistent:bool,retry_allowed:bool,submission_enabled:bool,position_accounted:bool}
     */
    public function rehearse(
        BotManualCoinExecutionAttempt $attempt,
        array $worksheet,
        MockHandler $handler,
        string $baseUrl,
        string $apiKey,
        string $secret,
        ?string $passphrase,
        string $timestampMs,
        ?string $timestampIso = null
    ): array {
        // Must reject before touching the DB, including when called in a misconfigured web/worker process.
        if (!function_exists('app') || !app()->environment('testing')) {
            throw new LogicException('Manual coin dispatch rehearsal is available only inside the PHPUnit testing environment.');
        }

        // Both operations are pure validation. An invalid worksheet, wrong host,
        // bad credential snapshot or malformed payload must NOT burn the fence.
        $draft = $this->drafts->preview($attempt, $worksheet);
        $signed = $this->signer->sign(
            $draft, $baseUrl, $apiKey, $secret, $passphrase, $timestampMs, $timestampIso
        );

        // A real worker MUST preserve this separate, committed transaction before POST.
        // This rehearsal deliberately uses only Guzzle's in-memory MockHandler.
        $fence = $this->recovery->markSendMayHaveOccurred($attempt);
        $fresh = $fence->fresh();
        if (!$fresh || $fresh->status !== BotManualCoinDispatchFence::STATUS_SEND_UNCERTAIN
            || (int) $fresh->manual_coin_execution_attempt_id !== (int) $draft['attempt_id']
            || (int) $fresh->id !== (int) $draft['fence_id']
            || !hash_equals((string) $fresh->identity_digest, (string) $draft['dispatch_identity_digest'])) {
            // Never send on mismatch and never restore the previously committed fence.
            throw new LogicException('Committed dispatch identity mismatch. The order must not be retried.');
        }

        $result = $this->transport->simulateSignedPost(
            (string) $attempt->exchange_driver,
            (string) $attempt->client_order_id,
            $signed,
            $handler
        );
        return [
            'attempt_id' => (int) $attempt->id,
            'fence_id' => (int) $fence->id,
            'dispatch_state' => BotManualCoinDispatchFence::STATUS_SEND_UNCERTAIN,
            'attempted' => $result['attempted'],
            'http_status' => $result['http_status'],
            'outcome' => $result['outcome'],
            'acknowledged' => $result['acknowledged'],
            'order_identity_consistent' => $result['order_identity_consistent'],
            'retry_allowed' => false,
            'submission_enabled' => false,
            'position_accounted' => false,
        ];
    }

    public function submit(BotManualCoinExecutionAttempt $attempt): never
    {
        throw new LogicException('One-shot rehearsal cannot submit real Manual Multi-Coin orders.');
    }
}
