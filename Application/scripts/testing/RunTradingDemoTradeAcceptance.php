<?php
/**
 * Explicit, manually stepped, DEMO-only acceptance driver for the existing Laravel
 * BotOrderExecutionService. Nothing is scheduled, retried or automatically closed.
 * Never use with live-capable keys, production databases, or a non-DEMO endpoint.
 */
declare(strict_types=1);

use App\Models\Bot;
use App\Models\BotExecutionTarget;
use App\Models\BotOrderExecution;
use App\Models\BotPosition;
use App\Models\BotScaleInExecution;
use App\Models\BotWebhookEvent;
use App\Models\BotScheduledAction;
use App\Services\Exchanges\ExchangeSettingsService;
use App\Services\Exchanges\ExchangeManager;
use App\Services\Exchanges\ExchangeOrderRulesService;
use App\Services\Exchanges\Support\NormalizedExchangeData;
use App\Services\TradingBots\BotPositionMetricsProjectionService;
use App\Services\TradingBots\BotOrderExecutionService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

function abortRun(string $code, string $text): never
{
    fwrite(STDERR, "$code: $text\n");
    exit(3);
}

$root = dirname(__DIR__, 2);
if (!is_file($root . '/vendor/autoload.php') || !is_file($root . '/bootstrap/app.php')) {
    abortRun('BLOCKED', 'Laravel dependencies or bootstrap are missing.');
}

$opt = ['stage' => null, 'run' => null, 'approve' => null, 'notional_cap' => null, 'scale_percent' => null, 'flat_confirmed' => false];
foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '--confirmed-flat-and-orders-clear') {
        $opt['flat_confirmed'] = true;
        continue;
    }
    if (!str_starts_with($arg, '--') || !str_contains($arg, '=')) {
        abortRun('BLOCKED', 'Unknown CLI argument.');
    }
    [$key, $value] = explode('=', substr($arg, 2), 2);
    $map = ['stage' => 'stage', 'run' => 'run', 'approve' => 'approve', 'max-notional' => 'notional_cap', 'scale-percent' => 'scale_percent'];
    if (!isset($map[$key]) || $opt[$map[$key]] !== null) {
        abortRun('BLOCKED', 'Duplicate or unknown argument.');
    }
    $opt[$map[$key]] = $value;
}

if (!in_array($opt['stage'], ['preflight', 'open', 'scale-in-plan', 'scale-in', 'close', 'status'], true)
    || !is_string($opt['run'])
    || preg_match('/^testnet-[A-Za-z0-9_-]{8,55}$/D', $opt['run']) !== 1) {
    abortRun('BLOCKED', 'Supply --stage=preflight|open|scale-in-plan|scale-in|close|status and a valid --run=testnet-... ID.');
}
$mutation = in_array($opt['stage'], ['open', 'scale-in', 'close'], true);
$approval = ['open' => 'DEMO_OPEN_BOT7', 'scale-in' => 'DEMO_SCALE_IN_BOT7', 'close' => 'DEMO_CLOSE_BOT7'];
// Only an explicit, separate approval string can authorize the expanded 25% DEMO Scale-In.
if ($opt['stage'] === 'scale-in' && is_numeric($opt['scale_percent']) && (float) $opt['scale_percent'] > 5) {
    $approval['scale-in'] = 'DEMO_SCALE_IN_BOT7_25PCT';
}
if ($mutation && ($opt['approve'] ?? '') !== $approval[$opt['stage']]) {
    abortRun('BLOCKED', 'The exact per-operation approval is required; no order sent.');
}
if ($opt['stage'] === 'open' && !$opt['flat_confirmed']) {
    abortRun('BLOCKED', 'OPEN requires --confirmed-flat-and-orders-clear.');
}
if (($mutation || $opt['stage'] === 'scale-in-plan') && (!is_numeric($opt['notional_cap'])
    || !is_finite((float) $opt['notional_cap'])
    || (float) $opt['notional_cap'] <= 0
    || (float) $opt['notional_cap'] > 500)) {
    abortRun('BLOCKED', 'Supply --max-notional=CAP (USDT per target), CAP <= 500.');
}
if (in_array($opt['stage'], ['scale-in-plan', 'scale-in'], true) && (!is_numeric($opt['scale_percent'])
    || !is_finite((float) $opt['scale_percent'])
    || (float) $opt['scale_percent'] < 0.01
    || ((float) $opt['scale_percent'] > 5 && abs((float) $opt['scale_percent'] - 25.0) > 0.000001))) {
    abortRun('BLOCKED', 'Scale-In allows 0.01–5% or the separately authorized 25% DEMO acceptance case.');
}
if (!in_array($opt['stage'], ['scale-in-plan', 'scale-in'], true) && $opt['scale_percent'] !== null) {
    abortRun('BLOCKED', 'Scale-In percentage is only valid for scale-in.');
}

require $root . '/vendor/autoload.php';
$app = require $root . '/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (app()->environment('production') || !in_array((string) config('app.env'), ['local', 'testing', 'testnet', 'development'], true)) {
    abortRun('BLOCKED', 'This runner is restricted to an explicitly non-production app environment.');
}
$db = (array) config('database.connections.' . config('database.default'), []);
if (($db['driver'] ?? '') !== 'sqlite' && !in_array(strtolower((string) ($db['host'] ?? '')), ['127.0.0.1', 'localhost', '::1'], true)) {
    abortRun('BLOCKED', 'Database host is not local.');
}
$report = $root . '/storage/app/testing/testnet-acceptance/' . $opt['run'] . '.json';
if (!is_file($report)) {
    abortRun('BLOCKED', 'Existing read-only acceptance report is missing.');
}
$data = json_decode((string) file_get_contents($report), true);
if (!is_array($data) || ($data['run_id'] ?? '') !== $opt['run']
    || ($data['schema'] ?? '') !== 'pscriptlab.testnet.acceptance.evidence.v1'
    || (int) ($data['bot_id'] ?? 0) !== 7
    || ($data['symbol'] ?? '') !== 'BTCUSDT'
    || ($data['expected_target_ids'] ?? null) !== [9, 10]) {
    abortRun('BLOCKED', 'Acceptance report does not match the fixed DEMO identity.');
}

$bot = Bot::query()->with(['exchangeApiKey.exchange', 'executionTargets.exchangeApiKey.exchange'])->find(7);
if (!$bot || strtoupper((string) $bot->symbol) !== 'BTCUSDT' || $bot->is_live || !$bot->isActive() || $bot->is_child_bot
    || (string) $bot->position_sync_state !== 'ready') {
    abortRun('BLOCKED', 'Bot identity or active/ready/DEMO state does not match the test scope.');
}
// Ordinary manual actions propagate to child bots; disallow uncontrolled fan-out.
if ($bot->childBots()->where('status', true)->exists() || $bot->activeCopiers()->exists()) {
    abortRun('BLOCKED', 'Bot has active child bots/copiers; operation could fan out beyond two targets.');
}
$targets = $bot->executionTargets->sortBy('id')->values();
if ($targets->pluck('id')->map(fn ($id) => (int) $id)->all() !== [9, 10]
    || $targets->contains(fn (BotExecutionTarget $target) => !$target->enabled || (string) $target->position_sync_state !== 'ready')) {
    abortRun('BLOCKED', 'Exactly the two expected enabled and ready targets are required.');
}
if ($bot->sl_tp_active) {
    abortRun('BLOCKED', 'This initial manual trade acceptance requires SL/TP disabled; test SL and TP separately.');
}
$settings = app(ExchangeSettingsService::class);
$contextRows = [];
$contextsMatch = true;
foreach ($targets as $index => $target) {
    $account = $target->exchangeApiKey;
    $driver = strtolower((string) $account?->exchange?->driverKey());
    $expectedAccount = $index === 0 ? 9 : 6;
    $expectedDriver = $index === 0 ? 'binance_futures' : 'bitget_futures';
    if (!$account || (int) $account->id !== $expectedAccount || $account->is_live
        || $driver !== $expectedDriver || !$account->allowsSymbol('BTCUSDT')
        || !$settings->canExecuteInMode($account, ExchangeSettingsService::MODE_TESTNET)) {
        abortRun('BLOCKED', 'One target is not the expected enabled DEMO futures account.');
    }
    $context = $bot->forExecutionTarget($target);
    $matching = abs((float) $context->order_size - (float) $target->order_size) < 0.00000001
        && (int) $context->leverage === (int) $target->leverage
        && (string) $context->investment_type === (string) $target->investment_type
        && abs((float) $context->compounding_percentage - (float) $target->compounding_percentage) < 0.00000001;
    $contextsMatch = $contextsMatch && $matching;
    $contextRows[] = [
        'target_id' => (int) $target->id,
        'exchange_driver' => $driver,
        'account_id' => (int) $account->id,
        'configured_notional_usdt' => (float) $target->order_size,
        'effective_notional_usdt' => (float) $context->order_size,
        'configured_leverage' => (int) $target->leverage,
        'effective_leverage' => (int) $context->leverage,
        'configured_investment_type' => (string) $target->investment_type,
        'effective_investment_type' => (string) $context->investment_type,
        'context_matches_target' => $matching,
        'local_active_position' => ($position = $context->activePosition()->first()) ? [
            'id' => (int) $position->id,
            'type' => (string) $position->type,
            'contracts' => (float) $position->contracts,
            'price_entry' => (float) $position->price_entry,
        ] : null,
    ];
    if ($mutation && (float) $target->order_size > (float) $opt['notional_cap']) {
        abortRun('BLOCKED', 'Saved notional exceeds explicit per-target USDT cap.');
    }
    if ($mutation && ((int) $target->leverage < 1 || (int) $target->leverage > 5)) {
        abortRun('BLOCKED', 'Leverage outside this runner\'s 1x–5x DEMO limit.');
    }
}

$unfinishedOrders = BotOrderExecution::query()->where('bot_id', 7)->whereIn('status', ['prepared','submitted','exchange_fulfilled','unknown'])->count();
$unfinishedScaleIns = BotScaleInExecution::query()->where('bot_id', 7)->whereIn('status', ['prepared','submitted','unknown'])->count();
$unfinishedWebhooks = BotWebhookEvent::query()->where('bot_id', 7)->whereIn('status', ['pending','processing'])->count();
$unfinishedSchedules = BotScheduledAction::query()->where('bot_id', 7)->whereIn('status', ['pending','executing'])->count();
$activeTargets = array_filter($contextRows, static fn (array $row): bool => $row['local_active_position'] !== null);
$blockers = [];
if (!$contextsMatch) $blockers[] = 'effective_execution_context_does_not_match_independent_target_investment';
if ($unfinishedOrders) $blockers[] = 'unresolved_durable_orders';
if ($unfinishedScaleIns) $blockers[] = 'unresolved_scale_ins';
if ($unfinishedWebhooks) $blockers[] = 'queued_webhook_events';
if ($unfinishedSchedules) $blockers[] = 'pending_or_executing_scheduled_actions';
if ($opt['stage'] === 'open' && count($activeTargets) !== 0) $blockers[] = 'local_position_not_flat';
if (in_array($opt['stage'], ['scale-in-plan', 'scale-in', 'close'], true) && count($activeTargets) !== 2) $blockers[] = 'not_exactly_two_active_local_positions';
if (in_array($opt['stage'], ['scale-in-plan', 'scale-in'], true) && !$bot->scale_in_enabled) $blockers[] = 'scale_in_disabled';
if (in_array($opt['stage'], ['scale-in-plan', 'scale-in'], true)) {
    foreach ($targets as $target) {
        if ((float) $target->order_size * (1 + (float) $opt['scale_percent'] / 100) > (float) $opt['notional_cap']) {
            $blockers[] = 'projected_scale_in_exceeds_notional_cap';
        }
    }
}
// Read-only safety plan uses the same position margin basis, contract rounding, and
// symbol rules as executeScaleInFlow. No exchange orders are submitted by this block.
$scaleInPlan = null;
$scaleInPlanPassed = false;
if (in_array($opt['stage'], ['scale-in-plan', 'scale-in'], true) && $blockers === []) {
    $scaleInPlan = [];
    $manager = app(ExchangeManager::class);
    $rules = app(ExchangeOrderRulesService::class);
    $metrics = app(BotPositionMetricsProjectionService::class);
    foreach ($targets as $target) {
        $account = $target->exchangeApiKey;
        $context = $bot->forExecutionTarget($target);
        $position = $context->activePosition()->first();
        $row = [
            'target_id' => (int) $target->id,
            'position_id' => $position?->id,
            'scale_percent' => (float) $opt['scale_percent'],
            'status' => 'blocked',
        ];
        try {
            if (!$position || strtolower((string) $position->type) !== 'long') {
                $blockers[] = 'scale_in_requires_existing_long_target_' . $target->id;
                $row['reason'] = 'local_long_position_missing';
                $scaleInPlan[] = $row;
                continue;
            }
            $adapter = $manager->forAccount($account);
            $response = $adapter->position($account, 'BTCUSDT');
            if (!is_array($response) || ($response['ok'] ?? false) !== true) {
                $blockers[] = 'exchange_position_query_failed_target_' . $target->id;
                $row['reason'] = 'position_query_failed';
                $scaleInPlan[] = $row;
                continue;
            }
            $normalized = NormalizedExchangeData::positionFromResponse($response);
            $exchangeQty = (float) ($normalized['quantity'] ?? 0);
            $localQty = (float) $position->contracts;
            if ($exchangeQty <= 0 || abs($exchangeQty - $localQty) > 0.00000001) {
                $blockers[] = 'exchange_position_mismatch_target_' . $target->id;
                $row['reason'] = 'exchange_quantity_does_not_match_local_long';
                $row['exchange_quantity'] = $exchangeQty;
                $row['local_quantity'] = $localQty;
                $scaleInPlan[] = $row;
                continue;
            }
            $price = (float) $adapter->latestPrice('BTCUSDT', ExchangeSettingsService::MODE_TESTNET);
            $symbolInfo = $adapter->symbolInfo('BTCUSDT', ExchangeSettingsService::MODE_TESTNET);
            if (!is_finite($price) || $price <= 0 || !is_array($symbolInfo) || empty($symbolInfo['filters'])) {
                $blockers[] = 'symbol_price_or_rules_missing_target_' . $target->id;
                $row['reason'] = 'invalid_price_or_rules';
                $scaleInPlan[] = $row;
                continue;
            }
            $basisMargin = $metrics->scaleInBasis($context, $position, $normalized, $price);
            $requestedMargin = round($basisMargin * ((float) $opt['scale_percent'] / 100), 8);
            $requestedNotional = $requestedMargin * max(1, (int) $context->leverage);
            $sizingContext = clone $context;
            $sizingContext->setAttribute('order_size', $requestedNotional);
            $quantity = (float) $rules->calculateOpenQuantity($sizingContext, (string) $price, $symbolInfo);
            $minNotional = $rules->minNotional($symbolInfo);
            $orderNotional = $quantity * $price;
            $totalExposureEstimate = $exchangeQty * $price + $orderNotional;
            $ruleError = $rules->quantityValidationMessage($sizingContext, (string) $price, $symbolInfo, $quantity);
            $filter = $rules->quantityFilter($symbolInfo);
            $row += [
                'status' => 'blocked',
                'market_price_usdt' => round($price, 4),
                'position_quantity' => $exchangeQty,
                'margin_basis_usdt' => round($basisMargin, 8),
                'requested_margin_usdt' => round($requestedMargin, 8),
                'requested_notional_usdt' => round($requestedNotional, 8),
                'rounded_order_quantity' => $quantity,
                'rounded_order_notional_usdt' => round($orderNotional, 8),
                'min_notional_usdt' => $minNotional,
                'min_quantity' => (float) ($filter['minQty'] ?? 0),
                'step_size' => (string) ($filter['stepSize'] ?? ''),
                'estimated_total_position_notional_usdt' => round($totalExposureEstimate, 8),
                'cap_usdt' => (float) $opt['notional_cap'],
            ];
            if ($requestedMargin <= 0 || $requestedNotional <= 0 || $quantity <= 0 || $ruleError !== null) {
                $blockers[] = 'scale_in_symbol_rule_rejected_target_' . $target->id;
                $row['reason'] = 'size_or_exchange_rule_rejected';
            } elseif ($minNotional > 0 && $orderNotional < $minNotional * 1.05) {
                // Extra cushion for price drift between preflight and order submission.
                $blockers[] = 'scale_in_min_notional_safety_buffer_target_' . $target->id;
                $row['reason'] = 'less_than_5pct_buffer_over_min_notional';
            } elseif ($totalExposureEstimate > (float) $opt['notional_cap'] + 0.00000001) {
                $blockers[] = 'scale_in_current_exposure_plus_order_exceeds_cap_target_' . $target->id;
                $row['reason'] = 'estimated_position_exposure_exceeds_cap';
            } else {
                $row['status'] = 'passed';
                $row['reason'] = null;
            }
            $scaleInPlan[] = $row;
        } catch (\Throwable $e) {
            // Deliberately do not export raw SDK messages, requests or headers.
            $blockers[] = 'scale_in_read_only_plan_exception_target_' . $target->id;
            $row['reason'] = 'read_only_adapter_exception';
            $row['exception_class'] = get_class($e);
            $scaleInPlan[] = $row;
        }
    }
    $scaleInPlanPassed = $blockers === []
        && count($scaleInPlan) === 2
        && count(array_filter($scaleInPlan, static fn (array $row) => ($row['status'] ?? '') === 'passed')) === 2;
}
if ($opt['stage'] === 'scale-in' && $scaleInPlanPassed) {
    // The 25% case requires a recent, operator-reviewed no-order plan, not just
    // a supplied approval string. Live prices and rules were checked again above.
    $planSnapshots = array_values(array_filter((array) ($data['snapshots'] ?? []),
        static fn ($r) => is_array($r) && ($r['stage'] ?? '') === 'demo-trade-scale-in-plan'
            && ($r['scale_in_plan_passed'] ?? false) === true
            && (float) ($r['scale_in_percentage'] ?? 0) === (float) $opt['scale_percent']
    ));
    $lastPlan = $planSnapshots === [] ? null : end($planSnapshots);
    $age = $lastPlan ? time() - (int) strtotime((string) ($lastPlan['captured_utc'] ?? '')) : PHP_INT_MAX;
    $plannedIds = array_map(static fn (array $r): int => (int) ($r['position_id'] ?? 0), (array) ($lastPlan['scale_in_plan'] ?? []));
    $currentIds = array_map(static fn (array $r): int => (int) ($r['position_id'] ?? 0), $scaleInPlan);
    if (!$lastPlan || $age < 0 || $age > 1800 || $plannedIds !== $currentIds) {
        $blockers[] = 'missing_expired_or_changed_scale_in_plan';
        $scaleInPlanPassed = false;
    }
}

// A manually staged process must not rely on green source-only tests as execution permission.
if ($mutation && $blockers !== []) {
    fwrite(STDERR, "BLOCKED: " . implode(', ', array_unique($blockers)) . "\n");
}

$safeResult = null;
$calledService = false;
$reference = 'demo-acceptance:' . $opt['run'] . ':' . $opt['stage'];
if ($mutation && $blockers === []) {
    $calledService = true;
    try {
        $service = app(BotOrderExecutionService::class);
        $result = match ($opt['stage']) {
            'open' => $service->executeManualOpen($bot, 'long', \App\Models\BotHistory::SOURCE_MANUAL, null, $reference),
            'scale-in' => $service->executeManualScaleIn($bot, $reference, (float) $opt['scale_percent']),
            'close' => $service->executeManualClose($bot, false, $reference),
        };
        $safeResult = [
            'status' => in_array($result['status'] ?? '', ['success', 'pending', 'failed', 'ignored'], true) ? $result['status'] : 'unknown',
            'targets' => array_map(static fn ($r) => [
                'target_id' => (int) ($r['bot_execution_target_id'] ?? 0),
                'status' => in_array($r['status'] ?? '', ['success', 'pending', 'failed', 'ignored'], true) ? $r['status'] : 'unknown',
            ], array_filter((array) ($result['target_results'] ?? []), 'is_array')),
        ];
    } catch (\Throwable $e) {
        $safeResult = ['status' => 'exception', 'exception_class' => get_class($e)];
    }
}

$after = [];
foreach ($targets as $target) {
    $position = $bot->forExecutionTarget($target)->activePosition()->first();
    $after[] = [
        'target_id' => (int) $target->id,
        'active_position_id' => $position?->id,
        'contracts' => $position ? (float) $position->contracts : null,
        'entry_price' => $position ? (float) $position->price_entry : null,
        'last_order' => ($order = BotOrderExecution::query()->where('bot_id', 7)->where('bot_execution_target_id', $target->id)->latest('id')->first()) ? [
            'id' => (int) $order->id,
            'status' => (string) $order->status,
            'requested_quantity' => (float) $order->requested_quantity,
            'completed_at' => $order->completed_at?->toIso8601String(),
        ] : null,
        'last_scale_in' => ($scale = BotScaleInExecution::query()->where('bot_id', 7)->where('bot_execution_target_id', $target->id)->latest('id')->first()) ? [
            'id' => (int) $scale->id,
            'status' => (string) $scale->status,
            'filled_quantity' => (float) $scale->filled_quantity,
        ] : null,
    ];
}

$record = [
    'stage' => 'demo-trade-' . $opt['stage'],
    'captured_utc' => gmdate('c'),
    'orders_may_have_been_submitted' => $calledService,
    'orders_submitted_by_this_script' => $calledService ? 'possible_via_existing_service' : 'none',
    'context_sizing_verified' => $contextsMatch,
    'configured_target_contexts' => $contextRows,
    'unfinished_records' => [
        'durable_orders' => $unfinishedOrders,
        'scale_ins' => $unfinishedScaleIns,
        'webhook_events' => $unfinishedWebhooks,
        'scheduled_actions' => $unfinishedSchedules,
    ],
    'blockers' => array_values(array_unique($blockers)),
    'scale_in_percentage' => in_array($opt['stage'], ['scale-in-plan', 'scale-in'], true) ? (float) $opt['scale_percent'] : null,
    'scale_in_plan' => $scaleInPlan,
    'scale_in_plan_passed' => $scaleInPlanPassed,
    'result' => $safeResult,
    'after_local_targets' => $after,
    'exchange_positions_independently_reverified' => false,
    'regular_and_conditional_orders_independently_reverified' => false,
    'readiness_status' => 'NOT_CERTIFIED',
];
$data['snapshots'][] = $record;
if ($calledService) {
    $data['demo_execution_attempted'] = true;
    $data['mode'] = 'READ_ONLY_EVIDENCE_WITH_EXPLICIT_DEMO_TRADE_ATTEMPTS';
}
$encoded = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
if (file_put_contents($report, $encoded . PHP_EOL, LOCK_EX) === false) {
    abortRun('REPORT_FAILURE', 'Unable to save evidence file. Check the exchange dashboards before retrying any action.');
}
echo json_encode([
    'stage' => $opt['stage'],
    'run_id' => $opt['run'],
    'sizing_matches' => $contextsMatch,
    'blockers' => $record['blockers'],
    'results' => $safeResult,
    'scale_in_plan_passed' => $scaleInPlanPassed,
    'scale_in_plan' => $scaleInPlan,
    'local_positions_after' => array_map(static fn ($r) => ['target_id' => $r['target_id'], 'active_position_id' => $r['active_position_id']], $after),
    'report' => $report,
    'next_step' => $calledService ? 'Inspect live DEMO account positions/orders; do not blindly retry.' : 'Review blockers; no order sent.',
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL;
exit(($opt['stage'] === 'scale-in-plan' && !$scaleInPlanPassed) || ($mutation && (!$calledService || ($safeResult['status'] ?? '') !== 'success'
    || count(array_filter($safeResult['targets'] ?? [], static fn ($r) => $r['status'] === 'success')) !== 2)) ? 4 : 0);
