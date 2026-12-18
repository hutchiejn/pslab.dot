# PineScriptLab - Revert Scheduled Open While Active v2
#
# v2 is partial-state aware.
# It supports the case where BotScheduledActionService.php was already reverted
# manually while show.blade.php and/or the temporary focused test still need cleanup.
#
# Reverts ONLY the change that allowed "Open Position" to be selected in the
# Schedule Action dropdown while the bot already has an active position.
#
# Restored behavior:
#   - Schedule Action -> Open Position is disabled while $canOpenPosition is false.
#   - BotScheduledActionService rejects creating a Scheduled Open while
#     the bot currently has an active position.
#   - The temporary focused test introduced only for the relaxed behavior is removed.
#
# Preserved:
#   - Scheduled Actions UI Polish v3
#   - Close Position scheduling behavior
#   - Date/time browser timezone handling
#   - Scheduler-only execution
#   - All exchange/copy-trade behavior
#
# Run from repository root:
# powershell.exe -NoProfile -ExecutionPolicy Bypass -File ".\revert-scheduled-open-while-active-v2.ps1"

Set-StrictMode -Version Latest
$ErrorActionPreference = 'Stop'

$Root = (Get-Location).Path
$AgentsFile = Join-Path $Root 'AGENTS.md'
$ViewFile = Join-Path $Root 'Application\resources\views\user\bots\show.blade.php'
$ServiceFile = Join-Path $Root 'Application\app\Services\TradingBots\BotScheduledActionService.php'
$TestFile = Join-Path $Root 'Application\tests\Unit\TradingBots\BotScheduledActionOpenSchedulingTest.php'

function Fail-Preflight {
    param([string]$Message)
    throw ($Message + ' No files were changed.')
}

function Normalize-Lf {
    param([string]$Text)
    return ($Text -replace "`r`n", "`n" -replace "`r", "`n")
}

function Count-Literal {
    param([string]$Text, [string]$Needle)
    if ([string]::IsNullOrEmpty($Needle)) { return 0 }
    return ([regex]::Matches($Text, [regex]::Escape($Needle))).Count
}

function Write-Utf8NoBomAtomic {
    param([string]$Path, [string]$Content)

    $Directory = Split-Path -Parent $Path
    $Temp = $Path + '.scheduled-open-revert.tmp.' + [guid]::NewGuid().ToString('N')
    $Utf8NoBom = New-Object System.Text.UTF8Encoding($false)

    try {
        [System.IO.File]::WriteAllText($Temp, (Normalize-Lf $Content), $Utf8NoBom)
        Move-Item -LiteralPath $Temp -Destination $Path -Force
    }
    finally {
        if (Test-Path -LiteralPath $Temp) {
            Remove-Item -LiteralPath $Temp -Force -ErrorAction SilentlyContinue
        }
    }
}

Write-Host ''
Write-Host 'PineScriptLab - Revert Scheduled Open While Active v2' -ForegroundColor Cyan
Write-Host ('Root: ' + $Root)
Write-Host ''

foreach ($Required in @($AgentsFile, $ViewFile, $ServiceFile)) {
    if (-not (Test-Path -LiteralPath $Required -PathType Leaf)) {
        Fail-Preflight ('Required file not found: ' + $Required)
    }
}

$AgentsText = [System.IO.File]::ReadAllText($AgentsFile)
if (-not $AgentsText.Contains('## Ponytail (Always On)')) {
    Fail-Preflight 'AGENTS.md exists, but the expected PineScriptLab repository rules were not detected.'
}

$ViewText = Normalize-Lf ([System.IO.File]::ReadAllText($ViewFile))
$ServiceText = Normalize-Lf ([System.IO.File]::ReadAllText($ServiceFile))

if (-not $ViewText.Contains('SCHEDULED_ACTION_UI_POLISH_V3')) {
    Fail-Preflight 'Scheduled Actions UI Polish v3 was not detected in show.blade.php.'
}

$RelaxedViewV2 = @'
                            {{-- SCHEDULED_OPEN_WHILE_ACTIVE_V2 --}}
                            <option value="open">Open Position</option>
'@

$OriginalView = @'
                            <option value="open" {{ !$canOpenPosition ? 'disabled' : '' }}>Open Position</option>
'@

$RelaxedServiceV2 = @'
        // SCHEDULED_OPEN_WHILE_ACTIVE_V2
        // A Scheduled Open may be created while another position is open.
        // Execution remains authoritative: if a position is still open when
        // the trigger fires, BotOrderExecutionService ignores the entry and
        // the Scheduled Action is terminally skipped instead of stacking.
'@

$OriginalService = @'
        if ($bot->activePosition) {
            throw ValidationException::withMessages(['action' => 'Close the current position before scheduling a new open action.']);
        }

'@

$ViewRelaxedCount = Count-Literal $ViewText $RelaxedViewV2
$ViewOriginalCount = Count-Literal $ViewText $OriginalView
$ServiceRelaxedCount = Count-Literal $ServiceText $RelaxedServiceV2
$ServiceOriginalCount = Count-Literal $ServiceText $OriginalService

# Each production file may independently be either:
#   relaxed state (needs revert), or
#   original state (already reverted).
if (-not (
    ($ViewRelaxedCount -eq 1 -and $ViewOriginalCount -eq 0) -or
    ($ViewRelaxedCount -eq 0 -and $ViewOriginalCount -eq 1)
)) {
    Fail-Preflight (
        'Unexpected Schedule Action view state. Relaxed block count=' +
        $ViewRelaxedCount + ', original block count=' + $ViewOriginalCount + '.'
    )
}

if (-not (
    ($ServiceRelaxedCount -eq 1 -and $ServiceOriginalCount -eq 0) -or
    ($ServiceRelaxedCount -eq 0 -and $ServiceOriginalCount -eq 1)
)) {
    Fail-Preflight (
        'Unexpected Scheduled Open service state. Relaxed block count=' +
        $ServiceRelaxedCount + ', original block count=' + $ServiceOriginalCount + '.'
    )
}

$ViewNeedsRevert = ($ViewRelaxedCount -eq 1)
$ServiceNeedsRevert = ($ServiceRelaxedCount -eq 1)

$TestExists = Test-Path -LiteralPath $TestFile -PathType Leaf
if ($TestExists) {
    $TestText = Normalize-Lf ([System.IO.File]::ReadAllText($TestFile))

    $KnownTest =
        $TestText.Contains('class BotScheduledActionOpenSchedulingTest extends TestCase') -and
        ($TestText.Contains('SCHEDULED_OPEN_WHILE_ACTIVE_V2') -or
         $TestText.Contains('SCHEDULED_OPEN_WHILE_ACTIVE_TEST_HOTFIX_V1'))

    if (-not $KnownTest) {
        Fail-Preflight 'BotScheduledActionOpenSchedulingTest.php exists but is not a known temporary test from the relaxed Scheduled Open change.'
    }
}

if (-not $ViewNeedsRevert -and -not $ServiceNeedsRevert -and -not $TestExists) {
    Write-Host 'Scheduled Open while active is already fully reverted. No changes are necessary.' -ForegroundColor Green
    exit 0
}

$ViewPatched = $ViewText
if ($ViewNeedsRevert) {
    $ViewPatched = $ViewText.Replace($RelaxedViewV2, $OriginalView)
}

$ServicePatched = $ServiceText
if ($ServiceNeedsRevert) {
    $ServicePatched = $ServiceText.Replace($RelaxedServiceV2, $OriginalService)
}

# Verify final desired state before first write.
if ((Count-Literal $ViewPatched $OriginalView) -ne 1 -or
    $ViewPatched.Contains('SCHEDULED_OPEN_WHILE_ACTIVE_V2')) {
    Fail-Preflight 'Generated reverted view verification failed.'
}

if ((Count-Literal $ServicePatched $OriginalService) -ne 1 -or
    $ServicePatched.Contains('SCHEDULED_OPEN_WHILE_ACTIVE_V2')) {
    Fail-Preflight 'Generated reverted service verification failed.'
}

foreach ($MustRemain in @(
    'trackedClosePositionId(',
    'resolveScheduleTimezone(',
    'Child bots cannot own scheduled actions'
)) {
    if (-not $ServicePatched.Contains($MustRemain)) {
        Fail-Preflight ('Revert would remove unrelated Scheduled Actions behavior: ' + $MustRemain)
    }
}

$ChangeCount = 0
if ($ViewNeedsRevert) { $ChangeCount++ }
if ($ServiceNeedsRevert) { $ChangeCount++ }
if ($TestExists) { $ChangeCount++ }

Write-Host ('Atomic preflight: PASS. Changes required: ' + $ChangeCount) -ForegroundColor Green
if (-not $ServiceNeedsRevert) {
    Write-Host '  BotScheduledActionService.php: already manually reverted; will not be rewritten.' -ForegroundColor DarkGray
}
if (-not $ViewNeedsRevert) {
    Write-Host '  show.blade.php: already reverted; will not be rewritten.' -ForegroundColor DarkGray
}
Write-Host ''

$Stamp = Get-Date -Format 'yyyyMMdd-HHmmss'
$Backups = @{}
$RemovedTestBackup = $null

if ($ViewNeedsRevert) {
    $Backup = $ViewFile + '.' + $Stamp + '.bak'
    Copy-Item -LiteralPath $ViewFile -Destination $Backup -Force
    $Backups[$ViewFile] = $Backup
    Write-Host ('Backup: ' + $Backup)
}

if ($ServiceNeedsRevert) {
    $Backup = $ServiceFile + '.' + $Stamp + '.bak'
    Copy-Item -LiteralPath $ServiceFile -Destination $Backup -Force
    $Backups[$ServiceFile] = $Backup
    Write-Host ('Backup: ' + $Backup)
}

if ($TestExists) {
    $RemovedTestBackup = $TestFile + '.' + $Stamp + '.bak'
    Copy-Item -LiteralPath $TestFile -Destination $RemovedTestBackup -Force
    Write-Host ('Backup: ' + $RemovedTestBackup)
}

try {
    if ($ViewNeedsRevert) {
        Write-Utf8NoBomAtomic -Path $ViewFile -Content $ViewPatched
        Write-Host '[REVERTED] Application/resources/views/user/bots/show.blade.php' -ForegroundColor Green
    }

    if ($ServiceNeedsRevert) {
        Write-Utf8NoBomAtomic -Path $ServiceFile -Content $ServicePatched
        Write-Host '[REVERTED] Application/app/Services/TradingBots/BotScheduledActionService.php' -ForegroundColor Green
    }
    else {
        Write-Host '[UNCHANGED] Application/app/Services/TradingBots/BotScheduledActionService.php (already reverted)' -ForegroundColor DarkGray
    }

    if ($TestExists) {
        Remove-Item -LiteralPath $TestFile -Force
        Write-Host '[REMOVED]  Application/tests/Unit/TradingBots/BotScheduledActionOpenSchedulingTest.php' -ForegroundColor Green
    }

    $VerifyView = Normalize-Lf ([System.IO.File]::ReadAllText($ViewFile))
    $VerifyService = Normalize-Lf ([System.IO.File]::ReadAllText($ServiceFile))

    if ((Count-Literal $VerifyView $OriginalView) -ne 1 -or
        $VerifyView.Contains('SCHEDULED_OPEN_WHILE_ACTIVE_V2')) {
        throw 'Post-write view verification failed.'
    }

    if ((Count-Literal $VerifyService $OriginalService) -ne 1 -or
        $VerifyService.Contains('SCHEDULED_OPEN_WHILE_ACTIVE_V2')) {
        throw 'Post-write service verification failed.'
    }

    if (Test-Path -LiteralPath $TestFile -PathType Leaf) {
        throw 'Temporary Scheduled Open test file was not removed.'
    }

    $Php = Get-Command php -ErrorAction SilentlyContinue
    if ($Php) {
        & $Php.Source -l $ServiceFile | Out-Host
        if ($LASTEXITCODE -ne 0) {
            throw 'PHP syntax validation failed for BotScheduledActionService.php.'
        }
    }
}
catch {
    Write-Host ''
    Write-Host 'Revert failed. Restoring only files changed by this run...' -ForegroundColor Red

    foreach ($Target in $Backups.Keys) {
        Copy-Item -LiteralPath $Backups[$Target] -Destination $Target -Force
    }

    if ($TestExists -and $RemovedTestBackup -and
        (Test-Path -LiteralPath $RemovedTestBackup -PathType Leaf)) {
        Copy-Item -LiteralPath $RemovedTestBackup -Destination $TestFile -Force
    }

    throw
}

Write-Host ''
Write-Host 'Source verification: PASS' -ForegroundColor Green
Write-Host ''
Write-Host 'Restored behavior:' -ForegroundColor Cyan
Write-Host '  - Schedule Action -> Open Position is disabled while a current position is active.'
Write-Host '  - Server rejects creating a Scheduled Open while a current position exists.'
Write-Host '  - Close scheduling and all other Scheduled Actions behavior remain unchanged.'
Write-Host ''
Write-Host 'Run:' -ForegroundColor Yellow
Write-Host '  cd Application'
Write-Host '  php artisan optimize:clear'
Write-Host '  npm run build'
Write-Host '  cd ..'
Write-Host ''
Write-Host '===================================================='
Write-Host ' SCHEDULED OPEN WHILE ACTIVE REVERT v2 COMPLETE'
Write-Host '===================================================='
