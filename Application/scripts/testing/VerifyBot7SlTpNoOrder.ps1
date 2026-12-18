# PScriptLab — Bot 7 exact 0.01% SL + 10 USDT fixed TP no-order verification
# Does not invoke schedule:run, queue:work, monitor, or any trading action.
# Does not mutate bot settings, positions, or exchange orders.
param(
    [string]$ProjectPath = 'C:\ProgramData\envkit\projects\pscriptlab\Application'
)
$ErrorActionPreference = 'Stop'
Set-Location -LiteralPath $ProjectPath
$reportDir = Join-Path $env:TEMP ('pscriptlab-no-order-' + (Get-Date -Format 'yyyyMMdd-HHmmss'))
New-Item -Path $reportDir -ItemType Directory -Force | Out-Null
$lines = New-Object System.Collections.Generic.List[string]
function Record([string]$message) {
    $script:lines.Add($message)
    Write-Host $message
}
function RunReadOnly([string]$label, [string[]]$commandArgs, [string]$logName) {
    $log = Join-Path $script:reportDir $logName
    # All permitted invocations must be chosen at fixed call sites below.
    & php @commandArgs *> $log
    $exitCode = $LASTEXITCODE
    Record ("${label}: exit_code=$exitCode")
    return [pscustomobject]@{ path = $log; exit = $exitCode }
}

Record 'PScriptLab: bot 7 exact-quantity, 0.01%-SL and 10-USDT-TP no-order verification'
Record ("Log folder: $reportDir")

# Fail closed if test configuration might touch the regular application database.
[xml]$phpunit = Get-Content '.\phpunit.xml' -Raw
$testDbNode = @($phpunit.phpunit.php.server | Where-Object { $_.name -eq 'DB_DATABASE' })
$testConnectionNode = @($phpunit.phpunit.php.server | Where-Object { $_.name -eq 'DB_CONNECTION' })
if ($testDbNode.Count -ne 1 -or $testConnectionNode.Count -ne 1) {
    throw 'STOP: PHPUnit DB_DATABASE/DB_CONNECTION overrides are missing or ambiguous.'
}
$testDb = [string]$testDbNode[0].value
$testConnection = [string]$testConnectionNode[0].value
$appDbLine = Get-Content '.\.env' | Where-Object { $_ -match '^\s*DB_DATABASE\s*=' } | Select-Object -First 1
$appDb = ($appDbLine -replace '^\s*DB_DATABASE\s*=\s*', '').Trim().Trim('"', "'")
if ($testConnection -ne 'mysql' -or $testDb -ne 'pscriptlab_testing' -or
    [string]::IsNullOrWhiteSpace($appDb) -or $testDb -eq $appDb -or
    (Test-Path '.\bootstrap\cache\config.php')) {
    throw 'STOP: PHPUnit isolation is not established (DB names, connection, or config cache).'
}
Record 'TEST_DATABASE_CONFIGURATION: PASS (pscriptlab_testing differs from app DB, no config cache)'

# This detects local PHP processes only, not remote workers or jobs.
$localWorkers = @(Get-CimInstance Win32_Process | Where-Object {
    $_.Name -match '^php(\.exe)?$' -and $_.CommandLine -match 'queue:work|queue:listen|schedule:work|schedule:run'
})
Record ("LOCAL_WORKER_PROCESS_COUNT: $($localWorkers.Count)")
if ($localWorkers.Count -gt 0) {
    throw 'STOP: Unexpected local queue/scheduler PHP processes; investigate before continuing.'
}

# These classes use mocked adapters, an in-memory SQLite queue, or the PHPUnit test database.
$tests = @(
    'ExistingDemoPositionScopeTest',
    'SlTpIsolatedWorkerHandlerExecutionTest',
    'SlTpDispatchWorkerPipelineTest',
    'BotScheduledActionReleaseLifecycleTest'
)
$pass = 0
foreach ($test in $tests) {
    $r = RunReadOnly "TEST $test" @('artisan','test',"--filter=$test",'--compact','--no-ansi') "$test.txt"
    $summary = Get-Content -LiteralPath $r.path | Where-Object { $_ -match 'Tests:' } | Select-Object -Last 1
    if ($summary) { Record ($summary.Trim()) }
    if ($r.exit -eq 0 -and $summary -match '\d+\s+passed') { $pass++ }
    else {
        $failure = Get-Content -LiteralPath $r.path | Where-Object { $_ -match 'FAILED\s+Tests|Fatal error|No tests found|Tests:' } | Select-Object -First 5
        foreach ($line in $failure) { Record ($line.Trim().Substring(0, [Math]::Min(170, $line.Trim().Length))) }
    }
}
Record ("TEST_CLASSES_PASSED: $pass/$($tests.Count)")

$readiness = RunReadOnly 'POSITION_READINESS' @('.\scripts\testing\InspectExistingSlTpDemoScope.php','--positions=9:97,10:98') 'position-readiness.json'
$inventory = RunReadOnly 'ISOLATION_INVENTORY' @('artisan','sl-tp:isolation-inventory','--json') 'isolation-inventory.json'
$preflight = RunReadOnly 'ACCEPTANCE_PREFLIGHT' @('.\scripts\testing\RunAutomaticSlTpDemoAcceptance.php','--stage=preflight') 'acceptance-preflight.json'

$localReady = $false
try {
    $r = Get-Content -LiteralPath $readiness.path -Raw | ConvertFrom-Json
    $localReady = $readiness.exit -eq 0 -and $r.local_scope_checks_passed -eq $true -and
                  $r.execution_authorized -eq $false -and $r.orders_submitted -eq $false
} catch {}
Record ("LOCAL_POSITION_SCOPE: $(if ($localReady) {'PASS'} else {'BLOCKED/UNVERIFIED'})")

# Only run exchange GET requests when local scopes remain valid and preflight succeeded.
if ($localReady -and $preflight.exit -eq 0 -and $inventory.exit -eq 0) {
    $observation = RunReadOnly 'MARKET_OBSERVATION' @('.\scripts\testing\RunAutomaticSlTpDemoAcceptance.php','--stage=observe','--reason=stop_loss','--positions=9:97,10:98') 'market-observation.json'
    Record ("OBSERVATION_ONLY: $($observation.exit -eq 0)")
    $tpObservation = RunReadOnly 'TAKE_PROFIT_OBSERVATION' @('.\scripts\testing\RunAutomaticSlTpDemoAcceptance.php','--stage=observe','--reason=take_profit','--positions=9:97,10:98') 'take-profit-observation.json'
    Record ("TAKE_PROFIT_OBSERVATION_ONLY: $($tpObservation.exit -eq 0)")
} else {
    Record 'MARKET_OBSERVATION: SKIPPED because local checks were not all clear'
}
Record 'EXCHANGE_EXECUTION_CONFIRMED: NO (no trading commands were run)'
Record 'NORMAL_WORKER_CLOSED_POSITION: NOT VERIFIED'
Record 'REAL_ORDERS_AUTHORIZED: NO'
Record 'REMOTE_WORKERS_AND_EXCHANGE_WIDE_ORDERS: NOT CHECKED'
$summaryPath = Join-Path $reportDir 'SUMMARY.txt'
$lines | Set-Content -Path $summaryPath -Encoding UTF8
Write-Host "`nUpload this summary: $summaryPath" -ForegroundColor Yellow
Write-Host "Keep JSON outputs and full logs locally in: $reportDir" -ForegroundColor Yellow
