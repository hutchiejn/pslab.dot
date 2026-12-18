# PineScriptLab - Revert Scheduled Open While Active v1
#
# Reverts ONLY the change that allowed "Open Position" to be selected in the
# Schedule Action dropdown while the bot already has an active position.
#
# Restored behavior:
#   - Schedule Action -> Open Position is disabled while $canOpenPosition is false.
#   - BotScheduledActionService again rejects creating a Scheduled Open while
#     the bot currently has an active position.
#   - The focused test file introduced solely for the relaxed behavior is removed.
#
# Preserved:
#   - Scheduled Actions UI Polish v3
#   - Close Position scheduling behavior
#   - Date/time browser timezone handling
#   - Scheduler-only execution
#   - All exchange/copy-trade behavior
#
# Run from repository root:
# powershell.exe -NoProfile -ExecutionPolicy Bypass -File ".\revert-scheduled-open-while-active-v1.ps1"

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
Write-Host 'PineScriptLab - Revert Scheduled Open While Active v1' -ForegroundColor Cyan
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

# Require the UI polish state so this revert cannot accidentally target an old view.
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

# Already reverted: allow a clean no-op if both production files are restored and
# the temporary test file is absent.
if ($ViewRelaxedCount -eq 0 -and $ViewOriginalCount -eq 1 -and
    $ServiceRelaxedCount -eq 0 -and $ServiceOriginalCount -eq 1 -and
    -not (Test-Path -LiteralPath $TestFile -PathType Leaf)) {
    Write-Host 'Scheduled Open while active is already reverted. No changes are necessary.' -ForegroundColor Green
    exit 0
}

if ($ViewRelaxedCount -ne 1) {
    Fail-Preflight ("Expected exactly one relaxed Scheduled Open view block, found $ViewRelaxedCount.")
}

if ($ViewOriginalCount -ne 0) {
    Fail-Preflight ("Original disabled Scheduled Open option already exists unexpectedly ($ViewOriginalCount occurrence(s)).")
}

if ($ServiceRelaxedCount -ne 1) {
    Fail-Preflight ("Expected exactly one relaxed Scheduled Open service block, found $ServiceRelaxedCount.")
}

if ($ServiceOriginalCount -ne 0) {
    Fail-Preflight ("Original active-position scheduling guard already exists unexpectedly ($ServiceOriginalCount occurrence(s)).")
}

# If the focused test exists, only remove it if it is clearly one of the files
# created by this Scheduled Open change or its test-only hotfix.
$TestExists = Test-Path -LiteralPath $TestFile -PathType Leaf
if ($TestExists) {
    $TestText = Normalize-Lf ([System.IO.File]::ReadAllText($TestFile))

    $KnownTest =
        $TestText.Contains('class BotScheduledActionOpenSchedulingTest extends TestCase') -and
        ($TestText.Contains('SCHEDULED_OPEN_WHILE_ACTIVE_V2') -or
         $TestText.Contains('SCHEDULED_OPEN_WHILE_ACTIVE_TEST_HOTFIX_V1'))

    if (-not $KnownTest) {
        Fail-Preflight 'BotScheduledActionOpenSchedulingTest.php exists but is not a known file from the relaxed Scheduled Open change.'
    }
}

$ViewPatched = $ViewText.Replace($RelaxedViewV2, $OriginalView)
$ServicePatched = $ServiceText.Replace($RelaxedServiceV2, $OriginalService)

# Final semantic verification before first write.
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

Write-Host 'Atomic preflight: PASS' -ForegroundColor Green
Write-Host ''

$Stamp = Get-Date -Format 'yyyyMMdd-HHmmss'
$ViewBackup = $ViewFile + '.' + $Stamp + '.bak'
$ServiceBackup = $ServiceFile + '.' + $Stamp + '.bak'
$TestBackup = $null

Copy-Item -LiteralPath $ViewFile -Destination $ViewBackup -Force
Copy-Item -LiteralPath $ServiceFile -Destination $ServiceBackup -Force
Write-Host ('Backup: ' + $ViewBackup)
Write-Host ('Backup: ' + $ServiceBackup)

if ($TestExists) {
    $TestBackup = $TestFile + '.' + $Stamp + '.bak'
    Copy-Item -LiteralPath $TestFile -Destination $TestBackup -Force
    Write-Host ('Backup: ' + $TestBackup)
}

try {
    Write-Utf8NoBomAtomic -Path $ViewFile -Content $ViewPatched
    Write-Utf8NoBomAtomic -Path $ServiceFile -Content $ServicePatched

    if ($TestExists) {
        Remove-Item -LiteralPath $TestFile -Force
    }

    Write-Host ''
    Write-Host '[REVERTED] Application/resources/views/user/bots/show.blade.php' -ForegroundColor Green
    Write-Host '[REVERTED] Application/app/Services/TradingBots/BotScheduledActionService.php' -ForegroundColor Green
    if ($TestExists) {
        Write-Host '[REMOVED]  Application/tests/Unit/TradingBots/BotScheduledActionOpenSchedulingTest.php' -ForegroundColor Green
    }

    $VerifyView = Normalize-Lf ([System.IO.File]::ReadAllText($ViewFile))
    $VerifyService = Normalize-Lf ([System.IO.File]::ReadAllText($ServiceFile))

    if (-not $VerifyView.Contains($OriginalView.Trim()) -or
        $VerifyView.Contains('SCHEDULED_OPEN_WHILE_ACTIVE_V2')) {
        throw 'Post-write view verification failed.'
    }

    if (-not $VerifyService.Contains('Close the current position before scheduling a new open action.') -or
        $VerifyService.Contains('SCHEDULED_OPEN_WHILE_ACTIVE_V2')) {
        throw 'Post-write service verification failed.'
    }

    if (Test-Path -LiteralPath $TestFile -PathType Leaf) {
        throw 'Focused Scheduled Open test file was not removed.'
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
    Write-Host 'Revert failed. Restoring backups...' -ForegroundColor Red

    Copy-Item -LiteralPath $ViewBackup -Destination $ViewFile -Force
    Copy-Item -LiteralPath $ServiceBackup -Destination $ServiceFile -Force

    if ($TestExists -and $TestBackup -and (Test-Path -LiteralPath $TestBackup -PathType Leaf)) {
        Copy-Item -LiteralPath $TestBackup -Destination $TestFile -Force
    }

    throw
}

Write-Host ''
Write-Host 'Source verification: PASS' -ForegroundColor Green
Write-Host ''
Write-Host 'Restored behavior:' -ForegroundColor Cyan
Write-Host '  - Schedule Action -> Open Position is disabled while a current position is active.'
Write-Host '  - Server again rejects creating a Scheduled Open while a current position exists.'
Write-Host '  - Close scheduling and all other Scheduled Actions behavior are unchanged.'
Write-Host ''
Write-Host 'Run:' -ForegroundColor Yellow
Write-Host '  cd Application'
Write-Host '  php artisan optimize:clear'
Write-Host '  npm run build'
Write-Host '  cd ..'
Write-Host ''
Write-Host '===================================================='
Write-Host ' SCHEDULED OPEN WHILE ACTIVE REVERT COMPLETE'
Write-Host '===================================================='
