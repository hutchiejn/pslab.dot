$ErrorActionPreference = 'Stop'

$ProjectRoot = 'C:\ProgramData\envkit\projects\pscriptlab'
$AppRoot = Join-Path $ProjectRoot 'Application'

Set-Location $AppRoot

Write-Host 'PineScriptLab Phase 12A Service Recovery v1'
Write-Host "Application: $AppRoot"
Write-Host 'REFERENCE_REPO_MUTATION=NO'
Write-Host 'DATABASE_MIGRATION=NO'
Write-Host 'LIVE_EXCHANGE_CALLS=NO'
Write-Host ''

$orderTarget = Join-Path $AppRoot 'app\Services\TradingBots\BotOrderExecutionService.php'
$orderSource = Join-Path $AppRoot 'app\Services\TradingBots\BotOrderExecutionService.php.phase12a4-v2-backup-20260925-221742'

$scheduledTarget = Join-Path $AppRoot 'app\Services\TradingBots\BotScheduledActionExecutionService.php'
$scheduledSource = Join-Path $AppRoot 'app\Services\TradingBots\BotScheduledActionExecutionService.php.phase12a4-v2-backup-20260925-221742'

$testClose = Join-Path $AppRoot 'tests\Unit\TradingBots\BotCloseOrderIdempotencyTest.php'
$testRelease = Join-Path $AppRoot 'tests\Feature\TradingBots\BotScheduledActionReleaseLifecycleTest.php'
$testSlTp = Join-Path $AppRoot 'tests\Feature\TradingBots\ScheduledOpenPositionSpecificSlTpTest.php'

function Assert-Hash {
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

function Replace-ExactlyOnce {
    param(
        [string]$Content,
        [string]$Old,
        [string]$New,
        [string]$Label
    )

    $count = ([regex]::Matches(
        $Content,
        [regex]::Escape($Old)
    )).Count

    if ($count -ne 1) {
        throw "$Label expected exactly one source match; found $count."
    }

    return $Content.Replace($Old, $New)
}

Write-Host '==> Preflight current rollback state'

Assert-Hash $orderTarget '3F621ED6F07A19BFDDEC10E757D11C87634D7FC14E158F05D489486B01801FFA'
Assert-Hash $orderSource '3AA209811A0FF343604F804D5B327F47E1EF8AB3D61E1EA94DF7D0C98F2C9A1E'

Assert-Hash $scheduledTarget 'AEB1252182653AA407367A4BE4D90801A1B0909BE10584F2E5C0E9A3B966432D'
Assert-Hash $scheduledSource 'AEB1252182653AA407367A4BE4D90801A1B0909BE10584F2E5C0E9A3B966432D'

Write-Host ''
Write-Host '==> Verify accepted Phase 12A regression tests'

Assert-Hash $testClose '0B6FBDBFB6CEE1A2D92384FBF893303062AD5604354BE77961D5B4F7378FE93C'
Assert-Hash $testRelease 'BC9D4F67BADA7C94DC247B1C557D01207465F3C730E08B18A202CF7F0B9B2C7A'
Assert-Hash $testSlTp '8FB44A735085A108D4B9A31DA1DFF882EC49F1A3B7582CE39FC9EE6651D29ED3'

$stamp = Get-Date -Format 'yyyyMMdd-HHmmss'
$backupDir = Join-Path $ProjectRoot ".phase12a-service-recovery-v1-backup-$stamp"

New-Item -ItemType Directory -Path $backupDir | Out-Null

Copy-Item $orderTarget (Join-Path $backupDir 'BotOrderExecutionService.php')
Copy-Item $scheduledTarget (Join-Path $backupDir 'BotScheduledActionExecutionService.php')

Write-Host ''
Write-Host "Backup: $backupDir"

Write-Host ''
Write-Host '==> Restore surviving Phase 12A pre-final order service'

Copy-Item $orderSource $orderTarget -Force

Write-Host ''
Write-Host '==> Recover final scheduled-action identity/retry contract'

Copy-Item $scheduledSource $scheduledTarget -Force

$content = [System.IO.File]::ReadAllText($scheduledTarget)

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

$content = Replace-ExactlyOnce `
    -Content $content `
    -Old $old `
    -New $new `
    -Label 'scheduled CLOSE reconciliation'

$old = @'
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

$content = Replace-ExactlyOnce `
    -Content $content `
    -Old $old `
    -New $new `
    -Label 'scheduled OPEN durable identity'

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

$content = Replace-ExactlyOnce `
    -Content $content `
    -Old $old `
    -New $new `
    -Label 'pending scheduled-action retry'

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
Write-Host '==> Focused Phase 12A service regression gate'

php artisan test `
    tests/Unit/TradingBots/BotCloseOrderIdempotencyTest.php `
    tests/Feature/TradingBots/BotScheduledActionReleaseLifecycleTest.php `
    tests/Feature/TradingBots/ScheduledOpenPositionSpecificSlTpTest.php

if ($LASTEXITCODE -ne 0) {
    throw 'Phase 12A service regression gate failed.'
}

Write-Host ''
Write-Host '[PHASE 12A SERVICE RECOVERY V1 PASS]'