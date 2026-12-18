<?php
/** Standalone pure policy check. No Laravel boot, database, network or credentials. */
declare(strict_types=1);
$base = dirname(__DIR__, 2) . '/app/Services/TradingBots/';
foreach ([
    'BotManualCoinDemoAttemptService',
    'BotManualCoinExecutionEnvelopeService',
    'BotManualCoinRestrictedDemoPost',
    'BotManualCoinOneShotDemoTransport',
    'BotManualCoinSettlementReviewService',
    'BotManualCoinPhase5ReleaseReadinessService',
] as $name) {
    require_once $base . $name . '.php';
}
$report = (new \App\Services\TradingBots\BotManualCoinPhase5ReleaseReadinessService())->policy();
$assertions = 0;
$check = static function (bool $ok, string $name) use (&$assertions): void {
    if (!$ok) {fwrite(STDERR, "FAIL: {$name}\n"); exit(1);}
    $assertions++;
};
$check($report['status'] === 'BLOCKED', 'Status must be blocked');
$check(count($report['scope']) === 5, 'All five drivers included');
$check($report['existing_submission_and_booking_gates_closed'] === true, 'Legacy and manual gates remain closed');
foreach (['demo_orders_authorized', 'live_orders_authorized', 'position_booking_authorized',
    'reversal_open_authorized', 'sltp_orders_authorized', 'copy_orders_authorized',
    'rollback_or_retry_authorized'] as $flag) {
    $check($report[$flag] === false, $flag);
}
$check(count($report['blocker_codes']) === 8, 'Eight lifecycle/release blockers');
$check(count(array_unique($report['blocker_codes'])) === 8, 'Unique blockers');
foreach (['authorizeDemo', 'authorizeLive'] as $action) {
    try { (new \App\Services\TradingBots\BotManualCoinPhase5ReleaseReadinessService())->{$action}(); }
    catch (\LogicException $e) { $check(true, $action . ' denied'); continue; }
    $check(false, $action . ' must throw');
}
echo "PASS: Phase 5 standalone release policy {$assertions}/{$assertions}\n";
