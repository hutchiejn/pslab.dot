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

function Normalize([string]$Text) {
    $Text.Replace("`r`n", "`n")
}

function Restore-Newlines([string]$Text, [string]$Style) {
    if ($Style -eq "CRLF") {
        return $Text.Replace("`n", "`r`n")
    }

    return $Text
}

function Replace-One(
    [string]$Content,
    [string]$Old,
    [string]$New,
    [string]$Label
) {
    $Old = Normalize $Old
    $New = Normalize $New

    $count = ([regex]::Matches(
        $Content,
        [regex]::Escape($Old)
    )).Count

    if ($count -ne 1) {
        Fail "$Label anchor mismatch. Found=$count"
    }

    return $Content.Replace($Old, $New)
}

$Root = [IO.Path]::GetFullPath($Root)

$OrderPath = Join-Path $Root "app\Services\TradingBots\BotOrderExecutionService.php"
$SymbolJobPath = Join-Path $Root "app\Jobs\ProcessSymbolBotsJob.php"
$ChildJobPath = Join-Path $Root "app\Jobs\EvaluateChildBotSlTp.php"
$CommandPath = Join-Path $Root "app\Console\Commands\EvaluateBotSlTp.php"

$Files = @(
    @{
        Path = $OrderPath
        Expected = "230A74904DF97BF70A3FF2DE8941CB57AF1F5335D6EE9BBEE8F34CE480CCB6E4"
    },
    @{
        Path = $SymbolJobPath
        Expected = "98CE67A54AD17F36BD20EEEC7DD9B58FB6DD69A091635D62F9921AE2BD45D2C6"
    },
    @{
        Path = $ChildJobPath
        Expected = "629F0D89F02D9CADE0752BBF860A64343A080D19494913A2A8C56202D61452D5"
    },
    @{
        Path = $CommandPath
        Expected = "4C8BACCC01C0A5ECA29F0AB3CEC116773CBC5FD0866AD342CC42F09E1FBBBA46"
    }
)

Write-Host "Tradeless SL/TP Authoritative Position Reconciliation v1"
Write-Host "Root: $Root"
Write-Host ""

foreach ($file in $Files) {
    if (-not (Test-Path -LiteralPath $file.Path)) {
        Fail "Missing source file: $($file.Path)"
    }

    $actual = Hash $file.Path

    if ($actual -ne $file.Expected) {
        Fail "Preflight SHA mismatch: $($file.Path)`nExpected=$($file.Expected)`nActual=$actual"
    }

    Write-Host "SHA PASS  $($file.Path)"
}

Write-Host "PRE_FLIGHT=PASS"

$Stamp = Get-Date -Format "yyyyMMdd-HHmmss"
$BackupDir = Join-Path $Root ".sltp-authoritative-reconcile-v1-backup-$Stamp"

$Original = @{}
$Candidate = @{}
$NewlineStyle = @{}
$TempFiles = @{}

foreach ($file in $Files) {
    $raw = [IO.File]::ReadAllText($file.Path)

    $Original[$file.Path] = $raw
    $Candidate[$file.Path] = Normalize $raw
    $NewlineStyle[$file.Path] = if ($raw.Contains("`r`n")) { "CRLF" } else { "LF" }
}

try {
    # ============================================================
    # BotOrderExecutionService
    # ============================================================

    $c = $Candidate[$OrderPath]

    # Add reusable authoritative exchange-position reconciliation.
    $anchor = @'
    public function executeManualClose(
'@

    $method = @'
    /**
     * Reconcile the currently tracked local position against the exchange.
     *
     * The exchange is authoritative for whether the position still exists.
     * Tradeless remains authoritative for TP/SL trigger evaluation and CLOSE
     * execution.
     */
    public function reconcileAuthoritativeOpenPosition(Bot $bot): array
    {
        $position = $bot->activePosition()->first();

        if (!$position) {
            return [
                'status' => 'no_local_position',
                'position_id' => null,
            ];
        }

        if (!$bot->exchangeApiKey) {
            return [
                'status' => 'failed',
                'position_id' => (int) $position->id,
                'message' => 'Connected exchange API key is missing.',
            ];
        }

        try {
            $adapter = $this->adapterForBot($bot);
            $positionResponse = $adapter->position(
                $bot->exchangeApiKey,
                $bot->symbol
            );

            if (($positionResponse['ok'] ?? true) === false) {
                return [
                    'status' => 'failed',
                    'position_id' => (int) $position->id,
                    'message' => $this->exchangeFailureMessage(
                        'Unable to verify the authoritative exchange position.',
                        $positionResponse['message'] ?? null
                    ),
                ];
            }

            $positionAmount = $this->normalizedPositionQuantity(
                $positionResponse
            );

            if ($this->isSpotBot($bot) && $positionAmount !== 0.0) {
                $mode = $this->modeForBot($bot);
                $symbolInfo = $adapter->symbolInfo($bot->symbol, $mode);
                $spotPrice = $this->orderRules->minNotional($symbolInfo) > 0
                    ? $adapter->latestPrice($bot->symbol, $mode)
                    : null;

                $positionAmount = $this->normalizeSpotPositionAmount(
                    $positionAmount,
                    $symbolInfo,
                    is_numeric($spotPrice) ? (float) $spotPrice : null
                );
            }

            // Avoid closing local state from a single transient flat response.
            if ($positionAmount === 0.0) {
                $recheckResponse = $adapter->position(
                    $bot->exchangeApiKey,
                    $bot->symbol
                );

                if (($recheckResponse['ok'] ?? true) === false) {
                    return [
                        'status' => 'failed',
                        'position_id' => (int) $position->id,
                        'message' => $this->exchangeFailureMessage(
                            'Unable to confirm the authoritative exchange position.',
                            $recheckResponse['message'] ?? null
                        ),
                    ];
                }

                $recheckAmount = $this->normalizedPositionQuantity(
                    $recheckResponse
                );

                if ($this->isSpotBot($bot) && $recheckAmount !== 0.0) {
                    $mode = $this->modeForBot($bot);
                    $symbolInfo = $symbolInfo
                        ?? $adapter->symbolInfo($bot->symbol, $mode);

                    if (!isset($spotPrice)
                        && $this->orderRules->minNotional($symbolInfo) > 0
                    ) {
                        $spotPrice = $adapter->latestPrice(
                            $bot->symbol,
                            $mode
                        );
                    }

                    $recheckAmount = $this->normalizeSpotPositionAmount(
                        $recheckAmount,
                        $symbolInfo,
                        isset($spotPrice) && is_numeric($spotPrice)
                            ? (float) $spotPrice
                            : null
                    );
                }

                if ($recheckAmount === 0.0) {
                    $closeSource = $this->detectExchangeCloseSource(
                        $recheckResponse
                    );

                    $closeReason = $this->reconcileLocallyClosedPosition(
                        $bot,
                        $position,
                        $recheckResponse,
                        $closeSource
                    );

                    return [
                        'status' => 'reconciled_closed',
                        'position_id' => (int) $position->id,
                        'close_source' => $closeSource,
                        'close_reason' => $closeReason,
                    ];
                }

                $positionResponse = $recheckResponse;
                $positionAmount = $recheckAmount;
            }

            $exchangePositionType = $this->isSpotBot($bot)
                ? 'long'
                : ($positionAmount < 0 ? 'short' : 'long');

            $localPositionType = strtolower(
                (string) $position->type
            );

            if ($exchangePositionType !== $localPositionType) {
                return [
                    'status' => 'direction_mismatch',
                    'position_id' => (int) $position->id,
                    'local_position_type' => $localPositionType,
                    'exchange_position_type' => $exchangePositionType,
                    'message' => 'Exchange position direction no longer matches the local active position.',
                ];
            }

            return [
                'status' => 'open',
                'position_id' => (int) $position->id,
                'position_type' => $exchangePositionType,
                'quantity' => abs((float) $positionAmount),
            ];
        } catch (\Throwable $exception) {
            return [
                'status' => 'failed',
                'position_id' => (int) $position->id,
                'message' => $exception->getMessage(),
            ];
        }
    }

    public function executeManualClose(
'@

    $c = Replace-One $c $anchor $method "authoritative reconciliation method"

    # TP/SL CLOSE must not cross into a replacement local position.
    $old = @'
            if ($event->action === 'close_only' && isset($event->expected_position_id)) {
                $existingCloseExecution = $this->existingCloseExecution($bot, $event);

                if ($existingCloseExecution) {
                    if ($existingCloseExecution->bot_position_id === null
                        || (int) $existingCloseExecution->bot_position_id !== (int) $event->expected_position_id
                    ) {
                        return $this->result(
                            'ignored',
                            'The scheduled close execution does not match the originally selected position.'
                        );
                    }
                } else {
                    $activePositionId = $bot->activePosition()->value('id');

                    if (!$activePositionId
                        || (int) $activePositionId !== (int) $event->expected_position_id
                    ) {
                        return $this->result(
                            'ignored',
                            'The scheduled close position changed before execution.'
                        );
                    }
                }
            }

'@

    $new = @'
            if ($event->action === 'close_only' && isset($event->expected_position_id)) {
                $existingCloseExecution = $this->existingCloseExecution($bot, $event);

                if ($existingCloseExecution) {
                    if ($existingCloseExecution->bot_position_id === null
                        || (int) $existingCloseExecution->bot_position_id !== (int) $event->expected_position_id
                    ) {
                        return $this->result(
                            'ignored',
                            'The scheduled close execution does not match the originally selected position.'
                        );
                    }
                } else {
                    $activePositionId = $bot->activePosition()->value('id');

                    if (!$activePositionId
                        || (int) $activePositionId !== (int) $event->expected_position_id
                    ) {
                        return $this->result(
                            'ignored',
                            'The scheduled close position changed before execution.'
                        );
                    }
                }
            }

            if ($event->action === 'close' && isset($event->expected_position_id)) {
                $existingCloseExecution = $this->existingCloseExecution($bot, $event);

                if ($existingCloseExecution) {
                    if ($existingCloseExecution->bot_position_id === null
                        || (int) $existingCloseExecution->bot_position_id !== (int) $event->expected_position_id
                    ) {
                        return $this->result(
                            'ignored',
                            'The system CLOSE execution does not match the originally selected position.'
                        );
                    }
                } else {
                    $activePositionId = $bot->activePosition()->value('id');

                    if (!$activePositionId
                        || (int) $activePositionId !== (int) $event->expected_position_id
                    ) {
                        return $this->result(
                            'ignored',
                            'The system CLOSE position changed before execution.'
                        );
                    }
                }
            }

'@

    $c = Replace-One $c $old $new "system CLOSE position guard"

    # A TP/SL close is terminal; it is not a TradingView reversal transition.
    $old = @'
            && $shouldAutoReopenReversal
            && $closeSource === BotPosition::CLOSE_SOURCE_BOT_SIGNAL
            && $bot->bot_type === 'reversal'
            && $hadTrackedLocalPosition
'@

    $new = @'
            && $shouldAutoReopenReversal
            && $closeSource === BotPosition::CLOSE_SOURCE_BOT_SIGNAL
            && !in_array((string) $closeReason, ['take_profit', 'stop_loss'], true)
            && $bot->bot_type === 'reversal'
            && $hadTrackedLocalPosition
'@

    $c = Replace-One $c $old $new "TP/SL reversal suppression"

    # Scale-In: exchange-flat means stale local OPEN; reconcile it immediately.
    $old = @'
        $exchangeType = $exchangeQuantity < 0 ? 'short' : ($exchangeQuantity > 0 ? 'long' : null);

        if ($isSpot) {
'@

    $new = @'
        $exchangeType = $exchangeQuantity < 0 ? 'short' : ($exchangeQuantity > 0 ? 'long' : null);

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

        if ($isSpot) {
'@

    $c = Replace-One $c $old $new "Scale-In stale-local reconciliation"

    $Candidate[$OrderPath] = $c

    # ============================================================
    # ProcessSymbolBotsJob
    # ============================================================

    $c = $Candidate[$SymbolJobPath]

    $old = @'
use App\Services\TradingBots\BotMarketPriceService;
use App\Services\TradingBots\BotSlTpService;
'@

    $new = @'
use App\Services\TradingBots\BotMarketPriceService;
use App\Services\TradingBots\BotOrderExecutionService;
use App\Services\TradingBots\BotSlTpService;
'@

    $c = Replace-One $c $old $new "ProcessSymbolBotsJob import"

    $old = @'
    public function handle(BotSlTpService $slTpService, BotMarketPriceService $priceService): void
'@

    $new = @'
    public function handle(
        BotSlTpService $slTpService,
        BotMarketPriceService $priceService,
        BotOrderExecutionService $orderExecutionService
    ): void
'@

    $c = Replace-One $c $old $new "ProcessSymbolBotsJob handle"

    $old = @'
            if (!$bot->activePosition) {
                continue;
            }

            $currentPrice = $priceService->cachedPriceForBot($bot);
'@

    $new = @'
            if (!$bot->activePosition) {
                continue;
            }

            $positionState = $orderExecutionService
                ->reconcileAuthoritativeOpenPosition($bot);

            if (($positionState['status'] ?? null) !== 'open') {
                continue;
            }

            $currentPrice = $priceService->cachedPriceForBot($bot);
'@

    $c = Replace-One $c $old $new "ProcessSymbolBotsJob reconciliation"

    $Candidate[$SymbolJobPath] = $c

    # ============================================================
    # EvaluateChildBotSlTp
    # ============================================================

    $c = $Candidate[$ChildJobPath]

    $old = @'
use App\Services\System\SystemOperationsMonitorService;
use App\Services\TradingBots\BotSlTpService;
'@

    $new = @'
use App\Services\System\SystemOperationsMonitorService;
use App\Services\TradingBots\BotOrderExecutionService;
use App\Services\TradingBots\BotSlTpService;
'@

    $c = Replace-One $c $old $new "EvaluateChildBotSlTp import"

    $old = @'
    public function handle(BotSlTpService $slTpService): void
'@

    $new = @'
    public function handle(
        BotSlTpService $slTpService,
        BotOrderExecutionService $orderExecutionService
    ): void
'@

    $c = Replace-One $c $old $new "EvaluateChildBotSlTp handle"

    $old = @'
        $slTpService->evaluateSlTp($bot);
'@

    $new = @'
        $positionState = $orderExecutionService
            ->reconcileAuthoritativeOpenPosition($bot);

        if (($positionState['status'] ?? null) !== 'open') {
            return;
        }

        $slTpService->evaluateSlTp($bot);
'@

    $c = Replace-One $c $old $new "EvaluateChildBotSlTp reconciliation"

    $Candidate[$ChildJobPath] = $c

    # ============================================================
    # EvaluateBotSlTp command
    # ============================================================

    $c = $Candidate[$CommandPath]

    $old = @'
use App\Models\Bot;
use App\Services\TradingBots\BotSlTpService;
'@

    $new = @'
use App\Models\Bot;
use App\Services\TradingBots\BotOrderExecutionService;
use App\Services\TradingBots\BotSlTpService;
'@

    $c = Replace-One $c $old $new "EvaluateBotSlTp import"

    $old = @'
    public function handle(BotSlTpService $slTpService): int
'@

    $new = @'
    public function handle(
        BotSlTpService $slTpService,
        BotOrderExecutionService $orderExecutionService
    ): int
'@

    $c = Replace-One $c $old $new "EvaluateBotSlTp handle"

    $old = @'
            try {
                $result = $slTpService->evaluateSlTp($bot);
'@

    $new = @'
            try {
                $positionState = $orderExecutionService
                    ->reconcileAuthoritativeOpenPosition($bot);

                if (($positionState['status'] ?? null) !== 'open') {
                    continue;
                }

                $result = $slTpService->evaluateSlTp($bot);
'@

    $c = Replace-One $c $old $new "EvaluateBotSlTp reconciliation"

    $Candidate[$CommandPath] = $c

    # ============================================================
    # Static candidate contracts
    # ============================================================

    if ($Candidate[$OrderPath] -notmatch 'public function reconcileAuthoritativeOpenPosition') {
        Fail "Authoritative reconciliation method missing."
    }

    if ($Candidate[$OrderPath] -notmatch 'system CLOSE position changed before execution') {
        Fail "System CLOSE position guard missing."
    }

    if ($Candidate[$OrderPath] -notmatch "!\s*in_array\(\(string\) \`$closeReason, \['take_profit', 'stop_loss'\]") {
        Fail "TP/SL reversal suppression missing."
    }

    if ($Candidate[$OrderPath] -notmatch 'stale local position was reconciled as closed') {
        Fail "Scale-In stale-local reconciliation missing."
    }

    foreach ($path in @($SymbolJobPath, $ChildJobPath, $CommandPath)) {
        if ($Candidate[$path] -notmatch 'reconcileAuthoritativeOpenPosition') {
            Fail "Evaluator reconciliation missing from $path"
        }
    }

    Write-Host "STATIC_CONTRACTS=PASS"

    # ============================================================
    # Write candidate temp files and syntax-check every candidate.
    # No source mutation occurs before all candidate syntax checks pass.
    # ============================================================

    foreach ($file in $Files) {
        $path = $file.Path
        $temp = "$path.sltp-authoritative-v1.candidate.php"
        $TempFiles[$path] = $temp

        $writeContent = Restore-Newlines `
            $Candidate[$path] `
            $NewlineStyle[$path]

        [IO.File]::WriteAllText(
            $temp,
            $writeContent,
            (New-Object Text.UTF8Encoding($false))
        )

        & php -l $temp

        if ($LASTEXITCODE -ne 0) {
            Fail "Candidate PHP syntax failed: $path"
        }
    }

    Write-Host "CANDIDATE_PHP_SYNTAX=PASS"

    # ============================================================
    # Back up and commit all four files.
    # ============================================================

    New-Item -ItemType Directory -Path $BackupDir -Force | Out-Null

    foreach ($file in $Files) {
        Copy-Item `
            -LiteralPath $file.Path `
            -Destination (Join-Path $BackupDir ([IO.Path]::GetFileName($file.Path))) `
            -Force
    }

    foreach ($file in $Files) {
        Move-Item `
            -LiteralPath $TempFiles[$file.Path] `
            -Destination $file.Path `
            -Force
    }

    foreach ($file in $Files) {
        & php -l $file.Path

        if ($LASTEXITCODE -ne 0) {
            Fail "Post-write PHP syntax failed: $($file.Path)"
        }
    }

    Write-Host ""
    Write-Host "PATCH_APPLIED=YES"
    Write-Host "BACKUP=$BackupDir"
    Write-Host "DATABASE_MUTATION=NO"
    Write-Host "EXCHANGE_CALLS_DURING_PATCH=NO"
    Write-Host "AUTHORITATIVE_POSITION_RECONCILIATION=ENABLED"
    Write-Host "TP_SL_POSITION_IDENTITY_GUARD=ENABLED"
    Write-Host "TP_SL_REVERSAL_REOPEN=DISABLED"
    Write-Host "SCALE_IN_FLAT_RECONCILIATION=ENABLED"
    Write-Host ""

    foreach ($file in $Files) {
        Write-Host "$($file.Path)"
        Write-Host "POST_SHA256=$(Hash $file.Path)"
        Write-Host ""
    }
}
catch {
    foreach ($path in $TempFiles.Keys) {
        $temp = $TempFiles[$path]

        if ($temp -and (Test-Path -LiteralPath $temp)) {
            Remove-Item -LiteralPath $temp -Force -ErrorAction SilentlyContinue
        }
    }

    if (Test-Path -LiteralPath $BackupDir) {
        foreach ($file in $Files) {
            $backup = Join-Path $BackupDir ([IO.Path]::GetFileName($file.Path))

            if (Test-Path -LiteralPath $backup) {
                Copy-Item -LiteralPath $backup -Destination $file.Path -Force
            }
        }

        Write-Host "ROLLBACK=COMPLETED"
    } else {
        Write-Host "SOURCE_MUTATION=NONE"
    }

    Write-Host "PATCH_APPLIED=NO"
    Write-Host "ERROR=$($_.Exception.Message)"
    exit 1
}