$ErrorActionPreference = 'Stop'

$ProjectRoot = 'C:\ProgramData\envkit\projects\pscriptlab'
$AppRoot = Join-Path $ProjectRoot 'Application'

Set-Location $AppRoot

Write-Host 'PineScriptLab Phase 12A Order Recovery v3'
Write-Host "Application: $AppRoot"
Write-Host 'REFERENCE_REPO_MUTATION=NO'
Write-Host 'DATABASE_MIGRATION=NO'
Write-Host 'LIVE_EXCHANGE_CALLS=NO'
Write-Host ''

$orderPath = Join-Path $AppRoot 'app\Services\TradingBots\BotOrderExecutionService.php'
$scheduledPath = Join-Path $AppRoot 'app\Services\TradingBots\BotScheduledActionExecutionService.php'

$expectedOrderHash = '3AA209811A0FF343604F804D5B327F47E1EF8AB3D61E1EA94DF7D0C98F2C9A1E'
$expectedScheduledHash = '2F750535C67F7641CA4D513BDD3E2D18C3DFE63C55E4970B5415D7D27B78D213'

function Require-Hash {
    param(
        [string]$Path,
        [string]$Expected
    )

    if (-not (Test-Path $Path)) {
        throw "Required file missing: $Path"
    }

    $actual = (Get-FileHash $Path -Algorithm SHA256).Hash

    if ($actual -ne $Expected) {
        throw "SHA mismatch: $Path`nExpected: $Expected`nActual:   $actual"
    }

    Write-Host "SHA PASS  $Path"
}

Write-Host '==> Preflight current recovery state'

Require-Hash $orderPath $expectedOrderHash
Require-Hash $scheduledPath $expectedScheduledHash

$stamp = Get-Date -Format 'yyyyMMdd-HHmmss'
$backupDir = Join-Path $ProjectRoot ".phase12a-order-recovery-v3-backup-$stamp"

New-Item -ItemType Directory -Path $backupDir | Out-Null
Copy-Item $orderPath (Join-Path $backupDir 'BotOrderExecutionService.php')

Write-Host "Backup: $backupDir"
Write-Host ''

Write-Host '==> Recover scheduled CLOSE retry before active-position rejection'

$content = [System.IO.File]::ReadAllText($orderPath)
$normalized = $content.Replace("`r`n", "`n")

$old = @'
            if ($event->action === 'close_only' && isset($event->expected_position_id)) {
                $activePositionId = $bot->activePosition()->value('id');

                if (!$activePositionId || (int) $activePositionId !== (int) $event->expected_position_id) {
                    return $this->result('ignored', 'The scheduled close position changed before execution.');
                }
            }
'@

$new = @'
            if ($event->action === 'close_only' && isset($event->expected_position_id)) {
                $existingCloseExecution = $this->existingCloseExecution($bot, $event);

                if ($existingCloseExecution) {
                    if ($existingCloseExecution->bot_position_id === null
                        || (int) $existingCloseExecution->bot_position_id !== (int) $event->expected_position_id
                    ) {
                        return $this->result(
                            'ignored',
                            'The scheduled close execution does not match the originally selected position.'
                        );
                    }
                } else {
                    $activePositionId = $bot->activePosition()->value('id');

                    if (!$activePositionId
                        || (int) $activePositionId !== (int) $event->expected_position_id
                    ) {
                        return $this->result(
                            'ignored',
                            'The scheduled close position changed before execution.'
                        );
                    }
                }
            }
'@

$old = $old.Replace("`r`n", "`n")
$new = $new.Replace("`r`n", "`n")

$count = ([regex]::Matches(
    $normalized,
    [regex]::Escape($old)
)).Count

if ($count -ne 1) {
    throw "Scheduled CLOSE guard expected exactly one match; found $count."
}

$normalized = $normalized.Replace($old, $new)

[System.IO.File]::WriteAllText(
    $orderPath,
    $normalized,
    [System.Text.UTF8Encoding]::new($false)
)

Write-Host ''
Write-Host '==> PHP syntax'

php -l $orderPath

if ($LASTEXITCODE -ne 0) {
    throw 'BotOrderExecutionService.php syntax failed.'
}

Write-Host ''
Write-Host '==> Recovered order-service hash'

$orderHash = (Get-FileHash $orderPath -Algorithm SHA256).Hash
Write-Host "ORDER_SERVICE_SHA256=$orderHash"
Write-Host "HISTORICAL_ACCEPTED_SHA256=4A84BB97E57F4EC43006F28A703B58804B923FC0F7142393FEF563E25C795AD4"

if ($orderHash -eq '4A84BB97E57F4EC43006F28A703B58804B923FC0F7142393FEF563E25C795AD4') {
    Write-Host 'HISTORICAL_HASH_MATCH=YES'
} else {
    Write-Host 'HISTORICAL_HASH_MATCH=NO'
}

Write-Host ''
Write-Host '==> Previously failing scheduled CLOSE recovery test'

php artisan test `
    tests/Unit/TradingBots/BotCloseOrderIdempotencyTest.php `
    --filter=scheduled_close_retry_resumes_existing_durable_execution_after_position_is_no_longer_active

$singleExit = $LASTEXITCODE

Write-Host "SINGLE_TEST_EXIT_CODE=$singleExit"

if ($singleExit -ne 0) {
    throw 'Scheduled CLOSE durable recovery test still fails.'
}

Write-Host ''
Write-Host '==> Full accepted Phase 12A service regression gate'

php artisan test `
    tests/Unit/TradingBots/BotCloseOrderIdempotencyTest.php `
    tests/Feature/TradingBots/BotScheduledActionReleaseLifecycleTest.php `
    tests/Feature/TradingBots/ScheduledOpenPositionSpecificSlTpTest.php

$focusedExit = $LASTEXITCODE

Write-Host ''
Write-Host "FOCUSED_EXIT_CODE=$focusedExit"

if ($focusedExit -ne 0) {
    throw 'Phase 12A service regression gate failed.'
}

Write-Host ''
Write-Host '[PHASE 12A ORDER RECOVERY V3 PASS]'