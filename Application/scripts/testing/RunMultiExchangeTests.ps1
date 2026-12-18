# Safe, sequential, low-memory Phase 13 regression runner.
# All PHPUnit invocations use SQLite :memory: and a separate PHP process per test.
[CmdletBinding()]
param(
    [Parameter(Mandatory = $true)]
    [ValidateSet('Smoke', 'Phase13', 'CloseSync', 'Regression', 'KuCoin')]
    [string] $Group,

    [ValidateSet(256, 384, 512, 768, 1024)]
    [int] $MemoryMb = 512
)

$ErrorActionPreference = 'Stop'
Set-StrictMode -Version Latest

$project = (Resolve-Path (Join-Path $PSScriptRoot '..\..')).Path
$phpunit = Join-Path $project 'vendor\bin\phpunit'
$autoload = Join-Path $project 'vendor\autoload.php'
$configCache = Join-Path $project 'bootstrap\cache\config.php'
$xml = Join-Path $project 'phpunit.xml'

if (-not (Test-Path $autoload) -or -not (Test-Path $phpunit)) {
    throw 'Composer vendor files are missing. Install the project dependencies locally before running tests; do not use this script until then.'
}
if (Test-Path $configCache) {
    throw 'A cached Laravel configuration file exists (bootstrap/cache/config.php). Testing is blocked to avoid using cached production database settings. Do not automatically clear it.'
}
if (-not (Test-Path $xml)) {
    throw 'phpunit.xml is missing.'
}
if (-not (Get-Command php -ErrorAction SilentlyContinue)) {
    throw 'PHP CLI is not available in PATH.'
}
$extensions = & php -m
if ($LASTEXITCODE -ne 0 -or (@($extensions | Where-Object { $_.Trim() -ieq 'pdo_sqlite' }).Count -eq 0)) {
    throw 'The PHP CLI needs pdo_sqlite enabled.'
}

# Environment variables override .env (and eliminate DATABASE_URL ambiguity).
$env:APP_ENV = 'testing'
$env:DB_CONNECTION = 'sqlite'
$env:DB_DATABASE = ':memory:'
$env:DB_URL = ''
$env:DATABASE_URL = ''
$env:CACHE_DRIVER = 'array'
$env:CACHE_STORE = 'array'
$env:QUEUE_CONNECTION = 'sync'
$env:SESSION_DRIVER = 'array'
$env:MAIL_MAILER = 'array'
$env:TELESCOPE_ENABLED = 'false'
$env:XDEBUG_MODE = 'off'
$env:LOG_CHANNEL = 'stderr'

function Get-TestNames([string] $relativeFile) {
    $absolute = Join-Path $project ($relativeFile.Replace('/', '\'))
    if (-not (Test-Path $absolute)) { throw "Test file not found: $relativeFile" }
    $source = [System.IO.File]::ReadAllText($absolute)
    $testMatches = [regex]::Matches($source, 'function\s+(test_[A-Za-z0-9_]+)\s*\(')
    if ($testMatches.Count -lt 1) { throw "No named test methods found in $relativeFile" }
    return @($testMatches | ForEach-Object { $_.Groups[1].Value })
}

$phase13 = 'tests/Feature/TradingBots/Phase13MultiExchangeExecutionTest.php'
$smokeTests = @(
    'test_forward_migration_backfills_existing_bot_and_position_to_one_target',
    'test_target_investment_migration_backfills_fixed_compounding_and_spot_bots',
    'test_target_investment_creation_persists_independent_values_and_primary_snapshot',
    'test_target_investment_restored_migration_does_not_overwrite_existing_per_target_values',
    'test_target_investment_open_uses_each_targets_order_size_and_leverage_without_leakage',
    'test_target_investment_compounding_close_updates_only_its_target_and_primary_snapshot',
    'test_target_investment_copier_owns_independent_values_and_preserves_parent_leverage_cap',
    'test_target_investment_spot_targets_use_independent_values_and_exactly_one_x_leverage',
    'test_target_investment_invalid_config_rejects_the_whole_bot_and_ui_disables_stale_targets'
)
$regressionFiles = @(
    'tests/Unit/TradingBots/BotCreationServiceTest.php',
    'tests/Unit/TradingBots/BotCopyTradeScaleInTest.php',
    'tests/Unit/TradingBots/BotSlTpServiceTest.php',
    'tests/Unit/TradingBots/BotSlTpEvaluationSemanticsTest.php',
    'tests/Unit/TradingBots/BotSlTpDirectionalSafetyTest.php',
    'tests/Unit/TradingBots/BinanceFuturesAdapterTest.php',
    'tests/Unit/TradingBots/BitgetFuturesAdapterTest.php',
    'tests/Unit/TradingBots/SyncClosedBotPositionTest.php',
    'tests/Unit/TradingBots/BotPositionCloseSyncHistoryTest.php',
    'tests/Feature/TradingBots/SlTpIsolationRunTest.php',
    'tests/Feature/TradingBots/SlTpDurableCloseBindingTest.php',
    'tests/Unit/TradingBots/SlTpExecutionIsolationTest.php'
)

$work = New-Object System.Collections.Generic.List[object]
switch ($Group) {
    'Smoke' {
        foreach ($method in $smokeTests) { $work.Add([pscustomobject]@{ File = $phase13; Test = $method }) }
    }
    'Phase13' {
        foreach ($method in (Get-TestNames $phase13)) { $work.Add([pscustomobject]@{ File = $phase13; Test = $method }) }
    }
    'Regression' {
        foreach ($file in $regressionFiles) {
            foreach ($method in (Get-TestNames $file)) { $work.Add([pscustomobject]@{ File = $file; Test = $method }) }
        }
    }
    'CloseSync' {
        $file = 'tests/Unit/TradingBots/SyncClosedBotPositionTest.php'
        foreach ($method in (Get-TestNames $file)) { $work.Add([pscustomobject]@{ File = $file; Test = $method }) }
    }
    'KuCoin' {
        $file = 'tests/Unit/TradingBots/RegisteredExchangeScaleInMatrixTest.php'
        foreach ($method in (Get-TestNames $file)) { $work.Add([pscustomobject]@{ File = $file; Test = $method }) }
    }
}

Push-Location $project
try {
    $total = $work.Count
    Write-Host "Running ${Group}: $total isolated PHPUnit processes with PHP memory_limit=${MemoryMb}M; no parallel workers." -ForegroundColor Cyan
    $count = 0
    foreach ($item in $work) {
        $count++
        Write-Host "[$count/$total] $($item.Test)" -ForegroundColor DarkCyan
        & php -d "memory_limit=${MemoryMb}M" $phpunit --configuration $xml --no-coverage --do-not-cache-result --filter $item.Test $item.File
        if ($LASTEXITCODE -ne 0) {
            throw "Stopped after failed test: $($item.File) :: $($item.Test). Fix the failure before continuing; do not run live trading commands."
        }
    }
    Write-Host "PASS: $total individual tests in $Group completed." -ForegroundColor Green
}
finally {
    Pop-Location
}
