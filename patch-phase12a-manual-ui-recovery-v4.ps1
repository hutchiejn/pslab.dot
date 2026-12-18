$ErrorActionPreference = 'Stop'

$ProjectRoot = 'C:\ProgramData\envkit\projects\pscriptlab'
$AppRoot = Join-Path $ProjectRoot 'Application'

Set-Location $AppRoot

Write-Host 'PineScriptLab Phase 12A Manual UI Recovery v4'
Write-Host "Application: $AppRoot"
Write-Host 'SCOPE=PHASE12A_MANUAL_OPEN_CLOSE_ONLY'
Write-Host 'PHASE12B_PAUSE_RECOVERY=NO'
Write-Host 'REFERENCE_REPO_MUTATION=NO'
Write-Host 'DATABASE_MIGRATION=NO'
Write-Host 'LIVE_EXCHANGE_CALLS=NO'
Write-Host ''

$controller = Join-Path $AppRoot 'app\Http\Controllers\User\BotController.php'
$view = Join-Path $AppRoot 'resources\views\user\bots\show.blade.php'

$orderService = Join-Path $AppRoot 'app\Services\TradingBots\BotOrderExecutionService.php'
$scheduledService = Join-Path $AppRoot 'app\Services\TradingBots\BotScheduledActionExecutionService.php'

$lifecycleTest = Join-Path $AppRoot 'tests\Feature\TradingBots\UserBotLifecycleControllerTest.php'

$expectedControllerHash = '539CE1F893C445487A7F0B59667A78553A91E901495A9EE70E16E7C219FBDCC5'
$expectedOrderHash = '230A74904DF97BF70A3FF2DE8941CB57AF1F5335D6EE9BBEE8F34CE480CCB6E4'
$expectedScheduledHash = '2F750535C67F7641CA4D513BDD3E2D18C3DFE63C55E4970B5415D7D27B78D213'

function Require-Hash {
    param(
        [string]$Path,
        [string]$Expected
    )

    if (-not (Test-Path $Path)) {
        throw "Required file missing: $Path"
    }

    $actual = (Get-FileHash $Path -Algorithm SHA256).Hash

    if ($actual -ne $Expected) {
        throw "SHA mismatch: $Path`nExpected: $Expected`nActual:   $actual"
    }

    Write-Host "SHA PASS  $Path"
}

function Replace-NormalizedExactlyOnce {
    param(
        [string]$Content,
        [string]$Old,
        [string]$New,
        [string]$Label
    )

    $normalizedContent = $Content.Replace("`r`n", "`n")
    $normalizedOld = $Old.Replace("`r`n", "`n")
    $normalizedNew = $New.Replace("`r`n", "`n")

    $count = ([regex]::Matches(
        $normalizedContent,
        [regex]::Escape($normalizedOld)
    )).Count

    if ($count -ne 1) {
        throw "$Label expected exactly one source match; found $count."
    }

    return $normalizedContent.Replace($normalizedOld, $normalizedNew)
}

function Write-PreservedNewlines {
    param(
        [string]$Path,
        [string]$Original,
        [string]$Normalized
    )

    $usesCrLf = $Original.Contains("`r`n")

    $output = if ($usesCrLf) {
        $Normalized.Replace("`n", "`r`n")
    } else {
        $Normalized
    }

    [System.IO.File]::WriteAllText(
        $Path,
        $output,
        [System.Text.UTF8Encoding]::new($false)
    )
}

Write-Host '==> Preflight recovered Phase 12A service baseline'

Require-Hash $orderService $expectedOrderHash
Require-Hash $scheduledService $expectedScheduledHash
Require-Hash $controller $expectedControllerHash

if (-not (Test-Path $view)) {
    throw "Missing Blade view: $view"
}

if (-not (Test-Path $lifecycleTest)) {
    throw "Missing lifecycle test: $lifecycleTest"
}

$viewBefore = [System.IO.File]::ReadAllText($view)

if ($viewBefore -match 'name="open_request_id"') {
    throw 'Preflight expected open_request_id to be absent from rolled-back Blade source.'
}

if ($viewBefore -match 'name="close_request_id"') {
    throw 'Preflight expected close_request_id to be absent from rolled-back Blade source.'
}

if ($viewBefore -match 'name="pause_request_id"') {
    throw 'Phase 12B pause request identity is unexpectedly present. Refusing mixed-scope recovery.'
}

Write-Host 'ROLLED_BACK_UI_CONTRACT_CONFIRMED=YES'

$stamp = Get-Date -Format 'yyyyMMdd-HHmmss'
$backupDir = Join-Path $ProjectRoot ".phase12a-manual-ui-recovery-v4-backup-$stamp"

New-Item -ItemType Directory -Path $backupDir | Out-Null

Copy-Item $controller (Join-Path $backupDir 'BotController.php')
Copy-Item $view (Join-Path $backupDir 'show.blade.php')

Write-Host "Backup: $backupDir"
Write-Host ''

# ------------------------------------------------------------------
# Controller: manual CLOSE request identity
# ------------------------------------------------------------------

Write-Host '==> Recover manual CLOSE UUID validation and stable reference'

$controllerOriginal = [System.IO.File]::ReadAllText($controller)
$controllerContent = $controllerOriginal.Replace("`r`n", "`n")

$old = @'
        $this->authorizeUserBot($bot);

        $result = $executionService->executeManualClose($bot);
'@

$new = @'
        $this->authorizeUserBot($bot);

        $data = $request->validate([
            'close_request_id' => ['required', 'uuid'],
        ]);

        $result = $executionService->executeManualClose(
            $bot,
            true,
            'manual-ui:close:' . $data['close_request_id']
        );
'@

$controllerContent = Replace-NormalizedExactlyOnce `
    -Content $controllerContent `
    -Old $old `
    -New $new `
    -Label 'manual CLOSE controller recovery'

# ------------------------------------------------------------------
# Controller: manual OPEN request identity
# ------------------------------------------------------------------

Write-Host '==> Recover manual OPEN UUID validation and stable reference'

$old = @'
        $data = $request->validate([
            'position_type' => ['required', 'in:long,short'],
        ]);

        $result = $executionService->executeManualOpen($bot, $data['position_type']);
'@

$new = @'
        $data = $request->validate([
            'position_type' => ['required', 'in:long,short'],
            'open_request_id' => ['required', 'uuid'],
        ]);

        $result = $executionService->executeManualOpen(
            $bot,
            $data['position_type'],
            \App\Models\BotHistory::SOURCE_MANUAL,
            null,
            'manual-ui:open:' . $data['open_request_id']
        );
'@

$controllerContent = Replace-NormalizedExactlyOnce `
    -Content $controllerContent `
    -Old $old `
    -New $new `
    -Label 'manual OPEN controller recovery'

Write-PreservedNewlines `
    -Path $controller `
    -Original $controllerOriginal `
    -Normalized $controllerContent

# ------------------------------------------------------------------
# Blade: CLOSE request identity
# ------------------------------------------------------------------

Write-Host '==> Recover manual CLOSE hidden request UUID'

$viewOriginal = [System.IO.File]::ReadAllText($view)
$viewContent = $viewOriginal.Replace("`r`n", "`n")

$old = @'
                    <form
                        id="botClosePositionForm"
                        action="{{ route('user.bots.close-position', $bot) }}"
                        method="POST"
                        data-bot-close-position-form="true" data-ajax-submit>
                        @csrf
                        <button
'@

$new = @'
                    <form
                        id="botClosePositionForm"
                        action="{{ route('user.bots.close-position', $bot) }}"
                        method="POST"
                        data-bot-close-position-form="true" data-ajax-submit>
                        @csrf
                        <input type="hidden" name="close_request_id" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                        <button
'@

$viewContent = Replace-NormalizedExactlyOnce `
    -Content $viewContent `
    -Old $old `
    -New $new `
    -Label 'manual CLOSE Blade recovery'

# ------------------------------------------------------------------
# Blade: OPEN request identity
# ------------------------------------------------------------------

Write-Host '==> Recover manual OPEN hidden request UUID'

$old = @'
            <form action="{{ route('user.bots.open-position', $bot) }}" method="POST" data-ajax-submit>
                @csrf
                @if ($isSpotBot)
'@

$new = @'
            <form action="{{ route('user.bots.open-position', $bot) }}" method="POST" data-ajax-submit>
                @csrf
                <input type="hidden" name="open_request_id" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                @if ($isSpotBot)
'@

$viewContent = Replace-NormalizedExactlyOnce `
    -Content $viewContent `
    -Old $old `
    -New $new `
    -Label 'manual OPEN Blade recovery'

Write-PreservedNewlines `
    -Path $view `
    -Original $viewOriginal `
    -Normalized $viewContent

Write-Host ''
Write-Host '==> Source contract verification'

$controllerAfter = [System.IO.File]::ReadAllText($controller)
$viewAfter = [System.IO.File]::ReadAllText($view)

$checks = [ordered]@{
    ControllerOpenUuidValidation =
        $controllerAfter.Contains("'open_request_id' => ['required', 'uuid']")
    ControllerCloseUuidValidation =
        $controllerAfter.Contains("'close_request_id' => ['required', 'uuid']")
    ControllerOpenReference =
        $controllerAfter.Contains("'manual-ui:open:' . `$data['open_request_id']")
    ControllerCloseReference =
        $controllerAfter.Contains("'manual-ui:close:' . `$data['close_request_id']")
    ViewOpenRequestId =
        $viewAfter.Contains('name="open_request_id"')
    ViewCloseRequestId =
        $viewAfter.Contains('name="close_request_id"')
    Phase12BPauseStillAbsent =
        -not $viewAfter.Contains('name="pause_request_id"')
    Phase12BControllerPauseReferenceStillAbsent =
        -not $controllerAfter.Contains('manual-ui:pause:')
}

foreach ($entry in $checks.GetEnumerator()) {
    Write-Host "$($entry.Key)=$($entry.Value)"

    if (-not $entry.Value) {
        throw "Source contract failed: $($entry.Key)"
    }
}

Write-Host ''
Write-Host '==> PHP syntax'

php -l $controller

if ($LASTEXITCODE -ne 0) {
    throw 'BotController.php syntax failed.'
}

Write-Host ''
Write-Host '==> Post-write hashes'

Get-FileHash $controller,$view -Algorithm SHA256 |
    Select-Object Hash,Path |
    Format-Table -AutoSize

# ------------------------------------------------------------------
# Discover Phase 12A OPEN/CLOSE tests without running Phase 12B pause
# tests merely because they live in the same advanced test file.
# ------------------------------------------------------------------

Write-Host ''
Write-Host '==> Discover Phase 12A request-ID lifecycle tests'

$testLines = Get-Content $lifecycleTest

$methodInfo = @{}
$currentMethod = $null

foreach ($line in $testLines) {
    if ($line -match '^\s*public function (test_[A-Za-z0-9_]+)\s*\(') {
        $currentMethod = $Matches[1]

        if (-not $methodInfo.ContainsKey($currentMethod)) {
            $methodInfo[$currentMethod] = @{
                HasPhase12ARequestId = $false
                HasPhase12BPause = $false
            }
        }
    }

    if ($null -eq $currentMethod) {
        continue
    }

    if ($line -match 'open_request_id|close_request_id|manual-ui:open:|manual-ui:close:') {
        $methodInfo[$currentMethod].HasPhase12ARequestId = $true
    }

    if ($line -match 'pause_request_id|manual-ui:pause:') {
        $methodInfo[$currentMethod].HasPhase12BPause = $true
    }
}

$targets = @(
    $methodInfo.GetEnumerator() |
        Where-Object {
            $_.Value.HasPhase12ARequestId -and
            -not $_.Value.HasPhase12BPause
        } |
        ForEach-Object { $_.Key } |
        Sort-Object
)

if ($targets.Count -eq 0) {
    throw 'No isolated Phase 12A OPEN/CLOSE lifecycle tests were discovered.'
}

Write-Host 'Phase 12A isolated tests:'
$targets | ForEach-Object {
    Write-Host "  $_"
}

Write-Host ''
Write-Host '==> Run isolated Phase 12A manual UI lifecycle tests'

foreach ($testName in $targets) {
    Write-Host ''
    Write-Host "--> $testName"

    php artisan test `
        tests/Feature/TradingBots/UserBotLifecycleControllerTest.php `
        "--filter=$testName"

    if ($LASTEXITCODE -ne 0) {
        throw "Phase 12A lifecycle test failed: $testName"
    }
}

Write-Host ''
Write-Host '==> Reconfirm Phase 12A service regression gate'

php artisan test `
    tests/Unit/TradingBots/BotCloseOrderIdempotencyTest.php `
    tests/Feature/TradingBots/BotScheduledActionReleaseLifecycleTest.php `
    tests/Feature/TradingBots/ScheduledOpenPositionSpecificSlTpTest.php

$serviceExit = $LASTEXITCODE

Write-Host ''
Write-Host "SERVICE_GATE_EXIT_CODE=$serviceExit"

if ($serviceExit -ne 0) {
    throw 'Recovered Phase 12A service gate regressed.'
}

Write-Host ''
Write-Host '[PHASE 12A MANUAL UI RECOVERY V4 PASS]'