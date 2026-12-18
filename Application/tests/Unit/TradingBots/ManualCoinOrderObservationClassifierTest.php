<?php

namespace Tests\Unit\TradingBots;

use App\Models\BotManualCoinOrderObservation;
use App\Services\TradingBots\BotManualCoinOrderObservationClassifier;
use DomainException;
use PHPUnit\Framework\TestCase;

final class ManualCoinOrderObservationClassifierTest extends TestCase
{
    private function evidence(): array
    {
        return [
            'network_queried' => true,
            'blockers' => ['Authenticated fills still unaccounted.'],
            'native_evidence' => [
                'native_order_identity_consistent' => true,
                'native_terminal_status_observed' => true,
                'native_order_id_present' => true,
                'native_order_id_fingerprint' => str_repeat('a', 64),
                'blockers' => [],
            ],
        ];
    }

    public function test_complete_native_order_identity_is_still_unaccounted(): void
    {
        $report = (new BotManualCoinOrderObservationClassifier())->classify($this->evidence());
        $this->assertSame(BotManualCoinOrderObservation::IDENTITY_OBSERVED, $report['classification']);
        $this->assertSame('signed_demo_order_lookup', $report['source']);
        $this->assertSame(64, strlen($report['digest']));
    }

    public function test_no_signed_query_can_create_no_observation(): void
    {
        $this->expectException(DomainException::class);
        (new BotManualCoinOrderObservationClassifier())->classify(['network_queried' => false]);
    }

    public function test_partial_or_unknown_status_requires_review(): void
    {
        $report = $this->evidence();
        $report['native_evidence']['native_terminal_status_observed'] = false;
        $this->assertSame(BotManualCoinOrderObservation::UNRESOLVED, (new BotManualCoinOrderObservationClassifier())->classify($report)['classification']);
    }

    public function test_inconsistent_native_identity_requires_review(): void
    {
        $report = $this->evidence();
        $report['native_evidence']['native_order_identity_consistent'] = false;
        $this->assertSame(BotManualCoinOrderObservation::UNRESOLVED, (new BotManualCoinOrderObservationClassifier())->classify($report)['classification']);
    }

    public function test_native_blocker_even_with_true_flag_requires_review(): void
    {
        $report = $this->evidence();
        $report['native_evidence']['blockers'] = ['wrong exchange client id'];
        $this->assertSame(BotManualCoinOrderObservation::UNRESOLVED, (new BotManualCoinOrderObservationClassifier())->classify($report)['classification']);
    }

    public function test_missing_native_order_id_cannot_be_consistent(): void
    {
        $report = $this->evidence();
        $report['native_evidence']['native_order_id_present'] = false;
        $this->assertSame(BotManualCoinOrderObservation::UNRESOLVED, (new BotManualCoinOrderObservationClassifier())->classify($report)['classification']);
    }

    public function test_distinct_native_order_id_fingerprints_do_not_collapse_into_one(): void
    {
        $report = $this->evidence();
        $classifier = new BotManualCoinOrderObservationClassifier();
        $first = $classifier->classify($report);
        $report['native_evidence']['native_order_id_fingerprint'] = str_repeat('b', 64);
        $second = $classifier->classify($report);
        $this->assertNotSame($first['digest'], $second['digest']);
    }

    public function test_missing_order_id_fingerprint_is_never_consistent(): void
    {
        $report = $this->evidence();
        unset($report['native_evidence']['native_order_id_fingerprint']);
        $this->assertSame(BotManualCoinOrderObservation::UNRESOLVED, (new BotManualCoinOrderObservationClassifier())->classify($report)['classification']);
    }

    public function test_raw_secret_or_error_text_cannot_enter_dedupe_fingerprint(): void
    {
        $report = $this->evidence();
        $first = (new BotManualCoinOrderObservationClassifier())->classify($report);
        $report['blockers'] = ['Signed URL ?secret=do-not-save'];
        $report['raw'] = ['apiKey' => 'SENSITIVE_CREDENTIAL'];
        $second = (new BotManualCoinOrderObservationClassifier())->classify($report);
        $this->assertSame($first['digest'], $second['digest']);
        $this->assertStringNotContainsString('SENSITIVE', json_encode($second));
    }

    public function test_repeat_sanitized_evidence_generates_stable_digest(): void
    {
        $classifier = new BotManualCoinOrderObservationClassifier();
        $this->assertSame($classifier->classify($this->evidence()), $classifier->classify($this->evidence()));
    }

    public function test_missing_response_is_unresolved_not_proof_of_no_order(): void
    {
        $r = (new BotManualCoinOrderObservationClassifier())->classify([
            'network_queried' => true, 'native_evidence' => null, 'blockers' => ['unknown response'],
        ]);
        $this->assertSame(BotManualCoinOrderObservation::UNRESOLVED, $r['classification']);
    }
}
