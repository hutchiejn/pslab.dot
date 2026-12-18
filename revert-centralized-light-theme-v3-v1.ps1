# PineScriptLab - Revert Centralized Light Theme v3 v1
#
# Purpose:
#   Completely undo the system-wide Centralized Light Theme v3 migration by
#   restoring the exact timestamped backups created by that patch.
#
# Why this approach:
#   The centralization patch moved many light-mode rules across many CSS files.
#   Reconstructing the old cascade manually would be risky. The v3 patch created
#   timestamped backups before mutation, so this rollback restores those exact
#   files byte-for-byte.
#
# Reverts:
#   - all source/public CSS files modified by the centralization run
#   - assets/main/css/light-theme.css
#   - Application/resources/css/main.css
#   - Application/vite.config.js
#   - Application/resources/views/global/styles.blade.php
#   - Application/resources/views/user/layouts/app.blade.php
#   - any asset tests modified by that same centralization timestamp
#   - restores user-light-mode.css from its pre-patch backup
#
# Removes files created by centralization:
#   - Application/resources/css/light-theme.css
#   - Application/tests/Feature/Assets/LightThemeCentralizationTest.php
#   - assets/extra/css/user-dashboard.css
#   - Application/public/assets/extra/css/user-dashboard.css
#
# IMPORTANT:
#   After rollback, run npm run build so generated Vite assets are rebuilt from
#   the restored pre-centralization source.
#
# Run from repository root:
# powershell.exe -NoProfile -ExecutionPolicy Bypass -File ".\revert-centralized-light-theme-v3-v1.ps1"

Set-StrictMode -Version Latest
$ErrorActionPreference = 'Stop'

$Root = (Get-Location).Path

$AgentsFile = Join-Path $Root 'AGENTS.md'
$CanonicalCss = Join-Path $Root 'assets\main\css\light-theme.css'
$MainCss = Join-Path $Root 'Application\resources\css\main.css'
$ViteConfig = Join-Path $Root 'Application\vite.config.js'
$GlobalStyles = Join-Path $Root 'Application\resources\views\global\styles.blade.php'
$UserLayout = Join-Path $Root 'Application\resources\views\user\layouts\app.blade.php'
$OldUserCss = Join-Path $Root 'assets\extra\css\user-light-mode.css'
$OldPublicUserCss = Join-Path $Root 'Application\public\assets\extra\css\user-light-mode.css'

$CreatedByCentralization = @(
    (Join-Path $Root 'Application\resources\css\light-theme.css'),
    (Join-Path $Root 'Application\tests\Feature\Assets\LightThemeCentralizationTest.php'),
    (Join-Path $Root 'assets\extra\css\user-dashboard.css'),
    (Join-Path $Root 'Application\public\assets\extra\css\user-dashboard.css')
)

$CentralMarker = 'PSL_CENTRAL_LIGHT_THEME_V1'

function Fail-Preflight {
    param([string]$Message)
    throw ($Message + ' No files were changed.')
}

function Normalize-Lf {
    param([string]$Text)
    return ($Text -replace "`r`n", "`n" -replace "`r", "`n")
}

function Get-BackupTimestamp {
    param([string]$BackupPath)

    $Name = [System.IO.Path]::GetFileName($BackupPath)
    $Match = [regex]::Match(
        $Name,
        '\.([0-9]{8}-[0-9]{6})\.bak$'
    )

    if (-not $Match.Success) {
        return $null
    }

    return $Match.Groups[1].Value
}

function Get-OriginalPathFromBackup {
    param(
        [string]$BackupPath,
        [string]$Timestamp
    )

    $Suffix = '.' + $Timestamp + '.bak'

    if (-not $BackupPath.EndsWith($Suffix, [System.StringComparison]::OrdinalIgnoreCase)) {
        throw ('Backup path does not end with expected timestamp suffix: ' + $BackupPath)
    }

    return $BackupPath.Substring(0, $BackupPath.Length - $Suffix.Length)
}

Write-Host ''
Write-Host 'PineScriptLab - Revert Centralized Light Theme v3 v1' -ForegroundColor Cyan
Write-Host ('Root: ' + $Root)
Write-Host ''

if (-not (Test-Path -LiteralPath $AgentsFile -PathType Leaf)) {
    Fail-Preflight ('Required repository file not found: ' + $AgentsFile)
}

$AgentsText = [System.IO.File]::ReadAllText($AgentsFile)
if (-not $AgentsText.Contains('## Ponytail (Always On)')) {
    Fail-Preflight 'AGENTS.md exists, but expected PineScriptLab repository rules were not detected.'
}

foreach ($Required in @($CanonicalCss, $MainCss, $ViteConfig, $GlobalStyles, $UserLayout)) {
    if (-not (Test-Path -LiteralPath $Required -PathType Leaf)) {
        Fail-Preflight ('Current centralization file not found: ' + $Required)
    }
}

$CanonicalCurrent = Normalize-Lf ([System.IO.File]::ReadAllText($CanonicalCss))
$GlobalCurrent = Normalize-Lf ([System.IO.File]::ReadAllText($GlobalStyles))
$UserLayoutCurrent = Normalize-Lf ([System.IO.File]::ReadAllText($UserLayout))

$CentralizationDetected =
    $CanonicalCurrent.Contains($CentralMarker) -or
    $GlobalCurrent.Contains($CentralMarker) -or
    $UserLayoutCurrent.Contains('assets/extra/css/user-dashboard.css') -or
    (Test-Path -LiteralPath (Join-Path $Root 'Application\resources\css\light-theme.css') -PathType Leaf)

if (-not $CentralizationDetected) {
    Fail-Preflight 'The Centralized Light Theme v3 state was not detected.'
}

# Identify the exact centralization run by finding a timestamp that exists for
# every sentinel file that v3 backed up before first mutation.
$CandidateFiles = Get-ChildItem `
    -LiteralPath (Split-Path -Parent $CanonicalCss) `
    -File `
    -Filter 'light-theme.css.*.bak' |
    Sort-Object Name -Descending

$MatchingTimestamps = New-Object System.Collections.Generic.List[string]

foreach ($Candidate in $CandidateFiles) {
    $Timestamp = Get-BackupTimestamp $Candidate.FullName
    if ([string]::IsNullOrWhiteSpace($Timestamp)) {
        continue
    }

    $SentinelBackups = @(
        ($CanonicalCss + '.' + $Timestamp + '.bak'),
        ($MainCss + '.' + $Timestamp + '.bak'),
        ($ViteConfig + '.' + $Timestamp + '.bak'),
        ($GlobalStyles + '.' + $Timestamp + '.bak'),
        ($UserLayout + '.' + $Timestamp + '.bak'),
        ($OldUserCss + '.' + $Timestamp + '.bak'),
        ($OldPublicUserCss + '.' + $Timestamp + '.bak')
    )

    $AllPresent = $true

    foreach ($Backup in $SentinelBackups) {
        if (-not (Test-Path -LiteralPath $Backup -PathType Leaf)) {
            $AllPresent = $false
            break
        }
    }

    if ($AllPresent) {
        $MatchingTimestamps.Add($Timestamp)
    }
}

if ($MatchingTimestamps.Count -eq 0) {
    Fail-Preflight 'Could not find a complete timestamped backup set from the centralization patch.'
}

$CentralTimestamp = $MatchingTimestamps |
    Sort-Object -Descending |
    Select-Object -First 1

Write-Host ('Detected centralization backup timestamp: ' + $CentralTimestamp) -ForegroundColor Green

# Restore every backup from that exact patch run, including component CSS and
# tests that were backed up later in the same v3 execution.
$Suffix = '.' + $CentralTimestamp + '.bak'

$AllRunBackups = Get-ChildItem `
    -LiteralPath $Root `
    -Recurse `
    -File `
    -ErrorAction Stop |
    Where-Object {
        $_.FullName.EndsWith(
            $Suffix,
            [System.StringComparison]::OrdinalIgnoreCase
        )
    } |
    Sort-Object FullName

if ($AllRunBackups.Count -lt 7) {
    Fail-Preflight (
        'Backup set is unexpectedly small. Found ' +
        $AllRunBackups.Count +
        ' file(s) for timestamp ' +
        $CentralTimestamp +
        '.'
    )
}

$RestoreMap = New-Object System.Collections.Generic.List[object]

foreach ($Backup in $AllRunBackups) {
    $Original = Get-OriginalPathFromBackup `
        -BackupPath $Backup.FullName `
        -Timestamp $CentralTimestamp

    $RestoreMap.Add([pscustomobject]@{
        Backup = $Backup.FullName
        Original = $Original
    })
}

# Verify the critical restored content before first write.
$ExpectedMainBackup = $MainCss + '.' + $CentralTimestamp + '.bak'
$ExpectedGlobalBackup = $GlobalStyles + '.' + $CentralTimestamp + '.bak'
$ExpectedUserLayoutBackup = $UserLayout + '.' + $CentralTimestamp + '.bak'
$ExpectedCanonicalBackup = $CanonicalCss + '.' + $CentralTimestamp + '.bak'

$MainBackupText = Normalize-Lf ([System.IO.File]::ReadAllText($ExpectedMainBackup))
$GlobalBackupText = Normalize-Lf ([System.IO.File]::ReadAllText($ExpectedGlobalBackup))
$UserLayoutBackupText = Normalize-Lf ([System.IO.File]::ReadAllText($ExpectedUserLayoutBackup))
$CanonicalBackupText = Normalize-Lf ([System.IO.File]::ReadAllText($ExpectedCanonicalBackup))

if (-not $MainBackupText.Contains("@import '../../../assets/main/css/light-theme.css';")) {
    Fail-Preflight 'The detected main.css backup is not the expected pre-centralization state.'
}

if ($GlobalBackupText.Contains($CentralMarker)) {
    Fail-Preflight 'The detected global/styles.blade.php backup still contains the centralization marker.'
}

$OldUserReferenceCount = ([regex]::Matches(
    $UserLayoutBackupText,
    [regex]::Escape('assets/extra/css/user-light-mode.css')
)).Count

if ($OldUserReferenceCount -ne 2) {
    Fail-Preflight (
        'The detected user layout backup does not contain the expected two ' +
        'pre-centralization user-light-mode.css references.'
    )
}

if ($CanonicalBackupText.Contains($CentralMarker)) {
    Fail-Preflight 'The detected canonical CSS backup already contains the centralization marker.'
}

Write-Host ('Rollback preflight: PASS. Restoring ' + $RestoreMap.Count + ' backed-up file(s).') -ForegroundColor Green
Write-Host ''

# Safety snapshot of the CURRENT centralized state so this rollback itself can
# recover atomically if anything fails mid-run.
$RevertStamp = Get-Date -Format 'yyyyMMdd-HHmmss'
$SafetyDir = Join-Path $Root ('.central-light-revert-safety-' + $RevertStamp)
New-Item -ItemType Directory -Path $SafetyDir -Force | Out-Null

$SafetyEntries = New-Object System.Collections.Generic.List[object]
$MissingBeforeRestore = New-Object System.Collections.Generic.List[string]

foreach ($Item in $RestoreMap) {
    $Original = $Item.Original

    if (Test-Path -LiteralPath $Original -PathType Leaf) {
        $Relative = $Original.Substring($Root.Length).TrimStart('\')
        $SafeName = $Relative.Replace('\', '__').Replace(':', '_')
        $SafetyPath = Join-Path $SafetyDir $SafeName
        Copy-Item -LiteralPath $Original -Destination $SafetyPath -Force

        $SafetyEntries.Add([pscustomobject]@{
            Original = $Original
            Safety = $SafetyPath
        })
    }
    else {
        $MissingBeforeRestore.Add($Original)
    }
}

foreach ($Created in $CreatedByCentralization) {
    if (Test-Path -LiteralPath $Created -PathType Leaf) {
        $Relative = $Created.Substring($Root.Length).TrimStart('\')
        $SafeName = ('created__' + $Relative.Replace('\', '__').Replace(':', '_'))
        $SafetyPath = Join-Path $SafetyDir $SafeName
        Copy-Item -LiteralPath $Created -Destination $SafetyPath -Force

        $SafetyEntries.Add([pscustomobject]@{
            Original = $Created
            Safety = $SafetyPath
        })
    }
}

try {
    foreach ($Item in $RestoreMap) {
        $DestinationDir = Split-Path -Parent $Item.Original

        if (-not (Test-Path -LiteralPath $DestinationDir -PathType Container)) {
            New-Item -ItemType Directory -Path $DestinationDir -Force | Out-Null
        }

        Copy-Item `
            -LiteralPath $Item.Backup `
            -Destination $Item.Original `
            -Force
    }

    foreach ($Created in $CreatedByCentralization) {
        if (Test-Path -LiteralPath $Created -PathType Leaf) {
            Remove-Item -LiteralPath $Created -Force
        }
    }

    $RestoredMain = Normalize-Lf ([System.IO.File]::ReadAllText($MainCss))
    $RestoredGlobal = Normalize-Lf ([System.IO.File]::ReadAllText($GlobalStyles))
    $RestoredUserLayout = Normalize-Lf ([System.IO.File]::ReadAllText($UserLayout))
    $RestoredCanonical = Normalize-Lf ([System.IO.File]::ReadAllText($CanonicalCss))

    if (-not $RestoredMain.Contains("@import '../../../assets/main/css/light-theme.css';")) {
        throw 'Restored main.css verification failed.'
    }

    if ($RestoredGlobal.Contains($CentralMarker)) {
        throw 'Centralization marker remains in global/styles.blade.php.'
    }

    if ($RestoredCanonical.Contains($CentralMarker)) {
        throw 'Centralization marker remains in canonical light-theme.css.'
    }

    if ($RestoredUserLayout.Contains('assets/extra/css/user-dashboard.css')) {
        throw 'Centralized user-dashboard.css reference remains in the user layout.'
    }

    $RestoredOldUserReferences = ([regex]::Matches(
        $RestoredUserLayout,
        [regex]::Escape('assets/extra/css/user-light-mode.css')
    )).Count

    if ($RestoredOldUserReferences -ne 2) {
        throw 'Original user-light-mode.css references were not restored correctly.'
    }

    if (-not (Test-Path -LiteralPath $OldUserCss -PathType Leaf)) {
        throw 'Source user-light-mode.css was not restored.'
    }

    if (-not (Test-Path -LiteralPath $OldPublicUserCss -PathType Leaf)) {
        throw 'Public user-light-mode.css was not restored.'
    }

    foreach ($Created in $CreatedByCentralization) {
        if (Test-Path -LiteralPath $Created -PathType Leaf) {
            throw ('Centralization-created file still exists: ' + $Created)
        }
    }
}
catch {
    Write-Host ''
    Write-Host 'Rollback verification failed. Restoring the pre-revert centralized state...' -ForegroundColor Red

    foreach ($Missing in $MissingBeforeRestore) {
        if (Test-Path -LiteralPath $Missing -PathType Leaf) {
            Remove-Item -LiteralPath $Missing -Force -ErrorAction SilentlyContinue
        }
    }

    foreach ($Safety in $SafetyEntries) {
        $DestinationDir = Split-Path -Parent $Safety.Original

        if (-not (Test-Path -LiteralPath $DestinationDir -PathType Container)) {
            New-Item -ItemType Directory -Path $DestinationDir -Force | Out-Null
        }

        Copy-Item `
            -LiteralPath $Safety.Safety `
            -Destination $Safety.Original `
            -Force
    }

    throw
}

Write-Host ''
Write-Host '===================================================='
Write-Host ' CENTRALIZED LIGHT THEME v3 REVERT COMPLETE'
Write-Host '===================================================='
Write-Host ''
Write-Host ('Restored backup timestamp: ' + $CentralTimestamp) -ForegroundColor Green
Write-Host ('Files restored: ' + $RestoreMap.Count) -ForegroundColor Green
Write-Host ''
Write-Host 'Restored:' -ForegroundColor Cyan
Write-Host '  - Original distributed light-mode CSS'
Write-Host '  - Original main.css light-theme import'
Write-Host '  - Original Vite input list'
Write-Host '  - Original global style loading order'
Write-Host '  - Original user-light-mode.css name and references'
Write-Host '  - Original component/public CSS files'
Write-Host '  - Original affected asset tests'
Write-Host ''
Write-Host 'Removed:' -ForegroundColor Cyan
Write-Host '  - Application/resources/css/light-theme.css'
Write-Host '  - LightThemeCentralizationTest.php'
Write-Host '  - user-dashboard.css source/public files'
Write-Host ''
Write-Host 'IMPORTANT - regenerate frontend assets now:' -ForegroundColor Yellow
Write-Host '  cd Application'
Write-Host '  npm run build'
Write-Host '  php artisan optimize:clear'
Write-Host '  php artisan view:clear'
Write-Host ''
Write-Host 'Then hard-refresh with Ctrl+F5.' -ForegroundColor Yellow
Write-Host ''
Write-Host ('Safety snapshot kept at: ' + $SafetyDir) -ForegroundColor DarkGray
Write-Host 'Do not deploy until the local frontend is visually back to normal.' -ForegroundColor Yellow
