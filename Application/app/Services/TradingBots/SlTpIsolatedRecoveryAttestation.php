<?php

namespace App\Services\TradingBots;

use App\Models\BotOrderExecution;
use DateTimeImmutable;
use DateTimeInterface;
use DomainException;
use Illuminate\Cache\CacheManager;
use Illuminate\Contracts\Encryption\Encrypter;
use Throwable;

/**
 * Short-lived proof of *reviewed* recovery evidence for one durable close.
 *
 * An attestation does not authorize queryOrder(), position finalization,
 * protection cancellation, dispatch, or a new exchange order. Future recovery
 * handlers must independently enforce their job identity, queue, run state,
 * current TESTNET endpoint, durable status, and operation-specific permissions.
 */
final class SlTpIsolatedRecoveryAttestation
{
    public const PURPOSE = 'sltp-isolated-recovery-attestation';
    public const VERSION = 1;
    public const TTL_SECONDS = 120;

    private const CONSUMED_CACHE_KEY_PREFIX = 'sltp-isolated-recovery-attestation-consumed:';

    /** @var array<string, list<string>> */
    private const REVIEWABLE_STATES = [
        BotOrderExecution::STATUS_SUBMITTED => ['query_original_client_order_id_only'],
        BotOrderExecution::STATUS_UNKNOWN => ['query_original_client_order_id_only'],
        BotOrderExecution::STATUS_EXCHANGE_FULFILLED => ['review_local_finalization_without_new_order'],
        BotOrderExecution::STATUS_COMPLETED => [
            'review_pending_or_failed_close_synchronization',
            'review_native_protection_cleanup',
        ],
    ];

    public function __construct(
        private readonly SlTpIsolatedCloseRecoveryAssessment $assessment,
        private readonly Encrypter $encrypter,
        private readonly ?CacheManager $cache = null
    ) {
    }

    /**
     * @return array{attestation: string, expires_at: int, next_action_for_review: string, automatic_recovery_authorized: false}
     */
    public function issue(string $runId, int $executionId, ?DateTimeInterface $now = null): array
    {
        $review = $this->reviewableEvidence($runId, $executionId, $now);
        $issuedAt = ($now ?? new DateTimeImmutable())->getTimestamp();
        $snapshot = $this->snapshot($review);
        $payload = [
            'purpose' => self::PURPOSE,
            'version' => self::VERSION,
            'issued_at' => $issuedAt,
            'expires_at' => $issuedAt + self::TTL_SECONDS,
            'evidence' => $snapshot,
        ];

        try {
            $attestation = $this->encrypter->encrypt(json_encode($payload, JSON_THROW_ON_ERROR), false);
        } catch (Throwable $exception) {
            throw new DomainException('The isolated recovery evidence could not be sealed.', 0, $exception);
        }

        return [
            'attestation' => $attestation,
            'expires_at' => $payload['expires_at'],
            'next_action_for_review' => $review['next_action_for_review'],
            'automatic_recovery_authorized' => false,
        ];
    }

    /**
     * Verifies an exact, current, read-only review snapshot, never execution permission.
     * @return array<string, int|string|bool>
     */
    public function verify(
        string $attestation,
        string $runId,
        int $executionId,
        ?DateTimeInterface $now = null
    ): array {
        try {
            $decoded = $this->encrypter->decrypt($attestation, false);
            $payload = json_decode($decoded, true, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable $exception) {
            throw new DomainException('The isolated recovery attestation is invalid.', 0, $exception);
        }

        $timestamp = ($now ?? new DateTimeImmutable())->getTimestamp();

        if (
            !is_array($payload)
            || array_keys($payload) !== ['purpose', 'version', 'issued_at', 'expires_at', 'evidence']
            || $payload['purpose'] !== self::PURPOSE
            || $payload['version'] !== self::VERSION
            || !is_int($payload['issued_at'])
            || !is_int($payload['expires_at'])
            || $payload['expires_at'] !== $payload['issued_at'] + self::TTL_SECONDS
            || $payload['issued_at'] > $timestamp
            || $payload['expires_at'] <= $timestamp
            || !is_array($payload['evidence'])
            || ($payload['evidence']['run_id'] ?? null) !== $runId
            || ($payload['evidence']['execution_id'] ?? null) !== $executionId
        ) {
            throw new DomainException('The isolated recovery attestation is expired or outside its exact scope.');
        }

        $current = $this->reviewableEvidence($runId, $executionId, $now);
        if ($payload['evidence'] !== $this->snapshot($current)) {
            throw new DomainException('The isolated recovery evidence has changed since attestation.');
        }

        return $current;
    }

    /**
     * Atomically consumes one current attestation so exchange-facing recovery
     * cannot replay it after a failed, delayed, or ambiguous attempt.
     *
     * @return array<string, int|string|bool>
     */
    public function verifyOnce(
        string $attestation,
        string $runId,
        int $executionId,
        ?DateTimeInterface $now = null
    ): array {
        $current = $this->verify($attestation, $runId, $executionId, $now);

        if ($this->cache === null) {
            throw new DomainException('Durable isolated recovery replay protection is unavailable.');
        }

        try {
            $accepted = $this->cache->store('database')->add(
                self::CONSUMED_CACHE_KEY_PREFIX . hash('sha256', $attestation),
                true,
                self::TTL_SECONDS
            );
        } catch (Throwable $exception) {
            throw new DomainException('Durable isolated recovery replay protection is unavailable.', 0, $exception);
        }

        if (!$accepted) {
            throw new DomainException('The isolated recovery attestation has already been consumed.');
        }

        return $current;
    }

    /** @return array<string, int|string|bool> */
    private function reviewableEvidence(
        string $runId,
        int $executionId,
        ?DateTimeInterface $now = null
    ): array
    {
        $evidence = $this->assessment->inspect($runId, $executionId, $now);
        $status = $evidence['execution_status'];
        $action = $evidence['next_action_for_review'];

        if (
            ($evidence['automatic_recovery_authorized'] ?? null) !== false
            || ($evidence['exchange_request_performed'] ?? null) !== false
            || !in_array($action, self::REVIEWABLE_STATES[$status] ?? [], true)
        ) {
            throw new DomainException('The isolated durable close is not eligible for a recovery review attestation.');
        }

        return $evidence;
    }

    /** @param array<string, int|string|bool> $evidence */
    private function snapshot(array $evidence): array
    {
        // Only fields returned by the existing fully validated assessment may be attested.
        return [
            'run_id' => $evidence['run_id'],
            'queue' => $evidence['queue'],
            'run_state' => $evidence['run_state'],
            'recovery_source' => $evidence['recovery_source'],
            'execution_id' => $evidence['execution_id'],
            'execution_status' => $evidence['execution_status'],
            'target_id' => $evidence['target_id'],
            'position_id' => $evidence['position_id'],
            'exchange_api_key_id' => $evidence['exchange_api_key_id'],
            'exchange_driver' => $evidence['exchange_driver'],
            'symbol' => $evidence['symbol'],
            'market_type' => $evidence['market_type'],
            'mode' => $evidence['mode'],
            'execution_key' => $evidence['execution_key'],
            'client_order_id' => $evidence['client_order_id'],
            'next_action_for_review' => $evidence['next_action_for_review'],
        ];
    }
}
