#Requires -Version 5.1
<#
.SYNOPSIS
  Read-only source continuity check for the Phase 13 isolated SL/TP acceptance baseline.
.DESCRIPTION
  Inspects file presence, selected SHA-256 hashes, and dispatcher wiring.
  Does not bootstrap Laravel, load .env, query the database or exchange, or start workers.
  This is a static indicator, not proof of correctness or execution authorization.
.EXAMPLE
  powershell -NoProfile -ExecutionPolicy Bypass -File .\scripts\testing\InspectPhase13SourceContinuity.ps1
#>
[CmdletBinding()]
param()

$ErrorActionPreference = 'Stop'
$root = [System.IO.Path]::GetFullPath((Join-Path $PSScriptRoot '..\..'))
$relativePaths = @(
  'app\Services\TradingBots\SlTpIsolatedCloseExecutionAuthority.php',
  'app\Services\TradingBots\SlTpIsolatedEvaluationDispatch.php',
  'app\Services\TradingBots\SlTpIsolatedQueuePayloadBuilder.php',
  'app\Services\TradingBots\SlTpIsolatedClosePreparation.php',
  'app\Services\TradingBots\BotOrderExecutionService.php',
  'app\Jobs\ProcessSymbolBotsJob.php',
  'scripts\testing\RunMultiExchangeTests.ps1',
  'tests\Feature\TradingBots\SlTpDispatchWorkerPipelineTest.php',
  'tests\Feature\TradingBots\SlTpIsolatedWorkerHandlerExecutionTest.php'
)
$missing = @()
$files = @()
foreach ($relative in $relativePaths) {
  $absolute = Join-Path $root $relative
  $present = Test-Path -LiteralPath $absolute -PathType Leaf
  if (-not $present) { $missing += $relative }
  $hash = if ($present) { (Get-FileHash -LiteralPath $absolute -Algorithm SHA256).Hash.ToLowerInvariant() } else { $null }
  $files += [pscustomobject]@{
    path    = ($relative -replace '\\','/')
    present = [bool]$present
    sha256  = $hash
  }
}

$authorityRelative = 'app\Services\TradingBots\SlTpIsolatedCloseExecutionAuthority.php'
$authorityAbsolute = Join-Path $root $authorityRelative
$expectedDenySha256 = 'c3ff6c9ccb13808966a127854c577b6e2824bb4da55e9d119bd6f333f0a2845c'
$authorityMatchesReviewedAlwaysDeny = $false
if (Test-Path -LiteralPath $authorityAbsolute -PathType Leaf) {
  $authorityMatchesReviewedAlwaysDeny = (
    (Get-FileHash -LiteralPath $authorityAbsolute -Algorithm SHA256).Hash.ToLowerInvariant() -eq $expectedDenySha256
  )
}

$dispatcherPath = Join-Path $root 'app\Services\TradingBots\SlTpIsolatedEvaluationDispatch.php'
$usesBuilder = $false
$usesDirectCreatePayload = $false
if (Test-Path -LiteralPath $dispatcherPath -PathType Leaf) {
  $source = [System.IO.File]::ReadAllText($dispatcherPath)
  # Indicators only. A code review and PHPUnit are still required.
  $usesBuilder = [regex]::IsMatch($source, 'buildEvaluationPayload\s*\(')
  $usesDirectCreatePayload = [regex]::IsMatch($source, '->createPayload\s*\(')
}

$findings = @()
if ($missing.Count -gt 0) { $findings += 'required_source_files_missing' }
if (-not $authorityMatchesReviewedAlwaysDeny) { $findings += 'authority_does_not_match_reviewed_always_deny_hash_or_is_missing' }
if (-not $usesBuilder) { $findings += 'dispatcher_has_no_direct_reference_to_sealed_payload_builder_method' }
if ($usesDirectCreatePayload) { $findings += 'dispatcher_uses_direct_createPayload_review_seal_path' }

[pscustomobject]@{
  purpose                                      = 'phase13_static_source_continuity_check'
  source_only                                  = $true
  queried_exchange                            = $false
  queried_database                            = $false
  started_worker                              = $false
  order_execution_authorized                  = $false
  authority_matches_reviewed_always_deny_sha256 = $authorityMatchesReviewedAlwaysDeny
  dispatcher_calls_sealed_payload_builder     = $usesBuilder
  dispatcher_calls_direct_createPayload       = $usesDirectCreatePayload
  files                                        = @($files)
  missing_files                               = @($missing)
  findings                                    = @($findings)
  status                                      = if ($findings.Count -eq 0) { 'source_indicators_clear_manual_review_still_required' } else { 'source_continuity_needs_review' }
} | ConvertTo-Json -Depth 6

if ($findings.Count -gt 0) { exit 1 }
exit 0
