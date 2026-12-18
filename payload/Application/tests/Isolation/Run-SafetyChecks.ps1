param([switch] $VerifyMariaDb, [switch] $VerifyQueue, [switch] $VerifyExternal, [switch] $VerifyNetwork, [switch] $VerifyStorage)

$ErrorActionPreference = 'Stop'
. "$PSScriptRoot\ResultReceipt.ps1"
if ($args.Count -ne 0 -or @(@($VerifyMariaDb, $VerifyQueue, $VerifyExternal, $VerifyNetwork, $VerifyStorage) | Where-Object { $_ }).Count -gt 1) {
    throw 'Only the fixed synthetic isolation checks are authorized. Select at most one verification switch.'
}
$application = (Resolve-Path -LiteralPath (Join-Path $PSScriptRoot '..\..')).Path
$runtime = 'C:\ProgramData\envkit\services\php\8.3.37'
$sandboxExe = Join-Path $env:windir 'System32\WindowsSandbox.exe'
if (!(Test-Path -LiteralPath $sandboxExe) -or (Get-Process -Name WindowsSandbox,WindowsSandboxClient,WindowsSandboxRemoteSession,WindowsSandboxServer -ErrorAction SilentlyContinue)) {
    throw 'Close existing Windows Sandbox sessions before running the safety checks. Windows Sandbox must be installed.'
}

$runId = [Guid]::NewGuid().ToString('N')
$scratch = Join-Path ([IO.Path]::GetTempPath()) "pslab-safety-$runId"
$inputFolder = Join-Path $scratch 'input'
$outputFolder = Join-Path $scratch 'evidence'
$stage = Join-Path $inputFolder 'fixture'
$null = New-Item -ItemType Directory -Path $outputFolder, "$stage\php\ext", "$stage\Application\tests\Isolation", "$stage\Application\tests\Browser"
foreach ($relative in @('artisan', 'phpunit.xml', 'tests/CreatesApplication.php', 'tests/Isolation/preflight.php', 'tests/Isolation/phpunit-bootstrap.php', 'tests/Browser/TradingFixture.php')) {
    Copy-Item -LiteralPath (Join-Path $application $relative) -Destination (Join-Path "$stage\Application" $relative)
}
Copy-Item -LiteralPath "$runtime\php.exe", "$runtime\php8.dll", "$runtime\libsqlite3.dll" -Destination "$stage\php"
Copy-Item -LiteralPath "$runtime\ext\php_pdo_sqlite.dll" -Destination "$stage\php\ext"
foreach ($library in @('vcruntime140.dll', 'vcruntime140_1.dll', 'msvcp140.dll')) {
    $systemLibrary = Join-Path "$env:windir\System32" $library
    if (Test-Path -LiteralPath $systemLibrary) {
        Copy-Item -LiteralPath $systemLibrary -Destination "$stage\php"
    }
}

$packages = (Get-Content -Raw -LiteralPath "$application\vendor\composer\installed.json" | ConvertFrom-Json).packages
$versions = [ordered]@{}
foreach ($expected in @{ 'laravel/framework' = '11.57.2'; 'phpunit/phpunit' = '10.5.64' }.GetEnumerator()) {
    $package = $packages | Where-Object name -eq $expected.Key
    if ($package.version.TrimStart('v') -ne $expected.Value) {
        throw ('Unexpected installed package version for {0}.' -f $expected.Key)
    }
    $versions[$expected.Key] = $expected.Value
}
[ordered]@{
    run_id = $runId; php_sha256 = (Get-FileHash -LiteralPath "$runtime\php.exe").Hash; installed_versions = $versions
    verify_maria = [bool] $VerifyMariaDb; verify_queue = [bool] $VerifyQueue; verify_external = [bool] $VerifyExternal
    verify_network = [bool] $VerifyNetwork; verify_storage = [bool] $VerifyStorage
} |
    ConvertTo-Json | Set-Content -LiteralPath "$inputFolder\manifest.json" -Encoding UTF8
Copy-Item -LiteralPath "$PSScriptRoot\Verify-Sandbox.ps1" -Destination $inputFolder
Copy-Item -LiteralPath "$PSScriptRoot\ResultReceipt.ps1" -Destination $inputFolder
$python = (Get-Command python.exe -ErrorAction Stop).Source
$node = (Get-Command node.exe -ErrorAction Stop).Source
$payloadProfile = if ($VerifyMariaDb) { 'mariadb' } elseif ($VerifyQueue) { 'queue' } else { 'sqlite' }
if ($VerifyQueue) {
    $redisZip = Join-Path $scratch 'phpredis.zip'
    Invoke-WebRequest -UseBasicParsing -TimeoutSec 30 -Uri 'https://downloads.php.net/~windows/pecl/releases/redis/6.3.0/php_redis-6.3.0-8.3-nts-vs16-x64.zip' -OutFile $redisZip
    if ((Get-FileHash -LiteralPath $redisZip).Hash -cne '519FC1BDF54323D3AB08443C66F77E783D314C13B532E27CC8B390DEF7F81B60') {
        throw 'The guest-only PhpRedis release did not match its pinned archive hash.'
    }
    Add-Type -AssemblyName System.IO.Compression.FileSystem
    $archive = [IO.Compression.ZipFile]::OpenRead($redisZip)
    try { [IO.Compression.ZipFileExtensions]::ExtractToFile($archive.GetEntry('php_redis.dll'), (Join-Path $inputFolder 'php_redis.dll')) }
    finally { $archive.Dispose() }
}
& $python -I "$PSScriptRoot\stage-payload.py" (Split-Path $application -Parent) $runtime $node "$env:windir\System32" $inputFolder $payloadProfile
if ($LASTEXITCODE -ne 0) { throw 'Application payload preflight failed. Windows Sandbox was not opened.' }
Copy-Item -LiteralPath "$PSScriptRoot\Verify-Application.ps1" -Destination $inputFolder
Copy-Item -LiteralPath "$inputFolder\application-manifest.json" -Destination $outputFolder

$config = Join-Path $scratch 'SafetyChecks.wsb'
$inputXml = [Security.SecurityElement]::Escape($inputFolder)
$outputXml = [Security.SecurityElement]::Escape($outputFolder)
@"
<Configuration>
  <Networking>Disable</Networking>
  <ClipboardRedirection>Disable</ClipboardRedirection>
  <AudioInput>Disable</AudioInput>
  <VideoInput>Disable</VideoInput>
  <PrinterRedirection>Disable</PrinterRedirection>
  <VGpu>Disable</VGpu>
  <MappedFolders>
    <MappedFolder><HostFolder>$inputXml</HostFolder><SandboxFolder>C:\pslab-input</SandboxFolder><ReadOnly>true</ReadOnly></MappedFolder>
    <MappedFolder><HostFolder>$outputXml</HostFolder><SandboxFolder>C:\pslab-evidence</SandboxFolder><ReadOnly>false</ReadOnly></MappedFolder>
  </MappedFolders>
  <LogonCommand><Command>powershell.exe -NoProfile -NonInteractive -ExecutionPolicy Bypass -File C:\pslab-input\Verify-Sandbox.ps1</Command></LogonCommand>
</Configuration>
"@ | Set-Content -LiteralPath $config -Encoding UTF8

$resultFile = Join-Path $outputFolder 'result.json'
if (Get-Process -Name WindowsSandbox,WindowsSandboxClient,WindowsSandboxRemoteSession,WindowsSandboxServer -ErrorAction SilentlyContinue) {
    throw 'Another Windows Sandbox session opened while this payload was staging.'
}
Write-Output "Waiting for Windows Sandbox evidence at $resultFile"
$launchTime = Get-Date
$sandbox = Start-Process -FilePath $sandboxExe -ArgumentList ('"{0}"' -f $config) -WindowStyle Hidden -PassThru
try {
    $receiptProfile = if ($VerifyStorage) { 'storage' } elseif ($VerifyNetwork) { 'network' } elseif ($VerifyExternal) { 'external' } else { $payloadProfile }
    $result = Wait-ResultReceipt $outputFolder $runId $receiptProfile
    Write-Output "Validated $($result.checkpoint) receipt for $($result.database_profile), exit $($result.exit_code)."
    exit $result.exit_code
} finally {
    # Newer Sandbox builds detach the remote session from the initial launcher.
    Get-CimInstance Win32_Process -Filter "Name='WindowsSandboxRemoteSession.exe' AND ParentProcessId=$($sandbox.Id)" |
        Where-Object { $_.CreationDate -ge $launchTime } |
        ForEach-Object { Stop-Process -Id $_.ProcessId -ErrorAction SilentlyContinue }
    if (!$sandbox.HasExited) { Stop-Process -InputObject $sandbox -ErrorAction SilentlyContinue }
}
