# Remove only the retired Bot 7 test-specific PHP service and its renamed test.
# The preserved read-only logic lives in scripts/testing/Support, not app/Services.
# Local source-tree cleanup ONLY: no DB writes, worker execution, or API requests.
param([switch]$Apply)
$ErrorActionPreference = 'Stop'
$root = (Resolve-Path (Join-Path $PSScriptRoot '../..')).Path
Set-Location -LiteralPath $root

$required = @(
    'scripts/testing/Support/ExistingDemoPositionScope.php',
    'tests/Unit/TradingBots/ExistingDemoPositionScopeTest.php',
    'scripts/testing/InspectExistingSlTpDemoScope.php',
    'scripts/testing/VerifyBot7SlTpNoOrder.ps1'
)
foreach ($relative in $required) {
    if (!(Test-Path -LiteralPath $relative -PathType Leaf)) { throw "Replacement missing: $relative" }
}
if ((Get-Content -LiteralPath 'scripts/testing/InspectExistingSlTpDemoScope.php' -Raw) -notmatch 'Support/ExistingDemoPositionScope.php' -or
    (Get-Content -LiteralPath 'scripts/testing/VerifyBot7SlTpNoOrder.ps1' -Raw) -notmatch 'ExistingDemoPositionScopeTest') {
    throw 'Readiness inspection or test runner was not updated. Merge the patch first.'
}

# Fail closed if another current PHP or PowerShell file still refers to old class.
$staleName = 'SlTpExistingPositionReadiness'
$retired = @(
    'app/Services/TradingBots/SlTpExistingPositionReadiness.php',
    'tests/Unit/TradingBots/SlTpExistingPositionReadinessTest.php'
)
# This cleanup script intentionally names the legacy class: exclude its own source.
$scanExceptions = $retired + @('scripts/testing/RemoveLegacyBot7ReadinessFiles.ps1')
$unplanned = @(
    Get-ChildItem -Path 'app','scripts','tests' -File -Recurse |
        Where-Object { $_.Extension -in '.php','.ps1' -and
                       ($scanExceptions -notcontains ($_.FullName.Substring($root.Length + 1) -replace '\\','/')) } |
        Select-String -Pattern $staleName -SimpleMatch
)
if ($unplanned.Count -gt 0) {
    $unplanned | ForEach-Object { Write-Host ("Still referenced: " + $_.Path + ':' + $_.LineNumber) }
    throw 'Legacy class is still referenced; no files were removed.'
}

if (!$Apply) {
    Write-Host 'DRY RUN: no changes made. After merging, run with -Apply to remove:' -ForegroundColor Yellow
    $retired | ForEach-Object { Write-Host "  $_" }
    exit 0
}
foreach ($relative in $retired) {
    if (Test-Path -LiteralPath $relative -PathType Leaf) {
        Remove-Item -LiteralPath $relative -Force
        Write-Host "Removed: $relative" -ForegroundColor Green
    } else {
        Write-Host "Already absent: $relative"
    }
}
Write-Host 'Only legacy acceptance files removed; production order logic untouched.' -ForegroundColor Green
