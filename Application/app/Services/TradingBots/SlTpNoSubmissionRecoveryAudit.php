<?php

namespace App\Services\TradingBots;

use DomainException;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Database\DatabaseManager;
use Throwable;

/**
 * Append-only application audit for operator-approved no-submission recovery.
 * Not tamper-proof against database administrators: retain DB backups/access logs.
 */
final class SlTpNoSubmissionRecoveryAudit
{
    public const TABLE = 'sl_tp_no_submission_recovery_audit_events';
    public const RELEASE_AUTHORIZED = 'release_authorized';
    public const CLAIM_RELEASED = 'claim_released';

    public function __construct(
        private readonly DatabaseManager $database,
        private readonly Encrypter $encrypter
    ) {
    }

    /** Fail closed if the migration was not deployed, or recovery has ever been attempted. */
    public function assertUnrecorded(string $runId, int $botId, int $targetId, int $positionId): void
    {
        $this->assertTableAvailable();
        if ($this->database->connection()->table(self::TABLE)
            ->where('run_id', $runId)
            ->where('bot_id', $botId)
            ->where('target_id', $targetId)
            ->where('position_id', $positionId)
            ->exists()) {
            throw new DomainException('A durable recovery audit already exists for this claim. Manual review is required.');
        }
    }

    /**
     * Every event is an INSERT: event rows are never edited or deleted by this service.
     * The authorization event must commit before the cache claim can be released.
     */
    public function record(
        string $eventType,
        string $recoveryId,
        array $evidence,
        int $recordedAt
    ): int {
        if (!in_array($eventType, [self::RELEASE_AUTHORIZED, self::CLAIM_RELEASED], true)) {
            throw new DomainException('Invalid recovery audit event type.');
        }

        $this->assertTableAvailable();
        $metadata = [
            'recovery_id' => $recoveryId,
            'event_type' => $eventType,
            'run_id' => (string) $evidence['run_id'],
            'bot_id' => (int) $evidence['bot_id'],
            'target_id' => (int) $evidence['target_id'],
            'position_id' => (int) $evidence['position_id'],
            'account_id' => (int) $evidence['account_id'],
            'claim_sha256' => (string) $evidence['claim_sha256'],
            'recorded_at' => gmdate('Y-m-d H:i:s', $recordedAt),
        ];
        $ciphertext = $this->encrypter->encrypt(
            json_encode(['metadata' => $metadata, 'operator_evidence' => $evidence], JSON_THROW_ON_ERROR),
            false
        );
        try {
            return (int) $this->database->connection()->table(self::TABLE)->insertGetId(
                $metadata + ['evidence_ciphertext' => $ciphertext]
            );
        } catch (Throwable $exception) {
            // Never expose SQL or submitted operator evidence in command output.
            throw new DomainException('The durable recovery audit could not be committed. Manual review is required.', 0, $exception);
        }
    }

    private function assertTableAvailable(): void
    {
        try {
            if (!$this->database->connection()->getSchemaBuilder()->hasTable(self::TABLE)) {
                throw new DomainException('The durable recovery audit migration is missing. Claim release is blocked.');
            }
        } catch (DomainException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            throw new DomainException('The durable recovery audit store is unavailable. Claim release is blocked.', 0, $exception);
        }
    }
}
