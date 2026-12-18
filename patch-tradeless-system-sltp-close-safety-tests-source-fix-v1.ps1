param(
    [string]$Root = "C:\ProgramData\envkit\projects\pscriptlab\Application"
)

Set-StrictMode -Version Latest
$ErrorActionPreference = "Stop"

function Fail([string]$Message) {
    throw $Message
}

function Hash([string]$Path) {
    (Get-FileHash -LiteralPath $Path -Algorithm SHA256).Hash.ToUpperInvariant()
}

$Root = [IO.Path]::GetFullPath($Root)

$Path = Join-Path $Root "tests\Unit\TradingBots\BotCloseOrderIdempotencyTest.php"

$ExpectedSha = "F304AA5FE0B0D474057C5F6CF39210F9FA72DFFCA437115BA62D71CB7EA84679"

Write-Host "Tradeless System SL/TP CLOSE Safety Test Source Fix v1"
Write-Host "Root: $Root"
Write-Host ""

if (-not (Test-Path -LiteralPath $Path)) {
    Fail "Missing file: $Path"
}

$ActualSha = Hash $Path

if ($ActualSha -ne $ExpectedSha) {
    Fail "SHA mismatch.`nExpected=$ExpectedSha`nActual=$ActualSha"
}

Write-Host "PRE_FLIGHT_SHA=PASS"

$Original = [IO.File]::ReadAllText($Path)
$Content = $Original.Replace("`r`n", "`n")

$Old = "BotHistory::SOURCE_SYSTEM"
$New = "BotHistory::SOURCE_PINESCRIPTLAB"

$Count = ([regex]::Matches(
    $Content,
    [regex]::Escape($Old)
)).Count

if ($Count -ne 3) {
    Fail "Expected exactly 3 SOURCE_SYSTEM test references. Found=$Count"
}

$Candidate = $Content.Replace($Old, $New)

if ($Candidate -match [regex]::Escape($Old)) {
    Fail "Obsolete SOURCE_SYSTEM reference remains."
}

$NewCount = ([regex]::Matches(
    $Candidate,
    [regex]::Escape($New)
)).Count

if ($NewCount -lt 3) {
    Fail "Replacement SOURCE_PINESCRIPTLAB references were not created correctly."
}

Write-Host "STATIC_CONTRACTS=PASS"

$Temp = "$Path.system-sltp-source-fix-v1.candidate.php"
$Stamp = Get-Date -Format "yyyyMMdd-HHmmss"
$BackupDir = Join-Path $Root ".system-sltp-close-safety-tests-source-fix-v1-backup-$Stamp"
$Backup = Join-Path $BackupDir "BotCloseOrderIdempotencyTest.php"

try {
    [IO.File]::WriteAllText(
        $Temp,
        $Candidate,
        (New-Object Text.UTF8Encoding($false))
    )

    & php -l $Temp

    if ($LASTEXITCODE -ne 0) {
        Fail "Candidate PHP syntax failed."
    }

    Write-Host "CANDIDATE_PHP_SYNTAX=PASS"

    New-Item -ItemType Directory -Path $BackupDir -Force | Out-Null
    Copy-Item -LiteralPath $Path -Destination $Backup -Force

    Move-Item -LiteralPath $Temp -Destination $Path -Force

    & php -l $Path

    if ($LASTEXITCODE -ne 0) {
        Copy-Item -LiteralPath $Backup -Destination $Path -Force
        Fail "Post-write PHP syntax failed. Original restored."
    }

    Write-Host ""
    Write-Host "PATCH_APPLIED=YES"
    Write-Host "BACKUP=$BackupDir"
    Write-Host "APPLICATION_SOURCE_MUTATION=NO"
    Write-Host "TEST_SOURCE_MUTATION=YES"
    Write-Host "DATABASE_MUTATION=NO"
    Write-Host "EXCHANGE_CALLS=NO"
    Write-Host "SYSTEM_ACTIVITY_SOURCE=PIN​​ESCRIPTLAB"
    Write-Host "POST_SHA256=$(Hash $Path)"
}
catch {
    if (Test-Path -LiteralPath $Temp) {
        Remove-Item -LiteralPath $Temp -Force -ErrorAction SilentlyContinue
    }

    if (Test-Path -LiteralPath $Backup) {
        Copy-Item -LiteralPath $Backup -Destination $Path -Force
        Write-Host "ROLLBACK=COMPLETED"
    } else {
        Write-Host "SOURCE_MUTATION=NONE"
    }

    Write-Host "PATCH_APPLIED=NO"
    Write-Host "ERROR=$($_.Exception.Message)"
    exit 1
}