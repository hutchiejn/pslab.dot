Set-StrictMode -Version Latest
$ErrorActionPreference = 'Stop'

Write-Host ''
Write-Host 'PineScriptLab Phase 3 Guest Copy-Trade 500 Diagnostic v1' -ForegroundColor Cyan

$Root = (Get-Location).Path
$App = Join-Path $Root 'Application'
$TestRelative = 'Application\tests\Feature\TradingBots\UserBotLifecycleControllerTest.php'
$TestPath = Join-Path $Root $TestRelative
$Timestamp = Get-Date -Format 'yyyyMMdd-HHmmss'
$BackupRoot = $Root + '.phase3-guest-diagnostic-backup-' + $Timestamp
$BackupPath = Join-Path $BackupRoot $TestRelative

if (-not (Test-Path -LiteralPath $TestPath -PathType Leaf)) {
    throw 'UserBotLifecycleControllerTest.php not found. Run this script from the PineScriptLab project root.'
}

$Php = Get-Command php -ErrorAction SilentlyContinue
if ($Php) {
    $PhpCommand = $Php.Source
} elseif (Test-Path -LiteralPath 'C:\ProgramData\envkit\bin\php.bat') {
    $PhpCommand = 'C:\ProgramData\envkit\bin\php.bat'
} else {
    throw 'PHP executable not found.'
}

Write-Host ('Root: ' + $Root)
Write-Host ('PHP command: ' + $PhpCommand)
Write-Host ('Temporary backup: ' + $BackupRoot)
Write-Host ''

$Original = [System.IO.File]::ReadAllText($TestPath)

$Pattern = '(?ms)(function\s+test_guest_can_view_copy_trade_invitation_page\s*\([^)]*\)\s*(?::\s*[A-Za-z_\\][A-Za-z0-9_\\]*)?\s*\{\s*)'
$Match = [regex]::Match($Original, $Pattern)

if (-not $Match.Success) {
    throw 'Could not locate test_guest_can_view_copy_trade_invitation_page(). No file was changed.'
}

if ($Original.Contains('PSLAB_PHASE3_GUEST_EXCEPTION_DIAGNOSTIC_V1')) {
    throw 'Diagnostic marker already exists in the test file. Restore the file before rerunning.'
}

New-Item -ItemType Directory -Path (Split-Path -Parent $BackupPath) -Force | Out-Null
Copy-Item -LiteralPath $TestPath -Destination $BackupPath -Force

$Insertion = @"
        // PSLAB_PHASE3_GUEST_EXCEPTION_DIAGNOSTIC_V1
        `$this->withoutExceptionHandling();

"@

$Modified = $Original.Insert($Match.Index + $Match.Length, $Insertion)
[System.IO.File]::WriteAllText(
    $TestPath,
    $Modified,
    [System.Text.UTF8Encoding]::new($false)
)

$ExitCode = 999

try {
    Write-Host 'Running the existing guest invitation test with Laravel exception handling disabled...' -ForegroundColor Cyan
    Write-Host 'The test is expected to fail; the purpose is to expose the real exception/stack trace.' -ForegroundColor DarkGray
    Write-Host ''

    Push-Location $App
    try {
        & $PhpCommand artisan test 'tests\Feature\TradingBots\UserBotLifecycleControllerTest.php' --filter=guest_can_view_copy_trade_invitation_page
        $ExitCode = $LASTEXITCODE
    }
    finally {
        Pop-Location
    }

    Write-Host ''
    Write-Host ('Diagnostic test exit code: ' + $ExitCode)

    $LogDir = Join-Path $App 'storage\logs'
    if (Test-Path -LiteralPath $LogDir -PathType Container) {
        $LatestLog = Get-ChildItem -LiteralPath $LogDir -File -ErrorAction SilentlyContinue |
            Sort-Object LastWriteTime -Descending |
            Select-Object -First 1

        if ($LatestLog) {
            Write-Host ''
            Write-Host ('Latest Laravel log: ' + $LatestLog.FullName) -ForegroundColor Cyan
            Write-Host '--- LAST 120 LOG LINES ---' -ForegroundColor DarkGray
            Get-Content -LiteralPath $LatestLog.FullName -Tail 120 -ErrorAction SilentlyContinue
            Write-Host '--- END LOG TAIL ---' -ForegroundColor DarkGray
        } else {
            Write-Host ''
            Write-Host 'No Laravel log file was found to tail.' -ForegroundColor Yellow
        }
    }
}
finally {
    Copy-Item -LiteralPath $BackupPath -Destination $TestPath -Force
    Write-Host ''
    Write-Host '[RESTORED] UserBotLifecycleControllerTest.php restored to its original contents.' -ForegroundColor Green
}

Write-Host ''
Write-Host 'Diagnostic complete. No application feature code was changed.' -ForegroundColor Green
Write-Host 'Send the complete console output so the exact 500 can be fixed without guessing.'
