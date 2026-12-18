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

$TestPath = Join-Path $Root "tests\Unit\TradingBots\BotOrderExecutionServiceTest.php"
$SourcePath = Join-Path $Root "app\Services\TradingBots\BotOrderExecutionService.php"

$ExpectedTestSha = "53AA7C4D2D00ED54FBE0725F12411AE1303A8535E6B528C5FBAD2A26FD42E77C"
$ExpectedSourceSha = "39B6CE4643E7F45FBB2D7B202CA12BE7F7E88393580E5F0C5AB74BF11954298B"

Write-Host "Tradeless Scale-In Flat Recheck Regression Tests v1"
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
    public function test_same_direction_tradingview_open_scales_in_and_updates_the_existing_position(): void
'@

$Insert = @'
    public function test_scale_in_transient_flat_recheck_preserves_local_position_when_exchange_is_open(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);

        $bot = $this->createBot($user, $account, [
            'symbol' => 'BTCUSDT',
            'order_size' => 500,
            'leverage' => 10,
            'scale_in_enabled' => true,
            'scale_in_mode' => 'fixed',
            'scale_in_value' => 20,
            'max_scale_ins' => 3,
            'max_position_margin' => 110,
        ]);

        $position = BotPosition::query()->create([
            'bot_id' => $bot->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 20,
            'contracts' => 25,
            'pnl' => 0,
            'opening_data' => ['status' => 'open'],
        ]);

        $webhookEvent = \App\Models\BotWebhookEvent::query()->create([
            'bot_id' => $bot->id,
            'alert_id' => 'scale-in-transient-flat-recheck-open',
            'webhook_token' => 'test-token',
            'webhook_id' => $bot->webhook_id,
            'symbol' => $bot->symbol,
            'action' => 'open',
            'side' => 'buy',
            'position_type' => 'long',
            'status' => 'processing',
        ]);

        $adapter = Mockery::mock(ExchangeAdapter::class);

        $adapter->shouldReceive('position')
            ->twice()
            ->andReturn(
                [
                    'ok' => true,
                    'data' => [
                        'positionAmt' => '0',
                    ],
                ],
                [
                    'ok' => true,
                    'data' => [
                        'positionAmt' => '-25',
                        'entryPrice' => '20',
                    ],
                ]
            );

        $adapter->shouldNotReceive('placeMarketOrder');
        $adapter->shouldNotReceive('latestPrice');
        $adapter->shouldNotReceive('symbolInfo');

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldReceive('forAccount')
            ->atLeast()
            ->once()
            ->andReturn($adapter);

        $service = new BotOrderExecutionService(
            $manager,
            app(BotSettingsService::class)
        );

        $result = $service->execute($bot, (object) [
            'action' => 'open',
            'side' => 'buy',
            'position_type' => 'long',
            'source' => BotPosition::CLOSE_SOURCE_BOT_SIGNAL,
            'bot_webhook_event_id' => $webhookEvent->id,
        ]);

        $position->refresh();

        $this->assertSame('ignored', $result['status']);
        $this->assertStringContainsString(
            'direction no longer matches',
            $result['message']
        );
        $this->assertNull($position->close_source);
        $this->assertNull($position->price_exit);
        $this->assertTrue(
            BotPosition::query()
                ->whereKey($position->id)
                ->whereNull('price_exit')
                ->whereNull('close_source')
                ->exists()
        );
    }

    public function test_scale_in_reconciles_stale_local_position_only_after_second_flat_confirmation(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);

        $bot = $this->createBot($user, $account, [
            'symbol' => 'BTCUSDT',
            'order_size' => 500,
            'leverage' => 10,
            'scale_in_enabled' => true,
            'scale_in_mode' => 'fixed',
            'scale_in_value' => 20,
            'max_scale_ins' => 3,
            'max_position_margin' => 110,
            'bot_opened' => now(),
        ]);

        $position = BotPosition::query()->create([
            'bot_id' => $bot->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 20,
            'contracts' => 25,
            'pnl' => 15,
            'opening_data' => ['status' => 'open'],
        ]);

        $webhookEvent = \App\Models\BotWebhookEvent::query()->create([
            'bot_id' => $bot->id,
            'alert_id' => 'scale-in-confirmed-flat-recheck',
            'webhook_token' => 'test-token',
            'webhook_id' => $bot->webhook_id,
            'symbol' => $bot->symbol,
            'action' => 'open',
            'side' => 'buy',
            'position_type' => 'long',
            'status' => 'processing',
        ]);

        $flatResponse = [
            'ok' => true,
            'data' => [
                'positionAmt' => '0',
            ],
        ];

        $adapter = Mockery::mock(ExchangeAdapter::class);

        $adapter->shouldReceive('position')
            ->twice()
            ->andReturn($flatResponse);

        $adapter->shouldNotReceive('placeMarketOrder');
        $adapter->shouldNotReceive('latestPrice');
        $adapter->shouldNotReceive('symbolInfo');

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldReceive('forAccount')
            ->atLeast()
            ->once()
            ->andReturn($adapter);

        $service = new BotOrderExecutionService(
            $manager,
            app(BotSettingsService::class)
        );

        $result = $service->execute($bot, (object) [
            'action' => 'open',
            'side' => 'buy',
            'position_type' => 'long',
            'source' => BotPosition::CLOSE_SOURCE_BOT_SIGNAL,
            'bot_webhook_event_id' => $webhookEvent->id,
        ]);

        $position->refresh();
        $bot->refresh();

        $this->assertSame('ignored', $result['status']);
        $this->assertStringContainsString(
            'confirmed flat',
            $result['message']
        );
        $this->assertSame(
            BotPosition::CLOSE_SOURCE_EXCHANGE_AUTO_CLOSED,
            $position->close_source
        );
        $this->assertNull($position->price_exit);
        $this->assertSame('0.00000000', $position->pnl);
        $this->assertNull($bot->bot_opened);
        $this->assertFalse($bot->activePosition()->exists());
    }

    public function test_same_direction_tradingview_open_scales_in_and_updates_the_existing_position(): void
'@

$Count = ([regex]::Matches(
    $Content,
    [regex]::Escape($Anchor.Replace("`r`n", "`n"))
)).Count

if ($Count -ne 1) {
    Fail "Insertion anchor mismatch. Found=$Count"
}

if ($Content -match "test_scale_in_transient_flat_recheck_preserves_local_position_when_exchange_is_open") {
    Fail "Transient-flat regression test already exists."
}

if ($Content -match "test_scale_in_reconciles_stale_local_position_only_after_second_flat_confirmation") {
    Fail "Confirmed-flat regression test already exists."
}

$Candidate = $Content.Replace(
    $Anchor.Replace("`r`n", "`n"),
    $Insert.Replace("`r`n", "`n")
)

if ($Candidate -notmatch "test_scale_in_transient_flat_recheck_preserves_local_position_when_exchange_is_open") {
    Fail "Transient-flat regression test missing from candidate."
}

if ($Candidate -notmatch "test_scale_in_reconciles_stale_local_position_only_after_second_flat_confirmation") {
    Fail "Confirmed-flat regression test missing from candidate."
}

Write-Host "STATIC_CONTRACTS=PASS"

$Temp = "$TestPath.scalein-flat-recheck-tests-v1.candidate.php"
$Stamp = Get-Date -Format "yyyyMMdd-HHmmss"
$BackupDir = Join-Path $Root ".scalein-flat-recheck-tests-v1-backup-$Stamp"
$Backup = Join-Path $BackupDir "BotOrderExecutionServiceTest.php"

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
    Copy-Item -LiteralPath $TestPath -Destination $Backup -Force

    Move-Item -LiteralPath $Temp -Destination $TestPath -Force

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
    Write-Host "SCALE_IN_TRANSIENT_FLAT_REGRESSION=ADDED"
    Write-Host "SCALE_IN_CONFIRMED_FLAT_REGRESSION=ADDED"
    Write-Host "POST_SHA256=$(Hash $TestPath)"
}
catch {
    if (Test-Path -LiteralPath $Temp) {
        Remove-Item -LiteralPath $Temp -Force -ErrorAction SilentlyContinue
    }

    if (Test-Path -LiteralPath $Backup) {
        Copy-Item -LiteralPath $Backup -Destination $TestPath -Force
        Write-Host "ROLLBACK=COMPLETED"
    } else {
        Write-Host "SOURCE_MUTATION=NONE"
    }

    Write-Host "PATCH_APPLIED=NO"
    Write-Host "ERROR=$($_.Exception.Message)"
    exit 1
}