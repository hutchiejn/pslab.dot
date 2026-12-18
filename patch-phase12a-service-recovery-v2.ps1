$ErrorActionPreference = 'Stop'

$ProjectRoot = 'C:\ProgramData\envkit\projects\pscriptlab'
$AppRoot = Join-Path $ProjectRoot 'Application'

Set-Location $AppRoot

Write-Host 'PineScriptLab Phase 12A Service Recovery v2'
Write-Host "Application: $AppRoot"
Write-Host 'REFERENCE_REPO_MUTATION=NO'
Write-Host 'DATABASE_MIGRATION=NO'
Write-Host 'LIVE_EXCHANGE_CALLS=NO'
Write-Host ''

$orderTarget = Join-Path $AppRoot 'app\Services\TradingBots\BotOrderExecutionService.php'
$scheduledTarget = Join-Path $AppRoot 'app\Services\TradingBots\BotScheduledActionExecutionService.php'

$expectedOrderHash = '3AA209811A0FF343604F804D5B327F47E1EF8AB3D61E1EA94DF7D0C98F2C9A1E'
$expectedScheduledHash = 'AEB1252182653AA407367A4BE4D90801A1B0909BE10584F2E5C0E9A3B966432D'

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

function Replace-NormalizedExactlyOnce {
    param(
        [string]$Content,
        [string]$Old,
        [string]$New,
        [string]$Label
    )

    $normalizedContent = $Content.Replace("`r`n", "`n")
    $normalizedOld = $Old.Replace("`r`n", "`n")
    $normalizedNew = $New.Replace("`r`n", "`n")

    $count = ([regex]::Matches(
        $normalizedContent,
        [regex]::Escape($normalizedOld)
    )).Count

    if ($count -ne 1) {
        throw "$Label expected exactly one normalized source match; found $count."
    }

    return $normalizedContent.Replace($normalizedOld, $normalizedNew)
}

Write-Host '==> Preflight recovered Phase 12A4 pre-final state'

Require-Hash $orderTarget $expectedOrderHash
Require-Hash $scheduledTarget $expectedScheduledHash

$stamp = Get-Date -Format 'yyyyMMdd-HHmmss'
$backupDir = Join-Path $ProjectRoot ".phase12a-service-recovery-v2-backup-$stamp"

New-Item -ItemType Directory -Path $backupDir | Out-Null
Copy-Item $scheduledTarget (Join-Path $backupDir 'BotScheduledActionExecutionService.php')

Write-Host "Backup: $backupDir"
Write-Host ''

$content = [System.IO.File]::ReadAllText($scheduledTarget)

Write-Host '==> Recover scheduled CLOSE durable identity and reconciliation'

$old = @'
                if (!$trackedPositionId || !$activePositionId || $activePositionId !== $trackedPositionId) {
                    return $this->finish(
                        $scheduledAction,
                        BotScheduledAction::STATUS_SKIPPED,
                        'The position selected when this scheduled close triggered is no longer open.'
                    );
                }

                $result = $this->orderExecutionService->executeScheduledClose($bot, $trackedPositionId);
'@

$new = @'
                if (!$trackedPositionId) {
                    return $this->finish(
                        $scheduledAction,
                        BotScheduledAction::STATUS_SKIPPED,
                        'The position selected when this scheduled close triggered is no longer available.'
                    );
                }

                if ($activePositionId !== null && $activePositionId !== $trackedPositionId) {
                    return $this->finish(
                        $scheduledAction,
                        BotScheduledAction::STATUS_SKIPPED,
                        'The position selected when this scheduled close triggered is no longer open.'
                    );
                }

                $result = $this->orderExecutionService->executeScheduledClose(
                    $bot,
                    $trackedPositionId,
                    $scheduledAction->id
                );
'@

$content = Replace-NormalizedExactlyOnce `
    -Content $content `
    -Old $old `
    -New $new `
    -Label 'scheduled CLOSE recovery'

Write-Host '==> Recover scheduled OPEN durable identity'

$old = @'
                $result = $scheduledAction->sl_tp_config !== null
                    ? $this->orderExecutionService->executeScheduledOpen(
                        $bot,
                        (string) $scheduledAction->position_type,
                        $scheduledAction->sl_tp_config
                    )
                    : $this->orderExecutionService->executeScheduledOpen(
                        $bot,
                        (string) $scheduledAction->position_type
                    );
'@

$new = @'
                $result = $scheduledAction->sl_tp_config !== null
                    ? $this->orderExecutionService->executeScheduledOpen(
                        $bot,
                        (string) $scheduledAction->position_type,
                        $scheduledAction->sl_tp_config,
                        $scheduledAction->id
                    )
                    : $this->orderExecutionService->executeScheduledOpen(
                        $bot,
                        (string) $scheduledAction->position_type,
                        null,
                        $scheduledAction->id
                    );
'@

$content = Replace-NormalizedExactlyOnce `
    -Content $content `
    -Old $old `
    -New $new `
    -Label 'scheduled OPEN recovery'

Write-Host '==> Recover pending scheduled-action retry semantics'

$old = @'
    protected function isRetryableResult(array $result): bool
    {
        if (($result['status'] ?? null) !== 'ignored') {
            return false;
        }

        $message = strtolower((string) ($result['message'] ?? ''));

        return str_contains($message, 'another order is already being processed')
            || str_contains($message, 'cooldown active after close');
    }
'@

$new = @'
    protected function isRetryableResult(array $result): bool
    {
        if (($result['status'] ?? null) === 'pending') {
            return true;
        }

        if (($result['status'] ?? null) !== 'ignored') {
            return false;
        }

        $message = strtolower((string) ($result['message'] ?? ''));

        return str_contains($message, 'another order is already being processed')
            || str_contains($message, 'cooldown active after close');
    }
'@

$content = Replace-NormalizedExactlyOnce `
    -Content $content `
    -Old $old `
    -New $new `
    -Label 'pending retry recovery'

[System.IO.File]::WriteAllText(
    $scheduledTarget,
    $content,
    [System.Text.UTF8Encoding]::new($false)
)

Write-Host ''
Write-Host '==> PHP syntax'

php -l $orderTarget
if ($LASTEXITCODE -ne 0) {
    throw 'BotOrderExecutionService.php syntax failed.'
}

php -l $scheduledTarget
if ($LASTEXITCODE -ne 0) {
    throw 'BotScheduledActionExecutionService.php syntax failed.'
}

Write-Host ''
Write-Host '==> Post-write hashes'

Get-FileHash $orderTarget,$scheduledTarget -Algorithm SHA256 |
    Select-Object Hash,Path |
    Format-Table -AutoSize

Write-Host ''
Write-Host '==> Focused accepted Phase 12A regression gate'

php artisan test `
    tests/Unit/TradingBots/BotCloseOrderIdempotencyTest.php `
    tests/Feature/TradingBots/BotScheduledActionReleaseLifecycleTest.php `
    tests/Feature/TradingBots/ScheduledOpenPositionSpecificSlTpTest.php

$testExit = $LASTEXITCODE

Write-Host ''
Write-Host "FOCUSED_EXIT_CODE=$testExit"

if ($testExit -ne 0) {
    throw 'Phase 12A focused service regression gate failed.'
}

Write-Host ''
Write-Host '[PHASE 12A SERVICE RECOVERY V2 PASS]'