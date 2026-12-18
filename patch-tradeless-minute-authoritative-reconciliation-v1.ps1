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

function WriteUtf8([string]$Path, [string]$Content) {
    [IO.File]::WriteAllText(
        $Path,
        $Content,
        (New-Object Text.UTF8Encoding($false))
    )
}

$Root = [IO.Path]::GetFullPath($Root)

$QueuePath = Join-Path $Root "app\Console\Commands\QueueSymbolSlTpEvaluation.php"
$JobPath = Join-Path $Root "app\Jobs\ProcessSymbolBotsJob.php"
$DirectPath = Join-Path $Root "app\Console\Commands\EvaluateBotSlTp.php"
$TestPath = Join-Path $Root "tests\Unit\TradingBots\BotSlTpAuthoritativeReconciliationEligibilityTest.php"

$ExpectedQueueSha = "FDC84DDA64B9DC647EC787680F265902C8910901A909A5F10DF12E67A8291BD7"
$ExpectedJobSha = "AC7E757A04E5C5EF635C7753F1F44408D696377368E2B9526196B041DAB28E1E"
$ExpectedDirectSha = "9D976E81F06E0F14191A0B5EE0018C917F6E2BA1517B86177DCCCC72BA82DC89"

Write-Host "Tradeless Minute Authoritative Position Reconciliation v1"
Write-Host "Root: $Root"
Write-Host ""

foreach ($path in @($QueuePath, $JobPath, $DirectPath)) {
    if (-not (Test-Path -LiteralPath $path)) {
        Fail "Missing source file: $path"
    }
}

if (Test-Path -LiteralPath $TestPath) {
    Fail "Regression test already exists: $TestPath"
}

if ((Hash $QueuePath) -ne $ExpectedQueueSha) {
    Fail "Queue command SHA mismatch.`nExpected=$ExpectedQueueSha`nActual=$(Hash $QueuePath)"
}

if ((Hash $JobPath) -ne $ExpectedJobSha) {
    Fail "ProcessSymbolBotsJob SHA mismatch.`nExpected=$ExpectedJobSha`nActual=$(Hash $JobPath)"
}

if ((Hash $DirectPath) -ne $ExpectedDirectSha) {
    Fail "EvaluateBotSlTp SHA mismatch.`nExpected=$ExpectedDirectSha`nActual=$(Hash $DirectPath)"
}

Write-Host "PRE_FLIGHT_SHA=PASS"

$QueueOriginal = [IO.File]::ReadAllText($QueuePath).Replace("`r`n", "`n")
$JobOriginal = [IO.File]::ReadAllText($JobPath).Replace("`r`n", "`n")
$DirectOriginal = [IO.File]::ReadAllText($DirectPath).Replace("`r`n", "`n")

$QueueOld = @'
    protected $description = 'Group active SL/TP bots by exchange market identity and dispatch processing jobs';

    public function handle(BotMarketPriceService $priceService): int
    {
        $bots = Bot::with(['activePosition', 'exchangeApiKey.exchange'])
            ->where('status', true)
            ->where('is_child_bot', false)
            ->needsSlTpEvaluation()
            ->get()
            ->filter(fn (Bot $bot) => $bot->activePosition && $bot->exchangeApiKey);
'@

$QueueNew = @'
    protected $description = 'Group active parent bots with open positions for authoritative reconciliation and SL/TP evaluation';

    public function handle(BotMarketPriceService $priceService): int
    {
        $bots = Bot::with(['activePosition', 'exchangeApiKey.exchange'])
            ->where('status', true)
            ->where('is_child_bot', false)
            ->whereHas('activePosition')
            ->get()
            ->filter(fn (Bot $bot) => $bot->activePosition && $bot->exchangeApiKey);
'@

$JobOld = @'
        $bots = Bot::with(['activePosition', 'parentBot', 'exchangeApiKey.exchange'])
            ->whereIn('id', $this->botIds)
            ->where('status', true)
            ->where('is_child_bot', false)
            ->needsSlTpEvaluation()
            ->get();

        foreach ($bots as $bot) {
            if (!$bot->activePosition) {
                continue;
            }

            $positionState = $orderExecutionService
                ->reconcileAuthoritativeOpenPosition($bot);

            if (($positionState['status'] ?? null) !== 'open') {
                continue;
            }

            $currentPrice = $priceService->cachedPriceForBot($bot);

            if (!$currentPrice) {
                continue;
            }

            $triggered = $slTpService->evaluateSlTpWithPrice($bot, $currentPrice);
'@

$JobNew = @'
        $bots = Bot::with(['activePosition', 'parentBot', 'exchangeApiKey.exchange'])
            ->whereIn('id', $this->botIds)
            ->where('status', true)
            ->where('is_child_bot', false)
            ->whereHas('activePosition')
            ->get();

        foreach ($bots as $bot) {
            $position = $bot->activePosition;

            if (!$position) {
                continue;
            }

            // Exchange position state is authoritative and must be reconciled
            // every minute even when this bot currently has no SL/TP rules.
            $positionState = $orderExecutionService
                ->reconcileAuthoritativeOpenPosition($bot);

            if (($positionState['status'] ?? null) !== 'open') {
                continue;
            }

            if (!$slTpService->hasEffectiveConfiguration($bot, $position)) {
                continue;
            }

            $currentPrice = $priceService->cachedPriceForBot($bot);

            if (!$currentPrice) {
                continue;
            }

            $triggered = $slTpService->evaluateSlTpWithPrice($bot, $currentPrice);
'@

$DirectOld = @'
    protected $description = 'Evaluate and execute stop-loss and take-profit orders for active bots';

    public function handle(
        BotSlTpService $slTpService,
        BotOrderExecutionService $orderExecutionService
    ): int
    {
        $parentBots = Bot::with('activePosition')
            ->where('status', true)
            ->where('is_child_bot', false)
            ->needsSlTpEvaluation()
            ->get();

        $count = 0;

        foreach ($parentBots as $bot) {
            try {
                $positionState = $orderExecutionService
                    ->reconcileAuthoritativeOpenPosition($bot);

                if (($positionState['status'] ?? null) !== 'open') {
                    continue;
                }

                $result = $slTpService->evaluateSlTp($bot);
'@

$DirectNew = @'
    protected $description = 'Reconcile active bot positions and evaluate configured stop-loss and take-profit rules';

    public function handle(
        BotSlTpService $slTpService,
        BotOrderExecutionService $orderExecutionService
    ): int
    {
        $parentBots = Bot::with('activePosition')
            ->where('status', true)
            ->where('is_child_bot', false)
            ->whereHas('activePosition')
            ->get();

        $count = 0;

        foreach ($parentBots as $bot) {
            try {
                $position = $bot->activePosition;

                if (!$position) {
                    continue;
                }

                $positionState = $orderExecutionService
                    ->reconcileAuthoritativeOpenPosition($bot);

                if (($positionState['status'] ?? null) !== 'open') {
                    continue;
                }

                if (!$slTpService->hasEffectiveConfiguration($bot, $position)) {
                    continue;
                }

                $result = $slTpService->evaluateSlTp($bot);
'@

foreach ($pair in @(
    @($QueueOriginal, $QueueOld, "queue command"),
    @($JobOriginal, $JobOld, "market processing job"),
    @($DirectOriginal, $DirectOld, "direct evaluator")
)) {
    $count = ([regex]::Matches(
        $pair[0],
        [regex]::Escape($pair[1].Replace("`r`n", "`n"))
    )).Count

    if ($count -ne 1) {
        Fail "Expected exactly one $($pair[2]) patch anchor. Found=$count"
    }
}

$QueueCandidate = $QueueOriginal.Replace(
    $QueueOld.Replace("`r`n", "`n"),
    $QueueNew.Replace("`r`n", "`n")
)

$JobCandidate = $JobOriginal.Replace(
    $JobOld.Replace("`r`n", "`n"),
    $JobNew.Replace("`r`n", "`n")
)

$DirectCandidate = $DirectOriginal.Replace(
    $DirectOld.Replace("`r`n", "`n"),
    $DirectNew.Replace("`r`n", "`n")
)

$TestCandidate = @'
<?php

namespace Tests\Unit\TradingBots;

use App\Jobs\ProcessSymbolBotsJob;
use App\Models\Bot;
use App\Models\BotPosition;
use App\Services\TradingBots\BotMarketPriceService;
use App\Services\TradingBots\BotOrderExecutionService;
use App\Services\TradingBots\BotSlTpService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Bus;
use Mockery;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

class BotSlTpAuthoritativeReconciliationEligibilityTest extends TestCase
{
    use UsesMinimalTradingBotSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bootMinimalTradingBotSchema();
    }

    public function test_queue_includes_open_parent_bot_even_when_sl_tp_is_disabled(): void
    {
        [$bot] = $this->openParentBotWithoutSlTp();

        Bus::fake();

        $priceService = Mockery::mock(BotMarketPriceService::class);
        $priceService->shouldReceive('identityKey')
            ->once()
            ->with(Mockery::on(
                fn (Bot $candidate): bool => (int) $candidate->id === (int) $bot->id
            ))
            ->andReturn('binance_futures|BTCUSDT');

        $priceService->shouldReceive('identityForBot')
            ->once()
            ->with(Mockery::on(
                fn (Bot $candidate): bool => (int) $candidate->id === (int) $bot->id
            ))
            ->andReturn([
                'exchange' => 'binance_futures',
                'symbol' => 'BTCUSDT',
            ]);

        $this->app->instance(BotMarketPriceService::class, $priceService);

        $exitCode = Artisan::call('bots:queue-sl-tp');

        $this->assertSame(0, $exitCode);
        $this->assertStringContainsString(
            'Dispatched 1 market jobs for 1 eligible bots.',
            Artisan::output()
        );

        Bus::assertDispatched(
            ProcessSymbolBotsJob::class,
            function (ProcessSymbolBotsJob $job) use ($bot): bool {
                return $job->exchange === 'binance_futures'
                    && $job->symbol === 'BTCUSDT'
                    && $job->botIds === [(int) $bot->id];
            }
        );
    }

    public function test_market_job_reconciles_disabled_sl_tp_bot_before_skipping_evaluation(): void
    {
        [$bot, $position] = $this->openParentBotWithoutSlTp();

        $orderExecution = Mockery::mock(BotOrderExecutionService::class);
        $orderExecution->shouldReceive('reconcileAuthoritativeOpenPosition')
            ->once()
            ->with(Mockery::on(
                fn (Bot $candidate): bool => (int) $candidate->id === (int) $bot->id
            ))
            ->andReturn(['status' => 'open']);

        $slTp = Mockery::mock(BotSlTpService::class);
        $slTp->shouldReceive('hasEffectiveConfiguration')
            ->once()
            ->with(
                Mockery::on(
                    fn (Bot $candidate): bool => (int) $candidate->id === (int) $bot->id
                ),
                Mockery::on(
                    fn (BotPosition $candidate): bool => (int) $candidate->id === (int) $position->id
                )
            )
            ->andReturn(false);

        $slTp->shouldNotReceive('evaluateSlTpWithPrice');

        $priceService = Mockery::mock(BotMarketPriceService::class);
        $priceService->shouldNotReceive('cachedPriceForBot');

        $job = new ProcessSymbolBotsJob(
            'binance_futures',
            'BTCUSDT',
            [(int) $bot->id]
        );

        $job->handle(
            $slTp,
            $priceService,
            $orderExecution
        );

        $this->assertTrue(true);
    }

    public function test_direct_evaluator_reconciles_disabled_sl_tp_bot_before_skipping_evaluation(): void
    {
        [$bot, $position] = $this->openParentBotWithoutSlTp();

        $orderExecution = Mockery::mock(BotOrderExecutionService::class);
        $orderExecution->shouldReceive('reconcileAuthoritativeOpenPosition')
            ->once()
            ->with(Mockery::on(
                fn (Bot $candidate): bool => (int) $candidate->id === (int) $bot->id
            ))
            ->andReturn(['status' => 'open']);

        $slTp = Mockery::mock(BotSlTpService::class);
        $slTp->shouldReceive('hasEffectiveConfiguration')
            ->once()
            ->with(
                Mockery::on(
                    fn (Bot $candidate): bool => (int) $candidate->id === (int) $bot->id
                ),
                Mockery::on(
                    fn (BotPosition $candidate): bool => (int) $candidate->id === (int) $position->id
                )
            )
            ->andReturn(false);

        $slTp->shouldNotReceive('evaluateSlTp');

        $this->app->instance(
            BotOrderExecutionService::class,
            $orderExecution
        );

        $this->app->instance(
            BotSlTpService::class,
            $slTp
        );

        $exitCode = Artisan::call('bots:evaluate-sl-tp');

        $this->assertSame(0, $exitCode);
        $this->assertStringContainsString(
            'Evaluated SL/TP for 1 parent bots. Triggered: 0.',
            Artisan::output()
        );
    }

    private function openParentBotWithoutSlTp(): array
    {
        $exchange = $this->createExchange([
            'name' => 'Binance Futures',
            'description' => 'Binance USD-M Futures',
        ]);

        $this->createSymbol($exchange, 'BTCUSDT');

        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);

        $bot = $this->createBot($user, $account, [
            'status' => true,
            'is_child_bot' => false,
            'symbol' => 'BTCUSDT',
            'bot_opened' => now(),
            'sl_tp_active' => false,
            'stop_loss_type' => null,
            'stop_loss_value' => null,
            'take_profit_type' => null,
            'take_profit_value' => null,
        ]);

        $position = BotPosition::query()->create([
            'bot_id' => $bot->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 50000,
            'price_exit' => null,
            'contracts' => 0.02,
            'pnl' => 0,
            'opening_data' => ['status' => 'open'],
            'closing_data' => null,
            'is_manual_close' => false,
            'close_source' => null,
        ]);

        return [$bot, $position];
    }
}
'@

if ($QueueCandidate -match "needsSlTpEvaluation") {
    Fail "Queue command still gates reconciliation through needsSlTpEvaluation."
}

if ($JobCandidate -match "needsSlTpEvaluation") {
    Fail "ProcessSymbolBotsJob still gates reconciliation through needsSlTpEvaluation."
}

if ($DirectCandidate -match "needsSlTpEvaluation") {
    Fail "Direct evaluator still gates reconciliation through needsSlTpEvaluation."
}

if ($JobCandidate -notmatch "hasEffectiveConfiguration") {
    Fail "Job candidate is missing post-reconciliation SL/TP eligibility check."
}

if ($DirectCandidate -notmatch "hasEffectiveConfiguration") {
    Fail "Direct evaluator candidate is missing post-reconciliation SL/TP eligibility check."
}

Write-Host "STATIC_CONTRACTS=PASS"

$Stamp = Get-Date -Format "yyyyMMdd-HHmmss"
$BackupDir = Join-Path $Root ".minute-authoritative-reconciliation-v1-backup-$Stamp"

$QueueTemp = "$QueuePath.minute-reconcile-v1.candidate.php"
$JobTemp = "$JobPath.minute-reconcile-v1.candidate.php"
$DirectTemp = "$DirectPath.minute-reconcile-v1.candidate.php"
$TestTemp = "$TestPath.minute-reconcile-v1.candidate.php"

try {
    WriteUtf8 $QueueTemp $QueueCandidate
    WriteUtf8 $JobTemp $JobCandidate
    WriteUtf8 $DirectTemp $DirectCandidate
    WriteUtf8 $TestTemp $TestCandidate

    foreach ($path in @(
        $QueueTemp,
        $JobTemp,
        $DirectTemp,
        $TestTemp
    )) {
        & php -l $path

        if ($LASTEXITCODE -ne 0) {
            Fail "Candidate PHP syntax failed: $path"
        }
    }

    Write-Host "CANDIDATE_PHP_SYNTAX=PASS"

    New-Item -ItemType Directory -Path $BackupDir -Force | Out-Null

    Copy-Item $QueuePath (Join-Path $BackupDir "QueueSymbolSlTpEvaluation.php") -Force
    Copy-Item $JobPath (Join-Path $BackupDir "ProcessSymbolBotsJob.php") -Force
    Copy-Item $DirectPath (Join-Path $BackupDir "EvaluateBotSlTp.php") -Force

    Move-Item $QueueTemp $QueuePath -Force
    Move-Item $JobTemp $JobPath -Force
    Move-Item $DirectTemp $DirectPath -Force
    Move-Item $TestTemp $TestPath -Force

    foreach ($path in @(
        $QueuePath,
        $JobPath,
        $DirectPath,
        $TestPath
    )) {
        & php -l $path

        if ($LASTEXITCODE -ne 0) {
            Fail "Post-write PHP syntax failed: $path"
        }
    }

    Write-Host ""
    Write-Host "PATCH_APPLIED=YES"
    Write-Host "BACKUP=$BackupDir"
    Write-Host "DATABASE_MUTATION=NO"
    Write-Host "EXCHANGE_CALLS_DURING_PATCH=NO"
    Write-Host "MINUTE_RECONCILIATION_REQUIRES_SLTP=NO"
    Write-Host "RECONCILIATION_BEFORE_SLTP_ELIGIBILITY=YES"
    Write-Host "QUEUE_ALL_ACTIVE_PARENT_POSITIONS=YES"
    Write-Host "REGRESSION_TESTS_ADDED=3"
    Write-Host "QUEUE_SHA256=$(Hash $QueuePath)"
    Write-Host "JOB_SHA256=$(Hash $JobPath)"
    Write-Host "DIRECT_SHA256=$(Hash $DirectPath)"
    Write-Host "TEST_SHA256=$(Hash $TestPath)"
}
catch {
    foreach ($path in @(
        $QueueTemp,
        $JobTemp,
        $DirectTemp,
        $TestTemp
    )) {
        if (Test-Path -LiteralPath $path) {
            Remove-Item $path -Force -ErrorAction SilentlyContinue
        }
    }

    if (Test-Path -LiteralPath $BackupDir) {
        $backupQueue = Join-Path $BackupDir "QueueSymbolSlTpEvaluation.php"
        $backupJob = Join-Path $BackupDir "ProcessSymbolBotsJob.php"
        $backupDirect = Join-Path $BackupDir "EvaluateBotSlTp.php"

        if (Test-Path $backupQueue) {
            Copy-Item $backupQueue $QueuePath -Force
        }

        if (Test-Path $backupJob) {
            Copy-Item $backupJob $JobPath -Force
        }

        if (Test-Path $backupDirect) {
            Copy-Item $backupDirect $DirectPath -Force
        }

        if (Test-Path $TestPath) {
            Remove-Item $TestPath -Force -ErrorAction SilentlyContinue
        }

        Write-Host "ROLLBACK=COMPLETED"
    } else {
        Write-Host "SOURCE_MUTATION=NONE"
    }

    Write-Host "PATCH_APPLIED=NO"
    Write-Host "ERROR=$($_.Exception.Message)"
    exit 1
}