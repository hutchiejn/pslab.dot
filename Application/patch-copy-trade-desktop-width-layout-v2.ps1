$ErrorActionPreference = 'Stop'

$Root = (Resolve-Path '.').Path
$App = Join-Path $Root 'Application'

$ViewPath = Join-Path $App 'resources\views\copy-trade\accept.blade.php'
$TestPath = Join-Path $App 'tests\Feature\Assets\BotCopyDesktopWidthLayoutTest.php'

$Stamp = Get-Date -Format 'yyyyMMdd-HHmmss'
$Utf8NoBom = New-Object System.Text.UTF8Encoding($false)

Write-Host ''
Write-Host 'PineScriptLab - Copy Trade Desktop Width Layout v2' -ForegroundColor Cyan
Write-Host ('Root: ' + $Root)
Write-Host ''

function Get-NewLine {
    param([Parameter(Mandatory = $true)][string] $Text)

    if ($Text.Contains("`r`n")) {
        return "`r`n"
    }

    return "`n"
}

function Normalize-Block {
    param(
        [Parameter(Mandatory = $true)][string] $Text,
        [Parameter(Mandatory = $true)][string] $NewLine
    )

    return (($Text -split "`r?`n") -join $NewLine)
}

function Count-Literal {
    param(
        [Parameter(Mandatory = $true)][string] $Text,
        [Parameter(Mandatory = $true)][string] $Needle
    )

    $Count = 0
    $Offset = 0

    while ($true) {
        $Index = $Text.IndexOf(
            $Needle,
            $Offset,
            [System.StringComparison]::Ordinal
        )

        if ($Index -lt 0) {
            break
        }

        $Count++
        $Offset = $Index + $Needle.Length
    }

    return $Count
}

function Replace-Once {
    param(
        [Parameter(Mandatory = $true)][string] $Text,
        [Parameter(Mandatory = $true)][string] $Old,
        [Parameter(Mandatory = $true)][string] $New,
        [Parameter(Mandatory = $true)][string] $Label
    )

    $Count = Count-Literal -Text $Text -Needle $Old

    if ($Count -ne 1) {
        throw (
            'Expected exactly one ' +
            $Label +
            '; found ' +
            $Count +
            '.'
        )
    }

    $Index = $Text.IndexOf(
        $Old,
        [System.StringComparison]::Ordinal
    )

    return $Text.Remove(
        $Index,
        $Old.Length
    ).Insert(
        $Index,
        $New
    )
}

function Write-Utf8NoBom {
    param(
        [Parameter(Mandatory = $true)][string] $Path,
        [Parameter(Mandatory = $true)][string] $Content
    )

    [System.IO.File]::WriteAllText(
        $Path,
        $Content,
        $Utf8NoBom
    )
}

function Backup-File {
    param(
        [Parameter(Mandatory = $true)][string] $Path
    )

    if (-not (Test-Path -LiteralPath $Path -PathType Leaf)) {
        return $null
    }

    $Backup = $Path + '.' + $Stamp + '.bak'

    Copy-Item `
        -LiteralPath $Path `
        -Destination $Backup `
        -Force

    Write-Host ('Backup: ' + $Backup)

    return $Backup
}

# ============================================================
# PREFLIGHT
# ============================================================

if (-not (Test-Path -LiteralPath $ViewPath -PathType Leaf)) {
    throw (
        'Copy Trade view not found: ' +
        $ViewPath
    )
}

$View = [System.IO.File]::ReadAllText(
    $ViewPath
)

$Nl = Get-NewLine -Text $View

$OldMarker = 'Copy-trade desktop width layout v1'
$NewMarker = 'Copy-trade desktop width layout v2'

if ($View.Contains($NewMarker)) {
    Write-Host '[SKIP] v2 is already installed.' -ForegroundColor Yellow
    exit 0
}

if (-not $View.Contains($OldMarker)) {
    throw (
        'Expected v1 layout marker was not found. ' +
        'No files were modified.'
    )
}

foreach ($Required in @(
    'id="copyExchangeAccount"',
    'id="copyLeverage"',
    'Destination market controls for Futures-to-Spot copy.',
    "leverageInput.value = '1';",
    "marginModeGroup.classList.add('d-none');"
)) {
    if (-not $View.Contains($Required)) {
        throw (
            'Current Copy Trade source is missing expected fragment: ' +
            $Required
        )
    }
}

$OldStyle = @'
{{-- Copy-trade desktop width layout v1: keep the copy form comfortably centered on large screens. --}}
<style id="copyTradeDesktopWidthLayoutV1">
    @media (min-width: 1200px) {
        body:has(#copyExchangeAccount) main:has(#copyExchangeAccount),
        body:has(#copyExchangeAccount) .container-fluid:has(#copyExchangeAccount),
        body:has(#copyExchangeAccount) .container:has(#copyExchangeAccount) {
            box-sizing: border-box;
            margin-left: auto;
            margin-right: auto;
            max-width: 1180px;
            width: 100%;
        }
    }
</style>
'@

$NewStyle = @'
{{-- Copy-trade desktop width layout v2: constrain only the actual Copy Trade content shell. --}}
<style id="copyTradeDesktopWidthLayoutV2">
    @media (min-width: 1200px) {
        .copy-trade-layout-shell {
            box-sizing: border-box !important;
            margin-left: auto !important;
            margin-right: auto !important;
            max-width: 1140px !important;
        }
    }

    @media (min-width: 1600px) {
        .copy-trade-layout-shell {
            max-width: 1120px !important;
        }
    }
</style>
'@

$OldStyle = Normalize-Block `
    -Text $OldStyle `
    -NewLine $Nl

$NewStyle = Normalize-Block `
    -Text $NewStyle `
    -NewLine $Nl

$ScriptAnchor = '        // Destination market controls for Futures-to-Spot copy.'

$ScriptReplacement = @'
        // Destination market controls for Futures-to-Spot copy.

        // Copy Trade desktop layout v2:
        // constrain only the nearest Bootstrap container that owns this form.
        const copyTradeExchangeAccount = document.getElementById('copyExchangeAccount');

        if (copyTradeExchangeAccount) {
            const copyTradeLayoutShell = copyTradeExchangeAccount.closest(
                '.container-fluid, .container'
            );

            if (copyTradeLayoutShell) {
                copyTradeLayoutShell.classList.add(
                    'copy-trade-layout-shell'
                );
            }
        }
'@

$ScriptReplacement = Normalize-Block `
    -Text $ScriptReplacement `
    -NewLine $Nl

Write-Host 'Atomic preflight: PASS' -ForegroundColor Green

# ============================================================
# STAGE
# ============================================================

$Updated = Replace-Once `
    -Text $View `
    -Old $OldStyle `
    -New $NewStyle `
    -Label 'v1 layout CSS block'

$Updated = Replace-Once `
    -Text $Updated `
    -Old $ScriptAnchor `
    -New $ScriptReplacement `
    -Label 'destination-market JavaScript marker'

# ============================================================
# STAGED VERIFICATION
# ============================================================

foreach ($Expected in @(
    $NewMarker,
    'id="copyTradeDesktopWidthLayoutV2"',
    '.copy-trade-layout-shell',
    'max-width: 1140px !important;',
    'max-width: 1120px !important;',
    "closest(",
    "classList.add(",
    "'copy-trade-layout-shell'"
)) {
    if (-not $Updated.Contains($Expected)) {
        throw (
            'Staged verification failed: ' +
            $Expected
        )
    }
}

if ($Updated.Contains('body:has(#copyExchangeAccount)')) {
    throw (
        'Staged verification failed: broad v1 selector still exists.'
    )
}

if ($Updated.Contains('copyTradeDesktopWidthLayoutV1')) {
    throw (
        'Staged verification failed: v1 style block still exists.'
    )
}

Write-Host 'Staged source verification: PASS' -ForegroundColor Green

# ============================================================
# TEST
# ============================================================

$TestContent = @'
<?php

namespace Tests\Feature\Assets;

use Tests\TestCase;

class BotCopyDesktopWidthLayoutTest extends TestCase
{
    public function test_copy_trade_desktop_layout_is_scoped_to_the_copy_page_shell(): void
    {
        $view = file_get_contents(
            resource_path('views/copy-trade/accept.blade.php')
        );

        foreach ([
            'Copy-trade desktop width layout v2',
            'id="copyTradeDesktopWidthLayoutV2"',
            '.copy-trade-layout-shell',
            'max-width: 1140px !important;',
            'max-width: 1120px !important;',
            "'.container-fluid, .container'",
            "'copy-trade-layout-shell'",
        ] as $fragment) {
            $this->assertStringContainsString(
                $fragment,
                $view
            );
        }

        $this->assertStringNotContainsString(
            'body:has(#copyExchangeAccount)',
            $view
        );

        $this->assertStringNotContainsString(
            'copyTradeDesktopWidthLayoutV1',
            $view
        );
    }

    public function test_existing_copy_destination_behavior_remains_present(): void
    {
        $view = file_get_contents(
            resource_path('views/copy-trade/accept.blade.php')
        );

        foreach ([
            'id="copyExchangeAccount"',
            'id="copyLeverage"',
            "leverageInput.value = '1';",
            'leverageInput.readOnly = true;',
            "marginModeGroup.classList.add('d-none');",
        ] as $fragment) {
            $this->assertStringContainsString(
                $fragment,
                $view
            );
        }
    }
}
'@

# ============================================================
# BACKUP + WRITE
# ============================================================

$ViewBackup = Backup-File -Path $ViewPath
$TestBackup = Backup-File -Path $TestPath
$TestExisted = Test-Path -LiteralPath $TestPath -PathType Leaf

try {
    Write-Utf8NoBom `
        -Path $ViewPath `
        -Content $Updated

    Write-Utf8NoBom `
        -Path $TestPath `
        -Content $TestContent

    Write-Host (
        '[PATCHED] accept.blade.php -> removed broad v1 width rule'
    ) -ForegroundColor Green

    Write-Host (
        '[PATCHED] BotCopyDesktopWidthLayoutTest.php'
    ) -ForegroundColor Green

    # ========================================================
    # VERIFY
    # ========================================================

    $Verify = [System.IO.File]::ReadAllText(
        $ViewPath
    )

    if ($Verify.Contains('body:has(#copyExchangeAccount)')) {
        throw 'Broad v1 selector remains after write.'
    }

    if ($Verify.Contains('copyTradeDesktopWidthLayoutV1')) {
        throw 'v1 style block remains after write.'
    }

    foreach ($Expected in @(
        'copyTradeDesktopWidthLayoutV2',
        'copy-trade-layout-shell',
        'max-width: 1140px !important;',
        'max-width: 1120px !important;'
    )) {
        if (-not $Verify.Contains($Expected)) {
            throw (
                'Missing v2 fragment after write: ' +
                $Expected
            )
        }
    }

    Write-Host 'Source verification: PASS' -ForegroundColor Green

    $Php = Get-Command php -ErrorAction SilentlyContinue

    if ($null -eq $Php) {
        throw 'php was not found on PATH.'
    }

    & php -l $TestPath

    if ($LASTEXITCODE -ne 0) {
        throw 'PHP lint failed.'
    }

    Write-Host 'PHP syntax: PASS' -ForegroundColor Green

    Push-Location $App

    try {
        & php artisan view:clear

        if ($LASTEXITCODE -ne 0) {
            throw 'view:clear failed.'
        }

        & php artisan view:cache

        if ($LASTEXITCODE -ne 0) {
            throw 'Blade compilation failed.'
        }

        Write-Host 'Blade compilation: PASS' -ForegroundColor Green

        & php artisan view:clear

        if ($LASTEXITCODE -ne 0) {
            throw 'Final view:clear failed.'
        }
    }
    finally {
        Pop-Location
    }
}
catch {
    Write-Host ''
    Write-Host 'Verification failed. Restoring backups...' -ForegroundColor Red

    if ($ViewBackup) {
        Copy-Item `
            -LiteralPath $ViewBackup `
            -Destination $ViewPath `
            -Force
    }

    if ($TestBackup) {
        Copy-Item `
            -LiteralPath $TestBackup `
            -Destination $TestPath `
            -Force
    }
    elseif (-not $TestExisted) {
        Remove-Item `
            -LiteralPath $TestPath `
            -Force `
            -ErrorAction SilentlyContinue
    }

    Write-Host 'Rollback complete.' -ForegroundColor Yellow
    throw
}

# ============================================================
# FOCUSED TESTS
# ============================================================

Write-Host ''
Write-Host 'Running Copy Trade layout tests...' -ForegroundColor Cyan

Push-Location $App

try {
    & php artisan test --filter=BotCopyDesktopWidthLayoutTest

    if ($LASTEXITCODE -ne 0) {
        throw 'BotCopyDesktopWidthLayoutTest failed.'
    }

    & php artisan test --filter=BotCopySpotDestinationUiTest

    if ($LASTEXITCODE -ne 0) {
        throw 'BotCopySpotDestinationUiTest failed.'
    }
}
finally {
    Pop-Location
}

Write-Host ''
Write-Host 'COPY TRADE DESKTOP WIDTH LAYOUT v2 COMPLETE' -ForegroundColor Green
Write-Host ''
Write-Host 'Result:'
Write-Host '  - Removed broad v1 :has() selector.'
Write-Host '  - Removed forced width:100%.'
Write-Host '  - Only the actual Copy Trade container is constrained.'
Write-Host '  - Desktop width: max 1140px.'
Write-Host '  - Very wide screens: max 1120px.'
Write-Host '  - Mobile/tablet remains unchanged.'
Write-Host '  - Spot/Futures behavior remains unchanged.'
Write-Host ''
Write-Host 'No migration required.'
Write-Host 'No npm build required.'