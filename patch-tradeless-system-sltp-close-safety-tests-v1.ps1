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

$TestPath = Join-Path $Root "tests\Unit\TradingBots\BotCloseOrderIdempotencyTest.php"
$SourcePath = Join-Path $Root "app\Services\TradingBots\BotOrderExecutionService.php"

$ExpectedTestSha = "0B6FBDBFB6CEE1A2D92384FBF893303062AD5604354BE77961D5B4F7378FE93C"
$ExpectedSourceSha = "39B6CE4643E7F45FBB2D7B202CA12BE7F7E88393580E5F0C5AB74BF11954298B"

Write-Host "Tradeless System SL/TP CLOSE Safety Tests v1"
Write-Host "Root: $Root"
Write-Host ""

foreach ($path in @($TestPath, $SourcePath)) {
    if (-not (Test-Path -LiteralPath $path)) {
        Fail "Missing file: $path"
    }
}

$ActualTestSha = Hash $TestPath
$ActualSourceSha = Hash $SourcePath

if ($ActualTestSha -ne $ExpectedTestSha) {
    Fail "Test SHA mismatch.`nExpected=$ExpectedTestSha`nActual=$ActualTestSha"
}

if ($ActualSourceSha -ne $ExpectedSourceSha) {
    Fail "Source SHA mismatch.`nExpected=$ExpectedSourceSha`nActual=$ActualSourceSha"
}

Write-Host "PRE_FLIGHT_SHA=PASS"

$Original = [IO.File]::ReadAllText($TestPath)
$Content = $Original.Replace("`r`n", "`n")

$Anchor = @'
    public function test_manual_close_keeps_existing_non_durable_behavior(): void
'@

$Insert = @'
    public function test_system_sltp_close_uses_stable_durable_execution_and_retry_does_not_resubmit(): void
    {
        [$bot, $position] = $this->webhookCloseBotPositionAndEvent(
            'system-sltp-stable-close'
        );

        $reference = 'system-sltp:position:' . $position->id . ':take_profit';
        $clientOrderId = null;

        $adapter = $this->freshCloseAdapter(
            function (array $order) use (&$clientOrderId): array {
                $clientOrderId = (string) $order['client_order_id'];

                return [
                    'ok' => true,
                    'status' => 'fulfilled',
                    'data' => [
                        'status' => 'FILLED',
                        'executedQty' => '0.02',
                        'avgPrice' => '50100',
                        'orderId' => 'system-sltp-close-1',
                        'clientOrderId' => $clientOrderId,
                    ],
                ];
            }
        );

        $copy = Mockery::mock(BotCopyTradeExecutionService::class);
        $copy->shouldNotReceive('propagateToChildren');

        $slTp = $this->closeSlTpMock($bot, $position);

        $service = $this->serviceForAdapter(
            $adapter,
            $copy,
            $slTp
        );

        $event = (object) [
            'action' => 'close',
            'side' => null,
            'position_type' => 'long',
            'source' => BotPosition::CLOSE_SOURCE_BOT_SIGNAL,
            'activity_source' => BotHistory::SOURCE_SYSTEM,
            'close_reason' => 'take_profit',
            'expected_position_id' => $position->id,
            'order_execution_reference' => $reference,
            'propagate_to_children' => false,
        ];

        $first = $service->execute($bot, $event);
        $second = $service->execute($bot->fresh(), $event);

        $execution = BotOrderExecution::query()->sole();

        $expectedKey = 'close:' . hash(
            'sha256',
            'reference:' . $reference . ':bot:' . $bot->id . ':leg:close'
        );

        $this->assertSame('success', $first['status']);
        $this->assertSame('success', $second['status']);
        $this->assertSame($expectedKey, $execution->execution_key);
        $this->assertSame(
            'pslcl' . substr(hash('sha256', $expectedKey), 0, 27),
            $clientOrderId
        );
        $this->assertSame(
            (int) $position->id,
            (int) $execution->bot_position_id
        );
        $this->assertSame(
            'take_profit',
            data_get($execution->request_payload, 'close_reason')
        );
        $this->assertSame(
            BotOrderExecution::STATUS_COMPLETED,
            $execution->status
        );
        $this->assertSame(1, BotOrderExecution::query()->count());
        $this->assertSame(
            1,
            BotHistory::query()
                ->where('bot_id', $bot->id)
                ->where('name', 'close_success')
                ->count()
        );
    }

    public function test_system_sltp_expected_position_guard_cannot_close_replacement_position(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);

        $bot = $this->createBot($user, $account, [
            'symbol' => 'BTCUSDT',
            'order_size' => 1000,
            'leverage' => 10,
            'bot_opened' => now(),
        ]);

        $oldPosition = $this->createOpenPosition($bot);

        $oldPosition->forceFill([
            'price_exit' => 50100,
            'close_source' => BotPosition::CLOSE_SOURCE_EXCHANGE_AUTO_CLOSED,
        ])->save();

        $newPosition = $this->createOpenPosition($bot);

        $reference = 'system-sltp:position:'
            . $oldPosition->id
            . ':stop_loss';

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldNotReceive('forAccount');

        $service = new BotOrderExecutionService(
            exchangeManager: $manager,
            settings: app(BotSettingsService::class)
        );

        $result = $service->execute($bot->fresh(), (object) [
            'action' => 'close',
            'side' => null,
            'position_type' => 'long',
            'source' => BotPosition::CLOSE_SOURCE_BOT_SIGNAL,
            'activity_source' => BotHistory::SOURCE_SYSTEM,
            'close_reason' => 'stop_loss',
            'expected_position_id' => $oldPosition->id,
            'order_execution_reference' => $reference,
            'propagate_to_children' => false,
        ]);

        $newPosition->refresh();

        $this->assertSame('ignored', $result['status']);
        $this->assertStringContainsString(
            'position changed before execution',
            $result['message']
        );
        $this->assertNull($newPosition->price_exit);
        $this->assertNull($newPosition->close_source);
        $this->assertSame(
            (int) $newPosition->id,
            (int) $bot->fresh()->activePosition()->value('id')
        );
        $this->assertSame(0, BotOrderExecution::query()->count());
    }

    public function test_system_sltp_close_does_not_auto_reopen_reversal_bot(): void
    {
        [$bot, $position] = $this->webhookCloseBotPositionAndEvent(
            'system-sltp-reversal-no-reopen',
            [
                'bot_type' => 'reversal',
                'bot_opened' => now(),
            ]
        );

        $reference = 'system-sltp:position:'
            . $position->id
            . ':take_profit';

        $adapter = $this->freshCloseAdapter(
            function (array $order): array {
                return [
                    'ok' => true,
                    'status' => 'fulfilled',
                    'data' => [
                        'status' => 'FILLED',
                        'executedQty' => '0.02',
                        'avgPrice' => '50100',
                        'orderId' => 'system-sltp-reversal-close',
                        'clientOrderId' => $order['client_order_id'],
                    ],
                ];
            }
        );

        $adapter->shouldNotReceive('changeLeverage');
        $adapter->shouldNotReceive('latestPrice');

        $copy = Mockery::mock(BotCopyTradeExecutionService::class);
        $copy->shouldNotReceive('propagateToChildren');

        $slTp = $this->closeSlTpMock($bot, $position);

        $service = $this->serviceForAdapter(
            $adapter,
            $copy,
            $slTp
        );

        $result = $service->execute($bot, (object) [
            'action' => 'close',
            'side' => null,
            'position_type' => 'long',
            'source' => BotPosition::CLOSE_SOURCE_BOT_SIGNAL,
            'activity_source' => BotHistory::SOURCE_SYSTEM,
            'close_reason' => 'take_profit',
            'expected_position_id' => $position->id,
            'order_execution_reference' => $reference,
            'propagate_to_children' => false,
        ]);

        $this->assertSame('success', $result['status']);
        $this->assertSame(
            1,
            BotPosition::query()
                ->where('bot_id', $bot->id)
                ->count()
        );
        $this->assertSame(
            0,
            BotHistory::query()
                ->where('bot_id', $bot->id)
                ->where('name', 'reversal_open_success')
                ->count()
        );
        $this->assertSame(
            1,
            BotOrderExecution::query()
                ->where('bot_id', $bot->id)
                ->count()
        );
    }

    public function test_manual_close_keeps_existing_non_durable_behavior(): void
'@

$Count = ([regex]::Matches(
    $Content,
    [regex]::Escape($Anchor.Replace("`r`n", "`n"))
)).Count

if ($Count -ne 1) {
    Fail "Insertion anchor mismatch. Found=$Count"
}

$Names = @(
    "test_system_sltp_close_uses_stable_durable_execution_and_retry_does_not_resubmit",
    "test_system_sltp_expected_position_guard_cannot_close_replacement_position",
    "test_system_sltp_close_does_not_auto_reopen_reversal_bot"
)

foreach ($name in $Names) {
    if ($Content -match [regex]::Escape($name)) {
        Fail "Regression test already exists: $name"
    }
}

$Candidate = $Content.Replace(
    $Anchor.Replace("`r`n", "`n"),
    $Insert.Replace("`r`n", "`n")
)

foreach ($name in $Names) {
    if ($Candidate -notmatch [regex]::Escape($name)) {
        Fail "Candidate missing regression test: $name"
    }
}

Write-Host "STATIC_CONTRACTS=PASS"

$Temp = "$TestPath.system-sltp-close-safety-v1.candidate.php"
$Stamp = Get-Date -Format "yyyyMMdd-HHmmss"
$BackupDir = Join-Path $Root ".system-sltp-close-safety-tests-v1-backup-$Stamp"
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

    Copy-Item `
        -LiteralPath $TestPath `
        -Destination $Backup `
        -Force

    Move-Item `
        -LiteralPath $Temp `
        -Destination $TestPath `
        -Force

    & php -l $TestPath

    if ($LASTEXITCODE -ne 0) {
        Copy-Item -LiteralPath $Backup -Destination $TestPath -Force
        Fail "Post-write PHP syntax failed. Original restored."
    }

    Write-Host ""
    Write-Host "PATCH_APPLIED=YES"
    Write-Host "BACKUP=$BackupDir"
    Write-Host "APPLICATION_SOURCE_MUTATION=NO"
    Write-Host "TEST_SOURCE_MUTATION=YES"
    Write-Host "DATABASE_MUTATION=NO"
    Write-Host "EXCHANGE_CALLS=NO"
    Write-Host "SYSTEM_SLTP_DURABLE_IDENTITY_REGRESSION=ADDED"
    Write-Host "SYSTEM_SLTP_POSITION_IDENTITY_GUARD_REGRESSION=ADDED"
    Write-Host "SYSTEM_SLTP_REVERSAL_REOPEN_SUPPRESSION_REGRESSION=ADDED"
    Write-Host "POST_SHA256=$(Hash $TestPath)"
}
catch {
    if (Test-Path -LiteralPath $Temp) {
        Remove-Item `
            -LiteralPath $Temp `
            -Force `
            -ErrorAction SilentlyContinue
    }

    if (Test-Path -LiteralPath $Backup) {
        Copy-Item `
            -LiteralPath $Backup `
            -Destination $TestPath `
            -Force

        Write-Host "ROLLBACK=COMPLETED"
    } else {
        Write-Host "SOURCE_MUTATION=NONE"
    }

    Write-Host "PATCH_APPLIED=NO"
    Write-Host "ERROR=$($_.Exception.Message)"
    exit 1
}