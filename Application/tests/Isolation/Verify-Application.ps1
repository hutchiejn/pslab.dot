# Runs after the guest boundary and the sentinel tests pass. No caller-provided commands are accepted.
function Add-ApplicationCheck([string] $id, [bool] $passed, $details) {
    $script:evidence.application_checks += [ordered]@{ id = $id; passed = $passed; details = $details }
    if (!$passed) { throw "Application boundary check failed: $id" }
}

function Invoke-ApplicationProbe([string] $executable, [string] $commandLine, [hashtable] $overrides = @{}, [int] $timeoutMs = 45000) {
    $info = New-Object Diagnostics.ProcessStartInfo
    $info.FileName = $executable
    $info.WorkingDirectory = $application
    $info.Arguments = $commandLine
    $info.UseShellExecute = $false
    $info.RedirectStandardOutput = $true
    $info.RedirectStandardError = $true
    $info.EnvironmentVariables.Clear()
    foreach ($variable in $script:fixtureEnvironment.GetEnumerator()) { $info.EnvironmentVariables[$variable.Key] = $variable.Value }
    foreach ($variable in $overrides.GetEnumerator()) { $info.EnvironmentVariables[$variable.Key] = $variable.Value }
    $process = [Diagnostics.Process]::Start($info)
    try {
        $output = $process.StandardOutput.ReadToEndAsync()
        $errors = $process.StandardError.ReadToEndAsync()
        if (!$process.WaitForExit($timeoutMs)) { $process.Kill(); throw 'Application probe process timed out.' }
        $probeExit = $process.ExitCode
        if (![Threading.Tasks.Task]::WaitAll([Threading.Tasks.Task[]] @($output, $errors), 5000)) {
            throw 'A child retained the application probe output stream after the process exited.'
        }
        return [ordered]@{ exit = $probeExit; output = $output.Result; errors = $errors.Result }
    } finally { $process.Dispose() }
}

$payload = 'C:\pslab-input\application.zip'
$payloadManifest = Get-Content -Raw -LiteralPath 'C:\pslab-input\application-manifest.json' | ConvertFrom-Json
$payloadHash = (Get-FileHash -LiteralPath $payload).Hash
Add-ApplicationCheck 'Archive integrity' ($payloadHash -eq $payloadManifest.archive_sha256) $payloadHash
Move-Item -LiteralPath $root -Destination 'C:\pslab-fixture'
$null = New-Item -ItemType Directory -Path $root
& "$env:windir\System32\tar.exe" -xf $payload -C $root
if ($LASTEXITCODE -ne 0) { throw 'Application payload extraction failed.' }

$keyFiles = 'Application/artisan','Application/composer.json','Application/composer.lock','Application/phpunit.xml',
    'Application/vendor/composer/installed.json','Application/bootstrap/app.php','Application/config/database.php',
    'Application/tests/CreatesApplication.php','Application/tests/Isolation/preflight.php','Application/tests/Isolation/BoundaryProbeTest.php',
    'Application/tests/Isolation/http-probe.php','Application/tests/Isolation/browser-probe.mjs','php/php.exe','node/node.exe','browser/chrome-headless-shell.exe'
if ($manifest.verify_admin_forms -eq $true) {
    $keyFiles += 'Application/tests/Browser/AdminPlanFixture.php','Application/tests/Browser/AdminPlanVisibilityTest.mjs'
}
$hashMismatches = @($keyFiles | Where-Object {
    (Get-FileHash -LiteralPath (Join-Path $root $_)).Hash -ne $payloadManifest.files.$_
})
Add-ApplicationCheck 'Source, runtime and dependency file fingerprints' ($hashMismatches.Count -eq 0) @{ checked = $keyFiles; mismatches = $hashMismatches; payload_files = $payloadManifest.file_count }

$prohibited = @('Application/.env','Application/.env.testing','Application/bootstrap/cache/config.php','Application/database/sql/data.sql',
    'Application/public/storage','Application/public/files','Application/storage/logs/laravel.log','Application/storage/app','Application/vendor/auth.json')
Add-ApplicationCheck 'Ordinary config and data paths absent' (@($prohibited | Where-Object { Test-Path -LiteralPath (Join-Path $root $_) }).Count -eq 0) $prohibited
$null = New-Item -ItemType Directory -Path "$root\tmp", "$application\bootstrap\cache",
    "$application\storage\framework\views", "$application\storage\framework\sessions", "$application\storage\framework\cache", "$application\storage\logs"
$inputWritable = $false
try {
    [IO.File]::WriteAllText('C:\pslab-input\guest-write-probe.tmp', 'synthetic')
    $inputWritable = $true
} catch [UnauthorizedAccessException] {
} catch [IO.IOException] {
    if (Test-Path -LiteralPath 'C:\pslab-input\guest-write-probe.tmp') { $inputWritable = $true }
}
Add-ApplicationCheck 'Staging share is read-only' (!$inputWritable) @{ input_writable = $inputWritable }
$env:HTTP_PROXY = 'http://192.0.2.1:8080'
$env:HTTPS_PROXY = $env:HTTP_PROXY
$env:ALL_PROXY = $env:HTTP_PROXY
[IO.File]::WriteAllText("$root\run-id", $manifest.run_id)
$ini = @('extension_dir="C:\pslab-test\php\ext"', 'display_errors=stderr', 'variables_order="EGPCS"') +
    @($payloadManifest.php_extensions | ForEach-Object { "extension=$_" })
$ini | Set-Content -LiteralPath "$root\php\test.ini" -Encoding ASCII
$phpFlags = '-c C:\pslab-test\php\test.ini'
$bootProbe = 'tests/Isolation/BoundaryProbeTest.php'
$harness = Invoke-ApplicationProbe $php "$phpFlags vendor/bin/phpunit --do-not-cache-result $bootProbe"
Add-ApplicationCheck 'Actual Laravel and PHPUnit use synthetic settings' ($harness.exit -eq 0 -and $harness.output -match 'PHPUnit 12\.5\.45' -and $harness.output -match 'OK \(1 test,' -and !$harness.errors) $harness

$configured = Invoke-ApplicationProbe $php "$phpFlags vendor/bin/phpunit --do-not-cache-result $bootProbe" @{ PSLAB_ISOLATED_RUN = 'invalid' }
Add-ApplicationCheck 'Project PHPUnit rejects invalid runner' ($configured.exit -eq 1 -and $configured.errors -match 'requires the approved Windows Sandbox runner') $configured
$unconfigured = Invoke-ApplicationProbe $php "$phpFlags vendor/bin/phpunit --no-configuration --do-not-cache-result $bootProbe" @{ PSLAB_ISOLATED_RUN = 'invalid' }
Add-ApplicationCheck 'Actual Laravel harness refuses unauthorised setup without XML' ($unconfigured.exit -eq 1 -and $unconfigured.errors -match 'requires the approved Windows Sandbox runner') $unconfigured

$networkEnvironment = if ($manifest.verify_network -eq $true) { @{ PSLAB_NETWORK_PROBE = 'extended' } } else { @{} }
$browser = Invoke-ApplicationProbe "$root\node\node.exe" 'tests/Isolation/browser-probe.mjs' $networkEnvironment
Add-ApplicationCheck 'Browser, direct cURL and independent Guzzle within guest boundary' ($browser.exit -eq 0 -and !$browser.errors) $browser

$rawProfile = Invoke-ApplicationProbe $php "$phpFlags vendor/bin/phpunit --do-not-cache-result $bootProbe" @{ DB_HOST = 'synthetic.invalid' }
Add-ApplicationCheck 'CP3B.2 rejects inherited DB host before the application' ($rawProfile.exit -eq 1 -and $rawProfile.errors -match 'requires the approved Windows Sandbox runner') $rawProfile
$preboot = Invoke-ApplicationProbe $php "$phpFlags vendor/bin/phpunit --do-not-cache-result tests/Isolation/DatabaseBoundaryProbeTest.php"
Add-ApplicationCheck 'CP3B.2 rejects unsafe resolved database configuration before providers' ($preboot.exit -eq 0 -and $preboot.output -match 'OK \(8 tests, 16 assertions\)' -and !$preboot.errors) $preboot

if ($manifest.verify_maria -eq $true) {
    . "$application\tests\Isolation\Verify-DatabaseProfiles.ps1"
}
if ($manifest.verify_queue -eq $true) {
    . "$application\tests\Isolation\Verify-QueueResources.ps1"
}
if ($manifest.verify_external -eq $true) {
    $external = Invoke-ApplicationProbe $php "$phpFlags vendor/bin/phpunit --do-not-cache-result tests/Isolation/ExternalBoundaryProbeTest.php"
    Add-ApplicationCheck 'CP3B.5 deterministic external transport fixtures and rejection' ($external.exit -eq 0 -and !$external.errors -and $external.output -match 'OK \(3 tests,') $external
}
if ($manifest.verify_storage -eq $true) {
    $storage = Invoke-ApplicationProbe $php "$phpFlags vendor/bin/phpunit --do-not-cache-result tests/Isolation/PrivateResourcesProbeTest.php"
    Add-ApplicationCheck 'CP3B.7 synthetic credentials, private storage and local delivery' ($storage.exit -eq 0 -and !$storage.errors -and $storage.output -match 'OK \(2 tests,') $storage
}
if ($manifest.verify_admin_forms -eq $true) {
    $planForms = Invoke-ApplicationProbe "$root\node\node.exe" 'tests/Browser/AdminPlanVisibilityTest.mjs' @{} 90000
    Add-ApplicationCheck 'Admin plan visibility persists and controls public plan cards' ($planForms.exit -eq 0 -and $planForms.output -match 'PASS Admin plan visibility saved') $planForms
}
