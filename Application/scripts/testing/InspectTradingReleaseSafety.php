<?php
/**
 * Read-only PScriptLab Phase 6 source preflight.
 * No Laravel bootstrap, database connection, HTTP request, queue worker or order.
 */
declare(strict_types=1);

$application = dirname(__DIR__, 2);
$file = static fn (string $relative): string => $application . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative);
$read = static function (string $relative) use ($file): string {
    $contents = @file_get_contents($file($relative));
    return $contents === false ? '' : $contents;
};
$checks = [];
$required = [
    'test_database_guard' => ['tests/CreatesApplication.php', 'assertSafeTestingDatabase'],
    'allocation_edit_feature_gate' => ['config/trading_bots.php', 'execution_target_allocation_editing_enabled'],
    'allocation_edit_service' => ['app/Services/TradingBots/BotExecutionTargetAllocationEditService.php', 'class BotExecutionTargetAllocationEditService'],
    'binance_futures_adapter' => ['app/Services/Exchanges/Binance/Adapters/BinanceFuturesAdapter.php', 'class BinanceFuturesAdapter'],
    'bitget_futures_adapter' => ['app/Services/Exchanges/Bitget/Adapters/BitgetFuturesAdapter.php', 'class BitgetFuturesAdapter'],
    'kucoin_futures_adapter' => ['app/Services/Exchanges/Kucoin/Adapters/KucoinFuturesAdapter.php', 'class KucoinFuturesAdapter'],
    'okx_futures_adapter' => ['app/Services/Exchanges/Okx/Adapters/OkxFuturesAdapter.php', 'class OkxFuturesAdapter'],
    'multi_exchange_regression' => ['tests/Feature/TradingBots/Phase13MultiExchangeExecutionTest.php', 'class Phase13MultiExchangeExecutionTest'],
    'sl_tp_worker_regression' => ['tests/Feature/TradingBots/SlTpIsolatedWorkerHandlerExecutionTest.php', 'class SlTpIsolatedWorkerHandlerExecutionTest'],
    'webhook_regression' => ['tests/Feature/TradingBots/TradingViewBotWebhookControllerTest.php', 'class TradingViewBotWebhookControllerTest'],
    'scheduled_action_regression' => ['tests/Feature/TradingBots/BotScheduledActionReleaseLifecycleTest.php', 'class BotScheduledActionReleaseLifecycleTest'],
    'allocation_edit_regression' => ['tests/Feature/TradingBots/BotExecutionTargetAllocationEditTest.php', 'class BotExecutionTargetAllocationEditTest'],
];
foreach ($required as $label => [$relative, $marker]) {
    $checks[$label] = is_file($file($relative)) && str_contains($read($relative), $marker);
}
$config = $read('config/trading_bots.php');
$checks['allocation_gate_default_disabled'] = preg_match(
    '/env\s*\(\s*[\'\"]TRADING_BOTS_EXECUTION_TARGET_ALLOCATION_EDITING_ENABLED[\'\"]\s*,\s*false\s*\)/',
    $config
) === 1;
$phpunit = $read('phpunit.xml');
$checks['phpunit_sets_testing_environment'] = preg_match('/<server\s+name="APP_ENV"\s+value="testing"/', $phpunit) === 1;
$checks['phpunit_uses_sync_queue'] = preg_match('/<server\s+name="QUEUE_CONNECTION"\s+value="sync"/', $phpunit) === 1;
$checks['test_guard_checks_memory_sqlite'] = str_contains($read('tests/CreatesApplication.php'), "':memory:'");
// Ignore commented-out server entries. They do not configure PHPUnit.
$activePhpunit = preg_replace('/<!--.*?-->/s', '', $phpunit) ?? '';
$defaultSqlite = preg_match('/<server\s+name="DB_CONNECTION"\s+value="sqlite"/', $activePhpunit) === 1
    && preg_match('/<server\s+name="DB_DATABASE"\s+value=":memory:"/', $activePhpunit) === 1;
$warnings = [];
if (!$defaultSqlite) {
    $warnings[] = 'phpunit.xml does not explicitly force SQLite :memory:. Use the isolated Phase 6 runner, not an unguarded full-suite invocation.';
}
if (is_file($file('bootstrap/cache/config.php'))) {
    $warnings[] = 'Compiled Laravel config is present; the isolated Phase 6 runner will refuse to start.';
}
$warnings[] = 'Source presence does not establish LIVE exchange, open-order, scheduling, recovery or automatic SL/TP readiness.';
$warnings[] = 'A false default gate does not prove the effective deployed environment has not overridden it.';
$passed = !in_array(false, $checks, true);
$report = [
    'purpose' => 'phase6_trading_release_read_only_source_preflight',
    'source_only' => true,
    'queried_database' => false,
    'queried_exchange' => false,
    'started_worker' => false,
    'placed_order' => false,
    'source_checks' => $checks,
    'warnings' => $warnings,
    'status' => $passed ? 'source_preflight_passed_not_functional_certification' : 'source_preflight_failed',
];
echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL;
exit($passed ? 0 : 1);
