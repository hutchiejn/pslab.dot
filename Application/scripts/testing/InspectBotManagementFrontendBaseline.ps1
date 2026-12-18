# PScriptLab Phase 1 — static source presence and preservation-marker inspector.
# Reads allowlisted source files only; no Laravel boot, DB/exchange, trade, or file writes.
# Designed for Windows PowerShell 5.1+; run from Application/scripts/testing.
param([string] $ApplicationRoot = '')
$ErrorActionPreference = 'Stop' 
if ([string]::IsNullOrWhiteSpace($ApplicationRoot)) { $ApplicationRoot = [IO.Path]::GetFullPath((Join-Path $PSScriptRoot '..\..')) }
else { $ApplicationRoot = [IO.Path]::GetFullPath($ApplicationRoot) }
$fileDefinitions = @(
    @{ path = 'routes/web.php'; snapshot_sha256 = '82afc3767f6057f9eddf380184d02f2ec2a80d785f6e1b5373d0ba3f3317c50e' }
    @{ path = 'app/Http/Controllers/User/BotController.php'; snapshot_sha256 = 'ebdbcfc0fe9aa3de583458c244c7487145987bac84b984f0b731f559900f5edd' }
    @{ path = 'app/Http/Controllers/User/BotShareController.php'; snapshot_sha256 = 'ff89eb27248c5cbb8df4ed2fad6a5e79ba76c39af7d3f16002334e3f429aecec' }
    @{ path = 'app/Services/TradingBots/BotCreationService.php'; snapshot_sha256 = '685c357c58b0b7dd0e9a63131c3df57f6c03a8ae40e05ac0783ef420b0b835f9' }
    @{ path = 'app/Services/TradingBots/BotExecutionTargetService.php'; snapshot_sha256 = '541826ed5b3a27ee3a96398770ce3e2d2ac774764136899fa8153e96a267b008' }
    @{ path = 'app/Services/TradingBots/BotListService.php'; snapshot_sha256 = 'dee9ae3da21488c710a0b338873e7e36480ba28de698a31f51a22943823d1796' }
    @{ path = 'app/Services/TradingBots/BotDetailSnapshotService.php'; snapshot_sha256 = 'f82e1cca3e10ccd03ba38e9a0773dac2155c752925f13f9b6d1e054c6332a62e' }
    @{ path = 'app/Services/TradingBots/BotPerformanceBreakdownService.php'; snapshot_sha256 = '27e66af6fbaa9b2121884a070d9ea860032efd9a403d8dbf7c4dae504fea7ead' }
    @{ path = 'app/Services/TradingBots/BotClosedPnlHistoryService.php'; snapshot_sha256 = 'd9f0397e17279cc89f63ccf6a1b6df7e1b123d7f649adc819e1885d1dc460d65' }
    @{ path = 'app/Services/TradingBots/BotInitialMarginHistoryService.php'; snapshot_sha256 = '363faf47cb27292d9229fc7021f759c26d1564e6e09a807a7a0e5c16279fa504' }
    @{ path = 'app/Services/TradingBots/BotCompoundingMarginHistoryService.php'; snapshot_sha256 = 'b0d56778119f4678046f056f65275827fb66c71062b1a9f70730e5be75857c28' }
    @{ path = 'app/Services/TradingBots/BotLeverageHistoryService.php'; snapshot_sha256 = 'b5440f3d62ebff92ed823933ed435e9fe633a83be6a28f9a9b980ade2d8b6dd1' }
    @{ path = 'app/Models/Bot.php'; snapshot_sha256 = 'b296ec3979550e7efb35537e503189eb9efb1eca40ade5c4e41cb6fafd7158a6' }
    @{ path = 'app/Models/BotExecutionTarget.php'; snapshot_sha256 = 'c493d2f1566b33fac66a0f77eb421538c769d87e00c38e7b5f17fb7fcaf52815' }
    @{ path = 'app/Models/BotPosition.php'; snapshot_sha256 = 'f6e90c9d6ed5bcc282d794303d50941b7ef86ecca9b2de61b33ae1fb15b4620f' }
    @{ path = 'resources/views/user/bots/create.blade.php'; snapshot_sha256 = 'dd355e63b116a25c53c98f32de46135636df80dcae260293178acf18753bd219' }
    @{ path = 'resources/views/user/bots/index.blade.php'; snapshot_sha256 = 'e80552a0201feb6beece00b36f9c25c260fafb9d4230063480d3df4ed133c539' }
    @{ path = 'resources/views/user/bots/show.blade.php'; snapshot_sha256 = '4d0d7f7648aa8ca13dace94cd051bdae3d51bab5a043f0621874ba4e8b90b5cb' }
    @{ path = 'resources/views/user/bots/logs.blade.php'; snapshot_sha256 = 'd54a39e43ac232f9db37e1d2c0b422e7d4f4a2779e10b4069201faa55ed6c9da' }
    @{ path = 'resources/views/user/bots/shares.blade.php'; snapshot_sha256 = '4f5907ed24faa9cc87acdbe1f0f9f45db87631c3fb247596d8830283aa713d7b' }
    @{ path = 'resources/views/user/bots/partials/scheduled-action-list.blade.php'; snapshot_sha256 = 'f482d9cc0ffedd702194334b36f316c38da37eb9934be7eebe55ae2ffa477210' }
    @{ path = 'resources/views/user/bots/partials/performance-breakdown.blade.php'; snapshot_sha256 = '35498eb065a6f5b72d60bba724c8e4df0987f11ea4c11dc7427f5794dbd0e943' }
    @{ path = 'resources/views/user/bots/partials/extra-metrics.blade.php'; snapshot_sha256 = 'da879dc1c9b26e8859f3efdd69982b231feedfbc252753d72b8b812f6a1a5faf' }
    @{ path = 'resources/js/bot-create.js'; snapshot_sha256 = 'b92c5239a3a175bcdff2420336fb56d9188212fc4908233019e211d453d3b970' }
    @{ path = 'resources/js/bot-show.js'; snapshot_sha256 = '42c79b793b4638c4e0ac9bbd974f176696f1db80732586bc478c7990c9a20e12' }
    @{ path = '../assets/extra/js/bot-create.js'; snapshot_sha256 = 'ca604d47cfe2a8fa83c49b0aec92addbbfad96cf74fd9139285e458ed240284a' }
    @{ path = '../assets/extra/js/bot-show.js'; snapshot_sha256 = 'a0d51f3b8856014f1fc8202fcd9a9eae19d6726f36b2b812c69e513cfdcd0e00' }
    @{ path = '../assets/extra/js/performance-tables.js'; snapshot_sha256 = 'ee105d2fdfd1371a91cf841c066ad00d154b4d0c1a846f4c0a573ea9a3a082d9' }
    @{ path = '../assets/extra/css/extra.css'; snapshot_sha256 = '8cf8e1c167380b4c90541d0eb646aa0c8f0e8a9b078fcbec338d7d7674202145' }
    @{ path = 'resources/css/app.css'; snapshot_sha256 = '5605ff2e63ac3ca667a3fef7b053c813745a53f4365ee7920f3adeff514f7fba' }
    @{ path = 'public/build/.vite/manifest.json'; snapshot_sha256 = '97bb98800eb576ad00ef1ab8e6b47fe1fd50effa89b561b5919c0b045850a207' }
)
$markerDefinitions = @(
    @{ name = 'route.bot.show'; path = 'routes/web.php'; literal = '->name(''show'')' }
    @{ name = 'route.bot.snapshot'; path = 'routes/web.php'; literal = '->name(''snapshot'')' }
    @{ name = 'route.bot.scale'; path = 'routes/web.php'; literal = '->name(''scale-in'')' }
    @{ name = 'list.exchange_filter'; path = 'resources/views/user/bots/index.blade.php'; literal = 'botFilterExchange' }
    @{ name = 'list.status_modal'; path = 'resources/views/user/bots/index.blade.php'; literal = 'botStatusConfirmModal' }
    @{ name = 'wizard.form'; path = 'resources/views/user/bots/create.blade.php'; literal = 'botWizardForm' }
    @{ name = 'wizard.targets'; path = 'resources/views/user/bots/create.blade.php'; literal = 'data-execution-target-picker' }
    @{ name = 'wizard.allocations'; path = 'resources/views/user/bots/create.blade.php'; literal = 'data-target-investment-card' }
    @{ name = 'details.positions_tab'; path = 'resources/views/user/bots/show.blade.php'; literal = 'bot-positions-pane' }
    @{ name = 'details.performance_tab'; path = 'resources/views/user/bots/show.blade.php'; literal = 'bot-performance-breakdown-pane' }
    @{ name = 'details.activity_tab'; path = 'resources/views/user/bots/show.blade.php'; literal = 'bot-activity-pane' }
    @{ name = 'details.charts_tab'; path = 'resources/views/user/bots/show.blade.php'; literal = 'bot-charts-pane' }
    @{ name = 'details.shares_tab'; path = 'resources/views/user/bots/show.blade.php'; literal = 'bot-shares-pane' }
    @{ name = 'details.sltp_tab'; path = 'resources/views/user/bots/show.blade.php'; literal = 'bot-sltp-pane' }
    @{ name = 'details.schedule_history_tab'; path = 'resources/views/user/bots/show.blade.php'; literal = 'bot-schedule-history-pane' }
    @{ name = 'details.trading_webhook'; path = 'resources/views/user/bots/show.blade.php'; literal = 'webhook-setup' }
    @{ name = 'details.execution_targets'; path = 'resources/views/user/bots/show.blade.php'; literal = 'Execution Targets' }
    @{ name = 'details.open_modal'; path = 'resources/views/user/bots/show.blade.php'; literal = 'botOpenPositionModal' }
    @{ name = 'details.close_modal'; path = 'resources/views/user/bots/show.blade.php'; literal = 'botClosePositionConfirmModal' }
    @{ name = 'details.scale_modal'; path = 'resources/views/user/bots/show.blade.php'; literal = 'botScaleInModal' }
    @{ name = 'details.schedule_modal'; path = 'resources/views/user/bots/show.blade.php'; literal = 'botScheduleActionModal' }
    @{ name = 'details.webhook_rotate_modal'; path = 'resources/views/user/bots/show.blade.php'; literal = 'rotateWebhookTokenConfirmModal' }
    @{ name = 'details.create_share_modal'; path = 'resources/views/user/bots/show.blade.php'; literal = 'createShareModal' }
    @{ name = 'details.copier_toggle_modal'; path = 'resources/views/user/bots/show.blade.php'; literal = 'copierToggleModal' }
    @{ name = 'details.share_delete_modal'; path = 'resources/views/user/bots/show.blade.php'; literal = 'shareDeleteModal' }
    @{ name = 'details.activity_modal'; path = 'resources/views/user/bots/show.blade.php'; literal = 'detailsModal' }
    @{ name = 'details.closed_pnl_chart'; path = 'resources/views/user/bots/show.blade.php'; literal = 'botClosedPnlChart' }
    @{ name = 'details.cumulative_pnl_chart'; path = 'resources/views/user/bots/show.blade.php'; literal = 'botCumulativePnlChart' }
    @{ name = 'details.initial_margin_chart'; path = 'resources/views/user/bots/show.blade.php'; literal = 'botInitialMarginChart' }
    @{ name = 'details.compounding_margin_chart'; path = 'resources/views/user/bots/show.blade.php'; literal = 'botCompoundingMarginChart' }
    @{ name = 'details.leverage_chart'; path = 'resources/views/user/bots/show.blade.php'; literal = 'botLeverageChart' }
    @{ name = 'details.vite_import'; path = 'resources/views/user/bots/show.blade.php'; literal = '@vite(''resources/js/bot-show.js'')' }
    @{ name = 'controller.auth_owner'; path = 'app/Http/Controllers/User/BotController.php'; literal = 'authorizeUserBot' }
    @{ name = 'controller.permission_subscription'; path = 'app/Http/Controllers/User/BotController.php'; literal = 'subscriptionRedirect' }
    @{ name = 'controller.manual_open'; path = 'app/Http/Controllers/User/BotController.php'; literal = 'executeManualOpen' }
    @{ name = 'controller.manual_close'; path = 'app/Http/Controllers/User/BotController.php'; literal = 'executeManualClose' }
    @{ name = 'controller.manual_scale'; path = 'app/Http/Controllers/User/BotController.php'; literal = 'executeManualScaleIn' }
    @{ name = 'model.execution_targets'; path = 'app/Models/Bot.php'; literal = 'function executionTargets(' }
    @{ name = 'model.target_position'; path = 'app/Models/BotPosition.php'; literal = 'bot_execution_target_id' }
    @{ name = 'build.detail_entry'; path = 'resources/js/bot-show.js'; literal = 'bot-show.js' }
)
$files = @()
$texts = @{}
foreach ($entry in $fileDefinitions) {
    $candidate = [IO.Path]::GetFullPath((Join-Path $ApplicationRoot ($entry.path.Replace('/', [IO.Path]::DirectorySeparatorChar))))
    $present = [IO.File]::Exists($candidate)
    $digest = $null
    if ($present) {
        $digest = (Get-FileHash -LiteralPath $candidate -Algorithm SHA256).Hash.ToLowerInvariant()
    }
    $files += [ordered]@{ path = $entry.path; present = $present; sha256 = $digest; matches_uploaded_snapshot = ($present -and $digest -eq $entry.snapshot_sha256) }
}
$markers = @()
foreach ($m in $markerDefinitions) {
    if (-not $texts.ContainsKey($m.path)) {
        $candidate = [IO.Path]::GetFullPath((Join-Path $ApplicationRoot ($m.path.Replace('/', [IO.Path]::DirectorySeparatorChar))))
        $texts[$m.path] = if ([IO.File]::Exists($candidate)) { [IO.File]::ReadAllText($candidate) } else { $null }
    }
    $body = $texts[$m.path]
    $found = ($null -ne $body -and $body.IndexOf($m.literal, [StringComparison]::Ordinal) -ge 0)
    $markers += [ordered]@{ name = $m.name; present = $found; source_path = $m.path }
}
$missingFiles = @($files | Where-Object { -not $_.present } | ForEach-Object { $_.path })
$missingMarkers = @($markers | Where-Object { -not $_.present } | ForEach-Object { $_.name })
$changedFiles = @($files | Where-Object { $_.present -and -not $_.matches_uploaded_snapshot } | ForEach-Object { $_.path })
$state = if ($missingFiles.Count -gt 0 -or $missingMarkers.Count -gt 0) { 'source_attention_required' } elseif ($changedFiles.Count -gt 0) { 'source_drift_review_required' } else { 'snapshot_indicators_match_browser_review_required' }
$report = [ordered]@{
    purpose = 'bot_management_frontend_phase1_static_source_audit'
    source_only = $true
    queried_database = $false
    queried_exchange = $false
    started_worker = $false
    executed_orders = $false
    changed_application_files = $false
    application_root = $ApplicationRoot
    file_count = $files.Count
    files = $files
    marker_count = $markers.Count
    markers = $markers
    missing_files = $missingFiles
    missing_markers = $missingMarkers
    different_from_uploaded_snapshot = $changedFiles
    status = $state
    note = 'Source presence/hash/marker indicators only. Not functional or browser parity proof. Do not copy old archive files to fix a hash difference.'
}
$report | ConvertTo-Json -Depth 7
