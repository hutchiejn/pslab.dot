<?php

require dirname(__DIR__, 2) . '/app/Services/TradingBots/CopyTradingExecutionOutcomePolicy.php';

use App\Services\TradingBots\CopyTradingExecutionOutcomePolicy;

$policy = new CopyTradingExecutionOutcomePolicy();
$assertions = 0;
$check = static function (bool $condition, string $label) use (&$assertions): void {
    $assertions++;
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$label}\n");
        exit(1);
    }
};

foreach (['Insufficient USDT balance for BTCUSDT', 'insufficient margin', 'Exchange -2019', 'Bybit 110007', 'Not enough available balance'] as $message) {
    $result = $policy->forCopyAction('scale_in', ['status' => 'failed', 'message' => $message]);
    $check($result['status'] === 'skipped_insufficient_balance', 'Funds rejection classification: ' . $message);
    $check($result['error_code'] === 'insufficient_balance', 'Structured funds rejection');
    $check(!str_contains($result['message'], $message), 'Sanitized safe copy message');
}
$check($policy->forCopyAction('open', ['status'=>'failed','message'=>'balance sufficient'])['status'] === 'failed', 'No false positive');
$check($policy->forCopyAction('close', ['status'=>'failed','message'=>'Insufficient margin'])['status'] === 'failed', 'Risk reducing close unchanged');
$check($policy->forCopyAction('scale_in', ['status'=>'ignored','error_code'=>'missed_entry_no_position'])['status'] === 'skipped_missed_entry', 'No late entry from missed scale-in');
$coverage = $policy->coverage([['status'=>'success'],['status'=>'failed'],['status'=>'success']]);
$check($coverage['completion_status'] === 'partial', 'Partial coverage distinguished');
$check($coverage['successful_target_count'] === 2 && $coverage['unsuccessful_target_count'] === 1, 'Coverage count');

fwrite(STDOUT, "PASS: {$assertions} copy-trading funds/outcome safety checks.\n");
