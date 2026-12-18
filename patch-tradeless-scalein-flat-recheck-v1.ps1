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
$Path = Join-Path $Root "app\Services\TradingBots\BotOrderExecutionService.php"

$ExpectedSha = "D90460B0AD865B9B5430ACEB9738789035FF53BC49B8E6F8EC4662E9DB8159AD"

Write-Host "Tradeless Scale-In Flat Recheck v1"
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

$Old = @'
        if ($exchangeQuantity === 0.0) {
            $closeSource = $this->detectExchangeCloseSource($positionResponse);

            $this->reconcileLocallyClosedPosition(
                $bot,
                $position,
                $positionResponse,
                $closeSource
            );

            return $this->scaleInResult(
                $bot,
                $position,
                'ignored',
                'The exchange position is already flat. The stale local position was reconciled as closed.',
                $activitySource
            );
        }
'@

$New = @'
        if ($exchangeQuantity === 0.0) {
            // A single flat response may be transient or stale. Confirm the
            // authoritative exchange state before mutating the local position.
            $recheckResponse = $adapter->position(
                $bot->exchangeApiKey,
                $bot->symbol
            );

            if (($recheckResponse['ok'] ?? true) === false) {
                return $this->scaleInResult(
                    $bot,
                    $position,
                    'failed',
                    $this->exchangeFailureMessage(
                        'Unable to confirm the open position before Scale-In.',
                        $recheckResponse['message'] ?? null
                    ),
                    $activitySource
                );
            }

            $recheckNormalizedPosition = NormalizedExchangeData::positionFromResponse(
                $recheckResponse
            );

            $recheckQuantity = is_numeric(
                $recheckNormalizedPosition['quantity'] ?? null
            )
                ? (float) $recheckNormalizedPosition['quantity']
                : 0.0;

            if ($recheckQuantity === 0.0) {
                $closeSource = $this->detectExchangeCloseSource(
                    $recheckResponse
                );

                $this->reconcileLocallyClosedPosition(
                    $bot,
                    $position,
                    $recheckResponse,
                    $closeSource
                );

                return $this->scaleInResult(
                    $bot,
                    $position,
                    'ignored',
                    'The exchange position is confirmed flat. The stale local position was reconciled as closed.',
                    $activitySource
                );
            }

            // The second authoritative check found an open position. Continue
            // Scale-In validation using the confirmed exchange state rather
            // than closing the local position from the transient flat result.
            $positionResponse = $recheckResponse;
            $normalizedPosition = $recheckNormalizedPosition;
            $exchangeQuantity = $recheckQuantity;
            $exchangeType = $exchangeQuantity < 0
                ? 'short'
                : 'long';
        }
'@

$Count = ([regex]::Matches(
    $Content,
    [regex]::Escape($Old.Replace("`r`n", "`n"))
)).Count

if ($Count -ne 1) {
    Fail "Scale-In flat reconciliation anchor mismatch. Found=$Count"
}

$Candidate = $Content.Replace(
    $Old.Replace("`r`n", "`n"),
    $New.Replace("`r`n", "`n")
)

if ($Candidate -eq $Content) {
    Fail "Candidate source was not changed."
}

if ($Candidate -notmatch "A single flat response may be transient or stale") {
    Fail "Double-confirmation contract missing from candidate."
}

if ($Candidate -notmatch "The exchange position is confirmed flat") {
    Fail "Confirmed-flat reconciliation contract missing from candidate."
}

Write-Host "STATIC_CONTRACTS=PASS"

$Temp = "$Path.scalein-flat-recheck-v1.candidate.php"
$Stamp = Get-Date -Format "yyyyMMdd-HHmmss"
$BackupDir = Join-Path $Root ".scalein-flat-recheck-v1-backup-$Stamp"
$Backup = Join-Path $BackupDir "BotOrderExecutionService.php"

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
    Write-Host "DATABASE_MUTATION=NO"
    Write-Host "EXCHANGE_CALLS_DURING_PATCH=NO"
    Write-Host "SCALE_IN_SINGLE_FLAT_LOCAL_CLOSE=DISABLED"
    Write-Host "SCALE_IN_FLAT_CONFIRMATION=DOUBLE_CHECK"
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