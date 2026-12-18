# Read-only local source check. No database or exchange access.
$ErrorActionPreference = 'Stop'
$root = Resolve-Path (Join-Path $PSScriptRoot '..\..')
$view = Join-Path $root 'resources/views/user/bots/create.blade.php'
$css = Join-Path $root 'resources/css/bot-create-wizard.css'
$localJs = Join-Path $root 'public/assets/extra/js/bot-create.js'
$outerJs = Join-Path $root '../assets/extra/js/bot-create.js'
$service = Join-Path $root 'app/Services/TradingBots/BotCreationService.php'
$config = Join-Path $root 'config/trading_bots.php'
$required = @($view, $css, $localJs, $outerJs, $service, $config)
$missing = @($required | Where-Object { -not (Test-Path -LiteralPath $_ -PathType Leaf) })
$viewText = if (Test-Path $view) { Get-Content -LiteralPath $view -Raw } else { '' }
$jsMatches = if ((Test-Path $localJs) -and (Test-Path $outerJs)) {
    (Get-FileHash -LiteralPath $localJs -Algorithm SHA256).Hash -eq (Get-FileHash -LiteralPath $outerJs -Algorithm SHA256).Hash
} else { $false }
$results = [ordered]@{
    purpose = 'bot_management_phase3_phase4_static_source_continuity'
    source_only = $true
    queried_database = $false
    queried_exchange = $false
    started_worker = $false
    placed_order = $false
    missing_files = @($missing)
    wizard_build_marker_present = $viewText.Contains('phase34-allocation-edit-20261014')
    edit_confirm_present = $viewText.Contains('Save changes to this bot')
    create_confirmation_scoped = $viewText.Contains('@else') -and $viewText.Contains('Save enables the bot')
    allocation_overview_present = $viewText.Contains('data-allocation-overview')
    review_totals_present = $viewText.Contains('data-review-notional')
    js_copies_match = $jsMatches
    feature_gate_declared = if (Test-Path $config) { (Get-Content $config -Raw).Contains('execution_target_allocation_editing_enabled') } else { $false }
    feature_gate_default_false = if (Test-Path $config) { (Get-Content $config -Raw).Contains("env('TRADING_BOTS_EXECUTION_TARGET_ALLOCATION_EDITING_ENABLED', false)") } else { $false }
}
$results.status = if ($missing.Count -eq 0 -and $results.wizard_build_marker_present -and $results.edit_confirm_present -and $results.allocation_overview_present -and $results.review_totals_present -and $results.js_copies_match -and $results.feature_gate_default_false) { 'source_continuity_passed_not_functional_certification' } else { 'source_continuity_review_required' }
$results | ConvertTo-Json -Depth 4
