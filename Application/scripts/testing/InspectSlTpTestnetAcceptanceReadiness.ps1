#Requires -Version 5.1
<#
.SYNOPSIS
  Read-only local Phase 13 isolated SL/TP deployment-preparation inspector.
.DESCRIPTION
  Checks source authority hash, configured TESTNET targets, in-memory reported
  DB inventory and Windows launcher processes/tasks/services. It never creates
  an isolation run, dispatches a job, queries exchange APIs, or submits orders.
  Laravel application boot may create incidental framework logs/cache reads.
  A PASS is NOT a trading or deployment authorization.
.EXAMPLE
  powershell -NoProfile -ExecutionPolicy Bypass -File .\scripts\testing\InspectSlTpTestnetAcceptanceReadiness.ps1
#>
[CmdletBinding()]
param()

$ErrorActionPreference = 'Stop'
$expectedAuthorityHash = 'c3ff6c9ccb13808966a127854c577b6e2824bb4da55e9d119bd6f333f0a2845c'
$root = [System.IO.Path]::GetFullPath((Join-Path $PSScriptRoot '..\..'))
$blockers = New-Object System.Collections.Generic.List[string]
$report = [ordered]@{
    purpose                          = 'phase13_read_only_testnet_acceptance_preflight'
    bot_id                           = 7
    approved_target_ids              = @(9, 10)
    source_authority_unchanged       = $false
    local_scope_check                = 'not_checked'
    local_inventory_check            = 'not_checked'
    local_worker_process_count       = $null
    suspicious_scheduled_task_count  = $null
    suspicious_service_count         = $null
    worker_processes_checked         = $false
    exchange_state_checked           = $false
    manual_exchange_dashboard_check  = 'required_fresh_verification'
    mysql_backup_restore_verified    = $false
    testnet_orders_authorized        = $false
    deployment_authorized            = $false
    blockers                        = @()
    status                          = 'blocked'
}

try {
    $artisan = Join-Path $root 'artisan'
    $authority = Join-Path $root 'app\Services\TradingBots\SlTpIsolatedCloseExecutionAuthority.php'
    $diagnostic = Join-Path $root 'scripts\testing\InspectSlTpTestnetExchangePositions.php'

    foreach ($file in @($artisan, $authority, $diagnostic)) {
        if (-not (Test-Path -LiteralPath $file -PathType Leaf)) {
            throw 'A required project file is missing.'
        }
    }
    $php = Get-Command php -ErrorAction Stop
    if ($php.CommandType -notin @('Application', 'ExternalScript')) {
        throw 'The php command did not resolve to a PHP executable.'
    }

    $actualHash = (Get-FileHash -LiteralPath $authority -Algorithm SHA256).Hash.ToLowerInvariant()
    $report.source_authority_unchanged = ($actualHash -eq $expectedAuthorityHash)
    if (-not $report.source_authority_unchanged) {
        $blockers.Add('isolated_execution_authority_source_differs_from_reviewed_always_deny_baseline')
    }

    Push-Location $root
    try {
        # Config-only diagnostic: intentionally omit --query-positions entirely.
        $scopeLines = @(& php '.\scripts\testing\InspectSlTpTestnetExchangePositions.php' 2>&1)
        $scopeExit = $LASTEXITCODE
        if ($scopeExit -ne 0) { throw 'Local scope-only diagnostic failed.' }
        $scope = ($scopeLines -join "`n") | ConvertFrom-Json -ErrorAction Stop
        $validTargets = @($scope.targets)
        if ($scope.bot_id -eq 7 -and $scope.queried_exchange -eq $false `
            -and $scope.status -eq 'completed_with_limitations' `
            -and $validTargets.Count -eq 2 `
            -and $validTargets[0].target_id -eq 9 `
            -and $validTargets[1].target_id -eq 10 `
            -and $validTargets[0].approved_adapter_and_endpoint -eq $true `
            -and $validTargets[1].approved_adapter_and_endpoint -eq $true `
            -and $validTargets[0].saved_account_testnet_flag -eq $true `
            -and $validTargets[1].saved_account_testnet_flag -eq $true `
            -and $validTargets[0].target_enabled -eq $true `
            -and $validTargets[1].target_enabled -eq $true `
            -and $validTargets[0].position_get -eq 'not_requested' `
            -and $validTargets[1].position_get -eq 'not_requested') {
            $report.local_scope_check = 'passed_config_only'
        } else {
            $blockers.Add('local_testnet_scope_or_resolved_endpoint_mismatch')
            $report.local_scope_check = 'blocked'
        }

        $inventoryLines = @(& php artisan 'sl-tp:isolation-inventory' '--json' 2>&1)
        $inventoryExit = $LASTEXITCODE
        if ($inventoryExit -ne 0) { throw 'The database inventory command failed.' }
        $inventory = ($inventoryLines -join "`n") | ConvertFrom-Json -ErrorAction Stop
        $requiredZero = @(
            'isolated_queue_rows',
            'isolated_reserved_rows',
            'position_claim_cache_rows',
            'run_cache_rows',
            'unexpired_run_cache_rows',
            'unreconciled_recovery_authorizations',
            'unresolved_close_executions',
            'unresolved_scale_in_executions',
            'pending_or_failed_close_positions'
        )
        $counts = $inventory.counts
        if ($inventory.bot_id -ne 7 -or (@($inventory.target_ids) -join ',') -ne '9,10' `
            -or $inventory.inventory_clear -ne $true `
            -or @($inventory.blockers).Count -ne 0 `
            -or $inventory.deployment_authorized -ne $false `
            -or $inventory.recovery_audit_storage -ne 'append_only_application_database_table') {
            $blockers.Add('isolated_database_inventory_is_not_clear_or_audit_storage_not_ready')
            $report.local_inventory_check = 'blocked'
        } else {
            $badCount = $false
            foreach ($name in $requiredZero) {
                $property = $counts.PSObject.Properties[$name]
                if ($null -eq $property -or $null -eq $property.Value -or [long]$property.Value -ne 0) {
                    $badCount = $true
                    break
                }
            }
            if ($badCount) {
                $blockers.Add('one_or_more_isolated_queue_claim_execution_or_audit_counters_are_nonzero')
                $report.local_inventory_check = 'blocked'
            } else {
                $report.local_inventory_check = 'passed_read_only'
            }
        }
    } finally {
        Pop-Location
    }

    # Windows-only local checks; these cannot detect remote hosts or indirect launchers.
    $workers = @(Get-CimInstance Win32_Process | Where-Object {
        $_.CommandLine -match '(?i)artisan(?:\.php)?\s+(?:queue:(?:work|listen)|schedule:(?:run|work))'
    })
    $report.local_worker_process_count = $workers.Count
    $report.worker_processes_checked = $true
    if ($workers.Count -gt 0) { $blockers.Add('local_laravel_worker_or_scheduler_process_detected') }

    $tasks = @(Get-ScheduledTask | Where-Object {
        @($_.Actions | ForEach-Object { "$($_.Execute) $($_.Arguments)" }) `
            -match '(?i)(artisan|php\.exe|queue:work|schedule:run)'
    })
    $report.suspicious_scheduled_task_count = $tasks.Count
    if ($tasks.Count -gt 0) { $blockers.Add('scheduled_php_or_artisan_task_requires_manual_review') }

    $services = @(Get-CimInstance Win32_Service | Where-Object {
        $_.PathName -match '(?i)(artisan|php\.exe|nssm|winsw|supervisord)'
    })
    $report.suspicious_service_count = $services.Count
    if ($services.Count -gt 0) { $blockers.Add('php_artisan_or_worker_service_requires_manual_review') }
}
catch {
    # Never print PHP/DB exceptions or command output; they may expose config.
    $blockers.Add('preflight_prerequisite_or_command_failed_review_locally')
}

$report.blockers = @($blockers.ToArray())
if ($blockers.Count -eq 0) {
    $report.status = 'local_preflight_passed_activation_still_denied'
}
$report | ConvertTo-Json -Depth 7
if ($blockers.Count -gt 0) { exit 1 }
exit 0
