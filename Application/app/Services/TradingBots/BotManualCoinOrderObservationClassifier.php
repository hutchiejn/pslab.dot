<?php

namespace App\Services\TradingBots;

use App\Models\BotManualCoinOrderObservation;
use DomainException;

/**
 * Pure sanitization boundary for signed DEMO order GET results. The SHA-256
 * fingerprint is an audit dedupe key, never a certificate of authoritative
 * executions, fees, funding, position accounting or safety to retry.
 */
final class BotManualCoinOrderObservationClassifier
{
    /** @return array{classification:string,digest:string,source:string} */
    public function classify(array $report): array
    {
        if (($report['network_queried'] ?? null) !== true) {
            throw new DomainException('A signed DEMO exchange GET was not performed.');
        }
        $evidence = is_array($report['native_evidence'] ?? null) ? $report['native_evidence'] : [];
        $consistent = ($evidence['native_order_identity_consistent'] ?? null) === true;
        $terminal = ($evidence['native_terminal_status_observed'] ?? null) === true;
        $nativeBlockers = $evidence['blockers'] ?? [];
        if (!is_array($nativeBlockers) || $nativeBlockers !== []) {
            $consistent = false;
        }
        // Explicitly never store free-form errors, raw HTTP data or credentials.
        $nativeFingerprint = $evidence['native_order_id_fingerprint'] ?? null;
        $fingerprintValid = is_string($nativeFingerprint) && (bool) preg_match('/^[a-f0-9]{64}$/D', $nativeFingerprint);
        $summary = [
            'signed_lookup_attempted' => true,
            'native_evidence_present' => $evidence !== [],
            'native_order_id_present' => ($evidence['native_order_id_present'] ?? null) === true,
            'native_order_id_fingerprint' => $fingerprintValid ? $nativeFingerprint : null,
            'native_terminal_status_observed' => $terminal,
            'native_identity_consistent' => $consistent && $terminal && ($evidence['native_order_id_present'] ?? null) === true && $fingerprintValid,
            'native_blockers_present' => $nativeBlockers !== [],
            'lookup_blockers_present' => !empty($report['blockers']),
        ];
        $classification = $summary['native_identity_consistent']
            ? BotManualCoinOrderObservation::IDENTITY_OBSERVED
            : BotManualCoinOrderObservation::UNRESOLVED;
        return [
            'classification' => $classification,
            'digest' => hash('sha256', json_encode($summary, JSON_THROW_ON_ERROR)),
            'source' => 'signed_demo_order_lookup',
        ];
    }
}
