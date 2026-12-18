$ErrorActionPreference = 'Stop'
. "$PSScriptRoot\ResultReceipt.ps1"

$root = Join-Path ([IO.Path]::GetTempPath()) ('pslab-handoff-' + [Guid]::NewGuid().ToString('N'))
$null = New-Item -ItemType Directory -Path $root
$run = [Guid]::NewGuid().ToString('N')
$receipt = @{
    schema_version = 1; run_id = $run; database_profile = 'mariadb'; checkpoint = 'CP3B.3'; php_version = '8.5.13'
    started_at = [DateTimeOffset]::UtcNow.ToString('o'); completed_at = [DateTimeOffset]::UtcNow.ToString('o')
    exit_code = 0; status = 'completed'; network = @{ loopback = $true }; runtime = @{ version = '8.5.13' }
    checks = @(@{ passed = $true }); application_checks = @(@{ passed = $true })
    cleanup_status = 'completed'; phpunit = @{ exit_code = 0; tests = 1; assertions = 2; failures = 0; errors = 0 }
}

function New-Case([string] $name) {
    return (New-Item -ItemType Directory -Path (Join-Path $root $name)).FullName
}

function Add-FixtureArtifacts($candidate, [string] $directory) {
    $test = $candidate.phpunit
    $candidate.artifacts = [ordered]@{}
    $bodies = @{
        'maria-junit.xml' = "<testsuites><testsuite tests='$($test.tests)' assertions='$($test.assertions)' failures='$($test.failures)' errors='$($test.errors)' /></testsuites>"
        'maria-events.txt' = "PHPUnit Finished (Shell Exit Code: $($test.exit_code))`n"
        'maria-phpunit.log' = 'Inert execution output'
        'database-stage.txt' = 'Inert completion marker'
    }
    foreach ($name in $bodies.Keys) {
        $path = Join-Path $directory $name
        [IO.File]::WriteAllText($path, $bodies[$name])
        $candidate.artifacts[$name] = (Get-FileHash -LiteralPath $path).Hash
    }
}

function Assert-Rejected([string] $name, [string] $directory, [string] $expected) {
    try { $null = Wait-ResultReceipt $directory $run 'mariadb' 0 } catch {
        if ($_.Exception.Message -notmatch $expected) { throw }
        Write-Output "PASS $name"
        return
    }
    throw "Unexpected acceptance: $name"
}

$success = New-Case 'success'
Add-FixtureArtifacts $receipt $success
Publish-ResultReceipt $receipt $success
if ((Wait-ResultReceipt $success $run 'mariadb' 0).exit_code -ne 0) { throw 'Success status was lost.' }
'PASS validated success and artifact hashes'

$failure = New-Case 'failure'
$failedReceipt = $receipt.Clone()
& "$env:windir\System32\WindowsPowerShell\v1.0\powershell.exe" -NoProfile -NonInteractive -Command 'exit 7'
$failedReceipt.exit_code = $LASTEXITCODE
$failedReceipt.status = 'failed'
$failedReceipt.phpunit = @{ exit_code = $failedReceipt.exit_code; tests = 1; assertions = 1; failures = 1; errors = 0 }
$failedReceipt.cleanup_status = 'failed'
$failedReceipt.cleanup_error = 'Synthetic cleanup fault'
Add-FixtureArtifacts $failedReceipt $failure
Publish-ResultReceipt $failedReceipt $failure
$failureResult = Wait-ResultReceipt $failure $run 'mariadb' 0
if ($failureResult.exit_code -ne 7 -or $failureResult.cleanup_status -ne 'failed' -or !$failureResult.cleanup_error) {
    throw 'The failed test or cleanup status was lost.'
}
'PASS preserved nonzero exit and separate cleanup failure'

Assert-Rejected 'missing receipt' (New-Case 'missing') 'before the timeout'
$broken = New-Case 'malformed'
[IO.File]::WriteAllText((Join-Path $broken 'result.json'), '{')
Assert-Rejected 'malformed final JSON' $broken 'JSON|Unexpected|Invalid'
$partial = New-Case 'partial'
[IO.File]::WriteAllText((Join-Path $partial 'result.tmp'), '{')
Assert-Rejected 'partial temporary file' $partial 'before the timeout'
$stale = New-Case 'stale'
$wrongRun = $receipt.Clone()
$wrongRun.run_id = [Guid]::NewGuid().ToString('N')
Publish-ResultReceipt $wrongRun $stale
Assert-Rejected 'stale run' $stale 'mismatched or incomplete'
$incomplete = New-Case 'incomplete'
Publish-ResultReceipt @{ run_id = $run; exit_code = 0 } $incomplete
Assert-Rejected 'incomplete receipt' $incomplete 'mismatched or incomplete'
$inconsistent = New-Case 'inconsistent'
$wrongStatus = $receipt.Clone()
$wrongStatus.exit_code = 2
Publish-ResultReceipt $wrongStatus $inconsistent
Assert-Rejected 'exit and status mismatch' $inconsistent 'mismatched or incomplete'
[IO.File]::WriteAllText((Join-Path $success 'maria-phpunit.log'), 'Different execution output')
Assert-Rejected 'different execution artifact' $success 'missing or mismatched artifact'

# The guest exports the same inert receipt after a delay, then its script immediately exits.
$inputFolder = New-Case 'input'
$outputFolder = New-Case 'guest'
$null = Add-FixtureArtifacts $receipt $inputFolder
Publish-ResultReceipt $receipt $inputFolder
Move-Item -LiteralPath (Join-Path $inputFolder 'result.json') -Destination (Join-Path $inputFolder 'fixture.json')
Copy-Item -LiteralPath "$PSScriptRoot\ResultReceipt.ps1" -Destination $inputFolder
@'
$ErrorActionPreference = 'Stop'
. C:\pslab-input\ResultReceipt.ps1
Start-Sleep -Seconds 2
$receipt = Get-Content -LiteralPath C:\pslab-input\fixture.json -Raw | ConvertFrom-Json
foreach ($name in $receipt.artifacts.PSObject.Properties.Name) {
    [IO.File]::Copy("C:\pslab-input\$name", "C:\pslab-evidence\$name")
}
Publish-ResultReceipt $receipt 'C:\pslab-evidence'
exit 0
'@ | Set-Content -LiteralPath "$inputFolder\Guest.ps1" -Encoding ASCII
$sandboxExe = "$env:windir\System32\WindowsSandbox.exe"
if (!(Test-Path -LiteralPath $sandboxExe) -or (Get-Process -Name WindowsSandbox,WindowsSandboxClient,WindowsSandboxRemoteSession,WindowsSandboxServer -ErrorAction SilentlyContinue)) {
    throw 'An available Windows Sandbox session is required for the mapped-folder probe.'
}
$inputXml = [Security.SecurityElement]::Escape($inputFolder)
$outputXml = [Security.SecurityElement]::Escape($outputFolder)
$config = Join-Path $root 'Handoff.wsb'
@"
<Configuration>
<Networking>Disable</Networking><ClipboardRedirection>Disable</ClipboardRedirection>
<MappedFolders>
<MappedFolder><HostFolder>$inputXml</HostFolder><SandboxFolder>C:\pslab-input</SandboxFolder><ReadOnly>true</ReadOnly></MappedFolder>
<MappedFolder><HostFolder>$outputXml</HostFolder><SandboxFolder>C:\pslab-evidence</SandboxFolder><ReadOnly>false</ReadOnly></MappedFolder>
</MappedFolders>
<LogonCommand><Command>powershell.exe -NoProfile -NonInteractive -ExecutionPolicy Bypass -File C:\pslab-input\Guest.ps1</Command></LogonCommand>
</Configuration>
"@ | Set-Content -LiteralPath $config -Encoding UTF8
$launchTime = Get-Date
$sandbox = Start-Process -FilePath $sandboxExe -ArgumentList ('"{0}"' -f $config) -WindowStyle Hidden -PassThru
try {
    $result = Wait-ResultReceipt $outputFolder $run 'mariadb' 180
    if ($result.exit_code -ne 0) { throw 'The mapped-folder fixture did not complete.' }
    "PASS delayed guest receipt and artifacts validated before shutdown at $outputFolder"
} finally {
    Get-CimInstance Win32_Process -Filter "Name='WindowsSandboxRemoteSession.exe' AND ParentProcessId=$($sandbox.Id)" |
        Where-Object { $_.CreationDate -ge $launchTime } | ForEach-Object { Stop-Process -Id $_.ProcessId -ErrorAction SilentlyContinue }
    if (!$sandbox.HasExited) { Stop-Process -InputObject $sandbox -ErrorAction SilentlyContinue }
}
