<?php
/**
 * Position-bound, local-DB-only DEMO readiness report.
 *
 * Usage: php scripts/testing/InspectExistingSlTpDemoScope.php --positions=9:97,10:98
 * No HTTP calls, writes, dispatch, workers, scheduler ticks, or order submission.
 * Does not confer trading authority regardless of readiness outcome.
 */
declare(strict_types=1);

use App\Models\Bot;
use App\Models\BotExecutionTarget;
use App\Services\TradingBots\BotSlTpService;
use PScriptLab\Testing\Support\ExistingDemoPositionScope;
use App\Services\TradingBots\SlTpIsolationDeploymentInventory;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

function printReadiness(array $report, int $code): never
{
    echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE) . PHP_EOL;
    exit($code);
}

if (array_slice($argv, 1) !== ['--positions=9:97,10:98']) {
    printReadiness([
        'status' => 'blocked',
        'message' => 'Only --positions=9:97,10:98 is supported; no trading action was attempted.',
        'execution_authorized' => false,
    ], 2);
}

$root = dirname(__DIR__, 2);
if (!is_file($root . '/vendor/autoload.php') || !is_file($root . '/bootstrap/app.php')) {
    printReadiness(['status' => 'blocked', 'reason' => 'Laravel dependencies unavailable'], 2);
}
require_once __DIR__ . '/Support/ExistingDemoPositionScope.php';
require $root . '/vendor/autoload.php';
$app = require $root . '/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

try {
    if (app()->environment('production')
        || !in_array((string) config('app.env'), ['local', 'testing', 'testnet', 'development'], true)) {
        throw new RuntimeException('This diagnostic requires a non-production Laravel environment.');
    }
    $dbConfig = (array) config('database.connections.' . config('database.default'), []);
    if (($dbConfig['driver'] ?? '') !== 'sqlite'
        && !in_array(strtolower((string) ($dbConfig['host'] ?? '')), ['localhost', '127.0.0.1', '::1'], true)) {
        throw new RuntimeException('Only local database hosts are allowed for this diagnostic.');
    }

    $bot = Bot::query()->findOrFail(ExistingDemoPositionScope::BOT_ID);
    $targets = BotExecutionTarget::with(['exchangeApiKey.exchange', 'activePosition'])
        ->whereIn('id', [9, 10])->orderBy('id')->get();
    $positionRules = app(BotSlTpService::class);
    $rows = [];
    foreach ($targets as $target) {
        $account = $target->exchangeApiKey;
        $position = $target->activePosition;
        $ctx = $bot->forExecutionTarget($target);
        $native = $position?->native_protection;
        $rows[$target->id] = [
            'target_id' => (int) $target->id,
            'bot_id' => (int) $target->bot_id,
            'account_id' => $account ? (int) $account->id : null,
            'driver' => $account?->exchange?->driverKey(),
            'market_type' => $account?->exchange?->marketType(),
            'account_is_live' => $account ? (bool) $account->is_live : null,
            'enabled' => (bool) $target->enabled,
            'position_sync_state' => $target->position_sync_state,
            'position_id' => $position?->id,
            'active_position_id' => $position?->id,
            'position_bot_id' => $position?->bot_id,
            'position_target_id' => $position?->bot_execution_target_id,
            'side' => $position?->side,
            'type' => $position?->type,
            'contracts' => $position?->contracts,
            'price_entry' => $position?->price_entry,
            'price_exit' => $position?->price_exit,
            'close_source' => $position?->close_source,
            'native_protection_present' => $native !== null && $native !== '' && $native !== []
                && $native !== '{}' && $native !== '[]',
            'effective_sltp' => $position === null
                ? null : $positionRules->resolveEffectiveConfiguration($ctx, $position),
            // Derived from the SAME production calculator; no parallel
            // arithmetic and no exchange requests or order submissions.
            'trigger_prices' => $position === null ? null : [
                'stop_loss' => $positionRules->calculateSlTriggerPrice($ctx, $position),
                'take_profit' => $positionRules->calculateTpTriggerPrice($ctx, $position),
            ],
        ];
    }

    $queueRows = DB::table('jobs')->get(['id', 'queue', 'payload']);
    $queueClasses = [];
    $queueSafe = true;
    foreach ($queueRows as $job) {
        $payload = json_decode((string) $job->payload, true);
        $jobClass = is_array($payload) ? ($payload['displayName'] ?? null) : null;
        // Only Telescope housekeeping jobs may be present on this shared queue.
        // A reserved/unknown job still blocks scope readiness.
        if ($job->queue !== 'default'
            || $jobClass !== 'Laravel\\Telescope\\Jobs\\ProcessPendingUpdates') {
            $queueSafe = false;
        }
        $queueClasses[] = [
            'id' => (int) $job->id,
            'queue' => (string) $job->queue,
            'class' => is_string($jobClass) && strlen($jobClass) < 200 ? $jobClass : 'unknown',
        ];
    }

    $inventory = app(SlTpIsolationDeploymentInventory::class)->inspect();
    $report = ExistingDemoPositionScope::assess([
        'bot' => [
            'id' => (int) $bot->id,
            'symbol' => $bot->symbol,
            'status' => (bool) $bot->status,
            'is_live' => (bool) $bot->is_live,
            'is_child_bot' => (bool) $bot->is_child_bot,
            'sl_tp_active' => (bool) $bot->sl_tp_active,
            'position_sync_state' => $bot->position_sync_state,
            'execution_target_ids' => $bot->executionTargets()->orderBy('id')->pluck('id')->map(static fn ($id): int => (int) $id)->all(),
            'active_child_count' => $bot->childBots()->where('status', true)->count(),
            'active_copier_count' => $bot->activeCopiers()->count(),
        ],
        'targets' => $rows,
        'inventory_clear' => ($inventory['inventory_clear'] ?? false) === true,
        'jobs_classes_safe' => $queueSafe,
    ]);
    $report['local_queue_summary'] = $queueClasses;
    $report['exchange_state_checked'] = false;
    $report['worker_processes_checked'] = false;
    $report['status'] = $report['local_scope_checks_passed']
        ? 'local_only_checks_passed_execution_denied'
        : 'blocked_execution_denied';
    printReadiness($report, $report['local_scope_checks_passed'] ? 0 : 3);
} catch (Throwable $e) {
    printReadiness([
        'status' => 'blocked_execution_denied',
        'reason' => 'Local readiness inspection failed',
        'exception_type' => get_class($e),
        'exchange_state_checked' => false,
        'execution_authorized' => false,
        'orders_submitted' => false,
    ], 3);
}
