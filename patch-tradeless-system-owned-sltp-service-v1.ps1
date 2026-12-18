param(
    [string]$Root = "C:\ProgramData\envkit\projects\pscriptlab\Application"
)

Set-StrictMode -Version Latest
$ErrorActionPreference = "Stop"

function Fail([string]$Message) {
    throw $Message
}

function Hash([string]$Path) {
    (Get-FileHash -LiteralPath $Path -Algorithm SHA256).Hash
}

$Root = [IO.Path]::GetFullPath($Root)
$Path = Join-Path $Root "app\Services\TradingBots\BotSlTpService.php"

$Expected = "9F4E81EB304F011901A3D4ED8DE9E4091863A71E3C772B84975EC0A005371F21"

Write-Host "Tradeless System-Owned SL/TP Service Cutover v1"
Write-Host "Root: $Root"

if (-not (Test-Path -LiteralPath $Path)) {
    Fail "Missing: $Path"
}

$Actual = Hash $Path

if ($Actual -ne $Expected) {
    Fail "Preflight SHA mismatch. Expected=$Expected Actual=$Actual"
}

Write-Host "PRE_FLIGHT_SHA=PASS"

$orderExecutionPath = Join-Path $Root "app\Services\TradingBots\BotOrderExecutionService.php"
$orderExecutionExpected = "230A74904DF97BF70A3FF2DE8941CB57AF1F5335D6EE9BBEE8F34CE480CCB6E4"
$orderExecutionActual = Hash $orderExecutionPath

if ($orderExecutionActual -ne $orderExecutionExpected) {
    Fail "BotOrderExecutionService preflight SHA mismatch. Expected=$orderExecutionExpected Actual=$orderExecutionActual"
}

$externalCallers = @(
    Get-ChildItem (Join-Path $Root "app") -Recurse -File -Filter *.php |
    Select-String -Pattern '->placeSlTpOrders\s*\(' |
    Where-Object { $_.Path -ne $Path }
)

$callerLines = @(
    $externalCallers |
    Where-Object { $_.Path -eq $orderExecutionPath } |
    Sort-Object LineNumber |
    ForEach-Object { [int]$_.LineNumber }
)

if (
    $externalCallers.Count -ne 2 -or
    ($callerLines -join ',') -ne '3367,3523'
) {
    $externalCallers | ForEach-Object {
        Write-Host "$($_.Path):$($_.LineNumber) $($_.Line.Trim())"
    }

    Fail "placeSlTpOrders runtime caller contract changed."
}

Write-Host "PROTECTION_CALLER_CONTRACT=PASS"

$Stamp = Get-Date -Format "yyyyMMdd-HHmmss"
$Backup = "$Path.system-owned-sltp-v1-backup-$Stamp"
$Temp = "$Path.system-owned-sltp-v1.tmp"

Copy-Item -LiteralPath $Path -Destination $Backup -Force

try {
    $c = [IO.File]::ReadAllText($Path)

    # Normalize in-memory text so replacements are independent of CRLF/LF.
    $c = $c.Replace("`r`n", "`n")

    function Replace-One(
        [string]$Content,
        [string]$Old,
        [string]$New,
        [string]$Name
    ) {
        $Old = $Old.Replace("`r`n", "`n")
        $New = $New.Replace("`r`n", "`n")

        $count = ([regex]::Matches(
            $Content,
            [regex]::Escape($Old)
        )).Count

        if ($count -ne 1) {
            Fail "$Name anchor mismatch. Found=$count"
        }

        $Content.Replace($Old, $New)
    }

    # ------------------------------------------------------------
    # Tradeless evaluator owns TP/SL.
    # ------------------------------------------------------------

    $old = @'
        if ($this->closeIfFixedUsdtTargetReached($bot, $slTpBot, $position)) {
            return true;
        }

        $this->placeSlTpOrders($slTpBot, $position, $bot);

        // Maintaining exchange-native protection is not itself an SL/TP trigger.
        return false;
'@

    $new = @'
        if (!$this->prepareApplicationOwnedProtection($slTpBot, $position, $bot)) {
            return false;
        }

        if ($this->closeIfFixedUsdtTargetReached($bot, $slTpBot, $position)) {
            return true;
        }

        return false;
'@

    $c = Replace-One $c $old $new "evaluateSlTp"

    $old = @'
        if ($this->closeIfPriceMeetsTarget($bot, $slTpBot, $position, $currentPrice)) {
            return true;
        }

        $this->placeSlTpOrders($slTpBot, $position, $bot);

        // Maintaining exchange-native protection is not itself an SL/TP trigger.
        return false;
'@

    $new = @'
        if (!$this->prepareApplicationOwnedProtection($slTpBot, $position, $bot)) {
            return false;
        }

        if ($this->closeIfPriceMeetsTarget($bot, $slTpBot, $position, $currentPrice)) {
            return true;
        }

        return false;
'@

    $c = Replace-One $c $old $new "evaluateSlTpWithPrice"

    # ------------------------------------------------------------
    # Stable durable TP/SL CLOSE identity.
    # ------------------------------------------------------------

    $old = @'
        $this->orderExecutionService()->execute($bot, (object) [
            'action' => 'close',
            'side' => null,
            'position_type' => $position->type,
            'source' => BotPosition::CLOSE_SOURCE_BOT_SIGNAL,
            'close_reason' => $closeReason,
        ]);
'@

    $new = @'
        $this->orderExecutionService()->execute($bot, (object) [
            'action' => 'close',
            'side' => null,
            'position_type' => $position->type,
            'source' => BotPosition::CLOSE_SOURCE_BOT_SIGNAL,
            'close_reason' => $closeReason,
            'expected_position_id' => (int) $position->id,
            'order_execution_reference' => 'system-sltp:position:' . (int) $position->id . ':' . $closeReason,
        ]);
'@

    $c = Replace-One $c $old $new "executeClose"

    # ------------------------------------------------------------
    # placeSlTpOrders becomes cleanup-only compatibility wrapper.
    # ------------------------------------------------------------

    $pattern = '(?ms)^    public function placeSlTpOrders\(Bot \$slTpConfig, BotPosition \$position, \?Bot \$targetBot = null\): void\s*\{.*?^    \}\s*\n\s*\n(?=    public function cancelSlTpOrders)'

    $replacement = @'
    public function placeSlTpOrders(Bot $slTpConfig, BotPosition $position, ?Bot $targetBot = null): void
    {
        $this->prepareApplicationOwnedProtection($slTpConfig, $position, $targetBot);
    }

    protected function prepareApplicationOwnedProtection(
        Bot $slTpConfig,
        BotPosition $position,
        ?Bot $targetBot = null
    ): bool {
        $executeBot = $targetBot ?? $slTpConfig;
        $tracked = $this->nativeProtectionState($position);

        if ($tracked === []) {
            return true;
        }

        if (!$executeBot->exchangeApiKey) {
            Log::warning(
                'Unable to clean tracked legacy native SL/TP protection for bot #'
                . $executeBot->id
                . ': connected exchange API key is missing.'
            );

            return false;
        }

        try {
            $adapter = $this->adapterForBot($executeBot);

            if (!method_exists($adapter, 'cancelProtectionOrders')) {
                Log::warning(
                    'Unable to clean tracked legacy native SL/TP protection for bot #'
                    . $executeBot->id
                    . ': targeted cancellation is unavailable.'
                );

                return false;
            }

            $response = $adapter->cancelProtectionOrders(
                $executeBot->exchangeApiKey,
                $tracked
            );

            if (($response['ok'] ?? false) !== true) {
                Log::warning(
                    'Tracked legacy native SL/TP cleanup failed for bot #'
                    . $executeBot->id
                    . ': '
                    . (string) ($response['message'] ?? 'Unknown cancellation error.')
                );

                return false;
            }

            $this->persistNativeProtectionState($position, []);

            return true;
        } catch (\Throwable $e) {
            Log::warning(
                'Tracked legacy native SL/TP cleanup failed for bot #'
                . $executeBot->id
                . ': '
                . $e->getMessage()
            );

            return false;
        }
    }

'@

    $matches = [regex]::Matches($c, $pattern)

    if ($matches.Count -ne 1) {
        Fail "placeSlTpOrders method mismatch. Found=$($matches.Count)"
    }

    $c = [regex]::Replace($c, $pattern, $replacement)

    # ------------------------------------------------------------
    # Scale-In becomes application-only.
    # ------------------------------------------------------------

    $pattern = '(?ms)^    public function reconcileAfterPositionScale\(Bot \$slTpConfig, BotPosition \$position, \?Bot \$targetBot = null\): array\s*\{.*?^    \}\s*\n\s*\n(?=    protected function syncTrackedNativeProtection)'

    $replacement = @'
    public function reconcileAfterPositionScale(Bot $slTpConfig, BotPosition $position, ?Bot $targetBot = null): array
    {
        $executeBot = $targetBot ?? $slTpConfig;

        if (!$this->resolveEffectiveConfiguration($slTpConfig, $position)) {
            return [
                'status' => 'ok',
                'message' => 'No SL/TP configuration requires reconciliation.',
            ];
        }

        if (!$this->prepareApplicationOwnedProtection($slTpConfig, $position, $executeBot)) {
            return [
                'status' => 'degraded',
                'message' => 'Tracked legacy exchange-native SL/TP protection could not be removed safely.',
            ];
        }

        return [
            'status' => 'application_only',
            'message' => 'Tradeless-managed SL/TP remains active after Scale-In. No exchange-native TP/SL orders were created.',
        ];
    }

'@

    $matches = [regex]::Matches($c, $pattern)

    if ($matches.Count -ne 1) {
        Fail "reconcileAfterPositionScale mismatch. Found=$($matches.Count)"
    }

    $c = [regex]::Replace($c, $pattern, $replacement)

    # ------------------------------------------------------------
    # Never cancel all symbol orders as an SL/TP cleanup fallback.
    # ------------------------------------------------------------

    $old = @'
            // PHASE8_TRACKED_CANCEL_NO_SYMBOL_FALLBACK_V3
            // A tracked native position must only be cancelled through
            // PineScriptLab-owned protection identifiers. Never fall back
            // to symbol-wide cancellation for tracked protection.
            if ($position && $this->nativeProtectionState($position) !== []) {
                return [
                    'ok' => false,
                    'status' => 'failed',
                    'message' => 'Tracked native SL/TP protection cannot be cancelled safely because the exchange adapter does not provide targeted protection cancellation.',
                ];
            }
            if (method_exists($adapter, 'cancelOpenOrders')) {
                return $adapter->cancelOpenOrders($bot->exchangeApiKey, $bot->symbol);
            }
'@

    $new = @'
            // Legacy native protection cleanup must always be targeted.
            // Never cancel every order on the symbol because unrelated or
            // manually-created exchange orders may also exist there.
            if ($position && $this->nativeProtectionState($position) !== []) {
                return [
                    'ok' => false,
                    'status' => 'failed',
                    'message' => 'Tracked legacy native SL/TP protection cannot be cancelled safely because targeted cancellation is unavailable.',
                ];
            }

            return [
                'ok' => true,
                'status' => 'fulfilled',
                'message' => 'No tracked legacy native SL/TP protection requires cancellation.',
            ];
'@

    $c = Replace-One $c $old $new "cancelSlTpOrders fallback"

    # ------------------------------------------------------------
    # Candidate verification BEFORE source replacement.
    # ------------------------------------------------------------

    if ($c -notmatch 'system-sltp:position:') {
        Fail "Durable system TP/SL execution reference missing."
    }

    $placeBlock = [regex]::Match(
        $c,
        '(?ms)public function placeSlTpOrders\(.*?(?=public function cancelSlTpOrders)'
    ).Value

    if (
        $placeBlock -match 'placeStopLossOrder' -or
        $placeBlock -match 'placeTakeProfitOrder' -or
        $placeBlock -match 'syncTrackedNativeProtection' -or
        $placeBlock -match 'cancelOpenOrders'
    ) {
        Fail "Native protection operation remains in placeSlTpOrders path."
    }

    $scaleBlock = [regex]::Match(
        $c,
        '(?ms)public function reconcileAfterPositionScale\(.*?(?=protected function syncTrackedNativeProtection)'
    ).Value

    if (
        $scaleBlock -match 'placeStopLossOrder' -or
        $scaleBlock -match 'placeTakeProfitOrder' -or
        $scaleBlock -match 'syncTrackedNativeProtection' -or
        $scaleBlock -match 'cancelOpenOrders'
    ) {
        Fail "Native protection operation remains in Scale-In reconciliation."
    }

    [IO.File]::WriteAllText(
        $Temp,
        $c,
        (New-Object Text.UTF8Encoding($false))
    )

    php -l $Temp

    if ($LASTEXITCODE -ne 0) {
        Fail "Candidate PHP syntax validation failed."
    }

    # Only now mutate the actual source.
    Move-Item -LiteralPath $Temp -Destination $Path -Force

    php -l $Path

    if ($LASTEXITCODE -ne 0) {
        Copy-Item -LiteralPath $Backup -Destination $Path -Force
        Fail "Post-write syntax validation failed; backup restored."
    }

    Write-Host ""
    Write-Host "PATCH_APPLIED=YES"
    Write-Host "BACKUP=$Backup"
    Write-Host "POST_SHA256=$(Hash $Path)"
    Write-Host "DATABASE_MUTATION=NO"
    Write-Host "EXCHANGE_CALLS_DURING_PATCH=NO"
    Write-Host "NEW_NATIVE_TP_SL_CREATION=DISABLED"
    Write-Host "TRACKED_LEGACY_CLEANUP=PRESERVED"
    Write-Host "SYMBOL_WIDE_PROTECTION_CANCEL=DISABLED"
    Write-Host "SYSTEM_SLTP_DURABLE_REFERENCE=ADDED"
}
catch {
    if (Test-Path -LiteralPath $Temp) {
        Remove-Item -LiteralPath $Temp -Force -ErrorAction SilentlyContinue
    }

    Write-Host ""
    Write-Host "PATCH_APPLIED=NO"
    Write-Host "ERROR=$($_.Exception.Message)"
    Write-Host "SOURCE_SHA256=$(Hash $Path)"
    Write-Host "BACKUP=$Backup"
    exit 1
}