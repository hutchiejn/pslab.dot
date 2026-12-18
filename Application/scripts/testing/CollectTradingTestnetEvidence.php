<?php
/**
 * Read-only, allow-listed TESTNET acceptance evidence collector.
 *
 * Examples (from Application/):
 *   php scripts/testing/CollectTradingTestnetEvidence.php --stage=preflight
 *   php scripts/testing/CollectTradingTestnetEvidence.php --stage=after-open --run=RUN_ID
 *   php scripts/testing/CollectTradingTestnetEvidence.php --stage=after-open --run=RUN_ID --query-positions --bitget-demo-confirmed
 *
 * Never places orders, starts workers, dispatches jobs, runs scheduling, or mutates DB records.
 * Optional exchange query delegates to the repository's existing read-only inspector.
 */
declare(strict_types=1);

use App\Models\Bot;
use App\Models\BotExecutionTarget;
use App\Models\Exchange;
use App\Models\ExchangeApiKey;
use App\Services\TradingBots\SlTpExecutionIsolation;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

$applicationRoot = dirname(__DIR__, 2);
$vendor = $applicationRoot . '/vendor/autoload.php';
$bootstrap = $applicationRoot . '/bootstrap/app.php';
if (!is_file($vendor) || !is_file($bootstrap)) {
    fwrite(STDERR, "Missing Application bootstrap. Run in the installed Laravel Application directory.\n");
    exit(2);
}

// Parse before boot; no arbitrary command, bot ID, account ID or file path accepted.
$options = ['stage' => 'preflight', 'run' => '', 'query_positions' => false, 'bitget_demo_confirmed' => false];
$stages = ['preflight', 'after-open', 'after-scale-in', 'after-sl', 'after-tp', 'after-scheduling', 'after-reconciliation', 'final'];
foreach (array_slice($argv, 1) as $arg) {
    if (str_starts_with($arg, '--stage=')) {
        $options['stage'] = substr($arg, 8);
    } elseif (str_starts_with($arg, '--run=')) {
        $options['run'] = substr($arg, 6);
    } elseif ($arg === '--query-positions') {
        $options['query_positions'] = true;
    } elseif ($arg === '--bitget-demo-confirmed') {
        $options['bitget_demo_confirmed'] = true;
    } else {
        fwrite(STDERR, "Unrecognized option. No operation performed.\n");
        exit(2);
    }
}
if (!in_array($options['stage'], $stages, true)
    || ($options['run'] !== '' && preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]{7,63}$/D', $options['run']) !== 1)
    || ($options['query_positions'] && !$options['bitget_demo_confirmed'])
    || ($options['bitget_demo_confirmed'] && !$options['query_positions'])) {
    fwrite(STDERR, "Invalid stage/run or missing explicit Bitget DEMO confirmation for authenticated position GET.\n");
    exit(2);
}

require $vendor;
$app = require $bootstrap;
$app->make(Kernel::class)->bootstrap();

// Enforce local-only and never inspect a configured production environment.
if (app()->environment('production')) {
    fwrite(STDERR, "BLOCKED: Production application environment. No database was queried.\n");
    exit(3);
}
$connectionName = (string) config('database.default');
$connection = (array) config('database.connections.' . $connectionName, []);
$dbDriver = (string) ($connection['driver'] ?? '');
$dbHost = (string) ($connection['host'] ?? '');
if ($dbDriver !== 'sqlite'
    && !in_array(strtolower($dbHost), ['localhost', '127.0.0.1', '::1'], true)) {
    fwrite(STDERR, "BLOCKED: Database host is not local. No database was queried.\n");
    exit(3);
}

$reportFolder = $applicationRoot . '/storage/app/testing/testnet-acceptance';
if (!is_dir($reportFolder) && !mkdir($reportFolder, 0700, true) && !is_dir($reportFolder)) {
    fwrite(STDERR, "Could not create local report directory.\n");
    exit(2);
}
$run = $options['run'] !== '' ? $options['run'] : 'testnet-' . gmdate('Ymd-His') . '-' . bin2hex(random_bytes(4));
$reportFile = $reportFolder . '/' . $run . '.json';

/** Projection: Never hydrate arbitrary model-to-array or copy raw exchange payloads. */
function publicRows(string $table, array $columns, int $botId, int $limit = 30): array
{
    if (!Schema::hasTable($table)) {
        return ['status' => 'missing_table', 'rows' => []];
    }
    $selected = array_values(array_filter($columns, static fn (string $column): bool => Schema::hasColumn($table, $column)));
    if (!in_array('bot_id', $selected, true)) {
        return ['status' => 'missing_bot_id', 'rows' => []];
    }
    $query = DB::table($table)->where('bot_id', $botId)->select($selected);
    if (Schema::hasColumn($table, 'id')) {
        $query->orderByDesc('id');
    }
    $rows = $query->limit($limit)->get()->map(static fn ($row): array => (array) $row)->all();
    return ['status' => 'sample_only', 'limit' => $limit, 'rows' => $rows];
}

function positionSampleViaExistingInspector(string $applicationRoot): array
{
    $inspector = $applicationRoot . '/scripts/testing/InspectSlTpTestnetExchangePositions.php';
    if (!is_file($inspector) || !function_exists('proc_open')) {
        return ['status' => 'unavailable', 'reason' => 'inspector_or_subprocess_unavailable'];
    }
    // Fixed subprocess argv, no shell input, credentials or user command strings.
    $cmd = [PHP_BINARY, $inspector, '--query-positions', '--bitget-demo-confirmed'];
    $pipes = [];
    $process = @proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $applicationRoot);
    if (!is_resource($process)) {
        return ['status' => 'unavailable', 'reason' => 'read_only_subprocess_could_not_start'];
    }
    fclose($pipes[0]);
    $output = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    // Never copy stderr: adapter/HTTP exceptions can accidentally contain secrets.
    stream_get_contents($pipes[2]);
    fclose($pipes[2]);
    $exit = proc_close($process);
    $data = json_decode((string) $output, true);
    if (!is_array($data)) {
        return ['status' => 'unavailable', 'reason' => 'invalid_inspector_output', 'exit_code' => $exit];
    }
    $results = [];
    foreach (($data['targets'] ?? []) as $target) {
        if (!is_array($target)) continue;
        $diagnostic = (array) ($target['binance_diagnostic'] ?? []);
        $results[] = [
            'target_id' => (int) ($target['target_id'] ?? 0),
            'driver' => (string) ($target['driver'] ?? ''),
            'position_get' => (string) ($target['position_get'] ?? 'unknown'),
            'sample_quantity' => is_numeric($target['reported_symbol_quantity_sample'] ?? null)
                ? (float) $target['reported_symbol_quantity_sample'] : null,
            'http_status' => is_int($diagnostic['http_status'] ?? null) ? $diagnostic['http_status'] : null,
            'position_row_count' => $diagnostic['returned_position_row_count'] ?? null,
            'matching_symbol_rows' => $diagnostic['matching_symbol_row_count'] ?? null,
            'category' => $diagnostic['category'] ?? null,
        ];
    }
    return [
        'status' => (string) ($data['status'] ?? 'unknown'),
        'process_exit_code' => $exit,
        'all_positions_verified' => false,
        'all_open_orders_verified' => false,
        'response_headers_captured' => false,
        'note' => 'Only the existing approved read-only adapter position() GET. Samples do not establish flatness, hedge-side coverage, or zero open orders.',
        'targets' => $results,
    ];
}

$stageRecord = [
    'stage' => $options['stage'],
    'captured_utc' => gmdate('c'),
    'source' => 'local Laravel bootstrap (same models used by Tinker)',
    'database_queried' => false,
    'exchange_position_sample_requested' => $options['query_positions'],
    'orders_submitted' => false,
    'workers_started' => false,
    'schedule_triggered' => false,
    'read_only' => true,
    'warnings' => [],
];
$blocking = [];
try {
    // Bound to the exact historical Phase 13 scope, not user-provided IDs.
    $botId = SlTpExecutionIsolation::BOT_ID;
    $approved = app(SlTpExecutionIsolation::class)->approvedTargets();
    if ((int) $botId !== 7 || array_map('intval', array_keys($approved)) !== [9, 10]) {
        throw new RuntimeException('Approved scope differs from the documented bot/target set.');
    }
    $bot = Bot::query()->findOrFail($botId);
    $stageRecord['database_queried'] = true;
    $stageRecord['effective_allocation_editing_gate_enabled'] = (bool) config('trading_bots.execution_target_allocation_editing_enabled', false);
    if ($stageRecord['effective_allocation_editing_gate_enabled']) $blocking[] = 'ALLOCATION_EDITING_GATE_ENABLED';
    if ((bool) $bot->is_live) $blocking[] = 'BOT_IS_LIVE';
    if (strtoupper((string) $bot->symbol) !== 'BTCUSDT') $blocking[] = 'SYMBOL_NOT_BTCUSDT';
    $stageRecord['bot'] = [
        'id' => (int) $bot->id,
        'symbol' => (string) $bot->symbol,
        'is_live' => (bool) $bot->is_live,
        'enabled' => (bool) $bot->status,
        'position_sync_state' => (string) ($bot->position_sync_state ?? ''),
        'sl_tp_active' => (bool) $bot->sl_tp_active,
        'stop_loss_type' => (string) ($bot->stop_loss_type ?? ''),
        'take_profit_type' => (string) ($bot->take_profit_type ?? ''),
        'scale_in_enabled' => (bool) $bot->scale_in_enabled,
        'leverage' => (int) $bot->leverage,
    ];
    $stageRecord['targets'] = [];
    foreach ($approved as $targetId => $expected) {
        $target = BotExecutionTarget::query()->find((int) $targetId);
        $account = ExchangeApiKey::query()->with('exchange')->find((int) $expected['exchange_api_key_id']);
        if (!$target || !$account || !$account->exchange) {
            $blocking[] = 'MISSING_TARGET_OR_ACCOUNT_' . $targetId;
            continue;
        }
        $driver = (string) $account->exchange->driverKey();
        $market = (string) $account->exchange->marketType();
        if ((int) $target->bot_id !== (int) $botId
            || (int) $target->exchange_api_key_id !== (int) $account->id
            || (bool) $account->is_live
            || $driver !== (string) $expected['driver']
            || $market !== Exchange::MARKET_TYPE_FUTURES
        ) {
            $blocking[] = 'TARGET_SCOPE_OR_LIVE_MODE_MISMATCH_' . $targetId;
        }
        $stageRecord['targets'][] = [
            'target_id' => (int) $target->id,
            'account_record_id' => (int) $account->id,
            'driver' => $driver,
            'market_type' => $market,
            'account_is_live' => (bool) $account->is_live,
            'enabled' => (bool) $target->enabled,
            'position_sync_state' => (string) ($target->position_sync_state ?? ''),
            'investment_type' => (string) ($target->investment_type ?? ''),
            // order_size is investment * leverage (configured entry notional), not margin.
            'configured_entry_notional' => (string) ($target->order_size ?? ''),
            'derived_initial_margin' => number_format(
                (float) ($target->order_size ?? 0) / max(1, (int) $target->leverage),
                8, '.', ''
            ),
            'leverage' => (int) $target->leverage,
            'compounding_percentage' => (string) ($target->compounding_percentage ?? ''),
        ];
    }
    $stageRecord['history'] = [
        'positions' => publicRows('bot_positions', ['id','bot_id','bot_execution_target_id','side','type','contracts','price_entry','price_exit','pnl','gross_pnl','closed_pnl','close_status','close_source','close_requested_at','close_synced_at','created_at','updated_at'], $botId),
        'orders' => publicRows('bot_order_executions', ['id','bot_id','bot_execution_target_id','bot_position_id','source','side','status','requested_quantity','reconcile_attempts','submitted_at','exchange_fulfilled_at','completed_at','created_at'], $botId),
        'scale_ins' => publicRows('bot_scale_in_executions', ['id','bot_id','bot_execution_target_id','bot_position_id','source','status','protection_status','requested_margin','requested_quantity','filled_quantity','contracts_before','contracts_after','entry_price_before','entry_price_after','reconcile_attempts','submitted_at','filled_at','created_at'], $botId),
        'webhooks' => publicRows('bot_webhook_events', ['id','bot_id','symbol','action','side','position_type','status','received_at','processed_at','created_at'], $botId),
        'scheduled_actions' => publicRows('bot_scheduled_actions', ['id','bot_id','action','trigger_type','status','attempt_count','scheduled_at','triggered_at','queued_at','executed_at','created_at'], $botId),
    ];
    foreach (['bot_order_executions','bot_scale_in_executions'] as $table) {
        if (Schema::hasTable($table)) {
            $stageRecord['status_counts'][$table] = DB::table($table)->where('bot_id', $botId)
                ->select('status', DB::raw('COUNT(*) AS count'))
                ->groupBy('status')->get()->map(static fn ($row): array => ['status' => (string) $row->status, 'count' => (int) $row->count])->all();
        }
    }
    $auditTable = 'sl_tp_no_submission_recovery_audit_events';
    $stageRecord['recovery_audit_row_count'] = Schema::hasTable($auditTable)
        ? (int) DB::table($auditTable)->count() : null;
    foreach (['jobs', 'failed_jobs'] as $queueTable) {
        $stageRecord['database_queue_row_counts'][$queueTable] = Schema::hasTable($queueTable)
            ? (int) DB::table($queueTable)->count() : null;
    }
    // Read-only database-queue metadata. Never export job payloads, exceptions, or connection credentials.
    if (Schema::hasTable('jobs')) {
        $stageRecord['pending_database_jobs_sample'] = DB::table('jobs')
            ->select(['id', 'queue', 'attempts', 'reserved_at', 'available_at'])
            ->orderBy('id')->limit(20)->get()->map(static function ($job): array {
                return [
                    'id' => (int) $job->id,
                    'queue' => substr((string) $job->queue, 0, 64),
                    'attempts' => (int) $job->attempts,
                    'reserved_at' => $job->reserved_at === null ? null : (int) $job->reserved_at,
                    'available_at' => $job->available_at === null ? null : (int) $job->available_at,
                ];
            })->all();
    }
    if (($stageRecord['database_queue_row_counts']['jobs'] ?? 0) > 0) {
        $stageRecord['warnings'][] = 'Database queue has pending jobs; establish their ownership and any running workers before order acceptance.';
    }
    if (!($stageRecord['bot']['sl_tp_active'] ?? false)) {
        $stageRecord['warnings'][] = 'Bot SL/TP is currently disabled, so no automatic SL or TP acceptance can run until explicitly configured.';
    }
    $stageRecord['warnings'][] = 'Queue table counts are global and cannot prove whether workers, schedulers, Redis queues or other runtime processes are active.';
    $stageRecord['warnings'][] = 'Recent samples are not complete history; full open-order/conditional-order inventories and fills must be checked separately.';
    if ($options['query_positions']) {
        if ($blocking !== []) {
            $stageRecord['exchange'] = ['status' => 'blocked', 'reason' => 'scope_validation_failed'];
        } else {
            $stageRecord['exchange'] = positionSampleViaExistingInspector($applicationRoot);
        }
    }
} catch (Throwable $e) {
    $blocking[] = 'LOCAL_SCOPE_OR_QUERY_ERROR';
    $stageRecord['warnings'][] = 'An application/DB diagnostic failed. Exception details withheld to avoid leaking credentials. Inspect local logs privately.';
}
$stageRecord['blockers'] = array_values(array_unique($blocking));
$stageRecord['safe_for_trading_authorization'] = false;

// The report is an evidence container, NOT an execution permit or a release certificate.
$document = [
    'schema' => 'pscriptlab.testnet.acceptance.evidence.v1',
    'run_id' => $run,
    'created_utc' => gmdate('c'),
    'mode' => 'READ_ONLY_ONLY',
    'bot_id' => 7,
    'symbol' => 'BTCUSDT',
    'expected_target_ids' => [9, 10],
    'live_orders_authorized' => false,
    'testnet_orders_authorized_by_this_script' => false,
    'execution_authority_changed' => false,
    'readiness_status' => 'NOT_CERTIFIED',
    'limits' => [
        'no_raw_http_headers_or_payloads' => true,
        'no_webhook_tokens_or_api_credentials' => true,
        'sampled_positions_not_account_wide' => true,
        'unrelated_queue_workers_not_verified' => true,
        'real_trade_actions_not_implemented' => true,
    ],
    'snapshots' => [],
];

$handle = @fopen($reportFile, 'c+');
if (!is_resource($handle) || !flock($handle, LOCK_EX)) {
    fwrite(STDERR, "Could not lock local report file.\n");
    exit(2);
}
try {
    rewind($handle);
    $existing = stream_get_contents($handle);
    if ($existing !== '' && $existing !== false) {
        $loaded = json_decode($existing, true);
        if (!is_array($loaded) || ($loaded['schema'] ?? null) !== $document['schema']
            || ($loaded['run_id'] ?? null) !== $run || ($loaded['bot_id'] ?? null) !== 7) {
            throw new RuntimeException('Existing report schema or scope mismatch.');
        }
        $document = $loaded;
    }
    if (count($document['snapshots'] ?? []) >= 30) {
        throw new RuntimeException('Maximum snapshot count reached.');
    }
    $document['snapshots'][] = $stageRecord;
    $json = json_encode($document, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . PHP_EOL;
    rewind($handle);
    if (!ftruncate($handle, 0) || fwrite($handle, $json) !== strlen($json) || !fflush($handle)) {
        throw new RuntimeException('Unable to write complete evidence file.');
    }
} catch (Throwable) {
    flock($handle, LOCK_UN);
    fclose($handle);
    fwrite(STDERR, "Evidence write blocked; inspect the destination locally.\n");
    exit(2);
}
flock($handle, LOCK_UN);
fclose($handle);
@chmod($reportFile, 0600);

fwrite(STDOUT, json_encode([
    'status' => $blocking === [] ? 'snapshot_recorded_read_only' : 'snapshot_recorded_with_blockers',
    'run_id' => $run,
    'stage' => $options['stage'],
    'report_file' => $reportFile,
    'snapshots_total' => count($document['snapshots']),
    'blockers' => $blocking,
    'exchange_position_get_requested' => (bool) $options['query_positions'],
    'real_trading_executed' => false,
    'readiness_certified' => false,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . PHP_EOL);
exit($blocking === [] ? 0 : 1);
