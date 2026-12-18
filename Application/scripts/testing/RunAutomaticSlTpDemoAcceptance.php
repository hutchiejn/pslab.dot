<?php
/**
 * Finite, supervised DEMO-only SL/TP trial using the ordinary production services.
 *
 * Read-only default: --stage=preflight (local DB/config/endpoint validation only).
 * Read-only exchange GET: --stage=observe --reason=... --positions=9:ID,10:ID
 * Explicitly approved execution: --stage=monitor --reason=... --positions=...
 *     --approve=DEMO_STOP_LOSS_BOT7|DEMO_TAKE_PROFIT_BOT7
 *     --duration-seconds=300 --interval-seconds=30
 *     --confirm-orders-clear=YES_BOTH_EXCHANGES
 *     --confirm-workers-stopped=YES_LOCAL_AND_REMOTE
 *
 * WARNING: monitor CAN CLOSE real DEMO exchange positions. Never run without
 * fresh human approval, no concurrent workers/schedulers, verified flat order
 * inventory, and independent exchange-dashboard verification afterward.
 *
 * Does not OPEN, Scale-In, submit webhook/scheduled events, spawn workers,
 * dispatch jobs, create isolated claims, or modify the always-deny authority.
 */

declare(strict_types=1);

use App\Models\Bot;
use App\Models\BotExecutionTarget;
use App\Models\BotOrderExecution;
use App\Models\BotPosition;
use App\Models\BotScaleInExecution;
use App\Models\BotWebhookEvent;
use App\Models\BotScheduledAction;
use App\Services\Exchanges\Contracts\VerifiesTestnetEndpoint;
use App\Services\Exchanges\ExchangeManager;
use App\Services\Exchanges\ExchangeSettingsService;
use App\Services\TradingBots\BotMarketPriceService;
use App\Services\TradingBots\BotOrderExecutionService;
use App\Services\TradingBots\BotSlTpService;
use App\Services\TradingBots\SlTpDemoAcceptanceOptions;
use App\Services\TradingBots\SlTpExecutionIsolation;
use App\Services\TradingBots\SlTpIsolationDeploymentInventory;
use Illuminate\Contracts\Console\Kernel;

function denyDemo(string $code, string $message): never
{
    fwrite(STDERR, json_encode(['status' => 'blocked', 'code' => $code, 'message' => $message], JSON_PRETTY_PRINT) . PHP_EOL);
    exit(3);
}

function emitDemo(array $report): void
{
    echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL;
}

$root = dirname(__DIR__, 2);
if (!is_file($root . '/vendor/autoload.php') || !is_file($root . '/bootstrap/app.php')) {
    denyDemo('missing_runtime', 'The application dependencies and bootstrap are required.');
}
require $root . '/vendor/autoload.php';
$app = require $root . '/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

try {
    $options = SlTpDemoAcceptanceOptions::parse(array_slice($argv, 1));
} catch (\Throwable $exception) {
    denyDemo('invalid_options', $exception->getMessage());
}
$stage = $options['stage'];

// Reuse the strict local environment boundary from the existing manual DEMO runner.
if (app()->environment('production')
    || !in_array((string) config('app.env'), ['local', 'testing', 'testnet', 'development'], true)) {
    denyDemo('environment', 'Only an explicitly non-production Laravel application is eligible.');
}
$db = (array) config('database.connections.' . config('database.default'), []);
if (($db['driver'] ?? '') !== 'sqlite'
    && !in_array(strtolower((string) ($db['host'] ?? '')), ['127.0.0.1', 'localhost', '::1'], true)) {
    denyDemo('database', 'The configured database must be local.');
}

$isolation = app(SlTpExecutionIsolation::class);
$inventory = app(SlTpIsolationDeploymentInventory::class);
$exchanges = app(ExchangeManager::class);
$settings = app(ExchangeSettingsService::class);
$prices = app(BotMarketPriceService::class);
$slTp = app(BotSlTpService::class);
$orders = app(BotOrderExecutionService::class);
$expectedPositions = $options['positions'] ?? [];

/**
 * Recheck ALL targets before every possible mutation. No fixed fake price,
 * guessed position identity, unapproved exchange account, or LIVE fallback.
 */
$snapshot = static function (array $completed = []) use (
    $stage, $isolation, $inventory, $exchanges, $settings, $slTp, $expectedPositions
): array {
    $status = $inventory->inspect();
    if (($status['inventory_clear'] ?? false) !== true || ($status['blockers'] ?? []) !== []) {
        throw new DomainException('Isolation claims, durable intents, or recovery inventory are not clear.');
    }

    $bot = Bot::with(['executionTargets.exchangeApiKey.exchange'])->find(7);
    if (!$bot instanceof Bot || strtoupper(trim((string) $bot->symbol)) !== 'BTCUSDT') {
        throw new DomainException('Expected BTCUSDT bot 7 is missing.');
    }
    $isolation->assertBot($bot);
    if ((string) $bot->position_sync_state !== 'ready') {
        throw new DomainException('The logical bot is not position-sync ready.');
    }
    if ($bot->childBots()->where('status', true)->exists() || $bot->activeCopiers()->exists()) {
        throw new DomainException('Child bots or copiers could create uncontrolled fan-out.');
    }

    $targetIds = $bot->executionTargets->pluck('id')->map(static fn ($id): int => (int) $id)->sort()->values()->all();
    if ($targetIds !== [9, 10]) {
        throw new DomainException('Exactly execution targets 9 and 10 must belong to bot 7.');
    }
    foreach ([BotOrderExecution::class => ['prepared', 'submitted', 'exchange_fulfilled', 'unknown'],
        BotScaleInExecution::class => ['prepared', 'submitted', 'unknown'],
        BotWebhookEvent::class => ['pending', 'processing'],
        BotScheduledAction::class => ['pending', 'executing'],
    ] as $model => $blockedStatuses) {
        if ($model::query()->where('bot_id', 7)->whereIn('status', $blockedStatuses)->exists()) {
            throw new DomainException('Unresolved orders, webhook events, scheduled actions, or scale-ins remain.');
        }
    }

    $rows = [];
    foreach ($bot->executionTargets->sortBy('id') as $target) {
        $id = (int) $target->id;
        $isolation->assertTarget($target);
        if ((string) $target->position_sync_state !== 'ready') {
            throw new DomainException('One execution target is not position-sync ready.');
        }
        $account = $target->exchangeApiKey;
        $exchange = $account?->exchange;
        if (!$account || !$exchange) {
            throw new DomainException('Exchange metadata is incomplete.');
        }
        $isolation->assertAccount($id, $account, $exchange);
        if (!$account->allowsSymbol('BTCUSDT')
            || !$settings->canExecuteInMode($account, ExchangeSettingsService::MODE_TESTNET)) {
            throw new DomainException('An account cannot trade BTCUSDT on the approved DEMO mode.');
        }
        $adapter = $exchanges->forAccount($account);
        if (!$adapter instanceof VerifiesTestnetEndpoint) {
            throw new DomainException('An exchange adapter cannot verify its DEMO HTTP endpoint.');
        }
        $adapter->assertTestnetEndpoint($account);

        $context = $bot->forExecutionTarget($target);
        $position = $context->activePosition()->first();
        $expected = (int) ($expectedPositions[$id] ?? 0);
        if ($stage !== 'preflight' && $expected <= 0) {
            throw new DomainException('Both exact active position IDs are required.');
        }
        if (isset($completed[$id])) {
            // An accepted CLOSE must stay closed and cannot silently become a replacement position.
            $original = BotPosition::query()->find($expected);
            if ($position !== null || !$original || $original->price_exit === null || $original->close_source === null) {
                throw new DomainException('A completed target was reopened or its local close is not final.');
            }
            $rows[$id] = ['target_id' => $id, 'position_id' => $expected, 'completed' => true];
            continue;
        }
        if (!$position) {
            if ($stage === 'preflight') {
                $rows[$id] = ['target_id' => $id, 'position_id' => null, 'configuration' => null];
                continue;
            }
            throw new DomainException('A required active position is missing or was already closed.');
        }
        $isolation->assertPosition($id, $position, (int) $position->getKey());
        if ($stage !== 'preflight' && (int) $position->id !== $expected) {
            throw new DomainException('A target position was replaced or the exact operator-approved ID differs.');
        }
        $isolation->assertOrdinaryMutationAllowed($context, $position);
        $effective = $slTp->resolveEffectiveConfiguration($context, $position);
        $rows[$id] = [
            'target_id' => $id,
            'exchange' => (string) $exchange->driverKey(),
            'account_id' => (int) $account->id,
            'position_id' => (int) $position->id,
            'position_type' => (string) $position->type,
            'effective_sltp' => $effective,
            'completed' => false,
            'context' => $context,
            'position' => $position,
        ];
    }
    return $rows;
};

try {
    $initial = $snapshot();
    $brief = static function (array $rows): array {
        return array_map(static function (array $row): array {
            unset($row['context'], $row['position']);
            return $row;
        }, array_values($rows));
    };
    if ($stage === 'preflight') {
        emitDemo([
            'stage' => 'preflight', 'status' => 'scope_validated_not_trading_authorized',
            'exchange_queried' => false, 'orders_submitted' => false,
            'targets' => $brief($initial),
            'manual_exchange_positions_and_all_open_orders_verification' => 'required',
            'worker_scheduler_check' => 'required_independently',
        ]);
        exit(0);
    }

    $reason = $options['reason'];
    foreach ($initial as $row) {
        $effective = $row['effective_sltp'] ?? null;
        $type = $effective[$reason . '_type'] ?? null;
        // fixed_usdt is permitted ONLY for read-only observation. The
        // order-capable monitor keeps its narrower original authorization.
        $allowedTypes = $stage === 'observe'
            ? ['percentage', 'target_price', 'fixed_usdt']
            : ['percentage', 'target_price'];
        if (!in_array($type, $allowedTypes, true)
            || !is_numeric($effective[$reason . '_value'] ?? null)
            || (float) $effective[$reason . '_value'] <= 0) {
            throw new DomainException('Both positions require a valid enabled rule for the requested observation/monitoring reason.');
        }
        // We specifically do not use an acceptance path that requires legacy
        // tracked native-protection cancellation or order-rule side effects.
        $rawNative = $row['position']->getAttribute('native_protection');
        if ($rawNative !== null && $rawNative !== '' && $rawNative !== []
            && $rawNative !== '{}' && $rawNative !== '[]') {
            throw new DomainException('Tracked or ambiguous legacy native protection requires separate cleanup.');
        }
    }

    if ($stage === 'observe') {
        $observations = [];
        foreach ($initial as $id => $row) {
            $price = $prices->currentPrice($row['context']); // DEMO price GET only
            $trigger = $slTp->resolveIsolatedCloseReasonForPrice($row['context'], $row['position'], $price);
            $position = $row['position'];
            $entry = (float) $position->price_entry;
            $quantity = (float) $position->contracts;
            $isLong = in_array(strtolower((string) $position->side), ['buy', 'long'], true);
            $grossPnl = ($isLong ? $price - $entry : $entry - $price) * $quantity;
            $observations[] = [
                'target_id' => $id, 'position_id' => $row['position_id'],
                'market_price' => $price,
                'entry_price' => $entry, 'contracts' => $quantity,
                'stop_loss_trigger_price' => $slTp->calculateSlTriggerPrice($row['context'], $position),
                'take_profit_trigger_price' => $slTp->calculateTpTriggerPrice($row['context'], $position),
                'gross_unrealized_pnl_usdt' => round($grossPnl, 8),
                'trigger' => $trigger,
                'matches_requested_reason' => $trigger === $reason,
            ];
        }
        emitDemo([
            'stage' => 'observe', 'status' => 'read_only_observation',
            'exchange_price_get' => true, 'orders_submitted' => false,
            'reason' => $reason, 'observations' => $observations,
        ]);
        exit(0);
    }

    // Only the exact approved --stage=monitor request can reach this point.
    // There are no background jobs, retries, fake trigger prices, or global workers.
    // Persist an audit record BEFORE any exchange CLOSE can occur. An abrupt
    // process exit must leave evidence of a started but unverified trial.
    $dir = $root . '/storage/app/testing/sltp-demo-acceptance';
    if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) {
        throw new DomainException('Unable to create durable operator review directory.');
    }
    $filename = $dir . '/sltp-demo-' . gmdate('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '.json';
    $deadline = microtime(true) + $options['duration_seconds'];
    $outcomes = [9 => 'waiting', 10 => 'waiting'];
    $completed = [];
    $events = [];
    $cycle = 0;
    $save = static function (string $status) use ($filename, $reason, $expectedPositions, &$outcomes, &$events): void {
        $currentReport = [
            'purpose' => 'guarded_ordinary_sltp_demo_acceptance',
            'stage' => 'monitor', 'bot_id' => 7, 'reason' => $reason,
            'expected_positions' => $expectedPositions,
            'status' => $status,
            'target_outcomes' => $outcomes,
            'events' => $events,
            'real_exchange_flat_and_open_orders_check' => 'required_on_both_exchanges',
            'production_certified' => false,
        ];
        if (file_put_contents($filename, json_encode($currentReport, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX) === false) {
            throw new DomainException('Unable to persist DEMO operator audit evidence.');
        }
    };
    $save('started_not_authorized_for_live');
    do {
        $cycle++;
        $current = $snapshot($completed);
        foreach ($current as $id => $row) {
            if (isset($completed[$id]) || $outcomes[$id] !== 'waiting') {
                continue;
            }
            try {
                $price = $prices->currentPrice($row['context']); // Fresh real DEMO market price
                $trigger = $slTp->resolveIsolatedCloseReasonForPrice($row['context'], $row['position'], $price);
                $events[] = [
                    'cycle' => $cycle, 'target_id' => $id, 'position_id' => $row['position_id'],
                    'price' => $price, 'trigger' => $trigger,
                ];
                if ($trigger === null) {
                    continue;
                }
                if ($trigger !== $reason) {
                    $outcomes[$id] = 'blocked_other_reason_triggered';
                    continue;
                }
                // Re-read all approved identities before touching the existing
                // production reconciliation/CLOSE service. Fail on replacement.
                $save('trigger_detected_preparing_exchange_reconciliation');
                $verified = $snapshot($completed);
                $verifiedRow = $verified[$id];
                if ((int) $verifiedRow['position_id'] !== (int) $row['position_id']) {
                    throw new DomainException('The triggered position was replaced before evaluation.');
                }
                $state = $orders->reconcileAuthoritativeOpenPosition($verifiedRow['context'], (int) $row['position_id']);
                if (($state['status'] ?? null) !== 'open') {
                    $outcomes[$id] = 'blocked_exchange_reconciliation_not_open';
                    continue;
                }
                $verifiedRow['context']->unsetRelation('activePosition');
                $position = $verifiedRow['context']->activePosition()->first();
                if (!$position || (int) $position->id !== (int) $row['position_id']) {
                    throw new DomainException('Reconciliation changed the monitored position.');
                }
                // Existing ordinary production service: not the isolated, mock-only continuation.
                $save('close_service_entry_in_progress_operator_recovery_if_interrupted');
                $confirmed = $slTp->evaluateSlTpWithPrice($verifiedRow['context'], $price);
                $closeOutcome = $slTp->lastCloseOutcome();
                $events[] = [
                    'cycle' => $cycle, 'target_id' => $id,
                    'close_outcome' => $closeOutcome['status'] ?? 'no_close_result',
                ];
                if ($confirmed && ($closeOutcome['status'] ?? null) === 'close_completed') {
                    $positionAfter = BotPosition::query()->find($row['position_id']);
                    if (!$positionAfter || $positionAfter->price_exit === null || $positionAfter->close_source === null) {
                        $outcomes[$id] = 'blocked_missing_local_finalization';
                    } else {
                        $completed[$id] = true;
                        $outcomes[$id] = 'local_close_confirmed_exchange_dashboard_verification_required';
                    }
                } else {
                    // Pending/unknown must be recovered by the existing durable
                    // path; never resubmit or claim success from this monitor.
                    $outcomes[$id] = 'blocked_unconfirmed_close_review_required';
                }
            } catch (\Throwable $exception) {
                $outcomes[$id] = 'blocked_target_error_operator_review_required';
                $events[] = ['cycle' => $cycle, 'target_id' => $id, 'error_type' => get_class($exception)];
            }
        }
        $save('monitoring_or_operator_review_required');
        if (!in_array('waiting', $outcomes, true)) {
            break;
        }
        $remaining = $deadline - microtime(true);
        if ($remaining <= 0) {
            break;
        }
        sleep((int) min($options['interval_seconds'], max(1, ceil($remaining))));
    } while (microtime(true) <= $deadline);

    $allDone = count($completed) === 2;
    $report = [
        'purpose' => 'guarded_ordinary_sltp_demo_acceptance',
        'stage' => 'monitor', 'bot_id' => 7, 'reason' => $reason,
        'expected_positions' => $expectedPositions,
        'status' => $allDone ? 'local_close_confirmed_independent_exchange_verification_required' : 'incomplete_operator_review_required',
        'target_outcomes' => $outcomes,
        'events' => $events,
        'real_exchange_flat_and_open_orders_check' => 'required_on_both_exchanges',
        'production_certified' => false,
    ];
    $save($report['status']);
    $report['report_file'] = $filename;
    emitDemo($report);
    exit($allDone ? 0 : 2);
} catch (\Throwable $exception) {
    // Do not print raw exchange responses, orders, or potentially sensitive exception messages.
    denyDemo('acceptance_gate_failed', 'Acceptance stopped. No further actions authorized. Failure type: ' . get_class($exception));
}
