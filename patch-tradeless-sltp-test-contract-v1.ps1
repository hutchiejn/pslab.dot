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

function Replace-Method(
    [string]$Content,
    [string]$MethodName,
    [string]$Replacement
) {
    $pattern = '(?ms)^    public function ' +
        [regex]::Escape($MethodName) +
        '\(\): void\s*\{.*?(?=^    public function |\z)'

    $regex = [regex]::new($pattern)

    $matches = $regex.Matches($Content)

    if ($matches.Count -ne 1) {
        Fail "Method replacement mismatch for $MethodName. Found=$($matches.Count)"
    }

    return $regex.Replace($Content, $Replacement, 1)
}

$Root = [IO.Path]::GetFullPath($Root)

$CleanupPath = Join-Path $Root "tests\Unit\TradingBots\BotSlTpDisableNativeProtectionCleanupTest.php"
$EvaluationPath = Join-Path $Root "tests\Unit\TradingBots\BotSlTpEvaluationSemanticsTest.php"
$ServiceTestPath = Join-Path $Root "tests\Unit\TradingBots\BotSlTpServiceTest.php"
$OrderTestPath = Join-Path $Root "tests\Unit\TradingBots\BotOrderExecutionServiceTest.php"

$SlTpSourcePath = Join-Path $Root "app\Services\TradingBots\BotSlTpService.php"
$OrderSourcePath = Join-Path $Root "app\Services\TradingBots\BotOrderExecutionService.php"

$Expected = @{
    $CleanupPath = "8F0E35523D2C0A68B66343C3D20CCE60D6115771FBD05D1EA92BA60FB540A886"
    $EvaluationPath = "EF03A6D31B5E84E472ACF52D1790063DA30F4D73797FD1262335E4712FF13293"
    $ServiceTestPath = "FB77FCB9B6CDBBE2C7326DE6E33A12F6D36361340111AE45345B633311FA50CC"
    $OrderTestPath = "EE1530B963122AA953C01B0F536DC133E54C49E3EC4592C190D11DF65DBE571D"
    $SlTpSourcePath = "A7A7AC28F073BC41444B8F263C133524CDA6C64DEAD675691E146A91C5B6CD1E"
    $OrderSourcePath = "D90460B0AD865B9B5430ACEB9738789035FF53BC49B8E6F8EC4662E9DB8159AD"
}

Write-Host "Tradeless System-Owned SL/TP Test Contract v1"
Write-Host "Root: $Root"
Write-Host ""

foreach ($path in $Expected.Keys) {
    if (-not (Test-Path -LiteralPath $path)) {
        Fail "Missing file: $path"
    }

    $actual = Hash $path

    if ($actual -ne $Expected[$path]) {
        Fail "SHA mismatch: $path`nExpected=$($Expected[$path])`nActual=$actual"
    }

    Write-Host "SHA PASS  $path"
}

Write-Host "PRE_FLIGHT=PASS"

$Stamp = Get-Date -Format "yyyyMMdd-HHmmss"
$BackupDir = Join-Path $Root ".sltp-test-contract-v1-backup-$Stamp"

$TestFiles = @(
    $CleanupPath,
    $EvaluationPath,
    $ServiceTestPath,
    $OrderTestPath
)

$Original = @{}
$Candidate = @{}
$Temps = @{}

foreach ($path in $TestFiles) {
    $Original[$path] = [IO.File]::ReadAllText($path)
    $Candidate[$path] = $Original[$path].Replace("`r`n", "`n")
}

try {
    # ============================================================
    # Cleanup contract:
    # tracked legacy cleanup remains targeted, never symbol-wide.
    # ============================================================

    $c = $Candidate[$CleanupPath]

    $c = $c.Replace(
        'test_tracked_protection_guard_precedes_symbol_wide_fallback',
        'test_tracked_protection_cleanup_is_targeted_and_has_no_symbol_wide_fallback'
    )

    $c = $c.Replace(
        "'PHASE8_TRACKED_CANCEL_NO_SYMBOL_FALLBACK_V3'",
        "'cancelProtectionOrders'"
    )

    $old = @'
        $this->assertNotFalse($guard);
        $this->assertNotFalse($fallback);
        $this->assertLessThan($fallback, $guard);

'@

    $new = @'
        $this->assertNotFalse($guard);
        $this->assertFalse($fallback);

'@

    $count = ([regex]::Matches(
        $c,
        [regex]::Escape($old.Replace("`r`n", "`n"))
    )).Count

    if ($count -ne 1) {
        Fail "Cleanup assertion anchor mismatch. Found=$count"
    }

    $c = $c.Replace(
        $old.Replace("`r`n", "`n"),
        $new.Replace("`r`n", "`n")
    )

    $Candidate[$CleanupPath] = $c

    # ============================================================
    # Evaluation semantics:
    # no trigger = remain armed in Tradeless, no exchange order.
    # ============================================================

    $c = $Candidate[$EvaluationPath]

    $count = ([regex]::Matches(
        $c,
        [regex]::Escape('$this->assertTrue($service->placedOrders);')
    )).Count

    if ($count -ne 2) {
        Fail "Expected exactly two obsolete placedOrders assertions. Found=$count"
    }

    $c = $c.Replace(
        '$this->assertTrue($service->placedOrders);',
        '$this->assertFalse($service->placedOrders);'
    )

    $c = $c.Replace(
        'test_evaluate_without_fixed_usdt_hit_returns_false_after_maintaining_orders',
        'test_evaluate_without_fixed_usdt_hit_returns_false_without_creating_exchange_orders'
    )

    $c = $c.Replace(
        'test_price_evaluation_between_targets_returns_false_after_maintaining_orders',
        'test_price_evaluation_between_targets_returns_false_without_creating_exchange_orders'
    )

    $Candidate[$EvaluationPath] = $c

    # ============================================================
    # BotSlTpService contract.
    # ============================================================

    $c = $Candidate[$ServiceTestPath]

    $method = @'
    public function test_scale_in_protection_reports_application_only_when_no_legacy_native_state_exists(): void
    {
        [$bot, $position] = $this->scaleInProtectionFixture();

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldNotReceive('forAccount');

        $result = (new BotSlTpService($manager))
            ->reconcileAfterPositionScale($bot, $position);

        $this->assertSame('application_only', $result['status']);
        $this->assertStringContainsString(
            'Tradeless-managed SL/TP remains active',
            $result['message']
        );
        $this->assertStringContainsString(
            'No exchange-native TP/SL orders were created',
            $result['message']
        );
    }

'@

    $c = Replace-Method `
        $c `
        "test_scale_in_protection_reports_application_only_when_native_orders_are_unsupported" `
        $method

    $method = @'
    public function test_every_registered_adapter_keeps_tradeless_managed_protection_active(): void
    {
        $drivers = [
            Exchange::DRIVER_BINANCE_SPOT => [Exchange::VENDOR_BINANCE, 'spot'],
            Exchange::DRIVER_BYBIT_FUTURES => [Exchange::VENDOR_BYBIT, 'futures'],
            Exchange::DRIVER_BYBIT_SPOT => [Exchange::VENDOR_BYBIT, 'spot'],
            Exchange::DRIVER_BITGET_FUTURES => [Exchange::VENDOR_BITGET, 'futures'],
            Exchange::DRIVER_BITGET_SPOT => [Exchange::VENDOR_BITGET, 'spot'],
            Exchange::DRIVER_KUCOIN_FUTURES => [Exchange::VENDOR_KUCOIN, 'futures'],
            Exchange::DRIVER_KUCOIN_SPOT => [Exchange::VENDOR_KUCOIN, 'spot'],
            Exchange::DRIVER_OKX_FUTURES => [Exchange::VENDOR_OKX, 'futures'],
            Exchange::DRIVER_OKX_SPOT => [Exchange::VENDOR_OKX, 'spot'],
        ];

        $service = new BotSlTpService(app(ExchangeManager::class));

        foreach ($drivers as $driver => [$vendor, $marketType]) {
            [$bot, $position] = $this->scaleInProtectionFixture(
                $marketType,
                $driver,
                $vendor
            );

            $result = $service->reconcileAfterPositionScale(
                $bot,
                $position
            );

            $this->assertSame(
                'application_only',
                $result['status'],
                $driver
            );

            $this->assertStringContainsString(
                'Tradeless-managed SL/TP remains active',
                $result['message'],
                $driver
            );
        }
    }

'@

    $c = Replace-Method `
        $c `
        "test_every_registered_adapter_without_native_orders_keeps_application_protection_active" `
        $method

    $method = @'
    public function test_scale_in_protection_surfaces_tracked_legacy_cancel_failure_for_retry(): void
    {
        [$bot, $position] = $this->scaleInProtectionFixture();

        $tracked = [
            'provider' => 'binance_futures_algo',
            'owner_key' => 'pslp-legacy-test',
            'stop_loss' => [
                'algo_id' => 9001,
                'client_algo_id' => 'pslp-legacy-test-sl',
            ],
            'take_profit' => null,
        ];

        $position->forceFill([
            'native_protection' => json_encode($tracked),
        ])->save();

        $adapter = Mockery::mock(BinanceFuturesAdapter::class);
        $adapter->shouldReceive('cancelProtectionOrders')
            ->once()
            ->withArgs(function ($account, array $protection) use ($bot, $tracked): bool {
                $this->assertSame(
                    (int) $bot->exchange_api_key_id,
                    (int) $account->id
                );
                $this->assertSame($tracked, $protection);

                return true;
            })
            ->andReturn([
                'ok' => false,
                'status' => 'failed',
                'message' => 'Temporary exchange failure.',
            ]);

        $adapter->shouldNotReceive('cancelOpenOrders');
        $adapter->shouldNotReceive('syncProtectionOrders');
        $adapter->shouldNotReceive('placeStopLossOrder');
        $adapter->shouldNotReceive('placeTakeProfitOrder');

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldReceive('forAccount')
            ->once()
            ->andReturn($adapter);

        $result = (new BotSlTpService($manager))
            ->reconcileAfterPositionScale($bot, $position);

        $this->assertSame('degraded', $result['status']);
        $this->assertStringContainsString(
            'could not be removed safely',
            $result['message']
        );

        $this->assertNotEmpty(
            $position->fresh()->getAttribute('native_protection')
        );
    }

'@

    $c = Replace-Method `
        $c `
        "test_scale_in_protection_surfaces_native_cancel_failure_for_retry" `
        $method

    $method = @'
    public function test_untracked_scale_in_protection_does_not_query_symbol_rules_or_create_native_orders(): void
    {
        [$bot, $position] = $this->scaleInProtectionFixture();

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldNotReceive('forAccount');

        $result = (new BotSlTpService($manager))
            ->reconcileAfterPositionScale($bot, $position);

        $this->assertSame('application_only', $result['status']);
        $this->assertStringContainsString(
            'No exchange-native TP/SL orders were created',
            $result['message']
        );
    }

'@

    $c = Replace-Method `
        $c `
        "test_native_protection_keeps_existing_orders_when_symbol_rules_are_unavailable" `
        $method

    $method = @'
    public function test_scale_in_protection_cleans_tracked_legacy_native_state_without_recreating_orders(): void
    {
        [$bot, $position] = $this->scaleInProtectionFixture();

        $tracked = [
            'provider' => 'binance_futures_algo',
            'owner_key' => 'pslp-legacy-test',
            'stop_loss' => [
                'algo_id' => 9001,
                'client_algo_id' => 'pslp-legacy-test-sl',
            ],
            'take_profit' => null,
        ];

        $position->forceFill([
            'native_protection' => json_encode($tracked),
        ])->save();

        $adapter = Mockery::mock(BinanceFuturesAdapter::class);
        $adapter->shouldReceive('cancelProtectionOrders')
            ->once()
            ->withArgs(function ($account, array $protection) use ($bot, $tracked): bool {
                $this->assertSame(
                    (int) $bot->exchange_api_key_id,
                    (int) $account->id
                );
                $this->assertSame($tracked, $protection);

                return true;
            })
            ->andReturn([
                'ok' => true,
                'status' => 'fulfilled',
                'message' => 'Tracked legacy protection cancelled.',
            ]);

        $adapter->shouldNotReceive('cancelOpenOrders');
        $adapter->shouldNotReceive('syncProtectionOrders');
        $adapter->shouldNotReceive('placeStopLossOrder');
        $adapter->shouldNotReceive('placeTakeProfitOrder');

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldReceive('forAccount')
            ->once()
            ->andReturn($adapter);

        $service = new BotSlTpService($manager);

        $first = $service->reconcileAfterPositionScale(
            $bot,
            $position
        );

        $second = $service->reconcileAfterPositionScale(
            $bot,
            $position->fresh()
        );

        $this->assertSame('application_only', $first['status']);
        $this->assertSame('application_only', $second['status']);
    }

'@

    $c = Replace-Method `
        $c `
        "test_scale_in_protection_uses_tracked_native_sync_when_adapter_supports_it" `
        $method

    $method = @'
    public function test_application_owned_protection_does_not_record_native_synchronization_history(): void
    {
        [$bot, $position] = $this->scaleInProtectionFixture();

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldNotReceive('forAccount');

        $service = new BotSlTpService($manager);

        $service->reconcileAfterPositionScale($bot, $position);
        $service->reconcileAfterPositionScale($bot, $position->fresh());

        $history = BotHistory::query()
            ->where('bot_id', $bot->id)
            ->where('bot_position_id', $position->id)
            ->where('name', 'sl_tp_native_protection_synchronized')
            ->get();

        $this->assertCount(0, $history);
    }

'@

    $c = Replace-Method `
        $c `
        "test_native_protection_success_is_logged_once_and_duplicate_maintenance_is_not_relogged" `
        $method

    $method = @'
    public function test_spot_scale_in_protection_remains_application_only_without_native_orders(): void
    {
        [$bot, $position] = $this->scaleInProtectionFixture('spot');

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldNotReceive('forAccount');

        $result = (new BotSlTpService($manager))
            ->reconcileAfterPositionScale($bot, $position);

        $this->assertSame('application_only', $result['status']);
        $this->assertStringContainsString(
            'No exchange-native TP/SL orders were created',
            $result['message']
        );
    }

'@

    $c = Replace-Method `
        $c `
        "test_spot_native_protection_uses_the_same_shared_precision_preflight" `
        $method

    $Candidate[$ServiceTestPath] = $c

    # ============================================================
    # Regression for the actual production bug:
    #
    # Tradeless local position says OPEN
    # exchange says FLAT twice
    # => local position must be reconciled CLOSED
    # => no market CLOSE order may be submitted.
    # ============================================================

    $c = $Candidate[$OrderTestPath]

    $anchor = @'
    public function test_open_flow_fails_fast_when_exchange_position_lookup_fails(): void
'@

    $regression = @'
    public function test_authoritative_reconciliation_closes_stale_local_position_without_submitting_close_order(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);

        $bot = $this->createBot($user, $account, [
            'symbol' => 'BTCUSDT',
            'bot_opened' => now(),
            'position_sync_state' => Bot::POSITION_SYNC_READY,
        ]);

        $position = BotPosition::query()->create([
            'bot_id' => $bot->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 50000,
            'price_exit' => null,
            'contracts' => 0.1,
            'pnl' => 25,
            'opening_data' => ['status' => 'open'],
            'closing_data' => null,
            'is_manual_close' => false,
            'close_source' => null,
        ]);

        $flatResponse = [
            'ok' => true,
            'data' => [
                'positionAmt' => 0,
                'markPrice' => '51000',
            ],
        ];

        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->shouldReceive('position')
            ->twice()
            ->with($account, 'BTCUSDT')
            ->andReturn($flatResponse);

        $adapter->shouldNotReceive('placeMarketOrder');

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldReceive('forAccount')
            ->atLeast()
            ->once()
            ->andReturn($adapter);

        $service = new BotOrderExecutionService(
            $manager,
            app(BotSettingsService::class)
        );

        $result = $service->reconcileAuthoritativeOpenPosition($bot);

        $position->refresh();
        $bot->refresh();

        $this->assertSame('reconciled_closed', $result['status']);
        $this->assertSame((int) $position->id, $result['position_id']);
        $this->assertSame(
            BotPosition::CLOSE_SOURCE_EXCHANGE_AUTO_CLOSED,
            $position->close_source
        );
        $this->assertNull($position->price_exit);
        $this->assertSame('0.00000000', $position->pnl);
        $this->assertNull($bot->bot_opened);
        $this->assertFalse($bot->activePosition()->exists());
    }

    public function test_open_flow_fails_fast_when_exchange_position_lookup_fails(): void
'@

    $count = ([regex]::Matches(
        $c,
        [regex]::Escape($anchor.Replace("`r`n", "`n"))
    )).Count

    if ($count -ne 1) {
        Fail "Order regression insertion anchor mismatch. Found=$count"
    }

    $c = $c.Replace(
        $anchor.Replace("`r`n", "`n"),
        $regression.Replace("`r`n", "`n")
    )

    $Candidate[$OrderTestPath] = $c

    # ============================================================
    # Static contracts.
    # ============================================================

    if ($Candidate[$CleanupPath] -match "cancelOpenOrders'\)\)") {
        # The source-inspection test may contain the literal being searched
        # for; this check intentionally does not reject that test fixture.
    }

    if ($Candidate[$EvaluationPath] -match 'assertTrue\(\$service->placedOrders\)') {
        Fail "Obsolete evaluator native-placement assertion remains."
    }

    if ($Candidate[$ServiceTestPath] -match 'syncProtectionOrders.+->once\(') {
        Fail "Obsolete native synchronization expectation remains."
    }

    if ($Candidate[$OrderTestPath] -notmatch 'test_authoritative_reconciliation_closes_stale_local_position_without_submitting_close_order') {
        Fail "Authoritative stale-local regression test missing."
    }

    Write-Host "STATIC_CONTRACTS=PASS"

    # ============================================================
    # Candidate syntax before source mutation.
    # ============================================================

    foreach ($path in $TestFiles) {
        $temp = "$path.sltp-test-contract-v1.candidate.php"
        $Temps[$path] = $temp

        [IO.File]::WriteAllText(
            $temp,
            $Candidate[$path],
            (New-Object Text.UTF8Encoding($false))
        )

        & php -l $temp

        if ($LASTEXITCODE -ne 0) {
            Fail "Candidate PHP syntax failed: $path"
        }
    }

    Write-Host "CANDIDATE_PHP_SYNTAX=PASS"

    # ============================================================
    # Commit test changes.
    # ============================================================

    New-Item -ItemType Directory -Path $BackupDir -Force | Out-Null

    foreach ($path in $TestFiles) {
        Copy-Item `
            -LiteralPath $path `
            -Destination (Join-Path $BackupDir ([IO.Path]::GetFileName($path))) `
            -Force
    }

    foreach ($path in $TestFiles) {
        Move-Item `
            -LiteralPath $Temps[$path] `
            -Destination $path `
            -Force
    }

    foreach ($path in $TestFiles) {
        & php -l $path

        if ($LASTEXITCODE -ne 0) {
            Fail "Post-write PHP syntax failed: $path"
        }
    }

    Write-Host ""
    Write-Host "PATCH_APPLIED=YES"
    Write-Host "BACKUP=$BackupDir"
    Write-Host "APPLICATION_SOURCE_MUTATION=NO"
    Write-Host "TEST_SOURCE_MUTATION=YES"
    Write-Host "DATABASE_MUTATION=NO"
    Write-Host "EXCHANGE_CALLS=NO"
    Write-Host "OLD_NATIVE_PROTECTION_EXPECTATIONS=REMOVED"
    Write-Host "STALE_LOCAL_POSITION_REGRESSION=ADDED"
    Write-Host ""

    foreach ($path in $TestFiles) {
        Write-Host "$path"
        Write-Host "POST_SHA256=$(Hash $path)"
        Write-Host ""
    }
}
catch {
    foreach ($path in $Temps.Keys) {
        $temp = $Temps[$path]

        if ($temp -and (Test-Path -LiteralPath $temp)) {
            Remove-Item -LiteralPath $temp -Force -ErrorAction SilentlyContinue
        }
    }

    if (Test-Path -LiteralPath $BackupDir) {
        foreach ($path in $TestFiles) {
            $backup = Join-Path $BackupDir ([IO.Path]::GetFileName($path))

            if (Test-Path -LiteralPath $backup) {
                Copy-Item -LiteralPath $backup -Destination $path -Force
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