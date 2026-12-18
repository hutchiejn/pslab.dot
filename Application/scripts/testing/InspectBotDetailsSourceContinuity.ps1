# Read-only source continuity check for the Bot Details overview.
# Does not connect to the database, exchange, workers, or order services.
$ErrorActionPreference = 'Stop'
$application = (Resolve-Path (Join-Path $PSScriptRoot '..\..')).Path
$project = (Resolve-Path (Join-Path $application '..')).Path

$files = [ordered]@{
    controller = Join-Path $application 'app\Http\Controllers\User\BotController.php'
    service = Join-Path $application 'app\Services\TradingBots\BotDetailTargetOverviewService.php'
    blade = Join-Path $application 'resources\views\user\bots\show.blade.php'
    overview = Join-Path $application 'resources\views\user\bots\partials\target-overview.blade.php'
    entrypoint = Join-Path $application 'resources\js\bot-show.js'
    javascript = Join-Path $project 'assets\extra\js\bot-details-overview.js'
    stylesheet = Join-Path $project 'assets\extra\css\extra.css'
    test = Join-Path $application 'tests\Feature\TradingBots\BotDetailTargetOverviewTest.php'
}
$missing = @($files.GetEnumerator() | Where-Object { -not (Test-Path -LiteralPath $_.Value) } | ForEach-Object { $_.Key })
$checks = [ordered]@{}
if ($missing.Count -eq 0) {
    $blade = Get-Content -Raw -LiteralPath $files.blade
    $controller = Get-Content -Raw -LiteralPath $files.controller
    $overview = Get-Content -Raw -LiteralPath $files.overview
    $entry = Get-Content -Raw -LiteralPath $files.entrypoint
    $javascript = Get-Content -Raw -LiteralPath $files.javascript
    $css = Get-Content -Raw -LiteralPath $files.stylesheet
    $checks.overview_partial_present = $blade.Contains('user.bots.partials.target-overview')
    $checks.read_only_projection_wired = $controller.Contains('BotDetailTargetOverviewService::class')
    $checks.overall_and_target_views = $overview.Contains('data-overview-tab=') -and $overview.Contains('data-overview-panel=')
    $checks.chart_bundle_present = $entry.Contains('bot-details-overview.js') -and $javascript.Contains('data-bot-target-overview')
    $checks.scoped_overview_styles_present = $css.Contains('.bot-target-overview')
    $checks.tradingview_retained = $blade.Contains('partials.trading-bots.webhook-setup')
    $checks.positions_and_chart_tabs_retained = $blade.Contains('botDetailTabs') -and $blade.Contains('botChartTabs')
    $checks.sl_tp_retained = $blade.Contains('botSlTpForm')
    $checks.execution_forms_retained = $blade.Contains('botOpenPositionModal') -and $blade.Contains('botClosePositionConfirmModal') -and $blade.Contains('botScaleInModal')
    $checks.scheduling_retained = $blade.Contains('botScheduleActionModal') -and $blade.Contains('botScheduledActionCancelModal')
    $checks.copy_trading_retained = $blade.Contains('createShareModal')
    $checks.existing_performance_retained = $blade.Contains('user.bots.partials.performance-breakdown')
}
$passed = $missing.Count -eq 0 -and @($checks.Values | Where-Object { $_ -ne $true }).Count -eq 0
[ordered]@{
    purpose = 'bot_details_read_only_source_continuity'
    source_only = $true
    queried_database = $false
    queried_exchange = $false
    started_worker = $false
    placed_order = $false
    missing_files = $missing
    checks = $checks
    status = $(if ($passed) { 'source_continuity_passed_not_functional_certification' } else { 'source_continuity_failed' })
} | ConvertTo-Json -Depth 5
if (-not $passed) { exit 1 }
