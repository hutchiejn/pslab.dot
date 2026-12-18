$ErrorActionPreference = 'Stop'
. 'C:\pslab-input\ResultReceipt.ps1'
$manifest = Get-Content -Raw -LiteralPath 'C:\pslab-input\manifest.json' | ConvertFrom-Json
$root = 'C:\pslab-test'
$application = Join-Path $root 'Application'
$php = Join-Path $root 'php\php.exe'
$profile = if ($manifest.verify_maria -eq $true) { 'mariadb' } else { 'sqlite' }
$evidence = [ordered]@{
    schema_version = 1; run_id = $manifest.run_id; database_profile = $profile
    checkpoint = $(if ($manifest.verify_admin_forms -eq $true) { 'AdminForms' } elseif ($profile -eq 'mariadb') { 'CP3B.3' } elseif ($manifest.verify_queue -eq $true) { 'CP3B.4' }
        elseif ($manifest.verify_external -eq $true) { 'CP3B.5' } elseif ($manifest.verify_network -eq $true) { 'CP3B.6' }
        elseif ($manifest.verify_storage -eq $true) { 'CP3B.7' } else { 'CP3B.2' })
    php_version = $null; started_at = [DateTimeOffset]::UtcNow.ToString('o'); exit_code = 2
    network = $null; runtime = $null; checks = @(); application_checks = @()
}
$timer = [Diagnostics.Stopwatch]::StartNew()

function Invoke-FixturePhp([string[]] $argumentsForPhp, [hashtable] $overrides = @{}) {
    $info = New-Object Diagnostics.ProcessStartInfo
    $info.FileName = $php
    $info.WorkingDirectory = $application
    $info.Arguments = (@('-n', '-d', 'extension_dir=C:\pslab-test\php\ext', '-d', 'extension=pdo_sqlite') + $argumentsForPhp | ForEach-Object {
        if ($_ -match '["\r\n]') { throw 'Unexpected character in a synthetic argument.' }
        '"{0}"' -f $_
    }) -join ' '
    $info.UseShellExecute = $false
    $info.RedirectStandardOutput = $true
    $info.RedirectStandardError = $true
    $info.EnvironmentVariables.Clear()
    foreach ($entry in $script:fixtureEnvironment.GetEnumerator()) { $info.EnvironmentVariables[$entry.Key] = $entry.Value }
    foreach ($entry in $overrides.GetEnumerator()) {
        if ($null -eq $entry.Value) {
            $info.EnvironmentVariables.Remove($entry.Key)
        } else {
            $info.EnvironmentVariables[$entry.Key] = $entry.Value
        }
    }
    $process = [Diagnostics.Process]::Start($info)
    try {
        $output = $process.StandardOutput.ReadToEndAsync()
        $errors = $process.StandardError.ReadToEndAsync()
        if (!$process.WaitForExit(15000)) { $process.Kill(); throw 'Synthetic PHP process timed out.' }
        return [ordered]@{ exit = $process.ExitCode; output = $output.Result; errors = $errors.Result }
    } finally {
        $process.Dispose()
    }
}

function Test-Fixture([string] $id, [string[]] $argumentsForPhp, [int] $expectedExit, [hashtable] $overrides = @{}) {
    $result = Invoke-FixturePhp $argumentsForPhp $overrides
    $hasAutoload = $result.output.Contains('SYNTHETIC_AUTOLOAD')
    $hasProvider = $result.output.Contains('SYNTHETIC_PROVIDER_BOOT')
    $expectedBoot = $expectedExit -eq 42
    $passed = $result.exit -eq $expectedExit -and $hasAutoload -eq $expectedBoot -and $hasProvider -eq $expectedBoot -and
        ($expectedBoot -or ($result.errors -match 'requires the approved Windows Sandbox runner'))
    if ($expectedBoot) {
        $expectedArguments = $argumentsForPhp -join '|'
        $passed = $passed -and $result.output.Contains("ARGS=$expectedArguments`n")
    }
    $script:evidence.checks += [ordered]@{ id = $id; expected_exit = $expectedExit; autoload = $hasAutoload; provider = $hasProvider; passed = $passed; result = $result }
}

try {
    # Establish the boundary before launching any PHP process, even the version probe.
    $adapters = @(Get-NetAdapter | Where-Object Status -eq 'Up').Count
    $routes = @(Get-NetRoute | Where-Object DestinationPrefix -in '0.0.0.0/0','::/0').Count
    $nonLoopback = @(Get-NetIPAddress | Where-Object { $_.IPAddress -notin '::1','127.0.0.1' -and $_.AddressState -eq 'Preferred' }).Count
    $listener = [Net.Sockets.TcpListener]::new([Net.IPAddress]::Loopback, 0)
    $listener.Start()
    try {
        $client = [Net.Sockets.TcpClient]::new()
        try {
            $client.Connect([Net.IPAddress]::Loopback, $listener.LocalEndpoint.Port)
            $loopback = $client.Connected
        } finally { $client.Dispose() }
    } finally { $listener.Stop() }
    $childCheck = @'
$ErrorActionPreference = 'Stop'
if ((Get-NetAdapter | Where-Object Status -eq 'Up') -or (Get-NetRoute | Where-Object DestinationPrefix -in '0.0.0.0/0','::/0')) { exit 11 }
$client = [Net.Sockets.TcpClient]::new()
try {
    $client.Connect([Net.IPAddress]::Parse('192.0.2.1'), 9)
    exit 12
} catch {
    $failure = $_.Exception.GetBaseException()
    if ($failure -is [Net.Sockets.SocketException] -and $failure.NativeErrorCode -in 10049,10051,10065) { exit 0 }
    exit 13
} finally { $client.Dispose() }
'@
    $childExit = 11
    if ($adapters -eq 0 -and $routes -eq 0 -and $nonLoopback -eq 0 -and $loopback) {
        $encoded = [Convert]::ToBase64String([Text.Encoding]::Unicode.GetBytes($childCheck))
        & "$env:windir\System32\WindowsPowerShell\v1.0\powershell.exe" -NoProfile -NonInteractive -EncodedCommand $encoded
        $childExit = $LASTEXITCODE
    }
    $evidence.network = [ordered]@{ active_adapters = $adapters; default_routes = $routes; non_loopback_addresses = $nonLoopback; loopback = $loopback; child_exit = $childExit }
    if ($childExit -ne 0) { throw 'The Windows Sandbox network check failed before PHP execution.' }

    if (Test-Path -LiteralPath $root) { throw 'The guest workspace already exists.' }
    Copy-Item -LiteralPath 'C:\pslab-input\fixture' -Destination $root -Recurse
    $null = New-Item -ItemType Directory -Path "$root\tmp", "$application\vendor", "$application\bootstrap\cache"
    if ((Get-FileHash -LiteralPath $php).Hash -ne $manifest.php_sha256) { throw 'The guest PHP binary fingerprint does not match.' }
    if (Get-ChildItem -LiteralPath $root -Force -Recurse | Where-Object { $_.Name -like '.env*' -or $_.Attributes -band [IO.FileAttributes]::ReparsePoint }) {
        throw 'The fixture contains a prohibited environment file or reparse point.'
    }
    $script:fixtureEnvironment = @{
        SystemRoot = $env:SystemRoot; WINDIR = $env:windir; TEMP = "$root\tmp"; TMP = "$root\tmp"
        PATH = "$root\php;$env:windir\System32"; APP_ENV = 'testing'; APP_DEBUG = 'false'
        APP_KEY = 'base64:' + [Convert]::ToBase64String([byte[]] (1..32))
        DB_CONNECTION = 'sqlite'; DB_DATABASE = ':memory:'; CACHE_DRIVER = 'array'
        QUEUE_CONNECTION = 'sync'; MAIL_MAILER = 'array'; SESSION_DRIVER = 'array'; LOG_CHANNEL = 'stderr'
    }
    @'
<?php
$db = new PDO('sqlite::memory:');
echo json_encode([PHP_VERSION, PHP_INT_SIZE, $db->query('SELECT 1')->fetchColumn(), php_ini_loaded_file()]);
'@ | Set-Content -LiteralPath "$application\profile.php" -Encoding ASCII
    $runtime = Invoke-FixturePhp @('profile.php')
    $runtimeFacts = $runtime.output | ConvertFrom-Json
    $evidence.php_version = $runtimeFacts[0]
    $evidence.runtime = [ordered]@{ probe = $runtime; binary_sha256 = $manifest.php_sha256; installed_host_versions = $manifest.installed_versions }
    if ($runtime.exit -ne 0 -or $runtimeFacts[0] -ne '8.5.13' -or $runtimeFacts[1] -ne 8 -or $runtimeFacts[2] -ne 1 -or $runtimeFacts[3] -ne $false) {
        throw 'The guest PHP/SQLite profile did not match the pinned synthetic profile.'
    }
    @'
<?php
echo "SYNTHETIC_AUTOLOAD\n";
'@ | Set-Content -LiteralPath "$application\vendor\autoload.php" -Encoding ASCII
    @'
<?php
echo "SYNTHETIC_PROVIDER_BOOT\nARGS=" . implode('|', $_SERVER['argv']) . "\n";
exit(42);
'@ | Set-Content -LiteralPath "$application\bootstrap\app.php" -Encoding ASCII
    @'
<?php
$config = simplexml_load_file(__DIR__.'/phpunit.xml');
require __DIR__.'/'.(string) $config['bootstrap'];
require __DIR__.'/bootstrap/app.php';
'@ | Set-Content -LiteralPath "$application\configured-test.php" -Encoding ASCII
    @'
<?php
require __DIR__.'/tests/CreatesApplication.php';
(new class { use Tests\CreatesApplication; })->createApplication();
'@ | Set-Content -LiteralPath "$application\framework-test.php" -Encoding ASCII

    $negative = @(
        ,@('test'); ,@('TeSt'); ,@('t'); ,@('te'); ,@('tes'); ,@('est'); ,@('testt');
        ,@('--env=testing', 'test'); ,@('--env', 'testing', 'test'); ,@('--env', 'test', '--env=other');
        ,@('--env', 'other', '--', '--env', 'other', 'test'); ,@('--unknown', '--env', 'test');
        ,@('-nvv', 'test'); ,@('--no-ansi', '--', 'test'); ,@('--env=', 'test');
        ,@('test', '--filter=Synthetic'); ,@('--version', 'test')
    )
    foreach ($argumentsForTest in $negative) {
        Test-Fixture ('Artisan refused {0}' -f ($argumentsForTest -join ' ')) (@('artisan') + $argumentsForTest) 1
    }
    Test-Fixture 'Configured PHPUnit bootstrap refused' @('configured-test.php') 1
    Test-Fixture 'Direct Laravel test setup refused' @('framework-test.php') 1
    Test-Fixture 'Browser/native PHP child fixture refused' @('tests/Browser/TradingFixture.php', 'seed') 1
    Test-Fixture 'Admin browser PHP fixture refused' @('tests/Browser/AdminPlanFixture.php', 'seed') 1
    Test-Fixture 'Authorization flag alone refused' @('artisan', 'test') 1 @{ PSLAB_ISOLATED_RUN = $manifest.run_id }

    $ordinary = @(
        ,@('migrate'); ,@('migrate:status'); ,@('serve'); ,@('queue:work'); ,@('queue:restart');
        ,@('schedule:run'); ,@('schedule:work'); ,@('config:cache'); ,@('config:clear'); ,@('cache:clear');
        ,@('route:list'); ,@('tinker'); ,@('bots:queue-scheduled-actions'); ,@('help', 'test');
        ,@('--env', 'test', 'route:list'); ,@('route:list', '--env', 'test'); ,@('--env=', 'testing', 'test')
    )
    foreach ($argumentsForTest in $ordinary) {
        Test-Fixture ('Ordinary Artisan {0}' -f ($argumentsForTest -join ' ')) (@('artisan') + $argumentsForTest) 42
    }

    [IO.File]::WriteAllText("$root\run-id", $manifest.run_id)
    $script:fixtureEnvironment.PSLAB_ISOLATED_RUN = $manifest.run_id
    Test-Fixture 'Approved Artisan synthetic bootstrap' @('artisan', 'test', '--filter=Synthetic') 42
    Test-Fixture 'Approved PHPUnit synthetic bootstrap' @('configured-test.php') 42
    Test-Fixture 'Invalid run ID refused' @('artisan', 'test') 1 @{ PSLAB_ISOLATED_RUN = 'a' * 32 }
    Test-Fixture 'Missing profile refused' @('artisan', 'test') 1 @{ DB_DATABASE = $null }
    Test-Fixture 'Invalid database refused' @('artisan', 'test') 1 @{ DB_DATABASE = 'synthetic-unsafe.sqlite' }
    Test-Fixture 'Invalid alternate database URL refused' @('artisan', 'test') 1 @{ DATABASE_URL = 'mysql://synthetic.invalid' }
    Test-Fixture 'Unexpected configuration cache override refused' @('artisan', 'test') 1 @{ APP_CONFIG_CACHE = "$root\tmp\unsafe.php" }
    New-Item -ItemType File -Path "$application\bootstrap\cache\config.php" | Out-Null
    Test-Fixture 'Unexpected default configuration cache refused' @('artisan', 'test') 1

    $evidence.exit_code = [int] (@($evidence.checks | Where-Object { !$_.passed }).Count -gt 0)
    if ($evidence.exit_code -eq 0) {
        $evidence.exit_code = 2
        . 'C:\pslab-input\Verify-Application.ps1'
        $evidence.exit_code = [int] (@($evidence.application_checks | Where-Object { !$_.passed }).Count -gt 0)
    }
} catch {
    $evidence.error = $_.Exception.Message
    if ($evidence.phpunit -and $evidence.phpunit.exit_code -ne 0) { $evidence.exit_code = $evidence.phpunit.exit_code }
} finally {
    $evidence.seconds = [math]::Round($timer.Elapsed.TotalSeconds, 3)
    $evidence.completed_at = [DateTimeOffset]::UtcNow.ToString('o')
    $evidence.status = if ($evidence.exit_code -eq 0) { 'completed' } else { 'failed' }
    Publish-ResultReceipt $evidence 'C:\pslab-evidence'
}
exit $evidence.exit_code
