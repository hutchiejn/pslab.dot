<?php
/**
 * Fixed-scope DEMO acceptance triage for bot 7 / BTCUSDT / targets 9 and 10.
 *
 * Read-only local database metadata; optionally authenticated GET account connectivity.
 * No order submission, job dispatch, worker start, schedule activation, or DB writes.
 * The only output mutation is appending a sanitized snapshot to an existing evidence JSON.
 *
 * Usage:
 *   php scripts/testing/InspectTradingDemoReadiness.php --run=testnet-20261014-152629-00cc489b
 *   php scripts/testing/InspectTradingDemoReadiness.php --run=testnet-20261014-152629-00cc489b --check-connection --demo-confirmed
 */
declare(strict_types=1);

use App\Models\Bot;
use App\Models\BotExecutionTarget;
use App\Models\Exchange;
use App\Models\ExchangeApiKey;
use App\Services\Exchanges\Binance\Adapters\BinanceFuturesAdapter;
use App\Services\Exchanges\Bitget\Adapters\BitgetFuturesAdapter;
use App\Services\Exchanges\Contracts\VerifiesTestnetEndpoint;
use App\Services\Exchanges\ExchangeManager;
use App\Services\TradingBots\SlTpExecutionIsolation;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

$runId = null;
$checkConnection = false;
$demoConfirmed = false;
foreach (array_slice($argv, 1) as $argument) {
    if (str_starts_with($argument, '--run=') && $runId === null) {
        $runId = substr($argument, 6);
    } elseif ($argument === '--check-connection') {
        $checkConnection = true;
    } elseif ($argument === '--demo-confirmed') {
        $demoConfirmed = true;
    } else {
        fwrite(STDERR, "Unknown or repeated option; no operation performed.\n");
        exit(2);
    }
}
if (!is_string($runId)
    || preg_match('/^testnet-[0-9]{8}-[0-9]{6}-[a-f0-9]{8}$/D', $runId) !== 1
    || $checkConnection !== $demoConfirmed
) {
    fwrite(STDERR, "Specify a valid existing --run=...; --check-connection must be paired with --demo-confirmed.\n");
    exit(2);
}

$root = dirname(__DIR__, 2);
if (!is_file($root . '/vendor/autoload.php') || !is_file($root . '/bootstrap/app.php')) {
    fwrite(STDERR, "Missing local Laravel bootstrap.\n");
    exit(2);
}
require $root . '/vendor/autoload.php';
$app = require $root . '/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (app()->environment('production')) {
    fwrite(STDERR, "BLOCKED: This diagnostic is for a non-production DEMO application only.\n");
    exit(3);
}
$databaseName = (string) config('database.default');
$database = (array) config('database.connections.' . $databaseName, []);
$driver = (string) ($database['driver'] ?? '');
$host = strtolower((string) ($database['host'] ?? ''));
if ($driver !== 'sqlite' && !in_array($host, ['localhost', '127.0.0.1', '::1'], true)) {
    fwrite(STDERR, "BLOCKED: Configured database host is not local.\n");
    exit(3);
}

$reportFile = $root . '/storage/app/testing/testnet-acceptance/' . $runId . '.json';
if (!is_file($reportFile)) {
    fwrite(STDERR, "Existing run JSON not found. Run the evidence collector first.\n");
    exit(2);
}
$existing = json_decode((string) file_get_contents($reportFile), true);
if (!is_array($existing)
    || ($existing['schema'] ?? '') !== 'pscriptlab.testnet.acceptance.evidence.v1'
    || ($existing['run_id'] ?? '') !== $runId
    || (int) ($existing['bot_id'] ?? 0) !== 7
    || strtoupper((string) ($existing['symbol'] ?? '')) !== 'BTCUSDT'
    || ($existing['mode'] ?? '') !== 'READ_ONLY_ONLY'
    || ($existing['live_orders_authorized'] ?? null) !== false
    || !is_array($existing['snapshots'] ?? null)
) {
    fwrite(STDERR, "BLOCKED: Run JSON failed exact-scope integrity checks.\n");
    exit(3);
}

/** Only export a readable job basename from the explicit App\\Jobs namespace. */
function safeJobName(mixed $payload): string
{
    if (!is_string($payload) || strlen($payload) > 1000000) {
        return 'unknown';
    }
    $envelope = json_decode($payload, true);
    if (!is_array($envelope)) {
        return 'unknown';
    }
    $candidate = $envelope['displayName'] ?? ($envelope['data']['commandName'] ?? null);
    if (!is_string($candidate) || !str_starts_with($candidate, 'App\\Jobs\\') || strlen($candidate) > 180) {
        return 'other_or_unknown';
    }
    $parts = explode('\\', $candidate);
    $basename = end($parts);
    if (!is_string($basename) || preg_match('/^[A-Za-z][A-Za-z0-9_]{0,79}$/D', $basename) !== 1) {
        return 'unknown';
    }
    return $basename;
}

$record = [
    'stage' => 'readiness-triage',
    'captured_utc' => gmdate('c'),
    'source' => 'local Laravel fixed-scope read-only DEMO pretrade triage',
    'read_only' => true,
    'orders_submitted' => false,
    'workers_started' => false,
    'schedules_triggered' => false,
    'check_connection_requested' => $checkConnection,
    'account_credentials_exported' => false,
    'raw_http_headers_or_payloads_exported' => false,
    'open_order_inventory_verified' => false,
    'exchange_flatness_verified' => false,
    'queue_worker_runtime_verified' => false,
    'ready_to_trade' => false,
    'warnings' => [],
    'scoped_targets' => [],
    'queued_jobs' => [],
];

try {
    if ((int) SlTpExecutionIsolation::BOT_ID !== 7
        || array_map('intval', array_keys(app(SlTpExecutionIsolation::class)->approvedTargets())) !== [9, 10]
    ) {
        throw new RuntimeException('scope mismatch');
    }
    $bot = Bot::query()->findOrFail(7);
    if ((bool) $bot->is_live || strtoupper(trim((string) $bot->symbol)) !== 'BTCUSDT') {
        throw new RuntimeException('bot scope invalid');
    }
    $record['bot_sl_tp_active'] = (bool) $bot->sl_tp_active;
    $record['allocation_editing_gate_enabled'] = (bool) config('trading_bots.execution_target_allocation_editing_enabled', false);
    if ($record['allocation_editing_gate_enabled']) {
        $record['warnings'][] = 'ALLOCATION_EDITING_GATE_ENABLED';
    }
    if (!$record['bot_sl_tp_active']) {
        $record['warnings'][] = 'BOT_SLTP_DISABLED';
    }

    $scopes = app(SlTpExecutionIsolation::class)->approvedTargets();
    $validated = [];
    foreach ($scopes as $targetId => $expected) {
        $target = BotExecutionTarget::query()->findOrFail($targetId);
        $account = ExchangeApiKey::query()->with('exchange')->findOrFail($expected['exchange_api_key_id']);
        $market = $account->exchange instanceof Exchange ? $account->exchange->marketType() : '';
        $exchangeDriver = $account->exchange instanceof Exchange ? $account->exchange->driverKey() : '';
        if ((int) $target->bot_id !== 7
            || (int) $target->exchange_api_key_id !== (int) $account->id
            || (bool) $account->is_live
            || $market !== Exchange::MARKET_TYPE_FUTURES
            || $exchangeDriver !== ($expected['driver'] ?? '')
            || ($expected['mode'] ?? '') !== 'testnet'
        ) {
            throw new RuntimeException('account scope mismatch');
        }
        $adapter = app(ExchangeManager::class)->forAccount($account);
        $correctAdapter = (int) $targetId === 9
            ? $adapter instanceof BinanceFuturesAdapter
            : $adapter instanceof BitgetFuturesAdapter;
        if (!$correctAdapter || !$adapter instanceof VerifiesTestnetEndpoint) {
            throw new RuntimeException('adapter scope mismatch');
        }
        $adapter->assertTestnetEndpoint($account);
        $validated[] = [$targetId, $exchangeDriver, $target, $account, $adapter];
    }

    foreach ($validated as [$targetId, $exchangeDriver, $target, $account, $adapter]) {
        $item = [
            'target_id' => (int) $targetId,
            'driver' => (string) $exchangeDriver,
            'target_enabled' => (bool) $target->enabled,
            'saved_account_is_live' => (bool) $account->is_live,
            'endpoint_guard_passed' => true,
            'authenticated_get' => 'not_requested',
        ];
        if ($checkConnection) {
            // Both current adapters implement testConnection() solely via authenticated GET:
            // Binance /fapi/v3|v2/balance; Bitget /api/v2/mix/account/accounts.
            try {
                $response = $adapter->testConnection($account);
                $httpStatus = $response['http_status'] ?? null;
                $item['authenticated_get'] = ($response['ok'] ?? false) === true ? 'ok' : 'failed';
                $item['http_status'] = is_int($httpStatus) && $httpStatus >= 100 && $httpStatus <= 599
                    ? $httpStatus : null;
            } catch (Throwable) {
                $item['authenticated_get'] = 'failed';
                $item['http_status'] = null;
            }
        }
        $record['scoped_targets'][] = $item;
    }

    $record['database_jobs_count'] = Schema::hasTable('jobs') ? (int) DB::table('jobs')->count() : null;
    $record['database_failed_jobs_count'] = Schema::hasTable('failed_jobs')
        ? (int) DB::table('failed_jobs')->count() : null;
    $record['queue_default_connection_type'] = (string) config('queue.connections.' . config('queue.default') . '.driver', 'unknown');
    if (Schema::hasTable('jobs')) {
        $jobs = DB::table('jobs')->select(['id', 'queue', 'attempts', 'reserved_at', 'available_at', 'payload'])
            ->orderBy('id')->limit(30)->get();
        foreach ($jobs as $job) {
            $name = safeJobName($job->payload);
            $isTradingJob = $name !== 'unknown' && $name !== 'other_or_unknown'
                && preg_match('/Bot|Symbol|Trade|SlTp|Webhook|ScaleIn|Position|Exchange/i', $name) === 1;
            $record['queued_jobs'][] = [
                'id' => (int) $job->id,
                'queue' => substr((string) $job->queue, 0, 64),
                'job_class_basename' => $name,
                'could_be_trading_related' => $isTradingJob,
                'bot_7_ownership_proven' => false,
                'attempts' => (int) $job->attempts,
                'reserved_at_utc' => $job->reserved_at === null ? null : gmdate('c', (int) $job->reserved_at),
                'available_at_utc' => $job->available_at === null ? null : gmdate('c', (int) $job->available_at),
            ];
        }
    }
    if (($record['database_jobs_count'] ?? 0) > 0) {
        $record['warnings'][] = 'PENDING_DATABASE_QUEUE_JOBS_REQUIRE_OWNERSHIP_AND_WORKER_REVIEW';
    }
    $record['warnings'][] = 'BINANCE_200_WITHOUT_BTCUSDT_ROW_REQUIRES_MANUAL_FLATNESS_CONFIRMATION';
    $record['warnings'][] = 'NO_COMPLETE_REGULAR_OR_CONDITIONAL_OPEN_ORDER_INVENTORY';
    $record['warnings'][] = 'NO_SCHEDULER_OR_EXTERNAL_WORKER_RUNTIME_CERTIFICATION';
    $record['status'] = 'collected_not_trade_clearance';
} catch (Throwable) {
    // No dynamic exception strings: they may contain signed URLs or credentials.
    $record['status'] = 'blocked';
    $record['reason'] = 'SCOPE_OR_READ_ONLY_DIAGNOSTIC_FAILED';
}

// The only write is the evidence JSON. Keep the file locked, preserve the history,
// and refuse to modify a report that has changed run/scope since it was read.
try {
    $handle = fopen($reportFile, 'c+');
    if (!is_resource($handle) || !flock($handle, LOCK_EX)) {
        throw new RuntimeException('lock_failed');
    }
    rewind($handle);
    $current = json_decode((string) stream_get_contents($handle), true);
    if (!is_array($current)
        || ($current['run_id'] ?? '') !== $runId
        || ($current['schema'] ?? '') !== 'pscriptlab.testnet.acceptance.evidence.v1'
        || ($current['mode'] ?? '') !== 'READ_ONLY_ONLY'
        || (int) ($current['bot_id'] ?? 0) !== 7
        || !is_array($current['snapshots'] ?? null)
        || ($current['live_orders_authorized'] ?? null) !== false
    ) {
        throw new RuntimeException('report_mismatch');
    }
    $current['snapshots'][] = $record;
    $updated = json_encode($current, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . PHP_EOL;
    if (ftruncate($handle, 0) === false || rewind($handle) === false) {
        throw new RuntimeException('file_write_failed');
    }
    if (fwrite($handle, $updated) !== strlen($updated)) {
        throw new RuntimeException('file_write_failed');
    }
    fflush($handle);
    flock($handle, LOCK_UN);
    fclose($handle);
} catch (Throwable) {
    fwrite(STDERR, "Failed to append the sanitized snapshot. Do not trade; preserve the original report.\n");
    exit(2);
}

$publicSummary = [
    'purpose' => 'demo_acceptance_read_only_triage',
    'run_id' => $runId,
    'stage' => $record['stage'],
    'status' => $record['status'] ?? 'unknown',
    'database_jobs_count' => $record['database_jobs_count'] ?? null,
    'queued_jobs' => $record['queued_jobs'],
    'scoped_targets' => $record['scoped_targets'],
    'warnings' => $record['warnings'],
    'ready_to_trade' => false,
    'evidence_file' => 'storage/app/testing/testnet-acceptance/' . $runId . '.json',
];
fwrite(STDOUT, json_encode($publicSummary, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . PHP_EOL);
exit(($record['status'] ?? '') === 'collected_not_trade_clearance' ? 0 : 1);
