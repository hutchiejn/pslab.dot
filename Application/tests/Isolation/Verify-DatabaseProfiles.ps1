$maria = "$root\mariadb"
$data = "$root\tmp\mariadb-data"
$profilePath = "$root\maria-profile.json"
$progressFile = 'C:\pslab-evidence\database-stage.txt'
'Checking the guest profile prerequisite' | Set-Content -LiteralPath $progressFile -Encoding ASCII
if ((Test-Path -LiteralPath $data) -or (Test-Path -LiteralPath $profilePath)) { throw 'MariaDB data and profile paths must be fresh.' }
$missingProfile = Invoke-ApplicationProbe $php "$phpFlags vendor/bin/phpunit --do-not-cache-result tests/Isolation/MariaBoundaryProbeTest.php" @{ PSLAB_DB_PROFILE = 'mariadb' }
Add-ApplicationCheck 'CP3B.3 refuses MariaDB without a provisioned profile' ($missingProfile.exit -ne 0 -and $missingProfile.output -match 'requires the guest-provisioned MariaDB profile') $missingProfile
$lease = [Net.Sockets.TcpListener]::new([Net.IPAddress]::Loopback, 0)
$lease.Start()
try { $port = $lease.LocalEndpoint.Port } finally { $lease.Stop() }
if ($port -lt 49152 -or $port -gt 65535) { throw 'MariaDB requires a guest-local ephemeral port.' }
$rootPassword = [Guid]::NewGuid().ToString('N')
$testPassword = [Guid]::NewGuid().ToString('N')
'Initializing the guest MariaDB data directory' | Set-Content -LiteralPath $progressFile -Encoding ASCII
$installer = Start-Process -FilePath "$maria\bin\mariadb-install-db.exe" -ArgumentList "--datadir=$data --port=$port --password=$rootPassword" -WindowStyle Hidden -PassThru -RedirectStandardOutput "$root\tmp\maria-install.out" -RedirectStandardError "$root\tmp\maria-install.err"
$null = $installer.Handle
$installerExited = $installer.WaitForExit(75000)
if ($installerExited) { $installExit = $installer.ExitCode } else { $installExit = $null }
if (!$installerExited) { Stop-Process -InputObject $installer -ErrorAction SilentlyContinue }
$createdSystemTables = Test-Path -LiteralPath "$data\mysql" -PathType Container
Add-ApplicationCheck 'CP3B.3 provisions a fresh MariaDB data directory' ($installerExited -and $installExit -eq 0 -and $createdSystemTables) @{
    exited = $installerExited; exit_code = $installExit; data_directory = $data; system_tables_present = $createdSystemTables
    output = ([string] (Get-Content -Raw -LiteralPath "$root\tmp\maria-install.out" -ErrorAction SilentlyContinue)).Replace($rootPassword, '[synthetic password]')
    errors = ([string] (Get-Content -Raw -LiteralPath "$root\tmp\maria-install.err" -ErrorAction SilentlyContinue)).Replace($rootPassword, '[synthetic password]')
}

'Starting and validating the guest MariaDB loopback listener' | Set-Content -LiteralPath $progressFile -Encoding ASCII
$mariaProcess = Start-Process -FilePath "$maria\bin\mariadbd.exe" -ArgumentList "--no-defaults --console --bind-address=127.0.0.1 --port=$port --datadir=$data --basedir=$maria --skip-log-bin" -WindowStyle Hidden -PassThru -RedirectStandardOutput "$root\tmp\maria.out" -RedirectStandardError "$root\tmp\maria.err"
try {
    $ipProperties = [Net.NetworkInformation.IPGlobalProperties]::GetIPGlobalProperties()
    $listening = @()
    for ($attempt = 0; $attempt -lt 25 -and !$mariaProcess.HasExited; $attempt++) {
        $listening = @($ipProperties.GetActiveTcpListeners() | Where-Object Port -eq $port)
        if ($listening.Count) { break }
        Start-Sleep -Milliseconds 400
    }
    'Checking process ownership of the guest loopback listener' | Set-Content -LiteralPath $progressFile -Encoding ASCII
    $bindings = Invoke-ApplicationProbe "$env:windir\System32\netstat.exe" '-ano -p tcp'
    $expectedBinding = '(?m)^\s*TCP\s+127\.0\.0\.1:{0}\s+\S+\s+LISTENING\s+{1}\s*$' -f $port, $mariaProcess.Id
    $guestListener = $listening.Count -eq 1 -and $listening[0].Address.Equals([Net.IPAddress]::Loopback) -and
        $bindings.exit -eq 0 -and $bindings.output -match $expectedBinding
    Add-ApplicationCheck 'CP3B.3 MariaDB listens only on the guest loopback' $guestListener @{
        guest_listener = $guestListener; server_exited = $mariaProcess.HasExited
    }
    'Verifying guest MariaDB identity and provisioning the restricted schema' | Set-Content -LiteralPath $progressFile -Encoding ASCII
    $provisioned = Invoke-ApplicationProbe $php "$phpFlags tests/Isolation/maria-setup.php" @{
        PSLAB_MARIA_PORT = $port; PSLAB_MARIA_ADMIN_PASSWORD = $rootPassword; PSLAB_MARIA_RESTRICTED_PASSWORD = $testPassword
    }
    Add-ApplicationCheck 'CP3B.3 verifies instance identity and provisions the restricted schema' ($provisioned.exit -eq 0 -and !$provisioned.errors) $provisioned
    [ordered]@{ run_id = $manifest.run_id; port = $port; password = $testPassword } | ConvertTo-Json -Compress |
        Set-Content -LiteralPath $profilePath -Encoding ASCII
    'Verifying Laravel access to the disposable MariaDB schema' | Set-Content -LiteralPath $progressFile -Encoding ASCII
    $probe = Invoke-ApplicationProbe $php "$phpFlags -d max_execution_time=15 -d mysqlnd.net_read_timeout=8 vendor/bin/phpunit --do-not-cache-result --log-junit C:\pslab-evidence\maria-junit.xml --log-events-text C:\pslab-evidence\maria-events.txt tests/Isolation/MariaBoundaryProbeTest.php" @{ PSLAB_DB_PROFILE = 'mariadb' }
    $script:evidence.phpunit = [ordered]@{ exit_code = $probe.exit; tests = $null; assertions = $null; failures = $null; errors = $null }
    [IO.File]::WriteAllText('C:\pslab-evidence\maria-phpunit.log', $probe.output + $probe.errors)
    $counts = Get-ResultTestCounts 'C:\pslab-evidence\maria-junit.xml'
    foreach ($field in $counts.Keys) { $script:evidence.phpunit[$field] = $counts[$field] }
    'Laravel MariaDB probe returned' | Set-Content -LiteralPath $progressFile -Encoding ASCII
    $probePassed = $probe.exit -eq 0 -and !$probe.errors -and $counts.tests -gt 0 -and $counts.assertions -gt 0 -and $counts.failures -eq 0 -and $counts.errors -eq 0
    Add-ApplicationCheck 'CP3B.3 Laravel verifies MariaDB schema and isolation behavior' $probePassed $probe
} finally {
    $script:evidence.cleanup_status = 'failed'
    try {
        if (!$mariaProcess.HasExited) { $mariaProcess.Kill() }
        if (!$mariaProcess.WaitForExit(10000)) { throw 'The guest database process did not stop.' }
        if ([IO.File]::Exists($profilePath)) { [IO.File]::Delete($profilePath) }
        if ([IO.File]::Exists($profilePath)) { throw 'The guest database profile still exists.' }
        $script:evidence.cleanup_status = 'completed'
    } catch {
        $script:evidence.cleanup_error = $_.Exception.Message
    } finally { $mariaProcess.Dispose() }

    # Capture plain text only after the redirected writer has closed its handle.
    if ($script:evidence.cleanup_status -eq 'completed') {
        try { $script:evidence.maria_startup_log = [IO.File]::ReadAllText("$root\tmp\maria.err") } catch {
            $script:evidence.maria_startup_log_error = $_.Exception.Message
        }
    }
    if ($script:evidence.phpunit) {
        $stage = if ($probePassed -and $script:evidence.cleanup_status -eq 'completed') {
            'MariaDB guest verification complete'
        } else { 'MariaDB guest verification failed' }
        [IO.File]::WriteAllText($progressFile, $stage)
        $script:evidence.artifacts = [ordered]@{}
        foreach ($name in 'maria-phpunit.log', 'maria-junit.xml', 'maria-events.txt', 'database-stage.txt') {
            $path = Join-Path 'C:\pslab-evidence' $name
            if ([IO.File]::Exists($path)) { $script:evidence.artifacts[$name] = (Get-FileHash -LiteralPath $path).Hash }
        }
    }
}
if ($script:evidence.cleanup_status -ne 'completed') { throw 'MariaDB guest cleanup failed.' }
