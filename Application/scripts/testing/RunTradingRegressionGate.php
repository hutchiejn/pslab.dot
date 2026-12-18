<?php
/**
 * Phase 6 local PHPUnit regression runner. It never calls Artisan, workers,
 * exchanges, trading routes or order services itself.
 *
 * Usage: php scripts/testing/RunTradingRegressionGate.php baseline|workers|adapters|all
 * IMPORTANT: Test code is not a network sandbox. Run on an offline development
 * machine with no LIVE API credentials; never run against production.
 */
declare(strict_types=1);

$application = dirname(__DIR__, 2);
$group = $argv[1] ?? 'help';
$groups = [
    'baseline' => [
        'tests/Feature/Assets/BotDetailsFeatureParityContractTest.php',
        'tests/Feature/Assets/BotDetailsAnalyticalMobileVisibilityContractTest.php',
        'tests/Feature/Assets/BotCreationWizardContractTest.php',
        'tests/Feature/TradingBots/BotDetailTargetOverviewTest.php',
        'tests/Feature/TradingBots/UserBotLifecycleControllerTest.php',
        'tests/Feature/TradingBots/BotExecutionTargetAllocationEditTest.php',
        'tests/Unit/TradingBots/BotCreationServiceTest.php',
        'tests/Feature/TradingBots/Phase13MultiExchangeExecutionTest.php',
    ],
    'workers' => [
        'tests/Feature/TradingBots/SlTpDispatchWorkerPipelineTest.php',
        'tests/Feature/TradingBots/SlTpIsolatedWorkerHandlerExecutionTest.php',
        'tests/Feature/TradingBots/SlTpDurableCloseBindingTest.php',
        'tests/Feature/TradingBots/SlTpIsolationDeploymentInventoryTest.php',
        'tests/Feature/TradingBots/BotScheduledActionReleaseLifecycleTest.php',
        'tests/Feature/TradingBots/TradingViewBotWebhookControllerTest.php',
        'tests/Unit/TradingBots/BotCloseOrderIdempotencyTest.php',
        'tests/Unit/TradingBots/BotOpenOrderIdempotencyTest.php',
    ],
    'adapters' => [
        'tests/Unit/TradingBots/BinanceFuturesAdapterTest.php',
        'tests/Unit/TradingBots/BitgetFuturesAdapterTest.php',
        'tests/Unit/TradingBots/KucoinFuturesAdapterTest.php',
        'tests/Unit/TradingBots/OkxFuturesAdapterTest.php',
        'tests/Unit/TradingBots/ExchangeRegistryTest.php',
        'tests/Unit/TradingBots/ExchangeOrderRulesServiceTest.php',
    ],
];
if (!in_array($group, ['baseline', 'workers', 'adapters', 'all'], true)) {
    fwrite(STDERR, "Usage: php scripts/testing/RunTradingRegressionGate.php baseline|workers|adapters|all\n");
    exit(2);
}
$selection = $group === 'all' ? array_values(array_unique(array_merge(...array_values($groups)))) : $groups[$group];
$path = static fn (string $relative): string => $application . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative);
$preflight = $path('scripts/testing/InspectTradingReleaseSafety.php');
if (!is_file($preflight)) {
    fwrite(STDERR, "Safety preflight missing. No tests started.\n");
    exit(2);
}
// The preflight is pure source inspection and cannot bootstrap the application.
$preflightProcess = proc_open(
    [PHP_BINARY, $preflight],
    [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
    $preflightPipes,
    $application,
    null,
    ['bypass_shell' => true]
);
if (!is_resource($preflightProcess)) {
    fwrite(STDERR, "Cannot launch read-only preflight. No tests started.\n");
    exit(2);
}
fclose($preflightPipes[0]);
$preflightJson = stream_get_contents($preflightPipes[1]);
fclose($preflightPipes[1]);
$preflightError = stream_get_contents($preflightPipes[2]);
fclose($preflightPipes[2]);
$preflightExit = proc_close($preflightProcess);
$preflightStatus = json_decode((string) $preflightJson, true);
if ($preflightExit !== 0 || !is_array($preflightStatus) || ($preflightStatus['status'] ?? '') !== 'source_preflight_passed_not_functional_certification') {
    fwrite(STDERR, "Source safety preflight failed. No tests started.\n" . (string) $preflightJson . "\n" . (string) $preflightError . "\n");
    exit(2);
}
if (!extension_loaded('pdo_sqlite')) {
    fwrite(STDERR, "pdo_sqlite is required for isolated SQLite testing. No tests started.\n");
    exit(2);
}
if (is_file($path('bootstrap/cache/config.php'))) {
    fwrite(STDERR, "Cached Laravel config found. Clear it manually before running; no tests started.\n");
    exit(2);
}
if (!is_file($path('vendor/autoload.php')) || !is_file($path('vendor/bin/phpunit'))) {
    fwrite(STDERR, "Composer vendor dependencies missing. No tests started.\n");
    exit(2);
}
if (is_file($path('.env.testing'))) {
    fwrite(STDERR, "Existing .env.testing found. Refusing to overwrite or rely on it. No tests started.\n");
    exit(2);
}
foreach ($selection as $relative) {
    if (!is_file($path($relative))) {
        fwrite(STDERR, "Missing selected test: {$relative}. Merge current source first; no tests started.\n");
        exit(2);
    }
}
$reportDirectory = $path('storage/app/testing/phase6');
if (!is_dir($reportDirectory) && !@mkdir($reportDirectory, 0775, true) && !is_dir($reportDirectory)) {
    fwrite(STDERR, "Cannot create local report directory. No tests started.\n");
    exit(2);
}
$lock = fopen($reportDirectory . DIRECTORY_SEPARATOR . '.phase6-run.lock', 'c');
if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
    fwrite(STDERR, "Another Phase 6 run may be active. No tests started.\n");
    exit(2);
}
$token = bin2hex(random_bytes(12));
$testEnvPath = $path('.env.testing');
$testKey = 'base64:' . base64_encode(random_bytes(32));
$testEnvironment = "# PHASE6_TEMP_ENV_{$token}\n"
    . "APP_NAME=PScriptLabTest\nAPP_ENV=testing\nVR_COMPLETE=true\nAPP_DEBUG=true\nAPP_KEY={$testKey}\nAPP_URL=http://localhost\n"
    . "DB_CONNECTION=sqlite\nDB_DATABASE=:memory:\nCACHE_STORE=array\nCACHE_DRIVER=array\nQUEUE_CONNECTION=sync\nMAIL_MAILER=array\nSESSION_DRIVER=array\n"
    . "BROADCAST_DRIVER=log\nTRADING_BOTS_EXECUTION_TARGET_ALLOCATION_EDITING_ENABLED=false\nTRADING_BOTS_LEGACY_HASH_WEBHOOK_ENABLED=false\nTELESCOPE_ENABLED=false\n";
$runStarted = date(DATE_ATOM);
$results = [];
$errors = 0;
$environment = [];
$keep = ['PATH', 'Path', 'SystemRoot', 'SYSTEMROOT', 'WINDIR', 'ComSpec', 'COMSPEC', 'PATHEXT', 'TEMP', 'TMP', 'TMPDIR', 'HOME', 'USERPROFILE', 'APPDATA', 'LOCALAPPDATA', 'PROGRAMDATA', 'HOMEDRIVE', 'HOMEPATH', 'PHPRC', 'PHP_INI_SCAN_DIR'];
foreach ($keep as $name) {
    $value = getenv($name);
    if ($value !== false) {
        $environment[$name] = $value;
    }
}
$environment += [
    'APP_ENV' => 'testing', 'VR_COMPLETE' => 'true', 'APP_DEBUG' => 'true', 'APP_URL' => 'http://localhost',
    'APP_KEY' => $testKey, 'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => ':memory:',
    'CACHE_STORE' => 'array', 'CACHE_DRIVER' => 'array', 'QUEUE_CONNECTION' => 'sync',
    'MAIL_MAILER' => 'array', 'SESSION_DRIVER' => 'array', 'BROADCAST_DRIVER' => 'log',
    'TRADING_BOTS_EXECUTION_TARGET_ALLOCATION_EDITING_ENABLED' => 'false',
    'TRADING_BOTS_LEGACY_HASH_WEBHOOK_ENABLED' => 'false', 'TELESCOPE_ENABLED' => 'false',
];
$created = false;
try {
    // x mode fails rather than overwriting a concurrent or preexisting file.
    $handle = @fopen($testEnvPath, 'x');
    if (!$handle) {
        throw new RuntimeException('Cannot exclusively create temporary .env.testing.');
    }
    $created = true;
    fwrite($handle, $testEnvironment);
    fclose($handle);
    echo "Phase 6: {$group} (" . count($selection) . " isolated PHPUnit files)\n";
    echo "No application .env loaded by this runner. No workers or orders invoked by the runner.\n";
    foreach ($selection as $index => $relative) {
        $testName = basename($relative, '.php');
        $label = sprintf('%02d-%s', $index + 1, $testName);
        $junit = $reportDirectory . DIRECTORY_SEPARATOR . $label . '.xml';
        $log = $reportDirectory . DIRECTORY_SEPARATOR . $label . '.log';
        echo sprintf('[%d/%d] %s ... ', $index + 1, count($selection), $testName);
        $command = [PHP_BINARY, '-d', 'memory_limit=512M', $path('vendor/bin/phpunit'), '--no-coverage', '--colors=never', '--log-junit', $junit, $path($relative)];
        $process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['file', $log, 'w'], 2 => ['file', $log, 'a']], $pipes, $application, $environment, ['bypass_shell' => true]);
        if (!is_resource($process)) {
            throw new RuntimeException('Could not launch local PHP test process.');
        }
        fclose($pipes[0]);
        $exit = proc_close($process);
        $stats = ['tests' => 0, 'failures' => 0, 'errors' => 0, 'skipped' => 0];
        if (is_file($junit)) {
            $xml = @simplexml_load_file($junit);
            if ($xml !== false) {
                $suite = $xml->getName() === 'testsuite' ? $xml : $xml->testsuite[0];
                foreach (array_keys($stats) as $key) {
                    $stats[$key] = (int) ($suite[$key] ?? 0);
                }
            }
        }
        $okay = $exit === 0 && is_file($junit);
        $errors += $okay ? 0 : 1;
        echo ($okay ? 'PASS' : 'FAIL') . " ({$stats['tests']} tests, exit {$exit})\n";
        $results[] = ['file' => $relative, 'passed' => $okay, 'exit_code' => $exit, 'stats' => $stats, 'junit' => basename($junit), 'log' => basename($log)];
        if (!$okay && is_file($log)) {
            $data = file_get_contents($log);
            echo "---- Failure log (last 2500 bytes) ----\n" . substr((string) $data, -2500) . "\n----\n";
        }
    }
    $summary = [
        'purpose' => 'phase6_local_mock_regressions', 'group' => $group,
        'started_at' => $runStarted, 'ended_at' => date(DATE_ATOM),
        'isolated_sqlite_in_memory' => true, 'temporary_testing_env_deleted_on_exit' => true,
        'runner_did_not_start_worker_or_place_order' => true,
        'not_network_isolated' => true, 'not_live_exchange_certification' => true,
        'passed' => $errors === 0, 'results' => $results,
    ];
    file_put_contents($reportDirectory . DIRECTORY_SEPARATOR . 'phase6-' . $group . '-summary.json', json_encode($summary, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    echo "Summary: {$reportDirectory}" . DIRECTORY_SEPARATOR . "phase6-{$group}-summary.json\n";
} catch (Throwable $exception) {
    fwrite(STDERR, 'ABORTED: ' . $exception->getMessage() . PHP_EOL);
    $errors++;
} finally {
    // Delete ONLY a file we created, and only if it still bears this run's marker.
    if ($created && is_file($testEnvPath)) {
        $checkHandle = fopen($testEnvPath, 'r');
        $firstLine = $checkHandle ? fgets($checkHandle) : '';
        if ($checkHandle) { fclose($checkHandle); }
        if (trim((string) $firstLine) === "# PHASE6_TEMP_ENV_{$token}") {
            @unlink($testEnvPath);
        }
    }
    flock($lock, LOCK_UN);
    fclose($lock);
}
exit($errors === 0 ? 0 : 1);
